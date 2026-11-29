<?php

class gtsAPI
{
    /** @var modX $modx */
    public $modx;

    /** @var pdoFetch $pdoTools */
    public $pdo;

    /** @var array() $config */
    public $config = array();


    /**
     * @param modX $modx
     * @param array $config
     */
    function __construct(modX &$modx, array $config = [])
    {
        $this->modx =& $modx;
        $corePath = MODX_CORE_PATH . 'components/gtsapi/';
        $assetsUrl = MODX_ASSETS_URL . 'components/gtsapi/';

        $this->config = array_merge([
            'corePath' => $corePath,
            'modelPath' => $corePath . 'model/',
            // 'processorsPath' => $corePath . 'processors/',
            // 'customPath' => $corePath . 'custom/',

            // 'connectorUrl' => $assetsUrl . 'connector.php',
            // 'assetsUrl' => $assetsUrl,
            // 'cssUrl' => $assetsUrl . 'css/',
            // 'jsUrl' => $assetsUrl . 'js/',
        ], $config);

        $this->modx->addPackage('gtsapi', MODX_CORE_PATH . 'components/gtsapi/model/');
        $this->modx->lexicon->load('gtsapi:default');
        // $this->modx->addPackage('tsklad', MODX_CORE_PATH.'components/tsklad/model/');
        // $this->modx->addPackage('gtsbalance', MODX_CORE_PATH.'components/gtsbalance/model/');

        if ($this->pdo = $this->modx->getService('pdoFetch')) {
            $this->pdo->setConfig($this->config);
        }
        require_once 'jwt_utils.php';
    }

    /**
     * Каталог библиотеки PHPExcel (со слэшем на конце) или '' если её нет.
     *
     * Библиотека вынесена из getTables в самостоятельный пакет PHPExcel: одна копия
     * на сайт вместо копии в каждом компоненте. Порядок поиска:
     *   1. настройка phpexcel_path — пакет PHPExcel ставит её на себя,
     *      руками можно указать любой другой каталог;
     *   2. core/components/phpexcel/ — на случай, если настройку затёрли;
     *   3. старая копия внутри getTables — сайты, где пакет ещё не поставлен,
     *      продолжают выгружать Excel как раньше.
     *
     * @param modX $modx
     * @return string
     */
    public static function phpExcelPath(modX $modx)
    {
        $candidates = [];
        if ($path = $modx->getOption('phpexcel_path', null, '')) {
            $candidates[] = rtrim(str_replace('[[+core_path]]', MODX_CORE_PATH, $path), '/\\') . '/';
        }
        $candidates[] = MODX_CORE_PATH . 'components/phpexcel/';
        $candidates[] = MODX_CORE_PATH . 'components/gettables/vendor/PHPOffice/';

        foreach ($candidates as $dir) {
            if (is_file($dir . 'PHPExcel.php')) {
                return $dir;
            }
        }

        return '';
    }

