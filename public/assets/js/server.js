const S=window.SERVER,$=s=>document.querySelector(s);
const fmt=b=>b>=1073741824?(b/1073741824).toFixed(2)+' GB':b>=1048576?(b/1048576).toFixed(1)+' MB':b>=1024?(b/1024).toFixed(0)+' KB':b+' B';
function toast(m,t=''){const d=document.createElement('div');d.className='toast '+t;d.textContent=m;$('#toasts').append(d);setTimeout(()=>d.remove(),4500)}
async function api(action,data={}){let r,j;try{r=await fetch('/api/server.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':S.csrf},body:JSON.stringify({id:S.id,action,...data})});j=await r.json()}catch{throw new Error('Błąd połączenia z serwerem.')}if(!r.ok)throw new Error(j.error||'Błąd');return j}
const run=async(f,ok)=>{try{const x=await f();if(ok)toast(ok);return x}catch(e){toast(e.message,'err')}};
const setState=s=>{const e=$('#state');e.textContent=s;e.className='pill '+s};

/* ---- zakładki ---- */
const inited={};
function openTab(t){document.querySelectorAll('.tab').forEach(x=>x.classList.toggle('on',x.id==='tab-'+t));document.querySelectorAll('#tabs button').forEach(b=>b.classList.toggle('on',b.dataset.tab===t));location.hash=t;
 if(!inited[t]){inited[t]=1;({console:initConsole,files:()=>listDir('/'),databases:loadDbs,backups:loadBackups,settings:()=>{}}[t]||(()=>{}))()}}
document.querySelectorAll('#tabs button').forEach(b=>b.onclick=()=>openTab(b.dataset.tab));

/* ---- przegląd i statystyki ---- */
const hist={cpu:[],ram:[]};let limits=null;
function draw(){const c=$('#chart'),x=c.getContext('2d');x.clearRect(0,0,c.width,c.height);
 [['cpu','#69B6FF'],['ram','#36C98F']].forEach(([k,col])=>{x.strokeStyle=col;x.lineWidth=2;x.beginPath();hist[k].forEach((v,i)=>{const px=i*(c.width/59),py=c.height-4-Math.min(100,v)/100*(c.height-8);i?x.lineTo(px,py):x.moveTo(px,py)});x.stroke()})}
function stats(st){if(!limits)return;const ram=limits.memory?st.memory_bytes/1048576/limits.memory*100:0,cpu=limits.cpu?st.cpu_absolute/limits.cpu*100:0,disk=limits.disk?st.disk_bytes/1048576/limits.disk*100:0;
 hist.cpu.push(cpu);hist.ram.push(ram);if(hist.cpu.length>60){hist.cpu.shift();hist.ram.shift()}
 $('#r-ram').textContent=fmt(st.memory_bytes)+' / '+limits.memory+' MB';$('#r-cpu').textContent=st.cpu_absolute.toFixed(0)+'% / '+limits.cpu+'%';$('#r-disk').textContent=fmt(st.disk_bytes)+' / '+limits.disk+' MB';
 [['ram',ram],['cpu',cpu],['disk',disk]].forEach(([k,v])=>{$('#'+k+'-bar').style.width=Math.max(0,Math.min(100,v))+'%';$('#'+k+'-usage').textContent=v.toFixed(1)+'% wykorzystania przydzielonego limitu'});draw()}
async function overview(){const o=await run(()=>api('overview'));if(!o)return;limits=o.limits;setState(o.state);
 $('#dash-state').textContent=o.state;$('#dash-state').className='pill '+o.state;
 $('#dash-ip').textContent=o.ip?(o.ip+':'+o.port):'Adres niedostępny';
 $('#dash-software').textContent=(o.software||'').toUpperCase()+' '+(o.version||'');
 $('#dash-id').textContent='ID serwera: '+o.identifier;
 $('#info').textContent='Utworzono: '+(o.created_at||'–')+' · Wygasa: '+(o.expires_at||'–');
 if(o.res)stats(o.res)}
