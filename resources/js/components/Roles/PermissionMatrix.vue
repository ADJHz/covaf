<script setup>
const props = defineProps({
    permissions: { type: Array, default: () => [] },
    modelValue: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue']);

function isSelected(permission) {
    return props.modelValue.some((value) =>
        typeof value === 'object' ? value.id === permission.id : value === permission.id,
    );
}

function toggle(permission) {
    const next = isSelected(permission)
        ? props.modelValue.filter((value) =>
            typeof value === 'object' ? value.id !== permission.id : value !== permission.id,
        )
        : [...props.modelValue, permission.id];
    emit('update:modelValue', next);
}
</script>
<template>
    <fieldset class="grid gap-2 rounded-xl border border-slate-200 p-4 dark:border-slate-800">
        <legend class="px-2 text-sm font-bold text-slate-700 dark:text-slate-200">Permisos</legend>
        <label v-for="permission in permissions" :key="permission.id"
            class="flex items-center gap-3 rounded-lg px-2 py-2 text-sm text-slate-700 hover:bg-slate-50 dark:text-slate-200 dark:hover:bg-slate-800">
            <input type="checkbox" :checked="isSelected(permission)" class="h-4 w-4 accent-institution" @change="toggle(permission)" />
            <span>
                <strong>{{ permission.name }}</strong>
                <small class="block text-slate-500">{{ permission.slug }}</small>
            </span>
        </label>
    </fieldset>
</template>
