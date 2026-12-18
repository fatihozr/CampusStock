/**
 * Satış tarafının arayüz davranışları (elle yazıldı; dış kütüphane yok).
 *
 * Görünümler davranışı veri öznitelikleriyle ister, burada tek yerden bağlanır:
 * - data-ui-toggle="dropdown"   açılır menü (düğmenin yanındaki .dropdown-menu)
 * - data-ui-toggle="modal"      pencere; data-ui-target="#kimlik"
 * - data-ui-toggle="offcanvas"  yan panel (sepet); data-ui-target="#kimlik"
 * - data-ui-dismiss="modal" | "offcanvas" | "alert"   kapatma düğmesi
 *
 * Erişilebilirlik: pencere ve panel açılınca odak içine taşınır, Tab içeride döner,
 * Esc kapatır ve odak açan düğmeye geri döner. Menü Esc ile kapanır, aşağı ok ilk
 * seçeneğe gider. Görünüm base.css'tedir (.show, .modal-backdrop, .offcanvas-backdrop).
 */

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';
const TRANSITION_MS = 300;
const DESKTOP_QUERY = window.matchMedia('(min-width: 992px)');

/** Açık pencere veya panel: { element, kind, trigger, backdrop } */
let openLayer = null;

const targetOf = (control) => document.querySelector(control.getAttribute('data-ui-target') || '');

const focusableIn = (element) => [...element.querySelectorAll(FOCUSABLE)]
    .filter((item) => item.offsetParent !== null || item === document.activeElement);

/** Sayfa kaydırmasını kilitler; kaybolan kaydırma çubuğu kadar sağ boşluk ekler, sayfa kaymaz. */
function lockScroll(withModalClass) {
    const scrollbar = window.innerWidth - document.documentElement.clientWidth;
    document.body.style.overflow = 'hidden';
    document.body.style.paddingRight = scrollbar > 0 ? `${scrollbar}px` : '';
    document.body.classList.toggle('modal-open', withModalClass);
}

function unlockScroll() {
    document.body.style.overflow = '';
    document.body.style.paddingRight = '';
    document.body.classList.remove('modal-open');
}

function addBackdrop(className) {
    const backdrop = document.createElement('div');
    backdrop.className = `${className} fade`;
    document.body.append(backdrop);
    // Önce saydam çizilir, bir kare sonra .show ile koyulaşır (geçiş görünsün).
    requestAnimationFrame(() => backdrop.classList.add('show'));
    return backdrop;
}

function openLayerElement(element, kind, trigger) {
    if (openLayer) {
        closeLayer();
    }
    const backdrop = addBackdrop(kind === 'modal' ? 'modal-backdrop' : 'offcanvas-backdrop');
    element.setAttribute('role', 'dialog');
    element.setAttribute('aria-modal', 'true');
    element.removeAttribute('aria-hidden');
    if (kind === 'modal') {
        element.style.display = 'block';
        // Görünür olduktan sonra .show eklenir; pencere yukarıdan kayarak gelir.
        requestAnimationFrame(() => element.classList.add('show'));
    } else {
        element.classList.add('show');
        backdrop.addEventListener('click', () => closeLayer());
    }
    lockScroll(kind === 'modal');
    trigger?.setAttribute('aria-expanded', 'true');
    openLayer = { element, kind, trigger, backdrop };
    window.setTimeout(() => (focusableIn(element)[0] ?? element).focus(), kind === 'modal' ? 50 : 0);
    element.dispatchEvent(new CustomEvent('ui:shown', { bubbles: true }));
}

function closeLayer() {
    if (!openLayer) {
        return;
    }
    const { element, kind, trigger, backdrop } = openLayer;
    openLayer = null;
    element.classList.remove('show');
    element.removeAttribute('aria-modal');
    element.removeAttribute('role');
    if (kind === 'modal') {
        element.setAttribute('aria-hidden', 'true');
    }
    backdrop.classList.remove('show');
    trigger?.setAttribute('aria-expanded', 'false');
    window.setTimeout(() => {
        if (kind === 'modal' && !element.classList.contains('show')) {
            element.style.display = '';
        }
        backdrop.remove();
        if (!openLayer) {
            unlockScroll();
        }
    }, TRANSITION_MS);
    trigger?.focus();
    element.dispatchEvent(new CustomEvent('ui:hidden', { bubbles: true }));
}

