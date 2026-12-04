<?php
// Użycie: php database/seeders/make_admin.php email@domena.pl 'HasloMin10Znakow' 'Nazwa'
require __DIR__.'/../../app/bootstrap.php';
[$_, $email, $pass, $name] = $argv + [null, null, null, 'Admin'];
if (!$email || strlen((string)$pass) < 10) exit("Podaj e-mail i hasło (min. 10 znaków).\n");
q("INSERT INTO users (email,password_hash,display_name,role,email_verified_at) VALUES (?,?,?,'admin',NOW()) ON DUPLICATE KEY UPDATE role='admin', password_hash=VALUES(password_hash)", [strtolower($email), password_hash($pass, PASSWORD_DEFAULT), $name]);
echo "Administrator utworzony.\n";
