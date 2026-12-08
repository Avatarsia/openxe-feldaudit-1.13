<?php
// Aufruf nur durch pruefen.py mit isolierter MariaDB und gesperrtem cURL-Transport.
error_reporting(E_ERROR | E_PARSE);
$src = realpath(getenv('PROBE_SOURCE'));
chdir($src . '/www/pages');
require $src . '/vendor/autoload.php';
spl_autoload_register(function($class) use ($src) {
    if (str_starts_with($class, 'Xentral\\')) {
        $path = $src . '/classes/' . str_replace('\\','/',substr($class,8)) . '.php';
        if (is_file($path)) require_once $path;
    }
});
foreach (['produktion','auftrag','adresse','seriennummern','wareneingang','versandpakete','exportbuchhaltung','placetel'] as $module) require_once $module.'.php';
require_once $src . '/www/lib/class.erpapi.php';
require_once $src . '/classes/Modules/DatevExport/DatevExport.php';
define('API_REQUEST', true);
require_once $src . '/phpwf/class.application_core.php';
require_once $src . '/phpwf/class.application.php';
require_once $src . '/www/widgets/widget.retoure.php';

class Grenze extends Exception {}
class SteuerProbe extends erpAPI {
    function __construct($app){$this->app=$app;}
    function Firmendaten($key,$projekt='',$clearcache=false){return $this->app->Firmendaten($key);}
}
function equal($actual, $expected) {
    if ($actual !== $expected) throw new RuntimeException(json_encode(['ist'=>$actual,'soll'=>$expected], JSON_UNESCAPED_UNICODE));
}
function stopped($callback, $reason) {
    try { $callback(); } catch (Grenze $e) { equal($e->getMessage(), $reason); return; }
    throw new Exception('Erwartete Messgrenze fehlt: '.$reason);
}
class Daten {
    public PDO $pdo;
    public bool $rendergrenze = false;
    function __construct() {
        $this->pdo = new PDO('mysql:host=127.0.0.1;port='.getenv('PROBE_PORT').';dbname=probe;charset=utf8mb4','probe',getenv('MARIADB_PASSWORD'),
            [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    }
    function SelectArr($sql) {
        if ($this->rendergrenze && preg_match('/SELECT SQL_CALC_FOUND_ROWS\s+p\.id,/', $sql)) throw new Grenze('Produktion gespeichert, vor Rendering');
        return $this->pdo->query($sql)->fetchAll();
    }
    function SelectRow($sql) { return $this->SelectArr($sql)[0] ?? []; }
    function Select($sql) { return $this->pdo->query($sql)->fetchColumn(); }
    function Insert($sql) { return $this->pdo->exec($sql); }
    function Update($sql) { return $this->pdo->exec($sql); }
    function GetInsertId() { return $this->pdo->lastInsertId(); }
    function real_escape_string($s) { return substr($this->pdo->quote((string)$s),1,-1); }
}
class Dienste {
    public array $post=[], $get=[], $tpl=[], $actions=[], $settings=[], $param=[], $calls=[], $reads=[];
    public bool $addon=false, $shopgrenze=false, $widgetgrenze=false;
    public $Secure, $erp, $YUI, $DB, $Tpl, $User, $String, $Location, $Conf;
    function __construct($db) {
        $this->erp=$this->YUI=$this->Tpl=$this->User=$this->String=$this->Location=$this;
        $this->DB=$db;
        $this->Conf=(object)['WFconf'=>['defaulttheme'=>'audit']];
        $this->Secure=new Secure($this);
        $this->Secure->POST=&$this->post;
        $this->Secure->GET=&$this->get;
    }
    function GetPOST($k){ return $this->post[$k] ?? ''; }
    function GetGET($k){ return $this->get[$k] ?? ''; }
    function GetName(){return 'Audit Person';}
    function GetUsername(){return 'audit';}
    function GetAdresse(){return 2;}
    function RechteVorhanden($module,$action){return $module==='auftrag' && $action==='edit';}
    function SetParameter($k,$v){$this->param[$k]=$v;}
    function GetParameter($k){return $this->param[$k] ?? '';}
    function GetKonfiguration($k){return $this->Firmendaten($k);}
    function Firmendaten($k){$this->reads[]=$k; return $this->settings[$k] ?? '';}
    function Projektdaten($id,$key){return ['etiketten_kommissionierung_drucker'=>27,'etiketten_kommissionierung_art'=>'WE-TEST'][$key] ?? '';}
    function GetEtikettenDrucker($id){return ['lokale Drucksenke'];}
    function EtikettenDrucker(...$args){$this->calls[]=$args;}
    function FormatMenge($sql){return $sql;}
    function ReplaceProjekt($a,$b,$c){return 0;}
    function ReplaceLagerPlatz($a,$b,$c){return 0;}
    function ReplaceLieferschein($a,$b,$c){return $b ? 9 : 0;}
    function ReplaceArtikel($a,$b,$c){return $b==='ART-7' ? 7 : 0;}
    function ReplaceDatum($a,$b,$c){return $b;}
    function Convert($s,...$ignore){return $s ? (new DateTime($s))->format('Y-m-d') : '';}
    function GetSteuerPosition($typ,$id,&$satz,&$text,&$erloes){(new SteuerProbe($this))->GetSteuerPosition($typ,$id,$satz,$text,$erloes);}
    function LagerEinlagern(...$args){$this->calls[]=['einlagern'=>$args];}
    function LagerAuslagernRegal(...$args){$this->calls[]=['auslagern'=>$args]; return 1;}
    function loadModule($k,...$rest){
        if($k==='proformarechnung' || $k==='buchhaltungexport'){
            $core=(new ReflectionClass(Application::class))->newInstanceWithoutConstructor();
            return $core->loadModule($k,...$rest);
        }
        return null;
    }
    function ModulVorhanden($k){
        if($this->addon && $k==='kommissionskonsignationslager') return true;
        $erp=(new ReflectionClass(erpAPI::class))->newInstanceWithoutConstructor();
        $erp->app=$this;
        return $erp->ModulVorhanden($k);
    }
    function Set($k,$v){
        $this->tpl[$k]=$v;
        if($this->shopgrenze && $k==='ZOOMSTYLE') throw new Grenze('Packmaske befuellt');
        if($this->widgetgrenze && in_array($k,['KOMMISSIONIERLAGER','NACHKOMMISSIONSKONSIGNATIONSLAGER'],true)) throw new Grenze('Retourenfeld gesetzt');
    }
    function Add($k,$v){$this->tpl[$k]=($this->tpl[$k]??'').$v;}
    function Parse($k,$v){$this->tpl[$k]=$v;}
    function ActionHandler($k,$v){$this->actions[$k]=$v;}
    function execute($url){$this->calls[]=['redirect'=>$url];}
    function ExitXentral(){throw new Grenze('ExitXentral');}
    function __call($name,$args){
        if(in_array($name,['MenuEintrag','RunMenuHook','Headlines','ActionHandlerInit','DefaultActionHandler','ActionHandlerListen','addActionHandler','SetText','AddMessage','AutoComplete','TableSearch','SeriennummernCheckLieferscheinWarnung','DisableModul'],true)) return null;
        if(in_array($name,['AutoSaveKonfiguration','ReplaceFunction','DatePicker','AnzeigeAbweichendeBezeichnung'],true)) return null;
        if($name==='ProjektRechte' || $name==='base64_url_decode') return '';
        if($name==='base64_url_encode') return base64_encode($args[0]);
        throw new RuntimeException('Nicht abgedeckte Abhaengigkeit '.$name);
    }
}
if(function_exists('curl_exec') || function_exists('curl_setopt_array')) throw new RuntimeException('cURL-Transport muss abgeschaltet sein.');
if(!function_exists('curl_setopt_array')){
    function curl_setopt_array($curl,$options){$GLOBALS['transport']=$options; return true;}
}
if(!function_exists('curl_exec')){
    function curl_exec($curl){return '{}';}
}
function controller($class,$app){
    $instance=(new ReflectionClass($class))->newInstanceWithoutConstructor();
    $instance->app=$app;
    return $instance;
}
$db=new Daten();
$db->pdo->exec("SET SESSION sql_mode=''");
$db->pdo->exec("SET SESSION innodb_strict_mode=0");
$ddl=file_get_contents($src.'/database/struktur.sql');
$tables=explode(' ','artikel adresse auftrag auftrag_position produktion produktion_position lager_platz lager_reserviert lager_platz_inhalt produktion_protokoll rechnung rechnung_position verbindlichkeit verbindlichkeit_position kontorahmen projekt paketannahme paketdistribution seriennummern versandpakete lieferschein lieferschein_position versandpaket_lieferschein_position kommissionierung kommissionierung_position datei_stichwoerter kommissionskonsignationslager_positionen wiedervorlage beleg_chargesnmhd retoure_position returnorder_quantity rma_artikel');
foreach($tables as $table){
    if(!preg_match('/CREATE TABLE \x60'.preg_quote($table).'\x60 \(.*?\) ENGINE=[^;]+;/s',$ddl,$m)) throw new Exception('Fehlendes Schema '.$table);
    $db->pdo->exec($m[0]);
}
$db->pdo->exec(file_get_contents(__DIR__.'/testdaten.sql'));
$felder=[];
function probe($id,$key,$variants,$callback){
    global $felder,$db;
    foreach($variants as $value){
        $app=new Dienste($db);
        $app->settings[$key]=$value;
        $db->pdo->beginTransaction();
        try { $out=$callback($app); }
        catch(Throwable $e){ throw new RuntimeException("$id ($value): ".$e->getMessage(),0,$e); }
        finally { $db->pdo->rollBack(); }
        $felder[$id][]=['wert'=>$value,'messung'=>$out,'gelesene_konfiguration'=>array_values(array_unique($app->reads))];
    }
}
require __DIR__.'/ablaeufe.php';
ksort($felder);
$hashes=[];
foreach(['www/pages/produktion.php','www/pages/auftrag.php','www/pages/adresse.php','www/pages/wareneingang.php','www/pages/seriennummern.php','www/pages/versandpakete.php','www/pages/exportbuchhaltung.php','www/pages/placetel.php','www/lib/class.erpapi.php','www/widgets/widget.retoure.php','classes/Modules/DatevExport/DatevExport.php','phpwf/class.application.php','phpwf/class.application_core.php','phpwf/plugins/class.secure.php','database/struktur.sql'] as $name) $hashes[$name]=hash_file('sha256',$src.'/'.$name);
echo json_encode(['php'=>PHP_VERSION,'datenbank'=>$db->Select('SELECT VERSION()'),'sha256'=>$hashes,'felder'=>$felder],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
