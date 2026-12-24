<script setup>
import UserAvatar from '../UserAvatar.vue';
import UserStatusBadge from './UserStatusBadge.vue';
defineProps({ user: { type: Object, required: true } });
defineEmits(['close']);
</script>
<template>
    <aside class="fixed inset-y-0 right-0 z-50 w-full max-w-md overflow-y-auto bg-white p-6 shadow-2xl dark:bg-slate-900" aria-label="Detalles del usuario">
        <div class="flex justify-end"><button type="button" class="icon-button" aria-label="Cerrar" @click="$emit('close')">×</button></div>
        <div class="mt-4 flex flex-col items-center gap-3 text-center"><UserAvatar :name="user.name" :src="user.avatar" size="lg"/><h2 class="text-xl font-bold text-slate-950 dark:text-white">{{ user.name }}</h2><p class="text-sm text-slate-500">{{ user.email }}</p><UserStatusBadge :status="user.status"/></div>
        <dl class="mt-8 grid gap-4 rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800"><div class="flex justify-between gap-4"><dt class="text-slate-500">Rol</dt><dd class="font-bold">{{ user.role }}</dd></div><div class="flex justify-between gap-4"><dt class="text-slate-500">Último acceso</dt><dd class="font-bold">{{ user.last_login || 'Sin registro' }}</dd></div></dl>
    </aside>
</template>
