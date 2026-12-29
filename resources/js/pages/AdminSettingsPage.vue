<script setup>
import { ref, onMounted } from 'vue';
import GeneralSettings from '../components/Settings/GeneralSettings.vue';
import NotificationSettings from '../components/Settings/NotificationSettings.vue';
import { apiGet, apiSend } from '../api';
const tab=ref('general');
const general=ref({ institution_name:'COVAF', timezone:'America/Mexico_City', language:'es' });
const notifications=ref({ email:true, security:true, audit:false });
const saved=ref('');
onMounted(async()=>{
    const result=await apiGet('/api/admin/settings',null,{ cacheTtlMs: 15_000 });
    const data=Array.isArray(result?.data)?result.data:[];
    if(data.length){
        general.value={
            institution_name:data.find((item)=>item.key==='institution_name')?.value??general.value.institution_name,
            timezone:data.find((item)=>item.key==='timezone')?.value??general.value.timezone,
            language:data.find((item)=>item.key==='language')?.value??general.value.language,
        };
        notifications.value={
            email: ['true','1',1,true].includes(data.find((item)=>item.key==='notifications_email')?.value),
            security: ['true','1',1,true].includes(data.find((item)=>item.key==='notifications_security')?.value),
            audit: ['true','1',1,true].includes(data.find((item)=>item.key==='notifications_audit')?.value),
        };
    }
});
async function save(section,payload){
    try{
        const settings=Object.entries(payload).map(([key,value])=>({
            key: section === 'notifications' ? `notifications_${key}` : key,
            value,
            type: typeof value === 'boolean' ? 'boolean' : typeof value === 'number' ? 'integer' : 'string',
        }));
        await apiSend('/api/admin/settings', 'PUT', { settings });
        saved.value='Configuración guardada';
        setTimeout(()=>saved.value='',2500);
    }catch(error){
        saved.value=error.message;
    }
}
</script>
<template><div class="grid gap-5"><div><p class="text-xs font-bold uppercase text-institution">Sistema</p><h2 class="text-2xl font-bold dark:text-white">Configuración</h2></div><p v-if="saved" class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-700">{{ saved }}</p><section class="rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900"><div class="flex border-b border-slate-100 dark:border-slate-800"><button type="button" :class="['px-5 py-3 text-sm font-bold',tab==='general'?'border-b-2 border-institution text-institution':'text-slate-500']" @click="tab='general'">General</button><button type="button" :class="['px-5 py-3 text-sm font-bold',tab==='notifications'?'border-b-2 border-institution text-institution':'text-slate-500']" @click="tab='notifications'">Notificaciones</button></div><div class="p-5"><GeneralSettings v-if="tab==='general'" v-model="general" @save="save('general',$event)"/><NotificationSettings v-else v-model="notifications" @save="save('notifications',$event)"/></div></section></div></template>
