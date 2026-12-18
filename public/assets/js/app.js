/**
 * Panelin ortak davranışları (ES modülü; footer.php tüm panel sayfalarında yükler).
 */

import { api } from './api.js';

/** Satış sayfaları (body.defter) elle çizilmiş simgeleri (icons.css), panel Bootstrap Icons'u kullanır. */
const iconClass = (name) => (document.body.classList.contains('defter') ? `icon icon-${name}` : `bi bi-${name}`);

/** style.css'teki çekmece kırılımıyla aynı: bu genişlikte kenar menü soldan kayan çekmecedir. */
const MOBILE_SIDEBAR = window.matchMedia('(max-width: 991.98px)');

/**
 * Kenar menünün durumunu değiştiren küçük yardımcılar: çekmece açık mı, aç/kapat, kapatıp odağı
 * düğmeye geri ver, düğmenin aria-expanded değerini ekran genişliğine göre eşitle.
 */
function sidebarControls(toggle, sidebar, backdrop) {
    const isOpen = () => sidebar.classList.contains('show');
    const setOpen = (open) => {
        sidebar.classList.toggle('show', open);
        document.body.classList.toggle('sidebar-open', open);
        if (backdrop) {
            backdrop.hidden = !open;
        }
        toggle.setAttribute('aria-expanded', String(open));
    };
    const close = () => {
        setOpen(false);
        toggle.focus();
    };
    const syncExpanded = () => {
        const expanded = MOBILE_SIDEBAR.matches ? isOpen() : !document.body.classList.contains('sidebar-collapsed');
        toggle.setAttribute('aria-expanded', String(expanded));
    };
    return { isOpen, setOpen, close, syncExpanded };
}

/**
 * Kenar menü düğmesi. Telefonda menüyü çekmece olarak açar/kapatır (karartmaya dokunma, kapat düğmesi
 * ve Esc de kapatır); geniş ekranda menüyü ikonlara daraltır ve tercihi hatırlar.
 */
function setupSidebar() {
    const toggle = document.getElementById('sidebarToggle');
    const sidebar = document.getElementById('sidebar');
    if (!toggle || !sidebar) {
        return;
    }
    const backdrop = document.getElementById('sidebarBackdrop');
    const closeButton = document.getElementById('sidebarClose');
    const { isOpen, setOpen, close, syncExpanded } = sidebarControls(toggle, sidebar, backdrop);

    if (localStorage.getItem('sidebar-collapsed') === 'true') {
        document.body.classList.add('sidebar-collapsed');
    }

    // Menüdeki düğmeler görünürlüğü de geçişle aldığı için kayma bitmeden odak alamaz;
    // odak, kayma bitince (yalnızca menü hâlâ açıksa) kapat düğmesine verilir.
    sidebar.addEventListener('transitionend', (event) => {
        if (event.target === sidebar && event.propertyName === 'transform' && isOpen()) {
            closeButton?.focus();
        }
    });

    toggle.addEventListener('click', () => {
        if (MOBILE_SIDEBAR.matches) {
            setOpen(!isOpen());
            return;
        }
        const collapsed = document.body.classList.toggle('sidebar-collapsed');
        localStorage.setItem('sidebar-collapsed', String(collapsed));
        syncExpanded();
    });
    backdrop?.addEventListener('click', close);
    closeButton?.addEventListener('click', close);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen()) {
            close();
        }
    });
    // Telefon yatay çevrilip geniş ekrana geçerse açık çekmece ve kaydırma kilidi kalmasın.
    MOBILE_SIDEBAR.addEventListener('change', () => {
        setOpen(false);
        syncExpanded();
    });
    syncExpanded();
}

