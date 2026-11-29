<?php
/** @var modX $modx */
/* @var array $scriptProperties */
//echo $_SERVER['REQUEST_URI'];exit();
switch ($modx->event->name) {
    case 'OnMODXInit':
        $gtsAPI = $modx->getService('gtsapi', 'gtsAPI', 
                $modx->getOption('gtsapi_core_path', $scriptProperties, $modx->getOption('core_path') . 'components/gtsapi/') . 'model/');
        if ($gtsAPI instanceof gtsAPI) {
            $gsPluginsCorePath = MODX_CORE_PATH . 'components/gtsapi/plugins/';
            $gtsAPIFieldTables = $modx->getIterator('gtsAPIFieldTable',['add_base'=>1]);
            $plugins = [];
            if($gtsAPIFieldTables && is_iterable($gtsAPIFieldTables)){
                foreach($gtsAPIFieldTables as $gtsAPIFieldTable){
                if(!$gtsAPITable = $modx->getObject('gtsAPITable',['table'=>$gtsAPIFieldTable->name_table])) continue;
                if(!$gtsAPIPackage = $modx->getObject('gtsAPIPackage',$gtsAPITable->package_id)) continue;
                $package = $gtsAPIPackage->name;
                if(empty($gtsAPITable->class)){
                    $class = $gtsAPITable->table;
                }else{
                    $class = $gtsAPITable->class;
                }
                if(!file_exists($gsPluginsCorePath .strtolower($class).'.map.inc.php')) continue;
                $plugins[$package][]['xpdo_meta_map'][$class] = 
                    require_once $gsPluginsCorePath .strtolower($class).'.map.inc.php';
                }
            }
            if(!empty($plugins) && is_array($plugins)){
                foreach ($plugins as $package => $plugins2) {
                    // Пакет класса подключаем заранее. Не все пакеты в extension_packages
                    // (totallog — нет), и loadClass без пути на каждый запрос писал в лог
                    // «Could not load class: TLItem from mysql.tlitem», хотя следующим
                    // вызовом с путём класс грузился нормально.
                    $pkg = strtolower($package);
                    $pkgModelPath = MODX_CORE_PATH . 'components/' . $pkg . '/model/';
                    if (!isset($modx->packages[$pkg]) && is_dir($pkgModelPath . $pkg)) {
                        $modx->addPackage($pkg, $pkgModelPath);
                    }
                    if(is_array($plugins2)){
                        foreach ($plugins2 as $plugin) {
                        // For legacy plugins
                        if (isset($plugin['xpdo_meta_map']) && is_array($plugin['xpdo_meta_map'])) {
                            $plugin['map'] = $plugin['xpdo_meta_map'];
                        }
                        if (isset($plugin['map']) && is_array($plugin['map'])) {
                            foreach ($plugin['map'] as $class => $map) {
                                // Ключ карты. На MODX 3 классы лежат под полным именем
                                // (MODX\Revolution\modResource), на MODX 2 — под коротким.
                                // loadClass возвращает нужное на обеих версиях; без этого
                                // на MODX 3 доп. поля в карту не попадали вообще.
                                $mapKey = $modx->loadClass($class);
                                if (!$mapKey || !isset($modx->map[$mapKey])) {
                                    $modx->loadClass($class, MODX_CORE_PATH . 'components/'.strtolower($package).'/'.'model/' .strtolower($package). '/');
                                    $mapKey = $modx->loadClass($class);
                                    if (!$mapKey) $mapKey = $class;
                                }
                                if (isset($modx->map[$mapKey]) && is_array($map)) {
                                    // В MODX 3 $modx->map — объект xPDOMap (ArrayAccess),
                                    // и менять вложенный элемент напрямую нельзя.
                                    // Читаем запись целиком, правим копию, пишем обратно —
                                    // так работает и с массивом MODX 2.
                                    $classMap = $modx->map[$mapKey];
                                    foreach ($map as $key => $values) {
                                        $classMap[$key] = array_merge(
                                            isset($classMap[$key]) ? (array)$classMap[$key] : [],
                                            $values
                                        );
                                    }
                                    $modx->map[$mapKey] = $classMap;
                                    //$modx->log(1,"loadMap ".print_r($classMap,1));
                                }
                            }
                        }
                        }
                    }
                }
            }
        }
    break;
    case 'OnLoadWebDocument':
        // Путь API для JS страницы (PVTables apiUrl()): window.gtsapi_api_path = "/gtsapi/"
        if ($modx->context->get('key') === 'mgr') break;
        $gtsAPI = $modx->getService('gtsapi', 'gtsAPI',
            $modx->getOption('gtsapi_core_path', $scriptProperties, $modx->getOption('core_path') . 'components/gtsapi/') . 'model/');
        if ($gtsAPI instanceof gtsAPI) {
            $modx->regClientStartupScript($gtsAPI->apiPathScript(), true);
        }
        break;
    case 'OnHandleRequest':
        $uri = explode('?',$_SERVER['REQUEST_URI']);
        $uri = explode('/',$uri[0]);
        // Путь API — настройка gtsapi_api_path (по умолчанию «gtsapi»; до gtsAPI 2.0.0 был «api»)
        $apiSegment = trim((string)$modx->getOption('gtsapi_api_path', null, 'gtsapi'), " /");
        if ($apiSegment === '' || strpos($apiSegment, '/') !== false) $apiSegment = 'gtsapi';
        // Адрес, который не зависит от настройки: внешнее приложение знает только сайт и спрашивает
        // путь API запросом GET <сайт>/?gtsapi_api_path → {"api_path":"/gtsapi/"}. Корень с параметром
        // всегда доходит до index.php (/.well-known/ Apache и nginx часто отдают статикой).
        // Ответ не JSON (страница сайта) — сайт на gtsAPI < 2.0.0, путь «/api/».
        if (isset($_GET['gtsapi_api_path']) && count($uri) === 2 && $uri[1] === '') {
            header('Content-Type: application/json; charset=utf-8');
            header('Access-Control-Allow-Origin: *');
            header('Cache-Control: max-age=300');
            exit(json_encode([
                'api_path' => rtrim((string)$modx->getOption('base_url', null, '/'), '/') . '/' . $apiSegment . '/',
            ], JSON_UNESCAPED_SLASHES));
        }
        if(isset($uri[1]) && $uri[1] === $apiSegment){
            // Перехват ФАТАЛЬНЫХ ошибок (исчерпание памяти, max_execution_time,
            // parse) — try/catch их НЕ ловит. Пишем в лог, чтобы найти источник 500.
            register_shutdown_function(function() use ($modx, $uri) {
                $e = error_get_last();
                if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR])) {
                    $modx->log(modX::LOG_LEVEL_ERROR,
                        '[gtsAPI plugin] FATAL: ' . $e['message'] .
                        ' in ' . $e['file'] . ':' . $e['line'] .
                        ' | uri=' . implode('/', $uri) . ' | method=' . ($_SERVER['REQUEST_METHOD'] ?? '')
                    );
                }
            });

            /* @var gtsAPI $gtsAPI*/
            $gtsAPI = $modx->getService('gtsapi', 'gtsAPI', 
                $modx->getOption('gtsapi_core_path', $scriptProperties, $modx->getOption('core_path') . 'components/gtsapi/') . 'model/');
            if ($gtsAPI instanceof gtsAPI) {
                $start_time = microtime(true);
                try {
                    $resp = $gtsAPI->route($uri,$_SERVER['REQUEST_METHOD'],$_REQUEST);
                } catch (\Throwable $e) {
                    // Исключение/ошибка маршрутизации — пишем трассировку в лог
                    // и отдаём JSON с сообщением вместо «голого» 500.
                    $modx->log(modX::LOG_LEVEL_ERROR,
                        '[gtsAPI plugin] EXCEPTION: ' . $e->getMessage() .
                        ' in ' . $e->getFile() . ':' . $e->getLine() .
                        ' | uri=' . implode('/', $uri) . ' | method=' . $_SERVER['REQUEST_METHOD'] .
                        "\nTrace:\n" . $e->getTraceAsString()
                    );
                    $resp = ['success' => false, 'message' => 'Ошибка сервера: ' . $e->getMessage()];
                }

                header("Access-Control-Allow-Credentials: true");
                header("Access-Control-Allow-Origin: *");
                header("Access-Control-Allow-Methods: GET, POST, HEAD, OPTIONS, PUT, DELETE, PATCH");
                header('Access-Control-Allow-Headers: Content-Type, X-Requested-With, Authorization');
                $resp['time'] = number_format(round(microtime(true) - $start_time, 7), 7);
                // JSON_INVALID_UTF8_SUBSTITUTE — битые UTF-8 байты заменяются на U+FFFD
                // вместо тихого возврата false с пустым ответом. Параллельно лог,
                // чтобы найти источник битых данных.
                $json = json_encode($resp, JSON_INVALID_UTF8_SUBSTITUTE);
                if ($json === false) {
                    $modx->log(modX::LOG_LEVEL_ERROR,
                        '[gtsAPI plugin] json_encode failed: ' . json_last_error_msg() .
                        ' | uri=' . $uri
                    );
                    $json = json_encode([
                        'success' => false,
                        'message' => 'JSON encode error: ' . json_last_error_msg(),
                    ]);
                } elseif (json_last_error() !== JSON_ERROR_NONE) {
                    // Запросы прошли, но были битые байты — фиксируем чтобы найти источник
                    $modx->log(modX::LOG_LEVEL_ERROR,
                        '[gtsAPI plugin] json_encode warning (битый UTF-8 в данных): ' .
                        json_last_error_msg() . ' | uri=' . $uri
                    );
                }
                exit($json);
            }
        }
        break;
}
return '';
