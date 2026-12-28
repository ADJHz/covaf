<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import AuditFilters from '../components/Audit/AuditFilters.vue';
import AuditTable from '../components/Audit/AuditTable.vue';
import AuditDetails from '../components/Audit/AuditDetails.vue';
import Timeline from '../components/Audit/Timeline.vue';
import { apiGet } from '../api';
const filters = reactive({ user:'', action:'', from:'' });
const records = ref([]);
const selected=ref(null);
const actionLabels = {
    'auth.login': 'Inicio de sesión',
    'auth.logout': 'Cierre de sesión',
    'profile.updated': 'Perfil actualizado',
    'password.changed': 'Contraseña cambiada',
    'avatar.updated': 'Fotografía actualizada',
    'avatar.deleted': 'Fotografía eliminada',
    'user.created': 'Usuario creado',
    'user.updated': 'Usuario actualizado',
    'user.deleted': 'Usuario eliminado',
    'role.created': 'Rol creado',
    'role.updated': 'Rol actualizado',
    'role.deleted': 'Rol eliminado',
    'permission.created': 'Permiso creado',
    'permission.updated': 'Permiso actualizado',
    'permission.deleted': 'Permiso eliminado',
    'settings.updated': 'Configuración actualizada',
};

function formatAction(action) {
    return actionLabels[action] ?? action.replaceAll('.', ' ');
}

function formatDetail(record) {
    if (record.action === 'auth.login') {
        return 'El usuario inició sesión correctamente.';
    }
    if (record.action === 'auth.logout') {
        return 'El usuario cerró su sesión.';
    }
    if (record.action === 'password.changed') {
        return 'Se cambió la contraseña sin modificar ni exponer el secreto.';
    }
    if (record.action === 'avatar.updated') {
        return 'Se actualizó la fotografía de perfil.';
    }
    if (record.action === 'avatar.deleted') {
        return 'Se eliminó la fotografía de perfil.';
    }
    if (record.new_values?.name) {
        return `Nombre actualizado: ${record.new_values.name}`;
    }
    if (record.new_values?.email) {
        return `Correo actualizado: ${record.new_values.email}`;
    }
    if (record.new_values?.active !== undefined) {
        return record.new_values.active ? 'Cuenta habilitada.' : 'Cuenta inhabilitada.';
    }
    if (record.new_values?.keys) {
        return `Configuraciones modificadas: ${record.new_values.keys.join(', ')}`;
    }
    return 'Acción registrada correctamente.';
}

const filtered=computed(()=>records.value.filter((record)=>(!filters.user||record.user.toLowerCase().includes(filters.user.toLowerCase()))&&(!filters.action||record.action===filters.action)));
onMounted(async()=>{
    const result=await apiGet('/api/admin/audit-logs',null);
    const data=Array.isArray(result?.data) ? result.data : [];
    records.value=data.map((record)=>({
        ...record,
        date: record.created_at ? new Date(record.created_at).toLocaleString() : '',
        user: record.user?.name ?? 'Sistema',
        actionLabel: formatAction(record.action),
        detail: formatDetail(record),
        ipAddress: record.ip_address ?? '',
        userAgent: record.user_agent ?? '',
    }));
});
</script>
<template><div class="grid gap-5"><div><p class="text-xs font-bold uppercase text-institution">Seguridad</p><h2 class="text-2xl font-bold dark:text-white">Auditoría</h2></div><section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><AuditFilters v-model="filters"/><div class="mt-5 grid gap-5 xl:grid-cols-[1fr_240px]"><AuditTable :records="filtered" @view="selected=$event"/><aside class="border-t pt-5 xl:border-l xl:border-t-0 xl:pl-5"><h3 class="mb-4 text-sm font-bold">Actividad reciente</h3><Timeline :records="filtered.slice(0,5)"/></aside></div></section><AuditDetails :record="selected" @close="selected=null"/></div></template>
