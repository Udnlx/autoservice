<?php namespace ProcessWire;

if (isset($_SESSION['operator'])) {
    $operator = $_SESSION['operator'];
} else {
    $operator = 'no_operator';
}

$access = '';
if(isset($_SESSION['access'])){
    $access = $_SESSION['access'];
}

include 'repcash_access.php';

if ($operator == 'no_operator' || $page_access == false) {
?>
    <div id="content" style="max-width: 700px;">
        <h1 class="uk-heading-hero uk-text-center">Расход из кассы</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title uk-text-center">Доступ запрещен или сессия потеряна, перезайти</h3>
            <a class="uk-margin-small uk-button uk-button-default" href="/login/">Перезайти</a>
        </div>
    </div>
<?php
} else {

    $cash_id     = !empty($_POST['cash_id'])     ? (int)$_POST['cash_id']        : 0;
    $expend_sum  = !empty($_POST['expend_sum'])  ? (float)str_replace(',', '.', $_POST['expend_sum']) : 0;
    $expense_id  = !empty($_POST['expense'])     ? (int)$_POST['expense']        : 0;
    $expend_note = !empty($_POST['expend_note']) ? trim($_POST['expend_note'])   : '';

    $expend_sum = round($expend_sum, 2);

    // Тип расхода: принимаем только существующую страницу шаблона expense.
    // Селект легко подменить через инспектор — мусор отбрасываем.
    if ($expense_id > 0) {
        $expensePage = $pages->get("id=$expense_id, template=expense");
        if (!$expensePage->id) {
            $expense_id = 0;
        }
    }

    $success     = false;
    $cash_error  = false;
    $remains_now = 0;
    $cash_url    = '/kassa/';

    if ($cash_id > 0 && $expend_sum > 0) {

        $cashPage = $pages->get("id=$cash_id, template=repcash_cash");

        if ($cashPage->id) {

            $cash_url    = $cashPage->url;
            $remains_now = round((float)$cashPage->getUnformatted('cash_remains'), 2);

            if ($remains_now < $expend_sum) {
                // Не хватает средств — отказ с данными для алерта
                $cash_error = true;
            } else {

                $remains_new = round($remains_now - $expend_sum, 2);

                $cashPage->of(false);
                $cashPage->cash_remains = $remains_new;
                $cashPage->save('cash_remains');

                // --- Запись операции в журнал кассы ---
                $op_date  = strtotime(date('Y-m-d'));
                $op_name  = 'rashod-' . time() . '-' . mt_rand(100, 999);
                $op_title = 'Расход ' . number_format($expend_sum, 2, ',', ' ') . ' ₽ — ' . date('d-m-Y');

                $op_values = [
                    'title'          => $op_title,
                    'cash_id'        => $cash_id,
                    'sum'            => $expend_sum,
                    'type_operation' => 'Расход',
                    'operator'       => $operator,
                    'comment'        => $expend_note,
                    'date'           => $op_date,
                ];

                if ($expense_id > 0) {
                    $op_values['expense'] = $expense_id;
                }

                $pages->add('repcash_cashoperation', $cash_id, $op_name, $op_values);

                $success = true;
            }
        }
    }

    if ($success) {
        $redirect = $cash_url . '?expend=' . $expend_sum;
        if ($expend_note !== '') {
            $redirect .= '&expend_note=' . urlencode($expend_note);
        }
        $session->redirect($redirect);

    } elseif ($cash_error) {
        $redirect = $cash_url
            . '?expend_error=1'
            . '&expend_need=' . $expend_sum
            . '&expend_have=' . $remains_now;
        $session->redirect($redirect);

    } else {
        $session->redirect($cash_url . '?saved=0');
    }
}
?>