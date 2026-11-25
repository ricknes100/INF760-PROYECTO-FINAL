<script setup>
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { TransitionRoot, TransitionChild, Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import { X, Bus } from '@boxicons/vue';
import MapView from '@/Components/mapview/MapView.vue';

const props = defineProps({
    open: Boolean,
    // Si se recibe una línea, el modal funciona en modo edición.
    line: {
        type: Object,
        default: null
    },
    availableStops: {
        type: Array,
        default: () => []
    }
});

const emit = defineEmits(['close']);

const colors = [
    '#0ea5e9', '#f43f5e', '#22c55e', '#eab308', '#6366f1', '#14b8a6', '#f97316',
];

const form = useForm({
    name: '',
    direction: 'ida',
    color: colors[0],
    active: true,
    route: [], 
    selectedStops: [], 
});

const isEditing = computed(() => !!props.line);

// Al abrir en modo edición se precarga la línea; al abrir en modo creación se limpia.
watch(() => props.open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    if (props.line) {
        form.name = props.line.name;
        form.direction = props.line.direction;
        form.color = '#' + props.line.color;
        form.active = props.line.active;
        form.route = [];
        form.selectedStops = (props.line.route?.stops ?? []).map(s => ({
            id: s.id,
            name: s.name,
            latitude: s.latitude,
            longitude: s.longitude,
            inBanner: !!s.pivot?.on_sign,
        }));
    } else {
        form.reset();
    }
});

const searchQuery = ref('');
const filteredStops = computed(() => {
    if (searchQuery.value.trim() === '') return [];
    return props.availableStops.filter(stop => 
        stop.name.toLowerCase().includes(searchQuery.value.toLowerCase()) &&
        !form.selectedStops.some(s => s.id === stop.id)
    ).slice(0, 5);
});

// 1. Agregar parada con la nueva propiedad 'inBanner'
const addStop = (stop) => {
    form.selectedStops.push({
        ...stop,
        inBanner: false // Controla si se visualiza en el banner
    });
    searchQuery.value = '';
    form.clearErrors('selectedStops');
};

const removeStop = (index) => {
    form.selectedStops.splice(index, 1);
};

// 2. Filtrar cuántas van al banner y validar límite en tiempo real
const bannerStopsCount = computed(() => form.selectedStops.filter(s => s.inBanner).length);

const handleBannerCheckbox = (stop, event) => {
    // Si intenta activar el checkbox pero ya hay 5, prevenimos la acción
    if (event.target.checked && bannerStopsCount.value > 5) {
        event.preventDefault();
        stop.inBanner = false;
        form.setError('selectedStops', 'No puedes seleccionar más de 5 paradas para el banner.');
    } else {
        form.clearErrors('selectedStops');
    }
};

// 3. Lógica nativa de Drag and Drop para reordenar
const draggedIndex = ref(null);

const onDragStart = (index) => {
    draggedIndex.value = index;
};

const onDrop = (targetIndex) => {
    if (draggedIndex.value === null) return;
    
    // Extraemos el item movido y lo reposicionamos en el array
    const movedItem = form.selectedStops.splice(draggedIndex.value, 1)[0];
    form.selectedStops.splice(targetIndex, 0, movedItem);
    
    draggedIndex.value = null;
};

// 4. Submit con validación final de exactamente 5 paradas
const submit = () => {
    // En edición el trazado es opcional: si no se redibuja se conserva la distancia.
    const mustDraw = !isEditing.value || form.route.length > 0;
    if (mustDraw && form.route.length < 2) {
        form.setError('route', 'Dibuja al menos 2 puntos en el mapa para trazar la ruta.');
        return;
    }

    if (bannerStopsCount.value !== 5) {
        form.setError('selectedStops', 'Debes seleccionar exactamente 5 paradas para el Banner antes de guardar.');
        return;
    }

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            searchQuery.value = '';
            emit('close');
        },
    };

    // Se envían solo id e inBanner; el servidor define orden, tipo y distancia.
    form.transform((data) => ({
        ...data,
        route: data.route.length ? data.route : undefined,
        selectedStops: data.selectedStops.map(s => ({ id: s.id, inBanner: s.inBanner })),
    }));

    if (isEditing.value) {
        form.put(route('lines.update', props.line.id), options);
    } else {
        form.post(route('lines.store'), options);
    }
};

const close = () => {
    form.clearErrors();
    searchQuery.value = '';
    emit('close');
};
</script>

