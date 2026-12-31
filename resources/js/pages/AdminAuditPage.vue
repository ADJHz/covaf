<script setup>
import { defineAsyncComponent, ref, reactive, onMounted, onUnmounted } from 'vue';
import AuditFilters from '../components/Audit/AuditFilters.vue';
import AuditTable from '../components/Audit/AuditTable.vue';
import TableSkeleton from '../components/TableSkeleton.vue';
import Timeline from '../components/Audit/Timeline.vue';
import BillingPagination from '../components/BillingPagination.vue';
import { apiGet } from '../api';
const AuditDetails = defineAsyncComponent(() => import('../components/Audit/AuditDetails.vue'));
const filters = reactive({ user:'', action:'', from:'' });
const records = ref([]);
const selected=ref(null);
const loading = ref(false);
const error = ref('');
const currentPage = ref(1);
const lastPage = ref(1);
const totalRecords = ref(0);
let recordsController = null;
let recordsRequestId = 0;
let userSearchTimer = null;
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
    'billing.document.generated': 'Documento de facturación generado',
    'billing.document.downloaded': 'Documento de facturación descargado',
};

function formatAction(action, record) {
    if (action === 'billing.document.generated' || action === 'billing.document.downloaded') {
        const documentType = record?.new_values?.document_type;
        const verb = action === 'billing.document.generated' ? 'generado' : 'descargado';

        if (documentType === 'oficio') {
            return `Oficio ${verb}`;
        }
        if (documentType === 'solicitud') {
            return `Solicitud de facturación ${verb}`;
        }
    }

    return actionLabels[action] ?? action.replaceAll('.', ' ');
}

function formatDetail(record) {
    if (record.action === 'billing.document.generated' || record.action === 'billing.document.downloaded') {
        const isGenerated = record.action === 'billing.document.generated';
        const documentType = record.new_values?.document_type;
        const documentName = documentType === 'oficio'
            ? 'el oficio'
            : documentType === 'solicitud'
                ? 'la solicitud de facturación'
                : 'el documento de facturación';
        const officeSequence = record.new_values?.office_sequence;
        const reference = officeSequence ? ` con número ${officeSequence}` : '';
        const verb = isGenerated ? 'generó' : 'descargó';

        return `Se ${verb} ${documentName}${reference}.`;
    }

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

async function loadRecords(page = currentPage.value) {
    recordsController?.abort();
    recordsController = new AbortController();
    const requestId = ++recordsRequestId;
    const { signal } = recordsController;
    const params = new URLSearchParams({ page: String(page), per_page: '30' });
    if (filters.user.trim()) {
        params.set('user', filters.user.trim());
    }
    if (filters.action) {
        params.set('action', filters.action);
    }
    if (filters.from) {
        params.set('from', filters.from);
    }

    currentPage.value = page;
    loading.value = true;
    error.value = '';
    try {
        const result = await apiGet(`/api/admin/audit-logs?${params}`, null, { signal });
        if (requestId !== recordsRequestId) {
            return;
        }

        if (!Array.isArray(result?.data)) {
            error.value = 'No se pudieron cargar los eventos de auditoría.';
            return;
        }

        records.value = result.data.map((record) => ({
            ...record,
            createdAt: record.created_at ?? '',
            date: record.created_at ? new Date(record.created_at).toLocaleString() : '',
            user: record.user?.name ?? 'Sistema',
            actionLabel: formatAction(record.action, record),
            detail: formatDetail(record),
            ipAddress: record.ip_address ?? '',
            userAgent: record.user_agent ?? '',
        }));
        currentPage.value = result.current_page ?? page;
        lastPage.value = result.last_page ?? 1;
        totalRecords.value = result.total ?? records.value.length;
    } finally {
        if (requestId === recordsRequestId) {
            loading.value = false;
        }
    }
}

function updateFilters(updatedFilters) {
    const userChanged = filters.user !== updatedFilters.user;
    const serverFilterChanged = filters.action !== updatedFilters.action || filters.from !== updatedFilters.from;
    Object.assign(filters, updatedFilters);

    if (serverFilterChanged) {
        window.clearTimeout(userSearchTimer);
        loadRecords(1);
        return;
    }

    if (userChanged) {
        window.clearTimeout(userSearchTimer);
        recordsRequestId += 1;
        recordsController?.abort();
        loading.value = true;
        error.value = '';
        userSearchTimer = window.setTimeout(() => loadRecords(1), 300);
    }
}

function changePage(page) {
    window.clearTimeout(userSearchTimer);
    loadRecords(page);
}

onMounted(() => loadRecords());
onUnmounted(() => {
    window.clearTimeout(userSearchTimer);
    recordsRequestId += 1;
    recordsController?.abort();
});
</script>
<template>
    <div class="grid gap-5">
        <div><p class="text-xs font-bold uppercase text-institution">Seguridad</p><h2 class="text-2xl font-bold dark:text-white">Auditoría</h2></div>
        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{{ error }}</p>
        <section class="app-table-panel rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900" :aria-busy="loading">
            <AuditFilters :model-value="filters" @update:model-value="updateFilters"/>
            <p v-if="loading" class="sr-only" role="status">Cargando eventos de auditoría...</p>
            <TableSkeleton v-if="loading && !records.length" :rows="6" class="mt-5"/>
            <div v-else class="mt-5 grid gap-5 xl:grid-cols-[1fr_240px]">
                <AuditTable :records="records" @view="selected=$event"/>
                <aside class="border-t pt-5 xl:border-l xl:border-t-0 xl:pl-5">
                    <h3 class="mb-4 text-sm font-bold">Actividad reciente</h3>
                    <Timeline :records="records.slice(0,5)"/>
                </aside>
            </div>
            <p v-if="loading && records.length" class="mt-3 text-xs text-slate-500" role="status">Actualizando eventos de auditoría...</p>
            <BillingPagination :current-page="currentPage" :last-page="lastPage" :total="totalRecords" @change="changePage"/>
        </section>
        <Suspense v-if="selected">
            <AuditDetails :record="selected" @close="selected=null"/>
            <template #fallback><p class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 text-sm text-white" role="status">Cargando detalle...</p></template>
        </Suspense>
    </div>
</template>
