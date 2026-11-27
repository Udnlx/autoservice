<?php namespace ProcessWire;

if (isset($_SESSION['operator'])) {
    $operator = $_SESSION['operator'];
} else {
    $operator = 'no_operator';
}

if ($operator == 'no_operator') {
?>
    <div id="content" style="max-width: 700px;">
        <h1 class="uk-heading-hero uk-text-center">Изменение заказ-наряда</h1>
        <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
            <h3 class="uk-card-title uk-text-center">Нет прав на эту страницу, потеряна сессия или точка, перезайти</h3>
            <a class="uk-margin-small uk-button uk-button-default" href="/login/">Перезайти</a>
        </div>
    </div>
<?php
} else {

    // Чистим прошлое сообщение, чтобы не всплыло повторно
    $session->remove('order_stock_errors');

    // Название статуса отмены — в одном месте
    $cancel_status = 'Отменена';

    // Закрытые заявки: их нельзя редактировать
    $locked_statuses = ['Отменена', 'Завершена'];

    $order_id = !empty($_POST['order_id']) ? (int)$_POST['order_id'] : 0;

    $works = $_POST['works'] ?? [];
    $works_prices = $_POST['works_prices'] ?? [];
    $works_qty = $_POST['works_qty'] ?? [];
    $works_masters = $_POST['works_masters'] ?? [];
    $parts = $_POST['parts'] ?? [];
    $parts_prices = $_POST['parts_prices'] ?? [];
    $parts_qty = $_POST['parts_qty'] ?? [];
    $parts_ids = $_POST['parts_ids'] ?? [];
    $parts_on_print = $_POST['parts_print'] ?? [];

    $num_turbo = !empty($_POST['num_turbo'])?$_POST['num_turbo']:NULL;
    // Итоги считаем из строк корзины — ниже, после их сборки (чтобы шапка не разошлась с составом)
    // $works_price = !empty($_POST['works_price']) ? $_POST['works_price'] : 0;
    // $parts_price = !empty($_POST['parts_price']) ? $_POST['parts_price'] : 0;
    // $total_price = !empty($_POST['total_price']) ? $_POST['total_price'] : 0;
    $payment_type = !empty($_POST['payment_type']) ? $_POST['payment_type'] : NULL;
    $warranty = !empty($_POST['warranty']) ? $_POST['warranty'] : NULL;
    $comment = !empty($_POST['comment']) ? $_POST['comment'] : NULL;
    $recomend = !empty($_POST['recomend']) ? $_POST['recomend'] : NULL;
    $order_status = !empty($_POST['order_status']) ? $_POST['order_status'] : NULL;

    // ID мастеров, которые реально есть в справочнике.
    // Селект легко подменить через инспектор — в id_master должен попасть
    // только существующий мастер, иначе пусто.
    $valid_master_ids = [];
    foreach ($pages->find("parent.name=mastera, template=master, limit=1000") as $masterRef) {
        $valid_master_ids[(int)$masterRef->id] = true;
    }

    $order_works = [];
    foreach ($works as $index => $work_name) {
        $row_price = (int)($works_prices[$index] ?? 0);
        $row_qty   = (int)($works_qty[$index] ?? 1);

        if ($row_qty < 1) {
            $row_qty = 1;   // пусто/мусор/ноль → минимум 1
        }

        // Мастер строки. Массива может не быть вовсе (справочник мастеров пуст) —
        // тогда 0, то есть «не выбран».
        $row_master = (int)($works_masters[$index] ?? 0);
        if ($row_master > 0 && !isset($valid_master_ids[$row_master])) {
            $row_master = 0;
        }

        $order_works[] = [
            'name'   => $work_name,
            'price'  => $row_price,
            'qty'    => $row_qty,
            'total'  => $row_price * $row_qty,
            'master' => $row_master
        ];
    }

    $order_parts = [];
    foreach ($parts as $index => $part_name) {
        $row_price = (int)($parts_prices[$index] ?? 0);
        $row_qty   = (int)($parts_qty[$index] ?? 1);

        // Пусто/0/мусор — минимум 1 (зеркало регистрации и работ)
        if ($row_qty < 1) {
            $row_qty = 1;
        }

        // Галочка «в печать». Массива может не быть (старая форма в кэше браузера) —
        // тогда 1, чтобы запчасти не выпали из печати молча.
        $row_print = (int)($parts_on_print[$index] ?? 1) === 1 ? 1 : 0;

        $order_parts[] = [
            'name'    => $part_name,
            'price'   => $row_price,
            'part_id' => (int)($parts_ids[$index] ?? 0),
            'qty'     => $row_qty,
            'total'   => $row_price * $row_qty,
            'print'   => $row_print
        ];
    }

    // Итоги — из строк корзины, а не из POST
    $works_price = 0;
    foreach ($order_works as $row) {
        $works_price += $row['total'];
    }

    $parts_price = 0;
    foreach ($order_parts as $row) {
        $parts_price += $row['total'];
    }

    $total_price = $works_price + $parts_price;

    // Сколько ВСЕГО единиц каждой запчасти в НОВОЙ корзине (по part_id).
    // Суммируем qty, потому что одна и та же запчасть может быть
    // двумя строками с разными ценами/количествами.
    $new_part_counts = [];
    foreach ($order_parts as $row) {
        $pid = (int)$row['part_id'];
        if ($pid > 0) {
            $new_part_counts[$pid] = ($new_part_counts[$pid] ?? 0) + (int)$row['qty'];
        }
    }

    $success = false;
    $stock_errors = [];

    if ($order_id && $payment_type && $order_status) {

        $orderPage = $pages->get("id=$order_id, template=order_item");

        if ($orderPage->id) {

            $old_status = (string)$orderPage->status_order;

            // =========================================================
            // ЗАЩИТА: закрытые заявки (Отменена, Завершена) не редактируются.
            // Ловит повторный POST, F5 и старую вкладку с открытой формой.
            // =========================================================
            if (in_array($old_status, $locked_statuses, true)) {
                $session->redirect('/zakaz-prosmotr/?idorder=' . $order_id . '&saved=0&blocked=1');
            }

            // =========================================================
            // ВЕТКА ОТМЕНЫ: всё из СТАРОЙ корзины возвращаем на склад.
            // Проверку наличия пропускаем, репитеры не перезаписываем.
            // =========================================================
            if ($order_status === $cancel_status) {

                foreach ($orderPage->autoparts as $oldItem) {
                    $pid = (int)$oldItem->part_id;
                    if ($pid <= 0) {
                        continue;   // запчасть без привязки к справочнику — возвращать некуда
                    }

                    $partPage = $pages->get("id=$pid, template=part");
                    if (!$partPage->id) {
                        continue;   // запчасть удалена из справочника
                    }

                    // Возвращаем на склад СТОЛЬКО, сколько было в строке.
                    // max(1, ...) — страховка от очень старых заявок, где qty в базе пустое.
                    $return_qty = max(1, (int)$oldItem->qty);

                    $partPage->of(false);
                    $partPage->part_qty = (int)$partPage->part_qty + $return_qty;
                    $partPage->save('part_qty');
                }

                $orderPage->of(false);
                $orderPage->status_order = $cancel_status;
                $orderPage->save();

                $session->redirect('/zakaz-prosmotr/?idorder=' . $order_id . '&saved=1&cancelled=1');
            }
            // =========================================================
            // /ВЕТКА ОТМЕНЫ
            // =========================================================

            // --- СЛЕПОК ЗАКАЗА ДО ПРАВКИ ---
            // Читаем ДО того, как повторитель будет перезаписан.
            // Суммируем qty (а не считаем строки) — чтобы дельта в движении склада
            // ниже сравнивала "штуки с штуками", а не "строки со штуками".
            // max(1, ...) — страховка от очень старых заявок, где qty в базе пустое.
            $old_part_counts = [];
            foreach ($orderPage->autoparts as $oldItem) {
                $pid = (int)$oldItem->part_id;
                if ($pid > 0) {
                    $old_part_counts[$pid] = ($old_part_counts[$pid] ?? 0) + max(1, (int)$oldItem->qty);
                }
            }
            // --- /СЛЕПОК ЗАКАЗА ДО ПРАВКИ ---

            // Список всех запчастей, которых коснулась правка
            $touched_ids = array_unique(array_merge(
                array_keys($old_part_counts),
                array_keys($new_part_counts)
            ));

            // --- ПРОВЕРКА НАЛИЧИЯ НА СКЛАДЕ (до любых сохранений) ---
            foreach ($touched_ids as $pid) {
                $before = $old_part_counts[$pid] ?? 0;
                $after  = $new_part_counts[$pid] ?? 0;
                $delta  = $after - $before;   // >0 добавляем, <0 убираем

                if ($delta <= 0) {
                    continue;   // убираем или ничего не меняем — склад не нужен
                }

                $partPage = $pages->get("id=$pid, template=part");
                if (!$partPage->id) {
                    continue;   // запчасть удалена из справочника — остаток неизвестен
                }

                $qty_now = (int)$partPage->part_qty;

                if ($qty_now < $delta) {
                    $stock_errors[] = [
                        'name' => (string)$partPage->title,
                        'need' => $delta,
                        'have' => $qty_now
                    ];
                }
            }
            // --- /ПРОВЕРКА НАЛИЧИЯ НА СКЛАДЕ ---

            if (empty($stock_errors)) {

                $orderPage->of(false);
                $orderPage->status_order = $order_status;
                $orderPage->payment_type = $payment_type;
                $orderPage->warranty = $warranty;
                $orderPage->comment = $comment;
                $orderPage->recomend = $recomend;
                $orderPage->num_turbo = $num_turbo;
                $orderPage->cost_works = $works_price;
                $orderPage->cost_autoparts = $parts_price;
                $orderPage->cost_total = $total_price;
                $orderPage->save();

                //ОБНОВЛЯЕМ РАБОТЫ
                foreach ($orderPage->works as $oldItem) {
                    $orderPage->works->remove($oldItem);
                    $oldItem->delete();
                }
                $orderPage->of(false);
                foreach ($order_works as $row) {
                    $item = $orderPage->works->getNew();
                    $item->of(false);
                    $item->work = $row['name'];
                    $item->price = $row['price'];
                    $item->qty = $row['qty'];
                    $item->total = $row['total'];
                    $item->id_master = ((int)$row['master'] > 0) ? (string)$row['master'] : '';
                    $item->save();
                    $orderPage->works->add($item);
                }
                $orderPage->of(false);
                $orderPage->save('works');
                //ОБНОВЛЯЕМ РАБОТЫ

                //ОБНОВЛЯЕМ ЗАПЧАСТИ
                foreach ($orderPage->autoparts as $oldItem) {
                    $orderPage->autoparts->remove($oldItem);
                    $oldItem->delete();
                }
                $orderPage->of(false);
                foreach ($order_parts as $row) {
                    $item = $orderPage->autoparts->getNew();
                    $item->of(false);
                    $item->autopart = $row['name'];
                    $item->price    = $row['price'];
                    $item->part_id  = (int)$row['part_id'];
                    $item->qty      = $row['qty'];
                    $item->total    = $row['total'];
                    $item->on_print = (int)$row['print'];
                    $item->save();
                    $orderPage->autoparts->add($item);
                }
                $orderPage->of(false);
                $orderPage->save('autoparts');
                //ОБНОВЛЯЕМ ЗАПЧАСТИ

                $orderPage->save();

                // --- ДВИЖЕНИЕ ПО СКЛАДУ ---
                foreach ($touched_ids as $pid) {
                    $before = $old_part_counts[$pid] ?? 0;
                    $after  = $new_part_counts[$pid] ?? 0;
                    $delta  = $after - $before;   // >0 добавили в заказ, <0 убрали

                    if ($delta === 0) {
                        continue;
                    }

                    $partPage = $pages->get("id=$pid, template=part");
                    if (!$partPage->id) {
                        continue;   // запчасть удалена из справочника — прибавлять некуда
                    }

                    $partPage->of(false);
                    $qty_now = (int)$partPage->part_qty;
                    $partPage->part_qty = max(0, $qty_now - $delta);
                    $partPage->save('part_qty');
                }
                // --- /ДВИЖЕНИЕ ПО СКЛАДУ ---

                // --- ПРИХОД В КАССУ ПРИ ЗАВЕРШЕНИИ ЗАКАЗА ---
                if ($order_status === 'Завершена' && $total_price > 0) {

                    if (!function_exists('cashPayNorm')) {
                        function cashPayNorm($value) {
                            $value = mb_strtolower(trim((string)$value), 'UTF-8');
                            $value = str_replace('ё', 'е', $value);
                            $value = preg_replace('/\s+/u', ' ', $value);
                            return $value;
                        }
                    }

                    $pay_norm  = cashPayNorm($payment_type);
                    $cashPage  = null;

                    foreach ($pages->find("template=repcash_cash, limit=50") as $cashRef) {
                        if (cashPayNorm($cashRef->title) === $pay_norm) {
                            $cashPage = $cashRef;
                            break;
                        }
                    }

                    // Касса под такой способ оплаты не нашлась — молча пропускаем
                    if ($cashPage && $cashPage->id && $pay_norm !== '') {

                        $cash_sum = round((float)$total_price, 2);

                        // ФИО клиента для комментария.
                        // Если поле клиента называется иначе — добавь его имя в список ниже.
                        $client_name = '';
                        foreach (['client', 'id_client', 'klient', 'id_klient'] as $client_field) {
                            if (!$orderPage->template->hasField($client_field)) {
                                continue;
                            }
                            $client_val = $orderPage->getUnformatted($client_field);

                            if (is_object($client_val) && !empty($client_val->id)) {
                                $client_name = (string)$client_val->title;
                                break;
                            }
                            if (is_int($client_val) && $client_val > 0) {
                                $client_page = $pages->get((int)$client_val);
                                if ($client_page->id) {
                                    $client_name = (string)$client_page->title;
                                    break;
                                }
                            }
                            if (is_string($client_val) && trim($client_val) !== '') {
                                $client_name = trim($client_val);
                                break;
                            }
                        }

                        // 1. Увеличиваем остаток кассы
                        $cash_remains_now = round((float)$cashPage->getUnformatted('cash_remains'), 2);
                        $cash_remains_new = round($cash_remains_now + $cash_sum, 2);

                        $cashPage->of(false);
                        $cashPage->cash_remains = $cash_remains_new;
                        $cashPage->save('cash_remains');

                        // 2. Пишем операцию в журнал кассы
                        $order_title = trim((string)$orderPage->title);
                        if ($order_title === '') {
                            $order_title = 'Заказ';
                        }

                        $op_comment = 'Оплата по заказ-наряду ' . $order_title . ' (' . (int)$order_id . ')';
                        if ($client_name !== '') {
                            $op_comment .= ' — ' . $client_name;
                        }

                        $pages->add('repcash_cashoperation', $cashPage->id, 'prihod-zakaz-' . (int)$order_id . '-' . time(), [
                            'title'          => 'Приход ' . number_format($cash_sum, 2, ',', ' ') . ' ₽ — ' . date('d-m-Y'),
                            'cash_id'        => $cashPage->id,
                            'sum'            => $cash_sum,
                            'type_operation' => 'Приход',
                            'operator'       => $operator,
                            'comment'        => $op_comment,
                            'date'           => strtotime(date('Y-m-d')),
                        ]);
                    }
                }
                // --- /ПРИХОД В КАССУ ПРИ ЗАВЕРШЕНИИ ЗАКАЗА ---

                $success = true;
            }
        }
    }

    // Не хватило запчастей — кладём сообщение в сессию, его покажет карточка заказа
    if (!empty($stock_errors)) {
        $session->set('order_stock_errors', [
            'order_id' => $order_id,
            'items'    => $stock_errors
        ]);
    }

    if ($success) {
        $session->redirect('/zakaz-prosmotr/?idorder=' . $order_id . '&saved=1');
    } else {
        $session->redirect('/zakaz-prosmotr/?idorder=' . $order_id . '&saved=0');
    }
}
?>