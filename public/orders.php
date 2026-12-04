<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
$rows = q('SELECT o.*, p.name pname FROM orders o JOIN products p ON p.id=o.product_id WHERE o.user_id=? ORDER BY o.id DESC', [$u['id']])->fetchAll();
if (isset($_GET['paid'])) flash('Dziękujemy! Gdy płatność zostanie potwierdzona, serwer utworzy się automatycznie.', 'ok');
page_head('Zamówienia', 'panel'); ?>
<h1>Zamówienia</h1><p class="sub">Historia Twoich zamówień.</p>
<?php if (!$rows): ?><div class="empty">Brak zamówień. <a href="/order.php">Zamów serwer</a></div><?php else: ?><div class="card tw"><table>
<tr><th>#</th><th>Pakiet</th><th>Serwer</th><th>Kwota</th><th>Płatność</th><th>Realizacja</th><th>Data</th></tr>
<?php foreach ($rows as $o): ?><tr><td><?= $o['id'] ?></td><td><?= e($o['pname']) ?></td><td><?= e($o['server_name']) ?></td><td><?= money($o['amount_grosz']) ?></td>
<td><span class="pill <?= e($o['payment_status']) ?>"><?= e($o['payment_status']) ?></span></td><td><span class="pill <?= e($o['fulfillment_status']) ?>"><?= e($o['fulfillment_status']) ?></span></td><td><?= e($o['created_at']) ?></td></tr><?php endforeach ?></table></div><?php endif ?>
<?php page_foot();