    /**
     * Initializes component into different contexts.
     *
     * @param string $ctx The context to load. Defaults to web.
     * @param array $scriptProperties Properties for initialization.
     *
     * @return bool
     */
    public function initialize($ctx = 'web', $scriptProperties = array())
    {
        $this->config = array_merge($this->config, $scriptProperties);

        $this->config['pageId'] = $this->modx->resource->id;

        switch ($ctx) {
            case 'mgr':
                break;
            default:
                if (!defined('MODX_API_MODE') || !MODX_API_MODE) {

                    $config = $this->makePlaceholders($this->config);
                    if ($css = $this->modx->getOption('gtsapi_frontend_css')) {
                        $this->modx->regClientCSS(str_replace($config['pl'], $config['vl'], $css));
                    }

                    $config_js = preg_replace(array('/^\n/', '/\t{5}/'), '', '
                            gtsAPI = {};
                            gtsAPIConfig = ' . $this->modx->toJSON($this->config) . ';
                    ');


                    $this->modx->regClientStartupScript("<script type=\"text/javascript\">\n" . $config_js . "\n</script>", true);
                    if ($js = trim($this->modx->getOption('gtsapi_frontend_js'))) {

                        if (!empty($js) && preg_match('/\.js/i', $js)) {
                            $this->modx->regClientScript(str_replace($config['pl'], $config['vl'], $js));

                        }
                    }

                }

                break;
        }
        return true;
    }
    public function makePlaceholders($config)
    {
        $placeholders = [];
        foreach($config as $k=>$v){
            if(is_string($v)){
                $placeholders['pl'][] = "[[+$k]]";
                $placeholders['vl'][] = $v;
            }
        }
        return $placeholders;
    }
    public function auth_from_token(){
        if($jwt = get_bearer_token()){
            
            $table = $this->modx->getTableName('gtsAPIToken');
            $query= new xPDOCriteria($this->modx, 
                "SELECT * FROM {$table} WHERE `token` = :token AND `active` = 1 LIMIT 1", [
                ':token' => $jwt,
            ]);
            // $query->prepare();
            // return $this->error("Not found user! ".$query->toSQL());
            if ($query->prepare() && $query->stmt->execute()) {
                
                $gtsAPITokens = $query->stmt->fetchAll(PDO::FETCH_ASSOC);
                if(is_array($gtsAPITokens) and count($gtsAPITokens) == 1){
                    if($user = $this->modx->getObject('modUser', $gtsAPITokens[0]['user_id'])){
                        if(!is_jwt_valid($jwt, $user->salt)){
                            return $this->error("Not found user 1!");
                        }
                        if(strtotime($gtsAPITokens[0]['valid_till']) > time()){
                            $user->addSessionContext('web');
                            $this->modx->user = $user;
                            return $this->success($jwt);
                        }else{
                            return $this->error("Not found user! valid_till");
                        }
                    }
                    
                }
            }
        }
        return $this->success("Not found user! $jwt");
    }
    /**
     * Запросы админки gtsAPI (страница assets/components/gtsapi/admin.php в окне менеджера)
     * выполняются от имени пользователя менеджера. API работает в контексте web, и если в том же
     * браузере выполнен вход на сайт под другой учётной записью (например, покупателем), MODX
     * считает текущим его — админка получала «Not api permission groups!».
     * Признак — Referer со своего admin.php: чужой сайт подделать его не может, а без входа
     * в менеджер подмены нет.
     */
    protected function useManagerUserForAdminFrame()
    {
        $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
        if ($referer === '') {
            return;
        }
        $adminPath = rtrim((string)$this->modx->getOption('assets_url', null, MODX_ASSETS_URL), '/') . '/components/gtsapi/admin.php';
        $host = strtolower((string)parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST));
        if ((string)parse_url($referer, PHP_URL_PATH) !== $adminPath || strtolower((string)parse_url($referer, PHP_URL_HOST)) !== $host) {
            return;
        }
        $manager = $this->modx->getAuthenticatedUser('mgr');
        if ($manager && (!$this->modx->user || (int)$this->modx->user->get('id') !== (int)$manager->get('id'))) {
            $this->modx->user = $manager;
        }
    }

    /**
     * Сегмент пути API из настройки gtsapi_api_path («gtsapi»). Один сегмент: слеши срезаются,
     * пустое значение — умолчание. Плагин сравнивает с ним первый сегмент URL.
     */
    public static function apiPathSegment($modx)
    {
        $p = trim((string)$modx->getOption('gtsapi_api_path', null, 'gtsapi'), " /");
        if ($p === '' || strpos($p, '/') !== false) $p = 'gtsapi';
        return $p;
    }

    /** Путь API для страницы: «/gtsapi/» (с base_url сайта). */
    public function apiPath()
    {
        return rtrim((string)$this->modx->getOption('base_url', null, '/'), '/') . '/' . self::apiPathSegment($this->modx) . '/';
    }

