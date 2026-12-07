document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('#settingsTabs [data-bs-toggle="pill"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            var activeTab = btn.getAttribute('data-tab');
            var url = new URL(window.location.href);
            url.searchParams.set('page', 'admin-settings');
            url.searchParams.set('tab', activeTab);
            window.history.replaceState(null, '', url.toString());

            document.querySelectorAll('.admin-subnav-link').forEach(function (link) {
                var href = link.getAttribute('href') || '';
                link.classList.toggle('active', href.indexOf('tab=' + activeTab) !== -1);
            });
        });
    });
});

// profil
(function () {
    var form = document.getElementById('settings-profile-form');
    if (!form) return;

    var submitBtn = document.getElementById('settings-profile-submit');
    var fields = form.querySelectorAll('[data-initial]');
    var emailField = document.getElementById('settings_email');
    var modalEl = document.getElementById('settings-email-modal');
    var passwordField = document.getElementById('settings_current_password');
    var modal = bootstrap.Modal.getOrCreateInstance(modalEl);

    function normalize(v) { return v.replace(/\r\n/g, '\n').trim(); }
    function isChanged(f) { return normalize(f.value) !== normalize(f.dataset.initial); }
    function isEmailChanged() {
        return normalize(emailField.value).toLowerCase() !== normalize(emailField.dataset.initial).toLowerCase();
    }
    function syncSubmit() {
        submitBtn.disabled = !Array.prototype.some.call(fields, isChanged);
    }

    form.addEventListener('input', syncSubmit);
    window.addEventListener('pageshow', syncSubmit);

    form.addEventListener('submit', function (e) {
        if (isEmailChanged() && !modalEl.classList.contains('show')) {
            e.preventDefault();
            modal.show();
        }
    });

    modalEl.addEventListener('shown.bs.modal', function () { passwordField.focus(); });
    modalEl.addEventListener('hidden.bs.modal', function () {
        passwordField.value = '';
        passwordField.classList.remove('is-invalid');
    });

    syncSubmit();

    if (passwordField.classList.contains('is-invalid')) {
        modal.show();
    }
})();

// modal rekening bank 
function openBankModal(mode, id, name, number, holder, branch) {
    var modalEl = document.getElementById('bankFormModal');
    clearModalValidationState(modalEl);

    var isUpdate = mode === 'update';
    document.getElementById('bankFormAction').value = isUpdate ? 'bank_update' : 'bank_create';
    document.getElementById('bankFormId').value = id || 0;
    document.getElementById('bank_name').value = name || '';
    document.getElementById('account_number').value = number || '';
    document.getElementById('account_holder').value = holder || '';
    document.getElementById('branch').value = branch || '';
    document.getElementById('bankFormTitle').textContent = isUpdate ? 'Ubah Rekening Bank' : 'Tambah Rekening Bank';

    var hint = document.getElementById('bankFirstHint');
    if (hint) hint.style.display = 'none';

    bootstrap.Modal.getOrCreateInstance(modalEl).show();
}

function openBankModalFromBtn(btn) {
    openBankModal('update', btn.dataset.id, btn.dataset.name, btn.dataset.number, btn.dataset.holder, btn.dataset.branch);
}

function openDeleteBankModal(btn) {
    document.getElementById('deleteBankId').value = btn.dataset.id;
    document.getElementById('deleteBankName').textContent = btn.dataset.name;
    document.getElementById('deleteBankLastWarning').classList.toggle('d-none', btn.dataset.last !== '1');
    bootstrap.Modal.getOrCreateInstance(document.getElementById('deleteBankModal')).show();
}