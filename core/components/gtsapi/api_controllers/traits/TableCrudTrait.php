<?php

require_once __DIR__ . '/TableLogTrait.php';

/**
 * Trait для CRUD операций таблицы
 * Содержит методы создания, чтения, обновления и удаления записей
 */
trait TableCrudTrait
{
    use TableLogTrait;

    /** Не перечитывать строку после create/update (пакетные операции, см. create()). */
    protected $skipReadAfterSave = false;
    /**
     * Нормализация значения поля перед записью в объект.
     * Пустая строка в поле типа date/datetime → NULL (иначе xPDO кладёт '0000-00-00'
     * / поле нельзя очистить с фронта — приходила пустая строка, дата не обнулялась).
     */
    protected function normalizeFieldValue($value, $desc)
    {
        $type = isset($desc['type']) ? $desc['type'] : '';
        if (($type === 'date' || $type === 'datetime') && $value === '') {
            return null;
        }
        return $value;
    }

    /**
     * Создание новой записи
     */
    public function create($rule, $request, $action)
    {
        $data = $this->addDefaultFields($rule, $request);
        $request = $this->request_array_to_json($request);
        if (!$obj = $this->modx->newObject($rule['class'], $data)) return $this->error('Ошибка. Возможно таблица не существует!', $request);
        
        // class link Редактирование 2 таблиц одновременно
        $set_data[$rule['class']] = [];
        $fields = [];
        if (!empty($rule['properties']['fields'])) {
            $fields = $rule['properties']['fields'];
            $ext_fields = [];
            foreach ($fields as $field => $desc) {
                if (isset($request[$field])) {
                    $field_arr = explode('.', $field);
                    if (count($field_arr) == 1) {
                        $val = $this->normalizeFieldValue($request[$field], $desc);
                        if (empty($desc['class']) or $desc['class'] == $rule['class']) {
                            $set_data[$rule['class']][$field] = $val;
                        } else {
                            $set_data[$desc['class']][$field] = $val;
                        }
                    } else if (count($field_arr) == 2) {
                        if (empty($desc['class']) or $desc['class'] == $rule['class']) {
                            $ext_fields[$field_arr[0]] = $rule['class'];
                            $set_data[$rule['class']][$field_arr[0]][$field_arr[1]] = $request[$field];
                        } else {
                            $ext_fields[$field_arr[0]] = $desc['class'];
                            $set_data[$desc['class']][$field_arr[0]][$field_arr[1]] = $request[$field];
                        }
                    } else if (count($field_arr) == 3) {
                        if (empty($desc['class']) or $desc['class'] == $rule['class']) {
                            $ext_fields[$field_arr[0]] = $rule['class'];
                            $set_data[$rule['class']][$field_arr[0]][$field_arr[1]][$field_arr[2]] = $request[$field];
                        } else {
                            $ext_fields[$field_arr[0]] = $desc['class'];
                            $set_data[$desc['class']][$field_arr[0]][$field_arr[1]][$field_arr[2]] = $request[$field];
                        }
                    }
                }
            }
            foreach ($ext_fields as $field => $class) {
                $set_data[$class][$field] = json_encode($set_data[$class][$field]);
            }
        } else {
            // Без whitelist полей запись запрещена (иначе mass-assignment — любой столбец из запроса)
            return $this->error('Запись запрещена: для таблицы "' . $rule['class'] . '" не настроены поля (properties.fields).');
        }


        $object_old = $obj->toArray();
        if (isset($request['id'])) {
            $object = $obj->fromArray($set_data[$rule['class']], '', true);
        } else {
            $object = $obj->fromArray($set_data[$rule['class']]);
        }
        
        $object_new = $obj->toArray();

        //class link Редактирование 2 таблиц одновременно
        if (!empty($rule['properties']['fields']) and !empty($rule['properties']['class_link'])) {
            foreach ($rule['properties']['class_link'] as $class => $class_link) {
                foreach ($fields as $field => $desc) {
                    if (isset($desc['class']) and $desc['class'] == $class and isset($set_data[$class][$field])) {
                        $object_new[$field] = $set_data[$class][$field];
                    }
                }
            }
        }

        $resp = $this->run_triggers($rule, 'before', $request['api_action'], $request, $object_old, $object_new, $obj);
        if (!$resp['success']) return $resp;

        if ($obj->save()) {
            $object = $obj->toArray();
            //class link Редактирование 2 таблиц одновременно
            if (isset($request['filters'])) {
                if (is_string($request['filters'])) $request['filters'] = json_decode($request['filters'], 1);
            }
            if (!empty($rule['properties']['fields']) and !empty($rule['properties']['class_link'])) {
                if (isset($request['filters']['insert_menu_id'])) {
                    $insert_menu_id = (int)$request['filters']['insert_menu_id']['constraints'][0]['value'];
                    foreach ($rule['properties']['class_link'] as $class => $class_link) {
                        foreach ($class_link as $field => $v) {
                            if ($v == 'insert_menu_id') {
                                $rule['properties']['class_link'][$class][$field] = $insert_menu_id;
                            }
                        }
                    }
                }
                foreach ($rule['properties']['class_link'] as $class => $class_link) {
                    if (!empty($set_data[$class])) {
                        $search = [];
                        foreach ($class_link as $field => $v) {
                            if (isset($object[$v])) {
                                $search[$field] = $object[$v];
                            } else if (is_numeric($v)) {
                                $search[$field] = $v;
                            }
                        }
                    }
                    if (!$link_obj = $this->modx->getObject($class, $search)) {
                        $link_obj = $this->modx->newObject($class, $search);
                    }
                    if ($link_obj) {
                        $link_obj->fromArray($set_data[$class]);
                        $link_obj->save();
                        foreach ($fields as $field => $desc) {
                            if (isset($desc['class']) and $desc['class'] == $class) {
                                $object[$field] = $link_obj->get($field);
                            }
                        }
                    }
                }
            }

            // Автоназначение sortfield если row_drag настроен как объект.
            // step — шаг приращения (default 10; можно step:1 для последовательной нумерации).
            if (!empty($rule['properties']['row_drag']) && is_array($rule['properties']['row_drag'])) {
                $sfField = $rule['properties']['row_drag']['sortfield'] ?? 'sortfield';
                $psField = $rule['properties']['row_drag']['parentsort'] ?? null;
                $sfStep  = (int)($rule['properties']['row_drag']['step'] ?? 10);
                if ($sfStep < 1) $sfStep = 10;
                $sfWhere = ["{$rule['class']}.id:!=" => $obj->get('id')];
                if ($psField) $sfWhere["{$rule['class']}.{$psField}"] = $obj->get($psField);
                $this->pdo->setConfig([
                    'class'  => $rule['class'],
                    'select' => ["MAX({$sfField}) as max_sf"],
                    'where'  => $sfWhere,
                    'return' => 'data',
                    'limit'  => 1,
                ]);
                $sfRes = $this->pdo->run();
                // Если sortfield явно передан в запросе (восстановление через undo) — не перезаписываем
                if (empty($request[$sfField])) {
                    $obj->set($sfField, (int)(isset($sfRes[0]['max_sf']) ? $sfRes[0]['max_sf'] : 0) + $sfStep);
                    $obj->save();
                }
                $object = $obj->toArray();
            }

            $resp = $this->run_triggers($rule, 'after', $request['api_action'], $request, $object_old, $object, $obj);
            // Пакетные операции (вставка из Excel) перечитывают таблицу целиком
            // после всех строк — читать каждую строку ещё и здесь незачем (у части
            // таблиц чтение дорогое: after-read триггеры ходят по сети).
            // Флаг — свойство контроллера, из запроса его не выставить.
            if (!empty($this->skipReadAfterSave)) {
                $readResp = ['success' => 1, 'data' => ['rows' => [$obj->toArray()]]];
            } else {
                $readRequest = ['ids' => $obj->get('id'), 'setTotal' => false, 'limit' => 1];
                $readRequest['filters'] = $request['filters'];
                $readResp = $this->read($rule, $readRequest, null, [], 'create');
            }
            if ($readResp['success'] && !empty($readResp['data']['rows'])) {
                $resp['data']['object'] = $readResp['data']['rows'][0];
            } else {
                $resp['data']['object'] = [];
            }
            if (!empty($rule['properties']['table_tree'])) {//table_tree
                $where = [
                    $rule['class'] . '.' . $rule['properties']['table_tree']['parentIdField'] => $resp['data']['object'][$rule['properties']['table_tree']['idField']]
                ];
                $resp['data']['object']['gtsapi_children_count'] = $this->modx->getCount($rule['class'], $where);
            }
            if (!$resp['success']) return $resp;

            $data = $resp['data'];
            // Подпись автокомплита для свежих строк дельты (напр. только что выбранный продукт),
            // иначе ячейка покажет пусто до перезагрузки — см. enrichRowsDeltaAutocomplete.
            $this->enrichRowsDeltaAutocomplete($data, $rule);

            $this->writeLog($rule, 'create', $obj->get('id'), $object_old, $object);

            if (!headers_sent()) header('HTTP/1.1 201 Created');
            return $this->success('created', $data);
        }
        return $this->error('create_error', $request);
    }

