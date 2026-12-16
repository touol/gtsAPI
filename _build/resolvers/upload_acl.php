<?php
// Only migrate the configured invoice source on upgrade. Other fields are CLI-only.
$upgrade = isset($transport);
if ($upgrade) {
    if ($options[xPDOTransport::PACKAGE_ACTION] !== xPDOTransport::ACTION_UPGRADE) return true;
    $modx = $transport->xpdo;
    $invoice = (int)$modx->getOption('gtssnab_media_source');
    if (!$invoice) return true;
    $apply = true;
} else {
    if (PHP_SAPI !== 'cli') exit;
    require dirname(__DIR__, 4) . '/config.core.php';
    require MODX_CORE_PATH . 'model/modx/modx.class.php';
    $modx = new modX();
    $modx->initialize('web');
    $apply = in_array('--apply', $argv, true);
}
$reader = $modx->getObject('modAccessPolicy', ['name' => 'Media Source User']);
if (!$reader) throw new RuntimeException('Missing Media Source User');
$data = $reader->get('data');
if (isset($data['create']) || !empty($data['save']) || !empty($data['remove'])) {
    throw new RuntimeException('Custom reader policy: review manually');
}
$data['create'] = true;
$name = 'gtsAPI Source Upload';
$writer = $modx->getObject('modAccessPolicy', ['name' => $name]);
if ($writer && ($writer->get('data') != $data || $writer->get('template') != $reader->get('template'))) {
    throw new RuntimeException('Conflicting upload policy');
}
$fields = [
    'vk24snab_schet' => ['snab', 'snab_boss'],
    'gtssnab_schet' => ['snab', 'snab_boss'],
    'vk24otk_defect' => ['ОТК'],
    'emploer' => ['Отдел кадров'],
    'orgs2_spec' => ['Manager', 'Manager_boss', 'Менеджеры', 'Отдел кадров', 'manager', 'itr', 'hr'],
];
foreach ($fields as $sourceName => $groups) {
    if ($upgrade && !in_array($sourceName, ['vk24snab_schet', 'gtssnab_schet'], true)) continue;
    $source = $modx->getObject('sources.modMediaSource', ['name' => $sourceName]);
    if (!$source) continue;
    if ($upgrade && (int)$source->get('id') !== $invoice) continue;
    $props = $source->getPropertyList();
    $path = $props['basePath'] ?? '';
    if (!preg_match('~^assets/uploads/[a-z0-9_-]+(?:/[a-z0-9_-]+)*/?$~iD', $path)) continue;
    $seen = [];
    foreach ($groups as $groupName) {
        $group = $modx->getObject('modUserGroup', ['name' => $groupName]);
        if (!$group || isset($seen[$group->get('id')])) continue;
        $seen[$group->get('id')] = true;
        $acl = $modx->getObject('sources.modAccessMediaSource', [
            'target' => $source->get('id'), 'principal_class' => 'modUserGroup',
            'principal' => $group->get('id'), 'context_key' => '', 'policy' => $reader->get('id'),
        ]);
        if (!$acl) continue;
        if (!$upgrade) echo "$sourceName: $groupName -> $name\n";
        if (!$apply) continue;
        if (!$writer) {
            $writer = $modx->newObject('modAccessPolicy');
            $writer->fromArray(['name' => $name, 'template' => $reader->get('template'), 'data' => $data]);
            if (!$writer->save()) throw new RuntimeException('Cannot save upload policy');
        }
        $acl->set('policy', $writer->get('id'));
        if (!$acl->save()) throw new RuntimeException('Cannot save source ACL');
        $modx->log(modX::LOG_LEVEL_INFO, "[gtsAPI] $sourceName: $groupName -> $name");
    }
}
if ($apply) $modx->getCacheManager()->refresh(['acl' => []]);
return true;
