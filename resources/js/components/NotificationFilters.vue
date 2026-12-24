<script setup>
defineProps({ modelValue: String });
defineEmits(['update:modelValue']);
</script>
<template>
    <select :value="modelValue" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900" @change="$emit('update:modelValue', $event.target.value)">
        <option value="all">Todas</option><option value="unread">No leídas</option>
    </select>
</template>