overview();setInterval(()=>{if(!ws||ws.readyState!==1)overview()},8000);
document.querySelectorAll('[data-power]').forEach(b=>b.onclick=async()=>{const s=b.dataset.power;
 if(['stop','restart'].includes(s)&&!confirm('Na pewno: '+s.toUpperCase()+'?'))return;if(s==='kill'&&!confirm('KILL wymusza zatrzymanie i może uszkodzić dane. Kontynuować?'))return;
 await run(()=>api('power',{signal:s}),'Wysłano: '+s.toUpperCase())});
$('#rnb').onclick=()=>run(()=>api('rename',{name:$('#rn').value}),'Nazwa zmieniona');

/* ---- konsola (WebSocket) ---- */
let ws=null,tries=0,cmds=[],ci=0;
const term=$('#term'),conn=t=>$('#conn').textContent=t;
function line(t){t=t.replace(/\x1b\[[0-9;?]*[A-Za-z]/g,'');const d=document.createElement('div');d.textContent=t;
 d.className=/\bERROR\b|Exception|\bSEVERE\b/.test(t)?'ERR':/\bWARN/.test(t)?'WARN':/\bINFO\b/.test(t)?'INFO':'';term.append(d);
 while(term.childElementCount>2000)term.firstChild.remove();if($('#auto').checked)term.scrollTop=term.scrollHeight}
async function connect(){conn('łączenie…');let t;try{t=await api('ws')}catch(e){conn('błąd: '+e.message);return retry()}
 ws=new WebSocket(t.socket);ws.onopen=()=>ws.send(JSON.stringify({event:'auth',args:[t.token]}));
 ws.onmessage=async m=>{const d=JSON.parse(m.data);switch(d.event){
  case'auth success':tries=0;conn('połączono');ws.send(JSON.stringify({event:'send logs',args:[null]}));ws.send(JSON.stringify({event:'send stats',args:[null]}));break;
  case'console output':case'install output':line(d.args[0]);break;
  case'status':setState(d.args[0]);break;
  case'stats':stats(JSON.parse(d.args[0]));break;
  case'token expiring':case'token expired':try{const n=await api('ws');ws.send(JSON.stringify({event:'auth',args:[n.token]}))}catch{}break;
  case'daemon error':case'jwt error':line('[AuraHost] '+d.args[0]);break}};
 ws.onerror=()=>{};ws.onclose=()=>{conn('rozłączono');retry()}}
function retry(){setTimeout(connect,Math.min(30000,2000*++tries));conn('ponawianie za chwilę…')}
function initConsole(){connect();$('#clear').onclick=()=>term.replaceChildren();
 $('#cmdf').onsubmit=e=>{e.preventDefault();const c=$('#cmd').value.trim();if(!c)return;if(!ws||ws.readyState!==1)return toast('Brak połączenia z konsolą.','err');
  ws.send(JSON.stringify({event:'send command',args:[c]}));cmds.push(c);ci=cmds.length;$('#cmd').value=''};
 $('#cmd').onkeydown=e=>{if(e.key==='ArrowUp'&&ci>0)$('#cmd').value=cmds[--ci];else if(e.key==='ArrowDown'){ci=Math.min(cmds.length,ci+1);$('#cmd').value=cmds[ci]||''}}}

/* ---- pliki ---- */
let dir='/',cm=null,curFile=null,orig='',entries=[];
const IMPORTANT=['server.properties','bukkit.yml','spigot.yml','paper-global.yml','paper-world-defaults.yml'],EDIT=/\.(ya?ml|json|properties|txt|conf|cfg|toml|log|sh|md)$/i;
const join=(d,n)=>(d==='/'?'':d)+'/'+n;
async function listDir(d){dir=d;const r=await run(()=>api('files',{dir}));if(!r)return;entries=r.files.sort((a,b)=>(b.is_file?0:1)-(a.is_file?0:1)||a.name.localeCompare(b.name));renderFiles()}
function renderFiles(){const f=$('#fsearch').value.toLowerCase(),box=$('#flist');box.replaceChildren();
 const cr=$('#crumb');cr.replaceChildren();let acc='';[['/','/'],...dir.split('/').filter(Boolean).map(p=>[acc+='/'+p,p])].forEach(([p,n])=>{const a=document.createElement('a');a.textContent=n+' ';a.style.cursor='pointer';a.onclick=()=>listDir(p);cr.append(a)});
 const list=entries.filter(x=>x.name.toLowerCase().includes(f));
 if(!list.length){box.innerHTML='<div class="empty" style="border:0">Brak plików.</div>';return}
 if(dir!=='/'){const up=document.createElement('div');up.className='file';up.innerHTML='<a>⮤ ..</a>';up.firstChild.onclick=()=>listDir(dir.replace(/\/[^/]+$/,'')||'/');box.append(up)}
 list.forEach(x=>{const r=document.createElement('div');r.className='file';const a=document.createElement('a');a.textContent=(x.is_file?'':'📁 ')+x.name;
  a.onclick=()=>x.is_file?openFile(x):listDir(join(dir,x.name));
  const sz=document.createElement('span');sz.className='meta muted';sz.textContent=x.is_file?fmt(x.size):'';const dt=document.createElement('span');dt.className='meta muted';dt.textContent=new Date(x.modified_at).toLocaleString('pl-PL');
  const ac=document.createElement('span');ac.className='row';
  const b=(t,fn,c='')=>{const e=document.createElement('button');e.className='btn sm '+c;e.textContent=t;e.onclick=fn;ac.append(e)};
  b('Nazwa',async()=>{const n=prompt('Nowa nazwa:',x.name);if(n&&n!==x.name){await run(()=>api('rename_file',{dir,from:x.name,to:n}),'Zmieniono nazwę');listDir(dir)}});
  if(x.is_file)b('Pobierz',async()=>{const u=await run(()=>api('download',{file:join(dir,x.name)}));if(u)location.href=u.url});
  b('Usuń',async()=>{if(confirm('Usunąć „'+x.name+'”? Tej operacji nie można cofnąć.')){await run(()=>api('delete',{dir,name:x.name}),'Usunięto');listDir(dir)}},'danger');
  r.append(a,sz,dt,ac);box.append(r)})}
$('#fsearch').oninput=renderFiles;$('#f-ref').onclick=()=>listDir(dir);
$('#f-nd').onclick=async()=>{const n=prompt('Nazwa folderu:');if(n){await run(()=>api('mkdir',{dir,name:n}),'Folder utworzony');listDir(dir)}};
$('#f-nf').onclick=async()=>{const n=prompt('Nazwa pliku:');if(n){await run(()=>api('write',{file:join(dir,n),content:''}),'Plik utworzony');listDir(dir)}};
$('#f-up').onclick=()=>$('#upin').click();
$('#upin').onchange=async e=>{const f=e.target.files[0];if(!f)return;const u=await run(()=>api('upload'));if(!u)return;
 try{const fd=new FormData();fd.append('files',f);const r=await fetch(u.url+'&directory='+encodeURIComponent(dir),{method:'POST',body:fd});if(!r.ok)throw 0;toast('Plik przesłany');listDir(dir)}
 catch{toast('Przesyłanie nie powiodło się. Sprawdź, czy Wings zezwala na to źródło (CORS / allowed_origins).','err')}e.target.value=''};
async function openFile(x){if(!EDIT.test(x.name))return toast('Ten typ pliku nie jest edytowalny w przeglądarce – użyj „Pobierz”.','err');
 if(IMPORTANT.includes(x.name)&&!confirm('To ważny plik konfiguracyjny ('+x.name+'). Błędna zmiana może uniemożliwić start serwera. Otworzyć do edycji?'))return;
 const r=await run(()=>api('read',{file:join(dir,x.name)}));if(!r)return;curFile=join(dir,x.name);orig=r.content;$('#edname').textContent=curFile;
 const mode=/\.ya?ml$/i.test(x.name)?'yaml':/\.json$/i.test(x.name)?{name:'javascript',json:true}:/\.(properties|cfg|conf)$/i.test(x.name)?'properties':/\.toml$/i.test(x.name)?'toml':/\.sh$/i.test(x.name)?'shell':'text/plain';
 $('#ed').classList.add('on');if(!cm)cm=CodeMirror.fromTextArea($('#edta'),{lineNumbers:true,theme:'material-darker',indentUnit:2});cm.setOption('mode',mode);cm.setValue(orig);setTimeout(()=>cm.refresh(),50)}
$('#edsave').onclick=async()=>{await run(()=>api('write',{file:curFile,content:cm.getValue()}),'Zapisano');orig=cm.getValue()};
$('#edrev').onclick=()=>cm.setValue(orig);
$('#edclose').onclick=()=>{if(cm.getValue()!==orig&&!confirm('Masz niezapisane zmiany. Zamknąć?'))return;$('#ed').classList.remove('on')};

/* ---- kopie zapasowe ---- */
async function loadBackups(){const r=await run(()=>api('backups'));if(!r)return;$('#bklim').textContent=r.backups.length+' / '+r.max;const b=$('#bklist');b.replaceChildren();
 if(!r.backups.length){b.innerHTML='<div class="empty">Brak kopii zapasowych.</div>';return}
 const t=document.createElement('div');t.className='card tw';t.innerHTML='<table><thead><tr><th>Nazwa</th><th>Data</th><th>Rozmiar</th><th></th></tr></thead><tbody></tbody></table>';
 r.backups.forEach(k=>{const tr=document.createElement('tr');[k.name,new Date(k.created_at).toLocaleString('pl-PL'),k.completed_at?fmt(k.bytes):'tworzenie…'].forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.append(td)});
  const td=document.createElement('td');td.className='row';const bt=(n,fn,c='')=>{const e=document.createElement('button');e.className='btn sm '+c;e.textContent=n;e.disabled=!k.completed_at;e.onclick=fn;td.append(e)};
  bt('Pobierz',async()=>{const u=await run(()=>api('backup_download',{uuid:k.uuid}));if(u)location.href=u.url});
  bt('Przywróć',async()=>{if(confirm('Przywrócenie nadpisze pliki serwera. Serwer zostanie zatrzymany. Kontynuować?')){await run(()=>api('backup_restore',{uuid:k.uuid}),'Przywracanie rozpoczęte')}});
  bt('Usuń',async()=>{if(confirm('Usunąć kopię „'+k.name+'”?')){await run(()=>api('backup_delete',{uuid:k.uuid}),'Usunięto');loadBackups()}},'danger');
  tr.append(td);t.querySelector('tbody').append(tr)});b.append(t)}
