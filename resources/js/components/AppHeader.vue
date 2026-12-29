<script setup>
import { computed, ref, onMounted } from 'vue';
import NotificationBell from './NotificationBell.vue';
import UserMenu from './UserMenu.vue';

const props = defineProps({
    title: { type: String, default: 'Panel' },
    userName: { type: String, default: '' },
    userEmail: { type: String, default: '' },
    userId: { type: String, default: '' },
    userAvatar: { type: String, default: '' },
});

const isDark = computed(() => document.documentElement.dataset.theme === 'dark');
const isSidebarCollapsed = computed(
    () => document.documentElement.dataset.sidebarCollapsed === 'true',
);
const avatarUrl = ref(props.userAvatar);

async function refreshProfileAvatar() {
    try {
        const response = await fetch('/api/admin/profile', {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        if (!response.ok) return;
        const profile = await response.json();
        if (profile?.data?.avatar_path) {
            avatarUrl.value = `/storage/${profile.data.avatar_path}?t=${Date.now()}`;
        } else {
            avatarUrl.value = '';
        }
    } catch {
        // Keep the server-rendered avatar until the profile is available.
    }
}

onMounted(() => {
    refreshProfileAvatar();
    window.addEventListener('covaf:avatar-updated', (event) => {
        avatarUrl.value = event.detail?.avatarUrl
            ? `${event.detail.avatarUrl}?t=${Date.now()}`
            : '';
    });
});
</script>

<template>
    <header class="institutional-header">
        <div class="header-inner">
            <div class="header-leading">
                <button type="button" class="icon-button mobile-menu-button" data-mobile-open aria-controls="mobile-drawer" aria-expanded="false" aria-label="Abrir menú principal">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
                </button>
                <button type="button" class="icon-button desktop-sidebar-toggle" :class="{ 'is-active': isSidebarCollapsed }" data-sidebar-toggle aria-controls="desktop-sidebar" :aria-expanded="String(!isSidebarCollapsed)" :aria-label="isSidebarCollapsed ? 'Expandir barra lateral' : 'Contraer barra lateral'">
                    <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2.5" stroke="currentColor" stroke-width="1.8"/><path d="M9 4v16M14 9l-3 3 3 3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                </button>
                <div class="header-title"><span>Panel institucional</span><h1>{{ props.title }}</h1></div>
            </div>
            <div class="header-actions">
                <button type="button" class="icon-button theme-toggle" data-theme-toggle :aria-pressed="isDark" :aria-label="isDark ? 'Cambiar a tema claro' : 'Cambiar a tema oscuro'">
                    <svg class="theme-icon theme-icon-light" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="4" stroke="currentColor" stroke-width="1.8"/><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <svg class="theme-icon theme-icon-dark" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 15.1A8.5 8.5 0 0 1 8.9 4a8.5 8.5 0 1 0 11.1 11.1Z" stroke="currentColor" stroke-width="1.8"/></svg>
                </button>
                <span class="environment-badge hidden sm:inline-flex"><span aria-hidden="true"></span>Disponible</span>
                <NotificationBell :user-id="props.userId" />
                <UserMenu :name="props.userName" :email="props.userEmail" :avatar="avatarUrl" />
            </div>
        </div>
    </header>
</template>
