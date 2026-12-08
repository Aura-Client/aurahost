<?php
require __DIR__.'/../../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$adm = require_admin();
$p = $_GET['p'] ?? '';
$tickCats = ['server' => 'Serwer', 'payments' => 'Płatności', 'technical' => 'Techniczne', 'orders' => 'Zamówienia', 'other' => 'Inne'];
function back(string $p = '', string $extra = ''): never { redirect('/admin/index.php'.($p ? '?p='.$p : '').$extra); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require(); $do = $_POST['do'] ?? ''; $aid = (int)$adm['id'];
    try {
        switch ($do) {
            case 'email_verify':
                $uid = (int)($_POST['id'] ?? 0);
                $target = q('SELECT id,email,email_verified_at FROM users WHERE id=?', [$uid])->fetch();
                if (!$target) throw new RuntimeException('Nie znaleziono klienta.');
                if ($target['email_verified_at'] === null) {
                    q('UPDATE users SET email_verified_at=NOW(), verify_token=NULL WHERE id=?', [$uid]);
                    notify($uid, 'Administrator ręcznie potwierdził adres e-mail Twojego konta.');
                    log_act($aid, 'admin.email_verify', $target['email']);
                    flash('Adres e-mail użytkownika został ręcznie potwierdzony.');
                } else {
                    flash('Ten adres e-mail jest już potwierdzony.', 'warn');
                }
                back('users', '&u='.$uid);
            case 'email_unverify':
                $uid = (int)($_POST['id'] ?? 0);
                $target = q('SELECT id,email,email_verified_at FROM users WHERE id=?', [$uid])->fetch();
                if (!$target) throw new RuntimeException('Nie znaleziono klienta.');
                if ($target['email_verified_at'] !== null) {
                    $token = bin2hex(random_bytes(32));
                    q('UPDATE users SET email_verified_at=NULL, verify_token=? WHERE id=?', [hash('sha256', $token), $uid]);
                    send_mail($target['email'], 'Ponownie potwierdź adres e-mail', '<p>Weryfikacja adresu e-mail w Twoim koncie AuraHost została cofnięta przez administratora. Aby ponownie potwierdzić adres, kliknij: <a href="'.e(app_url('/verify.php?t='.$token)).'">potwierdź adres e-mail</a>.</p>');
                    notify($uid, 'Cofnięto potwierdzenie adresu e-mail. Wysłaliśmy nowy link weryfikacyjny.');
                    log_act($aid, 'admin.email_unverify', $target['email']);
                    flash('Cofnięto weryfikację i wysłano użytkownikowi nowy link potwierdzający.');
                } else {
                    flash('Ten adres e-mail nie jest obecnie potwierdzony.', 'warn');
                }
                back('users', '&u='.$uid);
            case 'wallet_credit':
                $uid = (int)($_POST['id'] ?? 0);
                $raw = str_replace(',', '.', trim((string)($_POST['amount'] ?? '')));
                if (!preg_match('/^(\\d{1,5})(?:\\.(\\d{1,2}))?$/', $raw, $m)) throw new RuntimeException('Wpisz poprawną kwotę, np. 25 lub 25,50.');
                $amount = ((int)$m[1] * 100) + (int)str_pad($m[2] ?? '0', 2, '0');
                if ($amount < 1 || $amount > 500000) throw new RuntimeException('Kwota musi wynosić od 0,01 zł do 5 000,00 zł.');
                $note = trim((string)($_POST['note'] ?? ''));
                if (mb_strlen($note) > 120) throw new RuntimeException('Opis może mieć maksymalnie 120 znaków.');
                db()->beginTransaction();
                try {
                    $target = q('SELECT id, email FROM users WHERE id=? FOR UPDATE', [$uid])->fetch();
                    if (!$target) throw new RuntimeException('Nie znaleziono klienta.');
                    q('UPDATE users SET wallet_balance_grosz = wallet_balance_grosz + ? WHERE id=?', [$amount, $uid]);
                    $description = 'Ręczne doładowanie przez administratora'.($note !== '' ? ': '.$note : '');
                    q("INSERT INTO wallet_transactions (user_id,direction,amount_grosz,description) VALUES (?,'credit',?,?)", [$uid, $amount, $description]);
                    notify($uid, 'Administrator doładował Twój portfel kwotą '.money($amount).'.');
                    db()->commit();
                } catch (Throwable $e) {
                    if (db()->inTransaction()) db()->rollBack();
                    throw $e;
                }
                log_act($aid, 'admin.wallet_credit', $target['email'].' +'.money($amount).($note !== '' ? ' · '.$note : ''));
                flash('Doładowano portfel użytkownika o '.money($amount).'.');
                back('users', '&u='.$uid);
            case 'user_delete':
                $uid = (int)($_POST['id'] ?? 0);
                if ($uid < 1 || $uid === $aid) throw new RuntimeException('Nie możesz usunąć własnego konta.');
                $target = q("SELECT id,email,display_name,role FROM users WHERE id=?", [$uid])->fetch();
                if (!$target) throw new RuntimeException('Nie znaleziono klienta.');
                if ($target['role'] !== 'user') throw new RuntimeException('Można usuwać wyłącznie konta klientów, nie administratorów.');
                $servers = q("SELECT id,ptero_server_id,status FROM servers WHERE user_id=? AND status<>'deleted' ORDER BY id", [$uid])->fetchAll();
                $deletedServerIds = [];
                foreach ($servers as $server) {
                    $remote = Ptero::app('DELETE', '/servers/'.(int)$server['ptero_server_id']);
                    if (!$remote['ok'] && (int)$remote['code'] !== 404) {
                        foreach ($deletedServerIds as $deletedId) q("UPDATE servers SET status='deleted' WHERE id=?", [$deletedId]);
                        throw new RuntimeException('Nie udało się usunąć serwera Pterodactyl ID '.(int)$server['ptero_server_id'].' (HTTP '.(int)$remote['code'].'). Konto nie zostało usunięte; sprawdź stan serwerów i spróbuj ponownie.');
                    }
                    $deletedServerIds[] = (int)$server['id'];
                }
                foreach ($deletedServerIds as $deletedId) q("UPDATE servers SET status='deleted' WHERE id=?", [$deletedId]);
                $anonymousEmail = 'deleted-'.$uid.'@account.invalid';
                $randomPassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
                q("UPDATE users SET email=?, display_name='Usunięte konto', password_hash=?, status='suspended', email_verified_at=NULL, verify_token=NULL, reset_token_hash=NULL, reset_expires_at=NULL, ptero_user_id=NULL, failed_logins=0, locked_until=NULL WHERE id=?", [$anonymousEmail, $randomPassword, $uid]);
                log_act($aid, 'admin.user_delete', 'Konto '.$uid.' ('.$target['email'].') zanonimizowane; historia płatności i zamówień zachowana.');
                flash('Konto zostało usunięte z dostępu AuraHost i zanonimizowane. Serwery usunięto, a historia płatności, faktur i zamówień została zachowana.');
                back('users');
            case 'user_status':
                $uid = (int)$_POST['id']; if ($uid === $aid) throw new RuntimeException('Nie możesz zawiesić własnego konta.');
                q('UPDATE users SET status=? WHERE id=?', [$_POST['status'] === 'suspended' ? 'suspended' : 'active', $uid]); log_act($aid, 'admin.user_status', $uid.' '.$_POST['status']); flash('Zapisano.'); back('users', '&u='.$uid);
            case 'srv_create':
                $usr = q('SELECT * FROM users WHERE email=?', [strtolower(trim($_POST['email']))])->fetch(); $prod = q('SELECT * FROM products WHERE id=?', [(int)$_POST['plan']])->fetch();
                $sw = $_POST['software'] ?? ''; $ver = trim($_POST['version'] ?? '');
                if (!$usr || !$prod || !isset(softwares()[$sw]) || !preg_match('/^[0-9A-Za-z.\\-+_]{1,20}$/', $ver) || mb_strlen(trim($_POST['name'])) < 3) throw new RuntimeException('Uzupełnij poprawnie wszystkie pola (klient musi istnieć).');
                q("INSERT INTO orders (user_id,product_id,server_name,software,mc_version,amount_grosz,payment_status) VALUES (?,?,?,?,?,0,'paid')", [$usr['id'], $prod['id'], trim($_POST['name']), $sw, $ver]);
                $r = Provisioner::fulfill((int)db()->lastInsertId()); log_act($aid, 'admin.srv_create', $usr['email']);
                flash($r === 'created' ? 'Serwer utworzony.' : 'Nie udało się utworzyć serwera – szczegóły w zamówieniu.', $r === 'created' ? 'ok' : 'err'); back('servers');
            case 'srv_suspend': case 'srv_unsuspend': case 'srv_delete': case 'srv_build': case 'srv_owner':
                $s = q('SELECT * FROM servers WHERE id=?', [(int)$_POST['id']])->fetch(); if (!$s) throw new RuntimeException('Nie znaleziono serwera.'); $pid = $s['ptero_server_id'];
                if ($do === 'srv_suspend' || $do === 'srv_unsuspend') {
                    $r = Ptero::app('POST', "/servers/$pid/".substr($do, 4)); if (!$r['ok']) throw new RuntimeException('Pterodactyl: HTTP '.$r['code']);
                    q('UPDATE servers SET status=? WHERE id=?', [$do === 'srv_suspend' ? 'suspended' : 'active', $s['id']]);
                } elseif ($do === 'srv_delete') {
                    $r = Ptero::app('DELETE', "/servers/$pid"); if (!$r['ok'] && $r['code'] !== 404) throw new RuntimeException('Pterodactyl: HTTP '.$r['code']);
                    q("UPDATE servers SET status='deleted' WHERE id=?", [$s['id']]);
                } else {
                    $cur = Ptero::app('GET', "/servers/$pid"); if (!$cur['ok']) throw new RuntimeException('Pterodactyl: HTTP '.$cur['code']); $a = $cur['data']['attributes'];
                    if ($do === 'srv_build') {
                        $r = Ptero::app('PATCH', "/servers/$pid/build", ['allocation' => $a['allocation'], 'memory' => (int)$_POST['ram'], 'swap' => 0, 'io' => 500, 'cpu' => (int)$_POST['cpu'], 'disk' => (int)$_POST['disk'],
                            'feature_limits' => ['databases' => (int)$a['feature_limits']['databases'], 'allocations' => (int)$a['feature_limits']['allocations'], 'backups' => (int)$a['feature_limits']['backups']]]);
                    } else {
                        $nu = q('SELECT * FROM users WHERE email=?', [strtolower(trim($_POST['email']))])->fetch(); if (!$nu || !$nu['ptero_user_id']) throw new RuntimeException('Nowy właściciel musi mieć konto z utworzonym użytkownikiem Pterodactyl (musi mieć wcześniej kupiony serwer).');
                        $r = Ptero::app('PATCH', "/servers/$pid/details", ['name' => $a['name'], 'user' => (int)$nu['ptero_user_id']]);
                        if ($r['ok']) q('UPDATE servers SET user_id=? WHERE id=?', [$nu['id'], $s['id']]);
                    }
                    if (!$r['ok']) throw new RuntimeException('Pterodactyl odrzucił zmianę (HTTP '.$r['code'].').');
                }
                log_act($aid, 'admin.'.$do, (string)$s['id']); flash('Wykonano.'); back('servers');
            case 'plan_save':
                $name = trim($_POST['name']); $category = trim($_POST['category'] ?? 'Minecraft'); $price = (int)round((float)str_replace(',', '.', $_POST['price']) * 100);
                if ($name === '' || $category === '' || mb_strlen($category) > 60 || $price < 200) throw new RuntimeException('Podaj nazwę, kategorię (max. 60 znaków) i cenę (min. 2,00 zł).');
                $f = [(int)$_POST['ram'], (int)$_POST['cpu'], (int)$_POST['disk'], (int)$_POST['dbs'], (int)$_POST['bks'], $_POST['node'] !== '' ? (int)$_POST['node'] : null];
                if (!empty($_POST['id'])) {
                    $id = (int)$_POST['id']; q('UPDATE products SET name=?, category=?, description=?, price_grosz=?, is_active=?, sort_order=? WHERE id=?', [$name, $category, trim($_POST['desc']), $price, isset($_POST['active']) ? 1 : 0, (int)$_POST['sort'], $id]);
                    q('UPDATE server_plans SET ram_mb=?, cpu_percent=?, disk_mb=?, max_databases=?, max_backups=?, node_id=? WHERE product_id=?', [...$f, $id]);
                } else {
                    q('INSERT INTO products (name,category,description,price_grosz,is_active,sort_order) VALUES (?,?,?,?,?,?)', [$name, $category, trim($_POST['desc']), $price, isset($_POST['active']) ? 1 : 0, (int)$_POST['sort']]);
                    q('INSERT INTO server_plans (ram_mb,cpu_percent,disk_mb,max_databases,max_backups,node_id,product_id) VALUES (?,?,?,?,?,?,?)', [...$f, (int)db()->lastInsertId()]);
                }
                log_act($aid, 'admin.plan_save', $name); flash('Pakiet zapisany.'); back('plans');
            case 'plan_delete':
                $id = (int)$_POST['id'];
                if (q('SELECT id FROM orders WHERE product_id=? LIMIT 1', [$id])->fetch()) { q('UPDATE products SET is_active=0 WHERE id=?', [$id]); flash('Pakiet ma zamówienia – został tylko ukryty.', 'warn'); }
                else { q('DELETE FROM products WHERE id=?', [$id]); flash('Pakiet usunięty.'); }
                back('plans');
            case 'coupon_add':
                $code = strtoupper(trim($_POST['code'])); $pc = (int)$_POST['percent'];
                if (!preg_match('/^[A-Z0-9_-]{3,40}$/', $code) || $pc < 1 || $pc > 100) throw new RuntimeException('Kod: 3–40 znaków A-Z0-9_-, zniżka 1–100%.');
                q('INSERT INTO coupons (code,percent_off,max_uses,expires_at) VALUES (?,?,?,?)', [$code, $pc, $_POST['max'] !== '' ? (int)$_POST['max'] : null, $_POST['exp'] !== '' ? $_POST['exp'].' 23:59:59' : null]); flash('Kod dodany.'); back('coupons');
            case 'coupon_toggle': q('UPDATE coupons SET is_active=1-is_active WHERE id=?', [(int)$_POST['id']]); back('coupons');
            case 'order_retry': $r = Provisioner::fulfill((int)$_POST['id']); flash('Wynik: '.$r, $r === 'error' ? 'err' : 'ok'); back('orders');
            case 'ticket_reply':
                $t = q('SELECT * FROM support_tickets WHERE id=?', [(int)$_POST['id']])->fetch(); $b = trim($_POST['body'] ?? '');
                if ($t && $b !== '') { q('INSERT INTO ticket_messages (ticket_id,user_id,body) VALUES (?,?,?)', [$t['id'], $aid, $b]); q("UPDATE support_tickets SET status='answered' WHERE id=?", [$t['id']]); notify((int)$t['user_id'], 'Odpowiedź na zgłoszenie #'.$t['id'].'.'); }
                back('tickets', '&t='.(int)$_POST['id']);
            case 'ticket_status': q('UPDATE support_tickets SET status=? WHERE id=?', [in_array($_POST['status'], ['open', 'answered', 'closed'], true) ? $_POST['status'] : 'open', (int)$_POST['id']]); back('tickets', '&t='.(int)$_POST['id']);
        }
    } catch (Throwable $e) { error_log($e->getMessage()); flash($e instanceof RuntimeException ? $e->getMessage() : 'Operacja nie powiodła się.', 'err'); back($p); }
}
$form = fn(string $do, array $f, string $btn, string $cls = 'btn sm') => '<form method="post" style="display:inline" onsubmit="return confirm(\'Na pewno?\')">'.csrf_field().'<input type="hidden" name="do" value="'.$do.'">'.implode('', array_map(fn($k, $v) => '<input type="hidden" name="'.$k.'" value="'.e($v).'">', array_keys($f), $f)).'<button class="'.$cls.'">'.e($btn).'</button></form>';
page_head('Admin', 'admin');
switch ($p) {
case 'users':
    if (isset($_GET['u'])) { $v = q("SELECT * FROM users WHERE id=? AND email NOT LIKE 'deleted-%@account.invalid'", [(int)$_GET['u']])->fetch(); if (!$v) { echo '<div class="empty">Nie znaleziono klienta.</div>'; break; }
        $ss = q('SELECT * FROM servers WHERE user_id=? ORDER BY id DESC', [$v['id']])->fetchAll(); $oo = q('SELECT * FROM orders WHERE user_id=? ORDER BY id DESC', [$v['id']])->fetchAll(); $pp = q('SELECT pa.* FROM payments pa JOIN orders o ON o.id=pa.order_id WHERE o.user_id=? ORDER BY pa.id DESC', [$v['id']])->fetchAll(); $ww = q('SELECT * FROM wallet_transactions WHERE user_id=? ORDER BY id DESC LIMIT 20', [$v['id']])->fetchAll(); ?>
<h1><?= e($v['display_name']) ?></h1><p class="sub"><?= e($v['email']) ?> · <span class="pill <?= e($v['status']) ?>"><?= e($v['status']) ?></span> · <a href="?p=users">← lista</a></p>
<div class="card"><h2>Weryfikacja e-mail</h2><p>Status: <?php if ($v['email_verified_at'] !== null): ?><span class="pill active">Potwierdzony</span> · <?= e($v['email_verified_at']) ?><?php else: ?><span class="pill suspended">Niepotwierdzony</span><?php endif; ?></p>
<?php if ($v['email_verified_at'] === null): ?><?= $form('email_verify', ['id' => $v['id']], 'Potwierdź ręcznie', 'btn sm primary') ?><?php else: ?><?= $form('email_unverify', ['id' => $v['id']], 'Cofnij weryfikację', 'btn sm danger') ?><?php endif; ?></div>
<div class="row" style="margin-bottom:16px"><?php if ($v['status'] === 'suspended'): ?><?= $form('user_status', ['id' => $v['id'], 'status' => 'active'], 'Odwieś konto', 'btn sm primary') ?><?php else: ?><?= $form('user_status', ['id' => $v['id'], 'status' => 'suspended'], 'Zawieś konto', 'btn sm danger') ?><?php endif; ?>
<form method="post" style="display:inline" onsubmit="return confirm('UWAGA: konto zostanie zanonimizowane, logowanie zablokowane, a wszystkie serwery klienta usunięte z Pterodactyl. Historia płatności, faktur i zamówień pozostanie. Kontynuować?')"><?= csrf_field() ?><input type="hidden" name="do" value="user_delete"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>"><button class="btn sm danger" type="submit">Usuń konto</button></form></div>
<div class="card"><h2>Serwery</h2><?php foreach ($ss as $s) echo '<p>'.e($s['name']).' <span class="pill '.e($s['status']).'">'.e($s['status']).'</span></p>'; if (!$ss) echo '<span class="muted">Brak.</span>'; ?></div>
<div class="card"><h2>Portfel</h2><p>Saldo: <strong><?= money((int)$v['wallet_balance_grosz']) ?></strong></p>
<form method="post" style="margin:14px 0;padding-top:12px;border-top:1px solid var(--border)"><?= csrf_field() ?><input type="hidden" name="do" value="wallet_credit"><input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
<div class="row"><label>Kwota doładowania (zł)<input type="number" name="amount" min="0.01" max="5000" step="0.01" placeholder="np. 25,00" required style="max-width:180px"></label><label>Opis (opcjonalnie)<input name="note" maxlength="120" placeholder="np. rekompensata" style="max-width:240px"></label><button class="btn primary" type="submit" onclick="return confirm('Doładować portfel tego użytkownika?')">Doładuj portfel</button></div>
</form>
<h3>Ostatnie operacje</h3><?php if (!$ww) echo '<p class="muted">Brak operacji.</p>'; else { ?><div class="tw"><table><tr><th>Data</th><th>Opis</th><th>Typ</th><th>Kwota</th></tr><?php foreach ($ww as $w) echo '<tr><td>'.e($w['created_at']).'</td><td>'.e($w['description']).'</td><td>'.($w['direction'] === 'credit' ? 'Doładowanie' : 'Zakup').'</td><td>'.($w['direction'] === 'credit' ? '+' : '−').money((int)$w['amount_grosz']).'</td></tr>'; ?></table></div><?php } ?>
</div>
<div class="card"><h2>Zamówienia</h2><?php foreach ($oo as $o) echo '<p>#'.$o['id'].' '.e($o['server_name']).' '.money($o['amount_grosz']).' <span class="pill '.e($o['payment_status']).'">'.e($o['payment_status']).'</span></p>'; if (!$oo) echo '<span class="muted">Brak.</span>'; ?></div>
<div class="card"><h2>Płatności</h2><?php foreach ($pp as $x) echo '<p>'.e($x['created_at']).' '.money($x['amount_grosz']).' '.e($x['status']).'</p>'; if (!$pp) echo '<span class="muted">Brak.</span>'; ?></div>
<?php break; }
    $qs = trim($_GET['q'] ?? ''); $rows = q("SELECT * FROM users WHERE email NOT LIKE 'deleted-%@account.invalid' AND (email LIKE ? OR display_name LIKE ?) ORDER BY id DESC LIMIT 100", ['%'.$qs.'%', '%'.$qs.'%'])->fetchAll(); ?>
<h1>Klienci</h1><form class="row" style="margin:12px 0"><input type="hidden" name="p" value="users"><input name="q" value="<?= e($qs) ?>" placeholder="Szukaj e-mail / nazwa" style="max-width:280px"><button class="btn">Szukaj</button></form>
<?php if (!$rows) echo '<div class="empty">Brak wyników.</div>'; else { ?><div class="card tw"><table><tr><th>#</th><th>Nazwa</th><th>E-mail</th><th>Rola</th><th>Status</th><th>Weryfikacja e-mail</th><th>Utworzony</th></tr>
<?php foreach ($rows as $index => $r) echo '<tr><td>'.($index + 1).'</td><td><a href="?p=users&u='.$r['id'].'">'.e($r['display_name']).'</a></td><td>'.e($r['email']).'</td><td>'.e($r['role']).'</td><td><span class="pill '.e($r['status']).'">'.e($r['status']).'</span></td><td>'.($r['email_verified_at'] !== null ? '<span class="pill active">Potwierdzony</span>' : '<span class="pill suspended">Niepotwierdzony</span>').'</td><td>'.e($r['created_at']).'</td></tr>'; ?></table></div><?php } break;

case 'servers':
    $rows = q("SELECT s.*, u.email, o.software, o.mc_version FROM servers s JOIN users u ON u.id=s.user_id JOIN orders o ON o.id=s.order_id WHERE s.status<>'deleted' ORDER BY s.id DESC")->fetchAll();
    $prods = q('SELECT id,name FROM products ORDER BY name')->fetchAll(); ?>
<h1>Serwery</h1><p class="sub">Operacje wykonywane przez Application API.</p>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="srv_create"><h2>Utwórz serwer ręcznie</h2><div class="row">
<input name="email" placeholder="E-mail klienta" required style="max-width:220px"><select name="plan" style="max-width:200px"><?php foreach ($prods as $x) echo '<option value="'.$x['id'].'">'.e($x['name']).'</option>'; ?></select>
<input name="name" placeholder="Nazwa serwera" required style="max-width:200px"><select name="software" style="max-width:140px"><?php foreach (softwares() as $k => $s) echo '<option value="'.$k.'"'.($s['egg'] ? '' : ' disabled').'>'.e($s['name']).'</option>'; ?></select>
<input name="version" placeholder="Wersja np. 1.21.4" required style="max-width:140px"><button class="btn primary">Utwórz</button></div></form>
<?php if (!$rows) echo '<div class="empty">Brak serwerów.</div>'; else { ?><div class="card tw"><table><tr><th>#</th><th>Nazwa</th><th>Właściciel</th><th>Ptero ID</th><th>Status</th><th>Akcje</th></tr>
<?php foreach ($rows as $s): ?><tr><td><?= $s['id'] ?></td><td><a href="/server.php?id=<?= $s['id'] ?>"><?= e($s['name']) ?></a></td><td><?= e($s['email']) ?></td><td><?= e($s['ptero_identifier']) ?></td><td><span class="pill <?= e($s['status']) ?>"><?= e($s['status']) ?></span></td>
<td class="row"><?= $s['status'] === 'suspended' ? $form('srv_unsuspend', ['id' => $s['id']], 'Odwieś') : $form('srv_suspend', ['id' => $s['id']], 'Zawieś') ?><?= $form('srv_delete', ['id' => $s['id']], 'Usuń', 'btn sm danger') ?>
<details><summary class="btn sm">Zasoby / właściciel</summary><form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="srv_build"><input type="hidden" name="id" value="<?= $s['id'] ?>"><input name="ram" placeholder="RAM MB" required><input name="cpu" placeholder="CPU %" required><input name="disk" placeholder="Dysk MB" required><button class="btn sm primary">Zmień zasoby</button></form>
<form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="srv_owner"><input type="hidden" name="id" value="<?= $s['id'] ?>"><input name="email" placeholder="E-mail nowego właściciela" required><button class="btn sm">Zmień właściciela</button></form></details></td></tr><?php endforeach ?></table></div><?php } break;

case 'plans':
    $rows = q('SELECT p.*, sp.ram_mb, sp.cpu_percent, sp.disk_mb, sp.max_databases, sp.max_backups, sp.node_id FROM products p LEFT JOIN server_plans sp ON sp.product_id=p.id ORDER BY p.sort_order, p.id')->fetchAll();
    $pf = function (?array $r) { $r ??= []; $v = fn($k, $d = '') => e($r[$k] ?? $d); ob_start(); ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="plan_save"><?= !empty($r['id']) ? '<input type="hidden" name="id" value="'.(int)$r['id'].'">' : '' ?><h2><?= $r ? 'Edytuj: '.$v('name') : 'Nowy pakiet' ?></h2>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr));margin:0"><label>Nazwa<input name="name" value="<?= $v('name') ?>" required></label><label>Kategoria<input name="category" value="<?= $v('category', 'Minecraft') ?>" maxlength="60" required placeholder="np. Minecraft"></label><label>Cena zł/mies.<input name="price" value="<?= isset($r['price_grosz']) ? number_format($r['price_grosz'] / 100, 2, '.', '') : '' ?>" required></label>
