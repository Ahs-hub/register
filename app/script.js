const $ = (s) => document.querySelector(s);
const state = { editing: null, toastTimer: null };
const esc = (v) => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
async function api(url, options={}) {
  const headers = {'Accept':'application/json', ...(options.headers||{})};
  if (options.body) { headers['Content-Type']='application/json'; headers['X-CSRF-Token']=window.APP_CSRF; }
  const response = await fetch(url,{...options,headers});
  const data = await response.json().catch(()=>({error:'Unexpected server response.'}));
  if (!response.ok) throw new Error(data.error || `Request failed (${response.status})`);
  return data;
}
function toast(message,error=false){const el=$('#toast');el.textContent=message;el.className='toast show'+(error?' error':'');clearTimeout(state.toastTimer);state.toastTimer=setTimeout(()=>el.className='toast',3200);}
function switchTab(tab){document.querySelectorAll('.tab').forEach(b=>b.classList.toggle('active',b.dataset.tab===tab));document.querySelectorAll('.tab-panel').forEach(p=>p.classList.toggle('active',p.id===`panel-${tab}`));if(tab==='all')loadAll();}
document.querySelectorAll('.tab').forEach(b=>b.addEventListener('click',()=>switchTab(b.dataset.tab)));
function renderCards(customers,container){
 if(!customers.length){container.innerHTML='<div class="empty-state"><b>No matching customers</b><span>Try another name or identity number.</span></div>';return;}
 container.innerHTML=customers.map(c=>`<article class="customer-card"><div><div class="customer-name">${esc(c.first_name)} ${esc(c.surname)}</div><div class="id-number">${esc(c.identity_number)}</div></div><div class="row-actions"><button class="small-btn" data-copy="${esc(c.identity_number)}">Copy ID</button><button class="small-btn" data-edit="${c.id}">Edit</button><button class="small-btn danger" data-delete="${c.id}">Delete</button></div></article>`).join('');
}
function tableHtml(customers){
 if(!customers.length)return '<div class="empty-state"><b>No customers found</b><span>Register a customer or change your filter.</span></div>';
 return `<table class="customer-table"><thead><tr><th>Customer</th><th>Identity number</th><th>Actions</th></tr></thead><tbody>${customers.map(c=>`<tr><td class="customer-name">${esc(c.first_name)} ${esc(c.surname)}</td><td class="id-number">${esc(c.identity_number)}</td><td><div class="row-actions"><button class="small-btn" data-copy="${esc(c.identity_number)}">Copy</button><button class="small-btn" data-edit="${c.id}">Edit</button><button class="small-btn danger" data-delete="${c.id}">Delete</button></div></td></tr>`).join('')}</tbody></table>`;
}
async function searchCustomers(){const q=$('#findQuery').value.trim();if(!q){toast('Enter a name or identity number to search.',true);return;}const box=$('#findResults');box.innerHTML='<div class="empty-state">Searching…</div>';try{const d=await api(`/index.php?api=customers&q=${encodeURIComponent(q)}`);renderCards(d.customers,box);}catch(e){box.innerHTML=`<div class="empty-state">${esc(e.message)}</div>`;}}
async function loadAll(){const q=$('#allQuery').value.trim();try{const d=await api(`/index.php?api=all&q=${encodeURIComponent(q)}`);$('#allCount').textContent=`${d.customers.length} customer${d.customers.length===1?'':'s'}`;$('#allResults').innerHTML=tableHtml(d.customers);}catch(e){$('#allResults').innerHTML=`<div class="empty-state">${esc(e.message)}</div>`;}}
$('#findBtn').addEventListener('click',searchCustomers);
$('#findQuery').addEventListener('keydown',e=>{if(e.key==='Enter')searchCustomers();});
let allTimer;$('#allQuery').addEventListener('input',()=>{clearTimeout(allTimer);allTimer=setTimeout(loadAll,220);});
$('#customerForm').addEventListener('submit',async e=>{e.preventDefault();const payload={identity_number:$('#identity').value.trim(),first_name:$('#firstName').value.trim(),surname:$('#surname').value.trim()};const id=state.editing;try{const d=await api(id?`/index.php?api=customers&id=${id}`:'/index.php?api=customers',{method:id?'PUT':'POST',body:JSON.stringify(payload)});toast(d.message);resetForm();switchTab('all');}catch(err){toast(err.message,true);}});
function resetForm(){state.editing=null;$('#customerForm').reset();$('#customerId').value='';$('#formTitle').textContent='Register a customer';$('#formSubtitle').textContent='Add a new customer to your directory.';$('#saveBtn').textContent='Register customer';$('#cancelEdit').hidden=true;}
$('#cancelEdit').addEventListener('click',resetForm);
document.addEventListener('click',async e=>{
 const copy=e.target.closest('[data-copy]');if(copy){try{await navigator.clipboard.writeText(copy.dataset.copy);toast('Identity number copied.');}catch{toast('Clipboard permission was denied.',true);}return;}
 const edit=e.target.closest('[data-edit]');if(edit){const id=Number(edit.dataset.edit);try{const d=await api(`/index.php?api=all&q=`);const c=d.customers.find(x=>Number(x.id)===id);if(!c){toast('Customer not found.',true);return;}state.editing=id;$('#identity').value=c.identity_number;$('#firstName').value=c.first_name;$('#surname').value=c.surname;$('#formTitle').textContent='Edit customer';$('#formSubtitle').textContent='Update this customer record.';$('#saveBtn').textContent='Save changes';$('#cancelEdit').hidden=false;switchTab('register');}catch(err){toast(err.message,true);}return;}
 const del=e.target.closest('[data-delete]');if(del){if(!confirm('Delete this customer record? This cannot be undone.'))return;try{const d=await api(`/index.php?api=customers&id=${del.dataset.delete}`,{method:'DELETE',body:'{}'});toast(d.message);if($('#panel-find').classList.contains('active'))searchCustomers();if($('#panel-all').classList.contains('active'))loadAll();}catch(err){toast(err.message,true);}}
});
