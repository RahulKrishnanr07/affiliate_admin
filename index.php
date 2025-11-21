<?php
session_start();
if (empty($_SESSION['af_csrf_token'])) {
    $_SESSION['af_csrf_token'] = bin2hex(random_bytes(24));
}
$csrfToken = $_SESSION['af_csrf_token'];

function h($s) { return htmlspecialchars($s ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>Affiliate — Admin</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">

  <style>
    body { background:#f6f8fa; }
    .card { margin-bottom:1rem; }
    .invalid-feedback { display:block; }
    .toast-container { position: fixed; right: 1rem; top: 1rem; z-index: 1200; }
    .json-output { background:#fff; padding:.75rem; border-radius:.25rem; border:1px solid #e6e6e6; max-height:360px; overflow:auto;}
  </style>
</head>
<body>
<div class="container py-4">

  <div class="d-flex mb-3 align-items-center">
    <h2 class="me-auto">Affiliate Admin</h2>
    <div class="text-muted">Sales & Commisions</div>
  </div>

  <div class="row">
    <!-- Left column: forms -->
    <div class="col-lg-5">

      <!-- Create User -->
      <div class="card">
        <div class="card-body">
          <h5>Create user</h5>
          <form id="formCreateUser" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>" />
            <div class="mb-2">
              <label class="form-label">Name</label>
              <input name="name" class="form-control" />
              <div class="invalid-feedback d-none"></div>
            </div>
            <div class="mb-2">
              <label class="form-label">Email</label>
              <input name="email" type="email" class="form-control" autocomplete="off" />
              <div class="invalid-feedback d-none"></div>
            </div>
            <div class="mb-2">
              <label class="form-label">Password</label>
              <input name="password" type="password" class="form-control" autocomplete="new-password" />
              <div class="invalid-feedback d-none"></div>
            </div>

            <div class="mb-2">
              <label class="form-label">Parent (referrer)</label>
              <select name="parent_id" id="create_parent_id" class="form-select">
                <option value="">-- none --</option>
              </select>
            </div>

            <div class="d-flex gap-2">
              <button class="btn btn-primary" type="submit">Create</button>
              <button id="btnClearCreate" type="button" class="btn btn-outline-secondary">Clear</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Record Sale -->
      <div class="card">
        <div class="card-body">
          <h5>Record sale</h5>
          <form id="formRecordSale" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>" />
            <div class="mb-2">
              <label class="form-label">Buyer</label>
              <select id="sale_user_id" name="user_id" class="form-select"></select>
              <div class="invalid-feedback d-none"></div>
            </div>
            <div class="mb-2">
              <label class="form-label">Amount</label>
              <input name="amount" type="text" class="form-control" />
              <div class="invalid-feedback d-none"></div>
            </div>

            <div class="d-flex gap-2">
              <button class="btn btn-success" type="submit">Record Sale</button>
              <button id="btnClearSale" type="button" class="btn btn-outline-secondary">Clear</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Bulk-->
      <div class="card">
        <div class="card-body">
          <h5>Bulk Data & Clear DB (For Testing)</h5>

          <div class="mb-2">
            <label class="form-label">Create users (count)</label>
            <select id="bulkUserCount" class="form-select"></select>
          </div>

          <div class="d-grid gap-2">
            <button id="btnBulkCreate" class="btn btn-dark">Bulk create</button>
            <button id="btnClearDB" class="btn btn-danger">Clear database</button>
          </div>

        </div>
      </div>

    </div>

    <!-- Right column: lists -->
    <div class="col-lg-7">
      <div class="card">
        <div class="card-body">
          <div class="d-flex mb-2">
            <h5 class="me-auto">Users</h5>
            <button id="btnReloadUsers" class="btn btn-sm btn-outline-primary">Reload</button>
          </div>

          <div class="table-responsive">
            <table id="tblUsers" class="table table-sm table-hover">
              <thead>
                <tr>
                  <th>#</th><th>Name</th><th>Parent</th><th>Sales</th><th>Distributed</th><th>Earned</th><th>Wallet Balance<br/>(Sales - Dist + Earned)</th><th></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>

        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <div class="d-flex mb-2">
            <h5 class="me-auto">Sales history</h5>
            <div class="input-group input-group-sm w-50">
              <input id="searchOrder" class="form-control" placeholder="order id or buyer name" />
              <button id="btnFetchSales" class="btn btn-outline-secondary">Fetch</button>
            </div>
          </div>

          <div class="table-responsive">
            <table id="tblSales" class="table table-sm table-hover">
              <thead>
                <tr><th>#</th><th>Order</th><th>Buyer</th><th>Amount</th><th>Commission</th><th>Net</th><th>Actions</th></tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>

          <div class="mt-3">
            <h6>Selected sale payouts / commission log</h6>
            <div id="salePayouts" class="json-output">Select a sale to view payouts or click Commission Log</div>
            <div class="mt-2 d-flex gap-2">
              <button id="btnCommissionLog" class="btn btn-sm btn-outline-primary">Commission Log</button>
            </div>
          </div>

        </div>
      </div>

    </div>
  </div>

</div>

<!-- Confirm modal -->
<div class="modal fade" id="confirmModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header"><h5 id="confirmTitle">Confirm</h5><button class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body" id="confirmBody"></div>
      <div class="modal-footer">
        <button id="confirmCancel" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button id="confirmOk" class="btn btn-primary">OK</button>
      </div>
    </div>
  </div>
</div>

<!-- Toast container -->
<div class="toast-container"></div>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<script>

function escapeHtml(s){ if(s==null) return ''; return String(s).replace(/[&<>"]/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[m])); }
function showToast(message, kind='success'){
  const id = 't'+Date.now();
  const bg = kind==='error' ? 'bg-danger text-white' : 'bg-success text-white';
  const $t = $(`
    <div id="${id}" class="toast ${bg}" role="alert" aria-live="assertive" aria-atomic="true" data-bs-delay="4000">
      <div class="d-flex">
        <div class="toast-body">${escapeHtml(message)}</div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
      </div>
    </div>
  `);
  $('.toast-container').append($t);
  const bs = new bootstrap.Toast(document.getElementById(id));
  bs.show();
  $('#' + id).on('hidden.bs.toast', function(){ $(this).remove(); });
}


function ajaxPost(payload, onSuccess, onFail){
  $.ajax({
    url: 'actions.php',
    method: 'POST',
    data: payload,
    dataType: 'json'
  }).done(function(res){
    if (!res) { showToast('Empty response','error'); if(onFail) onFail(); return; }
    if (!res.success) { showToast(res.message || 'Error','error'); if(onFail) onFail(res); return; }
    onSuccess(res);
  }).fail(function(xhr,status,err){
    showToast('Request failed: '+status,'error');
    if(onFail) onFail();
  });
}


for (let i=1;i<=100;i++) $('#bulkUserCount').append(`<option value="${i}">${i}</option>`);


function loadUsers(){
  ajaxPost({action:'get_users'}, function(res){
    const users = res.data||[];
    const $tbody = $('#tblUsers tbody').empty();
    const $parent = $('#create_parent_id').empty().append('<option value="">-- none --</option>');
    const $saleSel = $('#sale_user_id').empty().append('<option value="">-- select buyer --</option>');

    users.forEach(function(u, idx){
      $parent.append(`<option value="${u.id}">${escapeHtml(u.name)}</option>`);
      $saleSel.append(`<option value="${u.id}">${escapeHtml(u.name)}</option>`);

      $tbody.append(`<tr>
        <td>${idx+1}</td>
        <td>${escapeHtml(u.name)}</td>
        <td>${escapeHtml(u.parent_name||'')}</td>
        <td>${u.total_sales}</td>
        <td>${u.total_commission_distributed}</td>
        <td>${u.total_commission_earned}</td>
        <td>${u.wallet_balance} <small class="text-muted d-block">(Sales - Dist + Earned)</small></td>
        <td><button class="btn btn-sm btn-danger btnDeleteUser" data-id="${u.id}" data-name="${escapeHtml(u.name)}">Delete</button></td>
      </tr>`);
    });
  });
}


function loadSales(){
  const q = $('#searchOrder').val()||'';
  ajaxPost({action:'get_sales', q:q}, function(res){
    const rows = res.data||[];
    const $tbody = $('#tblSales tbody').empty();
    rows.forEach(function(s, idx){
      $tbody.append(`<tr>
        <td>${idx+1}</td>
        <td>${escapeHtml(s.order_id)}</td>
        <td>${escapeHtml(s.buyer_name)}</td>
        <td>${s.amount}</td>
        <td>${s.total_commission}</td>
        <td>${s.net_amount}</td>
        <td><button class="btn btn-sm btn-outline-secondary btnViewPayouts" data-id="${s.id}">View</button></td>
      </tr>`);
    });
  });
}


function setFieldError($el, message){
  $el.addClass('is-invalid');
  let $fb = $el.next('.invalid-feedback');
  if (!$fb.length) { $fb = $('<div class="invalid-feedback"></div>').insertAfter($el); }
  $fb.text(message).removeClass('d-none');
}
function clearFieldError($el){ $el.removeClass('is-invalid'); $el.next('.invalid-feedback').remove(); }
$(document).on('input change', 'input, select', function(){ clearFieldError($(this)); });


$('#formCreateUser').submit(function(e){
  e.preventDefault();
  const $form = $(this);
  const name = $form.find('[name=name]').val().trim();
  const email = $form.find('[name=email]').val().trim();
  const pass = $form.find('[name=password]').val().trim();
  const parent_id = $form.find('[name=parent_id]').val();
  const csrf_token = $form.find('[name=csrf_token]').val();

  let ok = true;
  if (name === '') { setFieldError($form.find('[name=name]'), 'Name required'); ok=false; }
  if (email === '') { setFieldError($form.find('[name=email]'), 'Email required'); ok=false; }
  else {
    
    const ema = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    if (!ema) { setFieldError($form.find('[name=email]'), 'Invalid email'); ok=false; }
  }
  if (pass === '') { setFieldError($form.find('[name=password]'), 'Password required'); ok=false; }
  if (!ok) return;

  const payload = { action:'create_user', name:name, email:email, password:pass, parent_id:parent_id, csrf_token:csrf_token };
  ajaxPost(payload, function(res){
    showToast(res.message||'User created');
    $form[0].reset();
    loadUsers();
  });
});


$('#formRecordSale').submit(function(e){
  e.preventDefault();
  const $form = $(this);
  const buyer = $form.find('[name=user_id]').val();
  const amountRaw = $form.find('[name=amount]').val().trim();
  const csrf_token = $form.find('[name=csrf_token]').val();

  let ok = true;
  if (!buyer) { setFieldError($form.find('[name=user_id]'), 'Select buyer'); ok=false; }
  if (amountRaw === '') { setFieldError($form.find('[name=amount]'), 'Amount required'); ok=false; }
  else {
   
    const amt = parseFloat(amountRaw);
    if (isNaN(amt) || amt <= 0) { setFieldError($form.find('[name=amount]'), 'Enter valid amount'); ok=false; }
  }
  if (!ok) return;

  const payload = { action:'record_sale', user_id:buyer, amount:amountRaw, csrf_token:csrf_token };
  ajaxPost(payload, function(res){
    showToast(res.message||'Sale recorded');
    loadSales(); loadUsers();
    $('#salePayouts').html(renderPayoutTable(res.data.payouts || []));
    $form[0].reset();
  });
});

function renderPayoutTable(list){
  if (!list || !list.length) return '<div class="text-muted">No payouts</div>';
  let html = '<table class="table table-sm table-bordered"><thead><tr><th>User</th><th>Level</th><th>Percent</th><th>Amount</th></tr></thead><tbody>';
  list.forEach(function(p){
    html += `<tr><td>${escapeHtml(p.name)}</td><td>${p.level}</td><td>${p.percent}%</td><td>${p.amount}</td></tr>`;
  });
  html += '</tbody></table>';
  return html;
}


$(document).on('click', '.btnViewPayouts', function(){
  const id = $(this).data('id');
  ajaxPost({ action:'get_sale_payouts', sale_id: id }, function(res){
    $('#salePayouts').html(renderPayoutTable(res.data || []));
  });
});


let _confirmCallback = null;
function showConfirm(title, text, okLabel='Yes', okClass='btn-primary', callback){
  $('#confirmTitle').text(title);
  $('#confirmBody').text(text);
  $('#confirmOk').text(okLabel).removeClass().addClass('btn '+okClass);
  const modal = new bootstrap.Modal(document.getElementById('confirmModal'), { backdrop:'static' });
  _confirmCallback = callback;
  $('#confirmOk').off('click').on('click', function(){
    modal.hide();
    if (_confirmCallback) _confirmCallback();
  });
  modal.show();
}

$(document).on('click', '.btnDeleteUser', function(){
  const id = $(this).data('id'), name = $(this).data('name');
  showConfirm('Delete user', `Delete user "${name}"? This will remove related sales/commissions.`, 'Delete', 'btn-danger', function(){
    ajaxPost({ action:'delete_user', user_id: id }, function(res){
      showToast(res.message || 'Deleted');
      loadUsers(); loadSales();
    });
  });
});


$('#btnBulkCreate').click(function(){
  const count = parseInt($('#bulkUserCount').val(),10) || 0;
  if (count < 1 || count > 100) { showToast('Choose 1-100','error'); return; }
  showConfirm('Bulk create', `Create ${count} users?`, 'Create', 'btn-dark', function(){
    ajaxPost({ action:'bulk_create_users', count: count }, function(res){
      showToast(res.message || 'Bulk created');
      loadUsers();
    });
  });
});


$('#btnClearDB').click(function(){
  showConfirm('Clear DB', 'This will truncate all data. Proceed?', 'Clear', 'btn-danger', function(){
    ajaxPost({ action:'clear_database' }, function(res){
      showToast(res.message || 'Database cleared');
      loadUsers(); loadSales(); $('#salePayouts').html('Select a sale');
    });
  });
});


$('#btnCommissionLog').click(function(){
  ajaxPost({ action:'get_commission_log' }, function(res){
    const list = res.data || [];
    if (!list.length) { $('#salePayouts').html('<div class="text-muted">No commission records</div>'); return; }
    let html = '<table class="table table-sm table-bordered"><thead><tr><th>#</th><th>Receiver</th><th>From</th><th>Sale</th><th>Level</th><th>Percent</th><th>Amount</th><th>Date</th></tr></thead><tbody>';
    list.forEach(function(r,i){
      html += `<tr>
        <td>${i+1}</td>
        <td>${escapeHtml(r.receiver_name)}</td>
        <td>${escapeHtml(r.from_user_name)}</td>
        <td>${r.sale_id}</td>
        <td>${r.level}</td>
        <td>${r.percent}%</td>
        <td>${r.amount}</td>
        <td>${r.created_at}</td>
      </tr>`;
    });
    html += '</tbody></table>';
    $('#salePayouts').html(html);
  });
});


$('#btnReloadUsers').click(loadUsers);
$('#btnFetchSales').click(loadSales);

$(function(){ loadUsers(); loadSales(); });
</script>
</body>
</html>
