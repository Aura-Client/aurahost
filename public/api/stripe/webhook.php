<?php
require __DIR__.'/../../../app/bootstrap.php';
\Stripe\Stripe::setApiKey(env('STRIPE_SECRET_KEY'));
$payload = file_get_contents('php://input');
try { $ev = \Stripe\Webhook::constructEvent($payload, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '', env('STRIPE_WEBHOOK_SECRET')); }
catch (Throwable $e) { log_act(null, 'stripe.bad_signature', client_ip()); http_response_code(400); exit('bad signature'); }

$s = $ev->data->object;
$oid = (int)($s->metadata->order_id ?? 0);
$o = $oid ? q('SELECT * FROM orders WHERE id=?', [$oid])->fetch() : null;
if (!$o || ($s->id ?? '') !== $o['stripe_session_id']) { http_response_code(200); exit('ignored'); } // nieznane lub niezgodne zamówienie

switch ($ev->type) {
    case 'checkout.session.completed':
    case 'checkout.session.async_payment_succeeded':
        if (($s->payment_status ?? '') !== 'paid') break;
        if ((int)$s->amount_total !== (int)$o['amount_grosz']) { log_act((int)$o['user_id'], 'stripe.amount_mismatch', 'order '.$oid); break; }
        $pdo = db(); $pdo->beginTransaction();
        $ins = q('INSERT IGNORE INTO payments (order_id,stripe_event_id,stripe_payment_intent,amount_grosz,status) VALUES (?,?,?,?,?)', [$oid, $ev->id, (string)($s->payment_intent ?? ''), $o['amount_grosz'], 'paid']);
        $upd = q("UPDATE orders SET payment_status='paid' WHERE id=? AND payment_status<>'paid'", [$oid]);
        if ($upd->rowCount() && $o['coupon_id']) q('UPDATE coupons SET used_count=used_count+1 WHERE id=?', [$o['coupon_id']]);
        $pdo->commit();
        log_act((int)$o['user_id'], 'payment.paid', 'order '.$oid);
        $r = Provisioner::fulfill($oid);
        if ($r === 'error') {
            $att = (int)q('SELECT fulfillment_attempts a FROM orders WHERE id=?', [$oid])->fetch()['a'];
            if ($att < 5) { http_response_code(500); exit('retry'); } // Stripe ponowi webhook
            notify((int)$o['user_id'], 'Płatność przyjęta, ale utworzenie serwera wymaga interwencji. Skontaktuj się z pomocą techniczną.');
        }
        break;
    case 'checkout.session.async_payment_failed':
        q("UPDATE orders SET payment_status='failed' WHERE id=? AND payment_status='pending'", [$oid]);
        notify((int)$o['user_id'], 'Płatność za zamówienie #'.$oid.' nie powiodła się.'); break;
    case 'checkout.session.expired':
        q("UPDATE orders SET payment_status='canceled' WHERE id=? AND payment_status='pending'", [$oid]); break;
}
http_response_code(200); echo 'ok';
