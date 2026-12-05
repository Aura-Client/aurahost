<?php
function page_head(string $title, string $mode = 'auth', string $head = ''): void {
    $u = user();
    echo '<!DOCTYPE html><html lang="pl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>'.e($title).' – AuraHost</title><link rel="stylesheet" href="/assets/css/panel.css">'.$head.'</head><body class="'.e($mode).'">';
    if ($mode === 'panel' && $u) {
        $cur = basename($_SERVER['SCRIPT_NAME']);
        $items = [['dashboard.php', 'Dashboard'], ['servers.php', 'Moje serwery'], ['order.php', 'Zamów serwer'], ['wallet.php', 'Portfel'], ['orders.php', 'Zamówienia'], ['payments.php', 'Płatności'], ['profile.php', 'Profil'], ['support.php', 'Pomoc techniczna']];
        if ($u['role'] === 'admin') $items[] = ['admin/index.php', 'Panel admina'];
        $items[] = ['logout.php', 'Wyloguj'];
        echo '<aside class="side"><a class="brand" href="/dashboard.php">AuraHost</a><nav>';
        foreach ($items as [$h, $n]) echo '<a href="/'.$h.'"'.($cur === $h || ($cur === 'server.php' && $h === 'servers.php') ? ' class="on"' : '').'>'.e($n).'</a>';
        echo '</nav></aside><main class="main">';
    } elseif ($mode === 'admin' && $u) {
        $items = ['' => 'Dashboard', 'users' => 'Klienci', 'servers' => 'Serwery', 'plans' => 'Pakiety', 'coupons' => 'Kody rabatowe', 'orders' => 'Zamówienia', 'tickets' => 'Zgłoszenia', 'infra' => 'Infrastruktura'];
        $p = $_GET['p'] ?? '';
        echo '<aside class="side"><a class="brand" href="/admin/index.php">AuraHost Admin</a><nav>';
        foreach ($items as $k => $n) echo '<a href="/admin/index.php'.($k ? '?p='.$k : '').'"'.($p === $k ? ' class="on"' : '').'>'.e($n).'</a>';
        echo '<a href="/dashboard.php">← Panel klienta</a></nav></aside><main class="main">';
    } else echo '<main class="authbox">';
    foreach (flash() as [$t, $m]) echo '<div class="alert '.e($t).'">'.e($m).'</div>';
}
function page_foot(string $scripts = ''): void {
    echo '</main><div id="toasts"></div>'.$scripts.'</body></html>';
}
