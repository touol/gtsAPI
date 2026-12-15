<?php

/**
 * Trait для работы с полями таблицы
 * Содержит методы управления полями, генерации полей и получения опций
 */
trait TableFieldsTrait
{
    /**
     * Добавление динамических полей к таблице
     */
    public function addFields($rule, $fields = null, $action = null)
    {
        // Если fields не передан, берем из rule['properties']['fields']
        if ($fields === null) {
            $fields = isset($rule['properties']['fields']) ? $rule['properties']['fields'] : [];
        }
        
        // Представление может использовать те же группы полей, что и основная таблица.
        $fieldTable = $rule['properties']['field_table'] ?? $rule['table'];
        $gtsAPIFieldTableCount = $this->modx->getCount('gtsAPIFieldTable', ['name_table' => $fieldTable, 'add_table' => 1]);
        if ($gtsAPIFieldTableCount == 0) {
            $rule['properties']['fields'] = $this->resolveMediaSources($fields);
            return $rule;
        }

        if (is_dir($this->modx->getOption('core_path') . 'components/gtsshop/model/')) {
            $this->modx->addPackage('gtsshop', $this->modx->getOption('core_path') . 'components/gtsshop/model/');
        }

        $gtsAPIFieldTables = $this->modx->getIterator('gtsAPIFieldTable', ['name_table' => $fieldTable, 'add_table' => 1]);
        $addFields = [];
        $addFieldsToSelect = []; // Массив для хранения полей, которые нужно добавить в select
        foreach ($gtsAPIFieldTables as $gtsAPIFieldTable) {
            $gtsAPIFieldGroupTableLinks = $this->modx->getIterator('gtsAPIFieldGroupTableLink', ['table_field_id' => $gtsAPIFieldTable->id]);
            foreach ($gtsAPIFieldGroupTableLinks as $gtsAPIFieldGroupTableLink) {
                $fieldClass = $gtsAPIFieldGroupTableLink->get('field_class');
                $gtsAPIFieldGroups = $this->modx->getIterator('gtsAPIFieldGroup', ['id' => $gtsAPIFieldGroupTableLink->group_field_id]);
                foreach ($gtsAPIFieldGroups as $gtsAPIFieldGroup) {
                    if ($gtsAPIFieldGroup->all) {
                        $c = $this->modx->newQuery($gtsAPIFieldGroup->from_table);
                        $c->sortby('rank', 'ASC');
                        $gtsAPIFields = $this->modx->getIterator($gtsAPIFieldGroup->from_table, $c);
                        foreach ($gtsAPIFields as $gtsAPIField) {
                            $addFields[$gtsAPIField->name] = $gtsAPIField->toArray();
                            if ($gtsAPIFieldTable->only_text) {
                                $addFields[$gtsAPIField->name]['field_type'] = 'text';
                                unset($addFields[$gtsAPIField->name]['list_select']);
                            }
                            $addFields[$gtsAPIField->name]['from_table'] = $gtsAPIFieldGroup->from_table;
                            if (empty($addFields[$gtsAPIField->name]['after_field'])) $addFields[$gtsAPIField->name]['after_field'] = $gtsAPIFieldTable->after_field;
                            $addFields[$gtsAPIField->name]['gtsapi_config'] = json_decode($addFields[$gtsAPIField->name]['gtsapi_config'], 1);
                            
                            // Устанавливаем класс из field_class если он задан
                            if (!empty($fieldClass)) {
                                $addFields[$gtsAPIField->name]['class'] = $fieldClass;
                                // Добавляем поле в список для добавления в select
                                $addFieldsToSelect[$fieldClass][] = $gtsAPIField->name;
                            }
                        }
                    } else {
                        $this->pdo->setConfig([
                            'class' => $gtsAPIFieldGroup->link_group_table,
                            'leftJoin' => [
                                $gtsAPIFieldGroup->from_table => [
                                    'class' => $gtsAPIFieldGroup->from_table,
                                    'on' => $gtsAPIFieldGroup->from_table . '.id = ' . $gtsAPIFieldGroup->link_group_table . '.field_id'
                                ]
                            ],
                            'where' => [
                                $gtsAPIFieldGroup->link_group_table . '.group_field_id' => $gtsAPIFieldGroup->id
                            ],
                            // Порядок задаёт связка, а не само поле: в разных
                            // таблицах колонки идут по-разному. Не задан — падаем
                            // на rank поля, как было раньше.
                            'sortby' => [
                                $gtsAPIFieldGroup->link_group_table . '.rank' => 'ASC',
                                $gtsAPIFieldGroup->from_table . '.rank' => 'ASC'
                            ],
                            'select' => [
                                $gtsAPIFieldGroup->from_table => '*',
                                // Под своими именами, иначе перетрут одноимённые
                                // колонки поля ещё до того, как мы их сравним.
                                $gtsAPIFieldGroup->link_group_table => implode(',', [
                                    $gtsAPIFieldGroup->link_group_table . '.active as link_active',
                                    $gtsAPIFieldGroup->link_group_table . '.after_field as link_after_field',
                                    $gtsAPIFieldGroup->link_group_table . '.rank as link_rank',
                                    $gtsAPIFieldGroup->link_group_table . '.modal_only as link_modal_only',
                                    $gtsAPIFieldGroup->link_group_table . '.table_only as link_table_only',
                                    $gtsAPIFieldGroup->link_group_table . '.internal_only as link_internal_only',
                                ]),
                            ],
                            'return' => 'data',
                            'limit' => 0
                        ]);
                        $rows = $this->pdo->run();

                        foreach ($rows as $row) {
                            // Связка выключена — поле в этой группе не отдаём.
                            // Снятая галочка вместо удаления связки: rank и флаги
                            // остаются, включить обратно можно не набивая заново.
                            if (array_key_exists('link_active', $row)
                                && $row['link_active'] !== null
                                && !$row['link_active']) {
                                continue;
                            }
                            unset($row['link_active']);
                            // Переопределения связки поверх свойств поля.
                            // NULL — значения нет, берём как у поля; 0 это значение.
                            foreach (['after_field', 'rank', 'modal_only', 'table_only', 'internal_only'] as $ovr) {
                                if (array_key_exists('link_' . $ovr, $row)
                                    && $row['link_' . $ovr] !== null
                                    && $row['link_' . $ovr] !== '') {
                                    $row[$ovr] = $row['link_' . $ovr];
                                }
                                unset($row['link_' . $ovr]);
                            }
                            $addFields[$row['name']] = $row;
                            if ($gtsAPIFieldTable->only_text) {
                                $addFields[$row['name']]['field_type'] = 'text';
                                unset($addFields[$row['name']]['list_select']);
                            }
                            $addFields[$row['name']]['from_table'] = $gtsAPIFieldGroup->from_table;
                            if (empty($row['after_field'])) $addFields[$row['name']]['after_field'] = $gtsAPIFieldTable->after_field;
                            
                            // Устанавливаем класс из field_class если он задан
                            if (!empty($fieldClass)) {
                                $addFields[$row['name']]['class'] = $fieldClass;
                                // Добавляем поле в список для добавления в select
                                $addFieldsToSelect[$fieldClass][] = $row['name'];
                            }
                        }
                    }
                }
            }
        }
        if (empty($addFields)) {
            $rule['properties']['fields'] = $this->resolveMediaSources($fields);
            return $rule;
        }
        $keys = [];
        
        foreach ($addFields as $k => $addField) {
            $field = [
                'label' => $addField['title'] ? $addField['title'] : $k,
                'type' => $addField['field_type'] ? $addField['field_type'] : 'text',
            ];
            if (!empty($addField['default'])) $field['default'] = $addField['default'];
            if (!empty($addField['class'])) $field['class'] = $addField['class'];
            if (!empty($addField['modal_only'])) $field['modal_only'] = $addField['modal_only'];
            if (!empty($addField['table_only'])) $field['table_only'] = $addField['table_only'];
            if (!empty($addField['gtsapi_config'])) $field = array_merge($field, $addField['gtsapi_config']);
            if ($field['type'] == 'decimal' and !isset($field['FractionDigits'])) $field['FractionDigits'] = 2;
            if (!empty($addField['list_select'])) {
                $field['type'] = 'select';
                
                $this->pdo->setConfig([
                    'class' => 'gsParamListSelect',
                    'where' => [
                        'gsParamListSelect.param_id' => $addField['id']
                    ],
                    'sortby' => [
                        'gsParamListSelect.id' => 'ASC'
                    ],
                    'return' => 'data',
                    'limit' => 0
                ]);
                $rows = $this->pdo->run();
                $select_data = [];
                $select_data[] = ['id' => '', 'content' => ''];
                foreach ($rows as $row) {
                    $select_data[] = ['id' => $row['name'], 'content' => $row['name']];
                }
                $field['select_data'] = $select_data;
            }

            if (empty($keys[$addField['after_field']])) {
                $keys[$addField['after_field']] = $addField['after_field'];
            }
            $fields = $this->insertToArray($fields, [$k => $field], $keys[$addField['after_field']]);
            $keys[$addField['after_field']] = $addField['name'];
        }
        
        // Добавляем дополнительные поля в select если есть query и select
        if (!empty($addFieldsToSelect) && isset($rule['properties']['query']['select']) && is_array($rule['properties']['query']['select'])) {
            foreach ($addFieldsToSelect as $class => $fieldNames) {
                // Проверяем, есть ли этот класс в select
                if (isset($rule['properties']['query']['select'][$class])) {
                    $currentSelect = $rule['properties']['query']['select'][$class];
                    
                    // Если select = '*', ничего не делаем, все поля уже включены
                    if ($currentSelect !== '*') {
                        // Добавляем поля к существующему select
                        foreach ($fieldNames as $fieldName) {
                            // Проверяем, не добавлено ли уже это поле
                            if (strpos($currentSelect, $fieldName) === false) {
                                $rule['properties']['query']['select'][$class] .= ',' . $class . '.' . $fieldName;
                            }
                        }
                    }
                }
            }
        }
        //Здесь если есть $rule['properties']['query'] и есть $rule['properties']['query']['select']
        
        try {
            $class = $rule['class'];

            // Поля могут добавлять несколько компонентов сразу — вызываем всех.
            foreach ($this->triggerHandlers($class, 'gtsapi_addfields') as $handler) {
                $params = [
                    'rule' => $rule,
                    'class' => $class,
                    'method' => $action,
                    'fields' => &$fields,
                    'trigger' => 'gtsapi_addfields',
                ];
                $handler['service']->{$handler['method']}($params);
            }
        } catch (Error $e) {
            $this->modx->log(1, 'gtsAPI Ошибка триггера ' . $e->getMessage());
        }
        
        $rule['properties']['fields'] = $this->resolveMediaSources($fields);
        return $rule;
    }


