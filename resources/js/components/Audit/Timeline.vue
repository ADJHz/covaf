<script setup>
defineProps({ records: { type: Array, default: () => [] } });
</script>
<template>
    <ol class="grid gap-4">
        <li v-for="record in records" :key="record.id"
            class="relative border-l-2 border-institution pl-4">
            <span class="absolute -left-[5px] top-1 h-2 w-2 rounded-full bg-institution"></span>
            <time class="block text-xs text-slate-500">{{ record.date }}</time>
            <p class="mt-1 text-sm font-bold leading-5">
                {{ record.actionLabel || record.action }}
                <span class="font-normal text-slate-500">· {{ record.user }}</span>
            </p>
        </li>
    </ol>
    <p v-if="!records.length" class="text-sm text-slate-500">Sin actividad reciente.</p>
</template>
