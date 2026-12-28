<script setup>
import { ref } from 'vue';
import UserAvatar from '../UserAvatar.vue';
const props = defineProps({ name: String, modelValue: String });
const emit = defineEmits(['update:modelValue', 'file']);
const preview = ref(props.modelValue);
function onFile(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
        event.target.value = '';
        emit('file', null);
        return;
    }
    if (file.size > 2 * 1024 * 1024) {
        event.target.value = '';
        emit('file', null);
        return;
    }
    preview.value = URL.createObjectURL(file);
    emit('update:modelValue', preview.value);
    emit('file', file);
}
</script>
<template>
    <div class="flex items-center gap-4"><UserAvatar :name="name" :src="preview" size="lg"/><label class="cursor-pointer rounded-lg border border-slate-300 px-3 py-2 text-sm font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200">Cambiar imagen<input type="file" accept="image/*" class="sr-only" @change="onFile"/></label></div>
</template>
