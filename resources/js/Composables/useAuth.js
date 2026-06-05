import { computed } from 'vue'
import { usePage } from '@inertiajs/vue3'

export function useAuth() {
    const user = computed(() => usePage().props.auth.user)

    const can = (permission) => {
        return user.value?.permissions?.includes(permission) ?? false
    }

    const hasRole = (role) => {
        return user.value?.role === role
    }

    return { user, can, hasRole }
}