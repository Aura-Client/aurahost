<?php
require __DIR__.'/../app/bootstrap.php';
$t = (string)($_GET['t'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (isset($_POST['email'])) {
        $email = strtolower(trim($_POST['email']));
        if ($u = q('SELECT id FROM users WHERE email=?', [$email])->fetch()) {
            $tok = bin2hex(random_bytes(32));
            q('UPDATE users SET reset_token_hash=?, reset_expires_at=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id=?', [hash('sha256', $tok), $u['id']]);
            send_mail($email, 'Reset hasła', '<p>Ustaw nowe hasło (link ważny 1 godzinę): <a href="'.e(app_url('/reset.php?t='.$tok)).'">zmień hasło</a>.</p>');
        }
        flash('Jeśli konto istnieje, wysłaliśmy na nie link do zmiany hasła.');
        redirect('/login.php');
    }
    $p = (string)($_POST['password'] ?? '');
    if (strlen($p) < 10 || $p !== ($_POST['password2'] ?? '')) flash('Hasło musi mieć min. 10 znaków i być takie samo w obu polach.', 'err');
    else {
        $s = q('UPDATE users SET password_hash=?, reset_token_hash=NULL, reset_expires_at=NULL, failed_logins=0, locked_until=NULL WHERE reset_token_hash=? AND reset_expires_at>NOW()', [password_hash($p, PASSWORD_DEFAULT), hash('sha256', (string)($_POST['t'] ?? ''))]);
        flash($s->rowCount() ? 'Hasło zmienione. Możesz się zalogować.' : 'Link wygasł lub jest nieprawidłowy.', $s->rowCount() ? 'ok' : 'err');
        redirect('/login.php');
    }
}
require ROOT.'/app/views/layout.php';
page_head('Reset hasła'); ?>
<h1>Odzyskiwanie hasła</h1>
<form method="post" class="card"><?= csrf_field() ?>
<?php if ($t): ?><input type="hidden" name="t" value="<?= e($t) ?>">
<label>Nowe hasło<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
<label>Powtórz hasło<input type="password" name="password2" required></label>
<button class="btn primary" style="width:100%">Zmień hasło</button>
<?php else: ?><label>E-mail konta<input type="email" name="email" required></label>
<button class="btn primary" style="width:100%">Wyślij link</button><?php endif ?></form>
<?php page_foot();
