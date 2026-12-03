<script setup>
import { computed } from 'vue';
import { Location, X } from '@boxicons/vue';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { useAuth } from '@/Composables/useAuth';
import StopLocationMap from '@/Components/mapview/StopLocationMap.vue';

const props = defineProps({
    open: Boolean,
    stop: { type: Object, default: null },
});

const emit = defineEmits(['close', 'edit']);

const { can } = useAuth();

const TYPES = { origen: 'Origen', intermedio: 'Intermedia', destino: 'Destino' };
const DIRECTIONS = { ida: 'Ida', vuelta: 'Vuelta' };

const fixed = (v) => (v === null || v === undefined ? '' : Number(v).toFixed(7));
const lines = computed(() => props.stop?.lines ?? []);

const describe = (d) => [
    DIRECTIONS[d.direction] ?? d.direction,
    d.stops_total ? `parada ${d.stop_order} de ${d.stops_total}` : `parada ${d.stop_order}`,
    TYPES[d.stop_type] ?? d.stop_type,
    d.on_sign ? 'En cartel' : null,
].filter(Boolean).join(' · ');
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="emit('close')" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0" enter-to="opacity-100"
                leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4 text-center">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">
                        <DialogPanel class="relative w-3/5 min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">
                            <template v-if="stop">
                                <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                    <div class="p-2 bg-primary rounded-md text-white"><Location size="sm" /></div>
                                    Detalle de la parada
                                </DialogTitle>

                                <div class="absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                    <button type="button" class="fill-slate-500 text-slate-500" aria-label="Cerrar" @click="emit('close')"><X /></button>
                                </div>

                                <div class="flex max-sm:flex-col gap-8 mt-4 mb-4">
                                    <dl class="flex flex-col gap-4 sm:w-2/5 text-sm">
                                        <div>
                                            <dt class="text-slate-500">Nombre</dt>
                                            <dd class="text-slate-800 text-base">{{ stop.name }}</dd>
                                        </div>
                                        <div class="flex gap-x-4">
                                            <div class="flex-1">
                                                <dt class="text-slate-500">Latitud</dt>
                                                <dd class="text-slate-800">{{ fixed(stop.latitude) }}</dd>
                                            </div>
                                            <div class="flex-1">
                                                <dt class="text-slate-500">Longitud</dt>
                                                <dd class="text-slate-800">{{ fixed(stop.longitude) }}</dd>
                                            </div>
                                        </div>
                                        <div>
                                            <dt class="text-slate-500">Fecha de registro</dt>
                                            <dd class="text-slate-800">{{ stop.created_at ?? '—' }}</dd>
                                        </div>
                                    </dl>

                                    <div class="flex flex-1 flex-col min-h-96">
                                        <div class="flex-1">
                                            <StopLocationMap :latitude="stop.latitude" :longitude="stop.longitude" :zoom="16" />
                                        </div>
                                    </div>
                                </div>

                                <section class="border-t border-gray-200 pt-4">
                                    <h4 class="font-medium text-slate-700 mb-2">Líneas que pasan por esta parada</h4>
                                    <p v-if="!lines.length" class="text-sm text-slate-500">Ninguna línea usa esta parada todavía.</p>
                                    <ul v-else class="flex flex-col gap-2">
                                        <li v-for="line in lines" :key="line.id" class="text-sm" :class="{ 'opacity-60': !line.active }">
                                            <div class="flex items-center gap-2 text-slate-800">
                                                <span class="inline-block w-3 h-3 rounded-full" :style="{ backgroundColor: '#' + line.color }"></span>
                                                Línea {{ line.label }}
                                                <span v-if="!line.active" class="text-xs text-slate-400">(inactiva)</span>
                                            </div>
                                            <ul class="ml-5 text-slate-600">
                                                <li v-for="d in line.directions" :key="d.direction">{{ describe(d) }}</li>
                                            </ul>
                                        </li>
                                    </ul>
                                </section>

                                <div class="pt-4 mt-4 flex gap-2 justify-end border-t border-gray-300">
                                    <button type="button" class="btn btn-light" @click="emit('close')">Cerrar</button>
                                    <button v-if="can('stops.edit')" type="button" class="btn btn-primary" @click="emit('edit', stop)">Editar</button>
                                </div>
                            </template>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>
