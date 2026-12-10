<?php
// Read-only local integration fixture; no snapshot generation or database writes.
require (getenv('MODX_ROOT') ?: 'V:/OSPanel/home/modx.pl/public') . '/core/config/config.inc.php';
$db = new PDO($database_dsn, $database_user, $database_password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('SET SESSION TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $row = $db->query("SELECT json_data FROM {$table_prefix}craftflanec_data WHERE id=32 AND smena_id=3197 AND naryad_id=9 AND filial_id=2")->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Snapshot 32 missing');
    $json = json_decode($row['json_data'], true);
    $flanges = 0;
    $rails = [];
    foreach ($json as $type => $data) {
        foreach ($data['flaneces'] as $f) $flanges += $f['count'];
        foreach ($data['reiki'] as $shina => $rows) $rails[$type . ':' . $shina] = array_sum(array_column($rows, 'count'));
    }
    $expected = ['3:30/Ленск(з.т.)' => 116, '3:20/Ленск(з.т.)' => 4, '1:30/Ленск(з.т.)' => 24, '1:20/Ленск(з.т.)' => 80];
    ksort($rails); ksort($expected);
    if ($flanges != 56 || $rails != $expected) throw new RuntimeException('Snapshot totals differ');
    echo 'OK snapshot32: 56 flanges, 224 rails; ', json_encode($rails, JSON_UNESCAPED_UNICODE), PHP_EOL;
    echo 'json_sha256=', hash('sha256', $row['json_data']), PHP_EOL;
} finally {
    $db->rollBack();
}
