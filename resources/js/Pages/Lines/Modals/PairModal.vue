<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';

const props = defineProps({
    open: Boolean,
    loose: { type: Object, default: null },   // { ida: [{ id, name }], vuelta: [...] }
});

const emit = defineEmits(['close']);

const form = useForm({ ida: '', vuelta: '' });

watch(() => props.open, (open) => {
    if (!open) return;
    form.reset();
    form.clearErrors();
});

const preview = computed(() => {
    const ida = props.loose?.ida.find(r => r.id === form.ida)?.name;
    const vuelta = props.loose?.vuelta.find(r => r.id === form.vuelta)?.name;
    if (!ida || !vuelta) return '?';
    return ida === vuelta ? ida : `${ida}/${vuelta}`;
});

const submit = () => form.post(route('lines.pair'), { preserveScroll: true, onSuccess: () => emit('close') });
</script>

<template>
    <Dialog :open="open" @close="emit('close')" class="relative z-10">
        <div class="fixed inset-0 bg-black/25" />
        <div class="fixed inset-0 flex items-center justify-center p-4">
            <DialogPanel class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
                <DialogTitle as="h3" class="text-lg font-medium text-gray-900">Unificar líneas</DialogTitle>
                <p class="mt-1 text-sm text-slate-500">Une una ida y una vuelta sin pareja. El color y el estado serán los de la ida.</p>

                <form class="mt-4 space-y-4 text-sm text-slate-700" @submit.prevent="submit">
                    <div v-for="dir in ['ida', 'vuelta']" :key="dir">
                        <label :for="'pair-' + dir" class="block mb-1 capitalize">{{ dir }} sin pareja</label>
                        <select :id="'pair-' + dir" v-model="form[dir]" class="input w-full" required>
                            <option value="" disabled>Elige una {{ dir }}</option>
                            <option v-for="row in loose?.[dir] ?? []" :key="row.id" :value="row.id">{{ row.name }}</option>
                        </select>
                        <p v-if="loose && !loose[dir].length" class="text-xs text-amber-700 mt-1">No hay ninguna {{ dir }} sin pareja.</p>
                        <p v-if="form.errors[dir]" class="text-xs text-red-500 mt-1" role="alert">{{ form.errors[dir] }}</p>
                    </div>

                    <p>Se mostrará como: <strong class="text-xl">{{ preview }}</strong></p>

                    <div class="flex justify-end gap-2 border-t border-gray-300 pt-4">
                        <button type="button" class="btn btn-light" @click="emit('close')">Cancelar</button>
                        <button type="submit" class="btn btn-primary" :disabled="form.processing || !form.ida || !form.vuelta">Unificar</button>
                    </div>
                </form>
            </DialogPanel>
        </div>
    </Dialog>
</template>