    /**
     * Источник файлов у поля: число, ИМЯ источника или имя системной настройки.
     *
     * ⚠️ Зашивать номер в конфиг пакета нельзя: у одного и того же источника
     * на разных площадках разные id (у gtsAPIFile на одной 3, на другой 6).
     * Пакет уехал бы с чужим номером и показывал чужую папку. Поэтому
     * mediaSource можно писать как:
     *   mediaSource: 3                     - номер, как раньше;
     *   mediaSource: 'gtsAPIFile'          - имя источника;
     *   mediaSource: 'gtsai_media_source'  - имя системной настройки, в которой
     *                                        лежит номер или имя источника.
     * Разбирается это здесь, перед отдачей конфига клиенту: в базе и в файле
     * конфига остаётся то, что написал автор пакета.
     */
    public function resolveMediaSources($fields)
    {
        if (!is_array($fields)) return $fields;

        foreach ($fields as $name => $field) {
            if (!is_array($field) || !isset($field['mediaSource'])) continue;
            $fields[$name]['mediaSource'] = $this->resolveMediaSource($field['mediaSource']);
        }
        return $fields;
    }

    /** Один источник: число - как есть, строка - настройка, потом имя. */
    public function resolveMediaSource($value)
    {
        if (is_numeric($value)) return (int)$value;

        $value = trim((string)$value);
        if ($value === '') return $value;

        // Системная настройка: её значение может быть и номером, и именем.
        $setting = $this->modx->getObject('modSystemSetting', ['key' => $value]);
        if ($setting) {
            $raw = trim((string)$setting->get('value'));
            if ($raw !== '') {
                if (is_numeric($raw)) return (int)$raw;
                $value = $raw;
            }
        }

        $source = $this->modx->getObject('sources.modMediaSource', ['name' => $value]);
        if ($source) return (int)$source->get('id');

        $this->modx->log(modX::LOG_LEVEL_WARN,
            '[gtsAPI] источник файлов «' . $value . '» не найден: ни настройки, ни источника с таким именем');
        return $value;
    }

