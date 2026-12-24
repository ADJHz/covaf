<script setup>
import { reactive, watch } from 'vue';
const props = defineProps({ modelValue: Object });
const emit = defineEmits(['update:modelValue', 'save']);
const form = reactive({ email: true, security: true, audit: false });
watch(() => props.modelValue, (value) => Object.assign(form, value || {}), { immediate: true });
function save() { emit('update:modelValue', { ...form }); emit('save', { ...form }); }
</script>
<template>
    <form class="grid gap-3" @submit.prevent="save"><label v-for="(label,key) in {email:'Notificaciones por correo',security:'Alertas de seguridad',audit:'Resumen de auditoría'}" :key="key" class="flex items-center justify-between gap-4 rounded-lg border border-slate-200 px-4 py-3 dark:border-slate-800"><span class="text-sm font-bold">{{ label }}</span><input v-model="form[key]" type="checkbox" class="h-4 w-4 accent-institution"/></label><div class="flex justify-end"><button type="submit" class="rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white">Guardar avisos</button></div></form>
</template>
