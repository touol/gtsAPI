<?php
// Run real gtsAPIFile get()/toArray() without MODX bootstrap, DB or production data.
$repository = $argv[1] ?? dirname(__DIR__, 2);
class xPDOSimpleObject {
    public $values = [];
    public function get($key, $format = null, $formatTemplate = null) { return $this->values[$key] ?? null; }
    public function toArray($prefix = '', $raw = false, $exclude = false, $related = false) { return $this->values; }
}
require $repository . '/core/components/gtsapi/model/gtsapi/gtsapifile.class.php';
class MetadataModx {
    public function getOption($key) { return 'https://example.test/'; }
}
class MetadataFile extends gtsAPIFile {
    public function __construct() { $this->modx = new MetadataModx; }
}
$file = new MetadataFile;
$file->values = ['source' => 2, 'class' => 'gsDocRevision', 'parent' => 42, 'url' => '', 'path' => 'documents/docUUID/revUUID/', 'file' => 'randomUUID.pdf', 'type' => 'pdf', 'size' => 123, 'createdon' => '2026-12-13 00:00:00', 'properties' => []];
$data = $file->toArray();
$checks = [
    $file->get('url') === '',
    $file->get('full_url') === 'https://example.test/',
    $data['full_url'] === 'https://example.test/',
    $data['path'] === $file->values['path'],
    $data['file'] === 'randomUUID.pdf',
    $data['thumbnail_url'] === '/assets/components/gtsapi/icons/pdf.svg',
];
$failures = count(array_filter($checks, function ($value) { return !$value; }));
echo count($checks) . " real gtsAPIFile metadata checks, $failures failures\n";
exit($failures ? 1 : 0);