    /**
     * Получение опций таблицы
     */
    public function options($rule, $request, $action)
    {
        $row_class_trigger = [];
        $table_tree = false;
        if (!empty($rule['properties']['row_class_trigger'])) {
            $row_class_trigger = $rule['properties']['row_class_trigger'];
        }
        if (!empty($rule['properties']['table_tree'])) {
            $table_tree = $rule['properties']['table_tree'];
        }
        if (empty($rule['properties']['fields'])) {
            if ($rule['type'] == 1) $fields = $this->gen_fields($rule);
        } else {
            $fields = $rule['properties']['fields'];
        }
        $rule = $this->addFields($rule, $fields, 'options');
        $fields = $rule['properties']['fields'];
        foreach ($fields as $k => $field) {
            // SQL фильтра браузеру не нужен — только признак, что у колонки есть фильтр
            if (!empty($field['filter_sql'])) $fields[$k]['filter_sql'] = true;
            if (empty($field['type'])) {
                if ($k == 'id') {
                    $fields[$k]['type'] = 'view';
                } else {
                    $fields[$k]['type'] = 'text';
                }
            }
        }
        $actions = [];
        if (isset($rule['properties']['actions'])) {
            foreach ($rule['properties']['actions'] as $action => $v) {
                $resp = $this->checkPermissions($rule['properties']['actions'][$action]);

                if ($resp['success']) {
                    if (empty($v['hide'])) $actions[$action] = $this->prepareActionLink($v);
                }
            }
        }
        foreach ($fields as $k => $v) {
            if (isset($v['default'])) {
                if ($v['default'] === 'user_id') $fields[$k]['default'] = $this->modx->user->id;
                if ($v['type'] == 'date') $fields[$k]['default'] = date('Y-m-d', strtotime($v['default']));
            }
            if (isset($v['readonly']) and is_array($v['readonly'])) {
                if (isset($v['readonly']['authenticated']) and $v['readonly']['authenticated'] == 1) {
                    if ($this->modx->user->id > 0) $fields[$k]['readonly'] = 0;
                }
        
                if (isset($v['readonly']['groups']) and !empty($v['readonly']['groups'])) {
                    $groups = array_map('trim', explode(',', $v['readonly']['groups']));
                    if ($this->modx->user->isMember($groups)) $fields[$k]['readonly'] = 0;
                }
                if (isset($v['readonly']['permitions']) and !empty($v['readonly']['permitions'])) {
                    $permitions = array_map('trim', explode(',', $v['readonly']['permitions']));
                    foreach ($permitions as $pm) {
                        if ($this->modx->hasPermission($pm)) $fields[$k]['readonly'] = 0;
                    }
                }
                if (is_array($fields[$k]['readonly'])) $fields[$k]['readonly'] = 1;
            }
            if (isset($v['disabled']) and is_array($v['disabled'])) {
                if (isset($v['disabled']['authenticated']) and $v['disabled']['authenticated'] == 1) {
                    if ($this->modx->user->id > 0) unset($fields[$k]['disabled']);
                }
        
                if (isset($v['disabled']['groups']) and !empty($v['disabled']['groups'])) {
                    $groups = array_map('trim', explode(',', $v['disabled']['groups']));
                    if ($this->modx->user->isMember($groups)) unset($fields[$k]['disabled']);
                }
                if (isset($v['disabled']['permitions']) and !empty($v['disabled']['permitions'])) {
                    $permitions = array_map('trim', explode(',', $v['disabled']['permitions']));
                    foreach ($permitions as $pm) {
                        if ($this->modx->hasPermission($pm)) unset($fields[$k]['disabled']);
                    }
                }
            }
            if (isset($fields[$k]['disabled'])) unset($fields[$k]);
        }
        $selects = $this->getSelects($fields);

        $filters = [];
        if (!empty($rule['properties']['filters'])) {
            foreach ($rule['properties']['filters'] as $field => $filter) {
                if ($filter['type'] == 'autocomplete') {
                    if ($gtsAPITable = $this->modx->getObject('gtsAPITable', ['table' => $filter['table'], 'active' => 1])) {
                        $properties = json_decode($gtsAPITable->properties, 1);
                        if (is_array($properties) and isset($properties['autocomplete'])) {
                            $this->addPackages($gtsAPITable->package_id);
                            $autocomplete = $properties['autocomplete'];
                            if (isset($autocomplete['limit']) and $autocomplete['limit'] == 0 and $offset != 0) continue;
                            $autocomplete['field'] = $field;
                            $autocomplete['table'] = $filter['table'];
                            $autocomplete['class'] = $gtsAPITable->class ? $gtsAPITable->class : $filter['table'];
                            $tmp = $this->autocomplete($autocomplete, []);
                            $filter['rows'] = $tmp['rows'];
                    
                            if (isset($filter['default_row']) and is_array($filter['default_row'])) {
                                if ($obj = $this->modx->getObject($autocomplete['class'], $filter['default_row'])) {
                                    $filter['default'] = $obj->id;
                                }
                            }
                        }
                    }
                }
                
                $filters[$field] = $filter;
            }
        }
        // Строк на страницу: из конфига таблицы, по умолчанию 100 (было 10 на фронте — люди жаловались;
        // с виртуализацией TanTable 100 строк рисуются без тормозов). limit: 0 в конфиге — как раньше, без страниц.
        $limit = 100;
        if (isset($rule['properties']['limit'])) $limit = $rule['properties']['limit'];

        $options = [
            'fields' => $fields,
            'actions' => $actions,
            'selects' => $selects,
            'filters' => $filters,
            'row_class_trigger' => $row_class_trigger,
            'table_tree' => $table_tree,
            'limit' => $limit,
            'fields_style' => json_decode($rule['fields_style'], 1),
        ];
        if (isset($rule['properties']['rowGroupMode'])) {
            $options['rowGroupMode'] = $rule['properties']['rowGroupMode'];
            $options['groupRowsBy'] = $rule['properties']['groupRowsBy'];
        }
        if (isset($rule['properties']['data_fields'])) {
            $options['data_fields'] = $rule['properties']['data_fields'];
        }
        if (isset($rule['properties']['hide_id'])) {
            $options['hide_id'] = $rule['properties']['hide_id'];
        }
        if (isset($rule['properties']['form'])) {
            $options['form'] = $rule['properties']['form'];
        }
        if (isset($rule['properties']['actions_frozen'])) {
            $options['actions_frozen'] = $rule['properties']['actions_frozen'];
        }
        if (isset($rule['properties']['enable_virt_scroll'])) {
            $options['enable_virt_scroll'] = $rule['properties']['enable_virt_scroll'];
        }
        if (isset($rule['properties']['mobile_card'])) {
            $options['mobile_card'] = $rule['properties']['mobile_card'];
        }
        if (isset($rule['properties']['row_drag'])) {
            $options['row_drag'] = $rule['properties']['row_drag'];
        }
        if (isset($rule['properties']['hotKeys'])) {
            $options['hotKeys'] = $rule['properties']['hotKeys'];
        }
        if (!empty($rule['properties']['save_version_row'])) {
            $options['save_version_row'] = true;
        }

        return $this->success('options', $options);
    }

