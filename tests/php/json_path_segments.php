<?php
// php tests/php/json_path_segments.php [installed]; CRUD uses in-memory fixtures only.
define('MODX_API_MODE', true);
require (getenv('MODX_ROOT') ?: 'V:/OSPanel/home/modx.pl/public') . '/index.php';
$modx->setLogLevel(modX::LOG_LEVEL_ERROR);
$controller = ($argv[1] ?? '') === 'installed'
    ? MODX_CORE_PATH . 'components/gtsapi/api_controllers/json_table.class.php'
    : dirname(__DIR__, 2) . '/core/components/gtsapi/api_controllers/json_table.class.php';
require_once $controller;

class JsonPathFixtureController extends jsonTableAPIController
{
    public $fixture;
    public function __construct() {}
    public function getJSON($rule, $request) {
        return $this->success('', ['json' => $this->fixture->json, 'obj' => $this->fixture, 'where' => []]);
    }
    public function run_triggers(&$rule, $type, $method, &$fields, $object_old = [], &$object_new = [], $object = null, $internal_action = '') {
        return $this->success();
    }
    public function aplyFilters($rule, $filters) { return []; }
    public function addDefaultFields($rule, $request) { return []; }
    public function autocompletes($fields, $rows0, $offset) { return []; }
}

$fail = 0;
$check = function ($ok, $msg) use (&$fail) {
    echo ($ok ? 'OK   ' : 'FAIL ') . $msg . PHP_EOL;
    if (!$ok) $fail++;
};
$cases = [
    ['3.reiki.{shina}', [3, 'reiki', '30/Ленск(з.т.)'], ['shina' => '30/Ленск(з.т.)']],
    ['{type}.reiki.{shina}', [1, 'reiki', '20/plain'], ['type' => 1, 'shina' => '20/plain']],
    ['3.reiki.30', [3, 'reiki', 30], []],
    ['{type}.reiki.{shina}', [0, 'reiki', 'a.b.c'], ['type' => 0, 'shina' => 'a.b.c']],
    ['root.{branch}.reiki.pre-{shina}', ['root', 'a.b', 'reiki', 'pre-c.d'], ['branch' => 'a.b', 'shina' => 'c.d']],
    ['root.{missing}', ['root', '{missing}'], []],
    ['root.{shina}', ['root', ''], ['shina' => '']],
    ['root.{shina}', ['root', '{shina}'], ['shina' => null]],
    ['', [], []],
];
foreach ($cases as [$template, $keys, $values]) {
    // Exercise both supported filter representations.
    foreach (['value', 'constraints'] as $format) {
        $request = ['filters' => []];
        foreach ($values as $key => $value) {
            $filter = ['value' => $value, 'matchMode' => 'equals'];
            $request['filters'][$key] = $format === 'value' ? $filter : ['operator' => 'and', 'constraints' => [$filter]];
        }
        $initial = [['id' => 1, 'name' => 'original.value'], ['id' => 2, 'name' => 'keep.value']];
        $json = $initial;
        foreach (array_reverse($keys) as $key) $json = [$key => $json];
        if ($keys) $json['untouched'] = [['id' => 99, 'name' => 'sibling.value']];
        $ctl = new JsonPathFixtureController();
        $ctl->fixture = new class($json) {
            public $json;
            public function __construct($json) { $this->json = $json; }
            public function set($field, $value) { $this->json = json_decode($value, true); }
            public function save() { return true; }
        };
        $rule = ['properties' => ['json_path' => ['key' => $template, 'field' => 'json_data'], 'fields' => ['name' => []]]];
        $label = ($template ?: '<root>') . ' / ' . $format;
        $r = $ctl->read($rule, $request, 'read');
        $check($r['success'] && $r['data']['rows'] === $initial, "$label read");
        $expected = $json;
        $target =& $expected;
        foreach ($keys as $key) $target =& $target[$key];
        $target[0]['name'] = 'updated.value';
        $r = $ctl->update($rule, $request + ['id' => 1, 'name' => 'updated.value'], 'update');
        $check($r['success'] && $ctl->fixture->json === $expected, "$label update preserves siblings");
        $target[] = ['name' => 'created.value', 'id' => 3];
        $r = $ctl->create($rule, $request + ['name' => 'created.value'], 'create');
        $check($r['success'] && $ctl->fixture->json === $expected, "$label create uses existing max id");
        unset($target[0]);
        $r = $ctl->delete($rule, $request + ['ids' => '1'], 'delete');
        $check($r['success'] && $ctl->fixture->json === $expected, "$label delete preserves siblings");
        unset($target);
    }
}
exit($fail ? 1 : 0);
