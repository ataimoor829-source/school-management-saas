import { Head, Link, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, PageHeader } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Input, Select } from '@/components/ui/form';
import { date as fmtDate } from '@/lib/format';
import { cn, u } from '@/lib/utils';

type Status = 'present' | 'absent' | 'late' | 'leave' | 'half_day';

interface Row {
    id: number;
    name: string;
    designation: string | null;
    staff_type: string;
    status: Status;
    leave_type: string | null;
    check_in_at: string | null;
    remarks: string | null;
}

const STATUSES: { value: Status; label: string; on: string }[] = [
    { value: 'present', label: 'Present', on: 'bg-emerald-600 border-emerald-600 text-white' },
    { value: 'late', label: 'Late', on: 'bg-amber-500 border-amber-500 text-white' },
    { value: 'half_day', label: 'Half day', on: 'bg-amber-500 border-amber-500 text-white' },
    { value: 'leave', label: 'Leave', on: 'bg-sky-600 border-sky-600 text-white' },
    { value: 'absent', label: 'Absent', on: 'bg-rose-600 border-rose-600 text-white' },
];

export default function StaffAttendance({ date, marked, staff }: { date: string; marked: boolean; staff: Row[] }) {
    const form = useForm({
        date,
        marks: staff.map((s) => ({ staff_id: s.id, status: s.status, leave_type: s.leave_type ?? '', check_in_at: s.check_in_at ?? '', remarks: s.remarks ?? '' })),
    });

    const set = (i: number, patch: Partial<(typeof form.data.marks)[number]>) =>
        form.setData('marks', form.data.marks.map((m, j) => (j === i ? { ...m, ...patch } : m)));

    function submit(e: FormEvent) {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            marks: d.marks.map((m) => ({ ...m, leave_type: m.leave_type || null, check_in_at: m.check_in_at || null, remarks: m.remarks || null })),
        }));
        form.post(u('staff-attendance'));
    }

    const away = form.data.marks.filter((m) => m.status === 'absent' || m.status === 'leave').length;

    return (
        <>
            <Head title="Staff attendance" />
            <PageHeader
                title="Staff attendance"
                description={`${fmtDate(date)} · ${marked ? 'Register saved. You can still change it.' : 'Not saved yet. Everyone starts as present.'}`}
                actions={
                    <>
                        <div className="w-40">
                            <DateInput value={date} onChange={(v) => router.get(u('staff-attendance'), { date: v })} aria-label="Date" />
                        </div>
                        <Link href={u(`proxy?date=${date}`)} className="text-[13px] font-medium text-brand-700 hover:underline">
                            Proxy board →
                        </Link>
                    </>
                }
            />
            <form onSubmit={submit}>
                <Card>
                    <ul className="divide-y divide-slate-100">
                        {staff.map((s, i) => {
                            const m = form.data.marks[i];
                            const err = (field: string) => (form.errors as Record<string, string>)[`marks.${i}.${field}`];
                            return (
                                <li key={s.id} className="flex flex-wrap items-center gap-3 px-4 py-2.5">
                                    <div className="min-w-44 flex-1">
                                        <p className="text-sm font-medium text-slate-900">{s.name}</p>
                                        <p className="text-[12px] text-slate-500">{s.designation}</p>
                                    </div>
                                    <div className="flex flex-wrap gap-1">
                                        {STATUSES.map((st) => (
                                            <button
                                                key={st.value}
                                                type="button"
                                                onClick={() => set(i, { status: st.value })}
                                                className={cn('h-8 rounded-md border px-2.5 text-[12.5px] font-medium', m.status === st.value ? st.on : 'border-slate-300 bg-white text-slate-600')}
                                            >
                                                {st.label}
                                            </button>
                                        ))}
                                    </div>
                                    {m.status === 'leave' && (
                                        <Select className="h-8 w-32 text-[13px]" value={m.leave_type} onChange={(e) => set(i, { leave_type: e.target.value })} aria-invalid={!!err('leave_type')}>
                                            <option value="">Leave type…</option>
                                            <option value="casual">Casual</option>
                                            <option value="sick">Sick</option>
                                            <option value="paid">Paid</option>
                                            <option value="unpaid">Unpaid</option>
                                        </Select>
                                    )}
                                    {(m.status === 'present' || m.status === 'late' || m.status === 'half_day') && (
                                        <Input type="time" className="h-8 w-28 text-[13px]" value={m.check_in_at} onChange={(e) => set(i, { check_in_at: e.target.value })} aria-label={`${s.name} check-in time`} />
                                    )}
                                    {err('leave_type') && <p className="w-full text-[12px] text-rose-600">{err('leave_type')}</p>}
                                </li>
                            );
                        })}
                    </ul>
                    <div className="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-4 py-3">
                        <p className="text-[13px] text-slate-600">
                            {away > 0 ? `${away} away today. Absent days count as unpaid leave in payroll.` : 'Everyone present.'}
                        </p>
                        <Button type="submit" loading={form.processing}>
                            Save register
                        </Button>
                    </div>
                </Card>
            </form>
        </>
    );
}