    /**
     * Получение списков выбора для полей
     */
    public function getSelects($fields)
    {
        $selects = [];
        foreach ($fields as $field => $v) {
            // Варианты из справочника опций ПАРАМЕТРА: select_from_param => 'pay_form'.
            //
            // Нужно там, где одно и то же перечисление встречается у поля-параметра
            // и у поля обычной таблицы: форма расчёта есть и у позиции расчёта,
            // и у строки расходов, и у счёта. Раньше список приходилось копировать
            // в конфиг каждой таблицы, и добавление четвёртой формы расчёта
            // означало правку в трёх местах, про два из которых забудут.
            //
            // Значение — НАЗВАНИЕ опции («ндс»), а не её id: именно так оно лежит
            // в gsRaschetProduct.pay_form, и формулы сравнивают названия.
            if (!empty($v['select_from_param'])) {
                $modelPath = $this->modx->getOption('core_path') . 'components/gtsshop/model/';
                if (is_dir($modelPath)) $this->modx->addPackage('gtsshop', $modelPath);
                if ($gsParam = $this->modx->getObject('gsParam', ['name' => $v['select_from_param']])) {
                    $c = $this->modx->newQuery('gsParamListSelect');
                    $c->where(['param_id' => $gsParam->get('id')]);
                    $c->sortby('id', 'ASC');
                    $rows = [];
                    foreach ($this->modx->getIterator('gsParamListSelect', $c) as $option) {
                        $name = $option->get('name');
                        $rows[] = ['id' => $name, 'content' => $name];
                    }
                    if ($rows) $selects[$field]['rows'] = $rows;
                }
                continue;
            }
            if ($v['type'] == 'select') {
                if ($gtsAPISelect = $this->modx->getObject('gtsAPISelect', ['field' => $field])) {
                    $rows0 = json_decode($gtsAPISelect->rows, 1);
                    $rows = [];
                    if (!is_array($rows0)) {
                        $rows0 = array_map('trim', explode(',', $gtsAPISelect->rows));
                    }
                    foreach ($rows0 as $row) {
                        if (count($row) == 2) {
                            $rows[] = $row;
                        } else {
                            $rows[] = [$row, $row];
                        }
                    }
                    $rowsEnd = [];
                    foreach ($rows as $row) {
                        $rowsEnd[] = [
                            'id' => $row[0],
                            'content' => $row[1],
                        ];
                    }
                    $selects[$field]['rows'] = $rowsEnd;
                }
            }
        }
        return $selects;
    }

