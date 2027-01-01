import { Head, Link, usePage } from '@inertiajs/react';
import { CheckCircle2, CloudOff, RefreshCw, Save, UploadCloud } from 'lucide-react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { Select } from '@/components/ui/form';
import { date as fmtDate, dateTime, todayIso } from '@/lib/format';
import { db, flushOutbox, type OutboxRow } from '@/lib/offline';
import { cn, schoolSlug, u, uuid } from '@/lib/utils';
import type { SharedProps } from '@/types';

type Status = 'present' | 'absent' | 'late' | 'leave';

interface Section {
    id: number;
    name: string;
    students: { id: number; name: string; roll_no: string | null; gender: string }[];
    taken: { at: string | null; marks: Record<string, Status> } | null;
}

interface Props {
    date: string;
    closed: string | null;
    sections: Section[];
}

const CHOICES: { status: Exclude<Status, 'present'>; label: string; on: string }[] = [
    { status: 'absent', label: 'A', on: 'bg-rose-600 text-white border-rose-600' },
    { status: 'late', label: 'L', on: 'bg-amber-500 text-white border-amber-500' },
    { status: 'leave', label: 'Lv', on: 'bg-sky-600 text-white border-sky-600' },
];

/**
 * 15-second roll call: everyone starts Present, tap A / L / Lv for the few
 * who aren't, press Save. Works with no signal: the roll call is stored on
 * the phone and sent automatically when the connection returns.
 */
