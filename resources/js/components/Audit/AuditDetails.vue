<script setup>
defineProps({ record: Object });
defineEmits(['close']);
</script>
<template>
    <div v-if="record" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" role="dialog" aria-modal="true" @click.self="$emit('close')"><section class="w-full max-w-lg rounded-xl bg-white p-6 shadow-2xl dark:bg-slate-900"><div class="flex items-start justify-between"><div><p class="text-xs font-bold uppercase text-slate-500">Detalle de auditoría</p><h2 class="mt-1 text-lg font-bold">{{ record.action }}</h2></div><button type="button" class="icon-button" aria-label="Cerrar" @click="$emit('close')">×</button></div><dl class="mt-5 grid gap-3 text-sm"><div><dt class="text-slate-500">Usuario</dt><dd class="font-bold">{{ record.user }}</dd></div><div><dt class="text-slate-500">Fecha</dt><dd class="font-bold">{{ record.date }}</dd></div><div><dt class="text-slate-500">Detalle</dt><dd class="mt-1 rounded-lg bg-slate-50 p-3 dark:bg-slate-800">{{ record.detail }}</dd></div></dl></section></div>
</template>
