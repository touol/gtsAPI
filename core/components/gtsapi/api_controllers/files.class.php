<?php
require_once __DIR__ . '/traits/MediaSourceAccessTrait.php';

class filesAPIController{
    use MediaSourceAccessTrait;
    public $config = [];
    public $modx;
    public $pdo;
    /** @var modMediaSource $source */
    public $source;

    function __construct(modX &$modx, array $config = [])
    {
        $this->modx =& $modx;
        $corePath = MODX_CORE_PATH . 'components/gtsapi/';
        $assetsUrl = MODX_ASSETS_URL . 'components/gtsapi/';

        $this->config = array_merge([
            
        ], $config);

        // Загружаем лексиконы для медиа-источников
        $this->modx->lexicon->load('core:source');
        $this->modx->lexicon->load('core:file');

        if ($this->pdo = $this->modx->getService('pdoFetch')) {
            $this->pdo->setConfig($this->config);
        }
    }
    public function checkPermissions($rule_action){
        // $this->modx->log(1,"checkPermissions ".print_r($rule_action,1));
        if(isset($rule_action['authenticated']) and $rule_action['authenticated'] == 1){
            if(!$this->modx->user->id > 0) return $this->error("Not api authenticated!",['user_id'=>$this->modx->user->id]);
        }

        if(isset($rule_action['groups']) and !empty($rule_action['groups'])){
            // $this->modx->log(1,"checkPermissions groups".print_r($rule_action['groups'],1));
            $groups = array_map('trim', explode(',', $rule_action['groups']));
            if(!$this->modx->user->isMember($groups)) return $this->error("Not api permission groups!");
        }
        if(isset($rule_action['permissions'])and !empty($rule_action['permissions'])){
            $permissions = array_map('trim', explode(',', $rule_action['permissions']));
            foreach($permissions as $pm){
                if(!$this->modx->hasPermission($pm)) return $this->error("Not api modx permission!");
            }
        }
        return $this->success();
    }

    /**
     * Инициализация MediaSource
     * 
     * @param int $sourceId ID источника медиа
     * @return bool Результат инициализации
     */
    public function initializeSource($sourceId = 1) {
        $this->modx->loadClass('sources.modMediaSource');
        $this->source = $this->modx->getObject('sources.modMediaSource', (int)$sourceId);
        if (!$this->source) {
            return false;
        }
        if (!$this->source->initialize()) return false;
        $this->applySourceFileTypes();
        return true;
    }

    /**
     * Список разрешённых расширений — из свойств источника.
     *
     * Грабля ядра MODX 2.8: modFileMediaSource::checkFiletype() берёт список
     * через xPDOObject::getOption(), а тот смотрит в _options объекта и в
     * системные настройки, но НЕ в свойства источника. Из-за этого свойство
     * «Разрешенные типы файлов» при загрузке и переименовании молча
     * игнорируется и работают глобальные upload_files/upload_images/
     * upload_media/upload_flash — отсюда «Расширение файла `xlsm` не
     * допускается» у источника, где xlsm разрешён. Докладываем сами.
     */
    protected function applySourceFileTypes()
    {
        $props = $this->source->getPropertyList();
        $allowed = isset($props['allowedFileTypes']) ? $props['allowedFileTypes'] : '';
        if (!is_array($allowed)) {
            $allowed = array_filter(array_map('trim', explode(',', (string)$allowed)));
        }
        if ($allowed) {
            $this->source->setOption('allowedFileTypes', $allowed);
        }
    }
    
