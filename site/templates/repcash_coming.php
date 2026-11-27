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
        <h1 class="uk-heading-hero uk-text-center">Приход в кассу</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title uk-text-center">Доступ запрещен или сессия потеряна, перезайти</h3>
            <a class="uk-margin-small uk-button uk-button-default" href="/login/">Перезайти</a>
        </div>
    </div>
<?php
} else {

    $cash_id     = !empty($_POST['cash_id'])      ? (int)$_POST['cash_id']        : 0;
    $coming_sum  = !empty($_POST['coming_sum'])   ? (float)str_replace(',', '.', $_POST['coming_sum']) : 0;
    $coming_note = !empty($_POST['coming_note'])  ? trim($_POST['coming_note'])   : '';

    $coming_sum = round($coming_sum, 2);

    $success  = false;
    $cash_url = '/kassa/';

    if ($cash_id > 0 && $coming_sum > 0) {

        $cashPage = $pages->get("id=$cash_id, template=repcash_cash");

        if ($cashPage->id) {

            $cash_url = $cashPage->url;

            $remains_now = (float)$cashPage->getUnformatted('cash_remains');
            $remains_new = round($remains_now + $coming_sum, 2);

            $cashPage->of(false);
            $cashPage->cash_remains = $remains_new;
            $cashPage->save('cash_remains');

            // --- Запись операции в журнал кассы ---
            $op_date  = strtotime(date('Y-m-d'));
            $op_name  = 'prihod-' . time() . '-' . mt_rand(100, 999);
            $op_title = 'Приход ' . number_format($coming_sum, 2, ',', ' ') . ' ₽ — ' . date('d-m-Y');

            $pages->add('repcash_cashoperation', $cash_id, $op_name, [
                'title'          => $op_title,
                'cash_id'        => $cash_id,
                'sum'            => $coming_sum,
                'type_operation' => 'Приход',
                'operator'       => $operator,
                'comment'        => $coming_note,
                'date'           => $op_date,
            ]);

            $success = true;
        }
    }

    if ($success) {
        $redirect = $cash_url . '?coming=' . $coming_sum;
        if ($coming_note !== '') {
            $redirect .= '&coming_note=' . urlencode($coming_note);
        }
        $session->redirect($redirect);
    } else {
        $session->redirect($cash_url . '?saved=0');
    }
}
?>