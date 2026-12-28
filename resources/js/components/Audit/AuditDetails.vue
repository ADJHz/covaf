<script setup>
defineProps({ record: Object });
defineEmits(['close']);
</script>
<template>
    <div v-if="record" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4"
        role="dialog" aria-modal="true" @click.self="$emit('close')">
        <section class="w-full max-w-lg rounded-xl bg-white p-6 shadow-2xl dark:bg-slate-900">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase text-slate-500">Detalle de auditoría</p>
                    <h2 class="mt-1 text-lg font-bold">{{ record.actionLabel || record.action }}</h2>
                </div>
                <button type="button" class="icon-button" aria-label="Cerrar" @click="$emit('close')">×</button>
            </div>
            <dl class="mt-5 grid gap-3 text-sm">
                <div class="grid gap-1">
                    <dt class="text-slate-500">Usuario</dt>
                    <dd class="font-bold">{{ record.user }}</dd>
                </div>
                <div class="grid gap-1">
                    <dt class="text-slate-500">Fecha</dt>
                    <dd class="font-bold">{{ record.date }}</dd>
                </div>
                <div class="grid gap-1">
                    <dt class="text-slate-500">Detalle</dt>
                    <dd class="rounded-lg border border-slate-200 bg-slate-50 p-3 leading-6 dark:border-slate-800 dark:bg-slate-800">
                        {{ record.detail }}
                    </dd>
                </div>
                <div v-if="record.ipAddress" class="grid gap-1">
                    <dt class="text-slate-500">Dirección IP</dt>
                    <dd class="font-mono text-xs">{{ record.ipAddress }}</dd>
                </div>
                <div v-if="record.userAgent" class="grid gap-1">
                    <dt class="text-slate-500">Navegador o dispositivo</dt>
                    <dd class="text-xs leading-5 text-slate-600 dark:text-slate-300">{{ record.userAgent }}</dd>
                </div>
            </dl>
        </section>
    </div>
</template>
