function toggleTheme(){
  const d=document.documentElement;d.dataset.theme=d.dataset.theme==='dark'?'light':'dark';
  try{localStorage.setItem('rw-theme',d.dataset.theme)}catch(e){}
}
/* show the fields of the chosen publication type only, and toggle 'required' with them */
function syncType(){
  const r=document.querySelector('input[name=ptype]:checked'),t=(r||{}).value;
  const xf=document.getElementById('xfill');if(xf&&r)xf.hidden=r.dataset.group!=='pub';
  document.querySelectorAll('[data-type]').forEach(box=>{
    const on=box.dataset.type===t;box.hidden=!on;
    box.querySelectorAll('[data-req]').forEach(i=>i.required=on);
    box.querySelectorAll('input,select,textarea').forEach(i=>i.disabled=!on);
  });
}
document.addEventListener('change',e=>{if(e.target.name==='ptype')syncType()});
document.addEventListener('DOMContentLoaded',()=>{
  if(document.querySelector('input[name=ptype]'))syncType();
  /* reviewer decision: comment mandatory for return / reject */
  document.querySelectorAll('form.decide button[name=decision]').forEach(b=>b.addEventListener('click',e=>{
    const f=b.form,c=f.querySelector('textarea[name=comment]');
    if(b.value!=='forward'&&!c.value.trim()){e.preventDefault();c.focus();c.placeholder='A comment is required to return or reject.';c.style.borderColor='#b91c1c';return}
    const label={forward:'Approve and forward',return_faculty:'Return to faculty',return_prev:'Send back to the previous level',reject:'REJECT (final)'}[b.value];
    if(!confirm(label+'?\n\nThis decision is permanently recorded in the audit trail.'))e.preventDefault();
  }));
  /* table quick search */
  document.querySelectorAll('[data-search]').forEach(inp=>inp.addEventListener('input',()=>{
    const q=inp.value.toLowerCase();document.querySelectorAll(inp.dataset.search+' tbody tr').forEach(tr=>tr.hidden=!tr.innerText.toLowerCase().includes(q));
  }));
  /* select-all for bulk */
  const all=document.getElementById('chkAll');
  if(all)all.addEventListener('change',()=>document.querySelectorAll('input[name="ids[]"]').forEach(c=>c.checked=all.checked));
});

