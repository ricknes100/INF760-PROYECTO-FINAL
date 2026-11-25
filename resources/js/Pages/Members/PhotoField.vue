<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import MemberAvatar from '@/Components/MemberAvatar.vue';
import { PHOTO_RULES, validateFile } from '@/Composables/useUploads';

/**
 * Campo de foto con vista previa antes de guardar y opción de quitarla.
 *  - v-model: el archivo elegido (File) o null.
 *  - v-model:removed: true si se pidió quitar la foto actual.
 *  - currentUrl: foto ya guardada (al editar).
 *  - error: error del servidor para el campo.
 */
const props = defineProps({
    modelValue: { type: [File, null], default: null },
    removed: { type: Boolean, default: false },
    currentUrl: { type: String, default: null },
    person: { type: Object, default: null },    // para las iniciales del avatar
    error: { type: String, default: '' },
});

const emit = defineEmits(['update:modelValue', 'update:removed']);

const input = ref(null);
const clientError = ref('');
const previewUrl = ref(null);

const revoke = () => {
    if (previewUrl.value) URL.revokeObjectURL(previewUrl.value);
    previewUrl.value = null;
};

// La vista previa sigue al archivo elegido (también cuando el formulario lo limpia).
watch(() => props.modelValue, (file) => {
    revoke();
    if (file) previewUrl.value = URL.createObjectURL(file);
    else if (input.value) input.value.value = '';
}, { immediate: true });

onBeforeUnmount(revoke);

const shownUrl = computed(() => previewUrl.value ?? (props.removed ? null : props.currentUrl));
const shownError = computed(() => clientError.value || props.error);

const onChange = (event) => {
    const file = event.target.files?.[0];
    if (!file) return;

    const message = validateFile(file, PHOTO_RULES);
    if (message) {
        clientError.value = message;
        event.target.value = '';
        emit('update:modelValue', null);
        return;
    }

    clientError.value = '';
    emit('update:removed', false);
    emit('update:modelValue', file);
};

const remove = () => {
    clientError.value = '';
    if (props.modelValue) {
        emit('update:modelValue', null);      // descarta la foto recién elegida
    } else if (props.currentUrl) {
        emit('update:removed', true);         // quita la foto ya guardada al guardar
    }
};
</script>

<template>
    <div>
        <span class="text-slate-600 mb-2 block">Fotografía</span>
        <div class="flex items-center gap-4">
            <MemberAvatar :person="person" :photo-url="shownUrl" size="lg" />

            <div class="flex flex-col gap-2">
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn btn-light" @click="input?.click()">
                        {{ shownUrl ? 'Cambiar foto' : 'Elegir foto' }}
                    </button>
                    <button v-if="shownUrl" type="button" class="btn btn-light" @click="remove">
                        Quitar foto
                    </button>
                    <button
                        v-if="removed && !modelValue && currentUrl"
                        type="button" class="btn btn-light" @click="emit('update:removed', false)">
                        Conservar la foto actual
                    </button>
                </div>
                <p class="text-xs text-slate-500">{{ PHOTO_RULES.typesLabel }}, máximo {{ PHOTO_RULES.maxLabel }}.</p>
                <p v-if="removed && !modelValue" class="text-xs text-amber-600">
                    La foto se quitará al guardar los cambios.
                </p>
            </div>

            <input ref="input" type="file" class="hidden" :accept="PHOTO_RULES.accept" @change="onChange" />
        </div>
        <span v-if="shownError" class="text-error text-sm">{{ shownError }}</span>
    </div>
</template>
