<script setup>
import { reactive, watch } from 'vue';
import PermissionMatrix from './PermissionMatrix.vue';
const props = defineProps({ role: Object, permissionOptions: { type: Array, default: () => [] } });
const emit = defineEmits(['save', 'cancel']);
const form = reactive({ id: null, name: '', description: '', permissions: [] });
watch(() => props.role, (value) => Object.assign(form, value
    ? {
        id: value.id,
        name: value.name,
        slug: value.slug,
        description: value.description,
        permissions: value.permissions?.map((permission) =>
            typeof permission === 'object' ? permission.id : permission,
        ) ?? [],
    }
    : { id: null, name: '', slug: '', description: '', permissions: [] }), { immediate: true });
</script>
<template>
    <form class="grid gap-5" @submit.prevent="$emit('save', { ...form, permissions: [...form.permissions] })">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="grid gap-1 text-sm font-bold">Nombre<input v-model="form.name" required class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-900"/></label>
            <label class="grid gap-1 text-sm font-bold">Identificador<input v-model="form.slug" required placeholder="auditor" class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-900"/></label>
        </div>
        <label class="grid gap-1 text-sm font-bold">Descripción<textarea v-model="form.description" rows="3" class="rounded-lg border border-slate-300 px-3 py-2 dark:border-slate-700 dark:bg-slate-900"/></label>
        <PermissionMatrix v-model="form.permissions" :permissions="permissionOptions"/>
        <div class="flex justify-end gap-2"><button type="button" class="rounded-lg border px-4 py-2 text-sm font-bold" @click="$emit('cancel')">Cancelar</button><button type="submit" class="rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white">Guardar</button></div>
    </form>
</template>