    /** Скрипт для страницы: window.gtsapi_api_path. Ставит плагин (OnLoadWebDocument) и admin.php. */
    public function apiPathScript()
    {
        return '<script>window.gtsapi_api_path = ' . json_encode($this->apiPath(), JSON_UNESCAPED_SLASHES) . ';</script>';
    }

    /** Глубина вложенных route(): 0 — запрос браузера, >0 — компонент вызвал таблицу из PHP. */
    protected static $routeDepth = 0;

    /**
     * Точка входа API. Вызывается плагином на запрос браузера и компонентами из PHP
     * (печать, шапки, сводки). Вложенному вызову ставим internal_call: контроллер не
     * подмешивает тело HTTP-запроса браузера (иначе чужой api_action перебивал параметры
     * вызова, и печать NewSmena/gtsCraft вызывала саму себя) и не авторизуется по токену
     * заново (каждый раз addSessionContext — лишний Set-Cookie). Пользователь уже авторизован.
     */
    public function route($uri, $method, $request){
        $prevInternal = isset($this->config['internal_call']) ? $this->config['internal_call'] : false;
        $this->config['internal_call'] = self::$routeDepth > 0;
        self::$routeDepth++;
        try {
            return $this->routeDispatch($uri, $method, $request);
        } finally {
            self::$routeDepth--;
            $this->config['internal_call'] = $prevInternal;
        }
    }

    protected function routeDispatch($uri, $method, $request){
        // Первый сегмент ($uri[1]) — путь API — проверяет плагин по настройке gtsapi_api_path.
        // Здесь не проверяем: компоненты вызывают route(['', 'api', 'Таблица']) из PHP,
        // и для них этот сегмент ничего не значит.
        if(!isset($uri[2])){
            header('HTTP/1.1 404 Not found');
            return $this->error("Not set api rule!");
        }
        $resp = empty($this->config['internal_call']) ? $this->auth_from_token() : $this->success('internal call');
        if (empty($this->config['internal_call']) && !get_bearer_token()) {
            $this->useManagerUserForAdminFrame();
        }
        if(!$resp['success'])
            $this->modx->log(1,"gtsAPI {$this->modx->user->id}".print_r($resp,1));
        if($this->modx->getOption('gtsapi_only_jwt', null, false) and !$resp['success']){
            header('HTTP/1.1 401 Unauthorized0');
            return $resp;
        }
        $point = $uri[2];
        
        if($point == 'get_assets_path'){
            $assetsUrl = $this->modx->getOption('assets_url') . 'components/';
            return $this->success('Путь получен', [
                'assets_path' => $assetsUrl
            ]);
        }

        if($gtsAPITable = $this->modx->getObject('gtsAPITable',['table:LIKE'=>$point,'active'=>1])){
            switch($gtsAPITable->type){
                case 1:
                    $controller_class = 'tableAPIController';
                    $rule['controller_path'] = $this->config['corePath'] . 'api_controllers/table.class.php';
                break;
                case 2:
                    $controller_class = 'jsonTableAPIController';
                    $rule['controller_path'] = $this->config['corePath'] . 'api_controllers/json_table.class.php';
                break;
                case 3:
                    $controller_class = 'treeAPIController';
                    $rule['controller_path'] = $this->config['corePath'] . 'api_controllers/tree.class.php';
                break;

            }

            $loaded = include_once($rule['controller_path']);
            if ($loaded) {
                $controller = new $controller_class($this->modx,$this->config);
                return $controller->route($gtsAPITable, $uri, $method, $request);
            }else{
                return $this->error("Not load class $controller_class {$rule['controller_path']}!");
            }
        }
        $gtsAPIRules = $this->modx->getCollection("gtsAPIRule",['point:LIKE'=>$uri[2].'%','active'=>1]);
        
        foreach($gtsAPIRules as $gtsAPIRule0){
            $gtsAPIRule = $gtsAPIRule0;
            break;
        }
        $id = null;
        for($k = 3;$k <= 20;$k++){
            if($uri[$k] == (int)$uri[$k]){
                $id = (int)$uri[$k];
                break;
            }
            if(isset($uri[$k])) $point .= '/'.$uri[$k];
            if(isset($uri[$k + 1])){
                if($uri[$k + 1] == (int)$uri[$k + 1]){
                    $id = (int)$uri[$k + 1];
                    break;
                }
            }else{
                break;
            }
        }
        
        
        foreach($gtsAPIRules as $gtsAPIRule0){
            if($gtsAPIRule0->point == $point){
                $gtsAPIRule = $gtsAPIRule0;
                break;
            }
        }
        if(!$gtsAPIRule){
            header('HTTP/1.1 404 Not found');
            return $this->error("Not found API point $point!".print_r($request,1));
        }
            

        $default = array(
            'class' => 'gtsAPIAction',
            'select'=>[
                'gtsAPIAction'=>'*',
            ],
            'where' => ['rule_id'=>$gtsAPIRule->id,'active'=>1],
            'sortby' => [
                "gtsAPIAction.id" => 'ASC',
            ],
            'return' => 'data',
            'limit' => 0,
        );
        $this->pdo->setConfig($default);
        $gtsAPIActions = $this->pdo->run();
        $rule = $gtsAPIRule->toArray();
        $aсtions = [];
        foreach($gtsAPIActions as $gtsAPIAction){
            $aсtions[$gtsAPIAction['gtsaction']] = $gtsAPIAction;
        }
        $rule['aсtions'] = $aсtions;
        if(empty($rule['controller_class'])){
            $controller_class = 'defaultAPIController';
            $rule['controller_path'] = $this->config['corePath'] . 'api_controllers/default.class.php';
        }else{
            if($rule['controller_path'][0] != '[') $rule['controller_path'] = MODX_CORE_PATH . $rule['controller_path'];
            $rule['controller_path'] = str_replace('[[+core_path]]',MODX_CORE_PATH,$rule['controller_path']);
            $controller_class = $rule['controller_class'];
        }
        $loaded = include_once($rule['controller_path']);
        if ($loaded) {
            $controller = new $controller_class($this->modx,$this->config);
            return $controller->route($rule, $uri, $method, $request, $id);
        }else{
            return $this->error("Not load class $controller_class {$rule['controller_path']}!");
        }
    }
    
