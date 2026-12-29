<script setup>
defineProps({
    label: { type: String, default: 'Cargando información' },
});
</script>

<template>
    <span class="inline-flex items-center gap-2" role="status" :aria-label="label">
        <span aria-hidden="true" class="size-4 animate-spin rounded-full border-2 border-current border-r-transparent"></span>
        <span class="sr-only">{{ label }}</span>
    </span>
</template>
