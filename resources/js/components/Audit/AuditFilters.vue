<script setup>
defineProps({ modelValue: Object });
defineEmits(['update:modelValue']);
</script>
<template>
    <div class="grid gap-3 sm:grid-cols-3"><label class="grid gap-1 text-xs font-bold text-slate-500">Usuario<input :value="modelValue.user" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-900" placeholder="Buscar usuario" @input="$emit('update:modelValue', { ...modelValue, user: $event.target.value })"/></label><label class="grid gap-1 text-xs font-bold text-slate-500">Acción<select :value="modelValue.action" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-900" @change="$emit('update:modelValue', { ...modelValue, action: $event.target.value })"><option value="">Todas</option><option value="create">Crear</option><option value="update">Actualizar</option><option value="delete">Eliminar</option><option value="login">Inicio de sesión</option></select></label><label class="grid gap-1 text-xs font-bold text-slate-500">Desde<input type="date" :value="modelValue.from" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal dark:border-slate-700 dark:bg-slate-900" @input="$emit('update:modelValue', { ...modelValue, from: $event.target.value })"/></label></div>
</template>
