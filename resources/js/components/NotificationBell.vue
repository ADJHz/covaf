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
const currentPage = ref(1);
const lastPage = ref(1);
const hasMore = ref(false);
const loadingInitial = ref(true);
const loadingMore = ref(false);
const initialError = ref('');
const loadMoreError = ref('');
let pollTimer = null;
let channel = null;
let refreshController = null;
let moreController = null;
let refreshRequestId = 0;
let moreRequestId = 0;

function mapNotification(item) {
    return {
        ...item,
        text: item.message,
        unread: !item.read_at,
        time: item.created_at ? new Date(item.created_at).toLocaleString() : '',
    };
}

async function refresh() {
    refreshController?.abort();
    refreshController = new AbortController();
    const requestId = ++refreshRequestId;
    const { signal } = refreshController;
    if (!items.value.length) {
        loadingInitial.value = true;
    }

    try {
        const result = await apiGet('/admin/notifications?page=1&per_page=20', null, { signal });
        if (requestId !== refreshRequestId || signal.aborted) {
            return;
        }

        if (!Array.isArray(result?.notifications)) {
            initialError.value = 'No se pudieron cargar las notificaciones.';
            return;
        }

        unread.value = result.unread_count ?? 0;
        const latestItems = result.notifications.map(mapNotification);
        if (open.value) {
            const latestIds = new Set(latestItems.map((item) => String(item.id)));
            items.value = [
                ...latestItems,
                ...items.value.filter((item) => !latestIds.has(String(item.id))),
            ];
        } else {
            items.value = latestItems;
            currentPage.value = 1;
        }
        lastPage.value = result.pagination?.last_page ?? 1;
        currentPage.value = Math.min(currentPage.value, lastPage.value);
        hasMore.value = currentPage.value < lastPage.value;
        initialError.value = '';
        loadMoreError.value = '';
    } finally {
        if (requestId === refreshRequestId) {
            loadingInitial.value = false;
        }
    }
}

async function loadMore() {
    if (loadingMore.value || !hasMore.value) {
        return;
    }

    moreController?.abort();
    moreController = new AbortController();
    const requestId = ++moreRequestId;
    const { signal } = moreController;
    const requestedPage = currentPage.value + 1;
    loadingMore.value = true;
    loadMoreError.value = '';

    try {
        const result = await apiGet(
            `/admin/notifications?page=${requestedPage}&per_page=20`,
            null,
            { signal },
        );
        if (requestId !== moreRequestId || signal.aborted) {
            return;
        }

        if (!Array.isArray(result?.notifications)) {
            loadMoreError.value = 'No se pudieron cargar más notificaciones.';
            return;
        }

        const loadedIds = new Set(items.value.map((item) => String(item.id)));
        const nextItems = result.notifications.filter((item) => !loadedIds.has(String(item.id)))
            .map(mapNotification);

        items.value = [...items.value, ...nextItems];
        currentPage.value = result.pagination?.current_page ?? requestedPage;
        lastPage.value = result.pagination?.last_page ?? lastPage.value;
        hasMore.value = currentPage.value < lastPage.value;
    } finally {
        if (requestId === moreRequestId) {
            loadingMore.value = false;
        }
    }
}

function subscribe() {
    if (!echo || !props.userId || channel) {
        return;
    }

    channel = echo.private(`App.Models.User.${props.userId}`);
    channel.notification((notification) => {
        const notificationId = String(notification.id ?? crypto.randomUUID());
        if (items.value.some((item) => String(item.id) === notificationId)) {
            return;
        }

        unread.value += 1;
        items.value.unshift({
            id: notificationId,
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
    moreRequestId += 1;
    moreController?.abort();
    loadingMore.value = false;
    await apiSend(`/admin/notifications/${encodeURIComponent(item.id)}/archive`, 'POST');
    if (item.unread) {
        unread.value = Math.max(0, unread.value - 1);
    }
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
    refreshRequestId += 1;
    moreRequestId += 1;
    refreshController?.abort();
    moreController?.abort();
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
        <NotificationDropdown
            v-if="open"
            :items="items"
            :has-more="hasMore"
            :loading-initial="loadingInitial"
            :loading-more="loadingMore"
            :initial-error="initialError"
            :load-more-error="loadMoreError"
            @close="open=false"
            @read-all="markAllRead"
            @read="markRead"
            @archive="archive"
            @load-more="loadMore"
        />
    </div>
</template>
