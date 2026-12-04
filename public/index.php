<?php
require __DIR__.'/../app/bootstrap.php';
$plans = q('SELECT p.id, p.name, p.price_grosz, sp.ram_mb, sp.cpu_percent, sp.disk_mb, sp.max_databases, sp.max_backups FROM products p JOIN server_plans sp ON sp.product_id=p.id WHERE p.is_active=1 ORDER BY p.sort_order, p.price_grosz')->fetchAll();
$out = [];
foreach ($plans as $p) $out[] = ['id' => $p['id'], 'name' => $p['name'], 'price' => number_format($p['price_grosz'] / 100, 2, ',', ''), 'ram' => round($p['ram_mb'] / 1024, 1).' GB', 'cpu' => $p['cpu_percent'].'%', 'disk' => round($p['disk_mb'] / 1024).' GB', 'databases' => $p['max_databases'], 'backups' => $p['max_backups'], 'software' => implode(', ', array_column(array_filter(softwares(), fn($s) => $s['egg']), 'name'))];
$infra = Ptero::infra();
$html = file_get_contents(ROOT.'/app/views/home.html');
$js = 'renderPlans('.json_encode($out, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).');';
if ($infra['panel']) {
    $rows = '<div class="row"><span class="badge" style="background:#36C98F"></span><span>Pterodactyl</span><span>działa</span></div>';
    foreach ($infra['nodes'] as $n) $rows .= '<div class="row"><span class="badge" style="background:'.($n['wings'] ? '#36C98F' : '#E46C75').'"></span><span>Węzeł '.e($n['name']).'</span><span>'.($n['wings'] ? 'działa' : 'niedostępny').'</span></div>';
    $js .= 'document.querySelector("#status .rows").innerHTML='.json_encode($rows).';';
    $loc = '';
    foreach ($infra['nodes'] as $n) $loc .= '<div class="row"><span>'.e($n['name']).'</span><span>'.(int)$n['servers'].' serwerów</span></div>';
    $js .= 'document.getElementById("locations").outerHTML=\'<div class="rows">\'+'.json_encode($loc).'+\'</div>\';';
}
$html = str_replace('<div class="rows" style="max-width:640px">', '<div class="rows" style="max-width:640px" data-x>', $html);
$html = str_replace('id="status" class="alt">', 'id="status" class="alt">', $html);
echo str_replace('</script>
</body>', $js."\n</script>\n</body>", $html);
