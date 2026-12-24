<script setup>
import { reactive, watch } from 'vue';
const props = defineProps({ modelValue: Object });
const emit = defineEmits(['update:modelValue', 'save']);
const form = reactive({ institution_name: 'COVAF', timezone: 'America/Mexico_City', language: 'es' });
watch(() => props.modelValue, (value) => Object.assign(form, value || {}), { immediate: true });
function save() { emit('update:modelValue', { ...form }); emit('save', { ...form }); }
</script>
<template>
    <form class="grid gap-4" @submit.prevent="save"><div class="grid gap-4 sm:grid-cols-2"><label class="grid gap-1 text-sm font-bold">Nombre institucional<input v-model="form.institution_name" class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-900"/></label><label class="grid gap-1 text-sm font-bold">Idioma<select v-model="form.language" class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-900"><option value="es">Español</option><option value="en">English</option></select></label></div><label class="grid gap-1 text-sm font-bold">Zona horaria<input v-model="form.timezone" class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-900"/></label><div class="flex justify-end"><button type="submit" class="rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white">Guardar general</button></div></form>
</template>
