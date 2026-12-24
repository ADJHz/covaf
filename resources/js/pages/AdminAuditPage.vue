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
const filtered=computed(()=>records.value.filter((record)=>(!filters.user||record.user.toLowerCase().includes(filters.user.toLowerCase()))&&(!filters.action||record.action===filters.action)));
onMounted(async()=>{
    const result=await apiGet('/api/admin/audit-logs',null);
    const data=Array.isArray(result?.data) ? result.data : [];
    records.value=data.map((record)=>({
        ...record,
        date: record.created_at ? new Date(record.created_at).toLocaleString() : '',
        user: record.user?.name ?? 'Sistema',
        detail: record.new_values
            ? JSON.stringify(record.new_values)
            : record.action,
    }));
});
</script>
<template><div class="grid gap-5"><div><p class="text-xs font-bold uppercase text-institution">Seguridad</p><h2 class="text-2xl font-bold dark:text-white">Auditoría</h2></div><section class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><AuditFilters v-model="filters"/><div class="mt-5 grid gap-5 xl:grid-cols-[1fr_240px]"><AuditTable :records="filtered" @view="selected=$event"/><aside class="border-t pt-5 xl:border-l xl:border-t-0 xl:pl-5"><h3 class="mb-4 text-sm font-bold">Actividad reciente</h3><Timeline :records="filtered.slice(0,5)"/></aside></div></section><AuditDetails :record="selected" @close="selected=null"/></div></template>
