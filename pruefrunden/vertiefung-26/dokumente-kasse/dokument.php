<?php
require __DIR__ . '/bootstrap.php';

[$script, $type, $variant] = $argv;
$db = $app->DB;
$db->Query('START TRANSACTION');
$id = 810017;
$state = ['type' => $type, 'variant' => $variant, 'php' => PHP_VERSION];
$set = function ($key, $value) use ($app, &$state) {
    $db = $app->DB;
    if (!$db->Select("SHOW COLUMNS FROM firmendaten LIKE '$key'") &&
        !$db->Select("SELECT id FROM firmendaten_werte WHERE name='$key'")) {
        $db->Query("INSERT INTO firmendaten_werte (name,typ,wert) VALUES ('$key','varchar','')");
        $state['registered_for_probe'][] = $key;
    }
    $app->erp->FirmendatenSet($key, $value);
    $read = $app->erp->Firmendaten($key, '', true);
    if ((string)$read !== (string)$value) { throw new RuntimeException("Setting mismatch: $key"); }
    if ($key !== 'logo') { $state['settings'][$key] = $read; }
};
try {
    $state['phase'] = 'fixtures';
    if (in_array($type, ['arbeitsnachweis', 'reisekosten'], true)) {
        $image = imagecreatetruecolor(40, 10);
        imagefill($image, 0, 0, imagecolorallocate($image, 244, 13, 89));
        ob_start();
        imagejpeg($image);
        $jpeg = ob_get_clean();
        $set('hintergrund', 'logo');
        $set('logo', base64_encode($jpeg));
    }
    if ($type === 'brief') {
        if ($variant === 'auftrag') {
            $app->Secure->GET['type'] = 'auftrag';
            $app->Secure->GET['typeid'] = '1';
        } elseif ($variant !== 'firma') {
            $db->Query("UPDATE adresse SET typ='person' WHERE id=3");
        }
        $db->Query("INSERT INTO dokumente_send (id,dokument,zeit,adresse,projekt,betreff,text)
            VALUES ($id,'brief','2026-12-07 10:00:00',3,1,'PRUEFBETREFF','PRUEFBRIEFTEXT')");
        $set('brieftext', $variant === 'changed' ? '27' : '8');
        $set('dokumententext', $variant === 'control' ? '19' : '10');
    }
    if ($type === 'arbeitsnachweis') {
        $exists = $sql->query("SHOW TABLES LIKE 'arbeitsnachweis'")->fetchColumn();
        $state['standard_table'] = (bool)$exists;
        if ($variant !== 'standard') {
            // Temporary compatibility fixture, visible to the original legacy DB connection only.
            if ($exists) { throw new RuntimeException('Unexpected existing table'); }
            $db->Query("CREATE TEMPORARY TABLE arbeitsnachweis (
                id INT PRIMARY KEY, adresse INT, kundennummer VARCHAR(30), auftragid INT, bearbeiter VARCHAR(80),
                prefix VARCHAR(20), datum DATE, belegnr INT, freitext TEXT, projekt INT, ohne_briefpapier TINYINT,
                name VARCHAR(80), typ VARCHAR(20))");
            $db->Query("CREATE TEMPORARY TABLE arbeitsnachweis_position (id INT, arbeitsnachweis INT, sort INT)");
            if ($variant === 'position') {
                $db->Query("INSERT INTO arbeitsnachweis_position VALUES (1,$id,1)");
            }
            $recordFlag = $variant === 'record' ? 1 : 0;
            $db->Query("INSERT INTO arbeitsnachweis VALUES ($id,3,'10001',1,'Audit','ABC','2026-12-07',91001,
                'PRUEFARBEITSLEISTUNG',1,$recordFlag,'Demokunde','firma')");
        }
        $set('arbeitsnachweis_header', $variant === 'header' ? 'TESTABNHEADER' : '');
        $set('arbeitsnachweis_footer', $variant === 'footer' ? 'TESTABNFOOTER {SUFFIX}' : '');
        $set('arbeitsnachweis_ohnebriefpapier', $variant === 'global' ? '1' : '0');
    }
    if ($type === 'provisionsgutschrift') {
        $db->Query("INSERT INTO mlm_abrechnung (id,von,bis) VALUES ($id,'2026-11-01','2026-11-30')");
        if ($variant !== 'standard') {
            // Compatibility variant for installations providing the date expected by the PDF class.
            $db->Query("CREATE TEMPORARY TABLE mlm_abrechnung AS
                SELECT id,von,bis,DATE('2026-12-07') AS datum FROM openxe.mlm_abrechnung");
            $db->Query("CREATE TEMPORARY TABLE provisionsgutschrift AS
                SELECT $id AS id,3 AS adresse,1 AS projekt,92001 AS belegnr,'deutsch' AS sprache");
        }
        $db->Query("INSERT INTO mlm_abrechnung_adresse (id,abrechnung,adresse,projekt,belegnr,betrag_netto,steuersatz,
            mitsteuer,waehrung,rechnung_name,rechnung_land,neueposition) VALUES
            ($id,$id,3,1,92001,100.00,19,1,'EUR','Demokunde','DE','TESTSTUFE')");
        $set('provisionsgutschrift_header', $variant === 'header' ? 'TESTPROVHEADER {ART}' : '');
        $set('provisionsgutschrift_footer', $variant === 'footer' ? 'TESTPROVFOOTER' : '');
    }
    if ($type === 'reisekosten') {
        $recordFlag = $variant === 'record' ? 1 : 0;
        $db->Query("INSERT INTO reisekosten (id,datum,von,bis,projekt,adresse,mitarbeiter,belegnr,freitext,ohne_briefpapier)
            VALUES ($id,'2026-12-07','2026-11-01','2026-11-02',1,3,3,'93001','PRUEFREISE',$recordFlag)");
        if ($variant === 'position') {
            $db->Query("INSERT INTO reisekosten_position (reisekosten,betrag,bezeichnung) VALUES ($id,25,'Testfahrt')");
        }
        $set('reisekosten_ohnebriefpapier', $variant === 'global' ? '1' : '0');
    }
    $state['phase'] = 'load';
    if ($type === 'reisekosten') {
        $app->erp->checkPDFClass('brief');
        require_once 'lib/dokumente/class.dokumentenvorlage.php';
    }
    $app->erp->checkPDFClass($type);
    $class = ucfirst($type) . 'PDF';
    $pdf = new $class($app);
    $state['phase'] = 'get';
    $get = 'Get' . ucfirst($type);
    $pdf->$get($id);
    $state['input_to_renderer'] = [
        'filename' => $pdf->filename,
        'body' => trim((string)($pdf->textDetails['body'] ?? $pdf->letterDetails['body'] ?? '')),
        'footer' => trim((string)($pdf->textDetails['footer'] ?? '')),
        'logo' => !empty($pdf->logofile) && is_file($pdf->logofile),
        'items' => count($pdf->items ?? []),
    ];
    $state['phase'] = 'render';
    $pdf->renderDocument();
    $bytes = $pdf->Output('', 'S');
    if (!str_starts_with($bytes, '%PDF-')) { throw new RuntimeException('No PDF'); }
    file_put_contents("/tmp/fieldprobe-$type-$variant.pdf", $bytes);
    $state['bytes'] = strlen($bytes);
    $state['phase'] = 'pdf';
} catch (Throwable $e) {
    $state['error'] = get_class($e) . ': ' . $e->getMessage();
    $state['source'] = basename($e->getFile()) . ':' . $e->getLine();
    foreach ($e->getTrace() as $call) {
        if (in_array($call['function'], ['Select', 'SelectRow', 'SelectArr'], true)) {
            $state['failed_query'] = $call['args'][0] ?? null;
            break;
        }
    }
    if (isset($pdf)) {
        $state['partial_state'] = [
            'body' => trim((string)($pdf->textDetails['body'] ?? '')),
            'footer' => trim((string)($pdf->textDetails['footer'] ?? '')),
            'logo' => !empty($pdf->logofile) && is_file($pdf->logofile),
        ];
        if (($type === 'arbeitsnachweis' && $e instanceof DivisionByZeroError) ||
            ($type === 'reisekosten' && $e instanceof TypeError && $state['phase'] === 'render')) {
            // Separate renderer-level test after documenting the stock error. Never a completed standard workflow.
            try {
                if ($type === 'reisekosten') {
                    $pdf = new ReisekostenPDF($app);
                    $pdf->GetReisekosten($id);
                    $pdf->gesamt = [0 => 0];
                    $pdf->gesamt_privat = ['privat' => 0];
                }
                $pdf->renderDocument();
                $bytes = $pdf->Output('', 'S');
                if (!str_starts_with($bytes, '%PDF-')) { throw new RuntimeException('No renderer PDF'); }
                file_put_contents("/tmp/fieldprobe-$type-$variant.pdf", $bytes);
                $state['renderer_only_bytes'] = strlen($bytes);
            } catch (Throwable $rendererError) {
                $state['renderer_only_error'] = get_class($rendererError) . ': ' . $rendererError->getMessage();
            }
        }
    }
} finally {
    $db->Query('ROLLBACK');
}
echo json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
