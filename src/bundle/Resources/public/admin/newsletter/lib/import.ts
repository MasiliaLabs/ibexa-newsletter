/** What the server refuses above this (the same limit as the importer: it is said before the file is sent). */
export const MAX_IMPORT_BYTES = 2_000_000;

/** The body of a call that reads (a preview) or writes (an import) a CSV. */
export function importBody(csv: string, list: string, write: boolean, attested: boolean): { csv: string; list: string; preview: boolean; attested: boolean } {
    return { csv, list, preview: !write, attested: write && attested };
}

/** Whether a file can be sent: it says why not, as a key (too big, or not a text of CSV). */
export function fileProblem(file: { size: number; name: string }): 'too_big' | 'empty' | null {
    if (file.size === 0) {
        return 'empty';
    }

    return file.size > MAX_IMPORT_BYTES ? 'too_big' : null;
}

/** The addresses typed in a box, separated by commas, semicolons, spaces or lines: each once, in lower case. */
export function parseAddresses(text: string): string[] {
    return [...new Set(text.split(/[\s,;]+/).map((address) => address.trim().toLowerCase()).filter((address) => address !== ''))];
}
