/** Document types that take the CUIT/CUIL format (XX-XXXXXXXX-X). */
export function isCuitType(documentType: string | null | undefined): boolean {
    return documentType === 'cuit' || documentType === 'cuil';
}

/**
 * Helps typing a document number: CUIT/CUIL get their dashes (20-12345678-9),
 * DNI keeps only digits, other documents are left as typed. The backend
 * normalizes it again when saving.
 */
export function formatDocumentNumber(documentType: string | null | undefined, value: string): string {
    if (isCuitType(documentType)) {
        const digits = value.replace(/\D/g, '').slice(0, 11);

        return [digits.slice(0, 2), digits.slice(2, 10), digits.slice(10)].filter((part) => part !== '').join('-');
    }

    if (documentType === 'dni') {
        return value.replace(/\D/g, '').slice(0, 9);
    }

    return value;
}

/** Help text key for the document number according to its type. */
export function documentHelpKey(documentType: string | null | undefined): string {
    if (isCuitType(documentType)) {
        return 'clients.form.document_help_cuit';
    }

    return documentType === 'dni' ? 'clients.form.document_help_dni' : 'clients.form.document_help_other';
}
