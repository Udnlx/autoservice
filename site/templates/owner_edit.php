<?php namespace ProcessWire;

if (isset($_SESSION['operator'])) {
    $operator = $_SESSION['operator'];
} else {
    $operator = 'no_operator';
}

if ($operator == 'no_operator') {
?>
    <div id="content" style="max-width: 700px;">
        <h1 class="uk-heading-hero uk-text-center">Изменение клиента</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title uk-text-center">Нет прав на эту страницу, потеряна сессия или точка, перезайти</h3>
            <a class="uk-margin-small uk-button uk-button-default" href="/login/">Перезайти</a>
        </div>
    </div>
<?php
} else {

    $owner_id = !empty($_POST['owner_id']) ? (int)$_POST['owner_id'] : 0;

    // Заявка, с которой пришли (если пришли) — чтобы вернуть оператора обратно
    $from_order = !empty($_POST['from_order']) ? (int)$_POST['from_order'] : 0;

    $owner_title   = !empty($_POST['owner_title'])   ? trim($_POST['owner_title'])   : '';
    $owner_phone   = !empty($_POST['owner_phone'])   ? trim($_POST['owner_phone'])   : '';
    $owner_email   = !empty($_POST['owner_email'])   ? trim($_POST['owner_email'])   : '';
    $owner_type    = !empty($_POST['owner_type'])    ? trim($_POST['owner_type'])    : 'Физлицо';
    $owner_address = !empty($_POST['owner_address']) ? trim($_POST['owner_address']) : '';
    $owner_company = !empty($_POST['owner_company']) ? trim($_POST['owner_company']) : '';
    $owner_inn     = !empty($_POST['owner_inn'])     ? trim($_POST['owner_inn'])     : '';
    $owner_notes   = !empty($_POST['owner_notes'])   ? trim($_POST['owner_notes'])   : '';

    // Банковские реквизиты
    $owner_ogrn     = !empty($_POST['owner_ogrn'])     ? trim($_POST['owner_ogrn'])     : '';
    $owner_schet    = !empty($_POST['owner_schet'])    ? trim($_POST['owner_schet'])    : '';
    $owner_korschet = !empty($_POST['owner_korschet']) ? trim($_POST['owner_korschet']) : '';
    $owner_bank     = !empty($_POST['owner_bank'])     ? trim($_POST['owner_bank'])     : '';
    $owner_bikbank  = !empty($_POST['owner_bikbank'])  ? trim($_POST['owner_bikbank'])  : '';

    $success = false;

    if ($owner_id && $owner_title && $owner_phone) {

        $ownerPage = $pages->get("id=$owner_id, template=owner");

        if ($ownerPage->id) {

            $ownerPage->of(false);
            $ownerPage->title         = $owner_title;
            $ownerPage->phone         = $owner_phone;
            $ownerPage->email         = $owner_email;
            $ownerPage->owner_type    = $owner_type;
            $ownerPage->owner_address = $owner_address;
            $ownerPage->owner_company = $owner_company;
            $ownerPage->owner_inn     = $owner_inn;
            $ownerPage->owner_notes   = $owner_notes;

            $ownerPage->owner_ogrn     = $owner_ogrn;
            $ownerPage->owner_schet    = $owner_schet;
            $ownerPage->owner_korschet = $owner_korschet;
            $ownerPage->owner_bank     = $owner_bank;
            $ownerPage->owner_bikbank  = $owner_bikbank;

            $ownerPage->save();

            $success = true;
        }
    }

    // Сохраняем контекст возврата в адресе, иначе кнопка «Вернуться к заявке» пропадёт
    $from_suffix = $from_order > 0 ? '&from_order=' . $from_order : '';

    if ($success) {
        $session->redirect('/klient-prosmotr/?idowner=' . $owner_id . '&saved=1' . $from_suffix);
    } else {
        $session->redirect('/klient-prosmotr/?idowner=' . $owner_id . '&saved=0' . $from_suffix);
    }
}
?>