<label>RAM (MB)<input name="ram" value="<?= $v('ram_mb', 2048) ?>" required></label><label>CPU (%)<input name="cpu" value="<?= $v('cpu_percent', 100) ?>" required></label><label>Dysk (MB)<input name="disk" value="<?= $v('disk_mb', 10240) ?>" required></label>
<label>Bazy<input name="dbs" value="<?= $v('max_databases', 1) ?>" required></label><label>Backupy<input name="bks" value="<?= $v('max_backups', 2) ?>" required></label><label>ID węzła (puste = domyślny)<input name="node" value="<?= $v('node_id') ?>"></label>
<label>Kolejność<input name="sort" value="<?= $v('sort_order', 0) ?>"></label></div><label>Opis<input name="desc" value="<?= $v('description') ?>"></label>
<label style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="active" style="width:auto" <?= ($r['is_active'] ?? 1) ? 'checked' : '' ?>> Dostępny w ofercie</label><button class="btn primary">Zapisz pakiet</button></form><?php return ob_get_clean(); }; ?>
<h1>Pakiety i ceny</h1><p class="sub">Te pakiety trafiają na stronę główną i do formularza zamówienia.</p><?= $pf(null) ?>
<?php foreach ($rows as $r) echo $pf($r).$form('plan_delete', ['id' => $r['id']], 'Usuń pakiet „'.$r['name'].'”', 'btn sm danger'); break;

