<?php
require dirname(__DIR__) . '/bootstrap.php';
require_once 'pages/api.php';

$api = new Api($app, true);
$name = 'path' . bin2hex(random_bytes(5));
$payment = $sql->prepare('INSERT INTO zahlungsweisen
    (type,bezeichnung,projekt,aktiv,automatischbezahlt) VALUES (?,?,?,1,?)');
$payment->execute([$name, $name, 0, 0]);
$payment->execute([$name, $name, 1, 1]);
$draft = $sql->prepare("INSERT INTO rechnung (projekt,adresse,status,belegnr,zahlungsweise,zahlungsstatus,soll,waehrung,datum,angelegtam)
    VALUES (?,1,'angelegt','',?,'offen',100,'EUR',CURRENT_DATE,NOW())");
$read = $sql->prepare('SELECT status,belegnr,projekt,zahlungsweise,zahlungsstatus,soll FROM rechnung WHERE id=?');
function readInvoice($read, $id) {
    $read->execute([$id]);
    $record = $read->fetch(PDO::FETCH_ASSOC);
    if (!$record) {
        throw new RuntimeException('Missing invoice');
    }
    return $record;
}

$sql->exec("DELETE FROM firmendaten_werte WHERE name='schnellanlegen_ohnefreigabe'");
$sql->exec("INSERT INTO firmendaten_werte (name,typ,wert) VALUES ('schnellanlegen_ohnefreigabe','int','1')");
if ((int)$app->erp->Firmendaten('schnellanlegen_ohnefreigabe','',true) !== 1) {
    throw new RuntimeException('SchnellFreigabe not enabled');
}

foreach ([0, 1] as $project) {
    foreach (['BelegFreigabe','SchnellFreigabe','ApiRechnungFreigabe'] as $path) {
        $draft->execute([$project, $name]);
        $id = (int)$sql->lastInsertId();
        if ($path === 'ApiRechnungFreigabe') {
            $response = $api->ApiRechnungFreigabe(true, $id);
            if ((int)($response['id'] ?? 0) !== $id) {
                throw new RuntimeException('API release failed');
            }
        } else {
            $app->erp->$path('rechnung', $id);
        }
        $row = readInvoice($read, $id);
        if ($row['status'] !== 'freigegeben' || !strlen($row['belegnr'])) {
            throw new RuntimeException('Release failed: ' . $path);
        }
        $observed[$project][$path] = $row;
    }
}
$order = $sql->prepare("INSERT INTO auftrag (projekt,adresse,status,belegnr,zahlungsweise,waehrung,datum)
    VALUES (1,1,'angelegt','',?,'EUR',CURRENT_DATE)");
$order->execute([$name]);
$orderId = (int)$sql->lastInsertId();
$article = $sql->query('SELECT MIN(id) FROM artikel WHERE geloescht=0')->fetchColumn();
$position = $sql->prepare("INSERT INTO auftrag_position (auftrag,artikel,menge,preis,waehrung,umsatzsteuer,bezeichnung)
    VALUES (?,?,1,100,'EUR','normal','Test')");
$position->execute([$orderId,$article]);
$positionId = (int)$sql->lastInsertId();
$invoiceId = $app->erp->WeiterfuehrenAuftragZuRechnung($orderId);
$observed['AuftragZuRechnung'] = readInvoice($read, $invoiceId);
$delivery = $sql->prepare("INSERT INTO lieferschein (projekt,adresse,status,belegnr,auftragid,datum)
    VALUES (1,1,'freigegeben','TEST',?,CURRENT_DATE)");
$delivery->execute([$orderId]);
$deliveryId = (int)$sql->lastInsertId();
$position = $sql->prepare("INSERT INTO lieferschein_position (lieferschein,auftrag_position_id,artikel,menge,bezeichnung)
    VALUES (?,?,?,1,'Test')");
$position->execute([$deliveryId,$positionId,$article]);
$invoiceId = $app->erp->WeiterfuehrenLieferscheinZuRechnung($deliveryId);
$observed['LieferscheinZuRechnung'] = readInvoice($read, $invoiceId);
foreach (['AuftragZuRechnung','LieferscheinZuRechnung'] as $path) {
    if ($observed[$path]['zahlungsweise'] !== $name || $observed[$path]['status'] !== 'freigegeben' || (float)$observed[$path]['soll'] <= 0) {
        throw new RuntimeException('Forwarding failed: ' . $path);
    }
}
echo json_encode($observed, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
