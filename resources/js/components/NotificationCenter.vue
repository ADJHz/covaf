<script setup>
import NotificationItem from './NotificationItem.vue';

defineProps({
    items: { type: Array, default: () => [] },
});

defineEmits(['read', 'archive']);
</script>

<template>
    <div class="max-h-96 overflow-y-auto p-2">
        <NotificationItem v-for="item in items" :key="item.id" :item="item"
            @read="$emit('read', item)" @archive="$emit('archive', item)" />
        <p v-if="!items.length" class="px-4 py-8 text-center text-sm text-slate-500">
            No tienes notificaciones.
        </p>
    </div>
</template>
