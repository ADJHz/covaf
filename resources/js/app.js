const mount = (selector, loadComponent, getProps = (element) => Object.fromEntries(
    [...element.attributes]
        .filter((attribute) => attribute.name.startsWith('data-'))
        .map((attribute) => [
            attribute.name
                .replace(/^data-/, '')
                .replace(/-([a-z])/g, (_, letter) => letter.toUpperCase()),
            attribute.value,
        ]),
)) => {
    const element = document.querySelector(selector);

    if (!element) {
        return;
    }

    const props = getProps(element);
    void Promise.all([import('vue'), loadComponent()]).then(([vue, module]) => {
        vue.createApp(module.default, props).mount(element);
    });
};

mount('#example-card', () => import('./components/ExampleCard.vue'));
mount('#app-header', () => import('./components/AppHeader.vue'), (appHeader) => ({
        title: appHeader.dataset.title,
        userName: appHeader.dataset.userName,
        userEmail: appHeader.dataset.userEmail,
        userId: appHeader.dataset.userId,
        userAvatar: appHeader.dataset.userAvatar,
    }));
mount('#admin-users-page', () => import('./pages/AdminUsersPage.vue'));
mount('#admin-roles-page', () => import('./pages/AdminRolesPage.vue'));
mount('#admin-audit-page', () => import('./pages/AdminAuditPage.vue'));
mount('#admin-settings-page', () => import('./pages/AdminSettingsPage.vue'));
mount('#billing-page', () => import('./pages/BillingPage.vue'));

const THEME_STORAGE_KEY = 'covaf.theme';

const applyTheme = (theme) => {
    const resolvedTheme = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.dataset.theme = resolvedTheme;

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.setAttribute(
            'aria-label',
            resolvedTheme === 'dark' ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro',
        );
        button.setAttribute('aria-pressed', String(resolvedTheme === 'dark'));
    });

    return resolvedTheme;
};

applyTheme(document.documentElement.dataset.theme || 'light');

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target?.closest('[data-theme-toggle]')) {
        return;
    }

    const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    applyTheme(nextTheme);

    try {
        window.localStorage.setItem(THEME_STORAGE_KEY, nextTheme);
    } catch {
        // The visual preference remains available for the current page.
    }
});

const SIDEBAR_STORAGE_KEY = 'covaf.sidebarCollapsed';
const appShell = document.querySelector('#app-shell');
const mobileDrawer = document.querySelector('#mobile-drawer');
const mobileBackdrop = document.querySelector('#mobile-backdrop');

let mobileTrigger = null;

const readPresentationState = (key) => {
    try {
        return window.localStorage.getItem(key);
    } catch {
        return null;
    }
};

const writePresentationState = (key, value) => {
    try {
        window.localStorage.setItem(key, value);
    } catch {
        // Presentation state remains session-only when storage is unavailable.
    }
};

const setDesktopSidebarCollapsed = (collapsed) => {
    if (!appShell) {
        return;
    }

    appShell.classList.toggle('is-collapsed', collapsed);
    document.documentElement.dataset.sidebarCollapsed = String(collapsed);
    const toggle = document.querySelector('[data-sidebar-toggle]');
    toggle?.setAttribute('aria-expanded', String(!collapsed));
    toggle?.setAttribute('aria-label', collapsed ? 'Expandir barra lateral' : 'Contraer barra lateral');
    toggle?.classList.toggle('is-active', collapsed);
};

const initiallyCollapsed = readPresentationState(SIDEBAR_STORAGE_KEY) === 'true';
setDesktopSidebarCollapsed(initiallyCollapsed);

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target?.closest('[data-sidebar-toggle]')) {
        return;
    }

    const collapsed = !appShell?.classList.contains('is-collapsed');
    setDesktopSidebarCollapsed(collapsed);
    writePresentationState(SIDEBAR_STORAGE_KEY, String(collapsed));
});

const getFocusableElements = () => {
    if (!mobileDrawer) {
        return [];
    }

    return [...mobileDrawer.querySelectorAll(
        'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])',
    )].filter((element) => !element.hasAttribute('hidden'));
};

const openMobileDrawer = () => {
    if (!mobileDrawer || !mobileBackdrop) {
        return;
    }

    mobileTrigger = document.activeElement;
    mobileBackdrop.hidden = false;
    mobileBackdrop.setAttribute('aria-hidden', 'false');
    mobileDrawer.setAttribute('aria-hidden', 'false');
    mobileDrawer.removeAttribute('inert');
    mobileDrawer.classList.add('is-open');
    document.querySelector('[data-mobile-open]')?.setAttribute('aria-expanded', 'true');
    document.body.classList.add('drawer-open');
    document.body.style.overflow = 'hidden';

    window.requestAnimationFrame(() => {
        getFocusableElements()[0]?.focus();
    });
};

const closeMobileDrawer = ({ restoreFocus = true } = {}) => {
    if (!mobileDrawer || !mobileBackdrop) {
        return;
    }

    mobileDrawer.classList.remove('is-open');
    mobileDrawer.setAttribute('aria-hidden', 'true');
    mobileDrawer.setAttribute('inert', '');
    mobileBackdrop.hidden = true;
    mobileBackdrop.setAttribute('aria-hidden', 'true');
    document.querySelector('[data-mobile-open]')?.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('drawer-open');
    document.body.style.removeProperty('overflow');

    if (restoreFocus && mobileTrigger instanceof HTMLElement) {
        mobileTrigger.focus();
    }
};

document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (target?.closest('[data-mobile-open]')) {
        openMobileDrawer();
        return;
    }

    if (target?.closest('[data-mobile-close]')) {
        closeMobileDrawer();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && mobileDrawer?.classList.contains('is-open')) {
        closeMobileDrawer();
        return;
    }

    if (event.key !== 'Tab' || !mobileDrawer?.classList.contains('is-open')) {
        return;
    }

    const focusableElements = getFocusableElements();
    if (focusableElements.length === 0) {
        event.preventDefault();
        return;
    }

    const firstElement = focusableElements[0];
    const lastElement = focusableElements.at(-1);

    if (event.shiftKey && document.activeElement === firstElement) {
        event.preventDefault();
        lastElement.focus();
    } else if (!event.shiftKey && document.activeElement === lastElement) {
        event.preventDefault();
        firstElement.focus();
    }
});

window.addEventListener('resize', () => {
    if (window.innerWidth >= 1024 && mobileDrawer?.classList.contains('is-open')) {
        closeMobileDrawer({ restoreFocus: false });
    }
});
