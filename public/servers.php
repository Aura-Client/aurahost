<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
$list = q("SELECT s.*, o.software, o.mc_version FROM servers s JOIN orders o ON o.id=s.order_id WHERE s.user_id=? AND s.status<>'deleted' ORDER BY s.id DESC", [$u['id']])->fetchAll();
page_head('Moje serwery', 'panel'); ?>
<h1>Moje serwery</h1><p class="sub">Dane pobieramy na żywo z Pterodactyla.</p>
<?php if (!$list): ?><div class="empty">Nie masz jeszcze serwera. <a href="/order.php">Zamów pierwszy serwer</a></div><?php endif ?>
<div class="grid">
<?php foreach ($list as $s): ?>
<div class="card srv" data-id="<?= (int)$s['id'] ?>">
<div class="row" style="justify-content:space-between"><h2><?= e($s['name']) ?></h2><span class="pill st"><?= $s['status'] === 'suspended' ? 'suspended' : '…' ?></span></div>
<p class="muted">ID: <?= e($s['ptero_identifier']) ?> · <?= e(softwares()[$s['software']]['name'] ?? $s['software']) ?> <?= e($s['mc_version']) ?></p>
<p class="addr muted">Adres: …</p>
<p class="muted">RAM <span class="ram">–</span><span class="bar"><i class="ramb" style="width:0"></i></span></p>
<p class="muted">CPU <span class="cpu">–</span><span class="bar"><i class="cpub" style="width:0"></i></span></p>
<p class="muted">Dysk <span class="disk">–</span><span class="bar"><i class="diskb" style="width:0"></i></span></p>
<p class="hint">Utworzony: <?= e($s['created_at']) ?> · Wygasa: <?= e($s['expires_at'] ?? '–') ?></p>
<div class="row" style="margin-top:12px"><a class="btn sm primary" href="/server.php?id=<?= (int)$s['id'] ?>">Zarządzaj</a><a class="btn sm" href="/server.php?id=<?= (int)$s['id'] ?>#console">Konsola</a>
<?php if ($s['status'] !== 'suspended'): ?><button class="btn sm" data-p="start">START</button><button class="btn sm" data-p="stop">STOP</button><button class="btn sm" data-p="restart">RESTART</button><?php endif ?></div></div>
<?php endforeach ?></div>
<script>window.CSRF=<?= json_encode(csrf()) ?>;</script>
<?php page_foot('<script src="/assets/js/servers.js"></script>');