    /**
     * Маршрутизация запросов API
     * 
     * @param array $rule Правило маршрутизации
     * @param string $uri URI запроса
     * @param string $method Метод запроса (GET, POST и т.д.)
     * @param array $request Данные запроса
     * @param string $id Идентификатор (если есть)
     * @return array Результат обработки запроса
     */
    public function route($rule, $uri, $method, $request, $id){
        $req = json_decode(file_get_contents('php://input'), true);
        // Вложенный вызов из PHP (internal_call) — тело HTTP-запроса браузера не его
        if (!empty($this->config['internal_call'])) $req = null;
        if(is_array($req)) $request = array_merge($request,$req);

        // ⚠ Файловый API — ТОЛЬКО для аутентифицированных. Правило `files` исторически
        // публичное (authenticated=0), а сам route() раньше отдавал управление действию
        // без единой проверки прав: любой неаутентифицированный мог прочитать
        // core/config/config.inc.php (доступы к БД) через ?action=content. Гейт здесь —
        // единственная точка, через которую проходят ВСЕ действия контроллера.
        if (!($this->modx->user && $this->modx->user->id > 0)) {
            return $this->error('Not api authenticated!', ['user_id' => 0]);
        }

        $resp = $this->checkPermissions($rule);
        if (empty($resp['success'])) return $resp;

        // Получаем ID источника медиа
        $sourceId = isset($request['source']) ? (int)$request['source'] : 1;
        
        // Инициализируем MediaSource
        if (!$this->initializeSource($sourceId)) {
            return $this->error('Не удалось инициализировать источник медиа');
        }
        
        // Обработка GET запросов
        if ($method === 'GET') {
            // Скачивание файла
            if (isset($request['action']) && $request['action'] === 'download') {
                return $this->downloadFile($request);
            }
            
            // Получение содержимого файла
            if (isset($request['action']) && $request['action'] === 'content') {
                return $this->getFileContent($request);
            }
            // Получение источников файлов
            if (isset($request['action']) && $request['action'] === 'source_list') {
                return $this->getSourceList($request);
            }
            // Получение списка файлов
            return $this->getFiles($request);
        }
        
        // Обработка POST запросов
        if ($method === 'POST') {
            $action = isset($request['action']) ? $request['action'] : '';
            
            switch ($action) {
                case 'directory':
                    return $this->createDirectory($request);
                case 'upload':
                    return $this->uploadFile($request);
                case 'rename':
                    return $this->renameFileOrDirectory($request);
                case 'remove':
                    return $this->removeFileOrDirectory($request);
                case 'update_content':
                    return $this->updateFileContent($request);
                case 'create_file':
                    return $this->createFile($request);
                default:
                    return $this->error('Неизвестное действие');
            }
        }
        
        return $this->error('Метод не поддерживается');
    }
    
