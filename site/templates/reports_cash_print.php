<?php namespace ProcessWire;

if (isset($_SESSION['operator'])) {
    $operator = $_SESSION['operator'];
} else {
    $operator = 'no_operator';
}

if ($operator == 'no_operator') {
    $session->redirect('/login/');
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

// Число для CSV: всегда два знака после точки, без разделителя тысяч.
// number_format не зависит от локали сервера — точка будет всегда.
if (!function_exists('cashNum')) {
    function cashNum($value) {
        return number_format((float)$value, 2, '.', '');
    }
}

// --- СПРАВОЧНИК КАСС (порядок как в дереве PW) ---
$cash_list    = [];
$cash_remains = [];

foreach ($pages->find("template=repcash_cash, sort=sort") as $cashPage) {
    $cashId = (int)$cashPage->id;
    $cash_list[$cashId]    = trim((string)$cashPage->title);
    $cash_remains[$cashId] = (float)$cashPage->getUnformatted('cash_remains');
}

// --- СПРАВОЧНИК ОПЕРАТОРОВ ---
$operators_list = [];
foreach ($pages->find("template=users_system_item, sort=title") as $opPage) {
    $opTitle = trim((string)$opPage->title);
    if ($opTitle !== '') {
        $operators_list[$opTitle] = $opTitle;
    }
}

// --- ВХОДНЫЕ ПАРАМЕТРЫ (те же, что на экранной странице) ---
$search_date_from = trim($input->get->text('search_date_from'));
$search_date_to   = trim($input->get->text('search_date_to'));

$search_cash = (int)$input->get->int('search_cash');
if ($search_cash > 0 && !isset($cash_list[$search_cash])) {
    $search_cash = 0;
}

$search_operator = trim($input->get->text('search_operator'));
if ($search_operator !== '' && !isset($operators_list[$search_operator])) {
    $search_operator = '';
}

// --- ПЕРИОД ---
$date_from_ts = cashParseTs($search_date_from);
$date_to_ts   = cashParseTs($search_date_to);

// Без корректного периода выгружать нечего — возвращаем на страницу отчёта
if ($date_from_ts === null || $date_to_ts === null || $date_from_ts > $date_to_ts) {
    $session->redirect('/otchet-po-kassam/');
}

// «по» включается целиком
$date_to_ts = strtotime('tomorrow', $date_to_ts) - 1;

// --- ВЫБОРКА ---
$selector = "template=repcash_cashoperation, include=all";

if ($search_cash > 0) {
    $selector .= ", cash_id=$search_cash";
}

$found = $pages->find($selector);

$rows          = [];
$unknown_types = 0;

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

// --- ИТОГИ ---
$income_sum  = 0;
$expense_sum = 0;

foreach ($rows as $row) {
    if ($row['income']) {
        $income_sum += $row['sum'];
    } elseif ($row['expend']) {
        $expense_sum += $row['sum'];
    }
}

$balance_sum = $income_sum - $expense_sum;

// --- ОТДАЧА CSV ---
$filename = 'otchet-kassy-'
          . date('d-m-Y', $date_from_ts) . '_'
          . date('d-m-Y', $date_to_ts) . '.csv';

// Чистим буфер: любой лишний байт до заголовков ломает файл
while (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');

// BOM — без него русский Excel покажет кириллицу кракозябрами
fwrite($out, "\xEF\xBB\xBF");

// --- ШАПКА ПАРАМЕТРОВ ---
fputcsv($out, ['Отчёт по кассам'], ';');
fputcsv($out, ['Период', date('d-m-Y', $date_from_ts) . ' — ' . date('d-m-Y', $date_to_ts)], ';');

if ($search_cash > 0) {
    fputcsv($out, ['Касса', $cash_list[$search_cash]], ';');
}
if ($search_operator !== '') {
    fputcsv($out, ['Оператор', $search_operator], ';');
}
if ($search_cash > 0 && isset($cash_remains[$search_cash])) {
    fputcsv($out, ['Остаток в кассе сейчас', cashNum($cash_remains[$search_cash])], ';');
}

fputcsv($out, ['Найдено операций', count($rows)], ';');

if ($unknown_types > 0) {
    fputcsv($out, ['Операций с неопознанным типом', $unknown_types, '— в итоги прихода и расхода не вошли'], ';');
}

fputcsv($out, ['Сформирован', date('d-m-Y H:i') . ', оператор ' . $operator], ';');
fputcsv($out, [], ';');

// --- ЗАГОЛОВКИ ТАБЛИЦЫ ---
fputcsv($out, [
    '№',
    'Дата',
    'Касса',
    'Операция',
    'Сумма',
    'Оператор',
    'Комментарий'
], ';');

// --- СТРОКИ ---
$n = 0;
foreach ($rows as $row) {
    $n++;

    if ($row['income']) {
        $type_out = 'Приход';
    } elseif ($row['expend']) {
        $type_out = 'Расход';
    } else {
        $type_out = $row['type_raw'] !== '' ? $row['type_raw'] : '—';
    }

    // Расход — с минусом, приход — с плюсом.
    // Неопознанный тип отдаём как есть, в положительном виде.
    $sum_out = cashNum($row['sum']);
    if ($row['expend']) {
        $sum_out = '-' . $sum_out;
    }

    fputcsv($out, [
        $n,
        date('d-m-Y', $row['ts']),
        $cash_list[$row['cash_id']],
        $type_out,
        $sum_out,
        $row['operator'] !== '' ? $row['operator'] : '—',
        $row['comment'] !== '' ? $row['comment'] : '—'
    ], ';');
}

// --- ИТОГО ---
fputcsv($out, [], ';');

fputcsv($out, [
    '',
    '',
    '',
    'Приход итого',
    cashNum($income_sum),
    '',
    ''
], ';');

fputcsv($out, [
    '',
    '',
    '',
    'Расход итого',
    cashNum($expense_sum),
    '',
    ''
], ';');

fputcsv($out, [
    '',
    '',
    '',
    'Сальдо по ' . count($rows) . ' операциям',
    cashNum($balance_sum),
    '',
    ''
], ';');

fclose($out);
exit;