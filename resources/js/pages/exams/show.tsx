import { Head, Link, router } from '@inertiajs/react';
import { Calculator, Lock, LockOpen, Pencil } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button, ButtonLink } from '@/components/ui/button';
import { Card, CardHeader, PageHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/form';
import { date } from '@/lib/format';
import { u } from '@/lib/utils';
import { EXAM_STATUS, type ExamSummary } from './index';

interface Paper {
    id: number;
    subject: string;
    total_marks: number;
    passing_marks: number | null;
    entered: number;
}

interface ClassRow {
    id: number;
    name: string;
    strength: number;
    sections: { id: number; name: string }[];
    papers: Paper[];
}

export default function ExamShow({ exam, classes, can_manage }: { exam: ExamSummary; classes: ClassRow[]; can_manage: boolean }) {
    const [editing, setEditing] = useState<{ id: number; total: string; pass: string } | null>(null);
    const locked = exam.status === 'published';

    function savePaper() {
        if (!editing) return;
        router.patch(u(`exams/${exam.id}/papers/${editing.id}`), { total_marks: Number(editing.total), passing_marks: editing.pass === '' ? null : Number(editing.pass) }, {
            preserveScroll: true,
            onSuccess: () => setEditing(null),
        });
    }

    return (
        <>
            <Head title={exam.name} />
            <PageHeader
                back={
                    <Link href={u('exams')} className="text-slate-500 hover:text-slate-900">
                        ← Exams
                    </Link>
                }
                title={
                    <span className="flex items-center gap-2">
                        {exam.name} <Badge tone={EXAM_STATUS[exam.status].tone}>{EXAM_STATUS[exam.status].label}</Badge>
                    </span>
                }
                description={`${exam.type_label} · session ${exam.session ?? ''}${exam.starts_on ? ` · ${date(exam.starts_on)} – ${date(exam.ends_on)}` : ''}`}
                actions={
                    <>
                        <ButtonLink href={u(`exams/${exam.id}/results`)}>Results</ButtonLink>
                        {can_manage && !locked && (
                            <>
                                <Button variant="secondary" onClick={() => router.post(u(`exams/${exam.id}/compute`))}>
                                    <Calculator className="size-4" /> Calculate results
                                </Button>
                                <Button onClick={() => confirm('Publish the result? Marks will be locked.') && router.post(u(`exams/${exam.id}/publish`), { publish: true })}>
                                    <Lock className="size-4" /> Publish
                                </Button>
                            </>
                        )}
                        {can_manage && locked && (
                            <Button variant="secondary" onClick={() => router.post(u(`exams/${exam.id}/publish`), { publish: false })}>
                                <LockOpen className="size-4" /> Unlock for corrections
                            </Button>
                        )}
                    </>
                }
            />

            {locked && <div className="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-[13px] text-emerald-800">Published. Marks are locked; report cards are ready to print from Results.</div>}

            <div className="grid gap-4 lg:grid-cols-2">
                {classes.map((c) => {
                    const expected = c.papers.length * c.strength;
                    const entered = c.papers.reduce((n, p) => n + p.entered, 0);
                    return (
                        <Card key={c.id}>
                            <CardHeader
                                title={c.name}
                                description={`${c.strength} students · ${c.papers.length} papers · ${expected ? Math.round((entered / expected) * 100) : 0}% of marks entered`}
                                actions={c.sections.map((s) => (
                                    <ButtonLink key={s.id} size="sm" variant={locked ? 'secondary' : 'primary'} href={u(`exams/${exam.id}/marks?section_id=${s.id}`)}>
                                        {locked ? 'View' : 'Enter'} marks {s.name}
                                    </ButtonLink>
                                ))}
                            />
                            <ul className="divide-y divide-slate-100 text-[13px]">
                                {c.papers.map((p) => (
                                    <li key={p.id} className="flex items-center justify-between gap-2 px-4 py-1.5">
                                        <span className="text-slate-800">{p.subject}</span>
                                        {editing?.id === p.id ? (
                                            <span className="flex items-center gap-1.5">
                                                <Input className="h-7 w-16 text-[13px]" value={editing.total} onChange={(e) => setEditing({ ...editing, total: e.target.value.replace(/\D/g, '') })} aria-label="Total marks" />
                                                <Input className="h-7 w-16 text-[13px]" value={editing.pass} onChange={(e) => setEditing({ ...editing, pass: e.target.value.replace(/\D/g, '') })} aria-label="Pass marks" />
                                                <Button size="sm" onClick={savePaper}>
                                                    Save
                                                </Button>
                                            </span>
                                        ) : (
                                            <span className="flex items-center gap-3 text-slate-500">
                                                <span className="tabular">
                                                    {p.total_marks} marks · pass {p.passing_marks ?? '—'}
                                                </span>
                                                <span className={`tabular w-14 text-right ${p.entered >= c.strength ? 'text-emerald-700' : ''}`}>
                                                    {p.entered}/{c.strength}
                                                </span>
                                                {can_manage && !locked && (
                                                    <button onClick={() => setEditing({ id: p.id, total: String(p.total_marks), pass: String(p.passing_marks ?? '') })} className="text-slate-400 hover:text-slate-700" title="Edit marks">
                                                        <Pencil className="size-3.5" />
                                                    </button>
                                                )}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    );
                })}
            </div>
        </>
    );
}
