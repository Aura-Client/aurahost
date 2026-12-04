<?php
/** Klienci API Pterodactyla. Klucze zostają wyłącznie w PHP. */
final class Ptero {
    public static function call(string $kind, string $method, string $path, ?array $json = null, ?string $raw = null): array {
        $key = $kind === 'application' ? env('PTERO_APP_KEY') : env('PTERO_CLIENT_KEY');
        $base = rtrim((string)env('PTERO_URL'), '/').'/api/'.$kind;
        $h = ['Authorization: Bearer '.$key, 'Accept: Application/vnd.pterodactyl.v1+json'];
        $ch = curl_init($base.$path);
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CUSTOMREQUEST => $method];
        if ($raw !== null) { $opt[CURLOPT_POSTFIELDS] = $raw; $h[] = 'Content-Type: text/plain'; }
        elseif ($json !== null) { $opt[CURLOPT_POSTFIELDS] = json_encode($json); $h[] = 'Content-Type: application/json'; }
        $opt[CURLOPT_HTTPHEADER] = $h;
        curl_setopt_array($ch, $opt);
        $out = curl_exec($ch);
        if ($out === false) { $err = curl_error($ch); curl_close($ch); throw new RuntimeException('Brak połączenia z Pterodactylem: '.$err); }
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['code' => $code, 'ok' => $code >= 200 && $code < 300, 'body' => $out, 'data' => json_decode($out, true)];
    }
    public static function app(string $m, string $p, ?array $j = null): array { return self::call('application', $m, $p, $j); }
    public static function client(string $m, string $p, ?array $j = null, ?string $raw = null): array { return self::call('client', $m, $p, $j, $raw); }

    /** Status Pterodactyla i węzłów (cache 30 s). */
    public static function infra(): array {
        $f = ROOT.'/storage/cache/infra.json';
        if (is_file($f) && time() - filemtime($f) < 30) return json_decode(file_get_contents($f), true);
        $res = ['panel' => false, 'nodes' => []];
        try {
            $r = self::app('GET', '/nodes?include=servers,allocations&per_page=50');
            if ($r['ok']) {
                $res['panel'] = true;
                foreach ($r['data']['data'] ?? [] as $n) {
                    $a = $n['attributes'];
                    $up = false;
                    $s = @fsockopen($a['fqdn'], (int)$a['daemon_listen'], $en, $es, 3);
                    if ($s) { $up = true; fclose($s); }
                    $al = $a['relationships']['allocations']['data'] ?? [];
                    $res['nodes'][] = [
                        'id' => $a['id'], 'name' => $a['name'], 'wings' => $up, 'maintenance' => $a['maintenance_mode'],
                        'memory' => $a['memory'], 'memory_used' => $a['allocated_resources']['memory'],
                        'disk' => $a['disk'], 'disk_used' => $a['allocated_resources']['disk'],
                        'servers' => count($a['relationships']['servers']['data'] ?? []),
                        'free_ports' => count(array_filter($al, fn($x) => !$x['attributes']['assigned'])),
                    ];
                }
            }
        } catch (Throwable $e) { error_log($e->getMessage()); }
        file_put_contents($f, json_encode($res));
        return $res;
    }
}
