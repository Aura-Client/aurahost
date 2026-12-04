<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
$cnt = q("SELECT COUNT(*) t, SUM(status='active') a FROM servers WHERE user_id=? AND status<>'deleted'", [$u['id']])->fetch();
$orders = q('SELECT o.*, p.name pname FROM orders o JOIN products p ON p.id=o.product_id WHERE o.user_id=? ORDER BY o.id DESC LIMIT 5', [$u['id']])->fetchAll();
$pays = q('SELECT pa.* FROM payments pa JOIN orders o ON o.id=pa.order_id WHERE o.user_id=? ORDER BY pa.id DESC LIMIT 5', [$u['id']])->fetchAll();
$notes = q('SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 6', [$u['id']])->fetchAll();
q('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL', [$u['id']]);
$infra = Ptero::infra();
page_head('Dashboard', 'panel'); ?>
<h1>Witaj, <?= e($u['display_name']) ?></h1><p class="sub">Podsumowanie Twojego konta.</p>
<?php if (!$u['email_verified_at']): ?><div class="alert warn">Potwierdź adres e-mail (link wysłaliśmy po rejestracji) – bez tego nie złożysz zamówienia.</div><?php endif ?>
<div class="grid">
<div class="card stat"><b><?= (int)$cnt['t'] ?></b><span>Twoje serwery</span></div>
<div class="card stat"><b><?= (int)$cnt['a'] ?></b><span>Aktywne serwery</span></div>
<div class="card stat"><b><?= $infra['panel'] ? 'Działa' : 'Brak danych' ?></b><span>Status infrastruktury</span></div></div>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr))">
<div class="card"><h2>Ostatnie zamówienia</h2><?php if (!$orders): ?><div class="empty">Brak zamówień. <a href="/order.php">Zamów serwer</a></div><?php else: ?><div class="tw"><table>
<?php foreach ($orders as $o): ?><tr><td>#<?= $o['id'] ?> <?= e($o['pname']) ?></td><td><?= money($o['amount_grosz']) ?></td><td><span class="pill <?= e($o['payment_status']) ?>"><?= e($o['payment_status']) ?></span></td></tr><?php endforeach ?></table></div><?php endif ?></div>
<div class="card"><h2>Ostatnie płatności</h2><?php if (!$pays): ?><div class="empty">Brak płatności.</div><?php else: ?><div class="tw"><table>
<?php foreach ($pays as $p): ?><tr><td><?= e($p['created_at']) ?></td><td><?= money($p['amount_grosz']) ?></td><td><?= e($p['status']) ?></td></tr><?php endforeach ?></table></div><?php endif ?></div>
<div class="card"><h2>Powiadomienia</h2><?php if (!$notes): ?><div class="empty">Brak powiadomień.</div><?php endif ?>
<?php foreach ($notes as $n): ?><p style="margin-bottom:8px"><?= e($n['message']) ?> <span class="muted"><?= e($n['created_at']) ?></span></p><?php endforeach ?></div></div>
<?php page_foot();
