<script setup>
import { reactive, watch } from 'vue';
import UserAvatarUpload from './UserAvatarUpload.vue';
const props = defineProps({ user: Object, roles: { type: Array, default: () => [] } });
const emit = defineEmits(['save', 'cancel']);
const form = reactive({ id: null, name: '', email: '', role: 'Administrador', status: 'active', avatar: '', avatarFile: null, password: '', passwordConfirmation: '' });
watch(() => props.user, (value) => Object.assign(form, value || { id: null, name: '', email: '', role: 'Administrador', status: 'active', avatar: '', avatarFile: null, password: '', passwordConfirmation: '' }), { immediate: true });
</script>
<template>
    <form class="grid gap-5" @submit.prevent="$emit('save', { ...form })">
        <UserAvatarUpload v-model="form.avatar" :name="form.name" @file="form.avatarFile = $event"/>
        <div class="grid gap-4 sm:grid-cols-2"><label class="grid gap-1 text-sm font-bold text-slate-700 dark:text-slate-200">Nombre<input v-model="form.name" required class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-900"/></label><label class="grid gap-1 text-sm font-bold text-slate-700 dark:text-slate-200">Correo<input v-model="form.email" type="email" required class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-900"/></label></div>
        <div class="grid gap-4 sm:grid-cols-2"><label class="grid gap-1 text-sm font-bold text-slate-700 dark:text-slate-200">Rol<select v-model="form.role" class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-900"><option v-for="role in roles" :key="role" :value="role">{{ role }}</option></select></label><label class="grid gap-1 text-sm font-bold text-slate-700 dark:text-slate-200">Estado<select v-model="form.status" class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-900"><option value="active">Activo</option><option value="inactive">Inactivo</option></select></label></div>
        <div v-if="!form.id" class="grid gap-4 sm:grid-cols-2">
            <label class="grid gap-1 text-sm font-bold text-slate-700 dark:text-slate-200">Contraseña<input v-model="form.password" type="password" minlength="12" required autocomplete="new-password" class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-900"/></label>
            <label class="grid gap-1 text-sm font-bold text-slate-700 dark:text-slate-200">Confirmar contraseña<input v-model="form.passwordConfirmation" type="password" minlength="12" required autocomplete="new-password" class="rounded-lg border border-slate-300 px-3 py-2 font-normal dark:border-slate-700 dark:bg-slate-900"/></label>
        </div>
        <div class="flex justify-end gap-2"><button type="button" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-bold text-slate-700" @click="$emit('cancel')">Cancelar</button><button type="submit" class="rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white hover:bg-institution-strong">Guardar</button></div>
    </form>
</template>
