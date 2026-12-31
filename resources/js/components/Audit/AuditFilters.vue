<script setup>
defineProps({ modelValue: Object });
defineEmits(['update:modelValue']);

const actions = [
    { value: '', label: 'Todas' },
    { value: 'auth.login', label: 'Inicio de sesión' },
    { value: 'auth.logout', label: 'Cierre de sesión' },
    { value: 'billing.document.generated', label: 'Documento de facturación generado' },
    { value: 'billing.document.downloaded', label: 'Documento de facturación descargado' },
    { value: 'user.created', label: 'Usuario creado' },
    { value: 'user.updated', label: 'Usuario actualizado' },
    { value: 'user.deleted', label: 'Usuario eliminado' },
    { value: 'role.created', label: 'Rol creado' },
    { value: 'role.updated', label: 'Rol actualizado' },
    { value: 'settings.updated', label: 'Configuración actualizada' },
];
</script>
<template>
    <div class="grid gap-3 sm:grid-cols-3">
        <label class="grid gap-1 text-xs font-bold text-slate-500">Usuario
            <input :value="modelValue.user" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-900" placeholder="Buscar usuario" @input="$emit('update:modelValue', { ...modelValue, user: $event.target.value })"/>
        </label>
        <label class="grid gap-1 text-xs font-bold text-slate-500">Acción
            <select :value="modelValue.action" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-900" @change="$emit('update:modelValue', { ...modelValue, action: $event.target.value })">
                <option v-for="action in actions" :key="action.value" :value="action.value">{{ action.label }}</option>
            </select>
        </label>
        <label class="grid gap-1 text-xs font-bold text-slate-500">Desde
            <input type="date" :value="modelValue.from" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-900" @input="$emit('update:modelValue', { ...modelValue, from: $event.target.value })"/>
        </label>
    </div>
</template>
