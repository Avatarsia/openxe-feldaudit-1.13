<?php
chdir('/var/www/html/www');
error_reporting(E_ERROR | E_PARSE);
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_GET = ['module' => 'api', 'action' => 'audit'];
require '../xentral_autoloader.php';
require 'eproosystem.php';
require_once '../conf/main.conf.php';
$sql = new PDO('mysql:host=db;dbname=openxe;charset=utf8mb4', 'root', '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
if (!is_dir('/tmp/fieldprobe-config')) {
    mkdir('/tmp/fieldprobe-config', 0700);
}
$secretFile = '/tmp/fieldprobe-config/.env';
if (!file_exists($secretFile)) {
    file_put_contents($secretFile, 'DB_PASSWORD=' . bin2hex(random_bytes(24)) . PHP_EOL, LOCK_EX);
    chmod($secretFile, 0600);
}
$password = parse_ini_file($secretFile)['DB_PASSWORD'];
$sql->exec("CREATE USER IF NOT EXISTS 'fieldprobe26'@'%' IDENTIFIED BY " . $sql->quote($password));
$sql->exec("GRANT ALL ON openxe.* TO 'fieldprobe26'@'%'");
file_put_contents('/tmp/fieldprobe-config/user.inc.php', <<<'CFG'
<?php
$this->WFdbhost = 'db';
$this->WFdbname = 'openxe';
$this->WFdbport = 3306;
$this->WFdbuser = 'fieldprobe26';
$this->WFdbpass = parse_ini_file('/tmp/fieldprobe-config/.env')['DB_PASSWORD'];
$this->WFuserdata = '/var/www/html/userdata';
CFG);
set_include_path('/tmp/fieldprobe-config:' . get_include_path());
$config = new Config();
if ($config->WFdbhost !== 'db' || $config->WFdbuser !== 'fieldprobe26') {
    throw new RuntimeException('Unexpected DB configuration');
}
$app = new erpooSystem($config);
