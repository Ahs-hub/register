const $ = (id) => document.getElementById(id);
let customers = [];
let toastTimer;

async function api(action, extra = {}) {
  const response = await fetch('index.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify({action, csrf: window.APP_CSRF, ...extra})
  });
  const data = await response.json();
  if (!response.ok || !data.success) throw new Error(data.message || 'Something went wrong.');
  return data;
}

function notify(message) {
  const el = $('toast');
  el.textContent = message;
  el.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.classList.remove('show'), 2400);
}

async function loadCustomers() {
  try {
    const response = await fetch('index.php?action=list', {cache: 'no-store'});
    const data = await response.json();
    customers = data.customers || [];
    $('totalCount').textContent = customers.length;
    render();
    renderAllCustomers();
  } catch {
    $('results').innerHTML = '<div class="empty-state"><strong>Unable to load records</strong><p>Check that PHP can access the data folder.</p></div>';
  }
}

function safeText(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
}

function customerCards(list) {
  if (!list.length) return '<div class="empty-state"><div class="empty-symbol">⌕</div><strong>No customers found</strong><p>Try another name or a different part of the identity number.</p></div>';
  return list.map(c => `
    <article class="customer-card">
      <div class="customer-main">
        <div class="customer-name">
            ${safeText(c.first_name)} ${safeText(c.surname)}
            ${String(c.nickname || '').trim()
            ? `<span class="customer-nickname">(${safeText(c.nickname.trim())})</span>`
            : ''}
        </div>
        <div class="customer-id">${safeText(c.identity_number)}</div>
      </div>
      <div class="card-actions">
        <button class="copy-button" type="button" data-copy="${safeText(c.identity_number)}">Copy ID</button>
        <button class="icon-button" type="button" title="Edit customer" aria-label="Edit customer" data-edit="${safeText(c.record_id)}">✎</button>
        <button class="icon-button" type="button" title="Delete customer" aria-label="Delete customer" data-delete="${safeText(c.record_id)}">×</button>
      </div>
    </article>`).join('');
}

function render() {
  const query = $('searchInput').value.trim().toLocaleLowerCase();
  const resultSection = $('searchResultsSection');
  if (!query) {
    resultSection.classList.add('hidden');
    $('results').innerHTML = '';
    $('resultCount').textContent = '0 results';
    return;
  }
  resultSection.classList.remove('hidden');
  const matches = customers.filter(c => {
    const first = String(c.first_name || '').toLocaleLowerCase();
    const surname = String(c.surname || '').toLocaleLowerCase();
    const nickname = String(c.nickname || '').toLocaleLowerCase();
    const id = String(c.identity_number || '').toLocaleLowerCase();
    return first.includes(query) || surname.includes(query) || nickname.includes(query) || id.includes(query);
  });
  $('resultCount').textContent = `${matches.length} ${matches.length === 1 ? 'result' : 'results'}`;
  $('results').innerHTML = matches.length ? customerCards(matches) : `<div class="empty-state"><div class="empty-symbol">⌕</div><strong>No matching customers found</strong><p>Try another name or a different part of the identity number.</p></div>`;
}

function renderAllCustomers() {
  $('allCount').textContent = `${customers.length} ${customers.length === 1 ? 'customer' : 'customers'}`;
  $('allResults').innerHTML = customers.length ? customerCards(customers) : '<div class="empty-state"><div class="empty-symbol">▤</div><strong>No customers saved yet</strong><p>Register your first customer in the Register customer section.</p></div>';
}


document.querySelectorAll('.tab-button').forEach(button => button.addEventListener('click', () => {
  document.querySelectorAll('.tab-button').forEach(item => item.classList.toggle('active', item === button));
  document.querySelectorAll('.tab-section').forEach(section => section.classList.toggle('hidden', section.id !== button.dataset.section));
}));

$('searchInput').addEventListener('input', render);
$('clearSearch').addEventListener('click', () => {$('searchInput').value = ''; render(); $('searchInput').focus();});
document.querySelectorAll('.hint').forEach(btn => btn.addEventListener('click', () => {$('searchInput').value = btn.dataset.query; render(); $('searchInput').focus();}));

document.addEventListener('click', async (event) => {
  const copy = event.target.closest('[data-copy]');
  const edit = event.target.closest('[data-edit]');
  const del = event.target.closest('[data-delete]');
  if (copy) {
    try { await navigator.clipboard.writeText(copy.dataset.copy); notify('Identity number copied.'); }
    catch { notify('Clipboard access unavailable. Select and copy the number manually.'); }
  }
  if (edit) {
    const c = customers.find(item => item.record_id === edit.dataset.edit);
    if (!c) return;
    $('editId').value = c.record_id;
    $('identityNumber').value = c.identity_number;
    $('firstName').value = c.first_name;
    $('surname').value = c.surname; 
    $('nickname').value = c.nickname || '';
    $('formTitle').textContent = 'Edit customer';
    $('saveButton').innerHTML = 'Save changes';
    $('cancelEdit').classList.remove('hidden');
    // Select Register customer tab
    document.querySelector('[data-section="registerSection"]').click();
    $('identityNumber').focus();
    $('customerForm').scrollIntoView({behavior:'smooth', block:'center'});
  }
  if (del) {
    const c = customers.find(item => item.record_id === del.dataset.delete);
    if (!c || !confirm(`Delete ${c.first_name} ${c.surname} from the customer directory?`)) return;
    try { const result = await api('delete', {record_id: c.record_id}); notify(result.message); await loadCustomers(); }
    catch (error) { notify(error.message); }
  }
});

function resetForm() {
  $('customerForm').reset();
  $('editId').value = '';
  $('formTitle').textContent = 'Add a customer';
  $('saveButton').innerHTML = '<span>＋</span> Save customer';
  $('cancelEdit').classList.add('hidden');
}
$('cancelEdit').addEventListener('click', resetForm);

$('customerForm').addEventListener('submit', async (event) => {
  event.preventDefault();
  const payload = {
    id: $('identityNumber').value.trim(),
    first_name: $('firstName').value.trim(),
    surname: $('surname').value.trim(),
    nickname: $('nickname').value.trim(),
    edit_id: $('editId').value
  };
  try {
    const result = await api('save', payload);
    notify(result.message);
    resetForm();
    await loadCustomers();
  } catch (error) { notify(error.message); }
});

loadCustomers();
