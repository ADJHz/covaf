<script setup>
import { defineAsyncComponent, ref, onMounted, onUnmounted } from 'vue';
import UserTable from '../components/Users/UserTable.vue';
import TableSkeleton from '../components/TableSkeleton.vue';
import BillingPagination from '../components/BillingPagination.vue';
import { apiGet, apiSend } from '../api';
const UserForm = defineAsyncComponent(() => import('../components/Users/UserForm.vue'));
const UserDetails = defineAsyncComponent(() => import('../components/Users/UserDetails.vue'));
const users = ref([]);
const roles = ref([]);
const loading = ref(false);
const error = ref('');
const search = ref('');
const currentPage = ref(1);
const lastPage = ref(1);
const totalUsers = ref(0);
const modal = ref(false);
const selected = ref(null);
const details = ref(null);
let usersController = null;
let searchTimer = null;
let usersRequestId = 0;

function normalizeUser(user) {
    return {
        ...user,
        role: user.roles?.[0]?.name ?? 'Sin rol',
        roleIds: user.roles?.map((role) => role.id) ?? [],
        status: user.active ? 'active' : 'inactive',
        avatar: user.avatar_path ? `/storage/${user.avatar_path}` : '',
        last_login: user.last_login_at ? new Date(user.last_login_at).toLocaleString() : 'Sin registro',
    };
}

async function loadRoles() {
    const roleResult = await apiGet('/api/admin/roles', null, { cacheTtlMs: 15_000 });
    const roleData = Array.isArray(roleResult?.data?.data)
        ? roleResult.data.data
        : (Array.isArray(roleResult?.data) ? roleResult.data : []);

    roles.value = roleData;
}

async function loadUsers(page = currentPage.value, term = search.value) {
    usersController?.abort();
    usersController = new AbortController();
    const requestId = ++usersRequestId;
    const { signal } = usersController;
    const params = new URLSearchParams({ page: String(page), per_page: '20' });
    if (term.trim()) {
        params.set('search', term.trim());
    }

    currentPage.value = page;
    loading.value = true;
    error.value = '';
    try {
        const userResult = await apiGet(`/api/admin/users?${params}`, null, { signal });
        if (requestId !== usersRequestId) {
            return;
        }

        if (!Array.isArray(userResult?.data)) {
            error.value = 'No se pudieron cargar los usuarios.';
            return;
        }

        users.value = userResult.data.map(normalizeUser);
        currentPage.value = userResult.current_page ?? page;
        lastPage.value = userResult.last_page ?? 1;
        totalUsers.value = userResult.total ?? users.value.length;
    } finally {
        if (requestId === usersRequestId) {
            loading.value = false;
        }
    }
}

function searchUsers() {
    window.clearTimeout(searchTimer);
    usersRequestId += 1;
    usersController?.abort();
    loading.value = false;
    searchTimer = window.setTimeout(() => loadUsers(1, search.value), 300);
}

function changePage(page) {
    window.clearTimeout(searchTimer);
    loadUsers(page, search.value);
}

onMounted(() => {
    loadUsers();
    loadRoles();
});

onUnmounted(() => {
    window.clearTimeout(searchTimer);
    usersRequestId += 1;
    usersController?.abort();
});

function edit(user = null) { selected.value = user ? { ...user } : null; modal.value = true; }
async function save(payload) {
    error.value = '';
    try {
        const rolesIds = payload.roleIds?.length
            ? payload.roleIds
            : roles.value.filter((role) => role.name === payload.role).map((role) => role.id);
        const body = {
            name: payload.name,
            email: payload.email,
            active: payload.status === 'active',
            roles: rolesIds,
        };
        if (payload.password) {
            body.password = payload.password;
            body.password_confirmation = payload.passwordConfirmation;
        }
        const saved = await apiSend(payload.id ? `/api/admin/users/${payload.id}` : '/api/admin/users', payload.id ? 'PUT' : 'POST', body);

        const targetUser = payload.id
            ? saved?.data
            : saved?.data;

        if (payload.avatarFile && targetUser?.id) {
            const formData = new FormData();
            formData.append('avatar', payload.avatarFile);

            const response = await fetch(`/api/admin/users/${targetUser.id}/avatar`, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: formData,
            });

            if (!response.ok) {
                const problem = await response.json().catch(() => null);
                throw new Error(problem?.message || 'No se pudo guardar la fotografía.');
            }

            const avatarResult = await response.json();
            const avatarUrl = avatarResult?.data?.avatar_url ?? '';

            if (payload.id === Number(document.querySelector('#app-header')?.dataset.userId)) {
                window.dispatchEvent(new CustomEvent('covaf:avatar-updated', {
                    detail: { avatarUrl },
                }));
            }
        }

        window.clearTimeout(searchTimer);
        await loadUsers(currentPage.value, search.value);
        modal.value = false;
    } catch (exception) {
        error.value = exception.message || 'No se pudo guardar el usuario.';
    }
}
</script>
<template>
    <div class="grid gap-5">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div><p class="text-xs font-bold uppercase tracking-wider text-institution">Administración</p><h2 class="text-2xl font-bold text-slate-950 dark:text-white">Usuarios</h2></div>
            <button type="button" class="rounded-lg bg-institution px-4 py-2 text-sm font-bold text-white" @click="edit()">Nuevo usuario</button>
        </div>
        <p v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm font-bold text-red-700">{{ error }}</p>
        <section class="app-table-panel rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900" :aria-busy="loading">
            <div class="border-b border-slate-100 p-4 dark:border-slate-800"><input v-model="search" type="search" placeholder="Buscar por nombre o correo" class="w-full max-w-md rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" @input="searchUsers"/></div>
            <p v-if="loading" class="sr-only" role="status">Cargando usuarios...</p>
            <TableSkeleton v-if="loading && !users.length" :rows="5"/>
            <div v-else>
                <p v-if="loading" class="px-4 py-2 text-xs text-slate-500" role="status">Actualizando usuarios...</p>
                <UserTable :users="users" @edit="edit" @view="details=$event"/>
            </div>
            <BillingPagination :current-page="currentPage" :last-page="lastPage" :total="totalUsers" @change="changePage"/>
        </section>
        <div v-if="modal" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" role="dialog" aria-modal="true" @click.self="modal=false">
            <section class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 dark:bg-slate-900">
                <h2 class="mb-5 text-xl font-bold">{{ selected?.id ? 'Editar usuario' : 'Nuevo usuario' }}</h2>
                <Suspense>
                    <UserForm :user="selected" :roles="roles.map((role) => role.name)" @save="save" @cancel="modal=false"/>
                    <template #fallback><p class="py-8 text-center text-sm text-slate-500" role="status">Cargando formulario...</p></template>
                </Suspense>
            </section>
        </div>
        <Suspense v-if="details">
            <UserDetails :user="details" @close="details=null"/>
            <template #fallback><p class="fixed inset-y-0 right-0 z-50 grid w-full max-w-md place-items-center bg-white text-sm text-slate-500 shadow-2xl dark:bg-slate-900" role="status">Cargando detalles...</p></template>
        </Suspense>
    </div>
</template>
