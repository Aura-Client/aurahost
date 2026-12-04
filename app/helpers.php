<?php
function env(string $k, $d = null) { $v = $_ENV[$k] ?? $d; return $v === '' ? $d : $v; }
function db(): PDO {
    static $pdo;
    return $pdo ??= new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), env('DB_NAME')),
        env('DB_USER'), env('DB_PASS', ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $u): never { header('Location: '.$u); exit; }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.e(csrf()).'">'; }
function csrf_ok(): bool { $t = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? ''); return is_string($t) && hash_equals(csrf(), $t); }
function csrf_require(): void { if (!csrf_ok()) { http_response_code(419); exit('Nieprawidłowy token formularza. Odśwież stronę i spróbuj ponownie.'); } }
function flash(?string $msg = null, string $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}
function user(): ?array {
    static $u = false;
    if ($u === false) {
        $u = null;
        if (!empty($_SESSION['uid'])) {
            $u = q('SELECT * FROM users WHERE id=?', [$_SESSION['uid']])->fetch() ?: null;
            if ($u && $u['status'] !== 'active') { $u = null; $_SESSION = []; }
        }
    }
    return $u;
}
function require_login(): array { $u = user(); if (!$u) redirect('/login.php'); return $u; }
function require_admin(): array { $u = require_login(); if ($u['role'] !== 'admin') { http_response_code(403); exit('Brak dostępu.'); } return $u; }
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? ''; }
function log_act(?int $uid, string $action, string $details = ''): void {
    try { q('INSERT INTO activity_logs (user_id,action,details,ip) VALUES (?,?,?,?)', [$uid, $action, mb_substr($details, 0, 500), @inet_pton(client_ip()) ?: null]); }
    catch (Throwable $e) { error_log($e->getMessage()); }
}
function notify(int $uid, string $msg): void { q('INSERT INTO notifications (user_id,message) VALUES (?,?)', [$uid, $msg]); }
function json_out(array $d, int $code = 200): never { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d); exit; }
function money(int $g): string { return number_format($g / 100, 2, ',', ' ').' zł'; }
function app_url(string $p = ''): string { return rtrim(env('APP_URL', ''), '/').$p; }
function softwares(): array {
    $o = [];
    foreach (['vanilla' => 'Vanilla', 'paper' => 'Paper', 'purpur' => 'Purpur', 'spigot' => 'Spigot', 'fabric' => 'Fabric', 'forge' => 'Forge', 'neoforge' => 'NeoForge'] as $k => $n) {
        $o[$k] = ['name' => $n, 'egg' => (int)env('PTERO_EGG_'.strtoupper($k), 0)];
    }
    return $o;
}
function java_for(string $v): string {
    if (!preg_match('/^1\.(\d+)(?:\.(\d+))?/', $v, $m)) return '21';
    $mi = (int)$m[1]; $pa = (int)($m[2] ?? 0);
    if ($mi > 20 || ($mi === 20 && $pa >= 5)) return '21';
    if ($mi >= 18) return '17';
    if ($mi === 17) return '16';
    return '8';
}
function http_get_json(string $url): ?array {
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_USERAGENT => 'AuraHost/1.0']);
    $o = curl_exec($c); $code = curl_getinfo($c, CURLINFO_HTTP_CODE); curl_close($c);
    return ($o !== false && $code === 200) ? (json_decode($o, true) ?: null) : null;
}
/** Lista wersji z oficjalnych API. null = brak automatycznej weryfikacji dla tego oprogramowania. */
function mc_versions(string $sw): ?array {
    $url = match ($sw) {
        'vanilla' => 'https://launchermeta.mojang.com/mc/game/version_manifest_v2.json',
        'paper' => 'https://api.papermc.io/v2/projects/paper',
        'purpur' => 'https://api.purpurmc.org/v2/purpur',
        'fabric' => 'https://meta.fabricmc.net/v2/versions/game',
        default => null,
    };
    if (!$url) return null;
    $f = ROOT.'/storage/cache/ver_'.$sw.'.json';
    if (is_file($f) && time() - filemtime($f) < 3600) return json_decode(file_get_contents($f), true);
    $j = http_get_json($url);
    if (!$j) return is_file($f) ? json_decode(file_get_contents($f), true) : [];
    $v = match ($sw) {
        'vanilla' => array_values(array_map(fn($x) => $x['id'], array_filter($j['versions'], fn($x) => $x['type'] === 'release'))),
        'paper', 'purpur' => array_reverse($j['versions']),
        'fabric' => array_values(array_map(fn($x) => $x['version'], array_filter($j, fn($x) => $x['stable']))),
    };
    file_put_contents($f, json_encode($v));
    return $v;
}
