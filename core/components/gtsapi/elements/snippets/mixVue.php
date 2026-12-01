<?php
/** @var modX $modx */
/** @var array $scriptProperties */
$name_lower = strtolower($app);
$debug = false;
$vapi = 9;

// config может прийти массивом (вызов из Fenom: 'config'=>['module'=>'TLUser'])
// или строкой JSON (обычный вызов MODX: &config=`{"module":"TLUser"}`).
// Второй случай — единственный доступный на сайте без pdoParser, и раньше он
// молча игнорировался: приложение стартовало без конфигурации.
if (isset($config) && !is_array($config)) {
    $decoded = json_decode(trim((string)$config), true);
    if (is_array($decoded)) {
        $config = $decoded;
    } else {
        $modx->log(modX::LOG_LEVEL_ERROR,
            '[mixVue] параметр config не разобран как JSON: ' . json_last_error_msg() . '; получено: ' . $config);
        unset($config);
    }
}

// Проверяем параметр enableSSR
$enableSSR = !empty($enableSSR) ? (bool)$enableSSR : false;

// Проверяем параметр enableCache
if (isset($enableCache)) {
    // Если enableCache = 0 или '0' или 'false' или false то false
    $enableCache = !in_array($enableCache, [0, '0', 'false', false], true);
} else {
    $enableCache = true; // по умолчанию true
}
// $dev_path = 'http://'.$modx->getOption('http_host')
//     . ':'
//     . '3000/';
// if($debug_mode = $modx->getOption('gtsapi_debug_mode',null,false)){
//     if($pf = @fsockopen($modx->getOption('http_host'),3000, $err, $err_string, 1))
//     {
//         // $debug = true;
//         fclose($pf);
//         $checkdebug = file_get_contents('http://'.$modx->getOption('http_host').':3000/public/checkdebug.txt');
//         if($checkdebug == $name_lower) $debug = true;
//     }
// }
// $modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/'.'css/web/primevue/lara-light-green/theme.css');
// $modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/'.'css/web/primevue/primeflex.min.css');
// $modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/css/web/primeicons/primeicons.min.css');
// PK таблицы modx_transport_packages = signature, поэтому без sortby getObject
// берёт первую (старую) версию пакета — её updated фиксирован, ?v=... не обновляется.
// Берём актуальную по updated DESC.
$c = $modx->newQuery('transport.modTransportPackage');
$c->where(['package_name:LIKE' => '%gtsapi%']);
$c->sortby('updated', 'DESC');
$c->limit(1);
if($package = $modx->getObject('transport.modTransportPackage', $c)) {
    $vapi = strtotime($package->updated);
}
$modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/js/web/pvtables/pvtables.css?v='.$vapi);

// Тема и схема по умолчанию (gtsapi_theme_default / gtsapi_scheme_default)
// применяются и без вызова gtsTheme в шаблоне: сниппет вызывается в режиме
// widget=0 — только CSS темы и ранний скрипт, без переключателя.
// Отключается настройкой gtsapi_theme_auto = 0.
if ($modx->getOption('gtsapi_theme_auto', null, true)
    && !$modx->getPlaceholder('gtsapi_theme_applied')
    && $modx->getObject('modSnippet', ['name' => 'gtsTheme'])) {
    $modx->runSnippet('gtsTheme', ['widget' => 0]);
}

