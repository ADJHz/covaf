<script setup>
defineProps({
    loading: { type: Boolean, default: false },
    error: { type: String, default: '' },
});
defineEmits(['retry']);
</script>

<template>
    <div v-if="loading" class="flex items-center justify-center gap-2 px-4 py-3 text-xs text-slate-500" role="status">
        <span aria-hidden="true" class="size-3 animate-spin rounded-full border-2 border-current border-r-transparent"></span>
        Cargando más notificaciones...
    </div>
    <div v-else-if="error" class="flex items-center justify-between gap-3 px-4 py-3 text-xs text-red-600" role="alert">
        <span>{{ error }}</span>
        <button type="button" class="shrink-0 font-bold text-institution" @click="$emit('retry')">Reintentar</button>
    </div>
</template>
