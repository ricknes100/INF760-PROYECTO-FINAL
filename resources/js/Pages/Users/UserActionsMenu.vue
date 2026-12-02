<script setup>
import { computed, ref } from 'vue';
import { Menu, MenuButton, MenuItems, MenuItem } from '@headlessui/vue';
import { DotsVertical } from '@boxicons/vue';
import { useAuth } from '@/Composables/useAuth';
import { useFloatingMenu } from '@/Composables/useFloatingMenu';

const props = defineProps({
    user: { type: Object, required: true },
});

const emit = defineEmits(['reset-password', 'toggle-active', 'delete']);

const { can } = useAuth();

// Opciones visibles según los permisos y si es el propio usuario (el servidor lo vuelve a validar).
const canReset = computed(() => can('users.edit'));
const canToggle = computed(() => can('users.edit') && !props.user.is_self);
const canDelete = computed(() => can('users.delete') && !props.user.is_self);
const hasOptions = computed(() => canReset.value || canToggle.value || canDelete.value);

// El menú se teletransporta al <body> con posición fija (ver useFloatingMenu).
const buttonRef = ref(null);
const optionCount = computed(() => [canReset.value, canToggle.value, canDelete.value].filter(Boolean).length);
const { position, onToggle, stopListening } = useFloatingMenu(buttonRef, optionCount, 224);

const itemClass = (active, danger = false) => [
    'block w-full px-4 py-2 text-left text-sm',
    danger ? 'text-red-600' : 'text-slate-700',
    active ? (danger ? 'bg-red-50' : 'bg-gray-100') : '',
];
</script>

<template>
    <Menu v-if="hasOptions" as="div" class="inline-block">
        <MenuButton
            ref="buttonRef"
            class="btn-icon"
            title="Más acciones"
            aria-label="Más acciones"
            @click="onToggle">
            <DotsVertical />
        </MenuButton>

        <Teleport to="body">
            <transition
                enter-active-class="transition duration-100 ease-out"
                enter-from-class="opacity-0 scale-95"
                enter-to-class="opacity-100 scale-100"
                leave-active-class="transition duration-75 ease-in"
                leave-from-class="opacity-100 scale-100"
                leave-to-class="opacity-0 scale-95"
                @after-leave="stopListening">
                <MenuItems
                    class="fixed z-50 w-56 rounded-lg border border-gray-200 bg-white py-1 shadow-lg focus:outline-none"
                    :style="{ top: `${position.top}px`, left: `${position.left}px` }">
                    <MenuItem v-if="canReset" v-slot="{ active }">
                        <button type="button" :class="itemClass(active)" @click="emit('reset-password')">
                            Restablecer contraseña
                        </button>
                    </MenuItem>
                    <MenuItem v-if="canToggle" v-slot="{ active }">
                        <button type="button" :class="itemClass(active)" @click="emit('toggle-active')">
                            {{ user.active ? 'Desactivar' : 'Activar' }}
                        </button>
                    </MenuItem>
                    <div v-if="canDelete && (canReset || canToggle)" class="my-1 border-t border-gray-200" />
                    <MenuItem v-if="canDelete" v-slot="{ active }">
                        <button type="button" :class="itemClass(active, true)" @click="emit('delete')">
                            Eliminar…
                        </button>
                    </MenuItem>
                </MenuItems>
            </transition>
        </Teleport>
    </Menu>
</template>