    public function handleRequest($action, $data = array())
    {
        // Настройка gtsAPI (экспорт/импорт конфигов, генерация правил и полей) —
        // только администратору. Проверяем здесь, а не groups таблицы: метод
        // 'gtsapi/...' достижим через любую таблицу, на которую есть доступ.
        $adminOnly = ['export_rule', 'save_rule', 'export_table', 'save_table', 'export_select',
            'save_select', 'gen_rules', 'generate_rules', 'gen_fields', 'clean_fields'];
        if (in_array($action, $adminOnly, true) && !$this->isAdmin()) {
            return $this->error('Доступ запрещен: только администратор');
        }
        // Импорт принимает JSON описания таблицы или правила, а в нём законно
        // встречаются теги MODX ([[…]], [[+…]]) — санитайзер их выкусывает и
        // ломает сохраняемую конфигурацию. Пропускаем как есть (выше — только админ).
        $raw = ['save_table', 'save_rule', 'save_select'];
        if (!in_array($action, $raw, true)) {
            $data = $this->modx->sanitize($data, $this->modx->sanitizePatterns);
        }
        switch($action){
            case 'export_rule':
                return $this->export_rule($data);
            break;
            case 'save_rule':
                return $this->save_rule($data);
            break;
            case 'export_table':
                return $this->export_table($data);
            break;
            case 'save_table':
                return $this->save_table($data);
            break;
            case 'export_select':
                return $this->export_select($data);
            break;
            case 'save_select':
                return $this->save_select($data);
            break;
            case 'gen_rules':
                return $this->gen_rules($data);
            break;
            case 'generate_rules':
                return $this->generate_rules($data);
            break;
            case 'gen_fields':
                return $this->gen_fields($data);
            break;
            case 'clean_fields':
                return $this->clean_fields($data);
            break;
            default:
                return $this->error("Not found action!");
        }
    }

