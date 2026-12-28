import { createApp } from 'vue';
import ExampleCard from './components/ExampleCard.vue';
import AppHeader from './components/AppHeader.vue';
import AdminUsersPage from './pages/AdminUsersPage.vue';
import AdminRolesPage from './pages/AdminRolesPage.vue';
import AdminAuditPage from './pages/AdminAuditPage.vue';
import AdminSettingsPage from './pages/AdminSettingsPage.vue';
import './echo';

const mount = (selector, component) => {
    const element = document.querySelector(selector);

    if (element) {
        const props = Object.fromEntries(
            [...element.attributes]
                .filter((attribute) => attribute.name.startsWith('data-'))
                .map((attribute) => [
                    attribute.name
                        .replace(/^data-/, '')
                        .replace(/-([a-z])/g, (_, letter) => letter.toUpperCase()),
                    attribute.value,
                ]),
        );
        createApp(component, props).mount(element);
    }
};

mount('#example-card', ExampleCard);

const appHeader = document.querySelector('#app-header');
if (appHeader) {
    createApp(AppHeader, {
        title: appHeader.dataset.title,
        userName: appHeader.dataset.userName,
        userEmail: appHeader.dataset.userEmail,
        userId: appHeader.dataset.userId,
        userAvatar: appHeader.dataset.userAvatar,
    }).mount(appHeader);
}
mount('#admin-users-page', AdminUsersPage);
mount('#admin-roles-page', AdminRolesPage);
mount('#admin-audit-page', AdminAuditPage);
mount('#admin-settings-page', AdminSettingsPage);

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

document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        applyTheme(nextTheme);

        try {
            window.localStorage.setItem(THEME_STORAGE_KEY, nextTheme);
        } catch {
            // The visual preference remains available for the current page.
        }
    });
});

const SIDEBAR_STORAGE_KEY = 'covaf.sidebarCollapsed';
const appShell = document.querySelector('#app-shell');
const desktopToggle = document.querySelector('[data-sidebar-toggle]');
const mobileOpen = document.querySelector('[data-mobile-open]');
const mobileDrawer = document.querySelector('#mobile-drawer');
const mobileBackdrop = document.querySelector('#mobile-backdrop');
const mobileCloseButtons = document.querySelectorAll('[data-mobile-close]');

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
    desktopToggle?.setAttribute('aria-expanded', String(!collapsed));
    desktopToggle?.setAttribute('aria-label', collapsed ? 'Expandir barra lateral' : 'Contraer barra lateral');
    desktopToggle?.classList.toggle('is-active', collapsed);
};

const initiallyCollapsed = readPresentationState(SIDEBAR_STORAGE_KEY) === 'true';
setDesktopSidebarCollapsed(initiallyCollapsed);

desktopToggle?.addEventListener('click', () => {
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
    mobileOpen?.setAttribute('aria-expanded', 'true');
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
    mobileOpen?.setAttribute('aria-expanded', 'false');
    document.body.classList.remove('drawer-open');
    document.body.style.removeProperty('overflow');

    if (restoreFocus && mobileTrigger instanceof HTMLElement) {
        mobileTrigger.focus();
    }
};

mobileOpen?.addEventListener('click', openMobileDrawer);
mobileCloseButtons.forEach((button) => {
    button.addEventListener('click', () => closeMobileDrawer());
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
