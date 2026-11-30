<?php

/**
 * Trait для работы с фильтрацией данных
 * Содержит методы применения фильтров к запросам
 */
trait TableFilterTrait
{
    /**
     * Применение одного фильтра
     */
    public function aplyFilter($rule, $name, $filter)
    {
        $where = [];
        
        // Если $filter не массив или это простое значение без структуры, преобразуем его
        if (!is_array($filter)) {
            $filter = ['value' => $filter, 'matchMode' => 'equals'];
        } elseif (!isset($filter['value']) && !isset($filter['matchMode'])) {
            // Если это массив, но без ключей value/matchMode, считаем его простым значением
            $filter = ['value' => $filter, 'matchMode' => 'equals'];
        }
        
        // Режимы «пусто/не пусто» (isEmpty/isNotEmpty) работают без значения —
        // для них ранний выход по пустому value пропускаем.
        $valuelessModes = ['isEmpty', 'isNotEmpty'];
        $matchModeEarly = isset($filter['matchMode']) ? $filter['matchMode'] : 'equals';
        // ⚠️ Строго: пустое - только null, '' и []. Было «== null», а в PHP
        // 0 == null и false == null - фильтры «parent_id > 0», «= 0», «галочка:
        // нет» молча выбрасывались, и возвращалось всё (2.0.2).
        $v = isset($filter['value']) ? $filter['value'] : null;
        if (!in_array($matchModeEarly, $valuelessModes) && ($v === null || $v === '' || $v === [])) return $where;

        // Проверяем, есть ли поле в select запроса
        $fieldExistsInSelect = false;
        $selectFields = [];
        
        if (isset($rule['properties']['query']['select']) && !empty($rule['properties']['query']['select'])) {
            // Есть настроенный select
            foreach ($rule['properties']['query']['select'] as $class => $fields) {
                if ($fields == '*') {
                    // Получаем все поля класса через MODX
                    if ($this->modx->loadClass($class) && isset($this->modx->map[$class])) {
                        foreach ($this->modx->map[$class]['fieldMeta'] as $fieldName => $meta) {
                            $selectFields[] = $fieldName;
                        }
                    }
                } else {
                    // Парсим строку select
                    $fieldsArray = array_map('trim', explode(',', $fields));
                    foreach ($fieldsArray as $fieldStr) {
                        // Убираем обратные кавычки
                        $fieldStr = str_replace('`', '', $fieldStr);
                        // Убираем класс с точкой (с кавычками и без)
                        $fieldStr = preg_replace('/^' . preg_quote($class, '/') . '\./', '', $fieldStr);
                        // Проверяем на AS
                        if (stripos($fieldStr, ' AS ') !== false) {
                            $parts = preg_split('/\s+AS\s+/i', $fieldStr);
                            if (isset($parts[1])) {
                                $selectFields[] = trim($parts[1]);
                            }
                        } else {
                            $selectFields[] = $fieldStr;
                        }
                    }
                }
            }
        } else {
            // Нет настроенного select - получаем поля основного класса
            
            // Исключения для системных классов MODX с неполной fieldMeta
            $systemClassFields = [
                'modAccessResourceGroup' => ['id', 'target', 'principal_class', 'principal', 'authority', 'policy', 'context_key'],
                'modAccessContext' => ['id', 'target', 'principal_class', 'principal', 'authority', 'policy'],
                'modAccessCategory' => ['id', 'target', 'principal_class', 'principal', 'authority', 'policy', 'context_key'],
            ];
            
            if (isset($systemClassFields[$rule['class']])) {
                $selectFields = $systemClassFields[$rule['class']];
            } elseif ($this->modx->loadClass($rule['class']) && isset($this->modx->map[$rule['class']])) {
                foreach ($this->modx->map[$rule['class']]['fieldMeta'] as $fieldName => $meta) {
                    $selectFields[] = $fieldName;
                }
            }
            
        }
        $selectFields[] = 'id';
        // Проверяем наличие поля в списке
        if (in_array($name, $selectFields)) {
            $fieldExistsInSelect = true;
        }

        // Поля с точкой (например Orgs2ContactLink.org_id) явно ссылаются на join-таблицу — не проверяем по select.
        // Исключение: 'parents_ids' — спец-фильтр для tree-структур (где: parents_ids LIKE '%#X#%'),
        // его поле не обязано быть в select.
        if (!$fieldExistsInSelect && strpos($name, '.') === false && $name !== 'parents_ids') {
            return $where;
        }
        
        // Имя поля из запроса уходит ключом в SQL — только «поле» или «Класс.поле».
        if (!is_string($name) or !preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $name)) return $where;