    /**
     * Получение списка доступных медиа-источников
     * 
     * @param array $request Данные запроса
     * @return array Результат операции со списком доступных медиа-источников
     */
    public function getSourceList($request) {
        // Получение всех медиа-источников
        $mediaSources = $this->modx->getCollection('sources.modMediaSource');

        // Перебор и формирование списка медиа-источников
        $sources = [];
        foreach ($mediaSources as $source) {
            // Проверяем права доступа
            $previous = $this->source;
            $this->source = $source;
            $allowed = $this->checkFilePermissions('list');
            $this->source = $previous;
            if (!$allowed) continue;
            
            $sources[] = [
                'id' => $source->get('id'),
                'name' => $source->get('name'),
            ];
        }
        return $this->success('', ['sources' => $sources]);
    }
    /**
     * Получение списка файлов в директории
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function getFiles($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('list')) {
            return $this->error('Нет прав доступа для просмотра списка файлов');
        }
        
        // Получаем путь к директории
        $path = isset($request['path']) ? $request['path'] : '/';
        $path = $this->sanitizePath($path);
        $__g = $this->guardPath($path); if ($__g !== true) return $this->error($__g);
        
        // Получаем список директорий
        $this->source->setRequestProperties(['dir' => $path]);
        $containerList = $this->source->getContainerList($path);

        // Проверяем наличие ошибок
        if ($containerList === false) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }

        // Получаем список файлов
        $objectList = $this->source->getObjectsInContainer($path);

        // Проверяем наличие ошибок
        if ($objectList === false) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }

        // Формируем ответ
        $files = [];
        $directories = [];

        // baseUrl источника (modMediaSource возвращает в 'url' только pathRelative)
        $sourceProps = $this->source->getPropertyList();
        $baseUrl = isset($sourceProps['baseUrl']) ? (string)$sourceProps['baseUrl'] : '';
        $baseUrlRelative = isset($sourceProps['baseUrlRelative'])
            ? !in_array(strtolower((string)$sourceProps['baseUrlRelative']), ['false', '0', 'no', ''])
            : true;
        if ($baseUrlRelative && $baseUrl !== '' && $baseUrl[0] !== '/') {
            $baseUrl = '/' . ltrim($baseUrl, '/');
        }
        $buildFullUrl = function ($urlOrPath) use ($baseUrl) {
            if (!$urlOrPath) return $urlOrPath;
            if (preg_match('#^(https?:)?//#i', $urlOrPath)) return $urlOrPath;
            if ($baseUrl === '' || $baseUrl === '/' || strpos($urlOrPath, $baseUrl) === 0) {
                return $urlOrPath[0] === '/' ? $urlOrPath : '/' . $urlOrPath;
            }
            return rtrim($baseUrl, '/') . '/' . ltrim($urlOrPath, '/');
        };

        // Обрабатываем директории
        foreach ($containerList as $item) {
            if ($item['type'] === 'dir') {
                $directories[] = [
                    'name' => $item['text'],
                    'path' => $item['pathRelative'],
                    'lastmod' => isset($item['lastmod']) ? $item['lastmod'] : null,
                    'is_dir' => true,
                    'is_readable' => isset($item['perms']['read']) ? $item['perms']['read'] : true,
                    'is_writable' => isset($item['perms']['write']) ? $item['perms']['write'] : true
                ];
            }
        }

        // Обрабатываем файлы
        foreach ($objectList as $item) {
            $fullUrl = $buildFullUrl($item['url']);
            $files[] = [
                'name' => $item['name'],
                'url' => $fullUrl,
                'size' => isset($item['size']) ? $item['size'] : 0,
                'lastmod' => isset($item['lastmod']) ? $item['lastmod'] : null,
                'type' => isset($item['mime']) ? $item['mime'] : 'application/octet-stream',
                'is_dir' => false,
                'is_readable' => isset($item['perms']['read']) ? $item['perms']['read'] : true,
                'is_writable' => isset($item['perms']['write']) ? $item['perms']['write'] : true,
                'image' => $fullUrl,
                'image_width' => isset($item['image_width']) ? $item['image_width'] : 0,
                'image_height' => isset($item['image_height']) ? $item['image_height'] : 0,
                'thumb' => $fullUrl,
                'thumb_width' => isset($item['thumb_width']) ? $item['thumb_width'] : 0,
                'thumb_height' => isset($item['thumb_height']) ? $item['thumb_height'] : 0,
                'ext'=>$item['ext'],
                'pathRelative'=>$item['pathRelative'],
                'path'=>$item['pathRelative'],
                'editable'=>!empty($item['page'])? true : false
            ];
        }
        
        // baseUrl источника — фронту нужен, чтобы из полного url файла получить
        // путь относительно источника (для навигации в подпапку год/месяц).
        return $this->success('', [
            'files' => $files,
            'directories' => $directories,
            'baseUrl' => ($baseUrl !== '' ? rtrim($baseUrl, '/') . '/' : ''),
        ]);
    }
    
    /**
     * Создание директории
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function createDirectory($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('directory_create')) {
            return $this->error('Нет прав доступа для создания директорий');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path']) || !isset($request['name'])) {
            return $this->error('Не указаны обязательные параметры');
        }
        
        // Получаем и санитизируем параметры
        $parent = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($parent); if ($__g !== true) return $this->error($__g);
        $name = $this->sanitizeName($request['name']);
        $__g = $this->guardPath(rtrim($parent, '/') . '/' . $name); if ($__g !== true) return $this->error($__g);
        
        // Создаем директорию
        $success = $this->source->createContainer($name, $parent);
        
        // Проверяем наличие ошибок
        if (!$success) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }
        
        // Формируем ответ
        $path = rtrim($parent, '/') . '/' . $name;
        return $this->success('Директория успешно создана', [
            'path' => $path,
            'name' => $name,
            'is_dir' => true
        ]);
    }
    
    /**
     * Загрузка файла
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function uploadFile($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('upload')) {
            return $this->error('Нет прав доступа для загрузки файлов');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path']) || empty($_FILES)) {
            return $this->error('Не указаны обязательные параметры');
        }
        
        // Получаем и санитизируем путь
        $path = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($path); if ($__g !== true) return $this->error($__g);

        // Распределение по году/месяцу, если включено в настройках источника
        // (свойство источника distributeByDate = Да). Разбивает большую плоскую
        // папку на подпапки ГОД/МЕСЯЦ, чтобы файловый браузер не тупил от объёма.
        $props = $this->source->getPropertyList();
        $byDate = isset($props['distributeByDate'])
            && !in_array(strtolower(trim((string)$props['distributeByDate'])), ['', '0', 'false', 'no', 'off'], true);
        if ($byDate) {
            $subDir = ltrim(rtrim($path, '/') . '/' . date('Y') . '/' . date('m') . '/', '/');
            $__g = $this->guardPath($subDir); if ($__g !== true) return $this->error($__g);
            // createContainer создаёт вложенные папки от корня источника
            $this->source->errors = array();
            $this->source->createContainer($subDir, '/');
            $path = $subDir;
        }

        // Загружаем файлы
        foreach ($_FILES as $upload) {
            if (!is_string($upload['name']) || $upload['name'] !== $this->sanitizeName($upload['name'])) return $this->error('Invalid upload name');
            $__g = $this->guardPath(rtrim($path, '/') . '/' . $upload['name']); if ($__g !== true) return $this->error($__g);
            $target = rtrim($this->source->getBasePath(''), '/\\') . '/' . ltrim(rtrim($path, '/') . '/' . $upload['name'], '/');
            if (file_exists($target) && !$this->checkFilePermissions('save')) return $this->error('Permission denied');
        }
        $this->source->errors = array();
        $success = $this->source->uploadObjectsToContainer($path, $_FILES);

        // Проверяем наличие ошибок
        if (!$success) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }

        // Получаем информацию о загруженном файле (url — финальный путь, вкл. год/месяц)
        $fileInfo = [];
        foreach ($_FILES as $file) {
            $name = basename($file['name']);
            $relPath = ltrim(rtrim($path, '/') . '/' . $name, '/');
            // url в том же формате, что и листинг getFiles (ведущий '/'),
            // чтобы сохранённый в записи путь не отличался от прежних.
            $url = $this->source->getObjectUrl($relPath);
            if ($url && !preg_match('#^(https?:)?//#i', $url) && $url[0] !== '/') {
                $url = '/' . ltrim($url, '/');
            }
            $fileInfo[] = [
                'name' => $name,
                'path' => rtrim($path, '/') . '/' . $name,
                'url'  => $url,
                'size' => $file['size'],
                'type' => $file['type']
            ];
        }

        return $this->success('Файл успешно загружен', count($fileInfo) === 1 ? $fileInfo[0] : $fileInfo);
    }
    
    /**
     * Переименование файла или директории
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function renameFileOrDirectory($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('save')) {
            return $this->error('Нет прав доступа для переименования файлов');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path']) || !isset($request['newName'])) {
            return $this->error('Не указаны обязательные параметры');
        }
        
        // Получаем и санитизируем параметры
        $path = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($path); if ($__g !== true) return $this->error($__g);
        $newName = $this->sanitizeName($request['newName']);
        $__g = $this->guardPath(dirname(rtrim($path, '/')) . '/' . $newName); if ($__g !== true) return $this->error($__g);
        
        // Определяем, является ли объект директорией
        $isDir = substr($path, -1) === '/';
        if ($isDir && !$this->checkFilePermissions('directory_update')) return $this->error('Permission denied');
        
        // Переименовываем объект
        $success = false;
        if ($isDir) {
            $success = $this->source->renameContainer($path, $newName);
        } else {
            $success = $this->source->renameObject($path, $newName);
        }
        
        // Проверяем наличие ошибок
        if (!$success) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }
        
        // Формируем новый путь
        $pathParts = explode('/', rtrim($path, '/'));
        array_pop($pathParts);
        $newPath = implode('/', $pathParts) . '/' . $newName;
        
        // Формируем ответ
        return $this->success('Объект успешно переименован', [
            'path' => $newPath,
            'name' => $newName
        ]);
    }
    
    /**
     * Удаление файла или директории
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function removeFileOrDirectory($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('remove')) {
            return $this->error('Нет прав доступа для удаления файлов');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path'])) {
            return $this->error('Не указан путь к объекту');
        }
        
        // Получаем и санитизируем путь
        $path = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($path); if ($__g !== true) return $this->error($__g);
        
        // Определяем, является ли объект директорией
        $isDir = substr($path, -1) === '/';
        if ($isDir && !$this->checkFilePermissions('directory_remove')) return $this->error('Permission denied');
        
        // Удаляем объект
        $success = false;
        if ($isDir) {
            // MODX removeContainer expects an absolute path, unlike removeObject.
            $base = rtrim($this->source->getBasePath(''), '/\\');
            $directory = $base . '/' . ltrim($path, '/');
            if (!is_dir($directory) || trim($path, '/.') === '') return $this->error('Invalid directory');
            // Recursive removal must not follow an escaping link hidden below a safe parent.
            $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
            foreach ($entries as $entry) {
                $__g = $this->guardPath(substr($entry->getPathname(), strlen($base) + 1));
                if ($__g !== true) return $this->error($__g);
            }
            $success = $this->source->removeContainer($directory);
        } else {
            $success = $this->source->removeObject($path);
        }
        
        // Проверяем наличие ошибок
        if (!$success) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }
        
        // Формируем ответ
        return $this->success('Объект успешно удален');
    }
    
    /**
     * Скачивание файла
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function downloadFile($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('download')) {
            return $this->error('Нет прав доступа для скачивания файлов');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path'])) {
            return $this->error('Не указан путь к файлу');
        }
        
        // Получаем и санитизируем путь
        $path = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($path); if ($__g !== true) return $this->error($__g);
        
        // Получаем содержимое файла
        $fileArray = $this->source->getObjectContents($path);
        
        // Проверяем наличие ошибок
        if (empty($fileArray)) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }
        
        // Устанавливаем заголовки для скачивания
        $fileName = basename($path);
        $fileSize = strlen($fileArray['content']);
        $mimeType = isset($fileArray['mime']) ? $fileArray['mime'] : 'application/octet-stream';
        
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $mimeType);
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        $this->responseCacheHeaders(true);
        header('Content-Length: ' . $fileSize);
        
        // Выводим содержимое файла
        echo $fileArray['content'];
        exit;
    }
    
    /**
     * Санитизация пути
     * 
     * @param string $path Путь для санитизации
     * @return string Санитизированный путь
     */
    protected function sanitizePath($path) {
        return str_replace('\\', '/', (string)$path);
    }
    
