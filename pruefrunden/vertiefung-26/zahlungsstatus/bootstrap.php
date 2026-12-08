<?php
$case = strtolower(basename(dirname($_SERVER['SCRIPT_FILENAME'])));
if (PHP_SAPI !== 'cli' || !in_array($case, ['f06606', 'f06607'], true)) {
    throw new RuntimeException('Run one CLI probe from its field directory');
}
chdir(rtrim(getenv('OPENXE_TEST_ROOT') ?: '/var/www/html', '/') . '/www');
error_reporting(E_ERROR | E_PARSE);
$_SERVER['SCRIPT_FILENAME'] = getcwd() . '/index.php';
$_SERVER['HTTP_HOST'] = 'localhost';
$_GET = ['module' => 'api', 'action' => 'test'];
require '../xentral_autoloader.php';
require 'eproosystem.php';
require_once '../conf/main.conf.php';
$config = new Config();
if ($config->WFdbname !== 'openxe_test_' . $case) {
    throw new RuntimeException('Configure the disposable database for this field first');
}
$sql = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s', $config->WFdbhost, $config->WFdbport, $config->WFdbname),
    $config->WFdbuser,
    $config->WFdbpass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$sql->exec("SET SESSION sql_mode = ''");
$app = new erpooSystem($config);