        // От клиента берём только значение и режим. class/field/as/where задают,
        // КАКОЕ поле попадёт в SQL, — это только из конфига. Раньше клиентские
        // перекрывали конфиг (array_merge), и подменённый field/class
        // («id` = -1 OR 1=1 OR `id») отдавал всю таблицу.
        if (is_array($filter)) {
            $filter = array_intersect_key($filter, ['value' => 1, 'matchMode' => 1]);
        }
        if (isset($rule['properties']['filters'][$name]) and is_array($rule['properties']['filters'][$name])) {
            if (is_array($filter)) {
                $filter = array_merge($rule['properties']['filters'][$name], $filter);
            }
        }
        if (isset($rule['properties']['fields'][$name]) and is_array($rule['properties']['fields'][$name])) {
            if (is_array($filter)) {
                $filter = array_merge($rule['properties']['fields'][$name], $filter);
            }
        }
        $field = "{$rule['class']}.$name";
        if (isset($filter['class'])) $field = "{$filter['class']}.$name";
        if (isset($filter['as']) and isset($filter['class'])) $field = "{$filter['class']}.{$filter['as']}";
        if (isset($filter['field']) and isset($filter['class'])) $field = "{$filter['class']}.{$filter['field']}";
        // filter_field — колонка, по которой фильтруется поле (html-поле показывает разметку, ищется по исходной колонке)
        if (!empty($filter['filter_field']) and is_string($filter['filter_field'])) {
            $field = (strpos($filter['filter_field'], '.') !== false) ? $filter['filter_field']
                : (($filter['class'] ?? $rule['class']) . '.' . $filter['filter_field']);
        }
        

        if (strpos($name, '.') !== false) $field = $name;
        // Страховка: что бы ни пришло из конфига, в ключ SQL — только «Класс.поле»
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*\.[A-Za-z_][A-Za-z0-9_]*$/', $field)) return $where;

