<script setup>
defineProps({ records: { type: Array, default: () => [] } });
</script>
<template>
    <ol class="grid gap-4"><li v-for="record in records" :key="record.id" class="relative border-l-2 border-institution pl-4"><span class="absolute -left-[5px] top-1 h-2 w-2 rounded-full bg-institution"></span><time class="text-xs text-slate-500">{{ record.date }}</time><p class="text-sm font-bold">{{ record.action }} · {{ record.user }}</p></li></ol>
</template>
