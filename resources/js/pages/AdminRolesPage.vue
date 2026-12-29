<script setup>
import { ref, onMounted } from 'vue';
import RoleTable from '../components/Roles/RoleTable.vue';
import RoleForm from '../components/Roles/RoleForm.vue';
import { apiGet, apiSend } from '../api';
const roles = ref([]);
const permissionOptions = ref([]);
const error = ref('');
const modal = ref(false), selected = ref(null);
onMounted(async () => {
    const [roleResult, permissionResult] = await Promise.all([
        apiGet('/api/admin/roles', null, { cacheTtlMs: 15_000 }),
        apiGet('/api/admin/permissions', null, { cacheTtlMs: 15_000 }),
    ]);
    roles.value = Array.isArray(roleResult?.data?.data)
        ? roleResult.data.data
        : (Array.isArray(roleResult?.data) ? roleResult.data : []);
    permissionOptions.value = Array.isArray(permissionResult?.data?.data)
        ? permissionResult.data.data
        : (Array.isArray(permissionResult?.data) ? permissionResult.data : []);
});
async function save(payload) {
    error.value = '';
    try {
        const permissionIds = (payload.permissions ?? [])
            .map((permission) => typeof permission === 'number'
                ? permission
                : permissionOptions.value.find((item) => item.slug === permission || item.id === permission)?.id)
            .filter(Boolean);
        const body = {
            name: payload.name,
            slug: payload.slug ?? payload.name.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, ''),
            description: payload.description,
            permissions: permissionIds,
        };
        await apiSend(payload.id ? `/api/admin/roles/${payload.id}` : '/api/admin/roles', payload.id ? 'PUT' : 'POST', body);
        const result = await apiGet('/api/admin/roles', null, { cacheTtlMs: 15_000 });
        roles.value = Array.isArray(result?.data?.data)
            ? result.data.data
            : (Array.isArray(result?.data) ? result.data : []);
        modal.value=false;
    } catch (exception) {
        error.value = exception.message || 'No se pudo guardar el rol.';
    }
}
function edit(role=null) { selected.value=role ? {...role} : null; modal.value=true; }
</script>
<template><div class="grid gap-5"><div class="flex items-center justify-between"><div><p class="text-xs font-bold uppercase text-institution">Administración</p><h2 class="text-2xl font-bold dark:text-white">Roles y permisos</h2></div><button type="button" class="rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white" @click="edit()">Nuevo rol</button></div><p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{{ error }}</p><section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><RoleTable :roles="roles" @edit="edit"/></section><div v-if="modal" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" @click.self="modal=false"><section class="max-h-[90vh] w-full max-w-xl overflow-y-auto rounded-xl bg-white p-6 dark:bg-slate-900"><h2 class="mb-5 text-xl font-bold">{{ selected?.id ? 'Editar rol' : 'Nuevo rol' }}</h2><RoleForm :role="selected" :permission-options="permissionOptions" @save="save" @cancel="modal=false"/></section></div></div></template>