    /**
     * Санитизация имени файла или директории
     * 
     * @param string $name Имя для санитизации
     * @return string Санитизированное имя
     */
    protected function sanitizeName($name) {
        return basename(str_replace('\\', '/', strip_tags((string)$name)));
    }

   
    public function success($message = "",$data = []){
        $this->responseCacheHeaders();
        // PVTables stores the URL of ordinary web uploads, even with a source ACL.
        // Keep no-store headers and never expose private storage or gsDoc paths.
        if ($this->source && $this->privateSource() && !$this->canReturnUploadUrl()) {
            $redact = function ($value) use (&$redact) {
                if (!is_array($value)) return $value;
                foreach (['path', 'pathRelative', 'url', 'image', 'thumb', 'baseUrl'] as $key) unset($value[$key]);
                foreach ($value as $key => $child) if (is_array($child)) $value[$key] = $redact($child);
                return $value;
            };
            $data = $redact($data);
        }
        //return array('success'=>1,'message'=>$message,'data'=>$data);
        if (!headers_sent()) header("HTTP/1.1 200 OK");
        return ['success'=>1,'message'=>$message,'data'=>$data];
    }

    protected function canReturnUploadUrl() {
        if ($this->ownerManagedSource() || !$this->checkFilePermissions('view')) return false;
        $uploads = realpath(MODX_BASE_PATH . 'assets/uploads');
        $base = realpath($this->source->getBasePath(''));
        return $uploads && $base && strpos($base, $uploads . DIRECTORY_SEPARATOR) === 0;
    }
    public function error($message = "",$data = []){
        return ['success'=>0,'message'=>$message,'data'=>$data];
    }
    