case 'coupons': $rows = q('SELECT * FROM coupons ORDER BY id DESC')->fetchAll(); ?>
<h1>Kody rabatowe</h1><form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="coupon_add"><div class="row"><input name="code" placeholder="KOD" required style="max-width:160px"><input name="percent" placeholder="% zniżki" required style="max-width:110px"><input name="max" placeholder="Limit użyć" style="max-width:120px"><input type="date" name="exp" style="max-width:160px"><button class="btn primary">Dodaj</button></div></form>
<?php if (!$rows) echo '<div class="empty">Brak kodów.</div>'; else { ?><div class="card tw"><table><tr><th>Kod</th><th>Zniżka</th><th>Użycia</th><th>Wygasa</th><th></th></tr><?php foreach ($rows as $c) echo '<tr><td>'.e($c['code']).'</td><td>'.$c['percent_off'].'%</td><td>'.$c['used_count'].'/'.($c['max_uses'] ?? '∞').'</td><td>'.e($c['expires_at'] ?? '–').'</td><td>'.$form('coupon_toggle', ['id' => $c['id']], $c['is_active'] ? 'Wyłącz' : 'Włącz').'</td></tr>'; ?></table></div><?php } break;

case 'orders': $rows = q('SELECT o.*, u.email, s.id sid FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN servers s ON s.order_id=o.id ORDER BY o.id DESC LIMIT 200')->fetchAll(); ?>
<h1>Zamówienia</h1><?php if (!$rows) echo '<div class="empty">Brak zamówień.</div>'; else { ?><div class="card tw"><table><tr><th>#</th><th>Klient</th><th>Serwer</th><th>Kwota</th><th>Płatność</th><th>Realizacja</th><th>ID serwera</th><th></th></tr>
<?php foreach ($rows as $o) echo '<tr><td>'.$o['id'].'</td><td>'.e($o['email']).'</td><td>'.e($o['server_name']).'</td><td>'.money($o['amount_grosz']).'</td><td><span class="pill '.e($o['payment_status']).'">'.e($o['payment_status']).'</span></td><td><span class="pill '.e($o['fulfillment_status']).'">'.e($o['fulfillment_status']).'</span>'.($o['last_error'] ? '<br><span class="hint">'.e($o['last_error']).'</span>' : '').'</td><td>'.e($o['sid'] ?? '–').'</td><td>'.($o['payment_status'] === 'paid' && $o['fulfillment_status'] !== 'done' ? $form('order_retry', ['id' => $o['id']], 'Ponów') : '').'</td></tr>'; ?></table></div><?php } break;

