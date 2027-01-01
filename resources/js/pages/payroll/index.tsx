import { Head, router, useForm } from '@inertiajs/react';
import { CheckCircle2, HandCoins, Lock, LockOpen, Printer, RefreshCw } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, EmptyState, PageHeader, Stat } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Field, Input, Select } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { Table, Td, Th } from '@/components/ui/table';
import { date, month as fmtMonth, pkr, todayIso } from '@/lib/format';
import { u } from '@/lib/utils';

interface Item {
    id: number;
    staff: string;
    designation: string | null;
    base_salary: number;
    unpaid_leave_days: number;
    leave_deduction: number;
    advance_deduction: number;
    allowances: number;
    other_deductions: number;
    net_salary: number;
    notes: string | null;
    paid_on: string | null;
    payment_method: string | null;
}

interface Props {
    month: string;
    working_days: number;
    run: { id: number; status: 'draft' | 'finalized' | 'paid'; total_gross: number; total_deductions: number; total_net: number; finalized_at: string | null } | null;
    items: Item[];
    recent_runs: { month: string; status: string; total_net: number }[];
    advances: { id: number; staff: string; amount: number; outstanding: number; monthly_installment: number | null; given_on: string; reason: string | null }[];
    staff: { id: number; name: string }[];
}

const STATUS = { draft: ['Draft', 'amber'], finalized: ['Finalized', 'slate'], paid: ['Paid', 'emerald'] } as const;

