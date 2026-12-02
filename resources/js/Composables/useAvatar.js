// Medidas compartidas de los avatares (MemberAvatar y UserAvatar): sm | md | lg.

const SIZE = {
    sm: 'h-10 w-10',
    md: 'h-14 w-14',
    lg: 'h-20 w-20',
};

const TEXT = {
    sm: 'text-sm',
    md: 'text-lg',
    lg: 'text-2xl',
};

/** Clases de tamaño del avatar; con `withText` incluye el tamaño del texto (iniciales). */
export function avatarSizeClass(size, withText = false) {
    const key = SIZE[size] ? size : 'md';

    return withText ? `${SIZE[key]} ${TEXT[key]}` : SIZE[key];
}