    /**
     * Чтение записей
     */
    public function read($rule, $request, $action, $where = [], $internal_action = '')
    {
        if (isset($rule['properties']['actions']['read']['custom'])) {
            $custom_action = explode('/', $rule['properties']['actions']['read']['custom']);
            if (count($custom_action) == 2 and isset($this->models[strtolower($custom_action[0])])) {
                $service = $this->models[strtolower($custom_action[0])];

                if (method_exists($service, 'handleRequest')) {
                    return $service->handleRequest($custom_action[1], $request);
                }
            }
        }
        $object_new = [];
        $resp = $this->run_triggers($rule, 'before', 'read', $request, [], $object_new, null, $internal_action);
        if (!$resp['success']) return $resp;
        
        $parents = 0;
        $default = [
            'class' => $rule['class'],
            'select' => [
                $rule['class'] => '*',
            ],
            'sortby' => [
                "{$rule['class']}.id" => 'DESC',
            ],
            'return' => 'data',
            'limit' => 0
        ];
        
        if (!empty($request['query'])) {
            if (empty($rule['properties']['queryes'][$request['query']]))
                return $this->error('not query');
            $default = array_merge($default, $rule['properties']['queryes'][$request['query']]);
        }
        if (!empty($rule['properties']['query'])) {
            if (isset($rule['properties']['query']['parents_option'])) {//parents_option
                $parents = $this->modx->getOption($rule['properties']['query']['parents_option']);
                $rule['properties']['query']['parents'] = $parents;
            }
            if (!empty($rule['properties']['query']['where'])) {
                foreach ($rule['properties']['query']['where'] as $k => $v1) {
                    if ($v1 === 'modx_user_id') {
                        $rule['properties']['query']['where'][$k] = $this->modx->user->id;
                    }
                }
            }
            $default = array_merge($default, $rule['properties']['query']);
        }
        // insert_menu_id (контекст дерева): берём из фильтра, иначе 0.
        // Заменяем ВСЕГДА — иначе на standalone-странице (пустые фильтры) литерал insert_menu_id ломает JOIN.
        $insert_menu_id = 0;
        if (isset($request['filters']['insert_menu_id'])) {
            $insert_menu_id = (int)$request['filters']['insert_menu_id']['constraints'][0]['value'];
            unset($request['filters']['insert_menu_id']);
        }
        $default = $this->replaceInsertMenuIdInArray($default, $insert_menu_id);
        $default = $this->treeParentWhere($rule, $request, $default);
        if (!empty($request['filters'])) {
            if (empty($default['where'])) $default['where'] = [];
            $default['where'] = array_merge($default['where'], $this->aplyFilters($rule, $request['filters']));
        }
        if (!empty($where)) {
            $default['where'] = array_merge($default['where'], $where);
        }
        $default['decodeJSON'] = 1;
        if (!empty($request['ids'])) {
            // ids — строка «1,2,3» (интерфейс) или массив (чат ИИ, read_rows).
            $default['where']["{$rule['class']}.id:IN"] = is_array($request['ids']) ? array_map('intval', $request['ids']) : explode(',', $request['ids']);
        }
        if (isset($request['limit'])) {
            $default['limit'] = $request['limit'];
        }
        if (isset($request['offset'])) {
            $default['offset'] = $request['offset'];
        } else {
            $request['offset'] = 0;
        }
        
        if (!empty($request['setTotal'])) {
            $default['setTotal'] = true;
        }
        
        // Получаем список полей из select для проверки сортировки
        $selectFields = $this->getSelectFieldsList($default, $rule);
        // html-поле с filter_field сортируется по исходной колонке (её имя должно быть в select)
        $sortAs = function ($name) use ($rule) {
            $ff = $rule['properties']['fields'][$name]['filter_field'] ?? null;
            return (is_string($ff) && $ff !== '' && strpos($ff, '.') === false) ? $ff : $name;
        };
        if (!empty($request['sortField'])) $request['sortField'] = $sortAs($request['sortField']);
        if (!empty($request['multiSortMeta']) && is_array($request['multiSortMeta'])) {
            foreach ($request['multiSortMeta'] as $i => $sort) {
                if (isset($sort['field'])) $request['multiSortMeta'][$i]['field'] = $sortAs($sort['field']);
            }
        }
        
        if (!empty($request['sortField'])) {
            // Проверяем наличие поля в select
            if (in_array($request['sortField'], $selectFields)) {
                $default['sortby'] = [
                    "{$request['sortField']}" => $request['sortOrder'] == 1 ? 'ASC' : 'DESC',
                ];
            }
        }
        if (!empty($request['multiSortMeta'])) {
            $default['sortby'] = [];
            foreach ($request['multiSortMeta'] as $sort) {
                // Проверяем наличие поля в select
                if (in_array($sort['field'], $selectFields)) {
                    $default['sortby']["{$sort['field']}"] = $sort['order'] == 1 ? 'ASC' : 'DESC';
                }
            }
        }
        if (isset($rule['properties']['group'])) {
            $default['sortby'] = [];
            foreach ($rule['properties']['group']['fields'] as $field => $v) {
                $default['sortby'][$field] = $v['order'];
            }
        }
        $this->pdo->setConfig($default);
        $rows0 = $this->pdo->run();
        // Без setTotal общего количества нет — отдаём число строк текущей выборки,
        // а не неинициализированную переменную (на PHP 8 это warning в каждом чтении)
        $total = is_array($rows0) ? count($rows0) : 0;
        if (!empty($request['setTotal'])) {
            $total = (int)$this->modx->getPlaceholder('total');
        }
        
        $row_setting = [];
        if (isset($rule['properties']['row_setting'])) {
            if (isset($rule['properties']['row_setting']['class'])) {
                foreach ($rows0 as $row) {
                    $row_setting[$row['id']]['class'] = $this->pdoTools->getChunk("@INLINE " . $rule['properties']['row_setting']['class'], $row);
                }
            }
        }
        
        if (isset($rule['properties']['fields'])) {
            $get_html = false;
            foreach ($rule['properties']['fields'] as $field => $v) {
                if (isset($v['type']) and $v['type'] == 'html' and isset($v['tpl'])) $get_html = true;
            }
            if ($get_html) {
                foreach ($rows0 as $k => $row) {
                    foreach ($rule['properties']['fields'] as $field => $v) {
                        if (isset($v['type']) and $v['type'] == 'html' and isset($v['tpl'])) {
                            $rows0[$k][$field] = $this->pdoTools->getChunk("@INLINE " . $v['tpl'], $row);
                        }
                    }
                }
            }
        }
        
        if (isset($rule['properties']['group']) and count($rows0) > 0) {
            $rows1 = $check_row = [];
            $select_row = $this->setSelectRow($rule, $rows0);
            $select_row_all = $this->setSelectRow($rule, $rows0);
            foreach ($rows0 as $row) {
                if (empty($check_row)) $check_row = $row;
                $check = true;
                $check_count = 0;
                $rows_current = [];
                foreach ($rule['properties']['group']['fields'] as $field => $v) {
                    if ($row[$field] != $check_row[$field]) {
                        $check = false;
                    }
                }
                if (!$check) {
                    $check_row = $row;
                    $add_sum_row = false;
                    foreach ($rows_current as $row_current) {
                        foreach ($rule['properties']['group']['select'] as $field => $v) {
                            if ($v['type_select'] == 'group') {
                                $row_current[$v['alias']] = $select_row[$field];
                            } else {
                                $add_sum_row = true;
                            }
                        }
                        $rows1[] = $row_current;
                    }
                    if ($check_count > 1 and $add_sum_row) {
                        $sum_row = [];
                        foreach ($rule['properties']['group']['select'] as $field => $v) {
                            if ($v['type_select'] != 'group') {
                                $sum_row[$field] = $select_row[$field];
                            }
                        }
                        $rows1[] = $sum_row;
                    }
                    $check_count = 0;
                    $select_row = $this->setSelectRow($rule);
                }
                $rows_current[] = $row;
                $check_count++;
                foreach ($rule['properties']['group']['select'] as $field => $v) {
                    switch ($v['type_aggs']) {
                        case 'count':
                            $select_row[$field]++;
                            $select_row_all[$field]++;
                            break;
                        case 'sum':
                            $select_row[$field] += $row[$field];
                            $select_row_all[$field] += $row[$field];
                            break;
                        case 'max':
                            if ($row[$field] > $select_row[$field]) $select_row[$field] = $row[$field];
                            if ($row[$field] > $select_row_all[$field]) $select_row_all[$field] = $row[$field];
                            break;
                        case 'min':
                            if ($row[$field] < $select_row[$field]) $select_row[$field] = $row[$field];
                            if ($row[$field] < $select_row_all[$field]) $select_row_all[$field] = $row[$field];
                            break;
                    }
                }
            }
            if ($add_sum_row) {
                $sum_row = [];
                foreach ($rule['properties']['group']['select'] as $field => $v) {
                    if ($v['type_select'] != 'group') {
                        $sum_row[$field] = $select_row[$field];
                    }
                }
                array_unshift($rows1, $sum_row);
            }
            $rows0 = $rows1;
        }
        if (isset($rule['properties']['reset_id']) and $rule['properties']['reset_id'] == 1 and count($rows0) > 0) {
            foreach ($rows0 as $k => $row) {
                $rows0[$k]['id'] = $request['offset'] + $k + 1;
            }
        }
        $filter_list = [];
        
        // Составляем список уникальных значений для каждого поля
        if (!empty($rule['properties']['fields']) && !empty($rows0)) {
            foreach ($rule['properties']['fields'] as $fieldName => $fieldConfig) {
                // Пропускаем поля, которые не нужно фильтровать
                if (isset($fieldConfig['modal_only']) && $fieldConfig['modal_only']) continue;
                if (isset($fieldConfig['no_filter']) && $fieldConfig['no_filter']) continue;
                
                // Собираем уникальные значения для поля
                $uniqueValues = [];
                foreach ($rows0 as $row) {
                    if (isset($row[$fieldName])) {
                        $value = $row[$fieldName];
                        // ⚠️ Значение-массив (json-поле, подзапись) ключом быть
                        // не может: на PHP 7 это было предупреждение и строка
                        // молча пропадала, на PHP 8 - исключение, и весь ответ
                        // /api/<таблица> падал. Списком фильтра такие значения
                        // всё равно не бывают.
                        if (is_array($value) || is_object($value)) continue;
                        // Преобразуем null и пустые строки в ''
                        if ($value === null || $value === '') {
                            $value = '';
                        }
                        // Используем значение как ключ для автоматической уникальности
                        $uniqueValues[$value] = $value;
                    }
                }
                
                // Если есть уникальные значения, добавляем их в filter_list
                if (!empty($uniqueValues)) {
                    // Сортируем значения
                    ksort($uniqueValues);
                    $filter_list[$fieldName] = array_values($uniqueValues);
                }
            }
        }
        
        // Подтягиваем значения m2m-полей (type:multiple) в строки для отображения в колонке
        $this->attachMultiple($rule['properties']['fields'], $rows0);

        $out = [
            'rows' => $rows0,
            'total' => $total,
            'row_setting' => $row_setting,
            'log' => $this->pdo->getTime(),
            'filter_list' => $filter_list
        ];
        if (!empty($rule['properties']['showLog'])) $out['log'] = $this->pdo->getTime();
        $out['autocomplete'] = $this->autocompletes($rule['properties']['fields'], $rows0, $request['offset']);
        
        if (!empty($rule['properties']['slTree'])) {
            $out['slTree'] = $this->getslTree($rule['properties']['slTree'], $rows0, $parents);
        }
        $resp = $this->run_triggers($rule, 'after', 'read', $request, $out, $object_new, null, $internal_action);
        
        if (!$resp['success']) return $resp;
        
        if (!empty($resp['data']['out'])) $out = $resp['data']['out'];
        if (!empty($resp['data']['timings'])) $out['timings'] = $resp['data']['timings'];
        
        if (!empty($rule['properties']['table_tree'])) {//table_tree
            foreach ($out['rows'] as $k => $row) {
                $where = [
                    $rule['class'] . '.' . $rule['properties']['table_tree']['parentIdField'] => $row[$rule['properties']['table_tree']['idField']]
                ];
                $out['rows'][$k]['gtsapi_children_count'] = $this->modx->getCount($rule['class'], $where);
            }
        }
        // действия-ссылки строки (actions.*.link): готовые адреса в rows[i].gtsapi_links
        $this->addRowLinks($rule, $out);
        return $this->success('', $out);
    }

