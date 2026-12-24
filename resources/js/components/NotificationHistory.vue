<script setup>
import NotificationItem from './NotificationItem.vue';
import { ref, onMounted } from 'vue';
import { apiGet } from '../api';
const items = ref([
    { id: 1, title: 'Acceso registrado', text: 'Se inició sesión desde un dispositivo nuevo.', time: 'Hace 8 min', unread: true },
    { id: 2, title: 'Permisos actualizados', text: 'Cambios de autorización registrados.', time: 'Hace 1 h', unread: true },
]);
onMounted(async () => {
    const result = await apiGet('/admin/notifications', null);
    if (Array.isArray(result?.notifications)) {
        items.value = result.notifications.map((item) => ({
            ...item,
            text: item.message,
            unread: !item.read_at,
            time: item.created_at ? new Date(item.created_at).toLocaleString() : '',
        }));
    }
});
</script>
<template>
    <div class="max-h-96 overflow-y-auto p-2">
        <NotificationItem v-for="item in items" :key="item.id" :item="item" @read="item.unread=false"/>
        <p v-if="!items.length" class="px-4 py-8 text-center text-sm text-slate-500">No tienes notificaciones.</p>
    </div>
</template>
