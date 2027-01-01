import Dexie, { type EntityTable } from 'dexie';

/**
 * On-device storage for unreliable connections.
 * - rosters: last known class lists, so roll call opens with no signal.
 * - outbox: roll calls waiting to reach the server. Each has a UUID, so
 *   sending it twice is harmless; the server saves it once.
 */
export interface RosterRow {
    key: string; // `${school}:${sectionId}`
    school: string;
    sectionId: number;
    name: string;
    students: { id: number; name: string; roll_no: string | null; gender: string }[];
    savedAt: string;
}

export interface OutboxRow {
    client_uuid: string;
    school: string;
    section_id: number;
    section_name: string;
    date: string;
    recorded_at: string;
    marks: Record<number, string>;
    attempts: number;
    error: string | null;
}

class OfflineDb extends Dexie {
    rosters!: EntityTable<RosterRow, 'key'>;
    outbox!: EntityTable<OutboxRow, 'client_uuid'>;

    constructor() {
        super('school-ops');
        this.version(1).stores({
            rosters: 'key, school, sectionId',
            outbox: 'client_uuid, school, date',
        });
    }
}

export const db = new OfflineDb();

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export interface SyncResult {
    client_uuid: string;
    ok: boolean;
    duplicate?: boolean;
    error?: string;
    counts?: { present: number; absent: number; late: number; leave: number };
}

/**
 * Send everything waiting in the outbox. Rows the server accepted are removed;
 * rows it rejected keep their error so the teacher can see it. Network
 * failures leave the outbox untouched for the next try.
 */
export async function flushOutbox(school: string): Promise<{ sent: SyncResult[]; offline: boolean }> {
    const rows = await db.outbox.where('school').equals(school).toArray();
    if (rows.length === 0) return { sent: [], offline: false };

    let response: Response;
    try {
        response = await fetch(`/s/${school}/attendance/sync`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({
                sessions: rows.map(({ client_uuid, section_id, date, recorded_at, marks }) => ({ client_uuid, section_id, date, recorded_at, marks })),
            }),
        });
    } catch {
        return { sent: [], offline: true };
    }

    if (response.status === 419 || response.status === 401) {
        // Session expired: keep the data, ask the user to sign in again.
        await Promise.all(rows.map((r) => db.outbox.update(r.client_uuid, { error: 'Please sign in again to send this.', attempts: r.attempts + 1 })));
        return { sent: [], offline: false };
    }

    if (!response.ok) {
        await Promise.all(rows.map((r) => db.outbox.update(r.client_uuid, { error: `Server error (${response.status}). Will retry.`, attempts: r.attempts + 1 })));
        return { sent: [], offline: false };
    }

    const { results } = (await response.json()) as { results: SyncResult[] };
    await Promise.all(
        results.map((r) =>
            r.ok ? db.outbox.delete(r.client_uuid) : db.outbox.update(r.client_uuid, { error: r.error ?? 'Rejected', attempts: (rows.find((x) => x.client_uuid === r.client_uuid)?.attempts ?? 0) + 1 }),
        ),
    );

    return { sent: results, offline: false };
}
