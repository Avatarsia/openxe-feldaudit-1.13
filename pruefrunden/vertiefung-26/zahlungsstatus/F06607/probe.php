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

require_once 'pages/verbindlichkeit.php';

// The route calls edit() only to render the next screen. Keep the release and its log unchanged.
class LiabilityProbe extends Verbindlichkeit {
    public function verbindlichkeit_edit($intern = false) {}
}
$module = new LiabilityProbe($app, true);
$fixture = $sql->prepare("INSERT INTO zahlungsweisen (type,bezeichnung,aktiv,automatischbezahlt,automatischbezahltverbindlichkeit) VALUES (?,?,1,0,?)");
$fields = ['status','belegnr','zahlungsweise','bezahlt','freigabe','rechnungsfreigabe','betrag'];
$method = 'probevb';
$fixture->execute([$method, $method, 0]);
$methodId = (int)$sql->lastInsertId();
$setFlag = $sql->prepare('UPDATE zahlungsweisen SET automatischbezahltverbindlichkeit=? WHERE id=?');
foreach ([0, 1] as $setting) {
    $setFlag->execute([$setting, $methodId]);
    $id = (int)$module->createLiability(1, date('Y-m-d'));
    $sql->prepare("UPDATE verbindlichkeit SET zahlungsweise=?, projekt=1, betrag=100, waehrung='EUR' WHERE id=?")->execute([$method,$id]);
    $before = dataset($sql, 'verbindlichkeit', $id, $fields);
    $app->Secure->GET['id'] = $id;
    $module->verbindlichkeit_freigabe();
    $after = dataset($sql, 'verbindlichkeit', $id, $fields);
    must($after['status'] === 'freigegeben' && (int)$after['belegnr'] > 0, 'Release failed');
    $baseline[$setting] = ['konfiguration'=>dataset($sql,'zahlungsweisen',$methodId,['automatischbezahlt','automatischbezahltverbindlichkeit']),
        'entwurf'=>$before,'freigabe'=>$after];
    $releasedIds[$setting] = $id;
}
$existing = dataset($sql, 'verbindlichkeit', $releasedIds[0], $fields);
must($module->verbindlichkeit_freigabebezahlt($releasedIds[1]) === true, 'Manual marking failed');
$manual = dataset($sql, 'verbindlichkeit', $releasedIds[1], $fields);
$module->verbindlichkeit_abschliessen($releasedIds[1]);
$closing = dataset($sql, 'verbindlichkeit', $releasedIds[1], $fields);
$events = $sql->prepare('SELECT grund FROM verbindlichkeit_protokoll WHERE verbindlichkeit=? ORDER BY id');
$events->execute([$releasedIds[1]]);
$observed = ['feld'=>'F06607','php'=>PHP_VERSION,'datenbank'=>$sql->getAttribute(PDO::ATTR_SERVER_VERSION),
    'varianten'=>$baseline,'bestand_nach_aktivierung'=>$existing,'manuelle_kontrolle'=>$manual,
    'abschluss_ohne_datei_und_freigaben'=>$closing,'protokoll'=>$events->fetchAll(PDO::FETCH_COLUMN)];
must((int)$manual['bezahlt'] === 1 && $closing['status'] === 'freigegeben', 'Manual/closing control failed');
echo json_encode($observed, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