/* ---------- Açılır menü ---------- */
function menuOf(toggle) {
    return toggle.parentElement?.querySelector('.dropdown-menu') ?? null;
}

function setMenu(toggle, open) {
    const menu = menuOf(toggle);
    if (!menu) {
        return;
    }
    menu.classList.toggle('show', open);
    toggle.classList.toggle('show', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
}

function closeMenus(except = null) {
    document.querySelectorAll('[data-ui-toggle="dropdown"].show').forEach((toggle) => {
        if (toggle !== except) {
            setMenu(toggle, false);
        }
    });
}

/* ---------- Tıklamalar ---------- */
document.addEventListener('click', (event) => {
    const control = event.target instanceof Element ? event.target.closest('[data-ui-toggle], [data-ui-dismiss]') : null;

    if (!control) {
        // Menü dışına tıklanınca açık menü kapanır; pencerenin dışına (karartılmış alana) tıklanınca pencere kapanır.
        if (!(event.target instanceof Element) || !event.target.closest('.dropdown-menu')) {
            closeMenus();
        }
        if (openLayer?.kind === 'modal' && event.target === openLayer.element) {
            closeLayer();
        }
        return;
    }

    const toggle = control.getAttribute('data-ui-toggle');
    const dismiss = control.getAttribute('data-ui-dismiss');

    if (toggle === 'dropdown') {
        event.preventDefault();
        const open = !control.classList.contains('show');
        closeMenus(control);
        setMenu(control, open);
    } else if (toggle === 'modal' || toggle === 'offcanvas') {
        event.preventDefault();
        const target = targetOf(control);
        if (target && !control.disabled) {
            closeMenus();
            openLayerElement(target, toggle, control);
        }
    } else if (dismiss === 'modal' || dismiss === 'offcanvas') {
        closeLayer();
    } else if (dismiss === 'alert') {
        const alert = control.closest('.alert');
        alert?.classList.remove('show');
        window.setTimeout(() => alert?.remove(), 150);
    }
});

/* ---------- Klavye ---------- */
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        const openToggle = document.querySelector('[data-ui-toggle="dropdown"].show');
        if (openToggle) {
            setMenu(openToggle, false);
            openToggle.focus();
        } else if (openLayer) {
            closeLayer();
        }
        return;
    }

    if (event.key === 'ArrowDown' && event.target instanceof Element) {
        const toggle = event.target.closest('[data-ui-toggle="dropdown"]');
        const menu = toggle ? menuOf(toggle) : event.target.closest('.dropdown-menu');
        if (menu) {
            event.preventDefault();
            if (toggle) {
                setMenu(toggle, true);
            }
            const items = focusableIn(menu);
            const next = items[items.indexOf(document.activeElement) + 1] ?? items[0];
            next?.focus();
        }
        return;
    }

    if (event.key === 'ArrowUp' && event.target instanceof Element && event.target.closest('.dropdown-menu')) {
        event.preventDefault();
        const items = focusableIn(event.target.closest('.dropdown-menu'));
        (items[items.indexOf(document.activeElement) - 1] ?? items[items.length - 1])?.focus();
        return;
    }

    // Tab, açık pencerenin veya panelin içinde döner.
    if (event.key === 'Tab' && openLayer) {
        const items = focusableIn(openLayer.element);
        if (items.length === 0) {
            event.preventDefault();
            return;
        }
        const first = items[0];
        const last = items[items.length - 1];
        if (event.shiftKey && (document.activeElement === first || !openLayer.element.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
});

// Sepet paneli masaüstünde sayfanın parçasıdır: ekran genişleyince açık panel kapanır.
DESKTOP_QUERY.addEventListener('change', (query) => {
    if (query.matches && openLayer?.kind === 'offcanvas') {
        closeLayer();
    }
});
