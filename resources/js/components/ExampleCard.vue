<script setup>
import { ref } from 'vue';

const isVisible = ref(true);
</script>

<template>
    <section class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
        <div class="flex items-start justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Interactividad</p>
                <h2 class="mt-1 text-base font-semibold text-slate-950">Vista de integración</h2>
            </div>

            <button
                type="button"
                class="shrink-0 rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:border-slate-400 hover:text-slate-950"
                :aria-expanded="isVisible"
                @click="isVisible = !isVisible"
            >
                {{ isVisible ? 'Ocultar' : 'Mostrar' }}
            </button>
        </div>

        <p v-if="isVisible" class="mt-4 text-sm leading-6 text-slate-600">
            Vue, Tailwind CSS y Blade comparten el mismo layout sin duplicar la estructura principal.
        </p>
    </section>
</template>