<template>
    <TransitionRoot appear :show="open" as="template">
        <Dialog as="div" @close="close" class="relative z-10">
            <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0" enter-to="opacity-100"
                leave="duration-200 ease-in" leave-from="opacity-100" leave-to="opacity-0">
                <div class="fixed inset-0 bg-black/25" />
            </TransitionChild>

            <div class="fixed inset-0 overflow-y-auto">
                <div class="flex min-h-full items-center justify-center p-4 text-center">
                    <TransitionChild as="template" enter="duration-300 ease-out" enter-from="opacity-0 scale-95"
                        enter-to="opacity-100 scale-100" leave="duration-200 ease-in" leave-from="opacity-100 scale-100"
                        leave-to="opacity-0 scale-95">

                        <DialogPanel class="w-full h-[95vh] min-h-max transform overflow-hidden rounded-2xl bg-white p-8 text-left align-middle shadow-xl transition-all">

                            <DialogTitle as="h3" class="text-lg font-medium leading-6 text-gray-900 flex gap-x-4 items-center">
                                <div class="p-2 bg-primary rounded-md text-white">
                                    <Bus size="sm" />
                                </div>
                                {{ isEditing ? 'Editar Línea' : 'Nueva Línea' }}
                            </DialogTitle>

                            <div class="sm:block absolute top-0 right-0 pt-4 md:pt-6 pr-4 lg:pr-6">
                                <button type="button" class="fill-slate-500 text-slate-500 hover:text-slate-700" @click="close">
                                    <X />
                                </button>
                            </div>

                            <div class="w-full h-[calc(100%-4rem)]">
                                <form autocomplete="off" class="mt-4 flex flex-col h-full" @submit.prevent="submit">
                                    <div class="flex max-sm:flex-col gap-8 mb-4 h-full">
                                        
                                        <div class="w-1/5 flex flex-col gap-4 overflow-y-auto pr-2">
                                             <div>
                                                <label class="text-slate-600 mb-1 block text-sm font-semibold">Cartel</label>
                                                <div 
                                                    class="p-4 rounded-lg flex items-center space-x-4 border border-slate-200 shadow-sm transition-all duration-300 mt-2"
                                                    :style="{ 
                                                        backgroundColor: form.color + '22', 
                                                        borderColor: form.color 
                                                    }"
                                                >
                                                    <h2 
                                                        class="flex-1 text-center text-5xl font-black uppercase tracking-wider select-none"
                                                        :style="{ color: form.color }"
                                                    >
                                                        {{ form.name || '?' }}
                                                    </h2>

                                                    <div class="w-2/3 h-full overflow-y-auto pr-1 flex flex-col justify-center">
                                                        <ul v-if="form.selectedStops.filter(s => s.inBanner).length > 0" class="text-sm text-slate-700 space-y-0.5">
                                                            <li 
                                                                v-for="(stop, idx) in form.selectedStops.filter(s => s.inBanner)" 
                                                                :key="stop.id" 
                                                                class="truncate flex items-center gap-1"
                                                            >
                                                                <span 
                                                                    class="w-1.5 h-1.5 rounded-full inline-block flex-shrink-0"
                                                                    :class="{
                                                                        'bg-green-500': idx === 0, 
                                                                        'bg-red-500': idx === form.selectedStops.filter(s => s.inBanner).length - 1, 
                                                                        'bg-blue-500': idx !== 0 && idx !== form.selectedStops.filter(s => s.inBanner).length - 1
                                                                    }"
                                                                ></span>
                                                                <span class="font-medium text-slate-700 truncate">{{ stop.name }}</span>
                                                            </li>
                                                        </ul>
                                                        <p v-else class="text-xs text-slate-400 italic text-center select-none">
                                                            Ninguna parada en el cartel
                                                        </p>
                                                    </div>
                                                </div>

                                            </div>

                                            <hr class="border-gray-200 my-2" />
                                            <div>
                                                <label for="name" class="text-slate-600 mb-1 block text-sm">Identificador</label>
                                                <input type="text" id="name" v-model="form.name" class="input w-full" placeholder="Ej: A" required />
                                                <p v-if="form.errors.name" class="text-red-500 text-xs mt-1">{{ form.errors.name }}</p>
                                            </div>

                                            <div>
                                                <label for="direction" class="text-slate-600 mb-1 block text-sm">Dirección</label>
                                                <select id="direction" v-model="form.direction" class="input w-full">
                                                    <option value="ida">Ida</option>
                                                    <option value="vuelta">Vuelta</option>
                                                </select>
                                            </div>

                                            <div>
                                                <label class="text-slate-600 mb-1 block text-sm">Color</label>
                                                <div class="flex flex-wrap gap-2 ml-1">
                                                    <button v-for="c in colors" :key="c" type="button"
                                                        class="w-6 h-6 rounded-full border-2 border-white shadow-sm transition-transform hover:scale-110"
                                                        :class="{ 'ring-2 ring-offset-1': form.color === c }"
                                                        :style="{ backgroundColor: c, '--tw-ring-color': c }"
                                                        @click="form.color = c" :aria-label="c"></button>
                                                </div>
                                            </div>
                                            
                                           
                                        </div>

                                        <div class="flex flex-1 flex-col min-h-[400px] gap-y-2">
                                            <label class="text-slate-600 mb-1 block text-sm font-semibold">Recorrido</label>
                                            <p v-if="isEditing" class="text-xs text-slate-500">
                                                Opcional: dibuja un nuevo trazado para recalcular la distancia.
                                            </p>
                                            <MapView v-model="form.route" :stops="form.selectedStops" :color="form.color" />
                                            <p v-if="form.errors.route" class="text-red-500 text-sm text-left">
                                                {{ form.errors.route }}
                                            </p>
                                        </div>

                                         <div class="w-1/5">
                                            <label class="text-slate-600 mb-1 block text-sm font-semibold">Paradas</label>
                                            <div class="relative">
                                                <input type="text" v-model="searchQuery" class="input w-full" placeholder="Buscar y agregar parada..." />
                                                
                                                <ul v-if="filteredStops.length > 0" class="absolute z-20 w-full bg-white border border-gray-200 mt-1 rounded-md shadow-lg max-h-40 overflow-y-auto text-sm">
                                                    <li v-for="stop in filteredStops" :key="stop.id" 
                                                        @click="addStop(stop)"
                                                        class="px-4 py-2 hover:bg-slate-100 cursor-pointer flex justify-between items-center">
                                                        <span>{{ stop.name }}</span>
                                                    </li>
                                                </ul>
                                            </div>

                                            <p v-if="form.errors.selectedStops" class="text-red-500 text-xs font-semibold mt-2 bg-red-50 p-2 rounded border border-red-200">
                                                {{ form.errors.selectedStops }}
                                            </p>

                                            <div v-if="form.selectedStops.length > 0" class="mt-3">
                                                <div class="flex justify-between items-center mb-2">
                                                    <p class="text-xs text-slate-500">Recorrido (Arrastra para ordenar):</p>
                                                    <span class="text-xs font-semibold bg-slate-100 px-2 py-0.5 rounded text-slate-600">
                                                        Cartel: {{ bannerStopsCount }}/5
                                                    </span>
                                                </div>

                                                <ul class="flex flex-col gap-2 max-h-60 overflow-y-auto p-1">
                                                    <li v-for="(stop, index) in form.selectedStops" 
                                                        :key="stop.id" 
                                                        draggable="true"
                                                        @dragstart="onDragStart(index)"
                                                        @dragover.prevent
                                                        @drop="onDrop(index)"
                                                        class="flex justify-between items-center bg-slate-50 p-2 rounded border border-slate-200 text-sm cursor-move hover:bg-slate-100 transition-all select-none active:opacity-50"
                                                    >
                                                        <div class="flex items-center gap-2 truncate">
                                                            <span class="w-5 h-5 bg-slate-200 text-slate-700 text-xs font-bold rounded-full flex items-center justify-center flex-shrink-0">
                                                                {{ index + 1 }}
                                                            </span>
                                                            <span class="font-medium text-slate-700 truncate" title="Arrástrame para ordenar">{{ stop.name }}</span>
                                                        </div>
                                                        
                                                        <div class="flex items-center gap-3">
                                                            <label class="flex items-center gap-1 text-xs text-slate-500 cursor-pointer">
                                                                <input 
                                                                    type="checkbox" 
                                                                    v-model="stop.inBanner" 
                                                                    @change="handleBannerCheckbox(stop, $event)"
                                                                    class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 h-3.5 w-3.5"
                                                                />
                                                                <span>Cartel</span>
                                                            </label>
                                                            
                                                            <button type="button" @click="removeStop(index)" class="text-red-500 hover:text-red-700">
                                                                <X size="xs" />
                                                            </button>
                                                        </div>
                                                    </li>
                                                </ul>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="pt-4 flex gap-2 justify-end border-t border-gray-300 mt-auto">
                                        <button type="button" class="btn btn-light px-4 py-2 rounded-md bg-gray-100" @click="close">Cancelar</button>
                                        <button type="submit" class="btn btn-primary px-4 py-2 rounded-md bg-blue-600 text-white" :disabled="form.processing">
                                            Guardar
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </DialogPanel>
                    </TransitionChild>
                </div>
            </div>
        </Dialog>
    </TransitionRoot>
</template>