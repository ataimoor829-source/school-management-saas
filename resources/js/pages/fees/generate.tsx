import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle } from 'lucide-react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, PageHeader } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Field, Input, Select } from '@/components/ui/form';
import { Table, Td, Th } from '@/components/ui/table';
import { date, dateTime, month, pkr } from '@/lib/format';
import { cn, u } from '@/lib/utils';
import type { Batch } from '@/types';

interface Props {
    defaults: { month: string; issue_date: string; due_date: string };
    classes: { id: number; name: string; students: number; families: number; sections: { id: number; name: string }[] }[];
    month_status: { existing: number; families: number };
    batches: Batch[];
}

export const BATCH_TONES = { pending: 'slate', processing: 'amber', completed: 'emerald', failed: 'rose' } as const;

export default function Generate({ defaults, classes, month_status, batches }: Props) {
    const form = useForm({
        month: defaults.month,
        scope: 'school' as 'school' | 'class',
        school_class_id: '',
        section_id: '',
        issue_date: defaults.issue_date,
        due_date: defaults.due_date,
    });

    const cls = classes.find((c) => String(c.id) === form.data.school_class_id);
    const families = form.data.scope === 'school' ? month_status.families : (cls?.families ?? 0);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.transform((d) => ({
            month: d.month,
            issue_date: d.issue_date,
            due_date: d.due_date,
            school_class_id: d.scope === 'class' ? d.school_class_id || null : null,
            section_id: d.scope === 'class' ? d.section_id || null : null,
        }));
        form.post(u('fees/generate'));
    }

    return (
        <>
            <Head title="Generate challans" />
            <PageHeader title="Generate monthly challans" description="Creates one challan per family with tuition, transport, sibling discounts, and any unpaid balance carried forward." />

            <div className="grid gap-4 lg:grid-cols-5">
                <form onSubmit={submit} className="lg:col-span-2">
                    <Card>
                        <div className="space-y-4 p-5">
                            <Field label="Fee month" htmlFor="month" error={form.errors.month} required>
                                <Input
                                    id="month"
                                    type="month"
                                    value={form.data.month}
                                    onChange={(e) => {
                                        // Reload defaults (issue/due date, existing challans) for the chosen month.
                                        if (e.target.value) router.get(u('fees/generate'), { month: e.target.value }, { preserveScroll: true, replace: true });
                                    }}
                                />
                            </Field>
                            <Field label="Generate for">
                                <div className="grid grid-cols-2 gap-1.5">
                                    {(['school', 'class'] as const).map((s) => (
                                        <button
                                            key={s}
                                            type="button"
                                            onClick={() => form.setData('scope', s)}
                                            className={cn(
                                                'h-9 rounded-md border text-[13px] font-medium',
                                                form.data.scope === s ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 bg-white text-slate-700',
                                            )}
                                        >
                                            {s === 'school' ? 'Whole school' : 'One class'}
                                        </button>
                                    ))}
                                </div>
                            </Field>
                            {form.data.scope === 'class' && (
                                <div className="grid grid-cols-2 gap-3">
                                    <Field label="Class" error={form.errors.school_class_id} required>
                                        <Select value={form.data.school_class_id} onChange={(e) => form.setData((d) => ({ ...d, school_class_id: e.target.value, section_id: '' }))}>
                                            <option value="">Choose…</option>
                                            {classes.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name} ({c.students})
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                    <Field label="Section" error={form.errors.section_id}>
                                        <Select value={form.data.section_id} onChange={(e) => form.setData('section_id', e.target.value)} disabled={!cls?.sections.length}>
                                            <option value="">All sections</option>
                                            {cls?.sections.map((s) => (
                                                <option key={s.id} value={s.id}>
                                                    {s.name}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                </div>
                            )}
                            <div className="grid grid-cols-2 gap-3">
                                <Field label="Issue date" error={form.errors.issue_date} required>
                                    <DateInput value={form.data.issue_date} onChange={(v) => form.setData('issue_date', v)} />
                                </Field>
                                <Field label="Due date" error={form.errors.due_date} required>
                                    <DateInput value={form.data.due_date} onChange={(v) => form.setData('due_date', v)} />
                                </Field>
                            </div>

                            {month_status.existing > 0 && (
                                <div className="flex gap-2 rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-[12.5px] text-amber-800">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                    <span>
                                        {month_status.existing} challan(s) already exist for {month(`${form.data.month}-01`, true)}. Those families are skipped; only families without a
                                        challan are billed.
                                    </span>
                                </div>
                            )}
                            {form.data.scope === 'class' && (
                                <p className="text-[12.5px] text-slate-500">A family challan covers every sibling, so brothers and sisters in other classes are billed on the same challan.</p>
                            )}
                        </div>
                        <div className="flex items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-3">
                            <span className="text-[12.5px] text-slate-500">{families > 0 ? `About ${families} families` : ''}</span>
                            <Button type="submit" loading={form.processing} disabled={form.data.scope === 'class' && !form.data.school_class_id}>
                                Generate challans
                            </Button>
                        </div>
                    </Card>
                </form>

                <Card className="lg:col-span-3">
                    <CardHeader title="Recent generation runs" />
                    {batches.length === 0 ? (
                        <p className="px-4 py-8 text-center text-[13px] text-slate-500">No challans generated yet.</p>
                    ) : (
                        <Table>
                            <thead>
                                <tr>
                                    <Th>Month</Th>
                                    <Th>Scope</Th>
                                    <Th align="right">Challans</Th>
                                    <Th align="right">Amount</Th>
                                    <Th>Status</Th>
                                    <Th />
                                </tr>
                            </thead>
                            <tbody>
                                {batches.map((b) => (
                                    <tr key={b.id} className="hover:bg-slate-50">
                                        <Td>
                                            <span className="font-medium text-slate-900">{month(b.billing_month)}</span>
                                            <span className="block text-[12px] text-slate-500">
                                                {dateTime(b.created_at)} · {b.created_by}
                                            </span>
                                        </Td>
                                        <Td>{b.scope_label}</Td>
                                        <Td align="right">
                                            {b.generated_count}
                                            {b.skipped_count > 0 && <span className="block text-[11.5px] text-slate-500">{b.skipped_count} skipped</span>}
                                        </Td>
                                        <Td align="right">{pkr(b.total_amount)}</Td>
                                        <Td>
                                            <Badge tone={BATCH_TONES[b.status]}>{b.status}</Badge>
                                        </Td>
                                        <Td align="right">
                                            <Link href={u(`fees/batches/${b.id}`)} className="text-[13px] font-medium text-brand-700 hover:underline">
                                                Open
                                            </Link>
                                        </Td>
                                    </tr>
                                ))}
                            </tbody>
                        </Table>
                    )}
                    <p className="border-t border-slate-100 px-4 py-2 text-[12px] text-slate-500">Due date is {date(defaults.due_date)} by default (from the school's fee due day).</p>
                </Card>
            </div>
        </>
    );
}
