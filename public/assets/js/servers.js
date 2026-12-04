const fmt=b=>b>=1073741824?(b/1073741824).toFixed(1)+' GB':(b/1048576).toFixed(0)+' MB';
async function call(id,action,data={}){const r=await fetch('/api/server.php',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF':window.CSRF},body:JSON.stringify({id,action,...data})});const j=await r.json().catch(()=>({error:'Błąd odpowiedzi'}));if(!r.ok)throw new Error(j.error||'Błąd');return j}
function toast(m,t=''){const d=document.createElement('div');d.className='toast '+t;d.textContent=m;document.getElementById('toasts').append(d);setTimeout(()=>d.remove(),4000)}
async function load(card){const id=+card.dataset.id;try{const o=await call(id,'overview');const st=card.querySelector('.st');
 st.textContent=o.status==='suspended'?'zawieszony':o.state;st.className='pill st '+(o.status==='suspended'?'suspended':o.state);
 card.querySelector('.addr').textContent='Adres: '+(o.ip?o.ip+':'+o.port:'–');
 if(o.res&&o.limits){const set=(c,txt,p)=>{card.querySelector('.'+c).textContent=txt;card.querySelector('.'+c+'b').style.width=Math.min(100,p)+'%'};
  set('ram',fmt(o.res.memory_bytes)+' / '+o.limits.memory+' MB',o.res.memory_bytes/1048576/o.limits.memory*100);
  set('cpu',o.res.cpu_absolute.toFixed(0)+'% / '+o.limits.cpu+'%',o.res.cpu_absolute/o.limits.cpu*100);
  set('disk',fmt(o.res.disk_bytes)+' / '+o.limits.disk+' MB',o.res.disk_bytes/1048576/o.limits.disk*100)}
}catch(e){card.querySelector('.st').textContent='błąd';card.querySelector('.addr').textContent=e.message}}
document.querySelectorAll('.srv').forEach(c=>{load(c);setInterval(()=>load(c),10000);
 c.querySelectorAll('[data-p]').forEach(b=>b.onclick=async()=>{const s=b.dataset.p;if(s==='stop'&&!confirm('Zatrzymać serwer?'))return;if(s==='restart'&&!confirm('Zrestartować serwer?'))return;
  try{await call(+c.dataset.id,'power',{signal:s});toast('Wysłano: '+s.toUpperCase());setTimeout(()=>load(c),1500)}catch(e){toast(e.message,'err')}})});