    /** Администратор сайта: sudo или группа Administrator. */
    public function isAdmin()
    {
        $user = $this->modx->user;
        if (!$user || !$user->id) return false;
        return (bool)$user->get('sudo') || $user->isMember('Administrator');
    }

    public function success($message = "",$data = []){
        return array('success'=>1,'message'=>$message,'data'=>$data);
    }
    public function error($message = "",$data = []){
        return array('success'=>0,'message'=>$message,'data'=>$data);
    }
    /**
     * Команда админки: снести колонки, у которых больше нет описания в справочнике полей.
     *
     * Обычная синхронизация (установка пакета, правка поля) колонки НЕ удаляет —
     * см. AddFields::updateFields(). Удаление вынесено сюда, чтобы это было осознанное
     * действие: метод проходит по всем таблицам с динамическими полями сразу.
     */
    public function clean_fields($data = [], $front = false){
        $loaded = include_once($this->config['corePath'] . 'classes/addfields.class.php');
        if(!$loaded) return $this->error("Не найден addfields.class.php!");

        $addFields = new AddFields($this->modx, $this->config);
        $resp = $addFields->updateFields(true);
        if(empty($resp['success'])) return $resp;

        $removed = !empty($resp['data']['removed']) ? $resp['data']['removed'] : [];
        $added = !empty($resp['data']['added']) ? $resp['data']['added'] : [];
        $altered = !empty($resp['data']['altered']) ? $resp['data']['altered'] : [];

        $message = $removed
            ? 'Снесены колонки (' . count($removed) . '): ' . implode(', ', $removed)
            : 'Лишних колонок нет — удалять нечего';
        if($added) $message .= '. Добавлены: ' . implode(', ', $added);
        if($altered) $message .= '. Изменены: ' . implode(', ', $altered);

        return $this->success($message, $resp['data']);
    }
    public function gen_fields($data){
        $data['id'] = $this->rowId($data);
        if(!$gtsAPITable = $this->modx->getObject("gtsAPITable",(int)$data['id'])) 
            return $this->error("Таблица api не найдена!");
        if(!$gtsAPIPackage = $this->modx->getObject('gtsAPIPackage',$gtsAPITable->package_id)){
            return $this->error("gtsAPIPackage api не найден!"); 
        }
        $this->modx->addPackage($gtsAPIPackage->name, MODX_CORE_PATH . "components/{$gtsAPIPackage->name}/model/");
        
        $rule = $gtsAPITable->toArray();
        if($rule['properties']){
            $properties = json_decode($rule['properties'],1);
        }
        if($properties and is_array($properties)){
            $rule['properties'] = $properties;
        }else{
            $rule['properties'] = [];
        }
        if(!empty($rule['properties']['fields'])){
            return $this->error("Поля уже заданы");
        }
        if(empty($rule['class'])){
            $rule['class'] = $rule['table'];
        }
        if($gtsAPITable->tree){
            $controller_class = 'treeAPIController';
            $rule['controller_path'] = $this->config['corePath'] . 'api_controllers/tree.class.php';
        }else{
            $controller_class = 'tableAPIController';
            $rule['controller_path'] = $this->config['corePath'] . 'api_controllers/table.class.php';
        }
        $loaded = include_once($rule['controller_path']);
        if ($loaded) {
            $controller = new $controller_class($this->modx,$this->config);
            $fields = $controller->gen_fields($rule);
        }else{
            return $this->error("Not load class $controller_class {$rule['controller_path']}!");
        }
        return $this->success('options',['fields'=>$fields]);
    }
    public function save_rule($data = []){
        $data['id'] = $this->rowId($data);
        if(!$gtsAPIRule = $this->modx->getObject("gtsAPIRule",(int)$data['id'])) 
            return $this->error("Правило api не найдено!");
        $rule = json_decode($data['rule_json'],1);
        if(!is_array($rule)) return $this->error("Не верный json!");
        $gtsAPIRule->fromArray($rule);
        $gtsAPIRule->save();
        if(!is_array($rule['gtsAPIActions'])) return $this->error("Не верный json2!");
        foreach($rule['gtsAPIActions'] as $action){
            if(!$gtsAPIAction = $this->modx->getObject('gtsAPIAction',['gtsaction'=>$action['gtsaction'],'rule_id'=>$gtsAPIRule->id])){
                $gtsAPIAction = $this->modx->newObject('gtsAPIAction',['gtsaction'=>$action['gtsaction'],'rule_id'=>$gtsAPIRule->id]);
            }
            if($gtsAPIAction){
                $gtsAPIAction->fromArray($action);
                $gtsAPIAction->rule_id = $gtsAPIRule->id;
                $gtsAPIAction->save();
            }
        }
        return $this->success("Успешно!");
    }
    /**
     * Описание модального окна для PVTables.
     *
     * PVTables рисует форму по ответу действия: если в data пришёл объект modal
     * с полями и действием, она показывает окно и по кнопке шлёт данные туда,
     * куда сказано здесь. Раньше отдавался готовый HTML-чанк модалки getTables —
     * в интерфейсе на PVTables он не работал, потому что вставлять чужую вёрстку
     * с её обработчиками некуда.
     *
     * @param string $title   заголовок окна
     * @param string $action  куда слать по кнопке
     * @param array  $row     запись, которую правим (уходит в values как JSON)
     * @param string $submit  подпись кнопки
     * @return array
     */
    /**
     * ID записи, над которой выполняется действие.
     *
     * gtsAPI шлёт поля строки как есть, поэтому id лежит прямо в data.
     * Ключ trs_data — формат старой админки getTables (массив выделенных строк);
     * @deprecated, НА УДАЛЕНИЕ вместе с интерфейсом на getTables.
     *
     * @param array $data
     * @return int
     */
    protected function rowId(array $data)
    {
        if (isset($data['id'])) {
            return (int)$data['id'];
        }
        // @deprecated формат getTables
        if (isset($data['trs_data'][0]['id'])) {
            return (int)$data['trs_data'][0]['id'];
        }

        return 0;
    }

