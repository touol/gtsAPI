<?php
// Isolated controller tests: no MODX bootstrap, database, or application data.
$repository = $argv[1] ?? dirname(__DIR__, 2);
require $repository . '/core/components/gtsapi/api_controllers/files.class.php';
require $repository . '/core/components/gtsapi/api_controllers/filegallery.class.php';

class AclObject {
    public $data;
    public $saved = false;
    public function __construct($data = []) { $this->data = $data; }
    public function get($key) { return isset($this->data[$key]) ? $this->data[$key] : null; }
    public function set($key, $value) { $this->data[$key] = $value; }
    public function toArray() { return $this->data; }
    public function save() { $this->saved = true; return true; }
    public function remove() { $this->saved = true; return true; }
    public function isImage() { return false; }
    public function initialized() { return true; }
    public function isMember($groups) { return false; }
    public function getAttributes($targets, $context) {
        if ($context !== 'mgr') throw new Exception('Wrong ACL context');
        return isset($this->data['attributes']) ? $this->data['attributes'] : [];
    }
}
class AclSource extends AclObject {
    public function getPropertyList() { return []; }
    public $reads = 0;
    public function findPolicy($context = '') { return $this->get('policies') ?: []; }
    public function getBasePath($path = '') { return $this->get('base'); }
    public function getObjectContents($path) { $this->reads++; return ['content' => 'fixture']; }
    public function createObject($path, $name, $content) { return $path . '/' . $name; }
    public function createContainer($name, $path) { return true; }
    public function updateObject($path, $content) { return true; }
    public function renameObject($path, $name) { return true; }
    public function removeObject($path) { return true; }
}
class AclQuery {
    public $where;
    public function where($where) { $this->where = $where; }
    public function sortby($a, $b) {}
    public function limit($a, $b) {}
}
class AclModx {
    public $user;
    public $sources;
    public $files;
    public $permissions = true;
    public $lastWhere;
    public function hasPermission($name) { return $this->user->get('sudo') || $this->permissions; }
    public function getObject($class, $id) { return $class === 'gtsAPIFile' ? ($this->files[$id] ?? null) : ($this->sources[$id] ?? null); }
    public function getCollection($class, $query = []) {
        if ($class !== 'gtsAPIFile') return $this->sources;
        if ($query instanceof AclQuery) { $this->lastWhere = $query->where; return []; }
        return [];
    }
    public function getCount($class, $where) { return 0; }
    public function newQuery($class) { return new AclQuery; }
}
class AclGallery extends fileGalleryAPIController {
    public function __construct($modx) { $this->modx = $modx; $this->config = ['internal_call' => true]; }
    public function initializeSource($id = null) { $this->source = $this->modx->sources[$id ?: 1] ?? null; return (bool)$this->source; }
}
class AclFiles extends filesAPIController {
    public function __construct($modx) { $this->modx = $modx; $this->config = ['internal_call' => true]; }
    public function initializeSource($id = 1) { $this->source = $this->modx->sources[$id] ?? null; return (bool)$this->source; }
    public function guard($path) { return $this->guardPath($path); }
    public function cache($download = false) { return $this->cacheHeaders($download); }
}

