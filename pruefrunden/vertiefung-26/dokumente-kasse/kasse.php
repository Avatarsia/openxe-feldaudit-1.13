<?php
require __DIR__ . '/bootstrap.php';
require_once 'pages/api.php';

class XmlCaptured extends RuntimeException {}
class ProjectApiProbe extends Api {
    public function XMLResponse($messagecode, $xml_inside = '', $xml_obj = false, $return = false, $action = '') {
        if (!$xml_obj) { throw new XmlCaptured((string)$messagecode); }
        throw new XmlCaptured(parent::XMLResponse($messagecode, $xml_inside, $xml_obj, true, 'audit'));
    }
}

$api = new ProjectApiProbe($app, true);
$id = (int)$sql->query('SELECT MIN(id) FROM projekt WHERE geloescht=0')->fetchColumn();
$service = $app->Container->get('DocuvitaSolutionsApiService');
$prepare = new ReflectionMethod($service, 'prepareTemplate');
$mapping = require '../classes/Modules/DocuvitaSolutionsApi/database_mapping/database_mapping.php';
$keys = [
    'F09788' => 'pos_zwischenspeichern',
    'F09789' => 'pos_grosseansicht',
    'F09790' => 'pos_disable_single_entries',
    'F09791' => 'pos_disable_single_day',
    'F09792' => 'pos_disable_counting_protocol',
    'F09793' => 'pos_disable_signature',
];
$readResponse = function ($method) use ($api, $id) {
    $api->app->Secure->POST['xml'] = "<xml><xml><projekt>$id</projekt></xml></xml>";
    $api->app->Secure->GET['action'] = substr($method, 3);
    try { $api->$method(); } catch (XmlCaptured $response) {
        $xml = simplexml_load_string($response->getMessage());
        $rows = $xml->xpath('//projekt[id=' . $id . ']');
        if (count($rows) !== 1) { throw new RuntimeException('Missing unique project in ' . $method); }
        return $rows[0];
    }
    throw new RuntimeException('No XML response');
};
$app->DB->Query('START TRANSACTION');
try {
    foreach ($keys as $fieldId => $key) {
        foreach ([0, 1, 0] as $setting) {
            $app->Secure->POST['xml'] = "<xml><xml><id>$id</id><$key>$setting</$key></xml></xml>";
            $app->Secure->GET['action'] = 'ProjektEdit';
            try { $api->ApiProjektEdit(); } catch (XmlCaptured $response) {
                if ($response->getMessage() !== '1') { throw $response; }
            }
            $one = $readResponse('ApiProjektGet');
            $all = $readResponse('ApiProjektListe');
            $db = $app->DB->Select("SELECT `$key` FROM projekt WHERE id=$id");
            $alias = 'projekt___' . $key;
            $column = $mapping['projekt'][$alias];
            if ($column !== 'projekt.' . $key) { throw new RuntimeException('Unexpected Docuvita mapping'); }
            $docRow = $app->DB->SelectRow("SELECT $column AS $alias FROM projekt WHERE id=$id");
            $docValue = $prepare->invoke($service, '{PROJEKT:' . strtoupper($key) . '}', $docRow);
            $row = ['db' => (string)$db, 'get' => (string)$one->$key, 'liste' => (string)$all->$key,
                    'docuvita_template' => $docValue];
            if (count(array_unique($row)) !== 1 || $row['db'] !== (string)$setting) {
                throw new RuntimeException($fieldId . ' failed ' . json_encode($row));
            }
            $observed[$fieldId][] = $row;
        }
    }
    $modules = [];
    foreach (['pos', 'pos_kassierer', 'kasse'] as $name) {
        $modules[$name] = get_debug_type($app->loadModule($name));
    }
    $resource = new Xentral\Modules\Api\Resource\ProjectResource(
        $app->Container->get('Database'), new Xentral\Modules\Api\Validator\Validator([])
    );
    $v1 = $resource->getOne($id)->getData();
    $out = ['php' => PHP_VERSION, 'projekt' => $id, 'module' => $modules,
        'v1_project_keys' => array_keys($v1), 'docuvita_export_table' =>
        (bool)$sql->query("SHOW TABLES LIKE 'docuvitasolutions_export'")->fetchColumn(), 'felder' => $observed];
} finally {
    $app->DB->Query('ROLLBACK');
}

$modern = $app->Container->get('Database');
$closing = $app->Container->get(Xentral\Modules\FiskalyApi\Service\FiskalyPosClosingService::class);
$modern->perform('START TRANSACTION');
try {
    $day = '2030-01-02';
    $out['count_before'] = $closing->isPosCountingExistsForDate($id, $day);
    $modern->perform("INSERT INTO pos_zaehlungen (projekt,eur10,gesamt,zeitstempel)
        VALUES (:id,2,20,:stamp)", ['id' => $id, 'stamp' => $day . ' 18:00:00']);
    foreach ($keys as $fieldId => $key) {
        foreach ([0, 1, 0] as $setting) {
            $modern->perform("UPDATE projekt SET `$key`=:s WHERE id=:id", ['s' => $setting, 'id' => $id]);
            $out['count_check'][$fieldId][] = [
                'setting' => (int)$modern->fetchValue("SELECT `$key` FROM projekt WHERE id=:id", ['id' => $id]),
                'found' => $closing->isPosCountingExistsForDate($id, $day),
                'next_day' => $closing->isPosCountingExistsForDate($id, '2030-01-03'),
            ];
        }
    }
} finally {
    $modern->perform('ROLLBACK');
}
echo json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
