<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
if (isset($_GET['cancel'])) {
    q("UPDATE orders SET payment_status='canceled' WHERE id=? AND user_id=? AND payment_status='pending'", [(int)$_GET['cancel'], $u['id']]);
    flash('Zamówienie anulowane. Nic nie zostało pobrane.', 'warn'); redirect('/order.php');
}
$plans = q('SELECT p.*, sp.ram_mb, sp.cpu_percent, sp.disk_mb, sp.max_databases, sp.max_backups FROM products p JOIN server_plans sp ON sp.product_id=p.id WHERE p.is_active=1 ORDER BY p.sort_order, p.price_grosz')->fetchAll();
$sw = softwares();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    try {
        if (!$u['email_verified_at']) throw new RuntimeException('Najpierw potwierdź adres e-mail.');
        $p = q('SELECT * FROM products WHERE id=? AND is_active=1', [(int)($_POST['plan'] ?? 0)])->fetch();
        $name = trim($_POST['name'] ?? ''); $soft = $_POST['software'] ?? ''; $ver = trim($_POST['version'] ?? '');
        if (!$p) throw new RuntimeException('Wybierz pakiet.');
        if (mb_strlen($name) < 3 || mb_strlen($name) > 60) throw new RuntimeException('Nazwa serwera: 3–60 znaków.');
        if (!isset($sw[$soft]) || !$sw[$soft]['egg']) throw new RuntimeException('To oprogramowanie jest obecnie niedostępne.');
        if (!preg_match('/^[0-9A-Za-z.\-+_]{1,20}$/', $ver)) throw new RuntimeException('Niepoprawna wersja Minecrafta.');
        $known = mc_versions($soft);
        if ($known !== null && !in_array($ver, $known, true)) throw new RuntimeException('Wersja '.$ver.' nie jest dostępna dla '.$sw[$soft]['name'].'.');
        $amount = (int)$p['price_grosz']; $cid = null;
        if (($code = trim($_POST['coupon'] ?? '')) !== '') {
            $c = q('SELECT * FROM coupons WHERE code=? AND is_active=1 AND (expires_at IS NULL OR expires_at>NOW()) AND (max_uses IS NULL OR used_count<max_uses)', [$code])->fetch();
            if (!$c) throw new RuntimeException('Kod rabatowy jest nieprawidłowy lub wygasł.');
            $cid = (int)$c['id']; $amount = (int)round($amount * (100 - $c['percent_off']) / 100);
        }
        if ($amount < 200) throw new RuntimeException('Kwota zamówienia jest zbyt niska dla płatności online.');
        q('INSERT INTO orders (user_id,product_id,coupon_id,server_name,software,mc_version,amount_grosz) VALUES (?,?,?,?,?,?,?)', [$u['id'], $p['id'], $cid, $name, $soft, $ver, $amount]);
        $oid = (int)db()->lastInsertId();
        \Stripe\Stripe::setApiKey(env('STRIPE_SECRET_KEY'));
        $s = \Stripe\Checkout\Session::create([
            'mode' => 'payment', 'customer_email' => $u['email'], 'client_reference_id' => (string)$oid, 'metadata' => ['order_id' => $oid],
            'line_items' => [['quantity' => 1, 'price_data' => ['currency' => strtolower($p['currency']), 'unit_amount' => $amount, 'product_data' => ['name' => 'AuraHost – '.$p['name'].' (30 dni)']]]],
            'success_url' => app_url('/orders.php?paid=1'), 'cancel_url' => app_url('/order.php?cancel='.$oid),
        ]);
        q('UPDATE orders SET stripe_session_id=? WHERE id=?', [$s->id, $oid]);
        log_act((int)$u['id'], 'order.created', 'order '.$oid);
        redirect($s->url);
    } catch (RuntimeException $e) { flash($e->getMessage(), 'err'); }
    catch (Throwable $e) { error_log($e->getMessage()); flash('Nie udało się rozpocząć płatności. Spróbuj ponownie.', 'err'); }
}
page_head('Zamów serwer', 'panel'); ?>
<h1>Zamów serwer</h1><p class="sub">Serwer powstaje dopiero po potwierdzeniu płatności przez Stripe.</p>
<?php if (!$plans): ?><div class="empty">Oferta jest w trakcie wdrażania – administrator nie dodał jeszcze pakietów.</div><?php else: ?>
<form method="post" class="card" style="max-width:640px"><?= csrf_field() ?>
<label>Pakiet<select name="plan" required><?php foreach ($plans as $p) echo '<option value="'.$p['id'].'">'.e($p['name']).' – '.money($p['price_grosz']).'/mies. · '.($p['ram_mb']/1024).' GB RAM · '.round($p['disk_mb']/1024).' GB dysk</option>'; ?></select></label>
<label>Nazwa serwera<input name="name" required minlength="3" maxlength="60"></label>
<label>Oprogramowanie<select name="software" id="sw"><?php foreach ($sw as $k => $s) echo '<option value="'.$k.'"'.($s['egg'] ? '' : ' disabled').'>'.e($s['name']).($s['egg'] ? '' : ' (niedostępne)').'</option>'; ?></select></label>
<label>Wersja Minecraft<select name="version" id="ver"></select><input name="version" id="verm" placeholder="np. 1.21.4" style="display:none" disabled></label>
<p class="hint" id="java"></p>
<label>Kod rabatowy (opcjonalnie)<input name="coupon" maxlength="40"></label>
<button class="btn primary">Przejdź do płatności</button></form><?php endif ?>
<script>
const sw=document.getElementById('sw'),ver=document.getElementById('ver'),verm=document.getElementById('verm'),java=document.getElementById('java');
const jv=v=>{const m=v.match(/^1\.(\d+)(?:\.(\d+))?/);if(!m)return'21';const a=+m[1],b=+(m[2]||0);return a>20||(a===20&&b>=5)?'21':a>=18?'17':a===17?'16':'8'};
async function load(){ver.innerHTML='<option>Ładowanie…</option>';
 try{const r=await fetch('/api/versions.php?software='+sw.value);const j=await r.json();
  if(j.versions){verm.style.display='none';verm.disabled=true;ver.style.display='';ver.disabled=false;ver.innerHTML=j.versions.map(v=>`<option>${v}</option>`).join('');}
  else{ver.style.display='none';ver.disabled=true;verm.style.display='';verm.disabled=false;java.textContent='Dla tego oprogramowania nie weryfikujemy wersji automatycznie – wpisz wersję ręcznie.';}
 }catch(e){ver.innerHTML='<option value="">Błąd pobierania wersji</option>'}upd();}
function upd(){const v=(ver.disabled?verm.value:ver.value);if(v&&!ver.disabled)java.textContent='Wymagana Java '+jv(v)+'.';}
sw&&sw.addEventListener('change',load);ver&&ver.addEventListener('change',upd);verm&&verm.addEventListener('input',()=>{java.textContent=verm.value?'Wymagana Java '+jv(verm.value)+' (wersja niezweryfikowana).':''});
sw&&load();
</script>
<?php page_foot();