$('#bkc').onclick=async()=>{await run(()=>api('backup_create',{name:$('#bkn').value}),'Tworzenie kopii rozpoczęte');$('#bkn').value='';setTimeout(loadBackups,1500)};

/* ---- bazy danych ---- */
async function loadDbs(){const r=await run(()=>api('databases'));if(!r)return;$('#dblim').textContent=r.databases.length+' / '+r.max;const b=$('#dblist');b.replaceChildren();
 if(!r.databases.length){b.innerHTML='<div class="empty">Brak baz danych.</div>';return}
 r.databases.forEach(d=>{const c=document.createElement('div');c.className='card';const h=document.createElement('div');h.className='row';h.style.justifyContent='space-between';
  const n=document.createElement('b');n.textContent=d.name;const del=document.createElement('button');del.className='btn sm danger';del.textContent='Usuń';del.onclick=async()=>{if(confirm('Usunąć bazę „'+d.name+'”? Dane zostaną utracone.')){await run(()=>api('db_delete',{db:d.id}),'Usunięto');loadDbs()}};h.append(n,del);
  const i=document.createElement('p');i.className='muted';i.textContent='Host: '+d.host.address+' · Port: '+d.host.port+' · Login: '+d.username;
  const pw=document.createElement('button');pw.className='btn sm';pw.textContent='Pokaż hasło';pw.onclick=()=>{pw.textContent=pw.textContent==='Pokaż hasło'?(d.password||'niedostępne'):'Pokaż hasło'};c.append(h,i,pw);b.append(c)})}
$('#dbc').onclick=async()=>{await run(()=>api('db_create',{name:$('#dbn').value}),'Baza utworzona');$('#dbn').value='';loadDbs()};

openTab((location.hash||'#console').slice(1).replace(/^(versions|schedules|subusers|network)$/,'$1'));
