<?php
require __DIR__.'/../app/bootstrap.php';
require ROOT.'/app/views/layout.php';
$u = require_login();

$plans = q('SELECT p.*, sp.ram_mb, sp.cpu_percent, sp.disk_mb, sp.max_databases, sp.max_backups
            FROM products p JOIN server_plans sp ON sp.product_id=p.id
            WHERE p.is_active=1 ORDER BY p.category, p.sort_order, p.price_grosz')->fetchAll();
$sw = softwares();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_require();
    $pdo = db();
    try {
        if (!$u['email_verified_at']) throw new RuntimeException('Najpierw potwierdź adres e-mail.');
        $name = trim((string)($_POST['name'] ?? ''));
        $soft = (string)($_POST['software'] ?? '');
        $ver = trim((string)($_POST['version'] ?? ''));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 60) throw new RuntimeException('Nazwa serwera: 3–60 znaków.');
        if (!isset($sw[$soft]) || !$sw[$soft]['egg']) throw new RuntimeException('To oprogramowanie jest obecnie niedostępne.');
        if (!preg_match('/^[0-9A-Za-z.\\-+_]{1,20}$/', $ver)) throw new RuntimeException('Niepoprawna wersja Minecrafta.');
        $known = mc_versions($soft);
        if ($known !== null && !in_array($ver, $known, true)) throw new RuntimeException('Wersja '.$ver.' nie jest dostępna dla '.$sw[$soft]['name'].'.');

        $pdo->beginTransaction();
        $p = q('SELECT * FROM products WHERE id=? AND is_active=1 FOR UPDATE', [(int)($_POST['plan'] ?? 0)])->fetch();
        if (!$p) throw new RuntimeException('Wybierz dostępny pakiet.');
        $amount = (int)$p['price_grosz'];
        $cid = null;
        if (($code = strtoupper(trim((string)($_POST['coupon'] ?? '')))) !== '') {
            $c = q('SELECT * FROM coupons WHERE code=? AND is_active=1 AND (expires_at IS NULL OR expires_at>NOW()) AND (max_uses IS NULL OR used_count<max_uses) FOR UPDATE', [$code])->fetch();
            if (!$c) throw new RuntimeException('Kod rabatowy jest nieprawidłowy lub wygasł.');
            $cid = (int)$c['id'];
            $amount = (int)round($amount * (100 - (int)$c['percent_off']) / 100);
        }
        if ($amount < 1) throw new RuntimeException('Kwota zamówienia jest nieprawidłowa.');

        $account = q('SELECT wallet_balance_grosz FROM users WHERE id=? FOR UPDATE', [$u['id']])->fetch();
        $balance = (int)($account['wallet_balance_grosz'] ?? 0);
        if ($balance < $amount) {
            $pdo->rollBack();
            flash('Masz za mało środków w portfelu. Doładuj saldo i spróbuj ponownie.', 'err');
            redirect('/wallet.php');
        }

        q("INSERT INTO orders (user_id,product_id,coupon_id,server_name,software,mc_version,amount_grosz,payment_status)
           VALUES (?,?,?,?,?,?,?,'paid')", [$u['id'], $p['id'], $cid, $name, $soft, $ver, $amount]);
        $oid = (int)$pdo->lastInsertId();
        q('UPDATE users SET wallet_balance_grosz=wallet_balance_grosz-? WHERE id=?', [$amount, $u['id']]);
        q("INSERT INTO wallet_transactions (user_id,direction,amount_grosz,order_id,description)
           VALUES (?,'debit',?,?,?)", [$u['id'], $amount, $oid, 'Zakup serwera: '.$name]);
        if ($cid) q('UPDATE coupons SET used_count=used_count+1 WHERE id=?', [$cid]);
        $pdo->commit();

        log_act((int)$u['id'], 'order.paid_from_wallet', 'order '.$oid);
        $result = Provisioner::fulfill($oid);
        if ($result === 'error') {
            flash('Płatność z portfela została przyjęta, ale tworzenie serwera wymaga ponowienia przez administratora. Zamówienie znajdziesz w historii.', 'warn');
        } else {
            flash('Zakup opłacony z portfela! Rozpoczęliśmy tworzenie serwera.', 'ok');
        }
        redirect('/orders.php');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($e->getMessage(), 'err');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($e->getMessage());
        flash('Nie udało się złożyć zamówienia. Spróbuj ponownie.', 'err');
    }
    redirect('/order.php');
}

$balance = (int)q('SELECT wallet_balance_grosz FROM users WHERE id=?', [$u['id']])->fetchColumn();
$categories = [];
foreach ($plans as $plan) $categories[$plan['category'] ?: 'Pozostałe'][] = $plan;

page_head('Zamów serwer', 'panel'); ?>
<h1>Wybierz serwer</h1>
<p class="sub">Wybierz kategorię i pakiet. Zakup zostanie opłacony z Twojego portfela.</p>
<div class="card row" style="justify-content:space-between">
  <div><span class="muted">Twoje saldo</span><h2 style="margin:2px 0 0"><?= money($balance) ?></h2></div>
  <a class="btn" href="/wallet.php">Doładuj portfel</a>
</div>
<?php if (!$plans): ?><div class="empty">Oferta jest w trakcie wdrażania – administrator nie dodał jeszcze pakietów.</div><?php else: ?>
<form method="post" class="card"><?= csrf_field() ?>
<h2>Kategorie serwerów</h2>
<?php foreach ($categories as $category => $items): ?>
  <h2 style="margin-top:20px"><?= e($category) ?></h2>
  <div class="grid">
  <?php foreach ($items as $p): ?>
    <label class="card" style="margin:0;cursor:pointer;display:flex;gap:12px;align-items:flex-start;padding:16px">
      <input type="radio" name="plan" value="<?= (int)$p['id'] ?>" required style="width:auto;margin-top:5px" <?= (int)$p['id'] === (int)$plans[0]['id'] ? 'checked' : '' ?>>
      <span style="display:block;flex:1">
        <strong style="display:block;color:var(--tx);font-size:1rem"><?= e($p['name']) ?></strong>
        <span style="display:block;color:var(--tx2);font-size:.85rem"><?= e($p['description'] ?? '') ?></span>
        <span style="display:block;margin-top:8px;color:var(--tx)">RAM <?= number_format($p['ram_mb']/1024, 1, ',', '') ?> GB · CPU <?= (int)$p['cpu_percent'] ?>% · Dysk <?= round($p['disk_mb']/1024) ?> GB</span>
        <strong style="display:block;color:var(--blue2);margin-top:8px"><?= money((int)$p['price_grosz']) ?> / 30 dni</strong>
      </span>
    </label>
  <?php endforeach ?>
  </div>
<?php endforeach ?>
<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));margin-top:22px">
  <label>Nazwa serwera<input name="name" required minlength="3" maxlength="60" placeholder="Mój serwer Minecraft"></label>
  <label>Oprogramowanie<select name="software" id="sw"><?php foreach ($sw as $k => $s) echo '<option value="'.e($k).'"'.($s['egg'] ? '' : ' disabled').'>'.e($s['name']).($s['egg'] ? '' : ' (niedostępne)').'</option>'; ?></select></label>
  <label>Wersja Minecraft<select name="version" id="ver"></select><input name="version" id="verm" placeholder="np. 1.21.4" style="display:none" disabled></label>
  <label>Kod rabatowy (opcjonalnie)<input name="coupon" maxlength="40"></label>
