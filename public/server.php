<?php
require __DIR__.'/../app/bootstrap.php'; require ROOT.'/app/views/layout.php';
$u = require_login();
$s = q("SELECT * FROM servers WHERE id=? AND status<>'deleted'", [(int)($_GET['id'] ?? 0)])->fetch();
if (!$s || ($s['user_id'] != $u['id'] && $u['role'] !== 'admin')) { http_response_code(404); exit('Nie znaleziono serwera.'); }
$cm = 'https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.16/';
page_head($s['name'], 'panel', '<link rel="stylesheet" href="'.$cm.'codemirror.min.css"><link rel="stylesheet" href="'.$cm.'theme/material-darker.min.css">'); ?>
<h1><?= e($s['name']) ?> <span class="pill" id="state">…</span></h1><p class="sub muted" id="info">Ładowanie danych z Pterodactyla…</p>
<?php if ($s['status'] === 'suspended'): ?><div class="alert err">Serwer jest zawieszony. Skontaktuj się z pomocą techniczną.</div><?php endif ?>
<div class="tabs" id="tabs">
<?php foreach (['console' => 'Konsola', 'files' => 'Pliki', 'settings' => 'Ustawienia', 'versions' => 'Wersje', 'databases' => 'Bazy danych', 'backups' => 'Kopie zapasowe', 'schedules' => 'Harmonogramy', 'subusers' => 'Użytkownicy serwera', 'network' => 'Sieć'] as $k => $n): ?>
<button data-tab="<?= $k ?>" class="<?= in_array($k, ['versions', 'schedules', 'subusers', 'network']) ? 'off' : '' ?>"><?= e($n) ?></button><?php endforeach ?></div>

<div class="tab" id="tab-console"><div class="row" style="justify-content:space-between;margin-bottom:8px"><span class="muted">Połączenie: <b id="conn">…</b></span>
<span class="row"><label style="margin:0;display:flex;grid-auto-flow:column;align-items:center"><input type="checkbox" id="auto" checked style="width:auto"> Autoprzewijanie</label><button class="btn sm" id="clear">Wyczyść</button></span></div>
<div id="term" aria-live="off"></div><form class="cmd" id="cmdf"><input id="cmd" placeholder="Wpisz komendę…" autocomplete="off"><button class="btn primary">Wyślij</button></form></div>

<div class="tab" id="tab-files"><div class="row" style="margin-bottom:12px"><b id="crumb" style="flex:1"></b><input id="fsearch" placeholder="Szukaj w folderze…" style="max-width:200px">
<button class="btn sm" id="f-up">Wyślij plik</button><button class="btn sm" id="f-nf">Nowy plik</button><button class="btn sm" id="f-nd">Nowy folder</button><button class="btn sm" id="f-ref">Odśwież</button><input type="file" id="upin" hidden></div>
<div class="card" style="padding:0" id="flist"></div></div>

<div class="tab" id="tab-settings"><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(300px,1fr))">
<div class="card"><h2>Sterowanie</h2><div class="row"><button class="btn sm" data-power="start">START</button><button class="btn sm" data-power="stop">STOP</button><button class="btn sm" data-power="restart">RESTART</button><button class="btn sm danger" data-power="kill">KILL</button></div>
<p class="hint" style="margin-top:10px">KILL wymusza zatrzymanie – może uszkodzić dane świata.</p></div>
<div class="card"><h2>Zasoby</h2><p>RAM <span id="r-ram">–</span></p><p>CPU <span id="r-cpu">–</span></p><p>Dysk <span id="r-disk">–</span></p><canvas id="chart" width="600" height="120"></canvas></div>
<div class="card"><h2>Informacje</h2><div id="sinfo" class="muted"></div></div>
<div class="card"><h2>Nazwa serwera</h2><label><input id="rn" value="<?= e($s['name']) ?>" maxlength="60"></label><button class="btn primary" id="rnb">Zmień nazwę</button></div></div></div>

<div class="tab" id="tab-databases"><div class="row" style="margin-bottom:12px"><input id="dbn" placeholder="Nazwa bazy" style="max-width:220px"><button class="btn primary" id="dbc">Utwórz bazę</button><span class="muted" id="dblim"></span></div><div id="dblist"></div></div>
<div class="tab" id="tab-backups"><div class="row" style="margin-bottom:12px"><input id="bkn" placeholder="Nazwa kopii (opcjonalnie)" style="max-width:260px"><button class="btn primary" id="bkc">Utwórz kopię</button><span class="muted" id="bklim"></span></div><div id="bklist"></div></div>

<?php foreach (['versions' => 'Zmiana oprogramowania i wersji', 'schedules' => 'Harmonogramy', 'subusers' => 'Użytkownicy serwera', 'network' => 'Sieć'] as $k => $n): ?>
<div class="tab" id="tab-<?= $k ?>"><div class="empty"><b><?= e($n) ?></b><br>Ta funkcja jest w trakcie wdrażania i nie jest jeszcze aktywna.<?= $k === 'versions' ? '<br>Wersję i oprogramowanie ustawiasz obecnie przy zamówieniu.' : '' ?></div></div><?php endforeach ?>

<div class="modal" id="ed"><div class="box"><div class="row" style="justify-content:space-between"><b id="edname"></b><span class="row"><button class="btn sm" id="edrev">Anuluj zmiany</button><button class="btn sm primary" id="edsave">Zapisz</button><button class="btn sm" id="edclose">Zamknij</button></span></div><div class="edwrap"><textarea id="edta"></textarea></div></div></div>
<script>window.SERVER={id:<?= (int)$s['id'] ?>,csrf:<?= json_encode(csrf()) ?>};</script>
<?php page_foot(implode('', array_map(fn($f) => '<script src="'.$cm.$f.'"></script>', ['codemirror.min.js', 'mode/yaml/yaml.min.js', 'mode/javascript/javascript.min.js', 'mode/properties/properties.min.js', 'mode/toml/toml.min.js', 'mode/shell/shell.min.js'])).'<script src="/assets/js/server.js"></script>');
