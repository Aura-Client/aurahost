<?php
require __DIR__.'/../../../app/bootstrap.php';
\\Stripe\\Stripe::setApiKey(env('STRIPE_SECRET_KEY'));
$payload = file_get_contents('php://input');
try { $ev = \\Stripe\\Webhook::constructEvent($payload, $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '', env('STRIPE_WEBHOOK_SECRET')); }
catch (Throwable $e) { log_act(null, 'stripe.bad_signature', client_ip()); http_response_code(400); exit('bad signature'); }

$s = $ev->data->object;

// Doładowanie portfela – osobna ścieżka, niezależna od zamówień serwerów.
if (($s->metadata->type ?? '') === 'wallet_topup') {
    $tid = (int)($s->metadata->topup_id ?? 0);
    $topup = $tid ? q('SELECT * FROM wallet_topups WHERE id=?', [$tid])->fetch() : null;
    if (!$topup || ($s->id ?? '') !== $topup['stripe_session_id']) { http_response_code(200); exit('ignored'); }

    if (in_array($ev->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
        if (($s->payment_status ?? '') !== 'paid') { http_response_code(200); exit('not paid yet'); }
        if ((int)$s->amount_total !== (int)$topup['amount_grosz'] || strtolower((string)($s->currency ?? '')) !== 'pln') {
            log_act((int)$topup['user_id'], 'wallet.amount_mismatch', 'topup '.$tid);
            http_response_code(200); exit('amount mismatch');
        }
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $locked = q('SELECT * FROM wallet_topups WHERE id=? FOR UPDATE', [$tid])->fetch();
            if ($locked && $locked['status'] === 'pending') {
                q('UPDATE users SET wallet_balance_grosz=wallet_balance_grosz+? WHERE id=?', [$locked['amount_grosz'], $locked['user_id']]);
                q("INSERT INTO wallet_transactions (user_id,direction,amount_grosz,topup_id,description) VALUES (?,'credit',?,?,?)",
                    [$locked['user_id'], $locked['amount_grosz'], $tid, 'Doładowanie portfela przez Stripe']);
                q("UPDATE wallet_topups SET status='paid', stripe_payment_intent=?, stripe_event_id=? WHERE id=?",
                    [(string)($s->payment_intent ?? ''), $ev->id, $tid]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        if ($locked && $locked['status'] === 'pending') {
            log_act((int)$locked['user_id'], 'wallet.topup_paid', 'topup '.$tid);
            notify((int)$locked['user_id'], 'Doładowanie portfela na kwotę '.money((int)$locked['amount_grosz']).' zostało zaksięgowane.');
        }
    } elseif ($ev->type === 'checkout.session.async_payment_failed') {
        q("UPDATE wallet_topups SET status='failed' WHERE id=? AND status='pending'", [$tid]);
    } elseif ($ev->type === 'checkout.session.expired') {
        q("UPDATE wallet_topups SET status='canceled' WHERE id=? AND status='pending'", [$tid]);
    }
    http_response_code(200); echo 'ok'; exit;
}

$oid = (int)($s->metadata->order_id ?? 0);
$o = $oid ? q('SELECT * FROM orders WHERE id=?', [$oid])->fetch() : null;
if (!$o || ($s->id ?? '') !== $o['stripe_session_id']) { http_response_code(200); exit('ignored'); }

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
            if ($att < 5) { http_response_code(500); exit('retry'); }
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