export default function Payroll({ month, working_days, run, items, recent_runs, advances, staff }: Props) {
    const [editing, setEditing] = useState<Item | null>(null);
    const [selected, setSelected] = useState<number[]>([]);
    const [paying, setPaying] = useState(false);
    const [advanceOpen, setAdvanceOpen] = useState(false);
    const draft = run?.status === 'draft';

    const edit = useForm({ unpaid_leave_days: '0', allowances: '0', other_deductions: '0', advance_deduction: '0', notes: '' });
    const pay = useForm({ method: 'cash', paid_on: todayIso() });
    const advance = useForm({ staff_id: '', amount: '', given_on: todayIso(), monthly_installment: '', reason: '', method: 'cash' });

    const unpaid = items.filter((i) => !i.paid_on);

    function openEdit(i: Item) {
        setEditing(i);
        edit.setData({ unpaid_leave_days: String(i.unpaid_leave_days), allowances: String(i.allowances), other_deductions: String(i.other_deductions), advance_deduction: String(i.advance_deduction), notes: i.notes ?? '' });
    }

    function submitEdit(e: FormEvent) {
        e.preventDefault();
        edit.patch(u(`payroll/items/${editing!.id}`), { preserveScroll: true, onSuccess: () => setEditing(null) });
    }

    function submitPay(e: FormEvent) {
        e.preventDefault();
        pay.transform((d) => ({ ...d, item_ids: selected }));
        pay.post(u(`payroll/${run!.id}/pay`), { preserveScroll: true, onSuccess: () => (setPaying(false), setSelected([])) });
    }

    const num = (v: string) => v.replace(/\D/g, '');

    return (
        <>
            <Head title="Payroll" />
            <PageHeader
                title="Payroll"
                description={`${fmtMonth(`${month}-01`)} · ${working_days} working days`}
                actions={
                    <>
                        <div className="w-44">
                            <Input type="month" value={month} onChange={(e) => e.target.value && router.get(u('payroll'), { month: e.target.value })} aria-label="Month" />
                        </div>
                        {(!run || draft) && (
                            <Button variant={run ? 'secondary' : 'primary'} onClick={() => router.post(u('payroll/prepare'), { month }, { preserveScroll: true })}>
                                <RefreshCw className="size-4" /> {run ? 'Rebuild from attendance' : 'Prepare salary sheet'}
                            </Button>
                        )}
                        {draft && items.length > 0 && (
                            <Button onClick={() => confirm('Finalize the salary sheet? Advance instalments will be recovered.') && router.post(u(`payroll/${run!.id}/finalize`), {}, { preserveScroll: true })}>
                                <Lock className="size-4" /> Finalize
                            </Button>
                        )}
                        {run?.status === 'finalized' && items.every((i) => !i.paid_on) && (
                            <Button variant="secondary" onClick={() => router.post(u(`payroll/${run.id}/reopen`), {}, { preserveScroll: true })}>
                                <LockOpen className="size-4" /> Reopen
                            </Button>
                        )}
                        {run && items.length > 0 && (
                            <a href={u(`payroll/${run.id}/slips`)} target="_blank" rel="noopener" className="inline-flex h-9 items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 text-sm font-medium text-slate-700 hover:bg-slate-50">
                                <Printer className="size-4" /> Slips
                            </a>
                        )}
                    </>
                }
            />

            {run && (
                <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <Stat label="Status" value={<Badge tone={STATUS[run.status][1]}>{STATUS[run.status][0]}</Badge>} />
                    <Stat label="Gross" value={pkr(run.total_gross)} />
                    <Stat label="Deductions" value={pkr(run.total_deductions)} tone="bad" />
                    <Stat label="Net payable" value={pkr(run.total_net)} hint={unpaid.length ? `${unpaid.length} not yet paid` : 'All paid'} />
                </div>
            )}

            <div className="grid gap-4 xl:grid-cols-[1fr_20rem]">
                <Card>
                    {!run ? (
                        <EmptyState title="No salary sheet for this month" description="Prepare it from the staff attendance register. Absent days and unpaid leave are deducted automatically." />
                    ) : (
                        <>
                            {run.status !== 'draft' && unpaid.length > 0 && (
                                <div className="flex items-center justify-between border-b border-slate-200 px-4 py-2 text-[13px]">
                                    <label className="flex items-center gap-2">
                                        <input type="checkbox" checked={selected.length === unpaid.length} onChange={(e) => setSelected(e.target.checked ? unpaid.map((i) => i.id) : [])} />
                                        Select all unpaid
                                    </label>
                                    <Button size="sm" disabled={!selected.length} onClick={() => setPaying(true)}>
                                        <HandCoins className="size-4" /> Pay {selected.length || ''}
                                    </Button>
                                </div>
                            )}
                            <Table>
                                <thead>
                                    <tr>
                                        {run.status !== 'draft' && <Th />}
                                        <Th>Staff</Th>
                                        <Th align="right">Basic</Th>
                                        <Th align="right">Unpaid days</Th>
                                        <Th align="right">Leave cut</Th>
                                        <Th align="right">Advance</Th>
                                        <Th align="right">+ / −</Th>
                                        <Th align="right">Net</Th>
                                        <Th />
                                    </tr>
                                </thead>
                                <tbody>
                                    {items.map((i) => (
                                        <tr key={i.id} className="hover:bg-slate-50">
                                            {run.status !== 'draft' && (
                                                <Td>
                                                    {!i.paid_on && (
                                                        <input type="checkbox" aria-label={`Select ${i.staff}`} checked={selected.includes(i.id)} onChange={(e) => setSelected((s) => (e.target.checked ? [...s, i.id] : s.filter((x) => x !== i.id)))} />
                                                    )}
                                                </Td>
                                            )}
                                            <Td>
                                                <span className="font-medium text-slate-900">{i.staff}</span>
                                                <span className="block text-[12px] text-slate-500">{i.designation}</span>
                                            </Td>
                                            <Td align="right">{pkr(i.base_salary)}</Td>
                                            <Td align="right">{i.unpaid_leave_days || '—'}</Td>
                                            <Td align="right" className="text-rose-700">
                                                {i.leave_deduction ? pkr(i.leave_deduction) : '—'}
                                            </Td>
                                            <Td align="right" className="text-rose-700">
                                                {i.advance_deduction ? pkr(i.advance_deduction) : '—'}
                                            </Td>
                                            <Td align="right" className="text-[13px]">
                                                {i.allowances ? <span className="text-emerald-700">+{pkr(i.allowances)} </span> : null}
                                                {i.other_deductions ? <span className="text-rose-700">−{pkr(i.other_deductions)}</span> : null}
                                                {!i.allowances && !i.other_deductions && '—'}
                                            </Td>
                                            <Td align="right" className="font-semibold text-slate-900">
                                                {pkr(i.net_salary)}
                                            </Td>
                                            <Td align="right">
                                                {draft ? (
                                                    <button onClick={() => openEdit(i)} className="text-[13px] font-medium text-brand-700 hover:underline">
                                                        Adjust
                                                    </button>
                                                ) : i.paid_on ? (
                                                    <span className="inline-flex items-center gap-1 text-[12px] text-emerald-700" title={i.payment_method === 'cash' ? 'Cash' : 'Bank transfer'}>
                                                        <CheckCircle2 className="size-3.5" /> {date(i.paid_on)}
                                                    </span>
                                                ) : (
                                                    <Badge tone="amber">Unpaid</Badge>
                                                )}
                                            </Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        </>
                    )}
                </Card>

                <div className="space-y-4">
                    <Card>
                        <CardHeader
                            title="Salary advances"
                            actions={
                                <Button size="sm" variant="secondary" onClick={() => setAdvanceOpen(true)}>
                                    Give advance
                                </Button>
                            }
                        />
                        {advances.length === 0 ? (
                            <p className="px-4 py-3 text-[13px] text-slate-500">No outstanding advances.</p>
                        ) : (
                            <ul className="divide-y divide-slate-100 text-[13px]">
                                {advances.map((a) => (
                                    <li key={a.id} className="px-4 py-2">
                                        <div className="flex justify-between">
                                            <span className="font-medium text-slate-900">{a.staff}</span>
                                            <span className="tabular">{pkr(a.outstanding)} left</span>
                                        </div>
                                        <div className="text-[12px] text-slate-500">
                                            {pkr(a.amount)} on {date(a.given_on)} · {a.monthly_installment ? `${pkr(a.monthly_installment)}/month` : 'recover in full'}
                                            {a.reason && ` · ${a.reason}`}
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    <Card>
                        <CardHeader title="Recent months" />
                        <ul className="divide-y divide-slate-100 text-[13px]">
                            {recent_runs.map((r) => (
                                <li key={r.month}>
                                    <button onClick={() => router.get(u('payroll'), { month: r.month })} className="flex w-full justify-between px-4 py-1.5 text-left hover:bg-slate-50">
                                        <span>{fmtMonth(`${r.month}-01`)}</span>
                                        <span className="tabular">{pkr(r.total_net)}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            </div>

            <Modal open={!!editing} onClose={() => setEditing(null)} title={`Adjust ${editing?.staff}`} description={editing ? `Basic ${pkr(editing.base_salary)} · ${working_days} working days` : ''} footer={<Button type="submit" form="adjust" loading={edit.processing}>Save</Button>}>
                <form id="adjust" onSubmit={submitEdit} className="grid gap-4 p-4 sm:grid-cols-2">
                    <Field label="Unpaid leave days" htmlFor="uld" error={edit.errors.unpaid_leave_days} hint="Half days allowed, e.g. 1.5">
                        <Input id="uld" inputMode="decimal" value={edit.data.unpaid_leave_days} onChange={(e) => edit.setData('unpaid_leave_days', e.target.value.replace(/[^0-9.]/g, ''))} />
                    </Field>
                    <Field label="Advance recovery (PKR)" htmlFor="adv" error={edit.errors.advance_deduction}>
                        <Input id="adv" inputMode="numeric" value={edit.data.advance_deduction} onChange={(e) => edit.setData('advance_deduction', num(e.target.value))} />
                    </Field>
                    <Field label="Allowance / bonus (PKR)" htmlFor="allow" error={edit.errors.allowances}>
                        <Input id="allow" inputMode="numeric" value={edit.data.allowances} onChange={(e) => edit.setData('allowances', num(e.target.value))} />
                    </Field>
                    <Field label="Other deductions (PKR)" htmlFor="other" error={edit.errors.other_deductions}>
                        <Input id="other" inputMode="numeric" value={edit.data.other_deductions} onChange={(e) => edit.setData('other_deductions', num(e.target.value))} />
                    </Field>
                    <Field label="Note (printed on slip)" htmlFor="note" error={edit.errors.notes} className="sm:col-span-2">
                        <Input id="note" value={edit.data.notes} onChange={(e) => edit.setData('notes', e.target.value)} />
                    </Field>
                </form>
            </Modal>

            <Modal open={paying} onClose={() => setPaying(false)} title={`Pay ${selected.length} salaries`} description={pkr(items.filter((i) => selected.includes(i.id)).reduce((n, i) => n + i.net_salary, 0))} footer={<Button type="submit" form="pay" loading={pay.processing}>Mark paid</Button>}>
                <form id="pay" onSubmit={submitPay} className="grid gap-4 p-4 sm:grid-cols-2">
                    <Field label="Paid by" error={pay.errors.method}>
                        <Select value={pay.data.method} onChange={(e) => pay.setData('method', e.target.value)}>
                            <option value="cash">Cash (from the cash book)</option>
                            <option value="bank_transfer">Bank transfer</option>
                        </Select>
                    </Field>
                    <Field label="Date" error={pay.errors.paid_on}>
                        <DateInput value={pay.data.paid_on} onChange={(v) => pay.setData('paid_on', v)} />
                    </Field>
                    {(pay.errors as Record<string, string>).month && <p className="text-[13px] text-rose-600 sm:col-span-2">{(pay.errors as Record<string, string>).month}</p>}
                </form>
            </Modal>

            <Modal
                open={advanceOpen}
                onClose={() => setAdvanceOpen(false)}
                title="Give salary advance"
                footer={
                    <Button loading={advance.processing} onClick={() => advance.post(u('payroll/advances'), { preserveScroll: true, onSuccess: () => (setAdvanceOpen(false), advance.reset()) })}>
                        Record advance
                    </Button>
                }
            >
                <div className="grid gap-4 p-4 sm:grid-cols-2">
                    <Field label="Staff member" error={advance.errors.staff_id} className="sm:col-span-2">
                        <Select value={advance.data.staff_id} onChange={(e) => advance.setData('staff_id', e.target.value)}>
                            <option value="">Choose…</option>
                            {staff.map((s) => (
                                <option key={s.id} value={s.id}>
                                    {s.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Amount (PKR)" htmlFor="aamt" error={advance.errors.amount}>
                        <Input id="aamt" inputMode="numeric" value={advance.data.amount} onChange={(e) => advance.setData('amount', num(e.target.value))} />
                    </Field>
                    <Field label="Recover per month (PKR)" htmlFor="inst" error={advance.errors.monthly_installment} hint="Leave empty to recover in full next salary.">
                        <Input id="inst" inputMode="numeric" value={advance.data.monthly_installment} onChange={(e) => advance.setData('monthly_installment', num(e.target.value))} />
                    </Field>
                    <Field label="Date" error={advance.errors.given_on}>
                        <DateInput value={advance.data.given_on} onChange={(v) => advance.setData('given_on', v)} />
                    </Field>
                    <Field label="Paid by" error={advance.errors.method}>
                        <Select value={advance.data.method} onChange={(e) => advance.setData('method', e.target.value)}>
                            <option value="cash">Cash</option>
                            <option value="bank_transfer">Bank transfer</option>
                        </Select>
                    </Field>
                    <Field label="Reason" htmlFor="areason" error={advance.errors.reason} className="sm:col-span-2">
                        <Input id="areason" value={advance.data.reason} onChange={(e) => advance.setData('reason', e.target.value)} />
                    </Field>
                </div>
            </Modal>
        </>
    );
}
