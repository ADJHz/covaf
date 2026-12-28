<script setup>
import { reactive, watch } from 'vue';

const props = defineProps({ modelValue: Object });
const emit = defineEmits(['update:modelValue', 'save']);
const form = reactive({ email: true, security: true, audit: false });

watch(() => props.modelValue, (value) => Object.assign(form, value || {}), { immediate: true });

function save() {
    emit('update:modelValue', { ...form });
    emit('save', { ...form });
}

const options = [
    {
        key: 'email',
        title: 'Notificaciones por correo',
        description: 'Permite enviar por correo las notificaciones importantes que se determinen en el sistema.',
    },
    {
        key: 'security',
        title: 'Alertas de seguridad',
        description: 'Controla avisos como accesos, cambios de contraseña y acciones administrativas sensibles.',
    },
    {
        key: 'audit',
        title: 'Resumen de auditoría',
        description: 'Controla el envío periódico de resúmenes con actividad registrada en el sistema.',
    },
];
</script>

<template>
    <form class="grid gap-3" @submit.prevent="save">
        <div v-for="option in options" :key="option.key"
            class="flex items-center justify-between gap-4 rounded-xl border border-slate-200 bg-white px-4 py-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
            <div class="min-w-0">
                <p class="text-sm font-bold text-slate-900 dark:text-white">{{ option.title }}</p>
                <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-300">{{ option.description }}</p>
            </div>

            <label class="relative inline-flex shrink-0 cursor-pointer items-center">
                <input v-model="form[option.key]" type="checkbox" class="peer sr-only">
                <span
                    class="h-6 w-11 rounded-full bg-slate-300 transition-colors duration-200 peer-focus-visible:ring-2 peer-focus-visible:ring-institution peer-focus-visible:ring-offset-2 peer-checked:bg-institution dark:bg-slate-700 dark:peer-focus-visible:ring-offset-slate-900"
                    aria-hidden="true"
                ></span>
                <span
                    class="absolute left-1 h-4 w-4 rounded-full bg-white shadow transition-transform duration-200 peer-checked:translate-x-5"
                    aria-hidden="true"
                ></span>
                <span class="sr-only">{{ option.title }}</span>
            </label>
        </div>

        <div class="flex justify-end pt-1">
            <button type="submit" class="rounded-lg bg-institution px-4 py-2.5 text-sm font-bold text-white shadow-sm hover:bg-institution-strong">
                Guardar avisos
            </button>
        </div>
    </form>
</template>
