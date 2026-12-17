<?php
// php tests/php/multiautocomplete_period.php (PHP 7.4+, no database)
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__, 2) . '/core/components/gtsapi/api_controllers/traits/TableAutocompleteTrait.php';

$api = new class {
    use TableAutocompleteTrait;
    public $modx, $pdo, $config, $active = 11, $queries = [];
    public function __construct() { $this->modx = $this->pdo = $this; }
    public function addPackages($id) {}
    public function getTime() { return ''; }
    public function getPlaceholder($key) { return 0; }
    public function getObject($class, $where) {
        if ($class === 'Period' && $where === ['active' => 1]) return (object)['id' => $this->active];
        if ($class !== 'gtsAPITable') return null;
        $ac = $where['table'] === 'Period' ? ['limit'=>0, 'default_row'=>['active'=>1]] : ['limit'=>20];
        return (object)['package_id'=>1, 'class'=>'', 'properties'=>json_encode(['autocomplete'=>$ac])];
    }
    public function setConfig($config) { $this->config = $config; }
    public function run() {
        $class = $this->config['class'];
        $this->queries[] = $class;
        $rows = $class === 'Period' ? [['id'=>1,'label'=>'2016'],['id'=>11,'label'=>'2026'],['id'=>12,'label'=>'2027']]
            : [['id'=>7,'period_id'=>1],['id'=>8,'period_id'=>1]];
        $ids = $this->config['where'][$class.'.id:IN'] ?? [];
        return array_values(array_filter($rows, function ($row) use ($ids) { return !$ids || in_array($row['id'], $ids); }));
    }
};
$fields = ['order_id'=>['type'=>'multiautocomplete','table'=>'Orders', 'search'=>[
    'period_id'=>['table'=>'Period','default_row'=>true],
]]];
foreach ([11=>'2026',12=>'2027'] as $active=>$label) {
    $api->active = $active;
    foreach ([0, 7] as $order) {
        $api->queries = [];
        $result = $api->autocompletes($fields, [['order_id'=>$order]], 0)['order_id'];
        if (!$order && ($result['rows'] || in_array('Orders', $api->queries, true))) throw new RuntimeException('Unrequested orders loaded');
        if ($order && array_column($result['rows'], 'id') !== [$order]) throw new RuntimeException('Wrong order selection');
        $period = $result['searchFields']['period_id'];
        $labels = array_column($period['rows'], 'label', 'id');
        if (($labels[$active] ?? null) !== $label || ($period['default_value'] ?? null) !== $active) {
            throw new RuntimeException('Active period missing or overridden: ' . json_encode($labels));
        }
        if ($order && ($labels[$result['rows'][0]['period_id']] ?? null) !== '2016') throw new RuntimeException('Lost saved period');
    }
}
$plain = $api->autocomplete(['class'=>'Period','field'=>'period_id','limit'=>0], [['period_id'=>1]]);
if (array_column($plain['rows'],'id') !== [1]) throw new RuntimeException('Ordinary lookup no longer restricted');
echo "OK: active label, rollover, saved period, ordinary lookup\n";
