<?php
require __DIR__.'/../app/bootstrap.php';
$t = (string)($_GET['t'] ?? '');
$s = q('UPDATE users SET email_verified_at=NOW(), verify_token=NULL WHERE verify_token=? AND email_verified_at IS NULL', [hash('sha256', $t)]);
flash($s->rowCount() ? 'Adres e-mail potwierdzony.' : 'Link jest nieprawidłowy lub został już użyty.', $s->rowCount() ? 'ok' : 'err');
redirect(user() ? '/dashboard.php' : '/login.php');
