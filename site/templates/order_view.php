<?php namespace ProcessWire;

$today = date("d-m-Y");

if(isset($_SESSION['operator'])){
    $operator = $_SESSION['operator'];
} else {
    $operator = 'no_operator';
}

if ($operator == 'no_operator') {
?>
    <div id="content" style="max-width: 700px;">
        <h1 class="uk-heading-hero uk-text-center">Заказ-наряд</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title uk-text-center">Нет прав на эту страницу, потеряна сессия или точка, перезайти</h3>
            <a class="uk-margin-small uk-button uk-button-default" href="/login/">Перезайти</a>
        </div>
    </div>
<?php    
} else {

    $order_id = $input->get->int('idorder');

    if (!$order_id) {
        echo '<div id="content" style="max-width: 700px;">
            <h1 class="uk-heading-hero uk-text-center">Заказ-наряд</h1>
            <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
                <h3 class="uk-card-title uk-text-center">Не передан ID заказа</h3>
                <a class="uk-margin-small uk-button uk-button-default" href="/">На главную</a>
            </div>
        </div>';
        return;
    }

    $orderPage = $pages->get("id=$order_id, template=order_item");

    if (!$orderPage->id) {
        echo '<div id="content" style="max-width: 700px;">
            <h1 class="uk-heading-hero uk-text-center">Заказ-наряд</h1>
            <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
                <h3 class="uk-card-title uk-text-center">Заказ не найден</h3>
                <a class="uk-margin-small uk-button uk-button-default" href="/">На главную</a>
            </div>
        </div>';
        return;
    }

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

    // Все мастера для селекта в строке работы
    $all_masters = $pages->find("parent.name=mastera, template=master, sort=title");
    $masters_json = [];
    $valid_master_ids = [];
    foreach ($all_masters as $m) {
        $masters_json[] = ['id' => (int)$m->id, 'title' => $m->title];
        $valid_master_ids[(int)$m->id] = true;
    }
    $masters_json_encoded = json_encode($masters_json, JSON_UNESCAPED_UNICODE);

    $works = [];
    if (count($orderPage->works)) {
        foreach ($orderPage->works as $item) {
            $row_master = (int)$item->id_master;

            // Мастера удалили из справочника — показываем «не выбран»,
            // иначе селект молча встанет на первый пункт, а ID останется висеть
            if ($row_master > 0 && !isset($valid_master_ids[$row_master])) {
                $row_master = 0;
            }

            $works[] = [
                'name'   => $item->work,
                'price'  => $item->price,
                'qty'    => max(1, (int)$item->qty),   // старые заявки без qty → 1
                'master' => $row_master
            ];
        }
    }

    $parts = [];
    if (count($orderPage->autoparts)) {
        foreach ($orderPage->autoparts as $item) {
            $parts[] = [
                'name'    => $item->autopart,
                'price'   => $item->price,
                'part_id' => (int)$item->part_id,
                'qty'     => max(1, (int)$item->qty),  // старые заявки без qty → 1
                'print'   => ((int)$item->on_print === 1)
            ];
        }
    }

    $order = [
        'id' => $orderPage->id,
        'date' => $orderPage->date_order,
        'worker' => $orderPage->operator,
        'client' => $orderPage->client,   // объект страницы owner (или NullPage)
        'car' => $orderPage->auto,
        'status' => $orderPage->status_order,
        'payment_type' => $orderPage->payment_type,
        'num_turbo' => $orderPage->num_turbo,
        'works_price' => $orderPage->cost_works,
        'parts_price' => $orderPage->cost_autoparts,
        'total_price' => $orderPage->cost_total,
        'works' => $works,
        'parts' => $parts,
        'warranty' => $orderPage->warranty,
        'comment' => $orderPage->comment,
        'recomend' => $orderPage->recomend
    ];

    // $order = [
    //     'id' => $order_id,
    //     'date' => $today,
    //     'worker' => $operator,
    //     'client' => 'Клиент 1',
    //     'car' => 'Авто 1',
    //     'status' => 'Новая',
    //     'payment_type' => 'Наличный расчет',
    //     'works_price' => 2500,
    //     'parts_price' => 4400,
    //     'total_price' => 6900,
    //     'works' => [
    //         [
    //             'name' => 'Замена масла',
    //             'price' => 1500
    //         ],
    //         [
    //             'name' => 'Диагностика',
    //             'price' => 1000
    //         ]
    //     ],
    //     'parts' => [
    //         [
    //             'name' => 'Масляный фильтр',
    //             'price' => 900
    //         ],
    //         [
    //             'name' => 'Масло 5W-40',
    //             'price' => 3500
    //         ]
    //     ]
    // ];

    // Все работы для списка
    $all_works = $pages->find("parent.name=raboty, template=work_item, sort=title");

    // Все запчасти для списка
    $all_parts = $pages->find("parent.name=zapchasti, template=part, sort=title");

    // Сообщение о нехватке запчастей (приходит из order_edit.php через сессию)
    $stock_notice = $session->get('order_stock_errors');
    $session->remove('order_stock_errors');

    $has_stock_errors = false;
    $stock_error_items = [];

    if ($stock_notice && (int)($stock_notice['order_id'] ?? 0) === (int)$order['id']) {
        $has_stock_errors = true;
        $stock_error_items = $stock_notice['items'] ?? [];
    }

    // Флаги из адресной строки
    $was_cancelled = ($input->get->int('cancelled') === 1);
    $was_blocked   = ($input->get->int('blocked') === 1);

?>

<div id="content">
    <h1 class="uk-margin-remove uk-heading-hero uk-text-center"><?php echo $orderPage->title ?></h1>
    <div>

        <div class="pagemenu uk-width-1-1 uk-flex">
            <a class="menu-link" href="/">На главную</a>
            <a class="menu-link" href="/zakaz-dvizhenie/">Движение</a>
        </div>

        <div>
            <div class="uk-card uk-card-default uk-card-body uk-flex uk-flex-column">

                <div class="order-view-top">
                    <div>
                        <div class="order-view-number"><?php echo $orderPage->title ?></div>
                        <div class="order-view-subtitle">Карточка зарегистрированной заявки ID <?php echo orderClean($order['id']); ?></div>
                    </div>

                    <div class="order-status-badge <?php echo orderStatusClass($order['status']); ?>">
                        <?php echo orderClean($order['status']); ?>
                    </div>
                </div>

                <?php if ($has_stock_errors) { ?>
                    <div class="uk-alert-danger uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove"><strong>Изменения не сохранены — на складе не хватает запчастей</strong></p>
                        <ul class="uk-list uk-list-divider uk-margin-small-top uk-margin-remove-bottom">
                            <?php foreach ($stock_error_items as $err) { ?>
                                <li>
                                    <strong><?php echo orderClean($err['name']); ?></strong> —
                                    нужно добавить <?php echo (int)$err['need']; ?> шт,
                                    на складе <?php echo (int)$err['have']; ?> шт
                                </li>
                            <?php } ?>
                        </ul>
                    </div>
                <?php } elseif ($was_blocked) { ?>
                    <div class="uk-alert-danger uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">Заявка «<?php echo orderClean($order['status']); ?>» — изменение невозможно</p>
                    </div>
                <?php } elseif ($was_cancelled) { ?>
                    <div class="uk-alert-success uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">Заявка отменена. Запчасти возвращены на склад</p>
                    </div>
                <?php } elseif ($input->get->int('saved') === 1) { ?>
                    <div class="uk-alert-success uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">Изменения сохранены</p>
                    </div>
                <?php } elseif ($input->get('saved') !== null && $input->get->int('saved') === 0) { ?>
                    <div class="uk-alert-danger uk-margin-small-top" uk-alert>
                        <a class="uk-alert-close" uk-close></a>
                        <p class="uk-margin-remove">Не удалось сохранить изменения</p>
                    </div>
                <?php } ?>

                <form class="uk-flex uk-flex-column" id="order_view_form" action="/zakaz-redaktirovanie/" method="post">
                    <input type="hidden" name="order_id" value="<?php echo orderClean($order['id']); ?>">

                    <div class="order-view-grid uk-margin-small-top">
                        <div class="order-info-box">
                            <div class="order-info-label">Дата заказа</div>
                            <div class="order-info-value"><?php echo orderClean($order['date']); ?></div>
                        </div>

                        <div class="order-info-box">
                            <div class="order-info-label">Оператор</div>
                            <div class="order-info-value"><?php echo orderClean($order['worker']); ?></div>
                        </div>

                        <div class="order-info-box">
                            <div class="order-info-label">Клиент</div>
                            <div class="order-info-value"><?php
                                $clientPage = $order['client'];
                                if ($clientPage->id) {
                                    $fio   = orderClean($clientPage->title);
                                    $phone = orderClean($clientPage->phone);

                                    // ФИО и телефон — обычный текст, без ссылки
                                    echo '<div class="order-client-text">';
                                    echo    '<span class="order-client-fio">' . $fio . '</span>';
                                    if ($phone !== '') {
                                        echo ' <span class="order-client-sep">·</span> ';
                                        echo '<span class="order-client-phone">' . $phone . '</span>';
                                    }
                                    echo '</div>';

                                    // from_order — чтобы на странице клиента появилась кнопка возврата к заявке
                                    $url = '/klient-prosmotr/?idowner=' . (int)$clientPage->id
                                         . '&from_order=' . (int)$order['id'];

                                    echo '<div class="order-client-actions">';

                                    echo    '<a href="' . $url . '" class="client-action-btn" id="client_edit_btn" title="Исправить данные текущего клиента">';
                                    echo        '<span class="client-action-icon">✏️</span>';
                                    echo        '<span>Исправить данные</span>';
                                    echo    '</a>';

                                    echo    '<button type="button" class="client-action-btn" title="Заменить клиента">';
                                    echo        '<span class="client-action-icon">🔄</span>';
                                    echo        '<span>Заменить клиента</span>';
                                    echo    '</button>';

                                    echo '</div>';
                                } else {
                                    echo '—';
                                }
                            ?></div>
                        </div>

                        <div class="order-info-box">
                            <div class="order-info-label">Автомобиль</div>
                            <div class="order-info-value"><?php echo orderClean($order['car']); ?></div>
                        </div>

                        <div class="order-info-box">
                            <div class="order-info-label">Вид платежа</div>
                            <div class="order-info-value"><?php echo orderClean($order['payment_type']); ?></div>
                        </div>

                        <div class="order-info-box">
                            <div class="order-info-label">Текущий статус</div>
                            <div class="order-info-value"><?php echo orderClean($order['status']); ?></div>
                        </div>
                    </div>

                    <!--КОРЗИНА РАБОТ-->
                    <div class="uk-margin-small-top">
                        <label for="work_select">Работы</label>

                        <div class="uk-flex uk-flex-middle order-add-row" style="gap: 10px; flex-wrap: wrap;">
                            <div style="flex: 1; display: flex; flex-direction: column; gap: 6px;">
                                <select class="uk-select" id="work_type">
                                    <option value="" selected>— Все типы работ —</option>
                                    <option value="1">Антикор</option>
                                    <option value="2">Фильтры</option>
                                    <option value="3">Турбины</option>
                                </select>
                                
                                <input
                                    class="uk-input"
                                    id="work_filter"
                                    type="text"
                                    placeholder="Выберите работу..."
                                    autocomplete="off"
                                >

                                <select class="uk-select" id="work_select" style="display: none;">
                                    <option value="" disabled selected>Выберите работу</option>

                                    <?php foreach ($all_works as $workPage) { ?>
                                        <?php $workTypeValue = $workPage->getUnformatted('work_type'); ?>

                                        <option
                                            value="<?php echo htmlspecialchars($workPage->title, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-price="<?php echo (int)$workPage->work_price; ?>"
                                            data-work-type="<?php echo htmlspecialchars((string)$workTypeValue, ENT_QUOTES, 'UTF-8'); ?>"
                                        >
                                            <?php echo htmlspecialchars($workPage->title, ENT_QUOTES, 'UTF-8'); ?>
                                            — <?php echo (int)$workPage->work_price; ?> ₽
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>

                            <div class="part-add-actions">
                                <button type="button" class="uk-button uk-button-default" id="add_work">
                                    Добавить
                                </button>

                                <?php if (!in_array($order['status'], ['Отменена', 'Завершена'], true)) { ?>
                                    <a class="part-new-link" id="add_work_link"
                                       href="/raboty-spravochnik/?from_order=<?php echo (int)$order['id']; ?>">
                                        + Новая работа
                                    </a>
                                <?php } ?>
                            </div>
                        </div>
                    </div>

                    <div class="uk-margin-small-top">
                        <div class="order-cart-box works-cart-box">
                            <div class="order-cart-header">
                                <div class="order-cart-header-title">
                                    <span>🛠</span>
                                    <span>Корзина работ</span>
                                </div>

                                <span class="uk-badge order-cart-badge-work">Работы</span>
                            </div>

                            <div id="works_cart" class="order-cart-body">
                                <?php if (!empty($order['works'])) { ?>
                                    <?php foreach ($order['works'] as $work) { ?>
                                    <?php $work_item_id = time() . rand(1000, 9999); ?>
                                        <div class="order-cart-item uk-flex uk-flex-between uk-flex-middle" data-id="<?php echo $work_item_id; ?>">
                                            <div>
                                                <strong><?php echo orderClean($work['name']); ?></strong>
                                                <div class="order-cart-price">
                                                    <?php echo orderClean($work['price']); ?> ₽
                                                </div>
                                            </div>

                                            <button type="button" class="uk-button uk-button-danger uk-button-small remove-work" data-id="<?php echo $work_item_id; ?>" data-type="work">
                                            </button>

                                            <input type="hidden" name="works[]" value="<?php echo orderClean($work['name']); ?>">
                                            <input type="hidden" name="works_prices[]" value="<?php echo orderClean($work['price']); ?>">
                                            <input type="hidden" name="works_qty[]" value="<?php echo (int)$work['qty']; ?>">
                                            <input type="hidden" name="works_masters[]" value="<?php echo (int)$work['master']; ?>">
                                        </div>
                                    <?php } ?>
                                <?php } else { ?>
                                    <div id="works_empty" class="order-cart-empty">
                                        Работы пока не выбраны
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                    <!--КОРЗИНА РАБОТ-->

                    <!--КОРЗИНА ЗАПЧАСТЕЙ-->
                    <div class="uk-margin-small-top">
                        <label for="part_select">Запчасти</label>

                        <div class="uk-flex uk-flex-middle order-add-row" style="gap: 10px; flex-wrap: wrap;">
                            <div style="flex: 1; display: flex; flex-direction: column; gap: 6px;">
                                <input
                                    class="uk-input"
                                    id="part_filter"
                                    type="text"
                                    placeholder="Фильтр по названию запчасти..."
                                    autocomplete="off"
                                >
                                <select class="uk-select" id="part_select">
                                    <option value="" disabled selected>Выберите запчасть</option>
                                    <?php foreach ($all_parts as $partPage) { ?>
                                        <option
                                            value="<?php echo htmlspecialchars($partPage->title, ENT_QUOTES, 'UTF-8'); ?>"
                                            data-price="<?php echo (int)$partPage->part_price; ?>"
                                            data-id="<?php echo (int)$partPage->id; ?>"
                                            data-qty="<?php echo (int)$partPage->part_qty; ?>">
                                            <?php echo htmlspecialchars($partPage->title, ENT_QUOTES, 'UTF-8'); ?> — <?php echo (int)$partPage->part_price; ?> ₽ · остаток <?php echo (int)$partPage->part_qty; ?> шт
                                        </option>
                                    <?php } ?>
                                </select>
                            </div>
                            <div class="part-add-actions">
                                <button type="button" class="uk-button uk-button-default" id="add_part">
                                    Добавить
                                </button>

                                <?php if (!in_array($order['status'], ['Отменена', 'Завершена'], true)) { ?>
                                    <a class="part-new-link" id="add_part_link"
                                       href="/zapchasti-spravochnik/?from_order=<?php echo (int)$order['id']; ?>">
                                        + Новая запчасть
                                    </a>
                                <?php } ?>
                            </div>
                        </div>
                    </div>

                    <div class="uk-margin-small-top">
                        <div class="order-cart-box parts-cart-box">
                            <div class="order-cart-header">
                                <div class="order-cart-header-title">
                                    <span>⚙️</span>
                                    <span>Корзина запчастей</span>
                                </div>

                                <span class="uk-badge order-cart-badge-part">Запчасти</span>
                            </div>

                            <div id="parts_cart" class="order-cart-body">
                                <?php if (!empty($order['parts'])) { ?>
                                    <?php foreach ($order['parts'] as $part_index => $part) { ?>
                                        <?php $part_item_id = 'part_' . $part_index . '_' . time(); ?>

                                        <div class="order-cart-item uk-flex uk-flex-between uk-flex-middle" data-id="<?php echo orderClean($part_item_id); ?>" data-part-index="<?php echo (int)$part_index; ?>">
                                            <div>
                                                <label class="part-print-label" title="Печатать эту запчасть в документе">
                                                    <input type="checkbox" class="part-print-checkbox"<?php echo $part['print'] ? ' checked' : ''; ?>>
                                                    <span class="part-print-label-text">в печать</span>
                                                </label>
                                                <strong><?php echo orderClean($part['name']); ?></strong>
                                                <div class="order-cart-price">
                                                    <?php echo orderClean($part['price']); ?> ₽
                                                </div>
                                            </div>

                                            <button type="button" class="uk-button uk-button-danger uk-button-small remove-part" data-id="<?php echo orderClean($part_item_id); ?>" data-type="part">
                                                ✕
                                            </button>

                                            <input type="hidden" name="parts[]" value="<?php echo orderClean($part['name']); ?>">
                                            <input type="hidden" name="parts_prices[]" value="<?php echo orderClean($part['price']); ?>">
                                            <input type="hidden" name="parts_qty[]" value="<?php echo (int)$part['qty']; ?>">
                                            <input type="hidden" name="parts_ids[]" value="<?php echo (int)$part['part_id']; ?>">
                                            <input type="hidden" name="parts_print[]" value="<?php echo $part['print'] ? 1 : 0; ?>">
                                        </div>
                                    <?php } ?>
                                <?php } else { ?>
                                    <div id="parts_empty" class="order-cart-empty">
                                        Запчасти пока не выбраны
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                    <!--КОРЗИНА ЗАПЧАСТЕЙ-->

                    <div class="uk-margin-small-top">
                        <label for="num_turbo">№ турбины</label>
                        <input class="uk-input" id="num_turbo" type="text" name="num_turbo" value="<?php echo orderClean($order['num_turbo']); ?>" autocomplete="off">
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="works_price">Стоимость работ</label>
                        <input class="uk-input" id="works_price" type="text" name="works_price" value="<?php echo orderClean($order['works_price']); ?>" autocomplete="off" required readonly>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="parts_price">Стоимость запчастей</label>
                        <input class="uk-input" id="parts_price" type="text" name="parts_price" value="<?php echo orderClean($order['parts_price']); ?>" autocomplete="off" required readonly>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="total_price">Общая стоимость</label>
                        <input class="uk-input" id="total_price" type="text" name="total_price" value="<?php echo orderClean($order['total_price']); ?>" autocomplete="off" required readonly>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="payment_type">Вид платежа</label>
                        <select class="uk-select" id="payment_type" name="payment_type" required>
                            <option value="Наличный расчет" <?php if ($order['payment_type'] == 'Наличный расчет') echo 'selected'; ?>>Наличный расчет</option>
                            <option value="Безналичный расчет" <?php if ($order['payment_type'] == 'Безналичный расчет') echo 'selected'; ?>>Безналичный расчет</option>
                            <option value="Карта" <?php if ($order['payment_type'] == 'Карта') echo 'selected'; ?>>Карта</option>
                        </select>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="warranty">Гарантийные обязательства</label>
                        <select class="uk-select" id="warranty" name="warranty" required>
                            <option value="Без гарантии"
                                <?php if ($order['warranty'] == 'Без гарантии') echo 'selected'; ?>>Без гарантии
                            </option>
                            <option value="6 месяцев"   <?php if ($order['warranty'] == '6 месяцев') echo 'selected'; ?>>6 месяцев</option>
                            <option value="1 год"       <?php if ($order['warranty'] == '1 год') echo 'selected'; ?>>1 год</option>
                            <option value="3 года"      <?php if ($order['warranty'] == '3 года') echo 'selected'; ?>>3 года</option>
                            <option value="5 лет"       <?php if ($order['warranty'] == '5 лет') echo 'selected'; ?>>5 лет</option>
                        </select>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="comment">Комментарий</label>
                        <textarea class="uk-textarea" id="comment" name="comment" rows="3"><?php echo orderClean($order['comment']); ?></textarea>
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="recomend">Рекомендации для клиента</label>
                        <input class="uk-input" id="recomend" type="text" name="recomend" value="<?php echo orderClean($order['recomend']); ?>" autocomplete="off">
                    </div>

                    <div class="uk-margin-small-top">
                        <label for="order_status">Статус заявки</label>
                        <select class="uk-select" id="order_status" name="order_status" required>
                            <option value="Новая" <?php if ($order['status'] == 'Новая') echo 'selected'; ?>>Новая</option>
                            <option value="В работе" <?php if ($order['status'] == 'В работе') echo 'selected'; ?>>В работе</option>
                            <option value="Ожидает запчасти" <?php if ($order['status'] == 'Ожидает запчасти') echo 'selected'; ?>>Ожидает запчасти</option>
                            <option value="Завершена" <?php if ($order['status'] == 'Завершена') echo 'selected'; ?>>Завершена</option>
                            <option value="Отменена" <?php if ($order['status'] == 'Отменена') echo 'selected'; ?>>Отменена</option>
                        </select>
                    </div>

                    <div class="uk-margin-small-top uk-flex uk-flex-column">
                        <?php if (!in_array($order['status'], ['Отменена', 'Завершена'], true)) { ?>
                            <button type="submit" class="uk-margin-small-top uk-button uk-button-default" name="save_order_changes" value="1">
                                Изменить
                            </button>
                        <?php } else { ?>
                            <div class="uk-alert-warning uk-margin-small-top" uk-alert>
                                <p class="uk-margin-remove" style="font-weight: 700;">Заявка «<?php echo orderClean($order['status']); ?>» — изменение недоступно</p>
                            </div>
                        <?php } ?>
                    </div>
                </form>

                <?php if (!in_array($order['status'], ['Отменена', 'Завершена'], true)) { ?>
                    <form action="/zakaz-udalit/" method="post"
                          onsubmit="return confirm('Удалить <?php echo orderClean($orderPage->title); ?>?\nОн больше не будет отображаться в списке заказов.');">
                        <input type="hidden" name="order_id" value="<?php echo orderClean($order['id']); ?>">
                        <button type="submit" class="uk-margin-small-top uk-button uk-button-danger uk-width-1-1">
                            Удалить
                        </button>
                    </form>
                <?php } ?>

                <ul uk-accordion="multiple: true" class="print-accordion uk-margin-small-top">
                    <li>
                        <a class="uk-accordion-title print-accordion-title" href="#">
                            <span>Печать</span>
                            <span class="print-accordion-arrow" aria-hidden="true"></span>
                        </a>

                        <div class="uk-accordion-content" style="margin-top: -20px!Important;">
                            <div class="print-panel-placeholder">
                                <div class="uk-margin-small-top uk-flex uk-flex-column">
                                    <select class="uk-select uk-margin-small-top" id="print_company">
                                        <option value="" disabled selected>— Выберите компанию для формирования документа —</option>
                                        <option value="turbina_plus">Турбина Плюс</option>
                                        <option value="center_anticora">Центр антикора</option>
                                        <option value="slavova">ИП Славова Анна Юрьевна</option>
                                    </select>

                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_btn_pred">
                                        Предварительный заказ-наряд
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_btn">
                                        Заказ-наряд
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_act">
                                        Акт
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_waranty">
                                        Гарантийный сертификат
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_request">
                                        Заявка + Приемка
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_pdn">
                                        ПДН
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_payment">
                                        Счёт
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_updd">
                                        УПДД
                                    </button>
                                    <button type="button" class="uk-margin-small-top uk-button uk-button-default" id="print_defect">
                                        Дефектовка турбокомпрессора
                                    </button>
                                </div>
                            </div>
                        </div>
                    </li>
                </ul>

                <div class="uk-margin-small-top uk-flex uk-flex-column">
                    <a class="uk-margin-small-top uk-button uk-button-default" href="/">Перейти на главную</a>
                </div>

            </div>
        </div>
        
    </div>

    <!--МОДАЛЬНОЕ ОКНО ПОДТВЕРЖДЕНИЕ ПРАВКИ КЛИЕНТА-->
    <div id="client_edit_modal" uk-modal>
        <div class="uk-modal-dialog uk-modal-body">
            <button class="uk-modal-close-default" type="button" uk-close></button>

            <h3 class="uk-card-title uk-text-center">Исправить данные клиента?</h3>

            <p class="uk-text-center uk-margin-small-top">
                Откроется карточка <strong>текущего</strong> клиента, где можно поправить ФИО, телефон и адрес.
                Это <strong>не</strong> замена клиента — заказ останется за ним же.
            </p>

            <div class="uk-margin-small-top uk-flex uk-flex-center" style="gap: 8px; flex-wrap: wrap;">
                <button type="button" class="uk-button uk-button-default" id="client_edit_cancel">
                    Отмена
                </button>
                <button type="button" class="uk-button uk-button-primary" id="client_edit_confirm">
                    Подтвердить
                </button>
            </div>
        </div>
    </div>
    <!--МОДАЛЬНОЕ ОКНО ПОДТВЕРЖДЕНИЕ ПРАВКИ КЛИЕНТА-->
</div>

<script>
window.ORDER_MASTERS       = <?php echo $masters_json_encoded; ?>;
window.ORDER_PRESELECT_PART = <?php echo $input->get->int('preselect_part') ? (int)$input->get->int('preselect_part') : 'null'; ?>;
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // --- Предвыбор запчасти при возврате из справочника ---
    if (window.ORDER_PRESELECT_PART) {
        var partSelect = document.getElementById('part_select');

        if (partSelect) {
            // Ищем опцию по data-id
            var targetOption = partSelect.querySelector('option[data-id="' + window.ORDER_PRESELECT_PART + '"]');

            if (targetOption) {
                partSelect.value = targetOption.value;

                // Прокручиваем страницу к блоку запчастей
                var partLabel = document.querySelector('label[for="part_select"]');
                var scrollTarget = partLabel || partSelect;

                setTimeout(function () {
                    scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }, 150);
            }
        }
    }

    var editBtn = document.getElementById('client_edit_btn');
    var modalEl = document.getElementById('client_edit_modal');

    if (!editBtn || !modalEl) return;

    var editModal = UIkit.modal(modalEl);

    // Клик по ссылке — не переходим, показываем подтверждение
    editBtn.addEventListener('click', function (e) {
        e.preventDefault();
        editModal.show();
    });

    // Отмена — просто закрыть
    document.getElementById('client_edit_cancel').addEventListener('click', function () {
        editModal.hide();
    });

    // Подтвердить — уходим по адресу, который был в ссылке
    document.getElementById('client_edit_confirm').addEventListener('click', function () {
        var target = editBtn.getAttribute('href');
        editModal.hide();
        if (target) {
            window.location.href = target;
        }
    });

});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var printBtnPred  = document.getElementById('print_btn_pred');
    var printBtn      = document.getElementById('print_btn');
    var printActBtn   = document.getElementById('print_act');
    var printWarBtn   = document.getElementById('print_waranty');
    var printReqBtn   = document.getElementById('print_request');
    var printPdnBtn   = document.getElementById('print_pdn');
    var printPayBtn   = document.getElementById('print_payment');
    var printUpdBtn   = document.getElementById('print_updd');
    var printDefBtn   = document.getElementById('print_defect');
    var printCompany  = document.getElementById('print_company');

    // Общая функция сборки skip-индексов для исключённых запчастей
    function collectSkip() {
        var skip = [];
        document.querySelectorAll('#parts_cart .order-cart-item[data-part-index]').forEach(function (row) {
            var cb = row.querySelector('.part-print-checkbox');
            if (cb && !cb.checked) {
                skip.push(row.dataset.partIndex);
            }
        });
        return skip;
    }

    // Общая функция формирования URL печати для любого документа
    function buildPrintUrl(basePath) {
        var company = printCompany.value;

        if (!company) {
            alert('Выберите компанию для формирования документа');
            return null;
        }

        var url = basePath + '?idorder=<?php echo (int)$order_id ?>&company=' + encodeURIComponent(company);
        var skip = collectSkip();
        if (skip.length) {
            url += '&skip=' + encodeURIComponent(skip.join(','));
        }
        return url;
    }

    // Предварительный заказ-наряд
    printBtnPred.addEventListener('click', function () {
        var url = buildPrintUrl('/zakaz-pechat-pred/');
        if (url) window.location.href = url;
    });

    // Заказ-наряд
    printBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/zakaz-pechat/');
        if (url) window.location.href = url;
    });

    // Акт
    printActBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/pechat-akta/');
        if (url) window.location.href = url;
    });

    // Гарантийный сертификат (skip не нужен — там нет корзины запчастей)
    printWarBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/pechat-garantiinogo-sertifikata/');
        if (url) window.location.href = url;
    });

    // Заявка + Приёмка (skip тоже не нужен)
    printReqBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/pechat-zaiavka-priemka/');
        if (url) window.location.href = url;
    });

    // ПДН (skip не нужен)
    printPdnBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/pechat-pdn/');
        if (url) window.location.href = url;
    });

    // Счёт (skip нужен — запчасти с снятой галочкой не попадут в документ)
    printPayBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/pechat-schet/');
        if (url) window.location.href = url;
    });

    // УПДД (skip нужен так же)
    printUpdBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/pechat-updd/');
        if (url) window.location.href = url;
    });

    // Дефектовка турбокомпрессора (бланк под заполнение, skip не используется)
    printDefBtn.addEventListener('click', function () {
        var url = buildPrintUrl('/pechat-defektovka-turbokompressora/');
        if (url) window.location.href = url;
    });

    // --- Защита от потери несохранённой корзины ---
    var addPartLink = document.getElementById('add_part_link');
    var addWorkLink = document.getElementById('add_work_link');
    var orderForm   = document.getElementById('order_view_form');

    function cartSnapshot() {
        if (!orderForm) return '';
        var items = [];
        orderForm.querySelectorAll(
            '#works_cart input[type="hidden"], #parts_cart input[type="hidden"], ' +
            '#works_cart select[name="works_masters[]"]'
        ).forEach(function (inp) {
            items.push(inp.name + '=' + inp.value);
        });
        return items.join('|');
    }

    // Снимок берём отложенно: main.js перерисовывает корзину в своём
    // обработчике DOMContentLoaded, и порядок обработчиков не гарантирован.
    // Без setTimeout снимок мог попасть на разметку ДО перерисовки —
    // тогда предупреждение всплывало бы на каждом переходе без причины.
    var cartInitial = '';
    setTimeout(function () {
        cartInitial = cartSnapshot();
    }, 0);

    function guardCartLink(link, what) {
        if (!link) return;
        link.addEventListener('click', function (e) {
            if (cartSnapshot() !== cartInitial) {
                var ok = confirm(
                    'В корзине есть несохранённые изменения.\n' +
                    'Если уйти сейчас, они не сохранятся.\n\n' +
                    'Всё равно перейти в справочник ' + what + '?'
                );
                if (!ok) {
                    e.preventDefault();
                }
            }
        });
    }

    guardCartLink(addPartLink, 'запчастей');
    guardCartLink(addWorkLink, 'работ');
});
</script>

<?php   
}
?>