case 'tickets':
    if (isset($_GET['t'])) { $t = q('SELECT t.*, u.email FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?', [(int)$_GET['t']])->fetch(); if (!$t) { echo '<div class="empty">Nie znaleziono zgłoszenia.</div>'; break; }
        $ms = q('SELECT m.*, u.display_name, u.role FROM ticket_messages m JOIN users u ON u.id=m.user_id WHERE ticket_id=? ORDER BY m.id', [$t['id']])->fetchAll(); ?>
<h1><?= e($t['subject']) ?></h1><p class="sub"><a href="?p=tickets">← lista</a> · <?= e($t['email']) ?> · <span class="pill <?= e($t['status']) ?>"><?= e($t['status']) ?></span></p>
<?php foreach ($ms as $m) echo '<div class="card"><b>'.e($m['display_name']).($m['role'] === 'admin' ? ' (admin)' : '').'</b> <span class="muted">'.e($m['created_at']).'</span><p style="white-space:pre-wrap;margin-top:6px">'.e($m['body']).'</p></div>'; ?>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="ticket_reply"><input type="hidden" name="id" value="<?= $t['id'] ?>"><label>Odpowiedź<textarea name="body" required></textarea></label><button class="btn primary">Odpowiedz</button></form>
<div class="row"><?php foreach (['open' => 'Otwarte', 'answered' => 'Odpowiedziane', 'closed' => 'Zamknięte'] as $k => $n) echo $form('ticket_status', ['id' => $t['id'], 'status' => $k], $n); ?></div><?php break; }
    $rows = q('SELECT t.*, u.email FROM support_tickets t JOIN users u ON u.id=t.user_id ORDER BY FIELD(t.status,"open","answered","closed"), t.id DESC LIMIT 200')->fetchAll(); ?>
