<?php
// Cron co 5 min: php /sciezka/aurahost/database/cron.php
require __DIR__.'/../app/bootstrap.php';
// 1) Zawieś serwery po terminie
foreach (q("SELECT * FROM servers WHERE status IN ('active','installing') AND expires_at IS NOT NULL AND expires_at < NOW()")->fetchAll() as $s) {
    try {
        $r = Ptero::app('POST', '/servers/'.$s['ptero_server_id'].'/suspend');
        if ($r['ok']) { q("UPDATE servers SET status='suspended' WHERE id=?", [$s['id']]); notify((int)$s['user_id'], 'Serwer „'.$s['name'].'” wygasł i został zawieszony.'); log_act(null, 'server.expired', (string)$s['id']); }
    } catch (Throwable $e) { error_log($e->getMessage()); }
}
// 2) Ponów utworzenie serwerów dla opłaconych zamówień (max 5 prób)
foreach (q("SELECT id FROM orders WHERE payment_status='paid' AND fulfillment_status IN ('waiting','error') AND fulfillment_attempts<5")->fetchAll() as $o) Provisioner::fulfill((int)$o['id']);
// 3) Synchronizacja statusu 'installing' -> 'active'
foreach (q("SELECT * FROM servers WHERE status='installing'")->fetchAll() as $s) {
    try { $r = Ptero::app('GET', '/servers/'.$s['ptero_server_id']); if ($r['ok'] && empty($r['data']['attributes']['container']['installed']) === false && $r['data']['attributes']['container']['installed']) q("UPDATE servers SET status='active' WHERE id=?", [$s['id']]); } catch (Throwable $e) {}
}
