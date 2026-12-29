<script setup>
import NotificationCenter from './NotificationCenter.vue';
defineProps({
    items: { type: Array, default: () => [] },
    hasMore: { type: Boolean, default: false },
    loadingInitial: { type: Boolean, default: false },
    loadingMore: { type: Boolean, default: false },
    initialError: { type: String, default: '' },
    loadMoreError: { type: String, default: '' },
});
defineEmits(['close', 'read-all', 'read', 'archive', 'load-more']);
</script>
<template>
    <div class="absolute right-0 z-50 mt-2 w-[calc(100vw-2rem)] max-w-sm rounded-xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-900 sm:w-96">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3 dark:border-slate-800"><h2 class="font-bold text-slate-950 dark:text-white">Notificaciones</h2><button type="button" class="text-xs font-bold text-institution" @click="$emit('read-all')">Marcar todas como leídas</button></div>
        <NotificationCenter
            :items="items"
            :has-more="hasMore"
            :loading-initial="loadingInitial"
            :loading-more="loadingMore"
            :initial-error="initialError"
            :load-more-error="loadMoreError"
            @read="$emit('read', $event)"
            @archive="$emit('archive', $event)"
            @load-more="$emit('load-more')"
        />
    </div>
</template>
