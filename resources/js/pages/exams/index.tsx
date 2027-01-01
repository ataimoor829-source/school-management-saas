import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Field, Input, Select } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { Table, Td, Th } from '@/components/ui/table';
import { date } from '@/lib/format';
import { u } from '@/lib/utils';
import type { SharedProps } from '@/types';

export interface ExamSummary {
    id: number;
    name: string;
    name_ur: string | null;
    type: string;
    type_label: string;
    session: string | null;
    starts_on: string | null;
    ends_on: string | null;
    status: 'draft' | 'marks_entry' | 'published';
    published_at: string | null;
    papers: number | null;
    results: number | null;
}

export const EXAM_STATUS = {
    draft: { label: 'Draft', tone: 'slate' },
    marks_entry: { label: 'Marks entry', tone: 'amber' },
    published: { label: 'Published', tone: 'emerald' },
} as const;

interface Props {
    exams: ExamSummary[];
    types: { value: string; label: string }[];
    scales: { id: number; name: string; is_default: boolean }[];
}

export default function ExamsIndex({ exams, types, scales }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const [open, setOpen] = useState(false);
    const form = useForm({ name: '', name_ur: '', type: 'monthly_test', starts_on: '', ends_on: '', grading_scale_id: String(scales.find((s) => s.is_default)?.id ?? ''), default_total_marks: 25 });

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(u('exams'), { onSuccess: () => setOpen(false) });
    }

    return (
        <>
            <Head title="Exams" />
            <PageHeader
                title="Exams"
                description="Monthly tests, mid-terms and finals. Teachers enter marks for their own classes."
                actions={
                    auth.can.manage_exams && (
                        <Button onClick={() => setOpen(true)}>
                            <Plus className="size-4" /> New exam
                        </Button>
                    )
                }
            />
            <Card>
                {exams.length === 0 ? (
                    <EmptyState title="No exams yet" />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Exam</Th>
                                <Th>Type</Th>
                                <Th>Dates</Th>
                                <Th align="right">Papers</Th>
                                <Th align="right">Results</Th>
                                <Th>Status</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {exams.map((e) => (
                                <tr key={e.id} className="hover:bg-slate-50">
                                    <Td>
                                        <Link href={u(`exams/${e.id}`)} className="font-medium text-slate-900 hover:underline">
                                            {e.name}
                                        </Link>
                                        {e.name_ur && (
                                            <span lang="ur" className="ml-2 text-[13px] text-slate-500">
                                                {e.name_ur}
                                            </span>
                                        )}
                                    </Td>
                                    <Td>{e.type_label}</Td>
                                    <Td className="whitespace-nowrap">{e.starts_on ? `${date(e.starts_on)} – ${date(e.ends_on)}` : '—'}</Td>
                                    <Td align="right">{e.papers}</Td>
                                    <Td align="right">{e.results || '—'}</Td>
                                    <Td>
                                        <Badge tone={EXAM_STATUS[e.status].tone}>{EXAM_STATUS[e.status].label}</Badge>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>

            <Modal
                open={open}
                onClose={() => setOpen(false)}
                title="New exam"
                description="Papers are created for every class from its subject list. You can change total marks afterwards."
                footer={
                    <Button type="submit" form="new-exam" loading={form.processing}>
                        Create exam
                    </Button>
                }
            >
                <form id="new-exam" onSubmit={submit} className="grid gap-4 p-4 sm:grid-cols-2">
                    <Field label="Name" htmlFor="name" error={form.errors.name} required className="sm:col-span-2">
                        <Input id="name" autoFocus placeholder="e.g. January Monthly Test" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field label="Name (Urdu)" htmlFor="name_ur" error={form.errors.name_ur} className="sm:col-span-2">
                        <Input id="name_ur" lang="ur" dir="rtl" className="h-10" value={form.data.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} />
                    </Field>
                    <Field label="Type" error={form.errors.type}>
                        <Select value={form.data.type} onChange={(e) => form.setData((d) => ({ ...d, type: e.target.value, default_total_marks: e.target.value === 'monthly_test' ? 25 : 100 }))}>
                            {types.map((t) => (
                                <option key={t.value} value={t.value}>
                                    {t.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Marks per paper" htmlFor="tm" error={form.errors.default_total_marks} hint="Used for monthly tests and subjects without a default.">
                        <Input id="tm" inputMode="numeric" value={form.data.default_total_marks} onChange={(e) => form.setData('default_total_marks', Number(e.target.value.replace(/\D/g, '')) || 0)} />
                    </Field>
                    <Field label="Starts" error={form.errors.starts_on}>
                        <DateInput value={form.data.starts_on} onChange={(v) => form.setData('starts_on', v)} />
                    </Field>
                    <Field label="Ends" error={form.errors.ends_on}>
                        <DateInput value={form.data.ends_on} onChange={(v) => form.setData('ends_on', v)} />
                    </Field>
                    <Field label="Grading scale" error={form.errors.grading_scale_id} className="sm:col-span-2">
                        <Select value={form.data.grading_scale_id} onChange={(e) => form.setData('grading_scale_id', e.target.value)}>
                            {scales.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                </form>
            </Modal>
        </>
    );
}
