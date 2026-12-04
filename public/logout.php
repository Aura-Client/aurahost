<?php
require __DIR__.'/../app/bootstrap.php';
if ($u = user()) log_act((int)$u['id'], 'logout');
$_SESSION = []; session_destroy();
redirect('/login.php');
