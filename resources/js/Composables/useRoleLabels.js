// Nombres de los roles en español (fuente única para la interfaz).
export const ROLE_LABELS = {
    admin: 'Administrador',
    manager: 'Directiva (Gerente)',
    secretary: 'Secretario',
    member: 'Afiliado',
};

export function useRoleLabels() {
    const roleLabel = (role) => ROLE_LABELS[role] ?? role ?? '';

    return { roleLabel };
}