        if ($filter['value'] == 'true') {
            $filter['value'] = 1;
        } else if ($filter['value'] == 'false') {
            $filter['value'] = 0;
        }
        // filter_sql — условие фильтра из конфига поля / фильтра (только конфиг, не клиент): SQL с {match}, куда
        // подставляется сравнение по режиму фильтра со значением через quote(). Для колонок, которых нет в таблице
        // как есть: склейки (GROUP_CONCAT), подзапросы, выражения — через EXISTS / выражение, не ломая GROUP BY.
        $cfgSql = $rule['properties']['fields'][$name]['filter_sql'] ?? $rule['properties']['filters'][$name]['filter_sql'] ?? null;
        if (is_string($cfgSql) && $cfgSql !== '') {
            $match = $this->filterSqlMatch($filter['matchMode'] ?? 'equals', $filter['value'] ?? null);
            if ($match !== null) $where[] = str_replace('{match}', $match, $cfgSql);
            return $where;
        }
        switch ($filter['matchMode']) {
            case "startsWith":
                $where[$field . ':LIKE'] = "{$filter['value']}%";
                break;
            case "contains":
                $where[$field . ':LIKE'] = "%{$filter['value']}%";
                break;
            case "notContains":
                $where[$field . ':NOT LIKE'] = "%{$filter['value']}%";
                break;
            case "endsWith":
                $where[$field . ':LIKE'] = "%{$filter['value']}";
                break;
            case "equals":
                if ($name == 'parents_ids') {
                    // Дерево может быть присоединённой таблицей, а не основной:
                    // строка — сотрудник, узел дерева подтянут джойном
                    $parentsClass = isset($filter['class']) ? $filter['class'] : $rule['class'];
                    $where["{$parentsClass}.parents_ids:LIKE"] = '%#' . $filter['value'] . '#%';
                } else if (isset($filter['where'])) {
                    // where-выражение берём ТОЛЬКО из конфига таблицы (доверенный источник),
                    // игнорируя возможную подмену в клиентском запросе; значение — через quote().
                    $cfgWhere = $rule['properties']['fields'][$name]['where']
                        ?? $rule['properties']['filters'][$name]['where']
                        ?? null;
                    if ($cfgWhere !== null) {
                        $where[] = $cfgWhere . ' = ' . $this->modx->quote($filter['value']);
                    } else {
                        $where[$field] = $filter['value'];
                    }
                } else {
                    $where[$field] = $filter['value'];
                }
                break;
            case "in":
                $where[$field . ':IN'] = $filter['value'];
                break;
            case "notEquals":
                $where[$field . ':!='] = $filter['value'];
                break;
            case "lt":
                $where[$field . ':<'] = $filter['value'];
                break;
            case "lte":
                $where[$field . ':<='] = $filter['value'];
                break;
            case "gt":
                $where[$field . ':>'] = $filter['value'];
                break;
            case "gte":
                $where[$field . ':>='] = $filter['value'];
                break;
            case "dateIs":
                $where[$field] = date('Y-m-d', strtotime($filter['value']));
                break;
            case "dateBefore":
                $where[$field . ':<='] = date('Y-m-d', strtotime($filter['value']));
                break;
            case "dateAfter":
                $where[$field . ':>='] = date('Y-m-d', strtotime($filter['value']));
                break;
            case "isEmpty":
                // Дата не заполнена: NULL, пустая строка или «нулевая» дата
                $where[] = [
                    $field . ':IS' => null,
                    'OR:' . $field . ':=' => '',
                    'OR:' . $field . ':IN' => ['0000-00-00', '0000-00-00 00:00:00'],
                ];
                break;
            case "isNotEmpty":
                // Дата заполнена: не NULL, не пустая и не «нулевая»
                $where[$field . ':IS NOT'] = null;
                $where[$field . ':!='] = '';
                $where[$field . ':NOT IN'] = ['0000-00-00', '0000-00-00 00:00:00'];
                break;
        }
        return $where;
    }

    /**
     * Применение множественных фильтров
     */
    public function aplyFilters($rule, $filters)
    {
        $where = [];
        
        foreach ($filters as $name => $filter) {
            
            if (isset($filter['constraints'])) {
                if ($filter['operator'] == 'and') {
                    foreach ($filter['constraints'] as $filter2) {
                        $where2 = $this->aplyFilter($rule, $name, $filter2);
                        $where = array_merge($where, $where2);
                    }
                } else if ($filter['operator'] == 'or') {
                    $where2 = [];
                    $where4 = [];
                    foreach ($filter['constraints'] as $filter2) {
                        $where3 = $this->aplyFilter($rule, $name, $filter2);
                        $where2 = array_merge($where2, $where3);
                    }
                    foreach ($where2 as $field => $value) {
                        if (empty($where4)) {
                            $where4[$field] = $value;
                        } else {
                            $where4['OR:' . $field] = $value;
                        }
                    }
                    $where[] = $where4;
                }
            } else {
                $where2 = $this->aplyFilter($rule, $name, $filter);
                $where = array_merge($where, $where2);
            }
        }
        return $where;
    }

    /**
     * Добавление полей по умолчанию
     */
    public function addDefaultFields($rule, $request)
    {
        $where = [];
        $data = [];
        $filters = [];
        $tabs_where = [];
        $data_filters = [];
        if (!empty($request['filters'])) {
            $filters = $this->aplyFilters($rule, $request['filters']);
        }
        if (!empty($rule['actions']['subtabs'])) {
            foreach ($rule['actions']['subtabs'] as $t => $tabs) {
                foreach ($tabs as $tab) {
                    if ($tab['name'] == $rule['table']) {
                        if (isset($tab['where'])) {
                            foreach ($tab['where'] as $k => $v) {
                                $k = str_replace('`', '', $k);
                                $arr = explode('.', $k);
                                if (count($arr) == 1) {
                                    $field = $arr[0];
                                } else {
                                    $field = $arr[1];
                                }
                                $tabs_where[$field] = $v;
                            }
                        }
                    }
                }
            }
        }
        if (!empty($rule['properties']['table_tree'])) {//table_tree
            $tabs_where[$rule['properties']['table_tree']['parentIdField']] = 1;
        }
        if (!empty($filters)) {
            foreach ($filters as $k => $v) {
                $k = str_replace('`', '', $k);
                $arr = explode('.', $k);
                if (count($arr) == 1) {
                    $field = $arr[0];
                } else {
                    $field = $arr[1];
                }
                $data_filters[$field] = $v;
                if (isset($request[$field])) {
                    if (isset($tabs_where[$field])) {
                        if ((int)$tabs_where[$field] == 0) $data_filters[$field] = $request[$field];
                    } else {
                        $data_filters[$field] = $request[$field];
                    }
                    
                }
            }
        }
        if (!empty($rule['properties']['query'])) {
            if (!empty($rule['properties']['query']['where'])) {
                $where = array_merge($where, $rule['properties']['query']['where']);
            }
        }
        $fields = [];
        if ($className = $this->modx->loadClass($rule['class'])) {
            if (isset($this->modx->map[$rule['class']])) {
                foreach ($this->modx->map[$rule['class']]['fieldMeta'] as $field => $meta) {
                    $fields[$field] = 1;
                }
            }
        }
        if (!empty($where)) {
            foreach ($where as $k => $value) {
                $k = str_replace('`', '', $k);
                $arr = explode('.', $k);
                if (count($arr) == 1) {
                    $field = $arr[0];
                } else {
                    $field = $arr[1];
                }
                if (isset($fields[$field])) $data[$field] = $value;
            }
        }
        if (!empty($request['parent_id'])) {
            $data['parent_id'] = $request['parent_id'];
        }
        return array_merge($data, $data_filters);
    }

    /** Сравнение для filter_sql по режиму фильтра; значение — через quote(). null — режим не поддержан */
    protected function filterSqlMatch($mode, $value)
    {
        // Значение от клиента: только скаляр (у «in» — список скаляров), иначе условия нет
        if ($mode !== 'in' && $mode !== 'isEmpty' && $mode !== 'isNotEmpty' && !is_scalar($value)) return null;
        $q = function ($v) { return $this->modx->quote((string)$v); };
        $like = function ($v) { return addcslashes((string)$v, "%_\\"); };
        switch ($mode) {
            case 'contains':    return 'LIKE ' . $q('%' . $like($value) . '%');
            case 'notContains': return 'NOT LIKE ' . $q('%' . $like($value) . '%');
            case 'startsWith':  return 'LIKE ' . $q($like($value) . '%');
            case 'endsWith':    return 'LIKE ' . $q('%' . $like($value));
            case 'equals':      return '= ' . $q($value);
            case 'notEquals':   return '!= ' . $q($value);
            case 'lt':          return '< ' . $q($value);
            case 'lte':         return '<= ' . $q($value);
            case 'gt':          return '> ' . $q($value);
            case 'gte':         return '>= ' . $q($value);
            case 'dateIs':      return '= ' . $q(date('Y-m-d', strtotime($value)));
            case 'dateBefore':  return '<= ' . $q(date('Y-m-d', strtotime($value)));
            case 'dateAfter':   return '>= ' . $q(date('Y-m-d', strtotime($value)));
            case 'in':
                $vals = is_array($value) ? $value : explode(',', (string)$value);
                $vals = array_filter(array_map('trim', array_filter($vals, 'is_scalar')), 'strlen');
                return $vals ? 'IN (' . implode(',', array_map($q, $vals)) . ')' : null;
            case 'isEmpty':     return "IS NULL";
            case 'isNotEmpty':  return "IS NOT NULL";
        }
        return null;
    }
}
