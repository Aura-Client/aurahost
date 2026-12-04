<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
$rows = q('SELECT pa.*, o.server_name FROM payments pa JOIN orders o ON o.id=pa.order_id WHERE o.user_id=? ORDER BY pa.id DESC', [$u['id']])->fetchAll();
page_head('Płatności', 'panel'); ?>
<h1>Płatności</h1><p class="sub">Historia płatności przetworzonych przez Stripe.</p>
<?php if (!$rows): ?><div class="empty">Brak płatności.</div><?php else: ?><div class="card tw"><table><tr><th>Data</th><th>Zamówienie</th><th>Serwer</th><th>Kwota</th><th>Status</th></tr>
<?php foreach ($rows as $p): ?><tr><td><?= e($p['created_at']) ?></td><td>#<?= $p['order_id'] ?></td><td><?= e($p['server_name']) ?></td><td><?= money($p['amount_grosz']) ?></td><td><?= e($p['status']) ?></td></tr><?php endforeach ?></table></div><?php endif ?>
<?php page_foot();