<h1>Zgłoszenia</h1><?php if (!$rows) echo '<div class="empty">Brak zgłoszeń.</div>'; else { ?><div class="card tw"><table><tr><th>#</th><th>Klient</th><th>Temat</th><th>Kategoria</th><th>Status</th></tr>
<?php foreach ($rows as $t) echo '<tr><td>'.$t['id'].'</td><td>'.e($t['email']).'</td><td><a href="?p=tickets&t='.$t['id'].'">'.e($t['subject']).'</a></td><td>'.e($tickCats[$t['category']]).'</td><td><span class="pill '.e($t['status']).'">'.e($t['status']).'</span></td></tr>'; ?></table></div><?php } break;

case 'infra': $i = Ptero::infra(); ?>
<h1>Infrastruktura</h1><div class="grid"><div class="card stat"><b><?= $i['panel'] ? 'Działa' : 'Brak połączenia' ?></b><span>Pterodactyl Panel (Application API)</span></div></div>
<?php if (!$i['nodes']) echo '<div class="empty">Brak danych o węzłach'.($i['panel'] ? '.' : ' – sprawdź PTERO_URL i PTERO_APP_KEY w .env.').'</div>'; foreach ($i['nodes'] as $n): ?>
<div class="card"><h2><?= e($n['name']) ?> <span class="pill <?= $n['wings'] ? 'active' : 'error' ?>">Wings <?= $n['wings'] ? 'osiągalny' : 'nieosiągalny' ?></span><?= $n['maintenance'] ? ' <span class="pill warn">tryb serwisowy</span>' : '' ?></h2>
<p>RAM: <?= round($n['memory_used'] / 1024, 1) ?> / <?= round($n['memory'] / 1024, 1) ?> GB przydzielone (wolne: <?= round(($n['memory'] - $n['memory_used']) / 1024, 1) ?> GB)</p>
<p>Dysk: <?= round($n['disk_used'] / 1024) ?> / <?= round($n['disk'] / 1024) ?> GB przydzielone (wolne: <?= round(($n['disk'] - $n['disk_used']) / 1024) ?> GB)</p><p>Serwery: <?= (int)$n['servers'] ?> · Wolne porty: <?= (int)$n['free_ports'] ?></p></div><?php endforeach; break;

