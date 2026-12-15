<?php

trait MediaSourceAccessTrait
{
    public function checkFilePermissions($action = 'read')
    {
        $map = [
            'list' => ['file_list', 'list'],
            'read' => ['file_view', 'view'], 'view' => ['file_view', 'view'],
            'download' => ['file_view', 'view'],
            'upload' => ['file_upload', 'create'], 'create' => ['file_create', 'create'],
            'update' => ['file_update', 'save'], 'edit' => ['file_update', 'save'],
            'save' => ['file_update', 'save'],
            'delete' => ['file_remove', 'remove'], 'remove' => ['file_remove', 'remove'],
            'directory_create' => ['directory_create', 'create'],
            'directory_remove' => ['directory_remove', 'remove'],
            'directory_update' => ['directory_update', 'save'],
        ];
        if ($this->source && $this->ownerManagedSource() && !in_array($action, ['list', 'read', 'view', 'download'], true)) return false;
        return isset($map[$action]) && $this->source
            && $this->modx->hasPermission($map[$action][0])
            && $this->sourceAccessible($map[$action][1]);
    }

    protected function sourceAccessible($permission = 'view')
    {
        if (!$this->source || !$this->modx->user) return false;
        if ($this->modx->user->get('sudo')) return true;

        // MediaSource policies live in mgr. checkPolicy() uses the active user's
        // context instead, and skips checks entirely without an initialized session.
        $policies = $this->source->findPolicy('mgr');
        if (!$policies) return true;
        $attributes = $this->modx->user->getAttributes(['sources.modAccessMediaSource'], 'mgr');
        foreach ($policies as $accessClass => $targets) {
            foreach ($targets as $target => $rules) {
                foreach ($rules as $rule) {
                    foreach (isset($attributes[$accessClass][$target]) ? $attributes[$accessClass][$target] : [] as $grant) {
                        if ($rule['principal'] != $grant['principal'] || (int)$grant['authority'] > (int)$rule['authority']) continue;
                        // Match modAccessibleObject: empty policy grants access;
                        // otherwise both the target and principal policy must grant it.
                        if (!$rule['policy']) return true;
                        if (!empty($rule['policy'][$permission]) && !empty($grant['policy'][$permission])) return true;
                    }
                }
            }
        }
        return false;
    }

    protected function ownerManagedSource()
    {
        // These sources are append-only through their owning service, never generic APIs.
        return in_array($this->source->get('name'), ['gsdoc_documents', 'gsdoc_internal_documents'], true);
    }

    protected function privateSource()
    {
        if (!$this->source) return false;
        if ($this->ownerManagedSource() || $this->source->findPolicy('mgr')) return true;
        $base = method_exists($this->source, 'getBasePath') ? realpath($this->source->getBasePath('')) : false;
        $site = realpath(MODX_BASE_PATH);
        if (!$base || !$site) return true;
        $base = str_replace('\\', '/', $base) . '/';
        $site = str_replace('\\', '/', $site) . '/';
        if (DIRECTORY_SEPARATOR === '\\') { $base = strtolower($base); $site = strtolower($site); }
        return strpos($base, $site) !== 0;
    }

    protected function responseCacheHeaders($download = false)
    {
        if (headers_sent()) return;
        foreach ($this->cacheHeaders($download) as $value) header($value);
    }

    protected function cacheHeaders($download = false)
    {
        if ($this->privateSource()) {
            return ['Cache-Control: private, no-store, max-age=0', 'Pragma: no-cache', 'Expires: 0'];
        } elseif ($download) {
            return ['Cache-Control: must-revalidate', 'Pragma: public'];
        }
        return [];
    }

    protected function fileMetadata($file)
    {
        $previous = $this->source;
        $this->source = $this->modx->getObject('sources.modMediaSource', (int)$file->get('source'));
        $data = $file->toArray();
        if (!$this->source || $this->privateSource()) {
            foreach (['path', 'file', 'url', 'full_url', 'thumbnail_url', 'trumb', 'properties'] as $key) unset($data[$key]);
            $this->responseCacheHeaders();
        }
        $this->source = $previous;
        return $data;
    }

    protected function guardPath($path)
    {
        if (!is_string($path) || strpos($path, "\0") !== false) return 'Invalid file path';
        $path = str_replace('\\', '/', $path);
        if (preg_match('#(^|/)\.\.(/|$)|^[A-Za-z]:|^[a-z]+://|^//#i', $path)) return 'Path outside media source';
        $base = method_exists($this->source, 'getBasePath') ? $this->source->getBasePath('') : '';
        $realBase = $base ? realpath($base) : false;
        if (!$realBase) return 'Media source directory not found';
        $normalize = function ($value) {
            $value = rtrim(str_replace('\\', '/', $value), '/');
            return DIRECTORY_SEPARATOR === '\\' ? strtolower($value) : $value;
        };
        $root = $normalize($realBase);
        $site = realpath(MODX_BASE_PATH);
        $core = realpath(MODX_CORE_PATH);
        if (($site && $root === $normalize($site)) || ($core && ($root === $normalize($core) || strpos($root . '/', $normalize($core) . '/') === 0))) {
            return 'Unsafe media source base directory';
        }
        // Walk every existing segment, including symlinks. Missing descendants
        // are allowed for create/upload, but may never escape an existing ancestor.
        $target = $realBase;
        foreach (explode('/', ltrim($path, '/')) as $segment) {
            if ($segment === '' || $segment === '.') continue;
            if (DIRECTORY_SEPARATOR === '\\' && (strpos($segment, ':') !== false || rtrim($segment, '. ') !== $segment)) return 'Invalid Windows path segment';
            $target .= '/' . $segment;
            if (is_link($target) && realpath($target) === false) return 'Invalid media source symlink';
            $real = realpath($target);
            if ($real !== false) {
                $resolved = $normalize($real);
                if ($resolved !== $root && strpos($resolved . '/', $root . '/') !== 0) return 'Path outside media source';
                if ($core && ($resolved === $normalize($core) || strpos($resolved . '/', $normalize($core) . '/') === 0)) return 'Path inside MODX core';
                $target = $real;
            }
        }
        return true;
    }
}
