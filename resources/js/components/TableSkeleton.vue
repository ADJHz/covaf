<script setup>
defineProps({
    rows: { type: Number, default: 5 },
});
</script>

<template>
    <div class="grid gap-3 p-4" aria-hidden="true">
        <div v-for="row in rows" :key="row" class="h-12 animate-pulse rounded-lg bg-slate-100 dark:bg-slate-800"></div>
    </div>
</template>
