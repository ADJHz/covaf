<script setup>
defineProps({ records: { type: Array, default: () => [] } });
defineEmits(['view']);
</script>
<template>
    <div class="overflow-x-auto"><table class="min-w-full text-left"><thead class="border-b text-xs uppercase tracking-wider text-slate-500 dark:border-slate-800"><tr><th class="px-4 py-3">Fecha</th><th class="px-4 py-3">Usuario</th><th class="px-4 py-3">Acción</th><th class="px-4 py-3">Detalle</th></tr></thead><tbody class="divide-y divide-slate-100 dark:divide-slate-800"><tr v-for="record in records" :key="record.id" class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" @click="$emit('view', record)"><td class="whitespace-nowrap px-4 py-3 text-sm text-slate-500">{{ record.date }}</td><td class="px-4 py-3 text-sm font-bold">{{ record.user }}</td>    <td class="px-4 py-3"><span class="rounded-full bg-institution-soft px-2 py-1 text-xs font-bold text-institution-strong">{{ record.actionLabel || record.action }}</span></td><td class="max-w-xs truncate px-4 py-3 text-sm text-slate-600 dark:text-slate-300">{{ record.detail }}</td></tr></tbody></table><p v-if="!records.length" class="px-4 py-10 text-center text-sm text-slate-500">No hay eventos registrados.</p></div>
</template>
