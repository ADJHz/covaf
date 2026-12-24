<script setup>
defineProps({ roles: { type: Array, default: () => [] } });
defineEmits(['edit']);
</script>
<template>
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3"><article v-for="role in roles" :key="role.id" class="rounded-xl border border-slate-200 p-4 dark:border-slate-800"><div class="flex items-start justify-between gap-3"><div><h3 class="font-bold text-slate-950 dark:text-white">{{ role.name }}</h3><p class="mt-1 text-sm text-slate-500">{{ role.description }}</p></div><button type="button" class="rounded-lg px-2 py-1 text-xs font-bold text-institution" @click="$emit('edit', role)">Editar</button></div><p class="mt-4 text-xs text-slate-500">{{ role.permissions?.length || 0 }} permisos</p></article></div>
</template>
