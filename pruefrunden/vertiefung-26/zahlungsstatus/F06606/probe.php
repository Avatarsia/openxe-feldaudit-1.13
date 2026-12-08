<?php
require dirname(__DIR__) . '/bootstrap.php';

function dataset(PDO $sql, string $table, int $id, array $fields): array
{
    $query = $sql->prepare('SELECT ' . implode(',', $fields) . ' FROM ' . $table . ' WHERE id=?');
    $query->execute([$id]);
    $record = $query->fetch(PDO::FETCH_ASSOC);
    if (!$record) {
        throw new RuntimeException('Missing ' . $table . ' record');
    }
    return $record;
}

function must(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

require_once 'pages/rechnung.php';
$module = new Rechnung($app, true);
$field = 'automatischbezahlt';
$fixture = $sql->prepare("INSERT INTO zahlungsweisen (type,bezeichnung,aktiv,automatischbezahlt,automatischbezahltverbindlichkeit) VALUES (?,?,1,?,0)");
$setup = $sql->prepare("INSERT INTO rechnung (projekt,adresse,status,belegnr,zahlungsweise,zahlungsstatus,soll,waehrung,datum,angelegtam) VALUES (1,1,'angelegt','',?,'offen',100,'EUR',CURRENT_DATE,NOW())");
$fields = ['status','belegnr','zahlungsweise','zahlungsstatus','soll','ist','bezahlt_am','mahnwesenfestsetzen'];
$baseline = [];
$method = 'probepay';
$fixture->execute([$method, $method, 0]);
$methodId = (int)$sql->lastInsertId();
$setFlag = $sql->prepare('UPDATE zahlungsweisen SET automatischbezahlt=? WHERE id=?');
foreach ([0, 1] as $setting) {
    $setFlag->execute([$setting, $methodId]);
    $setup->execute([$method]);
    $id = (int)$sql->lastInsertId();
    $before = dataset($sql, 'rechnung', $id, $fields);
    $module->RechnungFreigabe($id);
    $after = dataset($sql, 'rechnung', $id, $fields);
    must($after['status'] === 'freigegeben' && (int)$after['belegnr'] > 0, 'Release failed');
    $baseline[$setting] = [
        'konfiguration' => dataset($sql,'zahlungsweisen',$methodId,[$field,'automatischbezahltverbindlichkeit']),
        'entwurf' => $before, 'freigabe' => $after,
    ];
    $releasedIds[$setting] = $id;
}
$module->rechnung_zahlstatus_berechnen($releasedIds[0]);
$existing = dataset($sql, 'rechnung', $releasedIds[0], $fields);
must($module->setManualPayed($releasedIds[1]), 'Manual marking failed');
$manual = dataset($sql, 'rechnung', $releasedIds[1], $fields);
$module->rechnung_zahlstatus_berechnen($releasedIds[1]);
$repeat = dataset($sql, 'rechnung', $releasedIds[1], $fields);
$events = $sql->prepare('SELECT grund FROM rechnung_protokoll WHERE rechnung=? ORDER BY id');
$events->execute([$releasedIds[1]]);
$observed = ['feld'=>'F06606','php'=>PHP_VERSION,'datenbank'=>$sql->getAttribute(PDO::ATTR_SERVER_VERSION),
    'varianten'=>$baseline,'bestand_nach_aktivierung_und_neuberechnung'=>$existing,
    'manuelle_kontrolle'=>$manual,'nach_neuberechnung'=>$repeat,'protokoll'=>$events->fetchAll(PDO::FETCH_COLUMN)];
must($manual['zahlungsstatus'] === 'bezahlt' && $repeat['zahlungsstatus'] === 'bezahlt', 'No paid positive control');
echo json_encode($observed, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
