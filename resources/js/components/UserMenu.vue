<script setup>
import { ref } from 'vue';
import UserAvatar from './UserAvatar.vue';
defineProps({ name: String, email: String, avatar: String });
const open = ref(false);
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
</script>
<template>
    <div class="relative">
        <button type="button" class="flex items-center gap-2 rounded-lg p-1 text-white" :aria-expanded="open" aria-haspopup="menu" @click="open = !open">
            <UserAvatar :name="name" :src="avatar" size="sm"/>
            <span class="hidden max-w-32 truncate text-sm font-semibold md:block">{{ name || 'Usuario' }}</span>
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="m5 7 5 5 5-5H5Z"/></svg>
        </button>
        <div v-if="open" class="absolute right-0 z-50 mt-2 w-64 rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900" role="menu">
            <div class="border-b border-slate-100 px-3 py-2 dark:border-slate-800"><p class="truncate text-sm font-bold text-slate-900 dark:text-white">{{ name || 'Usuario' }}</p><p class="truncate text-xs text-slate-500">{{ email }}</p></div>
            <a href="/admin/settings" class="block rounded-lg px-3 py-2 text-sm text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800" role="menuitem">Configuración</a>
            <form method="POST" action="/logout"><input type="hidden" name="_token" :value="csrfToken"><button type="submit" class="w-full rounded-lg px-3 py-2 text-left text-sm text-red-700 hover:bg-red-50" role="menuitem">Cerrar sesión</button></form>
        </div>
    </div>
</template>
