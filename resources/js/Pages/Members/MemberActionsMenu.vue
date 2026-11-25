<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { Menu, MenuButton, MenuItems, MenuItem } from '@headlessui/vue';
import { DotsVertical } from '@boxicons/vue';
import { useAuth } from '@/Composables/useAuth';

const props = defineProps({
    member: { type: Object, required: true },
});

const emit = defineEmits(['activate', 'deactivate', 'delete']);

const { can } = useAuth();

// Opciones visibles según el estado del afiliado y los permisos del usuario.
const canActivate = computed(() => can('members.edit') && props.member.status !== 'activo');
const canDeactivate = computed(() => can('members.edit') && props.member.status !== 'inactivo');
const canDelete = computed(() => can('members.delete'));
const hasOptions = computed(() => canActivate.value || canDeactivate.value || canDelete.value);

// El menú se teletransporta al <body> con posición fija: así no lo recorta el
// contenedor con overflow-hidden de la tabla, ni siquiera en las últimas filas.
const MENU_WIDTH = 176;
const buttonRef = ref(null);
const position = ref({ top: 0, left: 0 });
let listening = false;

const optionCount = computed(() => [canActivate.value, canDeactivate.value, canDelete.value].filter(Boolean).length);

const reposition = () => {
    const el = buttonRef.value?.$el;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const height = optionCount.value * 40 + 16;
    const fitsBelow = rect.bottom + height + 8 <= window.innerHeight;

    position.value = {
        top: fitsBelow ? rect.bottom + 4 : Math.max(8, rect.top - height - 4),
        left: Math.max(8, Math.min(rect.right - MENU_WIDTH, window.innerWidth - MENU_WIDTH - 8)),
    };
};

const startListening = () => {
    if (listening) return;
    window.addEventListener('scroll', reposition, true);
    window.addEventListener('resize', reposition);
    listening = true;
};

const stopListening = () => {
    if (!listening) return;
    window.removeEventListener('scroll', reposition, true);
    window.removeEventListener('resize', reposition);
    listening = false;
};

const onToggle = async () => {
    reposition();
    startListening();
    await nextTick();
    reposition();
};

onBeforeUnmount(stopListening);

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
                    class="fixed z-50 w-44 rounded-lg border border-gray-200 bg-white py-1 shadow-lg focus:outline-none"
                    :style="{ top: `${position.top}px`, left: `${position.left}px` }">
                    <MenuItem v-if="canActivate" v-slot="{ active }">
                        <button type="button" :class="itemClass(active)" @click="emit('activate')">
                            Marcar como activo
                        </button>
                    </MenuItem>
                    <MenuItem v-if="canDeactivate" v-slot="{ active }">
                        <button type="button" :class="itemClass(active)" @click="emit('deactivate')">
                            Marcar como inactivo
                        </button>
                    </MenuItem>
                    <div v-if="canDelete && (canActivate || canDeactivate)" class="my-1 border-t border-gray-200" />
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
