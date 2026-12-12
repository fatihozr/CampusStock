/**
 * Kullanıcı yönetimi (yalnızca Genel Admin): ekleme/düzenleme ve silme pencerelerini doldurur.
 * Pencereler Bootstrap'in data-bs-toggle'ıyla açılır; açan düğme event.relatedTarget'tır.
 * Düzenlenecek kullanıcı düğmenin data-user özniteliğinde JSON olarak gelir.
 */

const PASSWORD_HELP_NEW = 'En az 8 karakter; harf ve rakam içermeli.';
const PASSWORD_HELP_EDIT = 'Değiştirmek istemiyorsanız boş bırakın. Yeni şifre en az 8 karakter; harf ve rakam içermeli.';

const byId = (id) => document.getElementById(id);

function readUser(button) {
    try {
        const user = JSON.parse(button?.getAttribute('data-user') || 'null');
        return user && typeof user === 'object' ? user : null;
    } catch {
        return null;
    }
}

function setTitle(icon, text) {
    const title = byId('uFormTitle');
    const iconElement = document.createElement('i');
    iconElement.className = `bi ${icon} me-2`;
    title.replaceChildren(iconElement, document.createTextNode(text));
}

function selectRoleBySlug(slug) {
    const option = Array.from(byId('u_role_id').options).find((item) => item.dataset.slug === slug);
    if (option) byId('u_role_id').value = option.value;
}

function toggleStoreAssignment() {
    const roleSelect = byId('u_role_id');
    const isStoreManager = roleSelect.selectedOptions[0]?.dataset.slug === 'kadmin';
    byId('u_store_assignment').classList.toggle('d-none', !isStoreManager);
    byId('u_store_ids').required = isStoreManager;
}

// Bir yönetici tek kırtasiyeyi yönetir; listedeki ilk kırtasiye seçilir, yoksa boş seçenek.
function selectStores(storeIds) {
    const selected = (Array.isArray(storeIds) ? storeIds : []).map(String);
    byId('u_store_ids').value = selected[0] ?? '';
}

function fillForm(user) {
    const form = byId('userForm');
    const isEdit = user !== null;

    setTitle(isEdit ? 'bi-pencil-square' : 'bi-person-plus',
        isEdit ? `Kullanıcı Hesabını Düzenle (${user.username ?? ''})` : 'Yeni Kullanıcı Hesabı Ekle');
    form.action = isEdit ? form.dataset.updateAction : form.dataset.storeAction;

    byId('u_id').value = isEdit ? String(user.id ?? '') : '';
    byId('u_username').value = isEdit ? String(user.username ?? '') : '';
    byId('u_email').value = isEdit ? String(user.email ?? '') : '';
    byId('u_email').readOnly = isEdit;
    byId('u_email_help').classList.toggle('d-none', isEdit);
    byId('u_password').value = '';
    byId('u_password').required = !isEdit;
    byId('u_password_help').textContent = isEdit ? PASSWORD_HELP_EDIT : PASSWORD_HELP_NEW;

    if (isEdit) {
        byId('u_role_id').value = String(user.role_id ?? '');
    } else {
        selectRoleBySlug('uye');
    }
    byId('u_role_id').disabled = isEdit;
    selectStores(isEdit ? user.store_ids : []);

    byId('u_first_name').value = isEdit ? String(user.first_name ?? '') : '';
    byId('u_last_name').value = isEdit ? String(user.last_name ?? '') : '';
    byId('u_btnSubmit').textContent = isEdit ? 'Güncelle' : 'Kaydet';
    toggleStoreAssignment();
}

byId('userFormModal')?.addEventListener('show.bs.modal', (event) => {
    fillForm(readUser(event.relatedTarget));
});

byId('u_role_id')?.addEventListener('change', toggleStoreAssignment);

byId('deleteUserModal')?.addEventListener('show.bs.modal', (event) => {
    const button = event.relatedTarget;
    byId('delete_user_id').value = button?.getAttribute('data-user-id') ?? '';
    byId('deleteUsername').textContent = button?.getAttribute('data-username') ?? '';
});