    /**
     * Таблица-дерево (table_tree): условие на родителя из query.where
     * (обычно parent_id = 0 - «только корневые») снимается, когда запрос сам
     * говорит, чьих детей ему нужно: фильтр по полю родителя в ЛЮБОМ виде
     * (равно, список, больше) или конкретные ids.
     *
     * ⚠️ Раньше его перекрывал только фильтр «равно»: ключ совпадал, и
     * array_merge подменял значение. Интерфейс так и раскрывает строку, а
     * чат ИИ спрашивал детей нескольких строк списком («parent_id in [...]») или
     * «parent_id > 0» - и получал пусто: оба условия складывались через И с
     * parent_id = 0. Остальные условия конфига (например raschet_id) остаются.
     */
    protected function treeParentWhere($rule, $request, $default)
    {
        if (empty($rule['properties']['table_tree']['parentIdField']) || empty($default['where']) || !is_array($default['where'])) {
            return $default;
        }
        $parent = $rule['properties']['table_tree']['parentIdField'];
        $bare = function ($key) {
            $key = explode(':', (string)$key)[0];
            $dot = strrpos($key, '.');
            return $dot === false ? $key : substr($key, $dot + 1);
        };

        $asks = !empty($request['ids']);
        foreach ((array)($request['filters'] ?? []) as $field => $f) {
            if ($bare($field) === $parent) { $asks = true; break; }
        }
        if (!$asks) return $default;

        foreach (array_keys($default['where']) as $k) {
            if (!is_int($k) && $bare($k) === $parent) unset($default['where'][$k]);
        }
        return $default;
    }

