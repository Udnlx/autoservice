<?php namespace ProcessWire;

if(isset($_SESSION['operator'])){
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
        <h1 class="uk-heading-hero uk-text-center">Касса</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title">Доступ запрещен или сессия потеряна, перезайти</h3>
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

    $cash = [
        'id'      => $page->id,
        'title'   => $page->title,
        'remains' => $page->getUnformatted('cash_remains')
    ];

    if ($cash['remains'] === null || $cash['remains'] === '') {
        $cash['remains'] = 0;
    }

    $cash_remains_text = cashMoney($cash['remains']);

    // --- Журнал последних 50 операций по этой кассе ---
    $cash_operations = $pages->find("parent={$page->id}, template=repcash_cashoperation, sort=-created, limit=50");

    // --- Типы расхода из справочника PW ---
    $expense_options = $pages->find("template=expense, sort=sort, limit=100");

    // По умолчанию выбран «Общий», если он есть; иначе первый в списке
    $expense_default_id = 0;
    foreach ($expense_options as $expRef) {
        if (mb_strtolower(trim((string)$expRef->title), 'UTF-8') === 'общий') {
            $expense_default_id = (int)$expRef->id;
            break;
        }
    }
    if (!$expense_default_id && count($expense_options)) {
        $expense_default_id = (int)$expense_options->first()->id;
    }
?>

<div id="content">
    <h1 class="uk-margin-remove uk-heading-hero uk-text-center"><?php echo cashClean($cash['title']); ?></h1>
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
                        <div class="order-view-number"><?php echo cashClean($cash['title']); ?></div>
                        <div class="order-view-subtitle">Касса ID <?php echo (int)$cash['id']; ?></div>
                    </div>

                    <div class="part-badges">
                        <div class="order-status-badge" title="Текущий остаток в кассе">
                            <?php echo cashClean($cash_remains_text); ?> ₽
                        </div>
                    </div>
                </div>

                <?php if ($input->get('coming') !== null && (float)str_replace(',', '.', $input->get('coming')) > 0) { ?>
                    <div class="uk-alert-success uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">
                            Приход в кассу: <strong><?php echo cashClean(cashMoney(str_replace(',', '.', $input->get('coming')))); ?> ₽</strong>
                            <?php if ($input->get('coming_note')): ?>
                                — <?php echo cashClean($input->get('coming_note')); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                <?php } ?>

                <?php if ($input->get('expend') !== null && (float)str_replace(',', '.', $input->get('expend')) > 0) { ?>
                    <div class="uk-alert-success uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">
                            Расход из кассы: <strong><?php echo cashClean(cashMoney(str_replace(',', '.', $input->get('expend')))); ?> ₽</strong>
                            <?php if ($input->get('expend_note')): ?>
                                — <?php echo cashClean($input->get('expend_note')); ?>
                            <?php endif; ?>
                        </p>
                    </div>
                <?php } elseif ($input->get->int('expend_error') === 1) { ?>
                    <div class="uk-alert-danger uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">
                            Недостаточно средств в кассе — нужно
                            <strong><?php echo cashClean(cashMoney(str_replace(',', '.', (string)$input->get('expend_need')))); ?> ₽</strong>,
                            в кассе <strong><?php echo cashClean(cashMoney(str_replace(',', '.', (string)$input->get('expend_have')))); ?> ₽</strong>
                        </p>
                    </div>
                <?php } elseif ($input->get('saved') !== null && $input->get->int('saved') === 0) { ?>
                    <div class="uk-alert-danger uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">Операция не выполнена — проверьте сумму и повторите</p>
                    </div>
                <?php } ?>

                <!--БЛОК ПРОСМОТРА-->
                <div id="cash_view_block">
                    <div class="order-view-grid uk-margin-small-top">
                        <div class="order-info-box">
                            <div class="order-info-label">Название кассы</div>
                            <div class="order-info-value"><?php echo cashClean($cash['title']); ?></div>
                        </div>

                        <div class="order-info-box">
                            <div class="order-info-label">Текущий остаток</div>
                            <div class="order-info-value"><?php echo cashClean($cash_remains_text); ?> ₽</div>
                        </div>
                    </div>

                    <div class="uk-margin-small-top uk-flex uk-flex-column">
                        <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="cash_coming_btn">
                            Приход в кассу
                        </button>
                        <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="cash_expend_btn">
                            Расход из кассы
                        </button>
                        <a class="uk-margin-small-top uk-button uk-button-default" href="/kassa/">Все кассы</a>
                    </div>

                    <!--ЖУРНАЛ ОПЕРАЦИЙ-->
                    <div class="cash-journal">
                        <div class="cash-journal-head">
                            <div class="cash-journal-title">Журнал операций</div>
                            <div class="cash-journal-count">
                                <?php echo count($cash_operations); ?>
                                <?php if (count($cash_operations) >= 50) { ?>последних<?php } ?>
                            </div>
                        </div>

                        <?php if (!count($cash_operations)) { ?>
                            <div class="cash-journal-empty">Операций по этой кассе ещё не было</div>
                        <?php } else { ?>
                            <div class="cash-journal-list">
                                <?php foreach ($cash_operations as $op) {

                                    $op_type    = (string)$op->type_operation;
                                    $op_is_in   = ($op_type === 'Приход');
                                    $op_sum     = cashMoney($op->getUnformatted('sum'));
                                    $op_date_ts = (int)$op->getUnformatted('date');
                                    $op_date    = $op_date_ts > 0 ? date('d-m-Y', $op_date_ts) : date('d-m-Y', (int)$op->created);
                                    $op_comment = trim((string)$op->comment);
                                    $op_operator = trim((string)$op->operator);

                                    // Тип расхода (PageReference) — только у расходов
                                    $op_expense = '';
                                    $op_expense_val = $op->expense;
                                    if (is_object($op_expense_val) && !empty($op_expense_val->id)) {
                                        $op_expense = trim((string)$op_expense_val->title);
                                    } elseif (is_string($op_expense_val)) {
                                        $op_expense = trim($op_expense_val);
                                    }
                                ?>
                                    <div class="cash-op<?php echo $op_is_in ? ' cash-op-in' : ' cash-op-out'; ?>">
                                        <div class="cash-op-badge"><?php echo cashClean($op_type !== '' ? $op_type : '—'); ?></div>
                                        <div class="cash-op-sum"><?php echo $op_is_in ? '+' : '−'; ?><?php echo cashClean($op_sum); ?> ₽</div>
                                        <div class="cash-op-date"><?php echo cashClean($op_date); ?></div>
                                        <?php if ($op_expense !== '') { ?>
                                            <div class="cash-op-expense" title="Тип расхода"><?php echo cashClean($op_expense); ?></div>
                                        <?php } ?>
                                        <div class="cash-op-comment" title="<?php echo cashClean($op_comment); ?>">
                                            <?php echo $op_comment !== '' ? cashClean($op_comment) : '—'; ?>
                                        </div>
                                        <div class="cash-op-operator"><?php echo $op_operator !== '' ? cashClean($op_operator) : '—'; ?></div>
                                    </div>
                                <?php } ?>
                            </div>
                        <?php } ?>
                    </div>
                    <!--ЖУРНАЛ ОПЕРАЦИЙ-->

                </div>
                <!--БЛОК ПРОСМОТРА-->

                <!--БЛОК ПРИХОДА (скрыт по умолчанию)-->
                <form id="cash_coming_form" class="uk-flex uk-flex-column" action="/kassa-prikhod/" method="post" hidden>
                    <input type="hidden" name="cash_id" value="<?php echo (int)$cash['id']; ?>">

                    <div class="uk-margin-small-top">
                        <label for="coming_sum">Сумма прихода (₽)</label>
                        <input class="uk-input" id="coming_sum" type="number" name="coming_sum" min="0.01" step="0.01" placeholder="Например: 1500.00" autocomplete="off" required>
                        <div style="margin-top: 4px; font-size: 0.85em; color: #999;">
                            В кассе сейчас: <?php echo cashClean($cash_remains_text); ?> ₽
                        </div>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="coming_note">Примечание</label>
                        <input class="uk-input" id="coming_note" type="text" name="coming_note" placeholder="Например: Оплата по заказ-наряду №125" autocomplete="off">
                    </div>

                    <div class="uk-margin-small-top uk-flex uk-flex-column">
                        <button type="submit" class="uk-margin-small-top uk-button uk-button-default" name="save_coming" value="1">
                            Внести в кассу
                        </button>
                        <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="cancel_coming_btn">
                            Отмена
                        </button>
                    </div>
                </form>
                <!--БЛОК ПРИХОДА-->

                <!--БЛОК РАСХОДА (скрыт по умолчанию)-->
                <form id="cash_expend_form" class="uk-flex uk-flex-column" action="/kassa-raskhod/" method="post" hidden>
                    <input type="hidden" name="cash_id" value="<?php echo (int)$cash['id']; ?>">

                    <div class="uk-margin-small-top">
                        <label for="expend_sum">Сумма расхода (₽)</label>
                        <input class="uk-input" id="expend_sum" type="number" name="expend_sum" min="0.01" step="0.01" placeholder="Например: 500.00" autocomplete="off" required>
                        <div style="margin-top: 4px; font-size: 0.85em; color: #999;">
                            В кассе сейчас: <?php echo cashClean($cash_remains_text); ?> ₽
                        </div>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="expense">Тип расхода</label>
                        <?php if (count($expense_options)) { ?>
                            <select class="uk-select" id="expense" name="expense" required>
                                <?php foreach ($expense_options as $expRef) { ?>
                                    <option value="<?php echo (int)$expRef->id; ?>" <?php echo ((int)$expRef->id === $expense_default_id) ? 'selected' : ''; ?>>
                                        <?php echo cashClean($expRef->title); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        <?php } else { ?>
                            <select class="uk-select" id="expense" name="expense" disabled>
                                <option value="">Справочник типов расхода пуст</option>
                            </select>
                            <div style="margin-top: 4px; font-size: 0.85em; color: #f0506e;">
                                Добавьте типы расхода в разделе «Тип расхода»
                            </div>
                        <?php } ?>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="expend_note">Примечание</label>
                        <input class="uk-input" id="expend_note" type="text" name="expend_note" placeholder="Например: Закупка расходников" autocomplete="off">
                    </div>

                    <div class="uk-margin-small-top uk-flex uk-flex-column">
                        <button type="submit" class="uk-margin-small-top uk-button uk-button-default" name="save_expend" value="1">
                            Выдать из кассы
                        </button>
                        <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="cancel_expend_btn">
                            Отмена
                        </button>
                    </div>
                </form>
                <!--БЛОК РАСХОДА-->

            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    var viewBlock = document.getElementById('cash_view_block');

    var comingForm   = document.getElementById('cash_coming_form');
    var comingBtn    = document.getElementById('cash_coming_btn');
    var cancelComing = document.getElementById('cancel_coming_btn');

    var expendForm   = document.getElementById('cash_expend_form');
    var expendBtn    = document.getElementById('cash_expend_btn');
    var cancelExpend = document.getElementById('cancel_expend_btn');

    if (comingBtn) {
        comingBtn.addEventListener('click', function () {
            viewBlock.hidden  = true;
            expendForm.hidden = true;
            comingForm.hidden = false;
            comingForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    if (cancelComing) {
        cancelComing.addEventListener('click', function () {
            comingForm.hidden = true;
            viewBlock.hidden  = false;
            viewBlock.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    if (expendBtn) {
        expendBtn.addEventListener('click', function () {
            viewBlock.hidden  = true;
            comingForm.hidden = true;
            expendForm.hidden = false;
            expendForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    if (cancelExpend) {
        cancelExpend.addEventListener('click', function () {
            expendForm.hidden = true;
            viewBlock.hidden  = false;
            viewBlock.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }
});
</script>

<?php
}
?>