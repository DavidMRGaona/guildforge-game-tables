/**
 * Where a table or campaign is played, marked as the server requires it (TableFormat on the
 * server): the location in person, the link online and at least one of the two when hybrid.
 */
export function needsLocation(format: string | null, onlineUrl: string | null): boolean {
    return format === 'in_person' || (format !== 'online' && (onlineUrl ?? '').trim() === '');
}

export function needsOnlineUrl(format: string | null): boolean {
    return format === 'online';
}

/** The place a record was stored with, as the edit form was opened. */
export interface StoredPlace {
    table_format: string | null;
    online_url: string | null;
    location: string | null;
}

/**
 * Whether what is being edited was stored without the place its format asks for, and keeps that
 * format: saving it asks for no new one (TableFormat::placeAlreadyMissing() on the server).
 */
export function placeAlreadyMissing(format: string | null, stored: StoredPlace): boolean {
    if (format !== stored.table_format || (stored.online_url ?? '').trim() !== '') return false;
    return format === 'online' || (format === 'hybrid' && (stored.location ?? '').trim() === '');
}