    /**
     * Обновление записи
     */
    public function update($rule, $request, $action)
    {
        if ($obj = $this->modx->getObject($rule['class'], (int)$request['id'])) {
            $object_old = $obj->toArray();
            $data = [];
            $request = $this->request_array_to_json($request);
            $request = array_merge($request, $data);

            // Что форма прислала, но писать нельзя (форма шлёт строку целиком):
            //  - html / view — только отображение (у html значение при чтении заменено готовой разметкой);
            //  - только-для-чтения поля присоединённых классов — раньше проверку они пропускали, но class_link их
            //    записывал (правка примечания перезаписывала «План», даты и т. п. значениями из формы).
            $request = $this->dropNotWritable($rule, $request);
            // Пустая дата из формы не перезаписывает «нулевую» в базе: при чтении 0000-00-00 показывается пустым,
            // и форма возвращает null — значение не менялось
            $request = $this->keepZeroDates($rule, $request, $object_old);
            
            // Проверка readonly полей
            if (!empty($rule['properties']['fields'])) {
                foreach ($rule['properties']['fields'] as $field => $desc) {
                    if (!empty($desc['readonly']) && isset($request[$field])) {
                        // JOIN-поля (класс отличается от основного) — пропускаем.
                        if (!empty($desc['class']) && $desc['class'] !== $rule['class']) {
                            continue;
                        }
                        // Если поля нет в реальном объекте xPDO — оно не принадлежит
                        // основной таблице (JOIN/вычисляемое), сравнивать бесполезно.
                        if (!array_key_exists($field, $object_old)) {
                            continue;
                        }

                        // Получаем старое значение поля
                        $oldValue = $object_old[$field];
                        $newValue = $request[$field];

                        // Нормализация: пустые значения считаются эквивалентными.
                        // Булев false отдельно: (string)false даёт '', и readonly-поле
                        // типа boolean (в базе 0, с клиента false) выглядело изменённым.
                        if (is_bool($oldValue)) $oldValue = $oldValue ? 1 : 0;
                        if (is_bool($newValue)) $newValue = $newValue ? 1 : 0;
                        $oldNorm = ($oldValue === null) ? '' : (string)$oldValue;
                        $newNorm = ($newValue === null) ? '' : (string)$newValue;
                        if ($oldNorm === $newNorm) {
                            continue;
                        }
                        // Числовое сравнение для числовых представлений (1 vs "1", 0 vs false)
                        if (is_numeric($oldNorm) && is_numeric($newNorm) && (float)$oldNorm === (float)$newNorm) {
                            continue;
                        }

                        return $this->error('Поле "' . $field . '" доступно только для чтения и не может быть изменено', [
                            'field' => $field,
                            'old_value' => $oldValue,
                            'new_value' => $newValue
                        ]);
                    }
                }
            }
            
            //class link Редактирование 2 таблиц одновременно
            $set_data[$rule['class']] = [];
            $fields = [];
            if (!empty($rule['properties']['fields'])) {
                $fields = $rule['properties']['fields'];
                $ext_fields = [];
                // Какие колонки класса допускают NULL — нужно ниже, чтобы
                // явный null не уехал в NOT NULL колонку.
                $nullMeta = $this->modx->getFieldMeta($rule['class']);
                foreach ($fields as $field => $desc) {
                    // array_key_exists, а НЕ isset: присланный null — это «очисти
                    // поле», и его надо писать. На isset откат к версии с пустым
                    // полем молча не срабатывал (restore_version отдавал успех,
                    // а значение оставалось старым).
                    //
                    // Защита от обратной стороны: null пишем только в колонку,
                    // которая его допускает. Для NOT NULL колонки null в запросе
                    // игнорируем, как раньше, — иначе клиент, присылающий строку
                    // целиком с нулями, ронял бы запись.
                    if (array_key_exists($field, $request)) {
                        if ($request[$field] === null) {
                            $col = !empty($desc['field']) ? $desc['field'] : $field;
                            $nullable = isset($nullMeta[$col]['null']) ? (bool)$nullMeta[$col]['null'] : false;
                            if (!$nullable) continue;
                        }
                        $field_arr = explode('.', $field);
                        $desc['field'] = !empty($desc['field']) ? $desc['field'] : $field;
                        if (count($field_arr) == 1) {
                            $val = $this->normalizeFieldValue($request[$field], $desc);
                            if (empty($desc['class']) or $desc['class'] == $rule['class']) {
                                $set_data[$rule['class']][$desc['field']] = $val;
                            } else {
                                $set_data[$desc['class']][$desc['field']] = $val;
                            }
                        } else if (count($field_arr) == 2) {
                            if (empty($desc['class']) or $desc['class'] == $rule['class']) {
                                $ext_fields[$field_arr[0]] = $rule['class'];
                                $set_data[$rule['class']][$field_arr[0]][$field_arr[1]] = $request[$field];
                            } else {
                                $ext_fields[$field_arr[0]] = $desc['class'];
                                $set_data[$desc['class']][$field_arr[0]][$field_arr[1]] = $request[$field];
                            }
                        } else if (count($field_arr) == 3) {
                            if (empty($desc['class']) or $desc['class'] == $rule['class']) {
                                $ext_fields[$field_arr[0]] = $rule['class'];
                                $set_data[$rule['class']][$field_arr[0]][$field_arr[1]][$field_arr[2]] = $request[$field];
                            } else {
                                $ext_fields[$field_arr[0]] = $desc['class'];
                                $set_data[$desc['class']][$field_arr[0]][$field_arr[1]][$field_arr[2]] = $request[$field];
                            }
                        }
                    }
                }
                
                
                foreach ($ext_fields as $field => $class) {
                    if ($class == $rule['class']) {
                        if (is_array($object_old[$field])) {
                            $arr = $object_old[$field];
                        } else if (is_string($object_old[$field])) {
                            $arr = json_decode($object_old[$field]);
                        }
                        if (is_array($arr)) {
                            $set_data[$class][$field] = array_merge($arr, $set_data[$class][$field]);
                        }
                        $set_data[$class][$field] = json_encode($set_data[$class][$field]);
                    }
                }
            } else {
                // Без whitelist полей запись запрещена (иначе mass-assignment — любой столбец из запроса)
                return $this->error('Запись запрещена: для таблицы "' . $rule['class'] . '" не настроены поля (properties.fields).');
            }

            $object = $obj->fromArray($set_data[$rule['class']]);
            $object_new = $obj->toArray();
            if (isset($request['filters'])) {
                if (is_string($request['filters'])) $request['filters'] = json_decode($request['filters'], 1);
            }
            if (!empty($rule['properties']['class_link'])) {
                if (isset($request['filters']['insert_menu_id'])) {
                    $insert_menu_id = (int)$request['filters']['insert_menu_id']['constraints'][0]['value'];
                    foreach ($rule['properties']['class_link'] as $class => $class_link) {
                        foreach ($class_link as $field => $v) {
                            if ($v == 'insert_menu_id') {
                                $rule['properties']['class_link'][$class][$field] = $insert_menu_id;
                            }
                        }
                    }
                }
            }
            //class link Редактирование 2 таблиц одновременно
            if (!empty($rule['properties']['fields']) and !empty($rule['properties']['class_link'])) {
                foreach ($rule['properties']['class_link'] as $class => $class_link) {
                    foreach ($fields as $field => $desc) {
                        if (isset($desc['class']) and $desc['class'] == $class and isset($set_data[$class][$field])) {
                            $object_new[$field] = $set_data[$class][$field];
                        }
                    }
                }
            }

            $resp = $this->run_triggers($rule, 'before', 'update', $request, $object_old, $object_new, $obj);
            
            if (!$resp['success']) return $resp;
            
            if ($obj->save()) {
                $object = $obj->toArray();
                
                //class link Редактирование 2 таблиц одновременно
                if (!empty($rule['properties']['fields']) and !empty($rule['properties']['class_link'])) {
                    foreach ($rule['properties']['class_link'] as $class => $class_link) {
                        if (!empty($set_data[$class])) {
                            $search = [];
                            foreach ($class_link as $field => $v) {
                                if ($field == 'fenom_tpl') {
                                    $chunk = $this->pdoTools->getChunk("@INLINE $v", $object);
                                    $arr = json_decode($chunk, 1);
                                    if (is_array($arr)) {
                                        $search = array_merge($search, $arr);
                                    }
                                    
                                } else if (isset($object[$v])) {
                                    $search[$field] = $object[$v];
                                } else if (is_numeric($v)) {
                                    $search[$field] = $v;
                                }
                            }
                            if (empty($search)) continue;
                            if (!$link_obj = $this->modx->getObject($class, $search)) {
                                $link_obj = $this->modx->newObject($class, $search);
                            }
                            if ($link_obj) {
                                
                                $link_obj->fromArray($set_data[$class]);
                                $link_obj->save();
                                foreach ($fields as $field => $desc) {
                                    if (isset($desc['class']) and $desc['class'] == $class) {
                                        $object[$field] = $link_obj->get($field);
                                    }
                                }
                            }
                        }
                    }
                }

                $resp = $this->run_triggers($rule, 'after', 'update', $request, $object_old, $object, $obj);

                if (!empty($this->skipReadAfterSave)) {
                    // см. create(): пакетная операция перечитает таблицу сама
                    $readResp = ['success' => 1, 'data' => ['rows' => [$obj->toArray()]]];
                } else {
                    $readRequest = ['ids' => $obj->get('id'), 'setTotal' => false, 'limit' => 1];
                    if (isset($request['filters'])) {
                        $readRequest['filters'] = $request['filters'];
                    }
                    $readResp = $this->read($rule, $readRequest, null, [], 'update');
                }

                if ($readResp['success'] && !empty($readResp['data']['rows'])) {
                    $resp['data']['object'] = $readResp['data']['rows'][0];
                } else {
                    $resp['data']['object'] = [];
                }
                if (!empty($rule['properties']['table_tree'])) {//table_tree
                    $where = [
                        $rule['class'] . '.' . $rule['properties']['table_tree']['parentIdField'] => $resp['data']['object'][$rule['properties']['table_tree']['idField']]
                    ];
                    $resp['data']['object']['gtsapi_children_count'] = $this->modx->getCount($rule['class'], $where);
                }
                if (!$resp['success']) return $resp;
                $data = $resp['data'];
                // Подпись автокомплита для свежих строк дельты (напр. только что выбранный продукт),
                // иначе ячейка покажет пусто до перезагрузки — см. enrichRowsDeltaAutocomplete.
                $this->enrichRowsDeltaAutocomplete($data, $rule);

                $this->writeLog($rule, 'update', $obj->get('id'), $object_old, $object);

                //uniTree
                $uniTreeTable = $this->setUniTreeTitle($rule, $obj);
                if (!empty($uniTreeTable)) $data['uniTreeTable'] = $uniTreeTable;
                return $this->success('update', $data);
            }
        }
        return $this->error('update_error', ['action' => $action, 'rule' => $rule, 'request' => $request]);
    }

