<?php
require __DIR__.'/../../app/bootstrap.php';
$u = user();
if (!$u) json_out(['error' => 'Sesja wygasła. Zaloguj się ponownie.'], 401);
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) json_out(['error' => 'Nieprawidłowe żądanie.'], 419);
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$act = (string)($in['action'] ?? '');

// Właściciel zawsze weryfikowany po stronie serwera – ID z przeglądarki nie jest zaufane.
$srv = q("SELECT s.*, sp.max_backups, sp.max_databases, o.software, o.mc_version FROM servers s JOIN orders o ON o.id=s.order_id
          LEFT JOIN server_plans sp ON sp.product_id=o.product_id WHERE s.id=? AND s.status<>'deleted'", [(int)($in['id'] ?? 0)])->fetch();
if (!$srv || ($srv['user_id'] != $u['id'] && $u['role'] !== 'admin')) json_out(['error' => 'Nie znaleziono serwera.'], 404);
if ($srv['status'] === 'suspended' && $act !== 'overview') json_out(['error' => 'Serwer jest zawieszony. Skontaktuj się z pomocą techniczną.'], 403);

$id = $srv['ptero_identifier'];
$path = function (string $k) use ($in): string {
    $p = (string)($in[$k] ?? '/');
    if (str_contains($p, "\0") || preg_match('#(^|/)\.\.(/|$)#', $p)) json_out(['error' => 'Niedozwolona ścieżka.'], 400);
    return '/'.ltrim($p, '/');
};
$res = function (array $r, array $extra = []) { if (!$r['ok']) { error_log('Ptero '.$r['code'].' '.$r['body']); json_out(['error' => 'Pterodactyl zwrócił błąd (HTTP '.$r['code'].').'], 502); } return $extra ?: ($r['data'] ?? ['ok' => true]); };
$C = fn(string $m, string $p, ?array $j = null, ?string $raw = null) => Ptero::client($m, "/servers/$id$p", $j, $raw);

try {
    switch ($act) {
        case 'overview':
            $d = $C('GET', ''); $r = $C('GET', '/resources');
            $a = $d['data']['attributes'] ?? null;
            $al = null; foreach ($a['relationships']['allocations']['data'] ?? [] as $x) if ($x['attributes']['is_default']) $al = $x['attributes'];
            $rs = $r['data']['attributes'] ?? null;
            json_out(['name' => $srv['name'], 'status' => $srv['status'], 'identifier' => $id, 'software' => $srv['software'], 'version' => $srv['mc_version'], 'expires_at' => $srv['expires_at'], 'created_at' => $srv['created_at'],
                'ip' => $al ? ($al['ip_alias'] ?: $al['ip']) : null, 'port' => $al['port'] ?? null, 'limits' => $a['limits'] ?? null,
                'state' => $rs['current_state'] ?? 'offline', 'res' => $rs['resources'] ?? null, 'max_backups' => (int)$srv['max_backups'], 'max_databases' => (int)$srv['max_databases']]);
        case 'power':
            $sig = $in['signal'] ?? ''; if (!in_array($sig, ['start', 'stop', 'restart', 'kill'], true)) json_out(['error' => 'Zły sygnał.'], 400);
            $res($C('POST', '/power', ['signal' => $sig])); log_act((int)$u['id'], 'server.power', $srv['id'].' '.$sig); json_out(['ok' => true]);
        case 'ws':
            $r = $C('GET', '/websocket'); if (!$r['ok']) $res($r);
            json_out(['token' => $r['data']['data']['token'], 'socket' => $r['data']['data']['socket']]);
        case 'rename':
            $n = trim((string)($in['name'] ?? '')); if (mb_strlen($n) < 3 || mb_strlen($n) > 60) json_out(['error' => 'Nazwa: 3–60 znaków.'], 400);
            $res($C('POST', '/settings/rename', ['name' => $n])); q('UPDATE servers SET name=? WHERE id=?', [$n, $srv['id']]); json_out(['ok' => true]);
        case 'files':
            $r = $C('GET', '/files/list?directory='.rawurlencode($path('dir'))); $d = $res($r);
            json_out(['files' => array_map(fn($f) => $f['attributes'], $d['data'] ?? [])]);
        case 'read':
            $r = $C('GET', '/files/contents?file='.rawurlencode($path('file'))); if (!$r['ok']) $res($r);
            if (strlen($r['body']) > 2 * 1024 * 1024) json_out(['error' => 'Plik jest za duży do edycji w przeglądarce.'], 413);
            json_out(['content' => $r['body']]);
        case 'write':
            $res($C('POST', '/files/write?file='.rawurlencode($path('file')), null, (string)($in['content'] ?? ''))); log_act((int)$u['id'], 'file.write', $srv['id'].' '.$path('file')); json_out(['ok' => true]);
        case 'mkdir':
            $res($C('POST', '/files/create-folder', ['root' => $path('dir'), 'name' => basename((string)($in['name'] ?? ''))])); json_out(['ok' => true]);
        case 'delete':
            $res($C('POST', '/files/delete', ['root' => $path('dir'), 'files' => [basename((string)($in['name'] ?? ''))]])); log_act((int)$u['id'], 'file.delete', $srv['id'].' '.$in['name']); json_out(['ok' => true]);
        case 'rename_file':
            $res($C('PUT', '/files/rename', ['root' => $path('dir'), 'files' => [['from' => basename((string)$in['from']), 'to' => basename((string)$in['to'])]]])); json_out(['ok' => true]);
        case 'download':
            $d = $res($C('GET', '/files/download?file='.rawurlencode($path('file')))); json_out(['url' => $d['attributes']['url']]);
        case 'upload':
            $d = $res($C('GET', '/files/upload')); json_out(['url' => $d['attributes']['url']]);
        case 'backups':
            $d = $res($C('GET', '/backups'));
            json_out(['backups' => array_map(fn($b) => $b['attributes'], $d['data'] ?? []), 'max' => (int)$srv['max_backups']]);
        case 'backup_create':
            $d = $res($C('GET', '/backups')); if (count($d['data'] ?? []) >= (int)$srv['max_backups']) json_out(['error' => 'Osiągnięto limit kopii zapasowych dla pakietu ('.$srv['max_backups'].').'], 403);
            $res($C('POST', '/backups', ['name' => mb_substr(trim((string)($in['name'] ?? '')), 0, 60) ?: null])); json_out(['ok' => true]);
        case 'backup_delete': case 'backup_restore': case 'backup_download':
            $b = (string)($in['uuid'] ?? ''); if (!preg_match('/^[0-9a-f-]{36}$/', $b)) json_out(['error' => 'Zły identyfikator.'], 400);
            if ($act === 'backup_delete') { $res($C('DELETE', "/backups/$b")); log_act((int)$u['id'], 'backup.delete', $srv['id']); json_out(['ok' => true]); }
            if ($act === 'backup_restore') { $res($C('POST', "/backups/$b/restore", ['truncate' => false])); log_act((int)$u['id'], 'backup.restore', $srv['id']); json_out(['ok' => true]); }
            $d = $res($C('GET', "/backups/$b/download")); json_out(['url' => $d['attributes']['url']]);
        case 'databases':
            $d = $res($C('GET', '/databases?include=password'));
            json_out(['databases' => array_map(fn($x) => $x['attributes'] + ['password' => $x['attributes']['relationships']['password']['attributes']['password'] ?? null], $d['data'] ?? []), 'max' => (int)$srv['max_databases']]);
        case 'db_create':
            $n = (string)($in['name'] ?? ''); if (!preg_match('/^[A-Za-z0-9_]{1,30}$/', $n)) json_out(['error' => 'Nazwa: litery, cyfry, _ (max 30).'], 400);
            $d = $res($C('GET', '/databases')); if (count($d['data'] ?? []) >= (int)$srv['max_databases']) json_out(['error' => 'Osiągnięto limit baz danych dla pakietu.'], 403);
            $res($C('POST', '/databases', ['database' => $n, 'remote' => '%'])); json_out(['ok' => true]);
        case 'db_delete':
            $b = (string)($in['db'] ?? ''); if (!preg_match('/^[A-Za-z0-9]{1,20}$/', $b)) json_out(['error' => 'Zły identyfikator.'], 400);
            $res($C('DELETE', "/databases/$b")); json_out(['ok' => true]);
    }
} catch (Throwable $e) { error_log($e->getMessage()); json_out(['error' => 'Nie można połączyć się z Pterodactylem. Spróbuj ponownie.'], 502); }
json_out(['error' => 'Nieznana akcja.'], 400);
