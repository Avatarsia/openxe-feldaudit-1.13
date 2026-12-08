<?php
// CLI only, upgraded demo database.
if(PHP_SAPI!=='cli') exit(2);
chdir('/var/www/html/www');
$_SERVER['SCRIPT_FILENAME']=getcwd().'/index.php'; $_SERVER['HTTP_HOST']='localhost';
$_GET=['module'=>'api','action'=>'test'];
require '../xentral_autoloader.php';
require 'eproosystem.php';
require_once '../conf/main.conf.php';
$c=new Config();
if($c->WFdbname!=='openxe_test_f06606') throw new RuntimeException('demo database required');
$app=new erpooSystem($c); $db=$app->DB;
$path=$argv[1];
if(!in_array($path,['address','subscription','batch'],true)) throw new RuntimeException('unknown probe');
$flag=(int)$argv[2];
$key='qa'.bin2hex(random_bytes(5));
$db->Insert("INSERT INTO zahlungsweisen(type,bezeichnung,freitext,modul,einstellungen_json,aktiv,projekt,automatischbezahlt) VALUES('$key','$key','','','{}',1,0,$flag)");
$db->Update("UPDATE adresse SET zahlungsweise='$key', zahlungsweiseabo='$key', projekt=1 WHERE id=1");
$db->Update("UPDATE firmendaten_werte SET wert='1' WHERE name='schnellanlegen_ohnefreigabe'");
if(!$db->Select("SELECT id FROM firmendaten_werte WHERE name='schnellanlegen_ohnefreigabe'")) $db->Insert("INSERT INTO firmendaten_werte(name,typ,wert) VALUES('schnellanlegen_ohnefreigabe','int','1')");
$app->erp->Firmendaten('schnellanlegen_ohnefreigabe','',true);
$before=(int)$db->Select('SELECT MAX(id) FROM rechnung');
register_shutdown_function(static function() use ($c,$path,$key,$flag,$before){
    $verify=new PDO("mysql:host=$c->WFdbhost;port=$c->WFdbport;dbname=$c->WFdbname",$c->WFdbuser,$c->WFdbpass);
    $r=$verify->query("SELECT zahlungsstatus,status,belegnr,zahlungsweise FROM rechnung WHERE id>$before AND zahlungsweise='$key' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if(!$r || !in_array($r['status'],['freigegeben'],true) || $r['belegnr']==='' || ($flag? $r['zahlungsstatus']!=='bezahlt':$r['zahlungsstatus']==='bezahlt')){
        fwrite(STDERR,"FAIL $path $flag ".json_encode($r)."\n"); exit(1);
    }
    echo "PASS $path $flag ".json_encode($r)."\n";
});
if($path==='subscription'){
    $db->Insert("INSERT INTO abrechnungsartikel(artikel,adresse,projekt,startdatum,abgerechnetbis,enddatum,dokument,preisart,menge,preis,waehrung,bezeichnung,beschreibung,zahlzyklus) VALUES(1,1,1,'2026-01-01','2026-11-01','2099-01-01','rechnung','monat',1,5,'EUR','$key','Test',1)");
    $app->Container->get('SubscriptionModule')->CreateInvoice(1,new DateTimeImmutable('2026-12-01'));
} elseif($path==='address'){
    require_once 'pages/adresse.php';
    $app->Secure->GET['id']=1; $app->Secure->GET['cmd']='rechnung';
    (new Adresse($app,true))->AdresseCreateDokument();
} else {
    require_once 'pages/api.php';
    $db->Insert("INSERT INTO belegeimport(art,beleg_status,beleg_datum,beleg_belegnr,adresse,artikel,beleg_zahlungsweise,artikel_menge,artikel_preis) VALUES('rechnung','freigegeben',CURRENT_DATE,'$key',1,1,'$key',1,40)");
    $id=(int)$db->GetInsertID();
    (new Api($app,true))->BelegeimportAusfuehren([$id]);
}