    /**
     * Слияние data after-триггеров при удалении нескольких строк.
     * rows_delta: upsert мёрджим по id, delete/customFields/row_setting объединяем,
     * refresh_price/refresh_table — ИЛИ. Прочие ключи — последний выигрывает.
     */
    protected function mergeDeleteTriggerData($acc, $data)
    {
        foreach ($data as $k => $v) {
            if ($k === 'rows_delta' && is_array($v)) {
                if (!isset($acc['rows_delta'])) {
                    $acc['rows_delta'] = ['upsert' => [], 'delete' => [], 'customFields' => [], 'row_setting' => []];
                    if (isset($v['table'])) $acc['rows_delta']['table'] = $v['table'];
                }
                if (!empty($v['upsert'])) {
                    $byId = [];
                    foreach ($acc['rows_delta']['upsert'] as $r) { if (isset($r['id'])) $byId[$r['id']] = $r; }
                    foreach ($v['upsert'] as $r) { if (isset($r['id'])) $byId[$r['id']] = $r; }
                    $acc['rows_delta']['upsert'] = array_values($byId);
                }
                if (!empty($v['delete']))       $acc['rows_delta']['delete'] = array_values(array_unique(array_merge($acc['rows_delta']['delete'], $v['delete'])));
                if (!empty($v['customFields']))  $acc['rows_delta']['customFields'] = $acc['rows_delta']['customFields'] + $v['customFields'];
                if (!empty($v['row_setting']))   $acc['rows_delta']['row_setting']  = $acc['rows_delta']['row_setting'] + $v['row_setting'];
            } elseif ($k === 'refresh_price' || $k === 'refresh_table') {
                if (!empty($v)) $acc[$k] = 1;
            } else {
                $acc[$k] = $v;
            }
        }
        return $acc;
    }

