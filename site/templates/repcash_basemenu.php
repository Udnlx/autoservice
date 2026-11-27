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
    if (!function_exists('cashMenuClean')) {
        function cashMenuClean($value) {
            return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
        }
    }
    if (!function_exists('cashMenuMoney')) {
        function cashMenuMoney($value) {
            return number_format((float)$value, 2, ',', ' ');
        }
    }
    $cash_paths = [
        '/kassa/nalichnyi-raschet/'    => 'Наличный расчет',
        '/kassa/beznalichnyi-raschet/' => 'Безналичный расчет',
        '/kassa/karta/'                => 'Карта',
    ];
    $menu = '';
    foreach ($cash_paths as $cash_path => $cash_fallback_title) {
        $cashPage = $pages->get($cash_path);
        $cash_label   = $cash_fallback_title;
        $cash_remains = null;
        if ($cashPage->id && $cashPage->template == 'repcash_cash') {
            $cash_label   = $cashPage->title;
            $cash_remains = (float)$cashPage->getUnformatted('cash_remains');
        }
        $menu .= '<a class="uk-margin-small uk-button uk-button-default cash-menu-btn" href="' . cashMenuClean($cash_path) . '">'
               . '<span class="cash-menu-name">' . cashMenuClean($cash_label) . '</span>';
        if ($cash_remains !== null) {
            $menu .= '<span class="cash-menu-sum' . ($cash_remains < 0 ? ' cash-menu-sum-minus' : '') . '">'
                   . cashMenuMoney($cash_remains) . ' &#8381;</span>';
        }
        $menu .= '</a>';
    }
    $menu .= '<a class="uk-margin-small uk-button uk-button-default" href="/">На главную</a>';
?>

<div id="content" style="max-width: 700px;">
	<h1 class="uk-heading-hero uk-text-center">Касса</h1>
    <div class="uk-card uk-card-default uk-card-body uk-width-1-1 uk-flex uk-flex-column">
        <h3 class="uk-card-title">Выберите кассу</h3>
        <?php echo $menu; ?>
    </div>
</div>

<?php   
}
?>