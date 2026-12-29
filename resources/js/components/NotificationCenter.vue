<script setup>
import { onMounted, onUnmounted, ref, watch } from 'vue';
import InfiniteScrollLoader from './InfiniteScrollLoader.vue';
import NotificationItem from './NotificationItem.vue';

const props = defineProps({
    items: { type: Array, default: () => [] },
    hasMore: { type: Boolean, default: false },
    loadingInitial: { type: Boolean, default: false },
    loadingMore: { type: Boolean, default: false },
    initialError: { type: String, default: '' },
    loadMoreError: { type: String, default: '' },
});

const emit = defineEmits(['read', 'archive', 'load-more']);
const scrollArea = ref(null);
const sentinel = ref(null);
let observer = null;

function updateObserver() {
    observer?.disconnect();
    if (props.hasMore && !props.loadingMore && !props.loadMoreError && sentinel.value) {
        observer?.observe(sentinel.value);
    }
}

onMounted(() => {
    if (!('IntersectionObserver' in window)) {
        return;
    }

    observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) {
            emit('load-more');
        }
    }, {
        root: scrollArea.value,
        rootMargin: '100px',
    });
    updateObserver();
});

watch(
    () => [props.hasMore, props.loadingMore, props.loadMoreError],
    updateObserver,
);

onUnmounted(() => observer?.disconnect());
</script>

<template>
    <div ref="scrollArea" class="max-h-96 overflow-y-auto p-2">
        <div v-if="loadingInitial && !items.length" class="grid gap-3 p-3" aria-hidden="true">
            <div v-for="row in 3" :key="row" class="h-16 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800"></div>
        </div>
        <p v-else-if="initialError && !items.length" class="px-4 py-8 text-center text-sm text-red-600" role="alert">
            {{ initialError }}
        </p>
        <template v-else>
            <NotificationItem
                v-for="item in items"
                :key="item.id"
                :item="item"
                @read="$emit('read', item)"
                @archive="$emit('archive', item)"
            />
            <p v-if="!items.length" class="px-4 py-8 text-center text-sm text-slate-500">
                No tienes notificaciones.
            </p>
            <InfiniteScrollLoader
                :loading="loadingMore"
                :error="loadMoreError"
                @retry="$emit('load-more')"
            />
            <button
                v-if="hasMore && !loadingMore && !loadMoreError"
                type="button"
                class="w-full px-4 py-3 text-xs font-bold text-institution"
                @click="$emit('load-more')"
            >
                Cargar más notificaciones
            </button>
            <div v-if="hasMore" ref="sentinel" class="h-px" aria-hidden="true"></div>
        </template>
    </div>
</template>