</div>
<p class="hint" id="java" style="margin-bottom:14px"></p>
<button class="btn primary" type="submit">Kup</button>
<p class="hint" style="margin-top:10px">Kliknięcie „Kup” pobierze cenę pakietu z portfela. Jeśli saldo będzie za niskie, przejdziesz do doładowania.</p>
</form>
<?php endif ?>
<script>
const sw=document.getElementById('sw'),ver=document.getElementById('ver'),verm=document.getElementById('verm'),java=document.getElementById('java');
const jv=v=>{const m=v.match(/^1\.(\d+)(?:\.(\d+))?/);if(!m)return'21';const a=+m[1],b=+(m[2]||0);return a>20||(a===20&&b>=5)?'21':a>=18?'17':a===17?'16':'8'};
async function load(){ver.innerHTML='<option>Ładowanie…</option>';
 try{const r=await fetch('/api/versions.php?software='+encodeURIComponent(sw.value));const j=await r.json();
  if(j.versions){verm.style.display='none';verm.disabled=true;ver.style.display='';ver.disabled=false;ver.innerHTML=j.versions.map(v=>'<option>'+String(v).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]))+'</option>').join('');}
  else{ver.style.display='none';ver.disabled=true;verm.style.display='';verm.disabled=false;java.textContent='Dla tego oprogramowania wpisz wersję ręcznie.';}
 }catch(e){ver.innerHTML='<option value="">Błąd pobierania wersji</option>'}upd();}
function upd(){const v=(ver.disabled?verm.value:ver.value);if(v&&!ver.disabled)java.textContent='Wymagana Java '+jv(v)+'.';}
sw&&sw.addEventListener('change',load);ver&&ver.addEventListener('change',upd);verm&&verm.addEventListener('input',()=>{java.textContent=verm.value?'Wymagana Java '+jv(verm.value)+' (wersja niezweryfikowana).':''});
sw&&load();
</script>
<?php page_foot();
