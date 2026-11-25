<script setup>
import { ref } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { useAuth } from '@/Composables/useAuth';
import { useFormat } from '@/Composables/useFormat';

const props = defineProps({
    date: String,
    assignments: Array,
    history: Object,
    generations: Array,
});

const { can } = useAuth();
const { formatDate } = useFormat();

const selectedDate = ref(props.date);
const regenerating = ref(false);

const goToDate = () => {
    router.get(route('assignments.index'), { date: selectedDate.value }, { preserveScroll: true });
};

const regenerate = () => {
    if (!confirm(`¿Regenerar la asignación del ${formatDate(props.date)}? Las asignaciones actuales de ese día quedarán canceladas y se registrará tu nombre.`)) return;
    router.post(route('assignments.regenerate'), { date: props.date }, {
        preserveScroll: true,
        onStart: () => (regenerating.value = true),
        onFinish: () => (regenerating.value = false),
    });
};

const typeLabel = (type) => (type === 'regeneracion' ? 'Regeneración' : 'Automática');
</script>

<template>
    <Head title="Asignaciones" />

    <AuthenticatedLayout>
        <div class="flex-1 content">
            <div class="px-8 py-6 flex items-center justify-between">
                <h1 class="text-2xl text-slate-700">Asignación de líneas</h1>
                <div class="flex items-center gap-2">
                    <input v-model="selectedDate" type="date" class="rounded-md border-gray-300 text-sm" @change="goToDate" />
                    <button
                        v-if="can('assignments.edit')"
                        type="button"
                        class="rounded-md bg-primary px-3 py-2 text-sm text-white disabled:opacity-50"
                        :disabled="regenerating"
                        @click="regenerate"
                    >
                        Regenerar este día
                    </button>
                </div>
            </div>

            <div class="px-8 pb-8 grid gap-6 text-slate-700">
                <section>
                    <h2 class="font-medium mb-2">Asignación del {{ formatDate(date) }}</h2>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Afiliado</th>
                                    <th>Línea</th>
                                    <th>Dirección</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="a in assignments" :key="a.id" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ a.member }}</td>
                                    <td>
                                        <span class="inline-block size-3 rounded-full align-middle mr-2" :style="{ backgroundColor: a.line.color }"></span>
                                        {{ a.line.name }}
                                    </td>
                                    <td class="capitalize">{{ a.line.direction }}</td>
                                </tr>
                                <tr v-if="!assignments.length">
                                    <td colspan="3" class="text-center text-gray-500">Sin asignación para esta fecha.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section>
                    <h2 class="font-medium mb-2">Historial</h2>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Fecha</th>
                                    <th>Afiliados asignados</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="day in history.data" :key="day.date" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ formatDate(day.date) }}</td>
                                    <td>{{ day.total }}</td>
                                    <td>
                                        <Link :href="route('assignments.index', { date: day.date })" class="text-primary" preserve-scroll>Ver</Link>
                                    </td>
                                </tr>
                                <tr v-if="!history.data.length">
                                    <td colspan="3" class="text-center text-gray-500">Aún no hay asignaciones generadas.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div v-if="history.prev_page_url || history.next_page_url" class="flex gap-4 mt-2 text-sm">
                        <Link v-if="history.prev_page_url" :href="history.prev_page_url" class="text-primary">← Anteriores</Link>
                        <Link v-if="history.next_page_url" :href="history.next_page_url" class="text-primary">Siguientes →</Link>
                    </div>
                </section>

                <section>
                    <h2 class="font-medium mb-2">Registro de generaciones</h2>
                    <div class="overflow-hidden rounded-lg border border-gray-200">
                        <table>
                            <thead class="text-sm bg-primary/10">
                                <tr>
                                    <th>Fecha asignada</th>
                                    <th>Tipo</th>
                                    <th>Afiliados</th>
                                    <th>Realizada por</th>
                                    <th>Registrada</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="g in generations" :key="g.id" class="border-t border-gray-200 text-gray-600">
                                    <td>{{ formatDate(g.date) }}</td>
                                    <td>{{ typeLabel(g.type) }}</td>
                                    <td>{{ g.assigned_count }}</td>
                                    <td>{{ g.user ?? 'Sistema (programada)' }}</td>
                                    <td>{{ g.created_at }}</td>
                                </tr>
                                <tr v-if="!generations.length">
                                    <td colspan="5" class="text-center text-gray-500">Sin registros.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