    /**
     * Генерация полей для класса
     */
    public function gen_fields_class($class, $select = '*')
    {
        $fields0 = [];
        $fields = [];
        $selects = [];
        
        if ($select == '*') {
            if ($className = $this->modx->loadClass($class)) {
                if (isset($this->modx->map[$class])) {
                    foreach ($this->modx->map[$class]['fieldMeta'] as $field => $meta) {
                        $selects[$field] = 1;
                    }
                }
            }
        } else {
            $select = preg_replace_callback('/\(.*?\bAS\b/i', function ($matches) {
                return str_replace(",", "|", $matches[0]);
            }, $select);
            
            $selects0 = explode(',', $select);
            foreach ($selects0 as $k => $select) {
                $select = str_replace('|', ',', $select);
                if (strpos($select, '(') !== false) {
                    $tmp = array_map('trim', preg_split('/\bAS\b/i', $select));
                    if (isset($tmp[1])) {
                        $selects[$tmp[1]] = 2;
                    }
                } else {
                    $tmp = array_map('trim', preg_split('/\bAS\b/i', $select));
                    if (isset($tmp[1])) {
                        $selects[$tmp[1]] = 2;
                    } else {
                        $select = str_replace(['`', $class . '.', '.'], '', $select);
                        if ($select != 'id') $selects[$select] = 1;
                    }
                }
            }
        }
        if ($className = $this->modx->loadClass($class)) {
            if (isset($this->modx->map[$class])) {
                foreach ($this->modx->map[$class]['fieldMeta'] as $field => $meta) {
                    if (!isset($selects[$field]) or $selects[$field] == 2) continue;
                    switch ($meta['dbtype']) {
                        case 'varchar':
                            $fields[$field] = ['type' => 'text'];
                            break;
                        case 'text':
                        case 'longtext':
                            $fields[$field] = ['type' => 'textarea'];
                            break;
                        case 'int':
                            $fields[$field] = ['type' => 'number'];
                            break;
                        case 'double':
                        case 'decimal':
                            $fields[$field] = ['type' => 'decimal', 'FractionDigits' => 2];
                            break;
                        case 'tinyint':
                            if ($meta['phptype'] == 'boolean') {
                                $fields[$field] = ['type' => 'boolean'];
                            } else {
                                $fields[$field] = ['type' => 'number'];
                            }
                            break;
                        case 'date':
                            $fields[$field] = ['type' => 'date'];
                            break;
                        case 'datetime':
                            $fields[$field] = ['type' => 'datetime'];
                            break;
                    }
                }
            }
        }
        foreach ($selects as $field => $select) {
            if ($gtsAPITable = $this->modx->getObject('gtsAPITable', ['autocomplete_field' => $field])) {
                $fields0[$field] = [
                    'type' => 'autocomplete',
                    'table' => $gtsAPITable->table
                ];
                if (isset($fields[$field])) {
                    $fields0[$field]['class'] = $class;
                } else {
                    $fields0[$field] = ['type' => 'text', 'readonly' => 1];
                }
            } else if ($gtsAPISelect = $this->modx->getObject('gtsAPISelect', ['field' => $field])) {
                $fields0[$field] = [
                    'type' => 'select',
                ];
                if (isset($fields[$field])) {
                    $fields0[$field]['class'] = $class;
                } else {
                    $fields0[$field] = ['type' => 'text', 'readonly' => 1];
                }
            } else if (isset($fields[$field])) {
                $fields[$field]['class'] = $class;
                $fields0[$field] = $fields[$field];
            } else {
                $fields0[$field] = ['type' => 'text', 'readonly' => 1];
            }

        }
        return $fields0;
    }

