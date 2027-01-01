import { Head, Link, router } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, PageHeader } from '@/components/ui/card';
import { cn, u } from '@/lib/utils';

interface Props {
    exam: { id: number; name: string; status: string };
    section: { id: number; name: string };
    papers: { id: number; subject: string; total_marks: number; passing_marks: number | null }[];
    students: { id: number; name: string; roll_no: string | null }[];
    marks: { student_id: number; paper_id: number; value: string }[];
}

const key = (s: number, p: number) => `${s}:${p}`;

/**
 * Spreadsheet-style marks entry. Arrow keys move between cells, Enter moves
 * down (like Excel), type A for absent. Invalid cells turn red before saving.
 */
export default function MarksEntry({ exam, section, papers, students, marks }: Props) {
    const locked = exam.status === 'published';
    const initial = useMemo(() => Object.fromEntries(marks.map((m) => [key(m.student_id, m.paper_id), m.value])), [marks]);
    const [values, setValues] = useState<Record<string, string>>(initial);
    const [saving, setSaving] = useState(false);
    const [serverErrors, setServerErrors] = useState<string | null>(null);
    const cells = useRef<Record<string, HTMLInputElement | null>>({});

    useEffect(() => setValues(initial), [initial]);

    const dirty = Object.keys(values).some((k) => (values[k] ?? '') !== (initial[k] ?? ''));

    useEffect(() => {
        const warn = (e: BeforeUnloadEvent) => {
            if (dirty) e.preventDefault();
        };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    function invalid(value: string | undefined, total: number) {
        if (!value) return false;
        const v = value.trim().toUpperCase();
        if (v === 'A') return false;
        const n = Number(v);
        return Number.isNaN(n) || n < 0 || n > total || (n * 2) % 1 !== 0;
    }

    function move(e: KeyboardEvent<HTMLInputElement>, row: number, col: number) {
        const go: Record<string, [number, number]> = { ArrowUp: [-1, 0], ArrowDown: [1, 0], Enter: [1, 0], ArrowLeft: [0, -1], ArrowRight: [0, 1] };
        const d = go[e.key];
        if (!d) return;
        // Let left/right move the caret inside a cell that has text, except at its edges.
        const input = e.currentTarget;
        if (e.key === 'ArrowLeft' && input.selectionStart !== 0) return;
        if (e.key === 'ArrowRight' && input.selectionEnd !== input.value.length) return;
        e.preventDefault();
        const r = Math.min(Math.max(row + d[0], 0), students.length - 1);
        const c = Math.min(Math.max(col + d[1], 0), papers.length - 1);
        const next = cells.current[key(students[r].id, papers[c].id)];
        next?.focus();
        next?.select();
    }

    const hasInvalid = students.some((s) => papers.some((p) => invalid(values[key(s.id, p.id)], p.total_marks)));

    function save() {
        setSaving(true);
        setServerErrors(null);
        const payload = students.flatMap((s) => papers.map((p) => ({ student_id: s.id, paper_id: p.id, value: (values[key(s.id, p.id)] ?? '').trim() })));
        router.post(
            u(`exams/${exam.id}/marks`),
            { section_id: section.id, marks: payload },
            {
                preserveScroll: true,
                onError: (errors) => setServerErrors(Object.values(errors)[0] ?? 'Could not save.'),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <>
            <Head title={`Marks · ${section.name}`} />
            <PageHeader
                back={
                    <Link href={u(`exams/${exam.id}`)} className="text-slate-500 hover:text-slate-900">
                        ← {exam.name}
                    </Link>
                }
                title={`Marks entry · ${section.name}`}
                description={locked ? 'Published: marks are read-only.' : 'Arrow keys move, Enter goes down, type A for absent. Half marks allowed (e.g. 17.5).'}
                actions={
                    !locked && (
                        <Button onClick={save} loading={saving} disabled={hasInvalid || !dirty}>
                            <Save className="size-4" /> {dirty ? 'Save marks' : 'Saved'}
                        </Button>
                    )
                }
            />
            {serverErrors && <div className="mb-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-800">{serverErrors}</div>}
            {hasInvalid && <div className="mb-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-800">Fix the red cells: marks must be between 0 and the paper's total.</div>}

            <Card className="overflow-auto">
                <table className="min-w-full border-collapse text-sm">
                    <thead className="sticky top-0 z-10">
                        <tr>
                            <th className="sticky left-0 z-20 border-b border-r border-slate-200 bg-slate-50 px-3 py-2 text-left text-[11.5px] font-semibold text-slate-500 uppercase">Student</th>
                            {papers.map((p) => (
                                <th key={p.id} className="border-b border-slate-200 bg-slate-50 px-2 py-2 text-center text-[11.5px] font-semibold whitespace-nowrap text-slate-600">
                                    {p.subject}
                                    <span className="block font-normal text-slate-400">/{p.total_marks}</span>
                                </th>
                            ))}
                            <th className="border-b border-l border-slate-200 bg-slate-50 px-3 py-2 text-right text-[11.5px] font-semibold text-slate-500 uppercase">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {students.map((s, row) => {
                            const total = papers.reduce((n, p) => n + (Number(values[key(s.id, p.id)]) || 0), 0);
                            const max = papers.reduce((n, p) => n + p.total_marks, 0);
                            return (
                                <tr key={s.id} className="group">
                                    <td className="sticky left-0 z-10 border-b border-r border-slate-100 bg-white px-3 py-1 whitespace-nowrap group-hover:bg-slate-50">
                                        <span className="tabular mr-2 inline-block w-6 text-right text-[12px] text-slate-400">{s.roll_no}</span>
                                        {s.name}
                                    </td>
                                    {papers.map((p, col) => {
                                        const k = key(s.id, p.id);
                                        const v = values[k] ?? '';
                                        const bad = invalid(v, p.total_marks);
                                        const failing = !bad && v !== '' && (v.toUpperCase() === 'A' || (p.passing_marks !== null && Number(v) < p.passing_marks));
                                        return (
                                            <td key={p.id} className="border-b border-slate-100 p-0">
                                                <input
                                                    ref={(el) => {
                                                        cells.current[k] = el;
                                                    }}
                                                    value={v}
                                                    readOnly={locked}
                                                    inputMode="decimal"
                                                    aria-label={`${s.name} ${p.subject}`}
                                                    onChange={(e) => setValues((x) => ({ ...x, [k]: e.target.value.toUpperCase().replace(/[^0-9.A]/g, '') }))}
                                                    onKeyDown={(e) => move(e, row, col)}
                                                    onFocus={(e) => e.currentTarget.select()}
                                                    className={cn(
                                                        'tabular h-9 w-20 border-0 bg-transparent text-center outline-none focus:bg-brand-50 focus:ring-2 focus:ring-brand-700 focus:ring-inset',
                                                        bad && 'bg-rose-100 text-rose-800 ring-2 ring-rose-500 ring-inset focus:bg-rose-100 focus:ring-rose-600',
                                                        failing && 'text-rose-600',
                                                        v !== (initial[k] ?? '') && !bad && 'bg-amber-50',
                                                    )}
                                                />
                                            </td>
                                        );
                                    })}
                                    <td className="tabular border-b border-l border-slate-100 px-3 text-right text-slate-600">
                                        {total % 1 ? total.toFixed(1) : total}/{max}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </Card>
            <p className="mt-2 text-[12px] text-slate-500">Changed cells are highlighted until saved. Red numbers are below the pass marks.</p>
        </>
    );
}
