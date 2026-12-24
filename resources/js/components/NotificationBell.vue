<script setup>
import { ref, onMounted, onUnmounted } from 'vue';
import NotificationDropdown from './NotificationDropdown.vue';
import { apiGet, apiSend } from '../api';
import echo from '../echo';

const props = defineProps({
    userId: { type: String, required: true },
});

const open = ref(false);
const unread = ref(0);
const items = ref([]);
let pollTimer = null;
let channel = null;

async function refresh() {
    const result = await apiGet('/admin/notifications', null);
    if (result) {
        unread.value = result.unread_count ?? 0;
        items.value = (result.notifications ?? []).map((item) => ({
            ...item,
            text: item.message,
            unread: !item.read_at,
            time: item.created_at ? new Date(item.created_at).toLocaleString() : '',
        }));
    }
}

function subscribe() {
    if (!echo || !props.userId || channel) {
        return;
    }

    channel = echo.private(`App.Models.User.${props.userId}`);
    channel.notification((notification) => {
        unread.value += 1;
        items.value.unshift({
            id: String(notification.id ?? crypto.randomUUID()),
            title: notification.title ?? 'Notificación',
            message: notification.message ?? '',
            type: notification.type ?? 'info',
            url: notification.url ?? null,
            read_at: null,
            created_at: new Date().toISOString(),
            text: notification.message ?? '',
            unread: true,
            time: 'Ahora',
        });
        items.value = items.value.slice(0, 20);
    });
}

async function markAllRead() {
    await apiSend('/admin/notifications/read-all', 'PATCH');
    unread.value = 0;
    items.value = items.value.map((item) => ({ ...item, read_at: new Date().toISOString(), unread: false }));
}

async function markRead(item) {
    await apiSend(`/admin/notifications/${encodeURIComponent(item.id)}/read`, 'PATCH');
    unread.value = Math.max(0, unread.value - 1);
    item.read_at = new Date().toISOString();
    item.unread = false;
}

async function archive(item) {
    await apiSend(`/admin/notifications/${encodeURIComponent(item.id)}/archive`, 'POST');
    items.value = items.value.filter((entry) => entry.id !== item.id);
    await refresh();
}

onMounted(() => {
    refresh();
    subscribe();
    pollTimer = window.setInterval(refresh, 30000);
});

onUnmounted(() => {
    window.clearInterval(pollTimer);
    if (echo && props.userId && channel) {
        echo.leave(`App.Models.User.${props.userId}`);
        channel = null;
    }
});
</script>
<template>
    <div class="relative">
        <button type="button" class="icon-button relative" :aria-expanded="open" aria-label="Notificaciones" @click="open = !open">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            <span v-if="unread" class="absolute right-1 top-1 grid h-4 min-w-4 place-items-center rounded-full bg-institution-gold px-1 text-[10px] font-bold text-institution-strong">{{ unread }}</span>
        </button>
        <NotificationDropdown v-if="open" :items="items" @close="open=false" @read-all="markAllRead"
            @read="markRead" @archive="archive" />
    </div>
</template>