    /**
     * Удаление записей
     */
    public function delete($rule, $request, $action)
    {
        if (!empty($request['ids']) || (!empty($rule['properties']['data_fields']) && !empty($request['data_fields_values']))) {
            $where = [];
            
            // Если есть data_fields и data_fields_values, формируем where на основе полей
            if (!empty($rule['properties']['data_fields']) && !empty($request['data_fields_values'])) {
                $dataFields = $rule['properties']['data_fields'];
                $dataFieldsValues = $request['data_fields_values'];
                
                // Формируем OR условие для каждой строки, но внутри каждой строки AND условие
                $orConditions = [];
                foreach ($dataFieldsValues as $rowData) {
                    $andCondition = [];
                    foreach ($dataFields as $field) {
                        if (isset($rowData[$field])) {
                            $andCondition[$field] = $rowData[$field];
                        }
                    }
                    if (!empty($andCondition)) {
                        $orConditions[] = $andCondition;
                    }
                }
                
                if (!empty($orConditions)) {
                    if (count($orConditions) == 1) {
                        // Если только одна строка, используем простое AND условие
                        $where = $orConditions[0];
                    } else {
                        // Если несколько строк, используем OR между группами AND условий
                        $where = [];
                        foreach ($orConditions as $index => $condition) {
                            if ($index == 0) {
                                $where = array_merge($where, $condition);
                            } else {
                                foreach ($condition as $field => $value) {
                                    $where['OR:' . $field . ':' . $index] = $value;
                                }
                            }
                        }
                    }
                }
            } else {
                // Используем стандартную логику с ids
                if (is_string($request['ids'])) $request['ids'] = explode(',', $request['ids']);
                $where = ['id:IN' => $request['ids']];
            }
            
            if (!empty($where)) {
                $objs = $this->modx->getIterator($rule['class'], $where);

                // Данные after-триггеров (напр. rows_delta/refresh_price при пересчёте родителя)
                // мёрджим в ответ — как это делает update. Без этого delete отдавал только ids.
                $triggerData = [];
                foreach ($objs as $obj) {
                    $object_old = $obj->toArray();
                    $emptyFields = []; // run_triggers принимает $fields по ссылке — нужна переменная, не литерал
                    $resp = $this->run_triggers($rule, 'before', 'delete', $emptyFields, $object_old);
                    if (!$resp['success']) return $resp;

                    if ($obj->remove()) {
                        $resp = $this->run_triggers($rule, 'after', 'delete', $emptyFields, $object_old);
                        if (!$resp['success']) return $resp;
                        if (!empty($resp['data']) && is_array($resp['data'])) {
                            $triggerData = $this->mergeDeleteTriggerData($triggerData, $resp['data']);
                        }
                        $this->writeLog($rule, 'delete', $object_old['id'], $object_old, null);
                    }
                }
                return $this->success('delete', array_merge(['ids' => $request['ids']], $triggerData));
            }
        }
        return $this->error('delete_error');
    }