default:
    $c = fn($sql) => (int)q($sql)->fetchColumn(); $i = Ptero::infra();
    $stats = ['Klienci' => $c("SELECT COUNT(*) FROM users WHERE role='user'"), 'Serwery' => $c("SELECT COUNT(*) FROM servers WHERE status<>'deleted'"), 'Aktywne' => $c("SELECT COUNT(*) FROM servers WHERE status='active'"), 'Zainstalowane' => $c("SELECT COUNT(*) FROM servers WHERE status='installing'"), 'Zawieszone' => $c("SELECT COUNT(*) FROM servers WHERE status='suspended'"), 'Zamówienia' => $c('SELECT COUNT(*) FROM orders')];
    $rev = $c("SELECT COALESCE(SUM(amount_grosz),0) FROM payments WHERE status='paid'"); $last = q('SELECT pa.*, u.email FROM payments pa JOIN orders o ON o.id=pa.order_id JOIN users u ON u.id=o.user_id ORDER BY pa.id DESC LIMIT 8')->fetchAll(); ?>
<h1>Dashboard administratora</h1><p class="sub">Status węzłów: <?= $i['panel'] ? count(array_filter($i['nodes'], fn($n) => $n['wings'])).' / '.count($i['nodes']).' osiągalnych' : 'brak połączenia z Pterodactylem' ?></p>
<div class="grid"><?php foreach ($stats as $k => $v) echo '<div class="card stat"><b>'.$v.'</b><span>'.e($k).'</span></div>'; ?><div class="card stat"><b><?= money($rev) ?></b><span>Przychody (Stripe – zamówienia)</span></div></div>
<div class="card"><h2>Ostatnie płatności</h2><?php if (!$last) echo '<div class="empty">Brak płatności.</div>'; foreach ($last as $x) echo '<p>'.e($x['created_at']).' · '.e($x['email']).' · '.money($x['amount_grosz']).'</p>'; ?></div>
<?php }
page_foot();
