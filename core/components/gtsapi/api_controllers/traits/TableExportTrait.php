
<?php

/**
 * Trait для экспорта и печати данных
 * Содержит методы экспорта в Excel и печати таблиц
 */
trait TableExportTrait
{
    /**
     * Экспорт данных в Excel
     */
    public function excel_export($rule, $request)
    {
        // Проверяем, включено ли действие excel_export
        if (isset($rule['properties']['actions']['excel_export']) && $rule['properties']['actions']['excel_export'] === false) {
            return $this->error('Excel export is disabled');
        }

        // Подключаем PHPExcel: пакет PHPExcel, а если его нет — старая копия в getTables
        if (!$phpExcelPath = gtsAPI::phpExcelPath($this->modx)) {
            return $this->error('Не найдена библиотека PHPExcel. Установите пакет PHPExcel '
                . 'или проверьте настройку phpexcel_path');
        }
        require_once $phpExcelPath . 'PHPExcel.php';

        try {
            // Создаем новый объект PHPExcel
            $objPHPExcel = new PHPExcel();
            $objPHPExcel->getProperties()
                ->setCreator("gtsAPI")
                ->setLastModifiedBy("gtsAPI")
                ->setTitle("Export Data")
                ->setSubject("Export Data")
                ->setDescription("Data exported from gtsAPI");

            $sheet = $objPHPExcel->getActiveSheet();
            $sheet->setTitle('Data');

            // Получаем поля
            $fields = [];
            if (!empty($rule['properties']['fields'])) {
                $fields = $rule['properties']['fields'];
            } else {
                if ($rule['type'] == 1) $fields = $this->gen_fields($rule);
            }

            // Если есть form.fields в настройках excel_export, добавляем данные формы
            $formData = [];
            
            if (isset($rule['properties']['actions']['excel_export']['form']['fields']) && !empty($request['filters'])) {
                $formFields = $rule['properties']['actions']['excel_export']['form']['fields'];
                $currentRow = 1;
                
                foreach ($formFields as $fieldName => $fieldConfig) {
                    // Определяем имя поля для поиска в фильтрах
                    $filterFieldName = $fieldName;
                    if (isset($fieldConfig['class']) && isset($fieldConfig['as'])) {
                        $filterFieldName = $fieldConfig['class'] . '.' . $fieldConfig['as'];
                    }
                    
                    if (isset($request['filters'][$filterFieldName])) {
                        // Обработка формата constraints
                        if (isset($request['filters'][$filterFieldName]['constraints']) && is_array($request['filters'][$filterFieldName]['constraints'])) {
                            // Берем первое значение из constraints
                            $value = $request['filters'][$filterFieldName]['constraints'][0]['value'] ?? '';
                        } else {
                            $value = $request['filters'][$filterFieldName]['value'] ?? $request['filters'][$filterFieldName];
                        }
                        
                        // Обработка autocomplete полей
                        if (isset($fieldConfig['type']) && $fieldConfig['type'] === 'autocomplete' && isset($fieldConfig['table'])) {
                            if ($gtsAPITable = $this->modx->getObject('gtsAPITable', ['table' => $fieldConfig['table'], 'active' => 1])) {
                                $properties = json_decode($gtsAPITable->properties, 1);
                                if (is_array($properties) && isset($properties['autocomplete'])) {
                                    $this->addPackages($gtsAPITable->package_id);
                                    $class = $gtsAPITable->class ? $gtsAPITable->class : $fieldConfig['table'];
                                    if ($obj = $this->modx->getObject($class, $value)) {
                                        // Проверяем наличие tpl шаблона
                                        if (!empty($properties['autocomplete']['tpl'])) {
                                            $value = $this->htmlToInlineText(
                                                $this->pdoTools->getChunk("@INLINE " . $properties['autocomplete']['tpl'], $obj->toArray())
                                            );
                                        } else {
                                            $displayField = 'name';
                                            $value = $obj->get($displayField);
                                        }
                                    }
                                }
                            }
                        }
                        
                        // Обработка multiautocomplete полей
                        if (isset($fieldConfig['type']) && $fieldConfig['type'] === 'multiautocomplete' && isset($fieldConfig['table'])) {
                            // Сначала получаем основной объект multiautocomplete
                            if ($gtsAPITable = $this->modx->getObject('gtsAPITable', ['table' => $fieldConfig['table'], 'active' => 1])) {
                                $properties = json_decode($gtsAPITable->properties, 1);
                                if (is_array($properties) && isset($properties['autocomplete'])) {
                                    $this->addPackages($gtsAPITable->package_id);
                                    $class = $gtsAPITable->class ? $gtsAPITable->class : $fieldConfig['table'];
                                    if ($obj = $this->modx->getObject($class, $value)) {
                                        // Проверяем наличие tpl шаблона для основного объекта
                                        if (!empty($properties['autocomplete']['tpl'])) {
                                            $mainDisplayValue = $this->htmlToInlineText(
                                                $this->pdoTools->getChunk("@INLINE " . $properties['autocomplete']['tpl'], $obj->toArray())
                                            );
                                        } else {
                                            $displayField = 'name';
                                            $mainDisplayValue = $obj->get($displayField);
                                        }
                                        
                                        $label = $fieldConfig['label'] ?? $fieldName;
                                        if ($label !== '') {
                                            $sheet->setCellValue('A' . $currentRow, $label . ':');
                                            $sheet->getStyle('A' . $currentRow)->getFont()->setBold(true);
                                        }
                                        $sheet->setCellValue('B' . $currentRow, $mainDisplayValue);
                                        if (!empty($fieldConfig['bold'])) {
                                            $sheet->getStyle('B' . $currentRow)->getFont()->setBold(true);
                                        }
                                        $currentRow++;
                                        
                                        // Теперь обрабатываем search поля
                                        if (isset($fieldConfig['search'])) {
                                            foreach ($fieldConfig['search'] as $searchFieldKey => $searchFieldConfig) {
                                                // Определяем имя поля для поиска в фильтрах для search полей
                                                $searchFilterFieldName = $searchFieldKey;
                                                
                                                if (isset($searchFieldConfig['table'])) {
                                                    // Ищем значение в основном объекте
                                                    $searchValue = $obj->get($searchFieldKey) ?? '';
                                                    
                                                    if (!empty($searchValue)) {
                                                        if ($searchGtsAPITable = $this->modx->getObject('gtsAPITable', ['table' => $searchFieldConfig['table'], 'active' => 1])) {
                                                            $searchProperties = json_decode($searchGtsAPITable->properties, 1);
                                                            if (is_array($searchProperties) && isset($searchProperties['autocomplete'])) {
                                                                $this->addPackages($searchGtsAPITable->package_id);
                                                                $searchClass = $searchGtsAPITable->class ? $searchGtsAPITable->class : $searchFieldConfig['table'];
                                                                if ($searchObj = $this->modx->getObject($searchClass, $searchValue)) {
                                                                    // Проверяем наличие tpl шаблона
                                                                    if (!empty($searchProperties['autocomplete']['tpl'])) {
                                                                        $searchDisplayValue = $this->htmlToInlineText(
                                                                            $this->pdoTools->getChunk("@INLINE " . $searchProperties['autocomplete']['tpl'], $searchObj->toArray())
                                                                        );
                                                                    } else {
                                                                        $searchDisplayField = 'name';
                                                                        $searchDisplayValue = $searchObj->get($searchDisplayField);
                                                                    }
                                                                    
                                                                    $searchLabel = $searchFieldConfig['label'] ?? $searchFieldKey;
                                                                    if ($searchLabel !== '') {
                                                                        $sheet->setCellValue('A' . $currentRow, $searchLabel . ':');
                                                                        $sheet->getStyle('A' . $currentRow)->getFont()->setBold(true);
                                                                    }
                                                                    $sheet->setCellValue('B' . $currentRow, $searchDisplayValue);
                                                                    if (!empty($searchFieldConfig['bold'])) {
                                                                        $sheet->getStyle('B' . $currentRow)->getFont()->setBold(true);
                                                                    }
                                                                    $currentRow++;
                                                                }
                                                            }
                                                        }
                                                    }
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                        
                        // Для multiautocomplete не выводим основное поле внизу
                        if (!(isset($fieldConfig['type']) && $fieldConfig['type'] === 'multiautocomplete')) {
                            $label = $fieldConfig['label'] ?? $fieldName;
                            if ($label !== '') {
                                $sheet->setCellValue('A' . $currentRow, $label . ':');
                                $sheet->getStyle('A' . $currentRow)->getFont()->setBold(true);
                            }
                            $sheet->setCellValue('B' . $currentRow, $value);
                            if (!empty($fieldConfig['bold'])) {
                                $sheet->getStyle('B' . $currentRow)->getFont()->setBold(true);
                            }
                            $currentRow++;
                        }
                    }
                }
                
                if ($currentRow > 1) {
                    $currentRow++; // Пустая строка между формой и таблицей
                }
                $formData['startRow'] = $currentRow;
            }

            // Подготавливаем заголовки столбцов
            $headers = [];
            $columnIndex = 0;
            $startRow = isset($formData['startRow']) ? $formData['startRow'] : 1;

            // col_widths.<colName> = 'hide' → колонка не выводится (режим "отчёт").
            // Имена колонок: для простых полей = field, для autocomplete = field_id /
            // field_display, для multiautocomplete = field_searchField.
            $hideCfg = $rule['properties']['actions']['excel_export']['col_widths'] ?? [];
            $isHidden = function ($colName) use ($hideCfg) {
                return isset($hideCfg[$colName]) && $hideCfg[$colName] === 'hide';
            };

            foreach ($fields as $fieldName => $fieldConfig) {
                if (isset($fieldConfig['modal_only']) && $fieldConfig['modal_only']) continue;

                $label = $fieldConfig['label'] ?? $fieldName;

                // Обработка autocomplete полей - создаем два столбца
                if (isset($fieldConfig['type']) && $fieldConfig['type'] === 'autocomplete') {
                    if (!$isHidden($fieldName . '_id')) {
                        $headers[] = [
                            'field' => $fieldName,
                            'label' => $label . ' ID',
                            'type' => 'autocomplete_id'
                        ];
                    }
                    if (!$isHidden($fieldName . '_display')) {
                        $headers[] = [
                            'field' => $fieldName,
                            'label' => $label,
                            'type' => 'autocomplete_display',
                            'config' => $fieldConfig
                        ];
                    }
                }
                // Обработка multiautocomplete полей
                else if (isset($fieldConfig['type']) && $fieldConfig['type'] === 'multiautocomplete') {
                    if (isset($fieldConfig['search'])) {
                        foreach ($fieldConfig['search'] as $searchField => $searchConfig) {
                            $colName = $fieldName . '_' . $searchField;
                            if ($isHidden($colName)) continue;
                            $searchLabel = $searchConfig['label'] ?? $searchField;
                            $headers[] = [
                                'field' => $colName,
                                'label' => $label . ' - ' . $searchLabel,
                                'type' => 'multiautocomplete',
                                'config' => $searchConfig,
                                'parent_field' => $fieldName,
                                'search_field' => $searchField
                            ];
                        }
                    }
                } else {
                    if ($isHidden($fieldName)) continue;
                    $headers[] = [
                        'field' => $fieldName,
                        'label' => $label,
                        'type' => $fieldConfig['type'] ?? 'text'
                    ];
                }
            }

            // Записываем заголовки
            $col = 'A';
            foreach ($headers as $header) {
                $sheet->setCellValue($col . $startRow, $header['label']);
                $sheet->getStyle($col . $startRow)->getFont()->setBold(true);
                $col++;
            }

            // Применяем автофильтр к заголовкам.
            // Буква колонки — через PHPExcel: chr(ord('A')+n) после Z даёт '[' вместо 'AA'.
            $lastCol = PHPExcel_Cell::stringFromColumnIndex(max(count($headers), 1) - 1);
            $sheet->setAutoFilter('A' . $startRow . ':' . $lastCol . $startRow);

            // Получаем данные с limit = 0
            $exportRequest = $request;
            $exportRequest['limit'] = 0;
            $exportRequest['setTotal'] = true;
            
            $dataResponse = $this->read($rule, $exportRequest, null);
            if (!$dataResponse['success']) {
                return $dataResponse;
            }

            $rows = $dataResponse['data']['rows'];
            $autocompletes = $dataResponse['data']['autocomplete'] ?? [];
            $customFields = $dataResponse['data']['customFields'] ?? [];
            $currentRow = $startRow + 1;

            // Записываем данные
            foreach ($rows as $row) {
                $col = 'A';
                $rowId = $row['id'] ?? null;

                foreach ($headers as $header) {
                    $value = '';
                    $fieldName = $header['field'];

                    // customField для конкретной (rowId, fieldName) — может переопределять
                    // type/bold/прочее. Используется триггерами (например для синтетических
                    // header/subtotal строк: type='text' + bold=true).
                    $cf = ($rowId !== null && isset($customFields[$rowId][$fieldName]))
                        ? $customFields[$rowId][$fieldName] : null;

                    // Если customField задаёт type — он перекрывает header type.
                    $effectiveType = $cf['type'] ?? $header['type'];

                    switch ($effectiveType) {
                        case 'autocomplete_id':
                            $value = $row[$fieldName] ?? '';
                            break;

                        case 'autocomplete_display':
                            $fv = $row[$fieldName] ?? '';
                            if (!empty($fv) && isset($autocompletes[$fieldName])) {
                                foreach ($autocompletes[$fieldName]['rows'] as $autocompleteRow) {
                                    if ($autocompleteRow['id'] == $fv) {
                                        $value = $autocompleteRow['content'] ?? $autocompleteRow['name'] ?? $autocompleteRow['title'] ?? $fv;
                                        break;
                                    }
                                }
                            }
                            break;

                        case 'multiautocomplete':
                            $parentField = $header['parent_field'];
                            $searchField = $header['search_field'];
                            $value = $row[$searchField] ?? '';

                            if (!empty($value) && isset($autocompletes[$parentField]['searchFields'][$searchField])) {
                                foreach ($autocompletes[$parentField]['searchFields'][$searchField]['rows'] as $autocompleteRow) {
                                    if ($autocompleteRow['id'] == $value) {
                                        $value = $autocompleteRow['content'] ?? $autocompleteRow['name'] ?? $autocompleteRow['title'] ?? $value;
                                        break;
                                    }
                                }
                            }
                            break;

                        case 'date':
                            $value = $row[$fieldName] ?? '';
                            if (!empty($value)) {
                                // Избегаем TZ-сдвига: строим Excel-serial из Y-m-d без strtotime.
                                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
                                    $value = PHPExcel_Shared_Date::FormattedPHPToExcel(
                                        (int)$m[1], (int)$m[2], (int)$m[3]
                                    );
                                    $sheet->getStyle($col . $currentRow)->getNumberFormat()->setFormatCode('dd.mm.yyyy');
                                }
                            }
                            break;

                        case 'datetime':
                            $value = $row[$fieldName] ?? '';
                            if (!empty($value)) {
                                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})[\sT](\d{2}):(\d{2}):(\d{2})/', $value, $m)) {
                                    $value = PHPExcel_Shared_Date::FormattedPHPToExcel(
                                        (int)$m[1], (int)$m[2], (int)$m[3],
                                        (int)$m[4], (int)$m[5], (int)$m[6]
                                    );
                                    $sheet->getStyle($col . $currentRow)->getNumberFormat()->setFormatCode('dd.mm.yyyy hh:mm:ss');
                                }
                            }
                            break;

                        case 'html':
                            $raw = $row[$fieldName] ?? '';
                            $value = $this->htmlToPlainText($raw);
                            break;

                        case 'text':
                            // customField type=text: значение как есть, без преобразований.
                            $value = $row[$fieldName] ?? '';
                            break;

                        case 'empty':
                            // customField type=empty: явно пустая ячейка (синтетические header/итог строки).
                            $value = '';
                            break;

                        default:
                            $value = $row[$fieldName] ?? '';
                            break;
                    }

                    // Ни одна ячейка не должна получить сырой HTML: значения автокомплитов
                    // (content = отрендеренный чанк) и tpl-колонки приезжают с тегами.
                    if (is_string($value) && strpos($value, '<') !== false) {
                        $value = $this->htmlToInlineText($value);
                    }

                    $sheet->setCellValue($col . $currentRow, $value);

                    // bold из customField
                    if ($cf !== null && !empty($cf['bold'])) {
                        $sheet->getStyle($col . $currentRow)->getFont()->setBold(true);
                    }

                    $col++;
                }
                $currentRow++;
            }

            // Применяем границы к ячейкам
            $lastRow = $currentRow - 1;
            $range = 'A' . $startRow . ':' . $lastCol . $lastRow;
            
            $styleArray = [
                'borders' => [
                    'allborders' => [
                        'style' => PHPExcel_Style_Border::BORDER_THIN
                    ]
                ]
            ];
            $sheet->getStyle($range)->applyFromArray($styleArray);

            // Ширина столбцов: col_widths из конфига excel_export + autoSize для остальных.
            // Ключи col_widths: {field}, {field}_id (autocomplete id-колонка),
            // {field}_display (autocomplete display-колонка). Приоритет — более специфичный.
            $excelCfg = $rule['properties']['actions']['excel_export'] ?? [];
            $colWidths = is_array($excelCfg['col_widths'] ?? null) ? $excelCfg['col_widths'] : [];
            $maxWidth  = isset($excelCfg['max_width']) ? (int)$excelCfg['max_width'] : 0;

            $resolveWidth = function ($header) use ($colWidths) {
                $field = $header['field'] ?? null;
                $type  = $header['type'] ?? '';
                if ($field === null) return null;
                if ($type === 'autocomplete_id' && isset($colWidths[$field . '_id'])) {
                    return (float)$colWidths[$field . '_id'];
                }
                if ($type === 'autocomplete_display' && isset($colWidths[$field . '_display'])) {
                    return (float)$colWidths[$field . '_display'];
                }
                if (isset($colWidths[$field])) {
                    return (float)$colWidths[$field];
                }
                return null;
            };

            $col = 'A';
            foreach ($headers as $header) {
                $w = $resolveWidth($header);
                if ($w !== null) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                } else {
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }
                $col++;
            }

            // Если указан max_width, после расчёта autoSize обрезаем превышающие.
            if ($maxWidth > 0) {
                $sheet->calculateColumnWidths();
                $col = 'A';
                foreach ($headers as $header) {
                    if ($resolveWidth($header) === null) {
                        $dim = $sheet->getColumnDimension($col);
                        $w = $dim->getWidth();
                        if ($w > $maxWidth) {
                            $dim->setAutoSize(false);
                            $dim->setWidth($maxWidth);
                        }
                    }
                    $col++;
                }
            }

            // Создаем writer и отправляем файл
            $objWriter = PHPExcel_IOFactory::createWriter($objPHPExcel, 'Excel2007');
            
            $filename = 'export_' . $rule['table'] . '_' . date('Y-m-d_H-i-s') . '.xlsx';

            // Сбрасываем любой ранее накопленный вывод PHP, чтобы он не попал
            // в начало бинарного xlsx-потока и не сломал файл.
            while (ob_get_level() > 0) { ob_end_clean(); }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $filename . '"');
            header('Cache-Control: max-age=0');

            $objWriter->save('php://output');
            exit;
            
        } catch (Exception $e) {
            return $this->error('Excel export error: ' . $e->getMessage());
        }
    }

    /**
     * Печать данных
     */
    public function print($rule, $request)
    {
        // Проверяем, включено ли действие print
        if (isset($rule['properties']['actions']['print']) && $rule['properties']['actions']['print'] === false) {
            return $this->error('Print is disabled');
        }

        try {
            // Получаем поля
            $fields = [];
            if (!empty($rule['properties']['fields'])) {
                $fields = $rule['properties']['fields'];
            } else {
                if ($rule['type'] == 1) $fields = $this->gen_fields($rule);
            }

            // Подготавливаем заголовки столбцов
            $headers = [];
            foreach ($fields as $fieldName => $fieldConfig) {
                if (isset($fieldConfig['modal_only']) && $fieldConfig['modal_only']) continue;
                if ($fieldName == 'id' and isset($rule['properties']['hide_id'])) continue;
                if (isset($fieldConfig['type']) && $fieldConfig['type'] == 'hidden') continue;
                if (isset($fieldConfig['no_print'])) continue;

                $label = $fieldConfig['label'] ?? $fieldName;
                
                // Обработка autocomplete полей
                if (isset($fieldConfig['type']) && $fieldConfig['type'] === 'autocomplete') {
                    $headers[] = [
                        'field' => $fieldName,
                        'label' => $label,
                        'type' => 'autocomplete',
                        'config' => $fieldConfig
                    ];
                } 
                // Обработка multiautocomplete полей
                else if (isset($fieldConfig['type']) && $fieldConfig['type'] === 'multiautocomplete') {
                    if (isset($fieldConfig['search'])) {
                        foreach ($fieldConfig['search'] as $searchField => $searchConfig) {
                            $searchLabel = $searchConfig['label'] ?? $searchField;
                            $headers[] = [
                                'field' => $fieldName . '_' . $searchField,
                                'label' => $label . ' - ' . $searchLabel,
                                'type' => 'multiautocomplete',
                                'config' => $searchConfig,
                                'parent_field' => $fieldName,
                                'search_field' => $searchField
                            ];
                        }
                    }
                } else {
                    $headers[] = [
                        'field' => $fieldName,
                        'label' => $label,
                        'type' => $fieldConfig['type'] ?? 'text',
                        'config' => $fieldConfig
                    ];
                }
            }

            // Получаем данные с limit = 0
            $printRequest = $request;
            $printRequest['limit'] = 0;
            $printRequest['setTotal'] = true;
            
            $dataResponse = $this->read($rule, $printRequest, null);
            if (!$dataResponse['success']) {
                return $dataResponse;
            }

            $rows = $dataResponse['data']['rows'];
            $autocompletes = $dataResponse['data']['autocomplete'] ?? [];

            // Генерируем HTML
            $html = $this->generatePrintHTML($rule, $headers, $rows, $autocompletes, $request);

            // Проверяем is_virtual
            $isVirtual = isset($request['is_virtual']) ? (int)$request['is_virtual'] : 0;

            if ($isVirtual === 1) {
                // Возвращаем HTML в браузер для генерации PDF; layout — выбранный лист (при auto — для документа из
                // нескольких таблиц: один лист на всех, см. gtsCraft::printTablesHtml)
                return $this->success('print', ['html' => $html, 'layout' => $this->lastPrintLayout ?? null]);
            } else {
                // Печатаем через PVPrint
                $PVPrint = $this->modx->getService('PVPrint', 'PVPrint',
                    MODX_CORE_PATH . 'components/pvprint/model/'
                );

                if (!$PVPrint) {
                    return $this->error('Ошибка загрузки PVPrint');
                }

                $printerId = isset($request['printer_id']) ? (int)$request['printer_id'] : null;
                if (!$printerId) {
                    return $this->error('Не указан принтер');
                }

                $printOptions = isset($request['printOptions']) ? $request['printOptions'] : [];

                $result = $PVPrint->printHTML($html, $printerId, $printOptions);

                if ($result['success']) {
                    return $this->success('print', $result['data']);
                } else {
                    return $this->error($result['message']);
                }
            }
            
        } catch (Exception $e) {
            return $this->error('Print error: ' . $e->getMessage());
        }
    }

    /**
     * Генерация HTML для печати
     */
    private function generatePrintHTML($rule, $headers, $rows, $autocompletes, $request)
    {
        if (isset($request['no_html_tag'])) {
            $html = '';
        } else {
            $html = '<html><head><meta charset="UTF-8"><style>';
            $html .= 'body { font-family: Arial, sans-serif; font-size: 12px; }';
            $html .= 'table { width: 100%; border-collapse: collapse; margin-top: 20px; }';
            $html .= 'th, td { border: 1px solid #000; padding: 5px; text-align: left; }';
            $html .= 'th { background-color: #f0f0f0; font-weight: bold; }';
            $html .= 'h1 { text-align: center; }';
            $html .= '</style></head><body>';
            
            // Заголовок документа
            $title = $rule['name'] ?? $rule['table'];
            $html .= '<h1>' . htmlspecialchars($title) . '</h1>';
        }
        // Если есть form.fields в настройках print, добавляем данные формы
        if (isset($rule['properties']['actions']['print']['form']['fields'])) {
            $formFields = $rule['properties']['actions']['print']['form']['fields'];
            $html .= '<div style="margin-bottom: 20px;">';

            foreach ($formFields as $fieldName => $fieldConfig) {
                $filterFieldName = $fieldName;
                if (isset($fieldConfig['class']) && isset($fieldConfig['as'])) {
                    $filterFieldName = $fieldConfig['class'] . '.' . $fieldConfig['as'];
                }

                $value = null;

                // Сначала ищем в фильтрах
                if (!empty($request['filters']) && isset($request['filters'][$filterFieldName])) {
                    if (isset($request['filters'][$filterFieldName]['constraints']) && is_array($request['filters'][$filterFieldName]['constraints'])) {
                        $value = $request['filters'][$filterFieldName]['constraints'][0]['value'] ?? '';
                    } else {
                        $value = $request['filters'][$filterFieldName]['value'] ?? $request['filters'][$filterFieldName];
                    }

                    // Обработка autocomplete полей
                    if (isset($fieldConfig['type']) && $fieldConfig['type'] === 'autocomplete' && isset($fieldConfig['table'])) {
                        if ($gtsAPITable = $this->modx->getObject('gtsAPITable', ['table' => $fieldConfig['table'], 'active' => 1])) {
                            $properties = json_decode($gtsAPITable->properties, 1);
                            if (is_array($properties) && isset($properties['autocomplete'])) {
                                $this->addPackages($gtsAPITable->package_id);
                                $class = $gtsAPITable->class ? $gtsAPITable->class : $fieldConfig['table'];
                                if ($obj = $this->modx->getObject($class, $value)) {
                                    if (!empty($properties['autocomplete']['tpl'])) {
                                        $value = $this->pdoTools->getChunk("@INLINE " . $properties['autocomplete']['tpl'], $obj->toArray());
                                    } else {
                                        $displayField = 'name';
                                        $value = $obj->get($displayField);
                                    }
                                }
                            }
                        }
                    }
                }
                // Если нет в фильтрах — берём из первой строки данных
                elseif (!empty($rows) && isset($rows[0][$fieldName])) {
                    $value = $rows[0][$fieldName];
                }

                if ($value !== null && $value !== '') {
                    $label = $fieldConfig['label'] ?? $fieldName;
                    $html .= '<p><strong>' . htmlspecialchars($label) . ':</strong> ' . htmlspecialchars($value) . '</p>';
                }
            }

            $html .= '</div>';
        }
        
        // Значения ячеек — текстом (подписи автокомплитов — без тегов чанка), по ним считается вёрстка листа
        $cells = [];
        foreach ($rows as $ri => $row) {
            foreach ($headers as $ci => $header) {
                $cells[$ri][$ci] = $this->printCellValue($header, $row, $autocompletes);
            }
        }
        $layout = $this->printLayout($headers, $cells, $request);
        $this->lastPrintLayout = ['orientation' => $layout['orientation'], 'font' => $layout['font']];

        // Таблица с данными: ширины столбцов в мм под лист (printLayout), а не на усмотрение движка PDF
        $html .= '<style>' . $layout['css'] . '</style>';
        $html .= '<table class="gts-print-table"><colgroup>';
        foreach ($layout['widths'] as $w) $html .= '<col style="width:' . $w . 'mm">';
        $html .= '</colgroup><thead><tr>';
        foreach ($headers as $header) {
            $colClass = 'col-' . htmlspecialchars($header['field'] ?? '');
            $html .= '<th class="' . $colClass . '">' . htmlspecialchars($header['label']) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($cells as $rowCells) {
            $html .= '<tr>';
            foreach ($headers as $ci => $header) {
                $colClass = 'col-' . htmlspecialchars($header['field'] ?? '') . ($layout['short'][$ci] ? ' pt-short' : ' pt-text');
                $html .= '<td class="' . $colClass . '">' . nl2br(htmlspecialchars($rowCells[$ci])) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';
        if (!isset($request['no_html_tag'])) $html .= '</body></html>';

        return $html;
    }

    /** Лист последней собранной таблицы печати (orientation, font) — для ответа print. */
    protected $lastPrintLayout = null;

    /** Значение ячейки печати текстом. */
    protected function printCellValue($header, $row, $autocompletes)
    {
        switch ($header['type']) {
            case 'autocomplete':
                $fieldName = $header['field'];
                $fieldValue = $row[$fieldName] ?? '';
                if (!empty($fieldValue) && isset($autocompletes[$fieldName]['rows'])) {
                    foreach ($autocompletes[$fieldName]['rows'] as $ac) {
                        if ($ac['id'] == $fieldValue) {
                            return $this->htmlToInlineText($ac['content'] ?? $ac['name'] ?? $ac['title'] ?? $fieldValue);
                        }
                    }
                }
                return '';
            case 'multiautocomplete':
                $searchField = $header['search_field'];
                $parentField = $header['parent_field'];
                $value = $row[$searchField] ?? '';
                if (!empty($value) && isset($autocompletes[$parentField]['searchFields'][$searchField]['rows'])) {
                    foreach ($autocompletes[$parentField]['searchFields'][$searchField]['rows'] as $ac) {
                        if ($ac['id'] == $value) return $this->htmlToInlineText($ac['content'] ?? $ac['name'] ?? $ac['title'] ?? $value);
                    }
                }
                return (string)$value;
            case 'html':
                return $this->htmlToPlainText($row[$header['field']] ?? '');
            case 'decimal':
                $raw = $row[$header['field']] ?? '';
                if ($raw === '' || $raw === null) return '';
                return number_format((float)$raw, (int)($header['config']['FractionDigits'] ?? 2), '.', '');
            default:
                $v = $row[$header['field']] ?? '';
                return is_scalar($v) ? (string)$v : '';
        }
    }

    /**
     * Вёрстка таблицы печати под лист (03.12.2026): один и тот же HTML для PDF в браузере и прямой печати.
     *  - лист: A4/A3, книжный / альбомный / auto (printOptions.orientation; auto — книжный, если таблица влезает
     *    шрифтом от 9px, иначе альбомный), поля 10 мм; в HTML — @page, принт-сервер берёт лист из него;
     *  - ширины столбцов в мм по данным: короткие (числа, коды, до 14 знаков) — без переноса по своей ширине,
     *    текстовые — делят остаток по длине текста, не уже самого длинного слова (до 15 знаков) и 8 знаков —
     *    столбца «в одну букву» нет;
     *  - не влезает — шрифт 11 → 7px; совсем не влезает — ширины сжимаются пропорционально, перенос всем.
     * Ручная подстройка поля: config.print_width (мм) — ширина столбца, config.print_wrap — текстовый (с переносом).
     * @return array ['css' => …, 'widths' => [мм по столбцам], 'short' => [bool], 'orientation', 'font']
     */
    protected function printLayout(array $headers, array $cells, array $request)
    {
        $opts = (array)($request['printOptions'] ?? $request['print_options'] ?? []);
        $format = strtoupper((string)($opts['format'] ?? 'A4')) === 'A3' ? 'A3' : 'A4';
        $orient = in_array($opts['orientation'] ?? '', ['portrait', 'landscape', 'auto'], true) ? $opts['orientation'] : 'portrait';
        $margin = 10;
        $sizes = ['A4' => [210, 297], 'A3' => [297, 420]];
        $len = function ($s) { return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s); };
        // ширина текста в em (Arial): заглавные и цифры шире строчных, пробел и знаки уже, жирный шире
        $em = function ($s, $bold = false) {
            $w = 0;
            foreach (preg_split('//u', (string)$s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
                if ($ch === ' ') $w += 0.28;
                elseif (preg_match('/[\p{Lu}\p{N}]/u', $ch)) $w += 0.7;
                elseif (preg_match('/[\p{L}]/u', $ch)) $w += 0.58;
                else $w += 0.33;
            }
            return $bold ? $w * 1.12 : $w;
        };
        $words = function ($s) { return preg_split('/[\s\/,;]+/u', (string)$s, -1, PREG_SPLIT_NO_EMPTY); };

        // мера столбцов в em
        $cols = [];
        foreach ($headers as $ci => $h) {
            $maxLineEm = 0; $maxWordEm = 0; $maxLine = 0;
            foreach ($cells as $rc) {
                $v = (string)($rc[$ci] ?? '');
                if ($v === '') continue;
                foreach (preg_split('/\n/u', $v) as $line) {
                    $maxLine = max($maxLine, $len($line));
                    $maxLineEm = max($maxLineEm, $em($line));
                }
                foreach ($words($v) as $wd) $maxWordEm = max($maxWordEm, $em($wd));
            }
            $cfg = $h['config'] ?? [];
            // шапка переносится по словам, но не внутри слова: столбец не уже её самого длинного слова (до 7em)
            $hWordEm = 0;
            foreach ($words($h['label'] ?? '') as $wd) $hWordEm = max($hWordEm, min(7, $em($wd, true)));
            $short = empty($cfg['print_wrap']) && $maxLine <= 14;
            $cols[$ci] = [
                'short' => $short,
                'fixed' => isset($cfg['print_width']) ? (float)$cfg['print_width'] : 0,
                'need' => $short ? max($maxLineEm, $hWordEm, 1.2) : 0,
                'min' => $short ? 0 : max(4.5, min(8.5, $maxWordEm), $hWordEm),
                'want' => $short ? 0 : max(4.5, min(25, $maxLineEm), $hWordEm),
            ];
        }

        // em → мм: размер шрифта px × 0.2646; поля ячейки 2×3px + рамка; запас 3% на округления движка
        $mm = function ($ems, $font) { return $ems * $font * 0.2646 * 1.03 + 7 * 0.2646; };
        $fit = function ($W, $font) use ($cols, $mm) {
            $sum = 0;
            foreach ($cols as $c) $sum += $c['fixed'] ?: $mm($c['short'] ? $c['need'] : $c['min'], $font);
            return $sum <= $W;
        };
        // print_font_max — верхний предел шрифта таблицы, px (2.0.8; по умолчанию 11, до 16): крупнее печатать таблицы,
        // где цеху мелко (gtsCraft: «Фланцы», «Воздуховоды» — 14); берётся самый крупный, при котором влезает в лист
        $fMax = (int)($request['print_font_max'] ?? 11);
        $fMax = $fMax >= 7 && $fMax <= 16 ? $fMax : 11;
        $tries = [];
        if ($orient === 'auto') {
            for ($f = $fMax; $f >= 9; $f--) $tries[] = ['portrait', $f];
            for ($f = $fMax; $f >= 7; $f--) $tries[] = ['landscape', $f];
        } else {
            for ($f = $fMax; $f >= 7; $f--) $tries[] = [$orient, $f];
        }
        $shareK = (float)($request['print_share'] ?? 1);
        if (!($shareK > 0 && $shareK < 1)) $shareK = 1;
        $pageW = function ($o) use ($sizes, $format, $margin, $shareK) {
            return (($o === 'landscape' ? $sizes[$format][1] : $sizes[$format][0]) - 2 * $margin) * $shareK;
        };
        $pick = null;
        foreach ($tries as $t) {
            if ($fit($pageW($t[0]), $t[1])) { $pick = $t; break; }
        }
        $squeeze = false;
        if (!$pick) { $pick = end($tries); $squeeze = true; }
        $orientation = $pick[0];
        $font = $pick[1];
        // print_share — доля ширины листа (таблицы рядом, напр. «Фланцы» | «Рейки» — 0.48): pageW уже с ней
        $W = round($pageW($orientation), 1);

        // ширины: короткие и заданные — своя, текстовые — минимум + остаток по «хочу», затем пропорционально
        $w = []; $textIdx = [];
        foreach ($cols as $ci => $c) {
            if ($c['fixed']) $w[$ci] = $c['fixed'];
            elseif ($c['short']) $w[$ci] = $mm($c['need'], $font);
            else { $w[$ci] = $mm($c['min'], $font); $textIdx[] = $ci; }
        }
        $free = $W - array_sum($w);
        if ($free > 0 && $textIdx) {
            $gap = [];
            foreach ($textIdx as $ci) $gap[$ci] = max(0, $mm($cols[$ci]['want'], $font) - $w[$ci]);
            $gapSum = array_sum($gap);
            if ($gapSum > 0) {
                $k = min(1, $free / $gapSum);
                foreach ($gap as $ci => $g) $w[$ci] += $g * $k;
                $free -= $gapSum * $k;
            }
            if ($free > 0.5) {
                $base = 0;
                foreach ($textIdx as $ci) $base += $w[$ci];
                foreach ($textIdx as $ci) $w[$ci] += $free * $w[$ci] / $base;
                $free = 0;
            }
        }
        $total = array_sum($w);
        if ($total > 0 && ($free > 0.5 || $total > $W)) {
            // нет текстовых столбцов (остаток — всем) или не влезло вовсе — масштаб под ширину листа
            foreach ($w as $ci => $x) $w[$ci] = $x * $W / $total;
        }
        $widths = []; $short = [];
        foreach ($headers as $ci => $h) {
            $widths[] = round($w[$ci], 1);
            $short[] = $cols[$ci]['short'] && !$squeeze;
        }

        $css = "@page { size: {$format} {$orientation}; margin: {$margin}mm; }"
            . ' body { margin: 0; }'
            . " .gts-print-table { table-layout: fixed; width: {$W}mm; border-collapse: collapse; font-size: {$font}px; margin-top: 6px; }"
            . ' .gts-print-table th, .gts-print-table td { border: 1px solid #000; padding: 2px 3px; text-align: left; vertical-align: top;'
            . ' white-space: normal; overflow-wrap: break-word; word-break: normal; color: #000; background: #fff; }'
            . ' .gts-print-table th { font-weight: bold; }'
            // короткие — по своей ширине (обычно в строку); если движок посчитал шире — перенос по пробелу, не обрезка
            . ' .gts-print-table td.pt-short { white-space: normal; }'
            . ' .gts-print-table thead { display: table-header-group; }'
            . ' .gts-print-table tr { page-break-inside: avoid; break-inside: avoid; }';
        return ['css' => $css, 'widths' => $widths, 'short' => $short, 'orientation' => $orientation, 'font' => $font];
    }

    /**
     * Превращает HTML из type:'html' колонок в плоский текст для экспорта/печати.
     * - Удаляет теги, но заменяет ссылки на их текстовое содержимое.
     * - Декодирует HTML-сущности.
     * - Схлопывает повторные пробелы/переводы строк.
     */
    protected function htmlToPlainText($html)
    {
        if ($html === null || $html === '') return '';
        $s = (string)$html;
        // <br> и </p> → перевод строки (чтобы списки читались разделёнными).
        $s = preg_replace('#<\s*br\s*/?\s*>#i', "\n", $s);
        $s = preg_replace('#</\s*p\s*>#i', "\n", $s);
        // strip tags + decode entities
        $s = strip_tags($s);
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Чистим пробелы
        $s = preg_replace('/[ \t]+/', ' ', $s);
        $s = preg_replace('/\s*\n\s*/', "\n", $s);
        return trim($s);
    }

    /**
     * HTML → текст ОДНОЙ строкой, для ячейки Excel.
     * Автокомплиты отдают в `content` отрендеренный чанк («<b>Название</b><div
     * class="gts-ac-path">Путь / Категория</div>»), и он попадал в ячейку сырым.
     * Границы блоков (<br>, div/p/li/tr и т.п.) склеиваются разделителем $sep,
     * переносов строки в ячейке не остаётся.
     */
    protected function htmlToInlineText($html, $sep = ' — ')
    {
        if ($html === null || $html === '') return '';
        $s = (string)$html;
        // Не HTML (например «< 100 мм») — не трогаем разметку, только сущности.
        if (!preg_match('#<\s*/?\s*[a-z!][^>]*>#i', $s)) {
            return html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        // Границы блоков → маркер разделителя (\x01 в данных не встречается).
        $s = preg_replace('#<\s*br\s*/?\s*>#i', "\x01", $s);
        $s = preg_replace(
            '#<\s*/?\s*(div|p|li|ul|ol|tr|td|th|h[1-6]|section|article|blockquote|pre|table|thead|tbody)\b[^>]*>#i',
            "\x01",
            $s
        );
        $s = strip_tags($s);
        $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Все пробельные символы (включая \n из вёрстки и nbsp) → один пробел.
        $s = str_replace("\xC2\xA0", ' ', $s);
        $s = preg_replace('/\s+/u', ' ', $s);
        $parts = array_filter(
            array_map('trim', explode("\x01", $s)),
            function ($p) { return $p !== ''; }
        );
        return implode($sep, $parts);
    }
}