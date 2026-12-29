<script setup>
defineProps({ name: { type: String, default: '' }, src: { type: String, default: '' }, size: { type: String, default: 'md' } });
const initials = (name) => name.split(' ').map((part) => part[0]).join('').slice(0, 2).toUpperCase();
</script>
<template>
    <span :class="['inline-grid shrink-0 place-items-center rounded-full bg-institution-soft font-bold text-institution-strong', size === 'lg' ? 'h-14 w-14 text-lg' : size === 'sm' ? 'h-8 w-8 text-xs' : 'h-10 w-10 text-sm']">
        <img v-if="src" :src="src" alt="" loading="lazy" decoding="async" class="h-full w-full rounded-full object-cover"/>
        <span v-else>{{ initials(name) || 'U' }}</span>
    </span>
</template>
