<script setup>
defineProps({ item: { type: Object, required: true } });
defineEmits(['read', 'archive']);
</script>
<template>
    <div class="flex w-full gap-3 rounded-lg px-3 py-3 text-left hover:bg-slate-50 dark:hover:bg-slate-800">
        <span :class="['mt-1 h-2 w-2 shrink-0 rounded-full', item.unread ? 'bg-institution' : 'bg-slate-300']"></span>
        <span><strong class="block text-sm text-slate-900 dark:text-white">{{ item.title }}</strong><span class="mt-0.5 block text-xs text-slate-600 dark:text-slate-300">{{ item.text }}</span><span class="mt-1 block text-[11px] text-slate-400">{{ item.time }}</span></span>
        <span class="ml-auto flex flex-col items-end gap-1">
            <button v-if="item.unread" type="button" class="text-[11px] font-bold text-institution" @click="$emit('read')">Leída</button>
            <button type="button" class="text-[11px] text-slate-500" @click="$emit('archive')">Archivar</button>
        </span>
    </div>
</template>