    /**
     * Копирование записей
     */
    public function copy($rule, $request, $action)
    {
        $saved = [];
        
        // Получаем записи для копирования
        if (!empty($request['ids'])) {
            if (is_string($request['ids'])) {
                $request['ids'] = explode(',', $request['ids']);
            } else if (is_numeric($request['ids'])) {
                $request['ids'] = [(int)$request['ids']];
            } else if (!is_array($request['ids'])) {
                $request['ids'] = [$request['ids']];
            }
            
            // Проверяем, что записи существуют
            $count = $this->modx->getCount($rule['class'], ['id:IN' => $request['ids']]);
            if ($count == 0) {
                return $this->error('Записи для копирования не найдены');
            }
            
            $old_rows = $this->modx->getIterator($rule['class'], ['id:IN' => $request['ids']]);
        } else {
            return $this->error('Не указаны ID записей для копирования');
        }
        
        // Получаем конфигурацию копирования из action
        $copy_config = $action;
        
        foreach ($old_rows as $old_obj) {
            $old_row = $old_obj->toArray();
            $new_row = $old_row;
            unset($new_row['id']);
            
            // Применяем значения по умолчанию из add_fields
            if (!empty($copy_config['add_fields'])) {
                foreach ($copy_config['add_fields'] as $field => $field_config) {
                    if (isset($request[$field])) {
                        $new_row[$field] = $request[$field];
                    } else if (isset($field_config['default'])) {
                        $new_row[$field] = $field_config['default'];
                    }
                }
            }
            
            // Устанавливаем шаблон по умолчанию
            if (!empty($copy_config['default_template'])) {
                $new_row['template'] = $copy_config['default_template'];
            }
            
            // Создаем новый объект
            if (!$new_obj = $this->modx->newObject($rule['class'], $new_row)) {
                $saved[] = $this->error('Ошибка создания объекта', ['class' => $rule['class']]);
                continue;
            }
            
            $object_old = [];
            $object_new = $new_obj->toArray();
            
            // Запускаем триггеры before
            $resp = $this->run_triggers($rule, 'before', 'copy', $request, $object_old, $object_new, $new_obj);
            if (!$resp['success']) {
                $saved[] = $resp;
                continue;
            }
            
            if ($new_obj->save()) {
                $new_row = $new_obj->toArray();
                $resp = $this->success('Объект скопирован', ['id' => $new_obj->get('id'), 'class' => $rule['class']]);
                $saved[] = $resp;
                
                // Копируем связанные таблицы many
                if (!empty($copy_config['child']['many'])) {
                    foreach ($copy_config['child']['many'] as $child_class => $child_alias) {
                        $resp1 = $this->copy_many($rule['class'], $child_class, $child_alias, $old_row, $new_row);
                        $resp1['subtables'] = 1;
                        $resp1['subtable_name'] = $child_class;
                        $saved[] = $resp1;
                    }
                }
                
                // Копируем связанные таблицы one
                if (!empty($copy_config['child']['one'])) {
                    foreach ($copy_config['child']['one'] as $child_class => $child_alias) {
                        $resp1 = $this->copy_one($rule['class'], $child_class, $child_alias, $old_row, $new_row);
                        $resp1['subtables'] = 1;
                        $resp1['subtable_name'] = $child_class;
                        $saved[] = $resp1;
                    }
                }
                
                // Запускаем триггеры after
                $resp = $this->run_triggers($rule, 'after', 'copy', $request, $old_row, $new_row, $new_obj);
                if (!$resp['success']) {
                    $saved[] = $resp;
                }
            } else {
                $saved[] = $this->error('Ошибка сохранения объекта', ['class' => $rule['class']]);
            }
        }
        
        // Проверяем наличие ошибок
        $error = '';
        foreach ($saved as $s) {
            if (!$s['success']) {
                if (!empty($s['subtables'])) {
                    $error .= $s['subtable_name'] . ' ' . $s['message'] . "\r\n";
                } else {
                    $error .= "Объект {$s['class']} не скопирован: {$s['message']}\r\n";
                }
            }
        }
        
        if (!$error) {
            return $this->success('Записи успешно скопированы', ['saved' => $saved]);
        }
        return $this->error($error, $saved);
        
    }
    
    /**
     * Копирование связанной записи (one)
     */
    public function copy_one($class, $child_class, $child_alias, $old_row, $new_row)
    {
        $saved = [];
        
        if (!$source = $this->modx->getObject($class, (int)$old_row['id'])) {
            return $this->error('Исходный объект не найден', ['class' => $class, 'id' => $old_row['id']]);
        }
        
        if (!$dest = $this->modx->getObject($class, (int)$new_row['id'])) {
            return $this->error('Целевой объект не найден', ['class' => $class, 'id' => $new_row['id']]);
        }
        
        if (!$ch = $source->getOne($child_alias)) {
            return $this->success('Связанный объект не найден', ['child_alias' => $child_alias]);
        }
        
        if ($newchild = $this->modx->newObject($child_class, $ch->toArray())) {
            $newchild->addOne($dest);
            $newchild->save();
        }
        
        return $this->success('Связанный объект скопирован', $saved);
    }
    
