<?php
require __DIR__.'/../app/bootstrap.php';
if (user()) redirect('/dashboard.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $email = strtolower(trim($_POST['email'] ?? '')); $pass = (string)($_POST['password'] ?? '');
    $u = q('SELECT * FROM users WHERE email=?', [$email])->fetch();
    $dummy = '$2y$10$usesomesillystringforsaltoOQe1gPzS3fG2PzK1m3jBqS0Yv8d5K';
    if ($u && $u['locked_until'] && strtotime($u['locked_until']) > time()) {
        flash('Zbyt wiele prób logowania. Spróbuj ponownie za kilka minut.', 'err');
    } else {
        $ok = password_verify($pass, $u['password_hash'] ?? $dummy);
        if ($u && $ok && $u['status'] === 'active') {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            q('UPDATE users SET failed_logins=0, locked_until=NULL WHERE id=?', [$u['id']]);
            log_act((int)$u['id'], 'login');
            redirect('/dashboard.php');
        }
        if ($u) {
            $f = $u['failed_logins'] + 1;
            q('UPDATE users SET failed_logins=?, locked_until=? WHERE id=?', [$f, $f >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $u['id']]);
        }
        log_act($u['id'] ?? null, 'login.failed', $email);
        flash($u && $u['status'] !== 'active' ? 'Konto jest zawieszone.' : 'Nieprawidłowy e-mail lub hasło.', 'err');
    }
}
require ROOT.'/app/views/layout.php';
page_head('Logowanie'); ?>
<h1>Logowanie</h1>
<form method="post" class="card"><?= csrf_field() ?>
<label>E-mail<input type="email" name="email" required autocomplete="email"></label>
<label>Hasło<input type="password" name="password" required autocomplete="current-password"></label>
<button class="btn primary" style="width:100%">Zaloguj się</button></form>
<p class="hint"><a href="/reset.php">Nie pamiętasz hasła?</a> · <a href="/register.php">Utwórz konto</a></p>
<?php page_foot();
