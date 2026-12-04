<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    if (($_POST['do'] ?? '') === 'data') {
        $n = trim($_POST['name'] ?? '');
        if (mb_strlen($n) < 2 || mb_strlen($n) > 40) flash('Nazwa musi mieć od 2 do 40 znaków.', 'err');
        else { q('UPDATE users SET display_name=? WHERE id=?', [$n, $u['id']]); flash('Dane zapisane.'); log_act((int)$u['id'], 'profile.update'); }
    } else {
        $new = (string)($_POST['new'] ?? '');
        if (!password_verify((string)($_POST['old'] ?? ''), $u['password_hash'])) flash('Obecne hasło jest nieprawidłowe.', 'err');
        elseif (strlen($new) < 10 || $new !== ($_POST['new2'] ?? '')) flash('Nowe hasło: min. 10 znaków, takie samo w obu polach.', 'err');
        else { q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]); flash('Hasło zmienione.'); log_act((int)$u['id'], 'password.change'); }
    }
    redirect('/profile.php');
}
page_head('Profil', 'panel'); ?>
<h1>Profil</h1><p class="sub"><?= e($u['email']) ?> · <?= $u['email_verified_at'] ? 'e-mail potwierdzony' : 'e-mail niepotwierdzony' ?></p>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))">
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="data"><h2>Dane konta</h2>
<label>Nazwa<input name="name" value="<?= e($u['display_name']) ?>" required maxlength="40"></label><button class="btn primary">Zapisz</button></form>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="do" value="pass"><h2>Zmiana hasła</h2>
<label>Obecne hasło<input type="password" name="old" required></label><label>Nowe hasło<input type="password" name="new" required minlength="10"></label>
<label>Powtórz<input type="password" name="new2" required></label><button class="btn primary">Zmień hasło</button></form></div>
<?php page_foot();