if(!$debug){
    if($_SERVER['SERVER_PORT'] == 80){
        $http1 = "http";
    }else if($_SERVER['SERVER_PORT'] == 443){
        $http1 = "https";
    }

    // от корня сайта, без схемы и хоста: страница кэшируется, а у сайта бывает несколько адресов (дев modx.pl и
    // dev.vk-24.ru по https) — с хостом в кэш попадал адрес первого открывшего, у остальных скрипты не грузились
    $assets_gtsapi_url = $modx->getOption('assets_url').'components/gtsapi/';
    $imports = [];
    if($load_vue = $modx->getOption('gtsapi_load_vue',null,true)){
        // Сборка Vue: prod (147 КБ) или dev (478 КБ, с предупреждениями в консоли).
        // Обе с компилятором шаблонов — он нужен и на проде: на нём держатся
        // динамические шаблоны (экшены и колонки PVTables приходят строками из
        // конфига таблицы, vue3-runtime-template-next, чанки Fenom). Компилятора
        // нет только у runtime-сборок (vue.runtime.*) — их сюда ставить нельзя.
        $vue_file = $modx->getOption('gtsapi_vue_build', null, 'prod') === 'dev'
            ? 'vue.esm-browser.js'
            : 'vue.esm-browser.prod.js';
        $imports['imports']['vue'] = $assets_gtsapi_url.'js/web/'.$vue_file;
        $pvtables_path = $modx->getOption('assets_path').'components/gtsapi/js/web/pvtables/';
        $imports['imports']['pvtables/dist/pvtables'] = $assets_gtsapi_url.'js/web/pvtables/pvtables.js?v='.$vapi;
    }
    
    if(!empty($imports)){
        $modx->regClientHTMLBlock(
            '<script type="importmap">
            '.json_encode($imports).'
            </script>'
        );
    }

    $v = 0;
    $c2 = $modx->newQuery('transport.modTransportPackage');
    $c2->where(['package_name:LIKE' => $name_lower]);
    $c2->sortby('updated', 'DESC');
    $c2->limit(1);
    if($package = $modx->getObject('transport.modTransportPackage', $c2)) {
        $v = strtotime($package->installed);
    }
    $assets_url = $modx->getOption('assets_url').'components/'
        .$name_lower.'/';
    // CSS подключаем, только если он собран. У приложения без своих стилей
    // (например gsRaschets) vite не кладёт main.css вовсе, а ссылка всё равно
    // ставилась — на каждой странице висел красный 404 в консоли, за которым
    // потом ищут несуществующую поломку.
    $assets_path = $modx->getOption('assets_path').'components/'.$name_lower.'/';
    if (is_file($assets_path.'web/css/main.css')) {
        $modx->regClientCSS($assets_url.'web/css/main.css?v='.$v);
    }
    if(isset($config) and is_array($config)){
        $modx->regClientHTMLBlock(
            '<script>
                let '.$name_lower.'Configs ='.json_encode($config).'
            </script>'
        );
    }
    $modx->regClientHTMLBlock(
        '<script type="module" src="'.$assets_url.'web/js/main.js?v='.$v.'"></script>'
    );
}
// else{
//     $modx->regClientHTMLBlock(
//         '<script type="module" src="'.$dev_path.'@vite/client"></script>'
//     );
//     $modx->regClientHTMLBlock(
//         '<script type="module" src="'.$dev_path.'src/main.js"></script>'
//     );
// }
// SSR рендеринг если включен параметр enableSSR
if ($enableSSR) {
    try {
        // Подключаем класс SSR рендерера
        $rendererPath = $modx->getOption('core_path') . 'components/gtsapi/classes/VueNodeSSRRenderer.class.php';
        if (file_exists($rendererPath)) {
            require_once $rendererPath;
            
            // Создаем рендерер с параметром кэширования
            $ssrRenderer = new VueNodeSSRRenderer($modx, $enableCache);
            
            // Подготавливаем конфигурацию для SSR
            $ssrConfig = isset($config) && is_array($config) ? $config : [];
            $ssrConfig['appName'] = $name_lower;
            
            // Рендерим компонент на сервере
            $ssrHtml = $ssrRenderer->render($app, $ssrConfig);
            
            // Добавляем данные для гидратации
            if (isset($config) && is_array($config)) {
                $modx->regClientHTMLBlock(
                    '<script>
                        window.__SSR_DATA__ = ' . json_encode($config) . ';
                    </script>'
                );
            }
            
            // Добавляем скрипт для гидратации
            $modx->regClientHTMLBlock(
                '<script type="module">
                    // Ждем загрузки DOM
                    document.addEventListener("DOMContentLoaded", function() {
                        // Гидратация Vue приложения
                        if (window.Vue && window.__SSR_DATA__) {
                            const app = Vue.createApp({
                                data() {
                                    return window.__SSR_DATA__ || {};
                                },
                                mounted() {
                                    console.log("Vue app hydrated successfully");
                                }
                            });
                            app.mount("#' . $name_lower . '");
                        }
                    });
                </script>'
            );
            
            // Очищаем рендерер
            $ssrRenderer->cleanup();
            
            return $ssrHtml;
            
        } else {
            $modx->log(modX::LOG_LEVEL_ERROR, 'VueSSRRenderer class not found: ' . $rendererPath);
        }
        
    } catch (Exception $e) {
        $modx->log(modX::LOG_LEVEL_ERROR, 'SSR rendering failed: ' . $e->getMessage());
        
        // Для отладки - показываем ошибку в HTML комментарии
        $errorComment = '<!-- SSR Error: ' . htmlspecialchars($e->getMessage()) . ' -->';
        
        // Fallback к обычному клиентскому рендерингу
        // Если компонент использует внешние зависимости (pvtables и т.д.), 
        // которые недоступны в Node.js, просто продолжаем с клиентским рендерингом
        
        // Возвращаем div с ошибкой для отладки
        return $errorComment . '<div id="'.$name_lower.'"></div>';
    }
}

return '<div id="'.$name_lower.'"></div>';
