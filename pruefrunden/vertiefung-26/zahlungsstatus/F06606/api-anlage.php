<?php
require dirname(__DIR__) . '/bootstrap.php';
require_once 'pages/api.php';

class PaymentInvoiceCreateProbe extends Api {
    public $incoming;
    public function XMLPost() { return $this->incoming; }
}
$api = new PaymentInvoiceCreateProbe($app, true);
$key = 'api' . bin2hex(random_bytes(5));
$payment = $sql->prepare('INSERT INTO zahlungsweisen
    (type,bezeichnung,projekt,aktiv,automatischbezahlt) VALUES (?,?,0,1,?)');
$payment->execute([$key, $key, 1]);
$customer = $sql->query("SELECT kundennummer FROM adresse WHERE kundennummer <> '' ORDER BY id LIMIT 1")->fetchColumn();
$project = $sql->query('SELECT abkuerzung FROM projekt WHERE id=1')->fetchColumn();
$article = $sql->query('SELECT nummer FROM artikel WHERE geloescht=0 ORDER BY id LIMIT 1')->fetchColumn();
$api->incoming = ['kundennummer'=>$customer, 'projekt'=>$project, 'zahlungsweise'=>$key,
    'artikelliste'=>['position'=>[['nummer'=>$article,'menge'=>1,'preis'=>100,'waehrung'=>'EUR']]]];
$id = $api->ApiBelegCreate(true, 'rechnung');
$read = $sql->prepare('SELECT status,belegnr,projekt,zahlungsweise,zahlungsstatus,soll FROM rechnung WHERE id=?');
$read->execute([$id]);
$row = $read->fetch(PDO::FETCH_ASSOC);
echo json_encode($row, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
if ($row['zahlungsweise'] !== $key || $row['zahlungsstatus'] !== 'bezahlt' || (float)$row['soll'] <= 0) {
    throw new RuntimeException('API create did not apply the final method');
}