    /**
     * Генерация полей для правила
     */
    public function gen_fields($rule)
    {
        $fields = ['id' => ['type' => 'view', 'class' => $rule['class']]];
        if (empty($rule['properties']['query']) or empty($rule['properties']['query']['select'])) {
            $fields = array_merge($fields, $this->gen_fields_class($rule['class']));
        } else {
            if (is_array($rule['properties']['query']['select'])) {
                foreach ($rule['properties']['query']['select'] as $class => $select) {
                    $fields = array_merge($fields, $this->gen_fields_class($class, $select));
                }
            }
        }
        if ($gtsAPITable = $this->modx->getObject('gtsAPITable', $rule['id'])) {
            $rule['properties']['fields'] = $fields;
            $gtsAPITable->properties = json_encode($rule['properties'], JSON_PRETTY_PRINT);
            $gtsAPITable->save();
        }

        return $fields;
    }

    /**
     * Сохранение стилей полей
     */
    public function save_fields_style($rule, $request)
    {
        // Проверка прав доступа - только Administrator
        if (!$this->modx->user->isMember('Administrator')) {
            return $this->error('Доступ запрещен. Требуются права администратора.');
        }
        
        if (empty($request['fields_style'])) {
            return $this->error('Не переданы стили полей');
        }
        
        // Получаем объект таблицы
        if (!$gtsAPITable = $this->modx->getObject('gtsAPITable', ['table' => $rule['table'], 'active' => 1])) {
            return $this->error('Таблица не найдена');
        }
        
        // Сохраняем стили как JSON
        $gtsAPITable->set('fields_style', json_encode($request['fields_style']));
        
        if ($gtsAPITable->save()) {
            return $this->success('Стили полей сохранены', [
                'fields_style' => $request['fields_style']
            ]);
        }
        
        return $this->error('Ошибка сохранения стилей');
    }

