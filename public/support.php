<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
$cats = ['server' => 'Problemy z serwerem', 'payments' => 'Płatności', 'technical' => 'Problemy techniczne', 'orders' => 'Zamówienia', 'other' => 'Inne'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require(); $do = $_POST['do'] ?? '';
    if ($do === 'new') {
        $sub = trim($_POST['subject'] ?? ''); $body = trim($_POST['body'] ?? ''); $cat = $_POST['category'] ?? '';
        if (!isset($cats[$cat]) || mb_strlen($sub) < 3 || mb_strlen($sub) > 150 || mb_strlen($body) < 5 || mb_strlen($body) > 5000) { flash('Uzupełnij kategorię, temat i opis.', 'err'); redirect('/support.php'); }
        q('INSERT INTO support_tickets (user_id,category,subject) VALUES (?,?,?)', [$u['id'], $cat, $sub]); $tid = (int)db()->lastInsertId();
        q('INSERT INTO ticket_messages (ticket_id,user_id,body) VALUES (?,?,?)', [$tid, $u['id'], $body]);
        flash('Zgłoszenie utworzone.'); redirect('/support.php?t='.$tid);
    }
    $tid = (int)($_POST['t'] ?? 0);
    $t = q('SELECT * FROM support_tickets WHERE id=? AND user_id=?', [$tid, $u['id']])->fetch();
    if ($t && $do === 'reply' && $t['status'] !== 'closed') {
        $body = trim($_POST['body'] ?? '');
        if ($body !== '' && mb_strlen($body) <= 5000) { q('INSERT INTO ticket_messages (ticket_id,user_id,body) VALUES (?,?,?)', [$tid, $u['id'], $body]); q("UPDATE support_tickets SET status='open' WHERE id=?", [$tid]); }
    } elseif ($t && $do === 'close') { q("UPDATE support_tickets SET status='closed' WHERE id=?", [$tid]); flash('Zgłoszenie zamknięte.'); }
    redirect('/support.php?t='.$tid);
}
$t = isset($_GET['t']) ? q('SELECT * FROM support_tickets WHERE id=? AND user_id=?', [(int)$_GET['t'], $u['id']])->fetch() : null;
page_head('Pomoc techniczna', 'panel'); ?>
<h1>Pomoc techniczna</h1>
<?php if ($t): $msgs = q('SELECT m.*, u.display_name, u.role FROM ticket_messages m JOIN users u ON u.id=m.user_id WHERE ticket_id=? ORDER BY m.id', [$t['id']])->fetchAll(); ?>
<p class="sub"><a href="/support.php">← Wszystkie zgłoszenia</a> · <?= e($t['subject']) ?> <span class="pill <?= e($t['status']) ?>"><?= e($t['status']) ?></span></p>
<?php foreach ($msgs as $m): ?><div class="card"><b><?= e($m['display_name']) ?><?= $m['role'] === 'admin' ? ' (administrator)' : '' ?></b> <span class="muted"><?= e($m['created_at']) ?></span><p style="white-space:pre-wrap;margin-top:6px"><?= e($m['body']) ?></p></div><?php endforeach ?>
<?php if ($t['status'] !== 'closed'): ?><form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="t" value="<?= $t['id'] ?>">
<label>Odpowiedź<textarea name="body" required maxlength="5000"></textarea></label><div class="row"><button class="btn primary" name="do" value="reply">Wyślij</button><button class="btn" name="do" value="close" formnovalidate>Zamknij zgłoszenie</button></div></form><?php endif ?>
<?php else: $list = q('SELECT * FROM support_tickets WHERE user_id=? ORDER BY id DESC', [$u['id']])->fetchAll(); ?>
<p class="sub">Napisz do nas, gdy potrzebujesz pomocy.</p>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="new"><h2>Nowe zgłoszenie</h2>
<label>Kategoria<select name="category"><?php foreach ($cats as $k => $n) echo '<option value="'.$k.'">'.e($n).'</option>'; ?></select></label>
<label>Temat<input name="subject" required maxlength="150"></label><label>Opis problemu<textarea name="body" required maxlength="5000"></textarea></label><button class="btn primary">Wyślij zgłoszenie</button></form>
<?php if (!$list): ?><div class="empty">Nie masz jeszcze zgłoszeń.</div><?php else: ?><div class="card tw"><table><tr><th>#</th><th>Temat</th><th>Kategoria</th><th>Status</th><th>Data</th></tr>
<?php foreach ($list as $r): ?><tr><td><?= $r['id'] ?></td><td><a href="?t=<?= $r['id'] ?>"><?= e($r['subject']) ?></a></td><td><?= e($cats[$r['category']]) ?></td><td><span class="pill <?= e($r['status']) ?>"><?= e($r['status']) ?></span></td><td><?= e($r['created_at']) ?></td></tr><?php endforeach ?></table></div><?php endif ?><?php endif ?>
<?php page_foot();
