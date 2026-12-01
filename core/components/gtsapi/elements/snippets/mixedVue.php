<?php
/** @var modX $modx */
/** @var array $scriptProperties */
$name_lower = strtolower($app);
$debug = false;
$dev_path = 'http://'.$modx->getOption('http_host')
    . ':'
    . '3000/';
if($debug_mode = $modx->getOption('gtsapi_debug_mode',null,false)){
    if($pf = @fsockopen($modx->getOption('http_host'),3000, $err, $err_string, 1))
    {
        // $debug = true;
        fclose($pf);
        $checkdebug = file_get_contents('http://'.$modx->getOption('http_host').':3000/public/checkdebug.txt');
        if($checkdebug == $name_lower) $debug = true;
    }
}
$modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/'.'css/web/primevue/lara-light-green/theme.css');
$modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/'.'css/web/primevue/primeflex.min.css');
$modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/css/web/primeicons/primeicons.min.css');
// $modx->regClientCSS($modx->getOption('assets_url').'components/gtsapi/js/web/pvtables/style.css');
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
        $imports['imports']['axios'] = $assets_gtsapi_url.'js/web/axios.min.js';
        //$imports['imports']['../ru.json'] = $assets_gtsapi_url.'js/web/primevue/ru.json';
        $primevue_path = $modx->getOption('assets_path').'components/gtsapi/js/web/primevue/';
        if(file_exists($primevue_path.'importmaps.json')){
            $importmaps = json_decode(file_get_contents($primevue_path.'importmaps.json'),1);
            if(is_array($importmaps)){
                foreach($importmaps as $k=>$v){
                    $imports['imports'][$k] = $assets_gtsapi_url.'js/web/primevue/'.$v;
                }
            }
        }
        // $pvtables_path = $modx->getOption('assets_path').'components/gtsapi/js/web/pvtables/';
        // if(file_exists($primevue_path.'importmaps.json')){
        //     $importmaps = json_decode(file_get_contents($pvtables_path.'importmaps.json'),1);
        //     if(is_array($importmaps)){
        //         foreach($importmaps as $k=>$v){
        //             $imports['imports'][$k] = $assets_gtsapi_url.'js/web/pvtables/'.$v;
        //         }
        //     }
        // }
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
        $v = strtotime($package->updated);
    }
    $assets_url = $modx->getOption('assets_url').'components/'
        .$name_lower.'/';
    $modx->regClientCSS($assets_url.'web/css/main.css?v='.$v);
    $modx->regClientHTMLBlock(
        '<script type="module" src="'.$assets_url.'web/js/main.js?v='.$v.'"></script>'
    );
}else{
    $modx->regClientHTMLBlock(
        '<script type="module" src="'.$dev_path.'@vite/client"></script>'
    );
    $modx->regClientHTMLBlock(
        '<script type="module" src="'.$dev_path.'src/main.js"></script>'
    );
}
return '<div id="'.$name_lower.'"></div>';
