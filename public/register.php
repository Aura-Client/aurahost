<?php
require __DIR__.'/../app/bootstrap.php';
if (user()) redirect('/dashboard.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $email = strtolower(trim($_POST['email'] ?? '')); $name = trim($_POST['name'] ?? ''); $pass = (string)($_POST['password'] ?? '');
    $err = null;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $err = 'Podaj poprawny adres e-mail.';
    elseif (mb_strlen($name) < 2 || mb_strlen($name) > 40) $err = 'Nazwa musi mieć od 2 do 40 znaków.';
    elseif (strlen($pass) < 10) $err = 'Hasło musi mieć co najmniej 10 znaków.';
    elseif ($pass !== ($_POST['password2'] ?? '')) $err = 'Hasła nie są takie same.';
    elseif (q('SELECT id FROM users WHERE email=?', [$email])->fetch()) $err = 'Ten adres e-mail jest już zarejestrowany.';
    if ($err) flash($err, 'err');
    else {
        $tok = bin2hex(random_bytes(32));
        q('INSERT INTO users (email,password_hash,display_name,verify_token) VALUES (?,?,?,?)', [$email, password_hash($pass, PASSWORD_DEFAULT), $name, hash('sha256', $tok)]);
        send_mail($email, 'Potwierdź adres e-mail', '<p>Witaj w AuraHost! Potwierdź konto: <a href="'.e(app_url('/verify.php?t='.$tok)).'">kliknij tutaj</a>.</p>');
        log_act((int)db()->lastInsertId(), 'register');
        flash('Konto utworzone. Sprawdź e-mail, aby potwierdzić adres.');
        redirect('/login.php');
    }
}
require ROOT.'/app/views/layout.php';
page_head('Rejestracja'); ?>
<h1>Rejestracja</h1>
<form method="post" class="card"><?= csrf_field() ?>
<label>Nazwa użytkownika<input name="name" required maxlength="40" value="<?= e($_POST['name'] ?? '') ?>"></label>
<label>E-mail<input type="email" name="email" required value="<?= e($_POST['email'] ?? '') ?>"></label>
<label>Hasło (min. 10 znaków)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>
<label>Powtórz hasło<input type="password" name="password2" required autocomplete="new-password"></label>
<button class="btn primary" style="width:100%">Utwórz konto</button></form>
<p class="hint">Masz konto? <a href="/login.php">Zaloguj się</a></p>
<?php page_foot();
