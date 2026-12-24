<script setup>
defineProps({ status: { type: String, default: 'active' } });
</script>
<template>
    <span :class="['inline-flex rounded-full px-2.5 py-1 text-xs font-bold', status === 'active' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300']">
        {{ status === 'active' ? 'Activo' : 'Inactivo' }}
    </span>
</template>
