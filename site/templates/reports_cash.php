<?php namespace ProcessWire;

if (isset($_SESSION['operator'])) {
    $operator = $_SESSION['operator'];
} else {
    $operator = 'no_operator';
}

if ($operator == 'no_operator') {
?>
    <div id="content" style="max-width: 700px;">
        <h1 class="uk-heading-hero uk-text-center">Отчёт по кассам</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title uk-text-center">Нет прав на эту страницу, потеряна сессия или точка, перезайти</h3>
            <a class="uk-margin-small uk-button uk-button-default" href="/login/">Перезайти</a>
        </div>
    </div>
<?php
} else {

    if (!function_exists('cashClean')) {
        function cashClean($value) {
            return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        }
    }

    if (!function_exists('cashMoney')) {
        function cashMoney($value) {
            return number_format((float)$value, 2, ',', ' ');
        }
    }

    // Дата операции — поле datetime. В зависимости от настроек поля PW может
    // вернуть timestamp, объект или строку, поэтому принимаем все варианты.
    if (!function_exists('cashParseTs')) {
        function cashParseTs($value) {
            if (is_object($value)) {
                if (method_exists($value, 'getTimestamp')) {
                    return (int)$value->getTimestamp();
                }
                if ($value instanceof \DateTimeInterface) {
                    return (int)$value->getTimestamp();
                }
                $value = (string)$value;
            }

            if (is_int($value) || (is_string($value) && ctype_digit($value) && strlen($value) >= 9)) {
                $ts = (int)$value;
                if ($ts > 100000) {
                    return $ts;
                }
            }

            $value = trim((string)$value);
            if ($value === '') {
                return null;
            }

            $formats = [
                'd-m-Y H:i:s', 'd-m-Y H:i', 'd-m-Y',
                'd.m.Y H:i:s', 'd.m.Y H:i', 'd.m.Y',
                'Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d',
                'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y',
            ];

            foreach ($formats as $fmt) {
                $dt = \DateTime::createFromFormat($fmt, $value);
                if ($dt && $dt->format($fmt) === $value) {
                    return $dt->getTimestamp();
                }
            }

            $ts = strtotime($value);
            return ($ts !== false && $ts > 0) ? $ts : null;
        }
    }

    // Формат даты без времени — время в операциях не заполняется
    if (!function_exists('cashDateLabel')) {
        function cashDateLabel($ts) {
            return $ts ? date('d-m-Y', $ts) : '—';
        }
    }

    // --- СПРАВОЧНИК КАСС ---
    // Остаток каждой кассы лежит в поле cash_remains
    $cash_list    = [];   // id => title
    $cash_remains = [];   // id => float

	// sort=sort — порядок страниц в дереве PW, как их видно в админке
    foreach ($pages->find("template=repcash_cash, sort=sort") as $cashPage) {
        $cashId = (int)$cashPage->id;
        $cash_list[$cashId]    = trim((string)$cashPage->title);
        $cash_remains[$cashId] = (float)$cashPage->getUnformatted('cash_remains');
    }

    // --- СПРАВОЧНИК ОПЕРАТОРОВ ---
    // Тот же список, что в отчёте по заказ-нарядам
    $operators_list = [];
    foreach ($pages->find("template=users_system_item, sort=title") as $opPage) {
        $opTitle = trim((string)$opPage->title);
        if ($opTitle !== '') {
            $operators_list[$opTitle] = $opTitle;
        }
    }

    // --- ВХОДНЫЕ ПАРАМЕТРЫ ---
    $search_date_from = trim($input->get->text('search_date_from'));
    $search_date_to   = trim($input->get->text('search_date_to'));

    // Касса: принимаем только реально существующую
    $search_cash = (int)$input->get->int('search_cash');
    if ($search_cash > 0 && !isset($cash_list[$search_cash])) {
        $search_cash = 0;
    }

    // Оператор: принимаем только то, что есть в справочнике
    $search_operator = trim($input->get->text('search_operator'));
    if ($search_operator !== '' && !isset($operators_list[$search_operator])) {
        $search_operator = '';
    }

    // rf=1 — форма была отправлена
    $form_submitted = ($input->get->int('rf') === 1);

    // --- РАЗБОР И ПРОВЕРКА ДАТ ---
    $date_from_ts = cashParseTs($search_date_from);
    $date_to_ts   = cashParseTs($search_date_to);

    $date_error = '';
    if ($search_date_from === '' && $search_date_to === '') {
        $date_error = '';
    } elseif ($search_date_from !== '' && $search_date_to === '') {
        $date_error = 'Укажите дату «по» — период задаётся двумя датами.';
    } elseif ($search_date_from === '' && $search_date_to !== '') {
        $date_error = 'Укажите дату «с» — период задаётся двумя датами.';
    } elseif ($date_from_ts === null) {
        $date_error = 'Дата «с» не распознана.';
    } elseif ($date_to_ts === null) {
        $date_error = 'Дата «по» не распознана.';
    } elseif ($date_from_ts > $date_to_ts) {
        $date_error = 'Дата «с» позже даты «по» — проверьте период.';
    }

    // «по» включается целиком: берём самый конец того дня
    if ($date_to_ts !== null) {
        $date_to_ts = strtotime('tomorrow', $date_to_ts) - 1;
    }

    $period_set = ($date_from_ts !== null && $date_to_ts !== null);
    $is_search  = ($period_set && $date_error === '');

    // --- ВЫБОРКА ---
    $rows           = [];
    $found_count    = 0;
    $income_sum     = 0;
    $expense_sum    = 0;
    $unknown_types  = 0;

    if ($is_search) {

        $selector = "template=repcash_cashoperation, include=all";

        if ($search_cash > 0) {
            $selector .= ", cash_id=$search_cash";
        }

        $found = $pages->find($selector);

        foreach ($found as $opPage) {

            $cash_id = (int)$opPage->cash_id;
            if ($cash_id <= 0 && $opPage->parent && $opPage->parent->id) {
                $cash_id = (int)$opPage->parent->id;
            }

            // Операция вне справочника касс — в отчёт не попадает
            if (!isset($cash_list[$cash_id])) {
                continue;
            }

            if ($search_cash > 0 && $cash_id !== $search_cash) {
                continue;
            }

            $row_ts = cashParseTs($opPage->getUnformatted('date'));
            if ($row_ts === null) {
                continue;
            }
            if ($row_ts < $date_from_ts || $row_ts > $date_to_ts) {
                continue;
            }

            $row_operator = trim((string)$opPage->operator);
            if ($search_operator !== '' && $row_operator !== $search_operator) {
                continue;
            }

            $type_raw  = trim((string)$opPage->type_operation);
            $type_low  = mb_strtolower($type_raw, 'UTF-8');
            $is_income = ($type_low === 'приход');
            $is_expend = ($type_low === 'расход');

            if (!$is_income && !$is_expend) {
                $unknown_types++;
            }

            $sum = abs((float)$opPage->getUnformatted('sum'));

            $rows[] = [
                'page'     => $opPage,
                'ts'       => $row_ts,
                'cash_id'  => $cash_id,
                'sum'      => $sum,
                'income'   => $is_income,
                'expend'   => $is_expend,
                'type_raw' => $type_raw,
                'operator' => $row_operator,
                'comment'  => trim((string)$opPage->comment),
            ];
        }

        // --- СОРТИРОВКА: новые сверху ---
        usort($rows, function ($a, $b) {
            if ($a['ts'] === $b['ts']) {
                return $b['page']->id - $a['page']->id;
            }
            return $b['ts'] - $a['ts'];
        });

        $found_count = count($rows);

        // Итоги по всем найденным
        foreach ($rows as $row) {
            if ($row['income']) {
                $income_sum += $row['sum'];
            } elseif ($row['expend']) {
                $expense_sum += $row['sum'];
            }
        }
    }

    $balance_sum = $income_sum - $expense_sum;

    // Текущий остаток выбранной кассы
    $cash_remains_current = ($search_cash > 0 && isset($cash_remains[$search_cash]))
        ? $cash_remains[$search_cash]
        : null;

?>

<div id="content">
    <h1 class="uk-margin-remove uk-heading-hero uk-text-center">Отчёт по кассам</h1>
    <div>

        <div>
            <div class="pagemenu uk-width-1-1 uk-flex">
                <a class="menu-link" href="/">На главную</a>
                <a class="menu-link" href="/kassa/">Все кассы</a>
            </div>
        </div>

        <div>
            <div class="uk-card uk-card-default uk-card-body uk-flex uk-flex-column">

                <div class="order-view-top">
                    <div>
                        <div class="order-view-number">Отчёт по кассам</div>
                        <div class="order-view-subtitle">
                            <?php if ($is_search) { ?>
                                Найдено операций: <?php echo (int)$found_count; ?>
                            <?php } else { ?>
                                Задайте период и нажмите «Сформировать отчёт»
                            <?php } ?>
                        </div>
                    </div>

                    <div class="order-status-badge">
                        <span style="margin-right:5px;">В отчёте:</span><span id="report_rows_count"><?php echo $is_search ? (int)count($rows) : 0; ?></span>
                    </div>
                </div>

                <?php if ($cash_remains_current !== null) { ?>
                    <div class="uk-alert-default uk-margin-small-top" uk-alert style="background:#f0f7ee; border-left:4px solid #3aa04a;">
                        <p class="uk-margin-remove">
                            Остаток в кассе <strong><?php echo cashClean($cash_list[$search_cash]); ?></strong> сейчас:
                            <strong><?php echo cashMoney($cash_remains_current); ?> ₽</strong>
                        </p>
                    </div>
                <?php } ?>

                <!--ФОРМА ОТЧЁТА-->
                <form class="uk-flex uk-flex-column uk-margin-small-top" id="report_form" action="" method="get">
                    <input type="hidden" name="rf" value="1">

                    <?php if ($date_error !== '') { ?>
                        <div class="uk-alert-danger uk-margin-small-top" uk-alert>
                            <a class="uk-alert-close" uk-close></a>
                            <p class="uk-margin-remove"><?php echo cashClean($date_error); ?></p>
                        </div>
                    <?php } ?>

                    <div class="order-view-grid">
                        <div>
                            <label for="search_cash">Касса</label>
                            <select class="uk-select" id="search_cash" name="search_cash">
                                <option value="">— Все кассы —</option>
                                <?php foreach ($cash_list as $cashId => $cashTitle) { ?>
                                    <option value="<?php echo (int)$cashId; ?>"<?php echo ($search_cash === (int)$cashId) ? ' selected' : ''; ?>>
                                        <?php echo cashClean($cashTitle); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </div>

                        <div>
                            <label for="search_operator">Оператор</label>
                            <select class="uk-select" id="search_operator" name="search_operator">
                                <option value="">— Все операторы —</option>
                                <?php foreach ($operators_list as $opTitle) { ?>
                                    <option value="<?php echo cashClean($opTitle); ?>"<?php echo ($search_operator === $opTitle) ? ' selected' : ''; ?>>
                                        <?php echo cashClean($opTitle); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </div>
                    </div>

                    <div class="order-view-grid uk-margin-small-top">
                        <div>
                            <label for="search_date_from">Дата операции с <span style="color:#c00;">*</span></label>
                            <input class="uk-input" id="search_date_from" type="date" name="search_date_from" value="<?php echo $date_from_ts ? date('Y-m-d', $date_from_ts) : ''; ?>" required>
                        </div>

                        <div>
                            <label for="search_date_to">Дата операции по <span style="color:#c00;">*</span></label>
                            <input class="uk-input" id="search_date_to" type="date" name="search_date_to" value="<?php echo $date_to_ts ? date('Y-m-d', $date_to_ts) : ''; ?>" required>
                        </div>
                    </div>

                    <div class="uk-flex uk-flex-column">
                        <button type="submit" class="uk-margin-small-top uk-button uk-button-default">Сформировать отчёт</button>

                        <?php if ($form_submitted) { ?>
                            <a class="uk-margin-small-top uk-button uk-button-default" href="/otchet-po-kassam/">Сбросить</a>
                        <?php } ?>
                    </div>
                </form>
                <!--ФОРМА ОТЧЁТА-->

                <!--РЕЗУЛЬТАТЫ-->
                <div class="uk-margin-small-top">
                    <?php if ($is_search && count($rows)) { ?>

                        <style>
                        .report-scroll {
                            max-height: 70vh;
                            overflow: auto;
                        }
                        .report-table thead th {
                            position: sticky;
                            top: 0px;
                            z-index: 5;
                            background: #f0f0f0;
                            box-shadow: inset 0 0 0 1px #ddd, 0 1px 0 #bbb;
                        }
                        </style>

                        <div class="report-scroll">
                            <table class="report-table" style="width:100%; border-collapse:collapse; font-size:0.85em;">
                                <thead>
                                    <tr style="background:#f0f0f0;">
                                        <th style="border:0px solid #ddd; padding:6px 8px; text-align:center;">№</th>
                                        <th style="border:0px solid #ddd; padding:6px 8px; text-align:center;">Дата</th>
                                        <th style="border:0px solid #ddd; padding:6px 8px; text-align:center;">Касса</th>
                                        <th style="border:0px solid #ddd; padding:6px 8px; text-align:center;">Операция</th>
                                        <th style="border:0px solid #ddd; padding:6px 8px; text-align:center;">Сумма</th>
                                        <th style="border:0px solid #ddd; padding:6px 8px; text-align:center;">Оператор</th>
                                        <th style="border:0px solid #ddd; padding:6px 8px; text-align:center;">Комментарий</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php $n = 0; foreach ($rows as $row) { ?>
                                        <?php $n++; ?>
                                        <tr>
                                            <td style="border:1px solid #ddd; padding:6px 8px;"><?php echo $n; ?></td>
                                            <td style="border:1px solid #ddd; padding:6px 8px; white-space:nowrap;"><?php echo cashClean(cashDateLabel($row['ts'])); ?></td>
                                            <td style="border:1px solid #ddd; padding:6px 8px; white-space:nowrap;"><?php echo cashClean($cash_list[$row['cash_id']]); ?></td>
                                            <td style="border:1px solid #ddd; padding:6px 8px; white-space:nowrap;">
                                                <?php if ($row['income']) { ?>
                                                    <span class="order-status-badge status-done">Приход</span>
                                                <?php } elseif ($row['expend']) { ?>
                                                    <span class="order-status-badge status-canceled">Расход</span>
                                                <?php } else { ?>
                                                    <span class="order-status-badge status-new"><?php echo cashClean($row['type_raw'] !== '' ? $row['type_raw'] : '—'); ?></span>
                                                <?php } ?>
                                            </td>
                                            <td style="border:1px solid #ddd; padding:6px 8px; text-align:right; white-space:nowrap;<?php echo $row['expend'] ? ' color:#c00;' : ' color:#1a7f37;'; ?>">
                                                <?php echo $row['expend'] ? '-' : '+'; ?> <?php echo cashMoney($row['sum']); ?> ₽
                                            </td>
                                            <td style="border:1px solid #ddd; padding:6px 8px; white-space:nowrap;"><?php echo $row['operator'] !== '' ? cashClean($row['operator']) : '—'; ?></td>
                                            <td style="border:1px solid #ddd; padding:6px 8px;"><?php echo $row['comment'] !== '' ? cashClean($row['comment']) : '—'; ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                                <tfoot>
                                    <tr style="background:#f8f8f8; font-weight:700;">
                                        <td colspan="4" style="border:1px solid #ddd; padding:8px; text-align:right;">Приход итого:</td>
                                        <td style="border:1px solid #ddd; padding:8px; text-align:right; white-space:nowrap; color:#1a7f37;"><?php echo cashMoney($income_sum); ?> ₽</td>
                                        <td colspan="2" style="border:1px solid #ddd; padding:8px;"></td>
                                    </tr>
                                    <tr style="background:#f8f8f8; font-weight:700;">
                                        <td colspan="4" style="border:1px solid #ddd; padding:8px; text-align:right;">Расход итого:</td>
                                        <td style="border:1px solid #ddd; padding:8px; text-align:right; white-space:nowrap; color:#c00;"><?php echo cashMoney($expense_sum); ?> ₽</td>
                                        <td colspan="2" style="border:1px solid #ddd; padding:8px;"></td>
                                    </tr>
                                    <tr style="background:#f0f0f0; font-weight:700;">
                                        <td colspan="4" style="border:1px solid #ddd; padding:8px; text-align:right;">
                                            Сальдо по <?php echo (int)$found_count; ?> операциям:
                                        </td>
                                        <td style="border:1px solid #ddd; padding:8px; text-align:right; white-space:nowrap; font-size:1.15em;<?php echo $balance_sum < 0 ? ' color:#c00;' : ''; ?>"><?php echo cashMoney($balance_sum); ?> ₽</td>
                                        <td colspan="2" style="border:1px solid #ddd; padding:8px;"></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <?php if ($unknown_types > 0) { ?>
                            <div class="uk-alert-warning uk-margin-small-top" uk-alert>
                                <p class="uk-margin-remove">
                                    Операций с неопознанным типом: <strong><?php echo (int)$unknown_types; ?></strong> — они показаны в таблице, но в итоги прихода и расхода не вошли.
                                </p>
                            </div>
                        <?php } ?>

                    <?php } elseif (!$is_search) { ?>
                        <div class="order-cart-empty uk-text-center">
                            <?php if ($date_error !== '') { ?>
                                Исправьте период — и нажмите «Сформировать отчёт»
                            <?php } else { ?>
                                Укажите период дат, чтобы сформировать отчёт
                            <?php } ?>
                        </div>
                    <?php } else { ?>
                        <div class="order-cart-empty uk-text-center">
                            По заданным условиям операций не найдено
                        </div>
                    <?php } ?>
                </div>
                <!--РЕЗУЛЬТАТЫ-->

                <div class="uk-margin-small-top uk-flex uk-flex-column">
                    <?php if ($is_search && count($rows)) { ?>
                        <a class="uk-margin-small-top uk-button uk-button-default" href="/otchet-po-kassam-pechat/?<?php echo cashClean($_SERVER['QUERY_STRING'] ?? ''); ?>">Скачать отчёт в CSV</a>
                    <?php } ?>
                    <a class="uk-margin-small-top uk-button uk-button-default" href="/">Перейти на главную</a>
                </div>

            </div>
        </div>

    </div>
</div>

<?php
}
?>