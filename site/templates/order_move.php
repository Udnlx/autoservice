<?php namespace ProcessWire;

if (isset($_SESSION['operator'])) {
    $operator = $_SESSION['operator'];
} else {
    $operator = 'no_operator';
}

if ($operator == 'no_operator') {
?>
    <div id="content" style="max-width: 700px;">
        <h1 class="uk-heading-hero uk-text-center">Движение</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title uk-text-center">Нет прав на эту страницу, потеряна сессия или точка, перезайти</h3>
            <a class="uk-margin-small uk-button uk-button-default" href="/login/">Перезайти</a>
        </div>
    </div>
<?php
} else {

    if (!function_exists('orderClean')) {
        function orderClean($value) {
            return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        }
    }

    if (!function_exists('orderStatusClass')) {
        function orderStatusClass($status) {
            switch ($status) {
                case 'Новая':             return 'status-new';
                case 'В работе':          return 'status-progress';
                case 'Ожидает запчасти':  return 'status-waiting';
                case 'Завершена':         return 'status-done';
                case 'Отменена':          return 'status-canceled';
                default:                  return 'status-new';
            }
        }
    }

    // ---------- НАСТРОЙКИ СТРАНИЦЫ ----------
    $per_page    = 20;   // сколько карточек на одной странице
    $max_default = 60;   // сколько последних записей берём при заходе без поиска

    // Значение для селектора: всегда в кавычках, чтобы пробелы и запятые не ломали запрос
    if (!function_exists('orderSelectorQuote')) {
        function orderSelectorQuote($value) {
            $value = str_replace(['\\', '"'], '', (string)$value);
            return '"' . $value . '"';
        }
    }

    // Нарезка PageArray по диапазону — нужна в двух ветках пагинации
    if (!function_exists('orderSlicePages')) {
        function orderSlicePages($items, $offset, $per_page) {
            $out = new PageArray();
            $i = 0;
            foreach ($items as $it) {
                if ($i >= $offset && $i < $offset + $per_page) {
                    $out->add($it);
                }
                $i++;
            }
            return $out;
        }
    }

    // --- СПРАВОЧНИК ТИПОВ РАБОТ ---
    // Хардкодим зеркально тому, что уже стоит в HTML селектах на других страницах.
    $work_type_labels = [
        1 => 'Антикор',
        2 => 'Фильтры',
        3 => 'Турбины',
    ];

    // --- КАРТА ВСЕХ РАБОТ ИЗ СПРАВОЧНИКА: [название => тип] ---
    // Один раз читаем из базы, дальше внутри цикла заявок — только массив, без запросов.
    $works_catalog = [];
    foreach ($pages->find("template=work_item, include=all") as $workPage) {
        // work_type — поле Select Options: получаем объект, у которого есть id (1/2/3)
        $wtObj = $workPage->work_type;
        $wt = 0;

        if ($wtObj) {
            if (is_object($wtObj) && isset($wtObj->id)) {
                $wt = (int)$wtObj->id;                               // одиночное значение
            } elseif ($wtObj instanceof \ProcessWire\WireArray && count($wtObj)) {
                $wt = (int)$wtObj->first()->id;                      // мультиселект — берём первое
            }
        }

        if ($wt > 0) {
            $works_catalog[(string)$workPage->title] = $wt;
        }
    }
    // --- КАРТА ВСЕХ РАБОТ ИЗ СПРАВОЧНИКА: [название => тип] ---

    // --- ОБРАТНАЯ КАРТА: [тип => [названия работ]] — для фильтра по типам ---
    $type_titles = [];
    foreach ($works_catalog as $wtTitle => $wtId) {
        $type_titles[(int)$wtId][] = $wtTitle;
    }

    $search_client = trim($input->get->text('search_client'));
    $search_auto = trim($input->get->text('search_auto'));

    // --- ПОИСК ПО ДИАПАЗОНУ ДАТ (по полю date_order) ---
    $search_date_from = trim($input->get->text('search_date_from'));
    $search_date_to   = trim($input->get->text('search_date_to'));

    // Разбор даты: принимаем 16-11-2026, 16.11.2026 и 2026-11-16
    if (!function_exists('orderParseDate')) {
        function orderParseDate($value) {
            $value = trim((string)$value);
            if ($value === '') {
                return null;
            }

            foreach (['d-m-Y', 'd.m.Y', 'Y-m-d', 'd/m/Y'] as $fmt) {
                $dt = \DateTime::createFromFormat('!' . $fmt, $value);
                if ($dt && $dt->format($fmt) === $value) {
                    return $dt->getTimestamp();
                }
            }

            return null;   // не разобрали — считаем пустой
        }
    }

    $date_from_ts = orderParseDate($search_date_from);
    $date_to_ts   = orderParseDate($search_date_to);

    // Диапазон задаётся двумя датами: одно поле без второго непонятно, где граница
    $date_error = '';
    if ($search_date_from !== '' && $search_date_to === '') {
        $date_error = 'Укажите дату «по» — диапазон задаётся двумя датами.';
    } elseif ($search_date_from === '' && $search_date_to !== '') {
        $date_error = 'Укажите дату «с» — диапазон задаётся двумя датами.';
    } elseif ($search_date_from !== '' && $date_from_ts === null) {
        $date_error = 'Дата «с» не распознана. Формат: 16-11-2026';
    } elseif ($search_date_to !== '' && $date_to_ts === null) {
        $date_error = 'Дата «по» не распознана. Формат: 16-11-2026';
    } elseif ($date_from_ts !== null && $date_to_ts !== null && $date_from_ts > $date_to_ts) {
        $date_error = 'Дата «с» позже даты «по» — проверьте диапазон.';
    }

    // «по» включается целиком: берём самый конец того дня
    if ($date_to_ts !== null) {
        $date_to_ts = strtotime('tomorrow', $date_to_ts) - 1;
    }

    $date_active = ($date_error === '' && $date_from_ts !== null && $date_to_ts !== null);

    $orders_page = $pages->get('template=orders');

    $selector = "template=order_item, parent=$orders_page, sort=-created";

    $is_search = ($search_client !== '' || $search_auto !== ''
                  || $search_date_from !== '' || $search_date_to !== '');

    // ---------- ФИЛЬТР ПО СТАТУСАМ И ТИПАМ РАБОТ (GET) ----------
    // Ключ в GET => подпись, как она лежит в поле status_order
    $status_labels = [
        'new'      => 'Новая',
        'progress' => 'В работе',
        'waiting'  => 'Ожидает запчасти',
        'done'     => 'Завершена',
        'canceled' => 'Отменена',
    ];

    $default_statuses = ['new', 'progress', 'waiting'];
    $default_types    = ['1', '2', '3'];

    // flt=1 ставит скрытое поле формы.
    // Нет параметра — первый заход, берём умолчания.
    // Есть — доверяем присланному, даже если массивы пустые.
    $filter_submitted = (bool)$input->get->int('flt');

    if ($filter_submitted) {
        $statuses = [];
        foreach ((array)$input->get('status') as $sVal) {
            $sVal = (string)$sVal;
            if (isset($status_labels[$sVal])) {
                $statuses[$sVal] = $sVal;
            }
        }
        $statuses = array_values($statuses);

        $types = [];
        foreach ((array)$input->get('type') as $tVal) {
            $tVal = (string)(int)$tVal;
            if (isset($work_type_labels[(int)$tVal])) {
                $types[$tVal] = $tVal;
            }
        }
        $types = array_values($types);
    } else {
        $statuses = $default_statuses;
        $types    = $default_types;
    }

    // Нормализуем порядок, чтобы сравнение с умолчаниями не зависело от порядка галочек
    sort($statuses);
    sort($types);

    // Что отмечать в форме
    $statuses_on = array_flip($statuses);
    $types_on    = array_flip($types);

    $types_total = count($work_type_labels);

    // Фильтр по типам «спит», пока стоят все галочки — заявки без работ тоже видны
    $type_filter_active   = (count($types) > 0 && count($types) < $types_total);
    $no_types_at_all      = (count($types) === 0);

    $status_filter_active = (count($statuses) > 0 && count($statuses) < count($status_labels));
    $no_statuses_at_all   = (count($statuses) === 0);

    // Галочки не меняли — значит это первый заход с умолчательным фильтром
    $is_default_filter = ($statuses === $default_statuses && $types === $default_types);

    // Набор целостен? Даты корректны и не сняты все галочки
    $filter_broken = ($date_error !== '' || $no_statuses_at_all || $no_types_at_all);

    if ($filter_broken) {
        // Даты с ошибкой или сняты все галочки — показывать нечего
        $selector .= ", id=-1";
    } else {

        if ($is_search) {
            if ($search_client !== '') {
                $value  = $sanitizer->selectorValue($search_client);
                $digits = $sanitizer->digits($search_client);

                // ---------- 1. Собираем ID подходящих owner-ов ----------
                // по имени (фамилия/имя/отчество — всё через title%=)
                $ownerIds = [];
                foreach ($pages->find("template=owner, title%=$value") as $ownerItem) {
                    $ownerIds[$ownerItem->id] = true;
                }

                // по телефону — как ввёл пользователь
                foreach ($pages->find("template=owner, phone%=$value") as $ownerItem) {
                    $ownerIds[$ownerItem->id] = true;
                }

                // если по телефону ничего не нашли и есть хотя бы 3 цифры — пробуем только цифрами
                if (strlen($digits) >= 3) {
                    foreach ($pages->find("template=owner, phone%=$digits") as $ownerItem) {
                        $ownerIds[$ownerItem->id] = true;
                    }
                }

                // ---------- 2. Ограничиваем выборку заявок по client=<id>|<id>|... ----------
                if (count($ownerIds)) {
                    $selector .= ", client=" . implode('|', array_keys($ownerIds));
                } else {
                    $selector .= ", id=-1"; // ни одного подходящего клиента — пустой результат
                }
            }
            if ($search_auto !== '') {
                $selector .= ", auto%=" . $sanitizer->selectorValue($search_auto);
            }

        }   // конец if ($is_search)

        // ---------- Статусы ----------
        if ($status_filter_active) {
            $status_parts = [];
            foreach ($statuses as $sKey) {
                $status_parts[] = orderSelectorQuote($status_labels[$sKey]);
            }
            $selector .= ", status_order=" . implode('|', $status_parts);
        }

        // ---------- Типы работ ----------
        if ($type_filter_active) {
            $work_names = [];
            foreach ($types as $tKey) {
                if (!empty($type_titles[(int)$tKey])) {
                    foreach ($type_titles[(int)$tKey] as $wName) {
                        $work_names[] = orderSelectorQuote($wName);
                    }
                }
            }
            $work_names = array_values(array_unique($work_names));

            if (!empty($work_names)) {
                $selector .= ", works.work=" . implode('|', $work_names);
            } else {
                // У выбранных типов нет ни одной работы в справочнике
                $selector .= ", id=-1";
            }
        }

    }   // конец if ($filter_broken) ... else

    // ---------- ПАГИНАЦИЯ ----------
    $page_req = (int)$input->get->int('page');
    if ($page_req < 1) {
        $page_req = 1;
    }

    $total_found = 0;
    $total_pages = 1;
    $page_num    = 1;
    $orders_list = new PageArray();

    // Первый заход: поиска нет и галочки умолчательные — берём только 60 последних
    $limit_mode = (!$is_search && $is_default_filter && !$filter_broken);

    if (!$filter_broken) {

        if ($limit_mode) {

            // База отдаёт максимум 60, режем уже их
            $all         = $pages->find($selector . ", limit=$max_default");
            $total_found = count($all);
            $total_pages = max(1, (int)ceil($total_found / $per_page));
            $page_num    = ($page_req > $total_pages) ? 1 : $page_req;

            $orders_list = orderSlicePages($all, ($page_num - 1) * $per_page, $per_page);

        } elseif ($date_active) {

            // Диапазон дат считается в PHP — грузим всё, фильтруем, потом режем
            $all      = $pages->find($selector);
            $filtered = new PageArray();

            foreach ($all as $candidate) {
                $row_ts = orderParseDate($candidate->date_order);

                if ($row_ts === null) {
                    continue;   // дата не разобралась — в диапазон не попадает
                }

                if ($row_ts < $date_from_ts || $row_ts > $date_to_ts) {
                    continue;
                }

                $filtered->add($candidate);
            }

            $total_found = count($filtered);
            $total_pages = max(1, (int)ceil($total_found / $per_page));
            $page_num    = ($page_req > $total_pages) ? 1 : $page_req;

            $orders_list = orderSlicePages($filtered, ($page_num - 1) * $per_page, $per_page);

        } else {

            // Обычный случай: считаем в базе, берём только нужную страницу
            $total_found = (int)$pages->count($selector);
            $total_pages = max(1, (int)ceil($total_found / $per_page));
            $page_num    = ($page_req > $total_pages) ? 1 : $page_req;

            $start       = ($page_num - 1) * $per_page;
            $orders_list = $pages->find($selector . ", limit=$per_page, start=$start");
        }
    }

    // ---------- Параметры для ссылок переключателя ----------
    $pag_query = [
        'flt'    => 1,
        'status' => $statuses,
        'type'   => $types,
    ];
    if ($search_client !== '')    $pag_query['search_client']    = $search_client;
    if ($search_auto !== '')      $pag_query['search_auto']      = $search_auto;
    if ($search_date_from !== '') $pag_query['search_date_from'] = $search_date_from;
    if ($search_date_to !== '')   $pag_query['search_date_to']   = $search_date_to;

?>

<div id="content">
    <h1 class="uk-margin-remove uk-heading-hero uk-text-center">Движение</h1>
    <div>

        <div>
            <div class="pagemenu uk-width-1-1 uk-flex">
                <a class="menu-link" href="/">На главную</a>
                <a class="menu-link" href="/zakaz-novyi/">Новый заказ-наряд</a>
            </div>
        </div>

        <div>
            <div class="uk-card uk-card-default uk-card-body uk-flex uk-flex-column">

                <div class="order-view-top">
                    <div>
                        <div class="order-view-number">Список заказ-нарядов</div>
                        <div class="order-view-subtitle">
                            <?php if ($is_search) { ?>
                                Результаты поиска: найдено <?php echo (int)$total_found; ?>
                            <?php } elseif ($limit_mode) { ?>
                                Последние <?php echo (int)$total_found; ?> записей<?php if ($total_pages > 1) { ?> · страница <?php echo (int)$page_num; ?> из <?php echo (int)$total_pages; ?><?php } ?>
                            <?php } else { ?>
                                Найдено <?php echo (int)$total_found; ?> записей<?php if ($total_pages > 1) { ?> · страница <?php echo (int)$page_num; ?> из <?php echo (int)$total_pages; ?><?php } ?>
                            <?php } ?>
                        </div>
                    </div>
                </div>

                <!--ФОРМА ПОИСКА-->
                <form class="uk-flex uk-flex-column uk-margin-small-top" id="orders_search_form" action="" method="get">
                    <input type="hidden" name="flt" value="1">

                    <?php if ($date_error !== '') { ?>
                        <div class="uk-alert-danger uk-margin-small-top" uk-alert>
                            <a class="uk-alert-close" uk-close></a>
                            <p class="uk-margin-remove"><?php echo orderClean($date_error); ?></p>
                        </div>
                    <?php } ?>

                    <div class="order-view-grid">
                        <div>
                            <label for="search_client">Клиент</label>
                            <input class="uk-input" id="search_client" type="text" name="search_client" value="<?php echo orderClean($search_client); ?>" placeholder="Введите имя клиента или номер телефона" autocomplete="off">
                        </div>

                        <div>
                            <label for="search_auto">Автомобиль</label>
                            <input class="uk-input" id="search_auto" type="text" name="search_auto" value="<?php echo orderClean($search_auto); ?>" placeholder="Введите автомобиль" autocomplete="off">
                        </div>

                        <?php
                        // Браузер покажет значение в date-поле только в формате Y-m-d.
                        // Внутри храним как пришло, а для отрисовки переводим.
                        $date_from_value = orderParseDate($search_date_from);
                        $date_to_value   = orderParseDate($search_date_to);
                        ?>

                        <div>
                            <label for="search_date_from">Дата создания с</label>
                            <input class="uk-input" id="search_date_from" type="date" name="search_date_from" value="<?php echo $date_from_value ? date('Y-m-d', $date_from_value) : ''; ?>">
                        </div>

                        <div>
                            <label for="search_date_to">Дата создания по</label>
                            <input class="uk-input" id="search_date_to" type="date" name="search_date_to" value="<?php echo $date_to_value ? date('Y-m-d', $date_to_value) : ''; ?>">
                        </div>
                    </div>

                    <div class="uk-flex uk-flex-column">
                        <button type="submit" class="uk-button uk-button-default">Найти</button>

                        <?php if ($is_search) { ?>
                            <a class="uk-margin-small-top uk-button uk-button-default" href="/zakaz-dvizhenie/">Сбросить поиск</a>
                        <?php } ?>

                        <!-- КНОПКА ФИЛЬТРА -->
                        <button type="button" id="toggle_filter_btn" class="uk-margin-small-top uk-button uk-button-default">
                            Фильтр по статусам
                        </button>

                        <!-- ПАНЕЛЬ ФИЛЬТРА -->
                        <div id="filter_panel" style="display:<?php echo (!$is_default_filter) ? 'block' : 'none'; ?>; margin-top:10px; padding:12px; background:#f8f8f8; border-radius:4px;">
                            <div style="display:flex; gap:28px; flex-wrap:wrap;">

                                <!-- КОЛОНКА 1: СТАТУСЫ -->
                                <div style="flex:1; min-width:190px;">
                                    <div style="font-weight:600; margin-bottom:8px;">Показывать статусы:</div>

                                    <label style="display:block; margin-bottom:6px; cursor:pointer;">
                                        <input type="checkbox" class="status-filter-checkbox" name="status[]" value="new" data-status="status-new"<?php echo isset($statuses_on['new']) ? ' checked' : ''; ?>>
                                        Новая
                                    </label>

                                    <label style="display:block; margin-bottom:6px; cursor:pointer;">
                                        <input type="checkbox" class="status-filter-checkbox" name="status[]" value="progress" data-status="status-progress"<?php echo isset($statuses_on['progress']) ? ' checked' : ''; ?>>
                                        В работе
                                    </label>

                                    <label style="display:block; margin-bottom:6px; cursor:pointer;">
                                        <input type="checkbox" class="status-filter-checkbox" name="status[]" value="waiting" data-status="status-waiting"<?php echo isset($statuses_on['waiting']) ? ' checked' : ''; ?>>
                                        Ожидает запчасти
                                    </label>

                                    <label style="display:block; margin-bottom:6px; cursor:pointer;">
                                        <input type="checkbox" class="status-filter-checkbox" name="status[]" value="done" data-status="status-done"<?php echo isset($statuses_on['done']) ? ' checked' : ''; ?>>
                                        Завершена
                                    </label>

                                    <label style="display:block; cursor:pointer;">
                                        <input type="checkbox" class="status-filter-checkbox" name="status[]" value="canceled" data-status="status-canceled"<?php echo isset($statuses_on['canceled']) ? ' checked' : ''; ?>>
                                        Отменена
                                    </label>
                                </div>

                                <!-- КОЛОНКА 2: ТИПЫ РАБОТ -->
                                <div style="flex:1; min-width:190px;">
                                    <div style="font-weight:600; margin-bottom:8px;">Показывать типы работ:</div>

                                    <label class="filter-type-label">
                                        <input type="checkbox" class="type-filter-checkbox" name="type[]" value="1" data-type="1"<?php echo isset($types_on['1']) ? ' checked' : ''; ?>>
                                        <span class="order-type-badge type-1">Антикор</span>
                                    </label>

                                    <label class="filter-type-label">
                                        <input type="checkbox" class="type-filter-checkbox" name="type[]" value="2" data-type="2"<?php echo isset($types_on['2']) ? ' checked' : ''; ?>>
                                        <span class="order-type-badge type-2">Фильтры</span>
                                    </label>

                                    <label class="filter-type-label">
                                        <input type="checkbox" class="type-filter-checkbox" name="type[]" value="3" data-type="3"<?php echo isset($types_on['3']) ? ' checked' : ''; ?>>
                                        <span class="order-type-badge type-3">Турбины</span>
                                    </label>
                                </div>

                            </div>
                        </div>
                    </div>
                </form>
                <!--ФОРМА ПОИСКА-->

                <!--СПИСОК ЗАЯВОК-->
                <div class="uk-margin-small-top">
                    <?php if (count($orders_list)) { ?>
                        <div class="orders-list uk-flex uk-flex-column">
                            <?php foreach ($orders_list as $orderItem) { ?>
                                <?php
                                    // --- СБОР УНИКАЛЬНЫХ ТИПОВ РАБОТ ДЛЯ ЭТОЙ ЗАЯВКИ ---
                                    $order_type_ids = [];   // будет [1 => true, 3 => true] и т.п.

                                    if (count($orderItem->works)) {
                                        foreach ($orderItem->works as $workRow) {
                                            $name = (string)$workRow->work;
                                            if ($name === '') continue;

                                            // Работы нет в справочнике ИЛИ у неё пустой work_type → пропускаем
                                            if (!isset($works_catalog[$name])) continue;

                                            $tid = (int)$works_catalog[$name];
                                            if (!isset($work_type_labels[$tid])) continue;   // мусорный тип

                                            $order_type_ids[$tid] = true;
                                        }
                                    }
                                    // Собираем классы для карточки — пригодятся на этапе фильтра
                                    $type_classes = '';
                                    foreach ($order_type_ids as $tid => $_) {
                                        $type_classes .= ' has-type-' . $tid;
                                    }
                                ?>
                                <a class="order-list-item <?php echo orderStatusClass($orderItem->status_order); ?><?php echo $type_classes; ?>" href="/zakaz-prosmotr/?idorder=<?php echo $orderItem->id; ?>">
                                    <div class="order-list-item-top">
                                        <div class="order-list-item-title"><?php echo orderClean($orderItem->title); ?></div>
                                        <div class="order-status-badge <?php echo orderStatusClass($orderItem->status_order); ?>">
                                            <?php echo orderClean($orderItem->status_order); ?>
                                        </div>
                                    </div>

                                    <?php if (!empty($order_type_ids)) { ?>
                                        <div class="order-list-item-types">
                                            <?php foreach ($order_type_ids as $tid => $_) { ?>
                                                <span class="order-type-badge type-<?php echo (int)$tid; ?>">
                                                    <?php echo orderClean($work_type_labels[$tid]); ?>
                                                </span>
                                            <?php } ?>
                                        </div>
                                    <?php } ?>

                                    <div class="order-list-item-grid">
                                        <div class="order-list-item-cell">
                                            <div class="order-list-item-label">Дата</div>
                                            <div class="order-list-item-value"><?php echo orderClean($orderItem->date_order); ?></div>
                                        </div>

                                        <div class="order-list-item-cell">
                                            <div class="order-list-item-label">Клиент</div>
                                            <div class="order-list-item-value"><?php
                                                // client — Page Reference на owner. Если задан — показываем ФИО, иначе прочерк.
                                                echo $orderItem->client->id
                                                    ? orderClean($orderItem->client->title)
                                                    : '—';
                                            ?></div>
                                        </div>

                                        <div class="order-list-item-cell">
                                            <div class="order-list-item-label">Автомобиль</div>
                                            <div class="order-list-item-value"><?php echo orderClean($orderItem->auto); ?></div>
                                        </div>

                                        <div class="order-list-item-cell">
                                            <div class="order-list-item-label">Итого</div>
                                            <div class="order-list-item-value order-list-item-total"><?php echo orderClean($orderItem->cost_total); ?> ₽</div>
                                        </div>

                                        <div class="order-list-item-cell">
                                            <div class="order-list-item-label">Комментарий</div>
                                            <div class="order-list-item-value"><?php echo orderClean($orderItem->comment); ?></div>
                                        </div>
                                    </div>
                                </a>
                            <?php } ?>
                        </div>
                    <?php } else { ?>
                        <div class="order-cart-empty uk-text-center">
                            <?php if ($is_search) { ?>
                                По вашему запросу ничего не найдено
                            <?php } else { ?>
                                Заявок пока нет
                            <?php } ?>
                        </div>
                    <?php } ?>

                    <?php if ($total_pages > 1) { ?>
                        <?php
                        // Показываем окно из пяти номеров вокруг текущей страницы
                        $pg_from = max(1, $page_num - 2);
                        $pg_to   = min($total_pages, $pg_from + 4);
                        $pg_from = max(1, $pg_to - 4);
                        ?>
                        <div class="orders-pagination uk-flex uk-flex-center uk-flex-middle uk-margin-top" style="gap: 8px; flex-wrap: wrap;">

                            <?php if ($page_num > 1) { ?>
                                <a class="uk-button uk-button-default" style="margin:0;" href="/zakaz-dvizhenie/?<?php echo orderClean(http_build_query(array_merge($pag_query, ['page' => $page_num - 1]))); ?>">← Назад</a>
                            <?php } ?>

                            <?php if ($pg_from > 1) { ?>
                                <a class="uk-button uk-button-default" style="margin:0;" href="/zakaz-dvizhenie/?<?php echo orderClean(http_build_query(array_merge($pag_query, ['page' => 1]))); ?>">1</a>
                                <?php if ($pg_from > 2) { ?><span style="margin:0 2px;">…</span><?php } ?>
                            <?php } ?>

                            <?php for ($p = $pg_from; $p <= $pg_to; $p++) { ?>
                                <?php if ($p === $page_num) { ?>
                                    <span class="uk-button uk-button-default" style="margin:0; font-weight:700; background:#222; color:#fff; border-color:#222; pointer-events:none;"><?php echo (int)$p; ?></span>
                                <?php } else { ?>
                                    <a class="uk-button uk-button-default" style="margin:0;" href="/zakaz-dvizhenie/?<?php echo orderClean(http_build_query(array_merge($pag_query, ['page' => $p]))); ?>"><?php echo (int)$p; ?></a>
                                <?php } ?>
                            <?php } ?>

                            <?php if ($pg_to < $total_pages) { ?>
                                <?php if ($pg_to < $total_pages - 1) { ?><span style="margin:0 2px;">…</span><?php } ?>
                                <a class="uk-button uk-button-default" style="margin:0;" href="/zakaz-dvizhenie/?<?php echo orderClean(http_build_query(array_merge($pag_query, ['page' => $total_pages]))); ?>"><?php echo (int)$total_pages; ?></a>
                            <?php } ?>

                            <?php if ($page_num < $total_pages) { ?>
                                <a class="uk-button uk-button-default" style="margin:0;" href="/zakaz-dvizhenie/?<?php echo orderClean(http_build_query(array_merge($pag_query, ['page' => $page_num + 1]))); ?>">Вперёд →</a>
                            <?php } ?>

                        </div>
                    <?php } ?>
                </div>
                <!--СПИСОК ЗАЯВОК-->

            </div>
        </div>

    </div>
</div>

<?php
}
?>