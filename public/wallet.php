<?php
require __DIR__.'/../app/bootstrap.php';
require ROOT.'/app/views/layout.php';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $topupId = 0;
    try {
        $raw = str_replace(',', '.', trim((string)($_POST['amount'] ?? '')));
        if (!preg_match('/^(\\d{1,5})(?:\\.(\\d{1,2}))?$/', $raw, $m)) {
            throw new RuntimeException('Wpisz poprawną kwotę, np. 25 lub 25,50.');
        }
        $amount = ((int)$m[1] * 100) + (int)str_pad($m[2] ?? '0', 2, '0');
        if ($amount < 200 || $amount > 500000) {
            throw new RuntimeException('Doładowanie musi wynosić od 2,00 zł do 5 000,00 zł.');
        }
        if (!env('STRIPE_SECRET_KEY')) throw new RuntimeException('Płatności są chwilowo niedostępne.');
        q("INSERT INTO wallet_topups (user_id,amount_grosz,status) VALUES (?,?, 'pending')", [$u['id'], $amount]);
        $topupId = (int)db()->lastInsertId();

        \\Stripe\\Stripe::setApiKey(env('STRIPE_SECRET_KEY'));
        $session = \\Stripe\\Checkout\\Session::create([
            'mode' => 'payment',
            'customer_email' => $u['email'],
            'client_reference_id' => 'wallet-'.$topupId,
            'metadata' => ['type' => 'wallet_topup', 'topup_id' => (string)$topupId, 'user_id' => (string)$u['id']],
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'pln',
                    'unit_amount' => $amount,
                    'product_data' => ['name' => 'AuraHost – doładowanie portfela'],
                ],
            ]],
            'success_url' => app_url('/wallet.php?topup=success'),
            'cancel_url' => app_url('/wallet.php?topup=cancelled'),
        ]);
        q('UPDATE wallet_topups SET stripe_session_id=? WHERE id=?', [$session->id, $topupId]);
        log_act((int)$u['id'], 'wallet.topup_started', 'topup '.$topupId);
        redirect($session->url);
    } catch (RuntimeException $e) {
        if ($topupId) q("UPDATE wallet_topups SET status='failed' WHERE id=? AND status='pending'", [$topupId]);
        flash($e->getMessage(), 'err');
    } catch (Throwable $e) {
        error_log($e->getMessage());
        if ($topupId) q("UPDATE wallet_topups SET status='failed' WHERE id=? AND status='pending'", [$topupId]);
        flash('Nie udało się rozpocząć doładowania. Spróbuj ponownie.', 'err');
    }
    redirect('/wallet.php');
}

$balance = (int)q('SELECT wallet_balance_grosz FROM users WHERE id=?', [$u['id']])->fetchColumn();
$rows = q('SELECT * FROM wallet_transactions WHERE user_id=? ORDER BY id DESC LIMIT 100', [$u['id']])->fetchAll();
if (($_GET['topup'] ?? '') === 'success') flash('Płatność została przekazana do weryfikacji. Saldo zaktualizuje się po potwierdzeniu przez Stripe.', 'ok');
if (($_GET['topup'] ?? '') === 'cancelled') flash('Doładowanie zostało anulowane. Saldo nie zostało zmienione.', 'warn');

page_head('Portfel', 'panel'); ?>
<h1>Portfel</h1>
<p class="sub">Doładuj saldo przez Stripe, a następnie kupuj serwery bezpośrednio z portfela.</p>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
  <div class="card stat"><span>Dostępne saldo</span><b><?= money($balance) ?></b><span class="hint">Środki do wykorzystania na zamówienia AuraHost</span></div>
  <form method="post" class="card"><?= csrf_field() ?>
    <h2>Doładuj portfel</h2>
    <label>Kwota doładowania (zł)
      <input type="number" name="amount" min="2" max="5000" step="0.01" placeholder="np. 50,00" required>
    </label>
    <p class="hint" style="margin:-4px 0 14px">Minimalnie 2,00 zł · Maksymalnie 5 000,00 zł</p>
    <button class="btn primary" type="submit">Przejdź do płatności Stripe</button>
  </form>
</div>
<h2>Historia portfela</h2>
<?php if (!$rows): ?><div class="empty">Nie ma jeszcze żadnych operacji na portfelu.</div><?php else: ?>
<div class="card tw"><table><tr><th>Data</th><th>Opis</th><th>Typ</th><th>Kwota</th></tr>
<?php foreach ($rows as $r): ?>
<tr>
  <td><?= e($r['created_at']) ?></td>
  <td><?= e($r['description']) ?></td>
  <td><span class="pill <?= $r['direction'] === 'credit' ? 'paid' : 'pending' ?>"><?= $r['direction'] === 'credit' ? 'Doładowanie' : 'Zakup' ?></span></td>
  <td><?= $r['direction'] === 'credit' ? '+' : '−' ?><?= money((int)$r['amount_grosz']) ?></td>
</tr>
<?php endforeach ?></table></div><?php endif ?>
<?php page_foot();