/* ---------------- Crossref (DOI) helpers ---------------- */
function cleanDoi(d){return (d||'').trim().replace(/^https?:\/\/(dx\.)?doi\.org\//i,'').replace(/^doi:\s*/i,'')}
function esc(v){return String(v??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]))}
function txt(h){const d=document.createElement('div');d.innerHTML=h||'';return d.textContent.trim()}
async function xrefFetch(doi){
  doi=cleanDoi(doi);if(!/^10\.\d{4,9}\//.test(doi))throw new Error('That does not look like a DOI (it should start with 10.)');
  const r=await fetch('https://api.crossref.org/works/'+encodeURIComponent(doi));
  if(!r.ok)throw new Error('DOI not found on Crossref');return (await r.json()).message;
}
function xrefMap(m){
  const type={'journal-article':'journal','proceedings-article':'conf','book-chapter':'chapter','book':'book','monograph':'book','edited-book':'book','reference-book':'book'}[m.type]||'journal';
  const dp=((m['published-print']||m['published-online']||m.issued||{})['date-parts']||[[]])[0];
  return {type,title:txt((m.title||[])[0]),authors:(m.author||[]).map(a=>[a.given,a.family].filter(Boolean).join(' ')||a.name).join(', '),
    container:txt((m['container-title']||[])[0]),issn:(m.ISSN||[])[0]||'',isbn:(m.ISBN||[])[0]||'',publisher:m.publisher||'',
    volume:m.volume||'',issue:m.issue||'',page:m.page||'',year:dp[0]||'',ym:dp[0]?dp[0]+'-'+String(dp[1]||1).padStart(2,'0'):'',
    doi:'https://doi.org/'+m.DOI,event:(m.event||{}).name||'',location:(m.event||{}).location||'',crType:m.type};
}
async function xrefFill(){
  const box=document.getElementById('xfill'),msg=box.querySelector('.xmsg'),doi=box.querySelector('input').value;
  msg.className='xmsg muted';msg.textContent='Looking up the DOI on Crossref…';
  try{
    const x=xrefMap(await xrefFetch(doi));
    const radio=document.querySelector('input[name=ptype][value='+x.type+']');if(radio){radio.checked=true;syncType()}
    const map={
      journal:{title:x.title,authors:x.authors,journal:x.container,issn:x.issn,publisher:x.publisher,pages:x.page?'pp. '+x.page:'',issue:x.issue?'Issue '+x.issue:'',volume:x.volume?'Vol. '+x.volume:'',published:x.ym,doi:x.doi},
      conf:{title:x.title,authors:x.authors,conference:x.event||x.container,proceedings:x.container,isbn:x.isbn||x.issn,publisher:x.publisher,published:x.ym,pages:x.page?'pp. '+x.page:'',doi:x.doi,venue:x.location},
      chapter:{book:x.container,chapter:x.title,authors:x.authors,publisher:x.publisher,isbn:x.isbn,published:x.ym,pages:x.page?'pp. '+x.page:'',doi:x.doi},
      book:{title:x.title,authors:x.authors,publisher:x.publisher,isbn:x.isbn,published:x.ym,doi:x.doi}}[x.type]||{};
    let n=0;
    for(const [k,v] of Object.entries(map)){const el=document.querySelector(`[name="f[${x.type}][${k}]"]`);if(el&&v){el.value=v;el.classList.add('autofilled');n++}}
    msg.className='xmsg ok';msg.innerHTML=`✓ Found “${esc(x.title)}” (${esc(x.crType)}). Filled <b>${n}</b> fields — please check them and complete indexing, quartile and the remaining fields.`;
  }catch(e){msg.className='xmsg bad';msg.textContent='✖ '+e.message+'. You can still fill the form manually.'}
}
function sim(a,b){const t=s=>new Set(txt(s).toLowerCase().replace(/[^a-z0-9 ]/g,' ').split(/\s+/).filter(w=>w.length>2));const A=t(a),B=t(b);if(!A.size||!B.size)return 0;let i=0;A.forEach(w=>{if(B.has(w))i++});return Math.round(100*i/Math.max(A.size,B.size))}
async function xrefVerify(el){
  const out=el.querySelector('.xout');out.innerHTML='<span class="muted">Checking the DOI against Crossref…</span>';
  try{
    const x=xrefMap(await xrefFetch(el.dataset.doi));
    const ts=sim(el.dataset.title,x.title),vs=x.container||x.event?sim(el.dataset.venue,x.container+' '+x.event):null;
    const issnOk=!el.dataset.issn||[x.issn,x.isbn].concat([]).some(v=>v&&v.replace(/\W/g,'')===el.dataset.issn.replace(/\W/g,''));
    const auN=(el.dataset.authors.match(/,/g)||[]).length+1,crN=x.authors?x.authors.split(',').length:0;
    const row=(lab,ok,val)=>`<tr><td>${ok===null?'➖':ok?'✅':'⚠️'}</td><td>${lab}</td><td class="muted">${val}</td></tr>`;
    const rows=[row('DOI resolves on Crossref',true,esc(x.crType)),row('Title match',ts>=80,ts+'% similar'),
      row('Journal / venue',vs===null?null:vs>=60,esc(x.container||x.event||'—')),
      row('Year',!el.dataset.year||String(x.year)===el.dataset.year,'Crossref: '+(x.year||'—')+' · entered: '+(el.dataset.year||'—')),
      row('ISSN / ISBN',issnOk,esc(x.issn||x.isbn||'—')),row('Author count',!crN||Math.abs(auN-crN)<=1,'Crossref: '+crN+' · entered: '+auN)];
    const bad=rows.filter(r=>r.includes('⚠️')).length;
    out.innerHTML=`<div class="alert ${bad?'':'ok'}" style="margin:0 0 .6rem">${bad?'⚠ '+bad+' item(s) differ from the official DOI record — check before approving.':'✓ Entered details match the official DOI record.'}</div><table class="xtbl">${rows.join('')}</table>`;
  }catch(e){out.innerHTML='<div class="alert bad" style="margin:0">✖ '+e.message+'. The DOI may be wrong, or Crossref is unreachable from this network.</div>'}
}
document.addEventListener('DOMContentLoaded',()=>{const x=document.getElementById('xref');if(x)xrefVerify(x)});

/* ---------- UI helpers: dropdowns, password tools, copy ---------- */
document.addEventListener('click',e=>{document.querySelectorAll('details.dd[open]').forEach(d=>{if(!d.contains(e.target))d.removeAttribute('open')})});
function togglePw(btn){const i=btn.parentElement.querySelector('input');i.type=i.type==='password'?'text':'password';btn.textContent=i.type==='password'?'Show':'Hide'}
function pwStrength(inp){const v=inp.value;let s=0;if(v.length>=8)s++;if(v.length>=12)s++;if(/[A-Z]/.test(v)&&/[a-z]/.test(v))s++;if(/\d/.test(v))s++;if(/[^A-Za-z0-9]/.test(v))s++;
  const bar=document.getElementById('pwbar');if(!bar)return;bar.style.width=(s*20)+'%';bar.style.background=['#c21b27','#c21b27','#d97706','#d97706','#15803d','#15803d'][s];
  const l=document.getElementById('pwlab');if(l)l.textContent=['Too short','Weak','Fair','Good','Strong','Very strong'][s]}
function copyText(t,btn){navigator.clipboard.writeText(t).then(()=>{if(btn){const o=btn.innerHTML;btn.textContent='✓ Copied';setTimeout(()=>btn.innerHTML=o,1500)}})}