    /**
     * Копирование связанных записей (many)
     */
    public function copy_many($class, $child_class, $child_alias, $old_row, $new_row)
    {
        $saved = [];
        
        if (!$source = $this->modx->getObject($class, (int)$old_row['id'])) {
            return $this->error('Исходный объект не найден', ['class' => $class, 'id' => $old_row['id']]);
        }
        
        if (!$dest = $this->modx->getObject($class, (int)$new_row['id'])) {
            return $this->error('Целевой объект не найден', ['class' => $class, 'id' => $new_row['id']]);
        }
        
        if (!$childs = $source->getMany($child_alias)) {
            return $this->success('Связанные объекты не найдены', ['child_alias' => $child_alias]);
        }
        
        // Удаляем существующие связанные объекты у целевого объекта
        if ($dest_childs = $dest->getMany($child_alias)) {
            foreach ($dest_childs as $dch) {
                $dch->remove();
            }
        }
        
        // Копируем связанные объекты
        foreach ($childs as $ch) {
            if ($newchild = $this->modx->newObject($child_class, $ch->toArray())) {
                $newchild->addOne($dest);
                $newchild->save();
            }
        }
        
        return $this->success('Связанные объекты скопированы', $saved);
    }

    // writeLog вынесен в общий TableLogTrait (переиспользуется деревом).

    /**
     * Подтягивает значения m2m-полей (type:multiple) в строки для отображения в колонке таблицы.
     * Батчем: связи из table_link по main_id IN (ids), затем тайтлы из table по slave_id.
     * Кладёт в $row[fieldName] строку «тайтл1, тайтл2».
     */
    protected function attachMultiple($fields, &$rows)
    {
        if (empty($fields) || !is_array($fields) || empty($rows)) return;
        $ids = [];
        foreach ($rows as $r) { if (isset($r['id'])) $ids[] = (int)$r['id']; }
        if (empty($ids)) return;
        $idsList = implode(',', $ids);
        foreach ($fields as $fname => $f) {
            if (!is_array($f) || ($f['type'] ?? '') !== 'multiple') continue;
            if (empty($f['table_link']) || empty($f['table']) || empty($f['main_id']) || empty($f['slave_id'])) continue;
            try {
                $linkTable   = $this->modx->getTableName($f['table_link']);
                $targetTable = $this->modx->getTableName($f['table']);
                if (empty($linkTable) || empty($targetTable)) continue;
                $mainId   = preg_replace('/[^a-zA-Z0-9_]/', '', $f['main_id']);
                $slaveId  = preg_replace('/[^a-zA-Z0-9_]/', '', $f['slave_id']);
                $titleCol = preg_replace('/[^a-zA-Z0-9_]/', '', !empty($f['title_field']) ? $f['title_field'] : 'name');
                // связи main_id => [slave_id]
                $linkMap = []; $slaveSet = [];
                $stmt = $this->modx->query("SELECT `{$mainId}` mid, `{$slaveId}` sid FROM {$linkTable} WHERE `{$mainId}` IN ({$idsList})");
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $lr) { $linkMap[$lr['mid']][] = $lr['sid']; $slaveSet[(int)$lr['sid']] = 1; }
                }
                // тайтлы slave
                $titles = [];
                if (!empty($slaveSet)) {
                    $slaveList = implode(',', array_keys($slaveSet));
                    $tstmt = $this->modx->query("SELECT id, `{$titleCol}` t FROM {$targetTable} WHERE id IN ({$slaveList})");
                    if ($tstmt) { foreach ($tstmt->fetchAll(PDO::FETCH_ASSOC) as $tr) { $titles[$tr['id']] = $tr['t']; } }
                }
                foreach ($rows as &$row) {
                    $rid = isset($row['id']) ? $row['id'] : null;
                    $vals = [];
                    if ($rid !== null && !empty($linkMap[$rid])) {
                        foreach ($linkMap[$rid] as $sid) { $vals[] = isset($titles[$sid]) ? $titles[$sid] : $sid; }
                    }
                    $row[$fname] = implode(', ', $vals);
                }
                unset($row);
            } catch (Exception $e) {
                $this->modx->log(modX::LOG_LEVEL_ERROR, 'gtsAPI attachMultiple error: ' . $e->getMessage());
            }
        }
    }

    /** Убрать из запроса записи поля, которые писать нельзя: html / view и readonly присоединённых классов */
    protected function dropNotWritable($rule, $request)
    {
        if (empty($rule['properties']['fields']) || !is_array($rule['properties']['fields'])) return $request;
        foreach ($rule['properties']['fields'] as $field => $desc) {
            if (!is_array($desc) || !array_key_exists($field, $request)) continue;
            $type = $desc['type'] ?? '';
            if ($type === 'html' || $type === 'view') {
                if ($field !== 'id') unset($request[$field]);
                continue;
            }
            $joined = !empty($desc['class']) && $desc['class'] !== $rule['class'];
            if ($joined && $this->pasteRestricted($desc, 'readonly')) unset($request[$field]);
        }
        return $request;
    }

    /** Поля date / datetime: пустое значение из запроса при «нулевой» дате в базе (своей или class_link) — не писать */
    protected function keepZeroDates($rule, $request, $object_old)
    {
        if (empty($rule['properties']['fields']) || !is_array($rule['properties']['fields'])) return $request;
        // как «нулевую» дату в базе xPDO отдаёт и -0001-11-30 (toArray / get)
        $zero = ['0000-00-00', '0000-00-00 00:00:00', '-0001-11-30', '-0001-11-30 00:00:00'];
        $linked = [];
        foreach ($rule['properties']['fields'] as $field => $desc) {
            if (!is_array($desc) || !in_array($desc['type'] ?? '', ['date', 'datetime'], true)) continue;
            if (!array_key_exists($field, $request) || ($request[$field] !== null && $request[$field] !== '')) continue;
            $col = !empty($desc['field']) ? $desc['field'] : $field;
            $cls = !empty($desc['class']) ? $desc['class'] : $rule['class'];
            if ($cls === $rule['class']) {
                $old = $object_old[$col] ?? null;
            } else {
                // запись присоединённого класса по class_link (как её найдёт сохранение)
                if (!array_key_exists($cls, $linked)) {
                    $linked[$cls] = null;
                    $map = $rule['properties']['class_link'][$cls] ?? null;
                    if (is_array($map)) {
                        $search = [];
                        foreach ($map as $f => $v) {
                            if (isset($object_old[$v])) $search[$f] = $object_old[$v];
                            else if (is_numeric($v)) $search[$f] = $v;
                        }
                        if ($search && ($o = $this->modx->getObject($cls, $search))) $linked[$cls] = $o->toArray();
                    }
                }
                $old = $linked[$cls][$col] ?? null;
            }
            if ($old !== null && in_array((string)$old, $zero, true)) unset($request[$field]);
        }
        return $request;
    }
}
