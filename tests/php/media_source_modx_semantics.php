<?php
// Execute the real MODX policy evaluator with in-memory principals (no bootstrap/DB).
$site = $argv[1] ?? dirname(__DIR__, 4);
class xPDOObject {}
class modUser {
    public $sudo = false;
    public $attributes = [];
    public function get($key) { return $key === 'sudo' ? $this->sudo : null; }
    public function getAttributes($targets = null, $context = '') { return $this->attributes; }
}
class modX {
    const SESSION_STATE_INITIALIZED = 2;
    public $user;
    public function getSessionState() { return self::SESSION_STATE_INITIALIZED; }
    public function getDebug() { return false; }
    public function hasPermission($key) { return true; }
}
require $site . '/core/model/modx/modaccessibleobject.class.php';
class modAccessibleSimpleObject extends modAccessibleObject {}
require $site . '/core/model/modx/sources/modmediasource.class.php';
require ($argv[2] ?? dirname(__DIR__, 2)) . '/core/components/gtsapi/api_controllers/traits/MediaSourceAccessTrait.php';
class RealPolicySource extends modMediaSource {
    public function get($key, $format = null, $formatTemplate = null) { return null; }
    public $policy = [];
    public function findPolicy($context = '') { return $this->policy; }
}
class PolicyController { use MediaSourceAccessTrait; public $modx; public $source; }
$modx = new modX; $modx->user = new modUser;
$source = new RealPolicySource; $source->xpdo = $modx;
$controller = new PolicyController; $controller->modx = $modx; $controller->source = $source;
$failed = 0; $checks = 0;
foreach ([false, true] as $sudo) {
    foreach ([[], ['view' => true], ['view' => false], ['save' => true]] as $policy) {
        foreach ([[], ['view' => true], ['view' => false], ['save' => true]] as $grantPolicy) {
            foreach ([0, 10, 11] as $authority) {
                foreach ([7, 8] as $principal) {
                    $source->policy = ['sources.modAccessMediaSource' => [2 => [['principal' => 7, 'authority' => 10, 'policy' => $policy]]]];
                    $modx->user->sudo = $sudo;
                    $modx->user->attributes = ['sources.modAccessMediaSource' => [2 => [['principal' => $principal, 'authority' => $authority, 'policy' => $grantPolicy]]]];
                    foreach (['read' => 'view', 'update' => 'save'] as $action => $criterion) {
                        $expected = $source->checkPolicy($criterion);
                        $actual = $controller->checkFilePermissions($action);
                        $checks++;
                        if ($expected !== $actual) $failed++;
                    }
                }
            }
        }
    }
}
echo "$checks real MODX policy comparisons, $failed failures\n";
exit($failed ? 1 : 0);
