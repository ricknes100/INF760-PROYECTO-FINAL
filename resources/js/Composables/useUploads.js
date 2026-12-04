// Reglas de archivos en el cliente. Son SOLO una ayuda para el usuario: el servidor
// vuelve a validar extensión, tipo MIME real del contenido y tamaño.
// Deben coincidir con App\Support\MemberFiles (foto 2 MB, documentos 5 MB).

export const PHOTO_RULES = {
    extensions: ['jpg', 'jpeg', 'png'],
    mimes: ['image/jpeg', 'image/png'],
    maxBytes: 2 * 1024 * 1024,
    maxLabel: '2 MB',
    typesLabel: 'JPG o PNG',
    accept: '.jpg,.jpeg,.png,image/jpeg,image/png',
};

export const DOCUMENT_RULES = {
    extensions: ['jpg', 'jpeg', 'png', 'pdf'],
    mimes: ['image/jpeg', 'image/png', 'application/pdf'],
    maxBytes: 5 * 1024 * 1024,
    maxLabel: '5 MB',
    typesLabel: 'JPG, PNG o PDF',
    accept: '.jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf',
};

// Documentos al dar de alta un afiliado; debe coincidir con MemberFiles::DOCUMENTS_MAX_COUNT.
export const DOCUMENT_LIMITS = { maxFiles: 5, maxTotalBytes: 25 * 1024 * 1024 };

// Actas de la Directiva: mismo conjunto de formatos, hasta 10 MB (App\Support\MinuteFiles).
export const MINUTE_RULES = {
    ...DOCUMENT_RULES,
    maxBytes: 10 * 1024 * 1024,
    maxLabel: '10 MB',
};

/** Devuelve un mensaje de error en español, o null si el archivo es aceptable. */
export function validateFile(file, rules) {
    const extension = file.name.includes('.') ? file.name.split('.').pop().toLowerCase() : '';

    if (!rules.extensions.includes(extension)) {
        return `El archivo debe ser ${rules.typesLabel}.`;
    }
    // El navegador a veces no informa el tipo; si lo informa, debe ser uno permitido.
    if (file.type && !rules.mimes.includes(file.type)) {
        return `El archivo debe ser ${rules.typesLabel}.`;
    }
    if (file.size > rules.maxBytes) {
        return `El archivo pesa ${formatSize(file.size)} y no debe superar los ${rules.maxLabel}.`;
    }

    return null;
}

export function formatSize(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(0)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export const DOCUMENT_TYPE_LABELS = {
    carnet: 'Carnet',
    licencia: 'Licencia',
    otro: 'Otro',
};