document.addEventListener('DOMContentLoaded', () => {
    // 1. Kenar menü (telefonda çekmece, geniş ekranda daraltma)
    setupSidebar();

    // 2. Initialize Bootstrap Tooltips if any exist
    const tooltipTriggerList = document.querySelectorAll('[data-bs-toggle="tooltip"]');
    if (tooltipTriggerList.length > 0 && typeof bootstrap !== 'undefined') {
        [...tooltipTriggerList].map(tooltipTriggerEl => new bootstrap.Tooltip(tooltipTriggerEl));
    }

    // 3. Client-side Form Validation Example
    const forms = document.querySelectorAll('.needs-validation');
    Array.from(forms).forEach(form => {
        form.addEventListener('submit', event => {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });

    // 4. Initialize Autocomplete on Select Controls
    initAutocomplete();
    document.addEventListener('shown.bs.modal', initAutocomplete);

    // 5. Initialize Global Top Bar Search Engine
    initGlobalHeaderSearch();

    // 6. Initialize Dark Mode Theme Manager
    initThemeManager();
});

// Flash mesajları sayfada kalır (partials/flash.php); kendiliğinden kaybolmaz, ekran okuyucu okur.


/**
 * Universal Autocomplete & Searchable Selection Component
 */
function initAutocomplete() {
    function trNormalize(str) {
        if (!str) return '';
        return str
            .replace(/Ğ/g, 'g').replace(/ğ/g, 'g')
            .replace(/Ü/g, 'u').replace(/ü/g, 'u')
            .replace(/Ş/g, 's').replace(/ş/g, 's')
            .replace(/İ/g, 'i').replace(/I/g, 'i').replace(/ı/g, 'i')
            .replace(/Ö/g, 'o').replace(/ö/g, 'o')
            .replace(/Ç/g, 'c').replace(/ç/g, 'c')
            .toLowerCase();
    }

    const searchableSelects = document.querySelectorAll('select.form-select-searchable, select[data-searchable="true"], select.form-select:not(.no-autocomplete)');
    
    searchableSelects.forEach(selectEl => {
        if (selectEl.dataset.autocompleteInitialized === 'true' || selectEl.options.length < 2) return;
        selectEl.dataset.autocompleteInitialized = 'true';

        const isRequired = selectEl.hasAttribute('required') || selectEl.required;
        if (isRequired) {
            selectEl.removeAttribute('required');
            selectEl.required = false;
        }

        const options = Array.from(selectEl.options).map(opt => ({
            value: opt.value,
            text: opt.text,
            subtext: opt.getAttribute('data-subtext') || '',
            selected: opt.selected,
            disabled: opt.disabled
        }));

        selectEl.style.display = 'none';

        const wrapper = document.createElement('div');
        wrapper.className = 'autocomplete-wrapper position-relative w-100';

        const emptyOption = Array.from(selectEl.options).find(o => o.value === '');
        const dynamicPlaceholder = emptyOption ? emptyOption.text : 'Aramak veya seçmek için tıklayınız...';

        const input = document.createElement('input');
        input.type = 'text';
        input.className = selectEl.className.replace('form-select-searchable', '').replace('form-select', '') + ' form-control form-control-sm autocomplete-input';
        input.placeholder = selectEl.getAttribute('data-placeholder') || dynamicPlaceholder;
        input.autocomplete = 'off';
        if (isRequired) {
            input.required = true;
        }

        let highlightedIndex = -1;

        const initialSelected = options.find(o => o.value === selectEl.value && o.value !== '');
        if (initialSelected) {
            input.value = initialSelected.text;
        } else {
            const defaultOpt = options.find(o => o.value === selectEl.value && o.value !== '');
            input.value = defaultOpt ? defaultOpt.text : '';
            if (!defaultOpt) {
                selectEl.value = '';
            }
        }

        const dropdown = document.createElement('div');
        dropdown.className = 'autocomplete-dropdown d-none shadow-sm rounded-2 border bg-white position-absolute w-100 mt-1';
        dropdown.style.zIndex = '1090';
        dropdown.style.maxHeight = '250px';
        dropdown.style.overflowY = 'auto';

        wrapper.appendChild(input);
        wrapper.appendChild(dropdown);
        selectEl.parentNode.insertBefore(wrapper, selectEl.nextSibling);

        function renderResults(query = '') {
            dropdown.innerHTML = '';
            highlightedIndex = -1;
            const normalizedQuery = trNormalize(query.trim());

            const filtered = options.filter(opt => {
                if (opt.value === '' && opt.text.includes('--')) return false; // Hide only explicit dashed placeholders
                if (!normalizedQuery) return true; // Show all choices if query is empty or on click
                const matchText = trNormalize(opt.text);
                const matchSub = trNormalize(opt.subtext);
                return matchText.includes(normalizedQuery) || matchSub.includes(normalizedQuery);
            });

            if (filtered.length === 0) {
                const noRes = document.createElement('div');
                noRes.className = 'p-2 text-muted fs-8 text-center';
                noRes.innerHTML = `<i class="${iconClass('search')} me-1" aria-hidden="true"></i> Eşleşen kayıt bulunamadı`;
                dropdown.appendChild(noRes);
                return;
            }

            filtered.forEach((opt, idx) => {
                const item = document.createElement('div');
                item.className = 'autocomplete-item px-3 py-2 border-bottom fs-8 cursor-pointer d-flex justify-content-between align-items-center';
                item.dataset.index = idx;
                if (opt.value === selectEl.value) {
                    item.classList.add('bg-primary-subtle', 'fw-bold', 'text-primary');
                }

                item.innerHTML = `
                    <div>
                        <div class="fw-semibold">${escapeHtml(opt.text)}</div>
                        ${opt.subtext ? `<small class="text-muted d-block">${escapeHtml(opt.subtext)}</small>` : ''}
                    </div>
                    ${opt.value === selectEl.value ? `<i class="${iconClass('check2')} text-primary" aria-hidden="true"></i>` : ''}
                `;

                item.addEventListener('click', () => {
                    selectOption(opt);
                });

                dropdown.appendChild(item);
            });
        }

        function selectOption(opt) {
            selectEl.value = opt.value;
            input.value = opt.text;
            input.setCustomValidity('');
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
            dropdown.classList.add('d-none');
        }

        function escapeHtml(str) {
            return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        // Show all results when clicking or focusing on input
        function showAllDropdown() {
            renderResults('');
            dropdown.classList.remove('d-none');
        }

        input.addEventListener('focus', () => {
            showAllDropdown();
            input.select();
        });

        input.addEventListener('click', () => {
            if (dropdown.classList.contains('d-none')) {
                showAllDropdown();
            }
        });

        input.addEventListener('input', () => {
            renderResults(input.value);
            dropdown.classList.remove('d-none');
        });

        // Keyboard Navigation (ArrowUp, ArrowDown, Enter, Escape)
        input.addEventListener('keydown', (e) => {
            const items = dropdown.querySelectorAll('.autocomplete-item');
            if (items.length === 0) return;

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                highlightedIndex = (highlightedIndex + 1) % items.length;
                updateHighlight(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                highlightedIndex = (highlightedIndex - 1 + items.length) % items.length;
                updateHighlight(items);
            } else if (e.key === 'Enter') {
                if (highlightedIndex >= 0 && items[highlightedIndex]) {
                    e.preventDefault();
                    items[highlightedIndex].click();
                }
            } else if (e.key === 'Escape') {
                dropdown.classList.add('d-none');
            }
        });

        function updateHighlight(items) {
            items.forEach((item, idx) => {
                if (idx === highlightedIndex) {
                    item.classList.add('active');
                    item.scrollIntoView({ block: 'nearest' });
                } else {
                    item.classList.remove('active');
                }
            });
        }

        // Validate selection on blur: if user typed invalid string, restore previous selected text or clear
        input.addEventListener('blur', () => {
            setTimeout(() => {
                dropdown.classList.add('d-none');
                const selectedOpt = options.find(o => o.value === selectEl.value && o.value !== '');
                if (selectedOpt) {
                    input.value = selectedOpt.text;
                    input.setCustomValidity('');
                } else {
                    const typedText = input.value.trim();
                    const exactMatch = options.find(o => o.text.toLowerCase() === typedText.toLowerCase());
                    if (exactMatch) {
                        selectOption(exactMatch);
                    } else if (isRequired) {
                        selectEl.value = '';
                        input.value = '';
                        input.setCustomValidity('Lütfen listeden geçerli bir seçim yapınız.');
                        selectEl.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                }
            }, 200);
        });

        // Form Submit Validation Handler
        const parentForm = selectEl.closest('form');
        if (parentForm) {
            parentForm.addEventListener('submit', (e) => {
                if (isRequired && (!selectEl.value || selectEl.value === '')) {
                    e.preventDefault();
                    input.setCustomValidity('Lütfen listeden geçerli bir seçim yapınız.');
                    input.reportValidity();
                    return false;
                } else {
                    input.setCustomValidity('');
                }
            });
        }

        document.addEventListener('click', (e) => {
            if (!wrapper.contains(e.target)) {
                dropdown.classList.add('d-none');
            }
        });
    });
}

/**
 * Global Top Header Search Engine (with 300ms Debounce)
 */
function initGlobalHeaderSearch() {
    const searchInput = document.getElementById('globalSearchInput');
    const searchDropdown = document.getElementById('globalSearchDropdown');
    if (!searchInput || !searchDropdown) return;

    let debounceTimer = null;

    searchInput.addEventListener('input', function() {
        clearTimeout(debounceTimer);
        const query = this.value.trim().toLowerCase();

        if (query.length < 2) {
            searchDropdown.classList.add('d-none');
            return;
        }

        debounceTimer = setTimeout(() => {
            api('api/global-search?q=' + encodeURIComponent(query), { oturumYonlendir: false })
                .then(data => {
                    const results = Array.isArray(data.results) ? data.results : [];

                    if (results.length === 0) {
                        searchDropdown.innerHTML = '<div class="p-3 text-muted fs-8 text-center"><i class="bi bi-search me-1"></i> Eşleşen kayıt bulunamadı</div>';
                        searchDropdown.classList.remove('d-none');
                        return;
                    }

                    let html = '<div class="px-3 py-1.5 bg-light fw-bold fs-8 text-success border-bottom"><i class="bi bi-boxes me-1"></i> ÜRÜNLER</div>';
                    results.forEach(item => {
                        html += `
                            <a href="${escapeHtml(item.url)}" class="dropdown-item py-2 border-bottom">
                                <div class="fw-bold text-dark fs-8">${escapeHtml(item.title)}</div>
                                <div class="text-muted fs-8">${escapeHtml(item.subtitle)}</div>
                            </a>
                        `;
                    });

                    searchDropdown.innerHTML = html;
                    searchDropdown.classList.remove('d-none');
                })
                .catch(() => {
                    searchDropdown.innerHTML = '<div class="p-3 text-danger fs-8 text-center"><i class="bi bi-exclamation-circle me-1"></i> Arama şu anda kullanılamıyor</div>';
                    searchDropdown.classList.remove('d-none');
                });
        }, 300);
    });

    function escapeHtml(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    document.addEventListener('click', (e) => {
        if (!searchInput.contains(e.target) && !searchDropdown.contains(e.target)) {
            searchDropdown.classList.add('d-none');
        }
    });
}

/**
 * Açık/koyu tema (yalnızca yönetim paneli; düğme partials/navbar.php'de). Sayfa açılırken kayıtlı tema
 * theme-init.js ile çizimden önce uygulanır; burada yalnızca düğme bağlanır. Renkler style.css'teki
 * [data-theme="dark"] değişkenlerindedir; <body> sınıfları değiştirilmez.
 */
const THEME_KEY = 'campusstock_theme';
const THEME_COLORS = { light: '#2b2a33', dark: '#16151a' };

function readStoredTheme() {
    try {
        return localStorage.getItem(THEME_KEY) === 'dark' ? 'dark' : 'light';
    } catch {
        return 'light';
    }
}

function applyTheme(theme, themeBtn, themeIcon) {
    const isDark = theme === 'dark';
    const root = document.documentElement;
    root.setAttribute('data-bs-theme', theme);
    root.setAttribute('data-theme', theme);
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', THEME_COLORS[theme]);
    if (themeIcon) {
        themeIcon.className = isDark ? 'bi bi-sun-fill text-warning' : 'bi bi-moon-stars';
    }
    const label = isDark ? 'Açık temaya geç' : 'Koyu temaya geç';
    themeBtn.setAttribute('title', label);
    themeBtn.setAttribute('aria-label', label);
    themeBtn.setAttribute('aria-pressed', String(isDark));
}

function initThemeManager() {
    const themeBtn = document.getElementById('themeToggleBtn');
    if (!themeBtn) return; // Öğrenci sayfaları ve giriş her zaman açık temadır.
    const themeIcon = document.getElementById('themeIcon');
    applyTheme(readStoredTheme(), themeBtn, themeIcon);

    themeBtn.addEventListener('click', () => {
        const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
        try {
            localStorage.setItem(THEME_KEY, next);
        } catch {
            // Depolama kapalıysa tema yalnızca bu sayfada değişir.
        }
        const root = document.documentElement;
        root.classList.add('tema-gecisi');
        applyTheme(next, themeBtn, themeIcon);
        window.setTimeout(() => root.classList.remove('tema-gecisi'), 250);
    });
}

// <form data-confirm="..."> gönderilmeden önce onay ister; onaylanmazsa form gitmez.
// Ardından çift tıklamayı önleyen loading durumu gösterilir.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        e.preventDefault();
        return;
    }
    if (e.defaultPrevented || form.dataset.noLoading === 'true') return;
    if (form.classList.contains('needs-validation') && !form.checkValidity()) return;

    const btn = form.querySelector('button[type="submit"]');
    if (btn && !btn.disabled) {
        btn.dataset.originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>İşleniyor...';
    }
});


// <select data-auto-submit> değişince bağlı olduğu formu gönderir (ör. filtre listeleri).
document.addEventListener('change', (e) => {
    const field = e.target;
    if (field instanceof HTMLSelectElement && field.hasAttribute('data-auto-submit') && field.form) {
        field.form.requestSubmit();
    }
});

// Adres bir pencereyi hedefliyorsa (ör. panodaki "Stok gir": products/detail?id=3#stockInModal) sayfa açılınca o pencere açılır.
window.addEventListener('load', () => {
    // Kimlikler ASCII'dir; çözme yapılmaz, böylece bozuk %-dizisi (ör. #%E0) hata fırlatmaz.
    const id = window.location.hash.slice(1);
    const target = id !== '' ? document.getElementById(id) : null;
    if (target?.classList.contains('modal') && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(target).show();
    }
});
