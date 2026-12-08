<?php
require __DIR__ . '/bootstrap.php';
$fields = [
    'F03018' => 'arbeitsnachweis_header', 'F03019' => 'arbeitsnachweis_footer',
    'F03021' => 'provisionsgutschrift_header', 'F03022' => 'provisionsgutschrift_footer',
];
$app->DB->Query('START TRANSACTION');
try {
    foreach ($fields as $id => $field) {
        $app->erp->FirmendatenSet($field, 'CUSTOM' . $id);
        $values[$id]['before'] = $app->erp->Firmendaten($field, '', true);
    }
    // Same ERP method invoked by the "Standardtexte laden" action after its confirmation dialog.
    $app->erp->FirmendatenVorlage();
    foreach ($fields as $id => $field) {
        $values[$id]['after'] = $app->erp->Firmendaten($field, '', true);
    }
    echo json_encode($values, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
} finally {
    $app->DB->Query('ROLLBACK');
}
