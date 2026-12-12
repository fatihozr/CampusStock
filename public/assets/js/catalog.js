/**
 * Kategori, üniversite ve kırtasiye pencereleri (yalnızca Genel Admin görür).
 * Aynı form hem ekleme hem düzenleme için kullanılır: düzenleme düğmesi kaydı data-record
 * (JSON) ile taşır, ekleme düğmesinde bu öznitelik yoktur. Form alanları data-field ile eşlenir.
 * Yetki ve doğrulama sunucudadır (CatalogService); burası yalnızca formu hazırlar.
 */

function readRecord(trigger) {
    try {
        const record = JSON.parse(trigger?.getAttribute('data-record') || 'null');
        return record && typeof record === 'object' ? record : null;
    } catch {
        return null;
    }
}

function prepareForm(modal, record) {
    const form = modal.querySelector('form');
    if (!form) return;
    const editing = record !== null;

    form.action = editing ? form.dataset.updateAction : form.dataset.createAction;
    const title = modal.querySelector('[data-modal-title]');
    if (title) {
        title.textContent = editing ? title.dataset.editTitle : title.dataset.createTitle;
    }
    form.querySelectorAll('[data-field]').forEach((input) => {
        const value = editing ? record[input.dataset.field] : input.dataset.default;
        input.value = value === null || value === undefined ? '' : String(value);
    });
}

document.querySelectorAll('[data-catalog-modal]').forEach((modal) => {
    modal.addEventListener('show.bs.modal', (event) => prepareForm(modal, readRecord(event.relatedTarget)));
});