    /**
     * Сброс стилей полей
     */
    public function reset_fields_style($rule, $request)
    {
        // Проверка прав доступа - только Administrator
        if (!$this->modx->user->isMember('Administrator')) {
            return $this->error('Доступ запрещен. Требуются права администратора.');
        }
        
        // Получаем объект таблицы
        if (!$gtsAPITable = $this->modx->getObject('gtsAPITable', ['table' => $rule['table'], 'active' => 1])) {
            return $this->error('Таблица не найдена');
        }
        
        // Очищаем стили
        $gtsAPITable->set('fields_style', null);
        
        if ($gtsAPITable->save()) {
            return $this->success('Стили полей сброшены', [
                'fields_style' => null
            ]);
        }
        
        return $this->error('Ошибка сброса стилей');
    }

    /**
     * Действие-ссылка: actions.<имя>.link — куда ведёт кнопка (строки, меню строки или шапки).
     *   { id: 412 }                     — id ресурса → URL (makeUrl);
     *   { setting: 'tsklad_p_order2' }  — системная настройка с id ресурса → URL;
     *   { uri: 'logistika/x.html' }     — путь от корня сайта;
     *   { url: 'https://…' }            — адрес как есть;
     *   { tpl: '{412 | url}?id={$id}' } — шаблон Fenom по строке (у кнопки шапки — без полей строки).
     *   params: { id: 'id' }            — GET-параметры: имя => поле строки (значение с «=» в начале — константа);
     *   target: '_blank'                — окно (по умолчанию _blank).
     * Адрес строки считает read (gtsapi_links), у кнопки шапки — options (href). Клиенту уходит готовый адрес,
     * сам шаблон и настройки — нет.
     */
    protected function prepareActionLink($action)
    {
        if (empty($action['link']) || !is_array($action['link'])) return $action;
        $link = $action['link'];
        $action['link'] = ['target' => $link['target'] ?? '_blank'];
        if (!empty($action['head']) && empty($action['row'])) {
            $action['href'] = $this->actionLinkHref($link, []);
        }
        return $action;
    }

    /** Базовый адрес ссылки (без params) или результат шаблона */
    protected function actionLinkBase($link, $row)
    {
        if (isset($link['tpl'])) return trim($this->pdoTools->getChunk('@INLINE ' . $link['tpl'], $row));
        if (isset($link['id'])) return $this->modx->makeUrl((int)$link['id']);
        if (isset($link['setting'])) {
            $id = (int)$this->modx->getOption($link['setting']);
            return $id ? $this->modx->makeUrl($id) : '';
        }
        if (isset($link['uri'])) return $this->modx->getOption('base_url') . ltrim((string)$link['uri'], '/');
        if (isset($link['url'])) {
            $url = (string)$link['url'];
            // только http(s) и относительные — без javascript: и прочего
            return preg_match('~^(https?://|/|\./|[a-z0-9_-]+[/.])~i', $url) ? $url : '';
        }
        return '';
    }

