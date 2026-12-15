<?php
$root = isset($argv[1]) ? rtrim($argv[1], '/\\') : dirname(__DIR__, 2);
$source = file_get_contents($root . '/core/components/gtsapi/api_controllers/package.class.php');
$previous = -1;
foreach (['user_groups.resolver.php', 'permissions.resolver.php', 'media_sources.resolver.php'] as $resolver) {
    $needle = "\$vehicle->resolve('php', ['source' => \$this->config['resolvers'] . '" . $resolver . "'])";
    $position = strpos($source, $needle);
    if ($position === false || $position <= $previous) {
        fwrite(STDERR, 'FAIL: resolver dependency order: ' . $resolver . PHP_EOL);
        exit(1);
    }
    $previous = $position;
}
echo 'PASS: groups and policies are installed before MediaSource ACLs' . PHP_EOL;
