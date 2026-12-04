<?php
require __DIR__.'/../../app/bootstrap.php';
require_login();
$sw = (string)($_GET['software'] ?? '');
if (!isset(softwares()[$sw])) json_out(['error' => 'Nieznane oprogramowanie'], 400);
$v = mc_versions($sw);
json_out($v === null ? ['versions' => null] : ['versions' => $v]);
