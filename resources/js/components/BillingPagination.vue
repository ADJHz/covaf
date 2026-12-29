<script setup>
defineProps({
    currentPage: { type: Number, default: 1 },
    lastPage: { type: Number, default: 1 },
    total: { type: Number, default: 0 },
});

const emit = defineEmits(['change']);
</script>

<template>
    <nav v-if="lastPage > 1" class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 p-3 text-sm dark:border-slate-800" aria-label="Paginación">
        <span class="text-slate-600 dark:text-slate-300">Página {{ currentPage }} de {{ lastPage }} · {{ total }} registros</span>
        <div class="flex gap-2">
            <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 font-semibold disabled:opacity-50 dark:border-slate-700" :disabled="currentPage <= 1" @click="emit('change', currentPage - 1)">Anterior</button>
            <button type="button" class="rounded-lg border border-slate-300 px-3 py-1.5 font-semibold disabled:opacity-50 dark:border-slate-700" :disabled="currentPage >= lastPage" @click="emit('change', currentPage + 1)">Siguiente</button>
        </div>
    </nav>
</template>