$root = sys_get_temp_dir() . '/gtsapi-acl-' . uniqid();
mkdir($root); mkdir($root . '/web'); mkdir($root . '/web/core'); mkdir($root . '/private'); mkdir($root . '/web/gallery');
define('MODX_BASE_PATH', $root . '/web/');
define('MODX_CORE_PATH', $root . '/web/core/');
$fail = 0; $checks = 0;
$check = function ($ok, $label) use (&$fail, &$checks) { $checks++; if (!$ok) { $fail++; echo "FAIL $label\n"; } };
try {
    $policy = ['list' => true, 'view' => true, 'create' => false, 'save' => false, 'remove' => false];
    $rule = ['principal' => 7, 'authority' => 10, 'policy' => $policy];
    $m = new AclModx;
    $m->user = new AclObject(['id' => 4]); $m->user->id = 4;
    $m->sources = [1 => new AclSource(['id' => 1, 'base' => $root . '/web/gallery']), 2 => new AclSource(['id' => 2, 'base' => $root . '/private', 'policies' => ['sources.modAccessMediaSource' => [2 => [$rule]]]])];
    $file = new AclObject(['id' => 20, 'source' => 2, 'path' => 'docs/', 'file' => 'fixture.txt', 'child' => 0]);
    $file->mediaSource = $m->sources[2]; $m->files = [20 => $file];
    $gallery = new AclGallery($m); $files = new AclFiles($m);
    foreach (['get', 'content', 'download', 'thumbnail'] as $action) {
        $r = $gallery->route([], '', 'GET', ['source' => 1, 'action' => $action], 20);
        $check(!$r['success'], "production denied $action with source spoofing");
    }
    foreach (['attach', 'detach', 'update', 'generate_thumbnails'] as $action) {
        $r = $gallery->route([], '', 'POST', ['source' => 1, 'action' => $action, 'file_id' => 20, 'parent' => 99, 'class' => 'gsDoc'], 20);
        $check(!$r['success'] && !$file->saved, "foreign private record denied $action");
    }
    $check(!$gallery->route([], '', 'DELETE', ['source' => 1], 20)['success'], 'delete denied');
    $gallery->route([], '', 'GET', ['action' => 'list'], null);
    $check($m->lastWhere['source:IN'] === [1], 'list and count exclude private sources');
    $check(!$gallery->route([], '', 'GET', ['source' => 2, 'action' => 'list'], null)['success'], 'explicit private list denied');
    $check(!$files->route([], '', 'GET', ['source' => 2, 'action' => 'content', 'path' => 'docs/a.txt'], null)['success'], 'direct private path denied');
    foreach (['upload', 'directory', 'rename', 'remove', 'update_content', 'create_file'] as $action) {
        $check(!$files->route([], '', 'POST', ['source' => 2, 'action' => $action, 'path' => 'docs/a.txt', 'name' => 'a.txt', 'newName' => 'b.txt', 'content' => 'no'], null)['success'], "private direct POST denied $action");
    }
    $check(!$gallery->route([], '', 'POST', ['source' => 2, 'action' => 'upload'], null)['success'], 'private gallery upload denied');
    $m->user->id = 0;
    foreach (['content', 'thumbnail', 'download'] as $action) $check(!$gallery->route(['authenticated' => 1], '', 'GET', ['action' => $action], 20)['success'], "anonymous rule denied $action");
    $m->user->id = 4;
    foreach (['manager', 'HR'] as $role) {
        $m->user->data['attributes'] = ['sources.modAccessMediaSource' => [2 => [$rule]]];
        foreach (['get', 'content', 'thumbnail'] as $action) $check((bool)$gallery->route([], '', 'GET', ['source' => 1, 'action' => $action], 20)['success'], "$role allowed $action on actual source");
        $check(!$gallery->route([], '', 'POST', ['source' => 1, 'action' => 'attach', 'file_id' => 20, 'parent' => 99, 'class' => 'gsDoc'], 20)['success'], 'read-only policy denies write');
    }
    $m->user->data['attributes']['sources.modAccessMediaSource'][2][0]['authority'] = 11;
    $check(!$gallery->getFileContent([], 20)['success'], 'role authority denied');
    $m->user->data['attributes'] = ['sources.modAccessMediaSource' => [2 => [$rule]]];
    $m->permissions = false;
    $check(!$gallery->getFileContent([], 20)['success'], 'file_view required even with source view');
    $m->user->data['sudo'] = true;
    $check((bool)$gallery->getFileContent([], 20)['success'], 'sudo allowed');
    $check($gallery->checkFilePermissions('download'), 'sudo download allowed');
    $m->permissions = true;
    $m->user->data['sudo'] = false;
    $m->sources[2]->data['policies']['sources.modAccessMediaSource'][2][0]['policy'] = array_fill_keys(['view', 'list', 'create', 'save', 'remove'], true);
    $m->user->data['attributes'] = $m->sources[2]->data['policies'];
    foreach (['attach', 'detach', 'update'] as $action) {
        $check((bool)$gallery->route([], '', 'POST', ['source' => 1, 'action' => $action, 'file_id' => 20, 'parent' => 99, 'class' => 'gsDoc'], 20)['success'], "writer allowed $action");
    }
    foreach (['directory', 'rename', 'remove', 'update_content', 'create_file'] as $action) {
        $check((bool)$files->route([], '', 'POST', ['source' => 2, 'action' => $action, 'path' => 'docs/a.txt', 'name' => 'a.txt', 'newName' => 'b.txt', 'content' => 'fixture'], null)['success'], "writer direct path allowed $action");
    }
    $files->source = $m->sources[2];
    $check($files->checkFilePermissions('upload'), 'writer upload allowed');
    mkdir(MODX_BASE_PATH . 'assets'); mkdir(MODX_BASE_PATH . 'assets/uploads');
    $uploads = MODX_BASE_PATH . 'assets/uploads/schet'; mkdir($uploads);
    try {
        $files->source = clone $m->sources[2];
        $files->source->data['base'] = $uploads;
        $files->source->data['policies']['sources.modAccessMediaSource'][2][0]['policy'] = ['view' => true, 'list' => true, 'create' => true];
        $url = '/assets/uploads/schet/2026/12/photo.jpg';
        $check($files->checkFilePermissions('upload') && !$files->checkFilePermissions('save'), 'append only photo policy');
        $check(($files->success('', ['url' => $url])['data']['url'] ?? null) === $url, 'PVTables gets final photo URL');
        $files->source->data['name'] = 'gsdoc_documents';
        $check(!isset($files->success('', ['url' => $url])['data']['url']), 'gsDoc hidden even in uploads');
    } finally {
        $files->source = $m->sources[2];
        rmdir($uploads); rmdir(MODX_BASE_PATH . 'assets/uploads'); rmdir(MODX_BASE_PATH . 'assets');
    }
    $check($files->checkFilePermissions('download'), 'writer download allowed');
    $files->source = $m->sources[2];
    foreach (['docs/a.txt', 'new/deep/a.txt', '/docs/a.txt'] as $path) $check($files->guard($path) === true, "private outside webroot allowed $path");
    foreach (['../web/core/config.inc.php', '..\\web\\core\\config.inc.php', 'C:/secret', "bad\0name"] as $path) $check($files->guard($path) !== true, "unsafe path rejected $path");
    $files->source = $m->sources[1]; $check($files->guard('public.jpg') === true, 'public gallery allowed');
    $files->source = new AclSource(['base' => MODX_BASE_PATH]); $check($files->guard('core/config.inc.php') !== true, 'webroot source denied');
    $files->source = new AclSource(['base' => MODX_CORE_PATH]); $check($files->guard('config.inc.php') !== true, 'core source denied');
    $files->source = $m->sources[2];
    if (@symlink($root . '/web/core', $root . '/private/escape')) {
        $check($files->guard('escape/config.inc.php') !== true, 'symlink escape denied'); unlink($root . '/private/escape');
    } elseif (DIRECTORY_SEPARATOR === '\\') {
        exec('cmd /c mklink /J ' . escapeshellarg(str_replace('/', '\\', $root . '/private/escape')) . ' ' . escapeshellarg(str_replace('/', '\\', $root . '/web/core')) . ' 2>&1', $output, $code);
        if ($code !== 0) throw new Exception('Could not create junction fixture: ' . implode(' ', $output));
        $check($files->guard('escape/config.inc.php') !== true, 'junction escape denied');
        rmdir($root . '/private/escape');
    } else { throw new Exception('Could not create symlink fixture'); }
    // Owner-managed source: create=true must never turn generic APIs into an append bypass.
    foreach (['gsdoc_documents', 'gsdoc_internal_documents'] as $sourceName) {
        $m->sources[2]->data['name'] = $sourceName;
        $m->sources[2]->data['policies']['sources.modAccessMediaSource'][2][0]['policy'] = ['list' => true, 'view' => true, 'create' => true, 'save' => false, 'remove' => false];
        $m->user->data['attributes'] = $m->sources[2]->data['policies'];
        $file->data['class'] = 'gsDocRevision'; $file->saved = false;
        foreach (['get', 'content', 'thumbnail'] as $action) {
            $response = $gallery->route([], '', 'GET', ['source' => 1, 'action' => $action], 20);
            $check((bool)$response['success'], "$sourceName manager read $action");
            if ($action === 'get') $check(!array_intersect(['path', 'file', 'url', 'full_url', 'thumbnail_url', 'trumb', 'properties'], array_keys($response['data'])), 'private metadata strips unsafe fields');
            if ($action === 'content') $check($response['data']['path'] === '', 'private content hides storage path');
            if ($action === 'thumbnail') $check($response['data']['full_url'] === '' && $response['data']['thumbnail_url'] === '', 'private thumbnail retains keys without fabricated urls');
        }
        foreach (['upload', 'directory', 'rename', 'remove', 'update_content', 'create_file'] as $action) {
            $check(!$files->route([], '', 'POST', ['source' => 2, 'action' => $action, 'path' => 'documents/doc/rev/', 'name' => 'random.pdf', 'newName' => 'other', 'content' => 'malicious'], null)['success'], "$sourceName direct $action denied");
        }
        foreach (['upload', 'attach', 'detach', 'update', 'generate_thumbnails'] as $action) {
            $check(!$gallery->route([], '', 'POST', ['source' => 1, 'action' => $action, 'class' => 'gsDocRevision', 'parent' => 99, 'file_id' => 20], 20)['success'] && !$file->saved, "$sourceName reserved $action denied with spoofing");
        }
        $files->source = $m->sources[2];
        $check(in_array('Cache-Control: private, no-store, max-age=0', $files->cache(true), true) && !in_array('Pragma: public', $files->cache(true), true), 'private downloads never public-cache');
        $check(in_array('Pragma: no-cache', $files->cache(), true), 'private content/thumbnail no-cache');
        $response = $files->success('', ['files' => [['name' => 'safe', 'url' => '/private/fake', 'path' => '/private/physical', 'thumb' => '/private/fake']], 'baseUrl' => '/private/']);
        $check($response['data'] === ['files' => [['name' => 'safe']]], 'direct files metadata strips private paths and urls');
        $m->user->data['sudo'] = true;
        $check(!$files->checkFilePermissions('upload') && !$files->checkFilePermissions('remove'), 'owner-managed generic writes denied even sudo');
        $check(!$gallery->detachFile(['file_id' => 20])['success'], 'reserved owner remains immutable even sudo');
        $m->user->data['sudo'] = false;
    }
    $file->data['source'] = 1; $file->data['class'] = 'modResource';
    foreach (['upload', 'attach', 'update'] as $action) {
        $check(!$gallery->route([], '', 'POST', ['source' => 1, 'action' => $action, 'class' => 'gsDocRevision', 'parent' => 99, 'file_id' => 20], 20)['success'], "public source cannot assign reserved owner via $action");
    }
    $files->source = $m->sources[1];
    $check($files->cache() === [] && in_array('Pragma: public', $files->cache(true), true), 'public cache compatibility retained');
    $file->data['url'] = '/gallery/fixture.txt'; $file->data['full_url'] = 'https://example.test/gallery/fixture.txt';
    $response = $gallery->getFile([], 20);
    $check($response['data']['url'] === $file->data['url'] && $response['data']['path'] === $file->data['path'], 'public gallery metadata unchanged');
    unset($m->sources[2]->data['name']);
    $files->source = $m->sources[2];
    file_put_contents($root . '/private/existing.txt', 'immutable fixture');
    try {
        $response = $files->createFile(['path' => '/', 'name' => 'existing.txt', 'content' => 'overwrite']);
        $check(!$response['success'] && file_get_contents($root . '/private/existing.txt') === 'immutable fixture', 'create permission cannot overwrite existing bytes without save');
        $_FILES = ['upload' => ['name' => 'existing.txt']];
        $response = $files->uploadFile(['path' => '/']);
        $check(!$response['success'] && file_get_contents($root . '/private/existing.txt') === 'immutable fixture', 'upload permission cannot overwrite existing bytes without save');
        $_FILES = [];
    } finally { unlink($root . '/private/existing.txt'); }
} finally {
    rmdir($root . '/web/gallery'); rmdir($root . '/private'); rmdir($root . '/web/core'); rmdir($root . '/web'); rmdir($root);
}
echo "$checks checks, $fail failures\n";
exit($fail ? 1 : 0);