    /**
     * Получение содержимого файла
     * 
     * @param array $request Данные запроса
     * @return array Результат операции с содержимым файла
     */
    public function getFileContent($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('read')) {
            return $this->error('Нет прав доступа для чтения содержимого файлов');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path'])) {
            return $this->error('Не указан путь к файлу');
        }
        
        // Получаем и санитизируем путь
        $path = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($path); if ($__g !== true) return $this->error($__g);
        
        // Получаем содержимое файла
        $fileArray = $this->source->getObjectContents($path);
        
        // Проверяем наличие ошибок
        if (empty($fileArray)) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }
        
        // Формируем ответ
        return $this->success('', [
            'content' => $fileArray['content'],
            'name' => basename($path),
            'path' => $path,
            'size' => strlen($fileArray['content']),
            'mime' => isset($fileArray['mime']) ? $fileArray['mime'] : 'application/octet-stream'
        ]);
    }
    
    /**
     * Обновление содержимого файла
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function updateFileContent($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('save')) {
            return $this->error('Нет прав доступа для редактирования содержимого файлов');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path']) || !isset($request['content'])) {
            return $this->error('Не указаны обязательные параметры');
        }
        
        // Получаем и санитизируем путь
        $path = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($path); if ($__g !== true) return $this->error($__g);
        $content = $request['content'];
        
        // Обновляем содержимое файла
        $success = $this->source->updateObject($path, $content);
        
        // Проверяем наличие ошибок
        if (!$success) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }
        
        // Формируем ответ
        return $this->success('Файл успешно обновлен', [
            'path' => $path,
            'name' => basename($path),
            'size' => strlen($content)
        ]);
    }
    
    /**
     * Создание файла
     * 
     * @param array $request Данные запроса
     * @return array Результат операции
     */
    public function createFile($request) {
        // Проверка прав доступа
        if (!$this->checkFilePermissions('create')) {
            return $this->error('Нет прав доступа для создания файлов');
        }
        
        // Проверяем наличие необходимых параметров
        if (!isset($request['path']) || !isset($request['name'])) {
            return $this->error('Не указаны обязательные параметры');
        }
        
        // Получаем и санитизируем параметры
        $directory = $this->sanitizePath($request['path']);
        $__g = $this->guardPath($directory); if ($__g !== true) return $this->error($__g);
        $name = $this->sanitizeName($request['name']);
        $content = isset($request['content']) ? $request['content'] : '';
        $__g = $this->guardPath(rtrim($directory, '/') . '/' . $name); if ($__g !== true) return $this->error($__g);
        $target = rtrim($this->source->getBasePath(''), '/\\') . '/' . ltrim(rtrim($directory, '/') . '/' . $name, '/');
        if (file_exists($target) && !$this->checkFilePermissions('save')) return $this->error('Permission denied');
        
        // Создаем файл
        $path = $this->source->createObject($directory, $name, $content);
        
        // Проверяем наличие ошибок
        if (empty($path)) {
            $errors = $this->source->getErrors();
            return $this->error(implode("\n", $errors));
        }
        
        // Формируем ответ
        return $this->success('Файл успешно создан', [
            'path' => $path,
            'name' => $name,
            'size' => strlen($content)
        ]);
    }
}
