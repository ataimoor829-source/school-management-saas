import { Head, Link, router, useForm } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { Field, Select, Textarea } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { Table, Td, Th } from '@/components/ui/table';
import { u } from '@/lib/utils';
import type { ExamSummary } from './index';

interface Result {
    id: number;
    student_id: number;
    student: string;
    roll_no: string | null;
    total_obtained: number;
    total_marks: number;
    percentage: number;
    grade: string | null;
    is_pass: boolean;
    class_position: number | null;
    section_position: number | null;
    teacher_remarks_en: string | null;
    teacher_remarks_ur: string | null;
}

interface Props {
    exam: ExamSummary;
    can_manage: boolean;
    sections: { id: number; name: string }[];
    section_id: number | null;
    results: Result[];
}

export default function Results({ exam, can_manage, sections, section_id, results }: Props) {
    const [editing, setEditing] = useState<Result | null>(null);
    const form = useForm({ teacher_remarks_en: '', teacher_remarks_ur: '' });
    const passed = results.filter((r) => r.is_pass).length;
    const average = results.length ? results.reduce((n, r) => n + r.percentage, 0) / results.length : 0;

    function openRemarks(r: Result) {
        setEditing(r);
        form.setData({ teacher_remarks_en: r.teacher_remarks_en ?? '', teacher_remarks_ur: r.teacher_remarks_ur ?? '' });
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        form.patch(u(`exams/${exam.id}/results/${editing!.id}`), { preserveScroll: true, onSuccess: () => setEditing(null) });
    }

    return (
        <>
            <Head title={`Results · ${exam.name}`} />
            <PageHeader
                back={
                    <Link href={u(`exams/${exam.id}`)} className="text-slate-500 hover:text-slate-900">
                        ← {exam.name}
                    </Link>
                }
                title="Results"
                description={results.length ? `${passed} of ${results.length} passed · class average ${average.toFixed(1)}%` : 'Calculate the results after marks are entered.'}
                actions={
                    <>
                        <Select className="w-44" value={section_id ?? ''} onChange={(e) => router.get(u(`exams/${exam.id}/results`), { section_id: e.target.value })} aria-label="Section">
                            {sections.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </Select>
                        {can_manage && exam.status !== 'published' && (
                            <Button variant="secondary" onClick={() => router.post(u(`exams/${exam.id}/compute`))}>
                                Recalculate
                            </Button>
                        )}
                        {results.length > 0 && (
                            <a
                                href={u(`exams/${exam.id}/report-cards?section_id=${section_id}`)}
                                target="_blank"
                                rel="noopener"
                                className="inline-flex h-9 items-center gap-1.5 rounded-md bg-brand-700 px-3.5 text-sm font-medium text-white shadow-sm hover:bg-brand-800"
                            >
                                <Printer className="size-4" /> Print report cards
                            </a>
                        )}
                    </>
                }
            />
            <Card>
                {results.length === 0 ? (
                    <EmptyState title="No results for this class yet" description="Enter marks, then press Calculate results on the exam page." />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th align="center">Pos.</Th>
                                <Th>Student</Th>
                                <Th align="right">Marks</Th>
                                <Th align="right">%</Th>
                                <Th align="center">Grade</Th>
                                <Th>Result</Th>
                                <Th>Teacher's remarks</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {results.map((r) => (
                                <tr key={r.id} className="hover:bg-slate-50">
                                    <Td align="center" className="font-semibold text-slate-900">
                                        {r.class_position ?? '—'}
                                    </Td>
                                    <Td className="font-medium text-slate-900">
                                        <span className="mr-2 text-[12px] text-slate-400">{r.roll_no}</span>
                                        {r.student}
                                    </Td>
                                    <Td align="right">
                                        {r.total_obtained}/{r.total_marks}
                                    </Td>
                                    <Td align="right">{r.percentage.toFixed(1)}</Td>
                                    <Td align="center">{r.grade}</Td>
                                    <Td>{r.is_pass ? <Badge tone="emerald">Pass</Badge> : <Badge tone="rose">Fail</Badge>}</Td>
                                    <Td className="max-w-64 truncate text-[13px] text-slate-500">{r.teacher_remarks_en || (r.teacher_remarks_ur ? <span lang="ur">{r.teacher_remarks_ur}</span> : '—')}</Td>
                                    <Td align="right" className="space-x-3">
                                        <button onClick={() => openRemarks(r)} className="text-[13px] font-medium text-brand-700 hover:underline">
                                            Remarks
                                        </button>
<a
                                            href={u(`exams/${exam.id}/report-cards?section_id=${section_id}&student_id=${r.student_id}`)}
                                            target="_blank"
                                            rel="noopener"
                                            className="text-[13px] font-medium text-brand-700 hover:underline"
                                        >
                                            Card
                                        </a>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>

            <Modal
                open={!!editing}
                onClose={() => setEditing(null)}
                title={`Remarks for ${editing?.student}`}
                description="Printed on the report card. Write in English, Urdu or both."
                footer={
                    <Button type="submit" form="remarks" loading={form.processing}>
                        Save remarks
                    </Button>
                }
            >
                <form id="remarks" onSubmit={submit} className="space-y-4 p-4">
                    <Field label="English" htmlFor="en" error={form.errors.teacher_remarks_en}>
                        <Textarea id="en" value={form.data.teacher_remarks_en} onChange={(e) => form.setData('teacher_remarks_en', e.target.value)} placeholder="e.g. Hardworking; needs to practise English writing." />
                    </Field>
                    <Field label="Urdu" htmlFor="ur" error={form.errors.teacher_remarks_ur}>
                        <Textarea id="ur" lang="ur" dir="rtl" className="text-base" value={form.data.teacher_remarks_ur} onChange={(e) => form.setData('teacher_remarks_ur', e.target.value)} />
                    </Field>
                </form>
            </Modal>
        </>
    );
}