    protected function jsonModal($title, $action, array $row, $submit = 'Импортировать')
    {
        return [
            'title' => $title,
            'action' => $action,
            'width' => '70vw',
            'fields' => [
                'rule_json' => [
                    'label' => 'JSON',
                    'type' => 'textarea',
                    'rows' => 25,
                    // Санитайзер MODX выкусывает из JSON теги вида [[…]], которые
                    // законно встречаются в свойствах таблиц
                    'skip_sanitize' => 1,
                ],
            ],
            'values' => [
                'id' => isset($row['id']) ? $row['id'] : 0,
                'rule_json' => json_encode($row, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ],
            'buttons' => [
                'submit' => ['label' => $submit, 'icon' => 'pi pi-upload'],
            ],
        ];
    }

    public function export_rule($data = []){
        $data['id'] = $this->rowId($data);
        if(!$gtsAPIRule = $this->modx->getObject("gtsAPIRule",(int)$data['id'])) 
            return $this->error("Правило АПИ не найдено!");
        $default = array(
            'class' => 'gtsAPIAction',
            'select'=>[
                'gtsAPIAction'=>'*',
            ],
            'where' => ['rule_id'=>$gtsAPIRule->id,'active'=>1],
            'sortby' => [
                "gtsAPIAction.id" => 'ASC',
            ],
            'return' => 'data',
            'limit' => 0,
        );
        $this->pdo->setConfig($default);
        $gtsAPIActions = $this->pdo->run();
        $rule = $gtsAPIRule->toArray();
        $rule['gtsAPIActions'] = $gtsAPIActions;
        return $this->success('', ['modal' => $this->jsonModal(
            'Экспорт-импорт правила: ' . $rule['point'], 'gtsapi/save_rule', $rule
        )]);
    }

    public function export_table($data = []){
        $data['id'] = $this->rowId($data);
        if(!$gtsAPITable = $this->modx->getObject("gtsAPITable",(int)$data['id'])) 
            return $this->error("gtsAPITable не найдено!");
        $rule = $gtsAPITable->toArray();
        $rule['properties'] = json_decode($rule['properties'],1);
        return $this->success('', ['modal' => $this->jsonModal(
            'Экспорт-импорт таблицы: ' . $rule['table'], 'gtsapi/save_table', $rule
        )]);
    }
    public function save_table($data = []){
        $data['id'] = $this->rowId($data);
        if(!$gtsAPITable = $this->modx->getObject("gtsAPITable",(int)$data['id'])) 
            return $this->error("gtsAPITable не найдено!");
        $rule = json_decode($data['rule_json'],1);
        if(!is_array($rule)) return $this->error("Не верный json!");
        if(!empty($rule['properties'])) $rule['properties'] = json_encode($rule['properties'],JSON_PRETTY_PRINT);
        $gtsAPITable->fromArray($rule);
        $gtsAPITable->save();
        return $this->success("Успешно!");
    }
    public function export_select($data = []){
        $data['id'] = $this->rowId($data);
        if(!$gtsAPISelect = $this->modx->getObject("gtsAPISelect",(int)$data['id'])) 
            return $this->error("gtsAPISelect не найдено!");
        $rule = $gtsAPISelect->toArray();
        $rule['rows'] = json_decode($rule['rows'],1);
        return $this->success('', ['modal' => $this->jsonModal(
            'Экспорт-импорт селекта: ' . $rule['field'], 'gtsapi/save_select', $rule
        )]);
    }
    public function save_select($data = []){
        $data['id'] = $this->rowId($data);
        if(!$gtsAPISelect = $this->modx->getObject("gtsAPISelect",(int)$data['id'])) 
            return $this->error("gtsAPISelect не найдено!");
        $rule = json_decode($data['rule_json'],1);
        if(!is_array($rule)) return $this->error("Не верный json!");
        if(!is_array($rule['rows'])) $rule['rows'] = json_encode($rule['rows'],JSON_PRETTY_PRINT);
        $gtsAPITable->fromArray($rule);
        $gtsAPITable->save();
        return $this->success("Успешно!");
    }
    /**
     * Первый шаг генерации правил: спрашиваем пакет.
     * Ответ на форму уходит в generate_rules — он и создаёт правила.
     */
    public function gen_rules($data = []){
        return $this->success('', ['modal' => [
            'title' => 'Генерация правил АПИ',
            'action' => 'gtsapi/generate_rules',
            'fields' => [
                'package' => [
                    'label' => 'Пакет MODX',
                    'type' => 'text',
                    'desc' => 'Имя пакета в core/components — правила создадутся по его карте классов',
                ],
            ],
            'values' => ['package' => ''],
            'buttons' => ['submit' => ['label' => 'Сгенерировать', 'icon' => 'pi pi-bolt']],
        ]]);
    }
    public function generate_rules($data = []){
        if(empty($data['package'])) return $this->error("Empty package!");
        
        $mapFile = MODX_CORE_PATH . "components/{$data['package']}/model/{$data['package']}/" . 'metadata.mysql.php';
        if (file_exists($mapFile)) {
            include $mapFile;
            if (!empty($xpdo_meta_map)) {
                foreach ($xpdo_meta_map as $className => $extends) {
                    foreach($extends as $class){
                        if(!$gtsAPIRule = $this->modx->getObject('gtsAPIRule',['point'=>$class])){
                            if($gtsAPIRule = $this->modx->newObject('gtsAPIRule',[
                                'point'=>$class,
                                'package'=>$data['package'],
                                'class'=>$class,
                            ])){
                                if($gtsAPIRule->save()){
                                    foreach(['create','read','update','delete'] as $action){
                                        if($gtsAPIAction = $this->modx->newObject('gtsAPIAction',[
                                            'rule_id'=>$gtsAPIRule->id,
                                            'gtsaction'=>$action,
                                            'authenticated'=>1,
                                        ])){
                                            $gtsAPIAction->save();
                                        }
                                    }
                                    
                                }
                            }
                        }
                    }
                }
            }
        }else{
            $this->error("mapFile не найден $mapFile!");
        }
        return $this->success('Успешно');
    }
    /**
     * Триггеры справочника допполей: любая правка поля, группы или связи
     * приводит колонки таблиц в соответствие (AddFields::updateFields).
     *
     * Ключи:
     *   gtsapifunc  — интерфейс на gtsAPI/PVTables;
     *   gtsfunction — старая админка getTables, @deprecated, НА УДАЛЕНИЕ
     *                 вместе с самой админкой на getTables.
     * Пока живы оба интерфейса, нужны оба ключа: getTables вызывает только
     * gtsfunction, gtsAPI — только gtsapifunc.
     */
    public function regTriggers()
    {
        $addFields = [
            'gtsapifunc' => 'triggerAddFieldsAPI',
            // @deprecated getTables, на удаление
            'gtsfunction' => 'triggergsAddFields',
        ];

        return [
            'gtsAPIFieldTable' => $addFields,
            'gtsAPIFieldGroupTableLink' => $addFields,
            'gtsAPIField' => $addFields,
            'gtsAPIFieldGroupLink' => $addFields,
            'gtsAPIFieldGroup' => $addFields,
        ];
    }

    /**
     * Тот же триггер в формате gtsAPI: один параметр-массив по ссылке.
     *
     * @param array $params rule, class, type, method, fields, object_old,
     *                      object_new, object, trigger, internal_action
     * @return array
     */
    public function triggerAddFieldsAPI(&$params)
    {
        if (($params['type'] ?? '') != 'after') {
            return $this->success();
        }

        $class = $params['class'] ?? '';
        $method = $params['method'] ?? '';
        $object_old = (array)($params['object_old'] ?? []);
        $object_new = (array)($params['object_new'] ?? []);

        // Правка поля, не затрагивающая схему базы (название, описание,
        // порядок), перестройки колонок не требует
        if ($class == 'gtsAPIField' and $method == 'update') {
            $dbFields = ['dbtype', 'dbprecision', 'dbnull', 'dbdefault', 'dbindex'];
            $changed = false;
            foreach ($dbFields as $field) {
                if (($object_new[$field] ?? null) != ($object_old[$field] ?? null)) {
                    $changed = true;
                    break;
                }
            }
            if (!$changed) {
                return $this->success();
            }
        }

        if (include_once($this->config['corePath'] . 'classes/addfields.class.php')) {
            $addFields = new AddFields($this->modx, $this->config);
            $addFields->updateFields();
        }

        return $this->success();
    }
    /**
     * @deprecated Триггер старой админки getTables — НА УДАЛЕНИЕ вместе с ней.
     *             Действующая версия: triggerAddFieldsAPI() (формат gtsAPI).
     */
    public function triggergsAddFields(&$getTables,$class, $type, $method, $fields, $object_old, $object_new){
        if($type == 'after'){
            if($class == 'gtsAPIField' and $method == 'update'){
                if(!($object_new['dbtype'] != $object_old['dbtype']
                    or $object_new['dbtype'] != $object_old['dbtype']
                    or $object_new['dbprecision'] != $object_old['dbprecision']
                    or $object_new['dbnull'] != $object_old['dbnull']
                    or $object_new['dbdefault'] != $object_old['dbdefault']
                    or $object_new['dbindex'] != $object_old['dbindex']
                )){
                    return $this->success();
                }
            }

            $loaded = include_once($this->config['corePath'] . 'classes/addfields.class.php');
            if ($loaded) {
                $addFields = new AddFields($this->modx,$this->config);
                $addFields->triggergsAddFields($getTables,$class, $type, $method, $fields, $object_old, $object_new);
            }
        }
        return $this->success();
    }

}