    protected function actionLinkHref($link, $row)
    {
        $href = $this->actionLinkBase($link, $row);
        if ($href === '' || empty($link['params']) || !is_array($link['params'])) return $href;
        $query = [];
        foreach ($link['params'] as $name => $field) {
            $field = (string)$field;
            $query[$name] = (strpos($field, '=') === 0) ? substr($field, 1) : ($row[$field] ?? '');
        }
        return $href . (strpos($href, '?') === false ? '?' : '&') . http_build_query($query);
    }

    /** read: готовые адреса ссылок-действий строки — rows[i].gtsapi_links[имя действия] */
    protected function addRowLinks($rule, &$out)
    {
        if (empty($out['rows']) || empty($rule['properties']['actions'])) return;
        $links = [];
        foreach ($rule['properties']['actions'] as $name => $action) {
            if (!is_array($action) || empty($action['link']) || !is_array($action['link']) || empty($action['row'])) continue;
            if (!$this->checkPermissions($action)['success']) continue;
            $links[$name] = $action['link'];
        }
        if (!$links) return;
        foreach ($out['rows'] as $k => $row) {
            if (!is_array($row)) continue;
            $hrefs = [];
            foreach ($links as $name => $link) $hrefs[$name] = $this->actionLinkHref($link, $row);
            $out['rows'][$k]['gtsapi_links'] = $hrefs;
        }
    }

    /**
     * Права на поле: fields.<поле>.groups (группы через запятую) и / или .permissions (разрешения MODX через запятую) —
     * кто видит поле. Как у таблиц: задано и то и другое — нужны оба. Нет прав — поле убирается из правила целиком
     * (options, Excel, печать, запись), запрос не может по нему фильтровать и сортировать, а его значение и колонки
     * из hide_keys (сырые колонки, из которых поле собрано, например ['price']) вырезаются из ответа.
     */
    protected function applyFieldAccess($rule, &$request)
    {
        if (empty($rule['properties']['fields']) || !is_array($rule['properties']['fields'])) return $rule;
        $hidden = [];
        foreach ($rule['properties']['fields'] as $name => $desc) {
            if (!is_array($desc) || (empty($desc['groups']) && empty($desc['permissions']))) continue;
            $check = $this->checkPermissions(['groups' => $desc['groups'] ?? '', 'permissions' => $desc['permissions'] ?? '']);
            if (!empty($check['success'])) continue;
            $hidden[] = $name;
            foreach ((array)($desc['hide_keys'] ?? []) as $k) $hidden[] = (string)$k;
            unset($rule['properties']['fields'][$name]);
        }
        if (!$hidden) return $rule;
        $hidden = array_values(array_unique($hidden));
        $this->hiddenKeys = array_values(array_unique(array_merge($this->hiddenKeys, $hidden)));
        $rule['gtsapi_hidden_fields'] = $hidden;
        // запись и запросы: скрытые поля не пишутся, по ним не фильтруют и не сортируют
        foreach ($hidden as $k) unset($request[$k]);
        if (!empty($request['filters'])) {
            $filters = is_string($request['filters']) ? json_decode($request['filters'], true) : $request['filters'];
            if (is_array($filters)) {
                foreach ($hidden as $k) unset($filters[$k]);
                $request['filters'] = is_string($request['filters']) ? json_encode($filters) : $filters;
            }
        }
        if (!empty($request['sortField']) && in_array($request['sortField'], $hidden, true)) unset($request['sortField']);
        if (!empty($request['multiSortMeta']) && is_array($request['multiSortMeta'])) {
            $request['multiSortMeta'] = array_values(array_filter($request['multiSortMeta'], function ($s) use ($hidden) {
                return !in_array($s['field'] ?? '', $hidden, true);
            }));
        }
        return $rule;
    }

    /** Вырезать из ответа значения скрытых полей: data.rows[*], data.object, data (если это строка) */
    protected function stripHiddenKeys($resp)
    {
        if (empty($this->hiddenKeys) || !is_array($resp) || !isset($resp['data']) || !is_array($resp['data'])) return $resp;
        $strip = function (&$row) {
            if (!is_array($row)) return;
            foreach ($this->hiddenKeys as $k) unset($row[$k]);
        };
        if (isset($resp['data']['rows']) && is_array($resp['data']['rows'])) {
            foreach ($resp['data']['rows'] as &$row) $strip($row);
            unset($row);
        }
        if (isset($resp['data']['object']) && is_array($resp['data']['object'])) $strip($resp['data']['object']);
        if (isset($resp['data']['id'])) $strip($resp['data']);
        return $resp;
    }
}
