<script setup>
import { ref, reactive, onMounted } from 'vue';
import UserTable from '../components/Users/UserTable.vue';
import UserForm from '../components/Users/UserForm.vue';
import UserDetails from '../components/Users/UserDetails.vue';
import { apiGet, apiSend } from '../api';
const users = ref([]);
const roles = ref([]);
const loading = ref(false);
const error = ref('');
const search = ref('');
const modal = ref(false);
const selected = ref(null);
const details = ref(null);
const filtered = ref(users.value);
function applySearch() { filtered.value = users.value.filter((user) => `${user.name} ${user.email}`.toLowerCase().includes(search.value.toLowerCase())); }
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
async function loadUsers() {
    loading.value = true;
    error.value = '';
    const [userResult, roleResult] = await Promise.all([
        apiGet('/api/admin/users', null),
        apiGet('/api/admin/roles', null),
    ]);
    const data = Array.isArray(userResult?.data) ? userResult.data : [];
    users.value = data.map(normalizeUser);
    const roleData = Array.isArray(roleResult?.data?.data)
        ? roleResult.data.data
        : (Array.isArray(roleResult?.data) ? roleResult.data : []);
    roles.value = roleData;
    applySearch();
    loading.value = false;
}
onMounted(loadUsers);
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

        await loadUsers();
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
        <section class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <div class="border-b border-slate-100 p-4 dark:border-slate-800"><input v-model="search" type="search" placeholder="Buscar por nombre o correo" class="w-full max-w-md rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-950" @input="applySearch"/></div>
            <p v-if="loading" class="px-4 py-10 text-center text-sm text-slate-500">Cargando usuarios...</p>
            <UserTable v-else :users="filtered" @edit="edit" @view="details=$event"/>
        </section>
        <div v-if="modal" class="fixed inset-0 z-50 grid place-items-center bg-slate-950/40 p-4" role="dialog" aria-modal="true" @click.self="modal=false">
            <section class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 dark:bg-slate-900">
                <h2 class="mb-5 text-xl font-bold">{{ selected?.id ? 'Editar usuario' : 'Nuevo usuario' }}</h2>
                <UserForm :user="selected" :roles="roles.map((role) => role.name)" @save="save" @cancel="modal=false"/>
            </section>
        </div>
        <UserDetails v-if="details" :user="details" @close="details=null"/>
    </div>
</template>
