<script setup>
import UserAvatar from '../UserAvatar.vue';
import UserStatusBadge from './UserStatusBadge.vue';
defineProps({ users: { type: Array, default: () => [] } });
defineEmits(['edit', 'view']);
</script>
<template>
    <div class="overflow-x-auto">
        <table class="min-w-full text-left">
            <thead class="border-b border-slate-200 text-xs uppercase tracking-wider text-slate-500 dark:border-slate-800"><tr><th class="px-4 py-3">Usuario</th><th class="px-4 py-3">Rol</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3 text-right">Acciones</th></tr></thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                <tr v-for="user in users" :key="user.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                    <td class="px-4 py-3"><button type="button" class="flex items-center gap-3 text-left" @click="$emit('view', user)"><UserAvatar :name="user.name" :src="user.avatar"/><span><strong class="block text-sm text-slate-900 dark:text-white">{{ user.name }}</strong><span class="text-xs text-slate-500">{{ user.email }}</span></span></button></td>
                    <td class="px-4 py-3 text-sm text-slate-600 dark:text-slate-300">{{ user.role }}</td><td class="px-4 py-3"><UserStatusBadge :status="user.status"/></td>
                    <td class="px-4 py-3 text-right"><button type="button" class="rounded-lg px-3 py-2 text-sm font-bold text-institution hover:bg-institution-soft" @click="$emit('edit', user)">Editar</button></td>
                </tr>
            </tbody>
        </table>
        <p v-if="!users.length" class="px-4 py-10 text-center text-sm text-slate-500">No hay usuarios para mostrar.</p>
    </div>
</template>
