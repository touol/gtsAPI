<?php
/**
 * Таблица-дерево (table_tree): фильтр по полю родителя снимает условие «только корневые» из query.where.
 * На gsRaschetProduct (gsRaschet, m28): query.where parent_id = 0, table_tree parentIdField = parent_id.
 *  - без фильтра — только корневые строки расчёта;
 *  - parent_id = X — дети одной строки (как раскрытие в интерфейсе);
 *  - parent_id in [X, Y] — дети нескольких строк одним запросом (раньше пусто);
 *  - parent_id > 0 — все детали расчёта (раньше пусто);
 *  - ids детали — сама деталь (раньше пусто);
 *  - условие расчёта (raschet_id) при этом остаётся: чужих строк нет.
 * Через мост чата ИИ (gtsAIBridge, режим ИИ) — тем же путём, что read_rows.
 *
 * Запуск: php tests/php/tree_parent_filter.php [raschet_id]   (MODX_ROOT, по умолчанию дев modx28)
 */
define('MODX_API_MODE', true);
require (getenv('MODX_ROOT') ?: 'V:/OSPanel/home/modx28.loc/public') . '/index.php';
$modx->setLogLevel(modX::LOG_LEVEL_FATAL);

$fail = 0;
function check($name, $ok, $extra = '')
{
    global $fail;
    echo ($ok ? 'OK   ' : 'FAIL ') . $name . ($extra !== '' ? '  [' . $extra . ']' : '') . "\n";
    if (!$ok) $fail++;
}

if (!is_file(MODX_CORE_PATH . 'components/gtsai/classes/bridge.class.php') || !$modx->getObject('gtsAPITable', ['table' => 'gsRaschetProduct'])) {
    echo "SKIP: нужны gtsAI и таблица gsRaschetProduct (сайт m28)\n";
    exit(0);
}
$modx->user = $modx->getObject('modUser', ['username' => 'ai']) ?: $modx->getObject('modUser', 1);
$t = $modx->getTableName('gsRaschetProduct');
$rid = (int)($argv[1] ?? $modx->query("SELECT raschet_id FROM $t WHERE parent_id > 0 GROUP BY raschet_id HAVING COUNT(DISTINCT parent_id) > 1 ORDER BY raschet_id DESC LIMIT 1")->fetchColumn());
$roots = $modx->query("SELECT id FROM $t WHERE raschet_id = $rid AND parent_id = 0 AND product_type_id != 5")->fetchAll(PDO::FETCH_COLUMN);
$kids = $modx->query("SELECT id, parent_id FROM $t WHERE raschet_id = $rid AND parent_id > 0")->fetchAll(PDO::FETCH_KEY_PAIR);
$parents = array_values(array_unique($kids));
echo "расчёт $rid: корневых " . count($roots) . ", деталей " . count($kids) . "\n";
if (count($parents) < 2) { echo "Нужен расчёт с деталями у двух строк\n"; exit(1); }

require_once MODX_CORE_PATH . 'components/gtsai/classes/bridge.class.php';
$b = new gtsAIBridge($modx, ['write' => false]);
$scope = ['raschet_id' => $rid];
$read = function (array $req) use ($b, $scope) {
    $r = $b->read('gsRaschetProduct', $req + ['limit' => 1000], $scope, ['id', 'parent_id', 'raschet_id'], 'read');
    return isset($r['rows']) ? $r['rows'] : [];
};
$ids = function ($rows) { $x = array_map('intval', array_column($rows, 'id')); sort($x); return $x; };
$want = function ($list) { $x = array_map('intval', $list); sort($x); return $x; };

$r = $read([]);
check('без фильтра — только корневые', $ids($r) === $want($roots), count($r) . ' строк');

$p = $parents[0];
$r = $read(['filters' => ['parent_id' => ['value' => $p, 'matchMode' => 'equals']]]);
check('parent_id = X — дети одной строки', $ids($r) === $want(array_keys($kids, $p)), count($r) . ' строк');

$two = array_slice($parents, 0, 2);
$r = $read(['filters' => ['parent_id' => ['value' => $two, 'matchMode' => 'in']]]);
$exp = array_keys(array_filter($kids, function ($v) use ($two) { return in_array($v, $two); }));
check('parent_id in [X, Y] — дети двух строк одним запросом', $ids($r) === $want($exp), count($r) . ' строк');

$r = $read(['filters' => ['parent_id' => ['value' => 0, 'matchMode' => 'gt']]]);
check('parent_id > 0 — все детали расчёта', $ids($r) === $want(array_keys($kids)), count($r) . ' строк');
check('чужих расчётов нет', !array_diff(array_map('intval', array_column($r, 'raschet_id')), [$rid]));

$one = (int)array_key_first($kids);
$r = $read(['ids' => [$one]]);
check('ids детали — сама деталь', $ids($r) === [$one]);

echo $fail ? "\nПровалено: $fail\n" : "\nВсё прошло\n";
exit($fail ? 1 : 0);
