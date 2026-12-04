<?php
/** Tworzy serwer po opłaceniu zamówienia. Idempotentne: blokada wiersza + unikalny order_id w servers. */
final class Provisioner {
    public static function fulfill(int $orderId): string {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $o = q('SELECT * FROM orders WHERE id=? FOR UPDATE', [$orderId])->fetch();
            if (!$o || $o['payment_status'] !== 'paid') { $pdo->rollBack(); return 'not_paid'; }
            if ($o['fulfillment_status'] === 'done' || q('SELECT id FROM servers WHERE order_id=?', [$orderId])->fetch()) { $pdo->commit(); return 'already'; }

            $u = q('SELECT * FROM users WHERE id=?', [$o['user_id']])->fetch();
            $plan = q('SELECT sp.* FROM server_plans sp WHERE sp.product_id=?', [$o['product_id']])->fetch();
            if (!$plan) throw new RuntimeException('Brak konfiguracji zasobów dla pakietu.');
            $eggId = softwares()[$o['software']]['egg'] ?? 0;
            if (!$eggId) throw new RuntimeException('Brak skonfigurowanego egga dla: '.$o['software']);

            if (!$u['ptero_user_id']) {
                $r = Ptero::app('POST', '/users', ['email' => $u['email'], 'username' => 'ah'.$u['id'].bin2hex(random_bytes(2)),
                    'first_name' => mb_substr($u['display_name'], 0, 40) ?: 'Klient', 'last_name' => 'AuraHost']);
                if ($r['ok']) $pid = $r['data']['attributes']['id'];
                else {
                    $f = Ptero::app('GET', '/users?filter[email]='.urlencode($u['email']));
                    $pid = $f['data']['data'][0]['attributes']['id'] ?? null;
                    if (!$pid) throw new RuntimeException('Nie udało się utworzyć konta Pterodactyl (HTTP '.$r['code'].').');
                }
                q('UPDATE users SET ptero_user_id=? WHERE id=?', [$pid, $u['id']]);
                $u['ptero_user_id'] = $pid;
            }

            $egg = Ptero::app('GET', '/nests/'.(int)env('PTERO_NEST_ID', 1).'/eggs/'.$eggId.'?include=variables');
            if (!$egg['ok']) throw new RuntimeException('Nie znaleziono egga (HTTP '.$egg['code'].').');
            $a = $egg['data']['attributes'];
            $vars = [];
            foreach ($a['relationships']['variables']['data'] ?? [] as $v) $vars[$v['attributes']['env_variable']] = $v['attributes']['default_value'];
            foreach (['MINECRAFT_VERSION', 'VANILLA_VERSION', 'MC_VERSION'] as $k) if (array_key_exists($k, $vars)) $vars[$k] = $o['mc_version'];

            $node = $plan['node_id'] ?: (int)env('PTERO_DEFAULT_NODE_ID', 1);
            $alloc = null; $page = 1; $pages = 1;
            do {
                $r = Ptero::app('GET', "/nodes/$node/allocations?per_page=100&page=$page");
                foreach ($r['data']['data'] ?? [] as $al) if (!$al['attributes']['assigned']) { $alloc = $al['attributes']['id']; break 2; }
                $pages = $r['data']['meta']['pagination']['total_pages'] ?? 1; $page++;
            } while ($page <= $pages);
            if (!$alloc) throw new RuntimeException('Brak wolnych portów na węźle '.$node.'.');

            $r = Ptero::app('POST', '/servers', [
                'name' => $o['server_name'], 'user' => (int)$u['ptero_user_id'], 'egg' => $eggId,
                'docker_image' => $a['docker_image'], 'startup' => $a['startup'], 'environment' => $vars,
                'limits' => ['memory' => (int)$plan['ram_mb'], 'swap' => 0, 'disk' => (int)$plan['disk_mb'], 'io' => 500, 'cpu' => (int)$plan['cpu_percent']],
                'feature_limits' => ['databases' => (int)$plan['max_databases'], 'allocations' => 1, 'backups' => (int)$plan['max_backups']],
                'allocation' => ['default' => $alloc], 'start_on_completion' => true,
            ]);
            if (!$r['ok']) throw new RuntimeException('Pterodactyl odrzucił utworzenie serwera (HTTP '.$r['code'].'): '.mb_substr($r['body'], 0, 300));
            $s = $r['data']['attributes'];
            try {
                q("INSERT INTO servers (user_id,order_id,ptero_server_id,ptero_identifier,name,status,expires_at) VALUES (?,?,?,?,?,'installing',DATE_ADD(NOW(), INTERVAL 30 DAY))",
                    [$u['id'], $orderId, $s['id'], $s['identifier'], $o['server_name']]);
                q("UPDATE orders SET fulfillment_status='done', last_error=NULL WHERE id=?", [$orderId]);
                notify((int)$u['id'], 'Twój serwer „'.$o['server_name'].'” został utworzony. Instalacja potrwa chwilę.');
                $pdo->commit();
            } catch (Throwable $e) {
                Ptero::app('DELETE', '/servers/'.$s['id'].'/force'); // nie zostawiaj sieroty
                throw $e;
            }
            log_act((int)$u['id'], 'server.created', 'order '.$orderId.' ptero '.$s['id']);
            return 'created';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Provision order '.$orderId.': '.$e->getMessage());
            q("UPDATE orders SET fulfillment_status='error', fulfillment_attempts=fulfillment_attempts+1, last_error=? WHERE id=?", [mb_substr($e->getMessage(), 0, 500), $orderId]);
            log_act(null, 'server.create_failed', 'order '.$orderId.': '.$e->getMessage());
            return 'error';
        }
    }
}