export default function Attendance({ date, closed, sections }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const school = schoolSlug();
    const storageKey = `attendance-section:${school}`;
    const [sectionId, setSectionId] = useState<number | null>(() => {
        const saved = Number(localStorage.getItem(storageKey));
        return sections.find((s) => s.id === saved)?.id ?? sections[0]?.id ?? null;
    });
    const section = sections.find((s) => s.id === sectionId) ?? null;
    const [marks, setMarks] = useState<Record<number, Status>>({});
    const [outbox, setOutbox] = useState<OutboxRow[]>([]);
    const [online, setOnline] = useState(navigator.onLine);
    const [state, setState] = useState<{ kind: 'idle' | 'saving' | 'sent' | 'queued' | 'error'; text?: string }>({ kind: 'idle' });
    const [justSaved, setJustSaved] = useState<Record<number, string>>({});

    const refreshOutbox = useCallback(async () => setOutbox(await db.outbox.where('school').equals(school).toArray()), [school]);

    const sync = useCallback(async () => {
        const result = await flushOutbox(school);
        await refreshOutbox();
        return result;
    }, [school, refreshOutbox]);

    // Keep an on-device copy of the class lists; flush anything left over.
    useEffect(() => {
        db.rosters.bulkPut(
            sections.map((s) => ({ key: `${school}:${s.id}`, school, sectionId: s.id, name: s.name, students: s.students, savedAt: new Date().toISOString() })),
        );
        sync();
        const goOnline = () => (setOnline(true), sync());
        const goOffline = () => setOnline(false);
        window.addEventListener('online', goOnline);
        window.addEventListener('offline', goOffline);
        const timer = setInterval(() => navigator.onLine && sync(), 30000);
        return () => {
            window.removeEventListener('online', goOnline);
            window.removeEventListener('offline', goOffline);
            clearInterval(timer);
        };
    }, []);

    // Load existing marks (from the server, or an unsent roll call on this phone).
    useEffect(() => {
        if (!section) return;
        localStorage.setItem(storageKey, String(section.id));
        const pending = outbox.filter((o) => o.section_id === section.id && o.date === date).at(-1);
        const source = pending?.marks ?? section.taken?.marks ?? {};
        setMarks(Object.fromEntries(Object.entries(source).map(([k, v]) => [Number(k), v as Status])));
        setState({ kind: 'idle' });
    }, [sectionId]);

    const counts = useMemo(() => {
        const c = { present: 0, absent: 0, late: 0, leave: 0 };
        section?.students.forEach((s) => c[marks[s.id] ?? 'present']++);
        return c;
    }, [marks, section]);

    function toggle(studentId: number, status: Exclude<Status, 'present'>) {
        setMarks((m) => {
            const next = { ...m };
            if (next[studentId] === status) delete next[studentId];
            else next[studentId] = status;
            return next;
        });
        if (state.kind !== 'idle') setState({ kind: 'idle' });
    }

    async function save() {
        if (!section) return;
        setState({ kind: 'saving' });
        const row: OutboxRow = {
            client_uuid: uuid(),
            school,
            section_id: section.id,
            section_name: section.name,
            date,
            recorded_at: new Date().toISOString(),
            marks: Object.fromEntries(Object.entries(marks).filter(([, v]) => v !== 'present')),
            attempts: 0,
            error: null,
        };
        // Replace any unsent roll call for the same class and day.
        await db.outbox.where('school').equals(school).filter((o) => o.section_id === section.id && o.date === date).delete();
        await db.outbox.put(row);
        const { sent, offline } = await sync();
        const mine = sent.find((r) => r.client_uuid === row.client_uuid);

        if (mine?.ok) {
            setJustSaved((j) => ({ ...j, [section.id]: new Date().toISOString() }));
            setState({ kind: 'sent', text: `Saved: ${mine.counts?.present} present, ${mine.counts?.absent} absent, ${mine.counts?.late} late.` });
        } else if (mine && !mine.ok) {
            setState({ kind: 'error', text: mine.error });
        } else {
            setState({ kind: 'queued', text: offline ? 'No internet. Saved on this phone and will send automatically.' : 'Saved on this phone. Will retry sending shortly.' });
        }
    }

    if (sections.length === 0) {
        return (
            <>
                <Head title="Attendance" />
                <PageHeader title="Attendance" />
                <Card>
                    <EmptyState title="No classes assigned to you" description="Ask the principal to make you class teacher of a section or add you to the timetable." />
                </Card>
            </>
        );
    }

    const takenAt = section ? (justSaved[section.id] ?? section.taken?.at) : null;
    const pendingHere = section && outbox.some((o) => o.section_id === section.id && o.date === date);

    return (
        <>
            <Head title="Attendance" />
            <div className="mx-auto max-w-2xl pb-28">
                <div className="mb-4 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-lg font-semibold text-slate-900">Roll call</h1>
                        <p className="text-[13px] text-slate-500">
                            {fmtDate(date)}
                            {date !== todayIso() && ' (past date)'} · tap only the students who are not present
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        {!online && (
                            <span className="inline-flex items-center gap-1 rounded bg-amber-100 px-2 py-1 text-[12px] font-medium text-amber-800">
                                <CloudOff className="size-3.5" /> Offline
                            </span>
                        )}
                        {auth.can.manage_students && (
                            <Link href={u('attendance/report')} className="text-[13px] font-medium text-brand-700 hover:underline">
                                Today's report →
                            </Link>
                        )}
                    </div>
                </div>

                {closed && <div className="mb-3 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[13px] text-amber-800">{closed}. You can still mark attendance if the school is open.</div>}

                {outbox.length > 0 && (
                    <div className="mb-3 flex items-center justify-between gap-2 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-[13px] text-sky-800">
                        <span className="flex items-center gap-1.5">
                            <UploadCloud className="size-4" />
                            {outbox.length} roll call(s) waiting to send: {outbox.map((o) => `${o.section_name} ${fmtDate(o.date)}`).join(', ')}
                            {outbox.find((o) => o.error) && <span className="text-rose-700"> · {outbox.find((o) => o.error)?.error}</span>}
                        </span>
                        <Button size="sm" variant="secondary" onClick={() => sync()}>
                            <RefreshCw className="size-3.5" /> Send now
                        </Button>
                    </div>
                )}

                <Select className="mb-3 h-11 text-base" value={sectionId ?? ''} onChange={(e) => setSectionId(Number(e.target.value))} aria-label="Class">
                    {sections.map((s) => (
                        <option key={s.id} value={s.id}>
                            {s.name} ({s.students.length}){s.taken || justSaved[s.id] ? ' ✓' : ''}
                        </option>
                    ))}
                </Select>

                {takenAt && !pendingHere && (
                    <p className="mb-2 flex items-center gap-1.5 text-[12.5px] text-emerald-700">
                        <CheckCircle2 className="size-3.5" /> Already marked {dateTime(takenAt)}. Saving again replaces it.
                    </p>
                )}

                <Card className="overflow-hidden">
                    <ul className="divide-y divide-slate-100">
                        {section?.students.map((s) => {
                            const status = marks[s.id] ?? 'present';
                            return (
                                <li key={s.id} className={cn('flex items-center gap-3 px-3 py-2', status === 'absent' && 'bg-rose-50/60', status === 'late' && 'bg-amber-50/60', status === 'leave' && 'bg-sky-50/60')}>
                                    <span className="tabular w-7 shrink-0 text-right text-[12px] text-slate-400">{s.roll_no}</span>
                                    <span className="min-w-0 flex-1 truncate text-[15px] text-slate-900">{s.name}</span>
                                    <div className="flex gap-1.5">
                                        {CHOICES.map((c) => (
                                            <button
                                                key={c.status}
                                                type="button"
                                                onClick={() => toggle(s.id, c.status)}
                                                aria-pressed={status === c.status}
                                                aria-label={`${s.name} ${c.status}`}
                                                className={cn(
                                                    'h-10 w-11 rounded-md border text-[13px] font-semibold',
                                                    status === c.status ? c.on : 'border-slate-300 bg-white text-slate-500 active:bg-slate-100',
                                                )}
                                            >
                                                {c.label}
                                            </button>
                                        ))}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </Card>
                <p className="mt-2 text-center text-[12px] text-slate-400">A = absent · L = late · Lv = on leave</p>
            </div>

            <div className="fixed inset-x-0 bottom-0 z-20 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur lg:left-60">
                <div className="mx-auto flex max-w-2xl items-center gap-3">
                    <div className="tabular flex-1 text-[13px] leading-tight">
                        <span className="font-semibold text-emerald-700">{counts.present} present</span>
                        <span className="text-slate-400"> · </span>
                        <span className="font-semibold text-rose-700">{counts.absent} absent</span>
                        {counts.late > 0 && <span className="text-amber-700"> · {counts.late} late</span>}
                        {counts.leave > 0 && <span className="text-sky-700"> · {counts.leave} leave</span>}
                        {state.text && (
                            <span className={cn('block text-[12px]', state.kind === 'sent' ? 'text-emerald-700' : state.kind === 'error' ? 'text-rose-700' : 'text-sky-700')}>{state.text}</span>
                        )}
                    </div>
                    <Button className="h-11 px-6 text-base" onClick={save} loading={state.kind === 'saving'}>
                        <Save className="size-4" /> Save
                    </Button>
                </div>
            </div>
        </>
    );
}
