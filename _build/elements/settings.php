<?php

return [
    /*'combo_boolean' => [
        'xtype' => 'combo-boolean',
        'value' => true,
        'area' => 'gtsapi_main',
    ],*/
    'frontend_js' => [
        'xtype' => 'textfield',
        'value' => '[[+jsUrl]]web/default.js',
        'area' => 'gtsapi_main',
    ],
    // Какая сборка Vue уходит в importmap: prod (по умолчанию) или dev.
    //   prod — vue.esm-browser.prod.js, 147 КБ;
    //   dev  — vue.esm-browser.js, 478 КБ, с предупреждениями в консоли
    //          (забытый key в v-for, мутация пропсов) — удобно при разработке.
    // ВАЖНО: обе сборки содержат компилятор шаблонов, он нужен и на проде —
    // на нём держатся динамические шаблоны (vue3-runtime-template-next, экшены
    // и колонки PVTables из конфига таблицы, чанки Fenom). Компилятора нет
    // только у runtime-сборок (vue.runtime.*) — их сюда ставить нельзя.
    'vue_build' => [
        'xtype' => 'textfield',
        'value' => 'prod',
        'area' => 'gtsapi_main',
    ],
    // Путь к API: https://сайт/<api_path>/<таблица>. Один сегмент без слешей.
    // До 2.0.0 был прибит как «api». Плагин gtsAPI выводит его на страницу
    // (window.gtsapi_api_path = "/gtsapi/"), PVTables строит адреса через apiUrl().
    'api_path' => [
        'xtype' => 'textfield',
        'value' => 'gtsapi',
        'area' => 'gtsapi_main',
    ],
    // Короткая метка сайта ('prod', 'office', 'dev' и т.п.). Задаётся один раз на каждой
    // инсталляции. Пакеты используют её в resources.js, чтобы разложить страницы по сайтам,
    // НЕ раскрывая реальные адреса в публично распространяемом коде.
    'site_key' => [
        'xtype' => 'textfield',
        'value' => '',
        'area' => 'gtsapi_main',
    ],
    // Тема оформления по умолчанию: corporate | teal | graphite | forest.
    // Имя должно совпадать с блоком в PVTables/src/theme/gts-tokens.css.
    // Личный выбор пользователя (localStorage) эту настройку перекрывает.
    'theme_default' => [
        'xtype' => 'textfield',
        'value' => 'aura-soft',
        'area' => 'gtsapi_main',
    ],
    // Схема по умолчанию: auto | light | dark.
    // auto — следовать системной настройке ОС до первого явного выбора.
    // Стоит light, а не auto: у части сотрудников в Windows включена тёмная
    // тема системы, и они получали тёмный интерфейс, не выбирая его.
    // Личный выбор пользователя (localStorage) эту настройку перекрывает.
    'scheme_default' => [
        'xtype' => 'textfield',
        'value' => 'light',
        'area' => 'gtsapi_main',
    ],
    // Применять тему и схему автоматически на страницах с PVTables (mixVue,
    // PVTable, PVTabs), не дожидаясь вызова gtsTheme в шаблоне. Без этого
    // настройки выше не действуют: CSS тем подключает сниппет. 0 — выключить
    // и управлять темой только явным вызовом gtsTheme.
    'theme_auto' => [
        'xtype' => 'combo-boolean',
        'value' => 1,
        'area' => 'gtsapi_main',
    ],
    'day_exp' => [
      'xtype' => 'textfield',
      'value' => '30',
      'area' => 'gtsapi_main',
    ],
    'log_retention_days' => [
      'xtype' => 'textfield',
      'value' => '30',
      'area' => 'gtsapi_main',
    ],
    'only_jwt' => [
      'xtype' => 'combo-boolean',
      'value' => 0,
      'area' => 'gtsapi_main',
    ],
    'load_vue' => [
      'xtype' => 'combo-boolean',
      'value' => 1,
      'area' => 'gtsapi_main',
    ],
    'debug_mode' => [
      'xtype' => 'combo-boolean',
      'value' => 1,
      'area' => 'gtsapi_main',
    ],
    // Новая админка: контроллер gtsAPI разбирает этот JSON и вызывает сниппет.
    // Ключ верхнего уровня — имя сниппета, значение — его параметры; "title" —
    // заголовок страницы. Так же описывается любая своя страница в меню MODX:
    //   &config={"mixVue":{"app":"pvsklad","config":{"module":"BarcodeDocs"}}}
    'admin_pv' => [
      'xtype' => 'textarea',
      'value' => '{
  "title": "gtsAPI",
  "PVTabs": {
    "tabs": {
      "gtsAPITable":      { "title": "Таблицы АПИ",      "table": "gtsAPITable" },
      "gtsAPIRule":       { "title": "Правила АПИ",      "table": "gtsAPIRule" },
      "gtsAPIPackage":    { "title": "Пакеты MODX",      "table": "gtsAPIPackage" },
      "gtsAPISelect":     { "title": "Селекты",          "table": "gtsAPISelect" },
      "gtsAPIFieldTable": { "title": "Таблицы допполей", "table": "gtsAPIFieldTable" },
      "gtsAPIFieldGroup": { "title": "Группы допполей",  "table": "gtsAPIFieldGroup" },
      "gtsAPIField":      { "title": "Допполя",          "table": "gtsAPIField" },
      "gtsAPILog":        { "title": "Лог действий",     "table": "gtsAPILog" }
    }
  }
}',
      'area' => 'gtsapi_main',
    ],
    // Легаси-конфиг админки на синтаксисе getTables. Пока остаётся: в нём живут
    // кнопки, которых в новой админке ещё нет (генерация полей, экспорт правил,
    // подтаблицы). Меню «gtsAPI (getTables)» ведёт именно сюда.
    'admin' => [
      'xtype' => 'textfield',
      'value' => '{
        "showLog": 1,
        "loadModels": "gtsapi,gtsshop",
        "selects": {
          "gtsAPIPackage": {
            "type": "autocomplect",
            "pdoTools": {
              "class": "gtsAPIPackage"
            },
            "content": "{$name}"
          },
          "group_field": {
            "type": "autocomplect",
            "pdoTools": {
              "class": "gtsAPIFieldGroup"
            },
            "content": "{$name}"
          },
          "field": {
            "type": "autocomplect",
            "pdoTools": {
              "class": "gtsAPIField"
            },
            "content": "{$title}"
          },
          "shop_field": {
            "type": "autocomplect",
            "pdoTools": {
              "class": "gsParam"
            },
            "content": "{$title}"
          },
          "dbtype": {
            "type": "data",
            "rows": [
              [
                "int",
                "int"
              ],
              [
                "varchar",
                "varchar"
              ],
              [
                "text",
                "text"
              ],
              [
                "decimal",
                "decimal"
              ],
              [
                "tinyint",
                "tinyint"
              ],
              [
                "date",
                "date"
              ],
              [
                "datetime",
                "datetime"
              ]
            ]
          },
          "table_type":{
            "type": "data",
            "rows": [
              [
                1,
                "Таблица"
              ],
              [
                2,
                "JSON"
              ],
              [
                3,
                "Tree"
              ]
            ]
          },
          "field_type": {
            "type": "data",
            "rows": [
              [
                "text",
                "text"
              ],
              [
                "textarea",
                "textarea"
              ],
              [
                "number",
                "number"
              ],
              [
                "decimal",
                "decimal"
              ],
              [
                "autocomplete",
                "autocomplete"
              ],
              [
                "select",
                "select"
              ],
              [
                "date",
                "date"
              ],
              [
                "datetime",
                "datetime"
              ],
              [
                "boolean",
                "boolean"
              ]
            ]
          },
          "dbindex": {
            "type": "data",
            "rows": [
              [
                "no",
                "no"
              ],
              [
                "INDEX",
                "INDEX"
              ]
            ]
          }
        },
        "tabs": {
          "gtsAPITable": {
            "label": "Таблицы АПИ",
            "table": {
              "subtables": {
                "gtsAPIUniTreeClass": {
                  "class": "gtsAPIUniTreeClass",
                  "sub_where": {
                    "table_id": "id"
                  },
                  "actions": {
                    "create": [],
                    "update": [],
                    "remove": []
                  },
                  "pdoTools": {
                    "class": "gtsAPIUniTreeClass"
                  },
                  "checkbox": 0,
                  "autosave": 1,
                  "row": {
                    "cols": {
                      "id": {
                        "label": "id"
                      },
                      "table_id": {
                        "label": "Дерево АПИ",
                        "filter": 1,
                        "edit": {
                          "type": "hidden"
                        }
                      },
                      "table": {
                        "label": "Таблица",
                        "filter": 1
                      },
                      "class": {
                        "label": "Класс таблицы",
                        "filter": 1
                      },
                      "extended_modresource": {
                        "label": "Таблица расширение modResource",
                        "edit": {
                          "type": "checkbox"
                        },
                        "filter": 1
                      },
                      "title_field": {
                        "label": "Поле заголовк",
                        "filter": 1
                      },
                      "svg": {
                        "label": "svg",
                        "edit": {
                          "type": "textarea"
                        },
                        "filter": 1
                      }
                    }
                  }
                }
              },
              "class": "gtsAPITable",
              "actions": {
                "create": {
                  "modal": {
                    "tabs": {
                      "main": {
                        "label": "main",
                        "fields": "id,package_id,install_package,table,class,autocomplete_field,authenticated,groups,permitions,version,active"
                      },
                      "properties": {
                        "label": "properties",
                        "fields": "type,properties"
                      }
                    }
                  }
                },
                "update": {
                  "modal": {
                    "tabs": {
                      "main": {
                        "label": "main",
                        "fields": "id,package_id,install_package,table,class,autocomplete_field,authenticated,groups,permitions,version,active"
                      },
                      "properties": {
                        "label": "properties",
                        "fields": "type,properties"
                      }
                    }
                  }
                },
                "copy": [],
                "remove": [],
                "export_table": {
                  "action": "gtsapi/export_table",
                  "title": "Экспорт-импорт таблицы",
                  "cls": "btn btn-primary",
                  "row": [],
                  "icon": "glyphicon glyphicon-download"
                },
                "gen_fields": {
                  "action": "gtsapi/gen_fields",
                  "title": "",
                  "cls": "btn btn-primary",
                  "row": {
                    "title": "Сгенирировать поля"
                  },
                  "icon": "glyphicon glyphicon-menu-hamburger"
                },
                "subtable": {
                  "subtable_name": "gtsAPIUniTreeClass"
                }
              },
              "pdoTools": {
                "class": "gtsAPITable"
              },
              "checkbox": 1,
              "autosave": 1,
              "row": {
                "id": {
                  "label":"ID"
                },
                "package_id": {
                  "label": "Пакет",
                  "edit": {
                    "type": "select",
                    "select": "gtsAPIPackage"
                  },
                  "filter": 1
                },
                "install_package": {
                  "label": "Пакет установки",
                  "edit": {
                    "type": "text"
                  },
                  "filter": 1
                },
                "table": {
                  "label": "Имя таблицы",
                  "filter": 1
                },
                "class": {
                  "label": "Класс таблицы",
                  "filter": 1
                },
                "type": {
                  "label": "Тип таблицы",
                  "edit": {
                    "type": "select",
                    "select": "table_type"
                  },
                  "filter": 1
                },
                "autocomplete_field": {
                  "label": "Имя поля автокомплект",
                  "filter": 1
                },
                "authenticated": {
                  "label": "Доступ только для авторизированных",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 1,
                  "filter": 1
                },
                "groups": {
                  "label": "Ограничение только для групп пользователей (имена груп через запятую)",
                  "edit": {
                    "type": "textarea"
                  }
                },
                "permissions": {
                  "label": "Разрешения (имена разрешений MODX через запятую)",
                  "edit": {
                    "type": "textarea"
                  }
                },
                "properties": {
                  "label": "Свойства",
                  "edit": {
                    "type": "textarea",
                    "editor": "ace",
                    "editor_mode": "json",
                    "skip_sanitize": 1
                  }
                },
                "version": {
                  "label": "Версия",
                  "edit": {
                    "type": "text"
                  },
                  "default": 0,
                  "filter": 1
                },
                "active": {
                  "label": "Активно",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 1,
                  "filter": 1
                }
              }
            }
          },
          "gtsAPIPackage": {
            "label": "Пакеты MODX",
            "table": {
              "class": "gtsAPIPackage",
              "actions": {
                "create": [],
                "update": [],
                "remove": []
              },
              "pdoTools": {
                "class": "gtsAPIPackage"
              },
              "checkbox": 1,
              "autosave": 1,
              "row": {
                "id": {
                  "label":"ID"
                },
                "name": {
                  "label": "Имя",
                  "filter": 1
                }
              }
            }
          },
          "gtsAPISelect": {
            "label": "Селекты",
            "table": {
              "class": "gtsAPISelect",
              "actions": {
                "create": [],
                "update": [],
                "copy": [],
                "export_select": {
                  "action": "gtsapi/export_select",
                  "title": "Экспорт-импорт селекта",
                  "cls": "btn btn-primary",
                  "row": [],
                  "icon": "glyphicon glyphicon-download"
                },
                "remove": []
              },
              "pdoTools": {
                "class": "gtsAPISelect"
              },
              "checkbox": 1,
              "autosave": 1,
              "row": {
                "id": {
                  "label":"ID"
                },
                "field": {
                  "label": "Имя поля",
                  "filter": 1
                },
                "rows": {
                  "label": "Опции в JSON",
                  "edit": {
                    "type": "textarea",
                    "editor": "ace",
                    "editor_mode": "json",
                    "skip_sanitize": 1
                  }
                },
                "active": {
                  "label": "Активно",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 1,
                  "filter": 1
                }
              }
            }
          },
          "gtsAPIFieldTable": {
            "label": "Таблицы допполей",
            "table": {
              "class": "gtsAPIFieldTable",
              "actions": {
                "create": [],
                "update": [],
                "subtable": {
                  "subtable_name": "gtsAPIFieldGroupTableLink"
                },
                "remove": []
              },
              "subtables": {
                "gtsAPIFieldGroupTableLink": {
                  "class": "gtsAPIFieldGroupTableLink",
                  "sub_where": {
                    "table_field_id": "id"
                  },
                  "actions": {
                    "create": [],
                    "update": [],
                    "remove": []
                  },
                  "pdoTools": {
                    "class": "gtsAPIFieldGroupTableLink"
                  },
                  "checkbox": 0,
                  "autosave": 1,
                  "row": {
                    "cols": {
                      "id": {
                        "label": "id"
                      },
                      "table_field_id": {
                        "type": "hidden"
                      },
                      "group_field_id": {
                        "label": "Группа полей",
                        "filter": 1,
                        "edit": {
                          "type": "select",
                          "select": "group_field"
                        }
                      },
                      "field_class":{
                        "label":"Класс таблицы в селект"
                      }
                    }
                  }
                }
              },
              "pdoTools": {
                "class": "gtsAPIFieldTable"
              },
              "checkbox": 1,
              "autosave": 1,
              "row": {
                "id": {
                  "label":"ID"
                },
                "name_table": {
                  "label": "Имя таблицы добавить допполя",
                  "filter": 1
                },
                "add_base": {
                  "label": "Добавить в базу",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 0,
                  "filter": 1
                },
                "add_table": {
                  "label": "Добавить в конфиг таблицы",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 0,
                  "filter": 1
                },
                "only_text": {
                  "label": "Сделать все поля в таблице текстовые",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 0,
                  "filter": 1
                },
                "after_field": {
                  "label": "После поля",
                  "filter": 1
                },
                "desc": {
                  "label": "Описание",
                  "edit": {
                    "type": "textarea"
                  }
                }
              }
            }
          },
          "gtsAPIFieldGroup": {
            "label": "Группы допполей",
            "table": {
              "class": "gtsAPIFieldGroup",
              "actions": {
                "create": [],
                "update": [],
                "subtable": {
                  "subtable_name": "gtsAPIFieldGroupLink"
                },
                "subtable_shop": {
                  "action": "getTable/subtable",
                  "icon": [
                    "fa fa-cog",
                    "fa fa-cog"
                  ],
                  "subtable_name": "gtsAPIFieldShopGroupLink"
                },
                "remove": []
              },
              "subtables": {
                "gtsAPIFieldGroupLink": {
                  "class": "gtsAPIFieldGroupLink",
                  "sub_where": {
                    "group_field_id": "id"
                  },
                  "actions": {
                    "create": [],
                    "update": [],
                    "remove": []
                  },
                  "pdoTools": {
                    "class": "gtsAPIFieldGroupLink"
                  },
                  "checkbox": 0,
                  "autosave": 1,
                  "row": {
                    "cols": {
                      "id": {
                        "label": "id"
                      },
                      "group_field_id": {
                        "type": "hidden"
                      },
                      "field_id": {
                        "label": "Поле",
                        "filter": 1,
                        "edit": {
                          "type": "select",
                          "select": "field"
                        }
                      }
                    }
                  }
                },
                "gtsAPIFieldShopGroupLink": {
                  "class": "gtsAPIFieldShopGroupLink",
                  "sub_where": {
                    "group_field_id": "id"
                  },
                  "actions": {
                    "create": [],
                    "update": [],
                    "remove": []
                  },
                  "pdoTools": {
                    "class": "gtsAPIFieldShopGroupLink"
                  },
                  "checkbox": 0,
                  "autosave": 1,
                  "row": {
                    "cols": {
                      "id": {
                        "label": "id"
                      },
                      "group_field_id": {
                        "type": "hidden"
                      },
                      "field_id": {
                        "label": "Поле",
                        "filter": 1,
                        "edit": {
                          "type": "select",
                          "select": "shop_field"
                        }
                      }
                    }
                  }
                }
              },
              "pdoTools": {
                "class": "gtsAPIFieldGroup"
              },
              "checkbox": 1,
              "autosave": 1,
              "row": {
                "id": {
                  "label":"ID"
                },
                "name": {
                  "label": "Имя группы допполей",
                  "filter": 1
                },
                "from_table": {
                  "label": "Имя таблицы допполей. Для gtsShop",
                  "default": "gtsAPIField",
                  "filter": 1
                },
                "link_group_table": {
                  "label": "Имя таблицы связи полей и группы. Для gtsShop",
                  "default": "gtsAPIFieldGroupLink",
                  "filter": 1
                },
                "all": {
                  "label": "Все поля таблицы",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 0,
                  "filter": 1
                }
              }
            }
          },
          "gtsAPIField": {
            "label": "Допполя",
            "table": {
              "class": "gtsAPIField",
              "actions": {
                "create": {
                  "modal": {
                    "tabs": {
                      "main": {
                        "label": "Основные",
                        "fields": "id,title,name,dbtype,dbprecision,dbnull,dbdefault,dbindex"
                      },
                      "setting": {
                        "label": "Настройки",
                        "fields": "rank,,default,field_type,after_field,modal_only,table_only"
                      },
                      "dop": {
                        "label": "Доп. настройки",
                        "fields": "gtsapi_config,description"
                      }
                    }
                  }
                },
                "update": {
                  "modal": {
                    "tabs": {
                      "main": {
                        "label": "Основные",
                        "fields": "id,title,name,dbtype,dbprecision,dbnull,dbdefault,dbindex"
                      },
                      "setting": {
                        "label": "Настройки",
                        "fields": "rank,default,field_type,after_field,modal_only,table_only"
                      },
                      "dop": {
                        "label": "Доп. настройки",
                        "fields": "gtsapi_config,description"
                      }
                    }
                  }
                },
                "remove": [],
                "clean_fields": {
                  "action": "gtsapi/clean_fields",
                  "title": "Снести колонки полей, удалённых из справочника (по всем таблицам)",
                  "cls": "btn btn-warning",
                  "multiple": 1,
                  "icon": "glyphicon glyphicon-erase"
                }
              },
              "pdoTools": {
                "class": "gtsAPIField"
              },
              "checkbox": 0,
              "autosave": 1,
              "row": {
                "id": {
                  "label":"ID"
                },
                "title": {
                  "label": "Название",
                  "filter": 1
                },
                "name": {
                  "filter": 1
                },
                "dbtype": {
                  "edit": {
                    "type": "select",
                    "select": "dbtype"
                  },
                  "filter": 1
                },
                "dbprecision": {
                  "filter": 1
                },
                "dbnull": {
                  "edit": {
                    "type": "checkbox"
                  },
                  "filter": 1
                },
                "dbdefault": {
                  "edit": {
                    "type": "textarea"
                  },
                  "default": "none",
                  "filter": 1
                },
                "dbindex": {
                  "edit": {
                    "type": "select",
                    "select": "dbindex"
                  },
                  "filter": 1
                },
                "rank": {
                  "filter": 1
                },
                "default": {
                  "label": "По умолчанию",
                  "filter": 1
                },
                "field_type": {
                  "edit": {
                    "type": "select",
                    "select": "field_type"
                  },
                  "modal_only": 1,
                  "filter": 1
                },
                "after_field": {
                  "label": "После поля",
                  "filter": 1
                },
                "modal_only": {
                  "label": "Только в форме",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 0,
                  "modal_only": 1,
                  "filter": 1
                },
                "table_only": {
                  "label": "Только в таблице",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 0,
                  "modal_only": 1,
                  "filter": 1
                },
                "gtsapi_config": {
                  "label": "gtsapi_config",
                  "edit": {
                    "type": "textarea"
                  },
                  "modal_only": 1,
                  "filter": 1
                },
                "properties": {
                  "label": "Допсвойства в json",
                  "edit": {
                    "type": "textarea"
                  },
                  "modal_only": 1,
                  "filter": 1
                },
                "description": {
                  "label": "Описание",
                  "edit": {
                    "type": "textarea"
                  },
                  "modal_only": 1,
                  "filter": 1
                }
              }
            }
          },
          "gtsAPILog": {
            "label": "Лог действий",
            "table": {
              "class": "gtsAPILog",
              "actions": {
                "read": {}
              },
              "pdoTools": {
                "class": "gtsAPILog",
                "sortby": "id",
                "sortdir": "DESC"
              },
              "checkbox": 0,
              "autosave": 0,
              "row": {
                "id": {
                  "label": "ID"
                },
                "user_id": {
                  "label": "Пользователь",
                  "filter": 1
                },
                "log_table": {
                  "label": "Таблица",
                  "filter": 1
                },
                "log_action": {
                  "label": "Действие",
                  "filter": 1
                },
                "object_id": {
                  "label": "ID объекта",
                  "filter": 1
                },
                "data_before": {
                  "label": "До",
                  "edit": {
                    "type": "textarea",
                    "editor": "ace",
                    "editor_mode": "json"
                  }
                },
                "data_after": {
                  "label": "После",
                  "edit": {
                    "type": "textarea",
                    "editor": "ace",
                    "editor_mode": "json"
                  }
                },
                "created_at": {
                  "label": "Дата",
                  "filter": 1
                }
              }
            }
          },
          "gtsAPIRule": {
            "label": "Правила АПИ",
            "table": {
              "subtables": {
                "gtsAPIAction": {
                  "class": "gtsAPIAction",
                  "sub_where": {
                    "rule_id": "id"
                  },
                  "actions": {
                    "create": [],
                    "update": [],
                    "remove": []
                  },
                  "pdoTools": {
                    "class": "gtsAPIAction"
                  },
                  "checkbox": 0,
                  "autosave": 1,
                  "row": {
                    "cols": {
                      "id": {
                        "label": "id"
                      },
                      "rule_id": {
                        "label": "Правило АПИ",
                        "filter": 1,
                        "edit": {
                          "type": "hidden"
                        }
                      },
                      "gtsaction": {
                        "label": "Действие",
                        "filter": 1
                      },
                      "authenticated": {
                        "label": "Доступ только для авторизированных",
                        "edit": {
                          "type": "checkbox"
                        },
                        "default": 1,
                        "filter": 1
                      },
                      "groups": {
                        "label": "Ограничение только для групп пользователей (имена груп через запятую)",
                        "edit": {
                          "type": "textarea"
                        }
                      },
                      "permitions": {
                        "label": "Разрешения (имена разрешений MODX через запятую)",
                        "edit": {
                          "type": "textarea"
                        }
                      },
                      "processor": {
                        "label": "Процессор MODX",
                        "edit": {
                          "type": "textarea"
                        }
                      },
                      "active": {
                        "label": "Активно",
                        "edit": {
                          "type": "checkbox"
                        },
                        "default": 1,
                        "filter": 1
                      }
                    }
                  }
                }
              },
              "class": "gtsAPIRule",
              "actions": {
                "create": [],
                "update": [],
                "copy": {
                  "child": {
                    "subtables": [
                      "gtsAPIAction"
                    ]
                  }
                },
                "export_rule": {
                  "action": "gtsapi/export_rule",
                  "title": "Экспорт-импорт правила",
                  "cls": "btn btn-primary",
                  "row": [],
                  "icon": "glyphicon glyphicon-download"
                },
                "gen_rules": {
                  "action": "gtsapi/gen_rules",
                  "title": "",
                  "cls": "btn btn-primary",
                  "multiple": {
                    "title": "Сгенирировать правила"
                  },
                  "icon": "glyphicon glyphicon-menu-hamburger"
                },
                "subtable": {
                  "subtable_name": "gtsAPIAction"
                },
                "remove": []
              },
              "pdoTools": {
                "class": "gtsAPIRule"
              },
              "checkbox": 1,
              "autosave": 1,
              "row": {
                "id": {
                  "label":"ID"
                },
                "point": {
                  "label": "Точка монтирования",
                  "filter": 1
                },
                "description": {
                  "label": "Описание",
                  "edit": {
                    "type": "textarea"
                  }
                },
                "packages": {
                  "label": "Подгружаемые пакеты MODX",
                  "filter": 1
                },
                "class": {
                  "label": "Класс таблицы",
                  "filter": 1
                },
                "pdoTools": {
                  "label": "pdoTools",
                  "edit": {
                    "type": "textarea",
                    "editor": "ace",
                    "editor_mode": "xml",
                    "skip_sanitize": 1
                  }
                },
                "controller_class": {
                  "label": "Контроллер АПИ",
                  "filter": 1
                },
                "controller_path": {
                  "label": "Контроллер АПИ путь",
                  "filter": 1
                },
                "authenticated": {
                  "label": "Доступ только для авторизированных",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 1,
                  "filter": 1
                },
                "groups": {
                  "label": "Ограничение только для групп пользователей (имена груп через запятую)",
                  "edit": {
                    "type": "textarea"
                  }
                },
                "permitions": {
                  "label": "Разрешения (имена разрешений MODX через запятую)",
                  "edit": {
                    "type": "textarea"
                  }
                },
                "active": {
                  "label": "Активно",
                  "edit": {
                    "type": "checkbox"
                  },
                  "default": 1,
                  "filter": 1
                }
              }
            }
          }
        }
      }',
      'area' => 'gtsapi_main',
  ],

];
