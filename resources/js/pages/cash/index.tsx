import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Lock, LockOpen, Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, EmptyState, PageHeader, Stat } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Field, Input, Select } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { Table, Td, Th } from '@/components/ui/table';
import { date as fmtDate, pkr } from '@/lib/format';
import { cn, u, uuid } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface Entry {
    id: number;
    direction: 'in' | 'out';
    category: string;
    amount: number;
    description: string | null;
    party_name: string | null;
    reference_no: string | null;
    automatic: boolean;
    recorded_by: string | null;
    time: string | null;
    voided: boolean;
    void_reason: string | null;
}

interface Props {
    date: string;
    is_future: boolean;
    can_reopen: boolean;
    summary: { opening: number; total_in: number; total_out: number; expected: number };
    register: { counted_cash: number; variance: number; handed_to_owner: number; closing_balance: number; notes: string | null; closed_at: string; closed_by: string | null } | null;
    entries: Entry[];
    categories: { id: number; name: string; name_ur: string | null; direction: 'in' | 'out' }[];
    month_expenses: { name: string; total: number }[];
    recent_days: { date: string; total_in: number; total_out: number; closing_balance: number; variance: number; handed_to_owner: number }[];
}

const time = (iso: string | null) => (iso ? new Date(iso).toLocaleTimeString('en-PK', { hour: 'numeric', minute: '2-digit', timeZone: 'Asia/Karachi' }) : '');

export default function CashBook({ date, is_future, can_reopen, summary, register, entries, categories, month_expenses, recent_days }: Props) {
    const { errors } = usePage<SharedProps>().props;
    const closed = !!register;
    const [direction, setDirection] = useState<'out' | 'in'>('out');
    const [closing, setClosing] = useState(false);
    const [voiding, setVoiding] = useState<Entry | null>(null);
    const [newCategory, setNewCategory] = useState(false);

    const entry = useForm({ entry_date: date, cash_category_id: '', amount: '', description: '', party_name: '', reference_no: '', client_uuid: uuid() });
    const close = useForm({ date, counted_cash: '', handed_to_owner: '', notes: '' });
    const voidForm = useForm({ reason: '' });
    const category = useForm({ name: '', name_ur: '', direction: 'out' });

    const options = categories.filter((c) => c.direction === direction);

    function addEntry(e: FormEvent) {
        e.preventDefault();
        entry.transform((d) => ({ ...d, entry_date: date }));
        entry.post(u('cash/entries'), {
            preserveScroll: true,
            onSuccess: () => entry.setData((d) => ({ ...d, amount: '', description: '', party_name: '', reference_no: '', client_uuid: uuid() })),
        });
    }

    const counted = Number(close.data.counted_cash || 0);
    const variance = close.data.counted_cash === '' ? null : counted - summary.expected;

    return (
        <>
            <Head title="Cash book" />
            <PageHeader
                title="Daily cash book"
                description={`${fmtDate(date)} · ${closed ? `Closed${register.closed_by ? ` by ${register.closed_by}` : ''}` : 'Open'}`}
                actions={
                    <>
                        <div className="w-40">
                            <DateInput value={date} onChange={(v) => router.get(u('cash'), { date: v })} aria-label="Date" />
                        </div>
                        {!closed && !is_future && (
                            <Button onClick={() => setClosing(true)}>
                                <Lock className="size-4" /> Close day
                            </Button>
                        )}
                        {closed && can_reopen && (
                            <Button variant="secondary" onClick={() => confirm('Reopen this day? Its closing will be cleared.') && router.post(u('cash/reopen'), { date }, { preserveScroll: true })}>
                                <LockOpen className="size-4" /> Reopen
                            </Button>
                        )}
                    </>
                }
            />

            {errors.date && <div className="mb-3 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-800">{errors.date}</div>}

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Opening cash" value={pkr(summary.opening)} />
                <Stat label="Cash in" value={pkr(summary.total_in)} tone="good" />
                <Stat label="Cash out" value={pkr(summary.total_out)} tone="bad" />
                <Stat label={closed ? 'Closing (after handover)' : 'Cash in hand now'} value={pkr(closed ? register.closing_balance : summary.expected)} />
            </div>

            {closed && (
                <div className={cn('mb-4 rounded-md border px-3 py-2 text-[13px]', register.variance === 0 ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-900')}>
                    Counted {pkr(register.counted_cash)} against {pkr(summary.expected)} expected
                    {register.variance !== 0 && <strong> · {register.variance < 0 ? 'short' : 'over'} by {pkr(Math.abs(register.variance))}</strong>}
                    {register.handed_to_owner > 0 && <> · {pkr(register.handed_to_owner)} handed to owner</>}
                    {register.notes && <> · {register.notes}</>}
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-3">
                <div className="space-y-4 lg:col-span-2">
                    {!closed && !is_future && (
                        <Card>
                            <form onSubmit={addEntry} className="p-4">
                                <div className="mb-3 flex gap-1">
                                    {(['out', 'in'] as const).map((d) => (
                                        <button
                                            key={d}
                                            type="button"
                                            onClick={() => {
                                                setDirection(d);
                                                entry.setData('cash_category_id', '');
                                            }}
                                            className={cn(
                                                'inline-flex h-8 items-center gap-1.5 rounded-md border px-3 text-[13px] font-medium',
                                                direction === d ? (d === 'out' ? 'border-rose-600 bg-rose-600 text-white' : 'border-emerald-600 bg-emerald-600 text-white') : 'border-slate-300 bg-white text-slate-700',
                                            )}
                                        >
                                            {d === 'out' ? <ArrowUpRight className="size-4" /> : <ArrowDownLeft className="size-4" />}
                                            {d === 'out' ? 'Expense (cash out)' : 'Other cash in'}
                                        </button>
                                    ))}
                                    <button type="button" onClick={() => setNewCategory(true)} className="ml-auto text-[13px] font-medium text-brand-700 hover:underline">
                                        + Category
                                    </button>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-[1.2fr_0.8fr_1.5fr_auto] sm:items-end">
                                    <Field label="Category" error={entry.errors.cash_category_id}>
                                        <Select value={entry.data.cash_category_id} onChange={(e) => entry.setData('cash_category_id', e.target.value)} required>
                                            <option value="">Choose…</option>
                                            {options.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                    <Field label="Amount (PKR)" htmlFor="amount" error={entry.errors.amount}>
                                        <Input id="amount" inputMode="numeric" required value={entry.data.amount} onChange={(e) => entry.setData('amount', e.target.value.replace(/\D/g, ''))} />
                                    </Field>
                                    <Field label="Details" htmlFor="desc" error={entry.errors.description ?? entry.errors.entry_date}>
                                        <Input id="desc" placeholder="e.g. 10 L diesel for generator" value={entry.data.description} onChange={(e) => entry.setData('description', e.target.value)} />
                                    </Field>
                                    <Button type="submit" loading={entry.processing}>
                                        <Plus className="size-4" /> Add
                                    </Button>
                                </div>
                                <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                    <Input placeholder={direction === 'out' ? 'Paid to (optional)' : 'Received from (optional)'} value={entry.data.party_name} onChange={(e) => entry.setData('party_name', e.target.value)} aria-label="Party" />
                                    <Input placeholder="Bill / voucher no. (optional)" value={entry.data.reference_no} onChange={(e) => entry.setData('reference_no', e.target.value)} aria-label="Reference" />
                                </div>
                            </form>
                        </Card>
                    )}

                    <Card>
                        <CardHeader title="Entries" description="Fee collections in cash are added automatically." />
                        {entries.length === 0 ? (
                            <EmptyState title="No cash movement on this day" />
                        ) : (
                            <Table>
                                <thead>
                                    <tr>
                                        <Th>Time</Th>
                                        <Th>Category</Th>
                                        <Th>Details</Th>
                                        <Th align="right">In</Th>
                                        <Th align="right">Out</Th>
                                        <Th />
                                    </tr>
                                </thead>
                                <tbody>
                                    {entries.map((e) => (
                                        <tr key={e.id} className={cn(e.voided && 'text-slate-400 line-through')}>
                                            <Td className="text-[12px] whitespace-nowrap text-slate-500">{time(e.time)}</Td>
                                            <Td className="whitespace-nowrap">{e.category}</Td>
                                            <Td className="text-[13px]">
                                                {e.description}
                                                {e.party_name && !e.automatic && <span className="text-slate-500"> · {e.party_name}</span>}
                                                {e.voided && <span className="block text-[12px] text-rose-600 no-underline">Void: {e.void_reason}</span>}
                                            </Td>
                                            <Td align="right" className="text-emerald-700">
                                                {e.direction === 'in' ? pkr(e.amount) : ''}
                                            </Td>
                                            <Td align="right" className="text-rose-700">
                                                {e.direction === 'out' ? pkr(e.amount) : ''}
                                            </Td>
                                            <Td align="right">
                                                {e.automatic ? (
                                                    <Badge tone="slate">Auto</Badge>
                                                ) : (
                                                    !e.voided &&
                                                    !closed && (
                                                        <button className="text-[12px] text-slate-500 hover:text-rose-600" onClick={() => setVoiding(e)}>
                                                            Void
                                                        </button>
                                                    )
                                                )}
                                            </Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        )}
                    </Card>
                </div>

                <div className="space-y-4">
                    <Card>
                        <CardHeader title="This month's expenses" />
                        {month_expenses.length === 0 ? (
                            <p className="px-4 py-3 text-[13px] text-slate-500">None yet.</p>
                        ) : (
                            <ul className="divide-y divide-slate-100 text-[13px]">
                                {month_expenses.map((m) => (
                                    <li key={m.name} className="flex justify-between px-4 py-1.5">
                                        <span>{m.name}</span>
                                        <span className="tabular">{pkr(m.total)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    <Card>
                        <CardHeader title="Recent closings" />
                        <ul className="divide-y divide-slate-100 text-[13px]">
                            {recent_days.map((d) => (
                                <li key={d.date}>
                                    <button onClick={() => router.get(u('cash'), { date: d.date })} className="flex w-full items-center justify-between px-4 py-1.5 text-left hover:bg-slate-50">
                                        <span>{fmtDate(d.date)}</span>
                                        <span className="tabular flex items-center gap-2">
                                            {d.variance !== 0 && <Badge tone="amber">{d.variance > 0 ? '+' : '−'}{pkr(Math.abs(d.variance))}</Badge>}
                                            {pkr(d.closing_balance)}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            </div>

            <Modal
                open={closing}
                onClose={() => setClosing(false)}
                title={`Close ${fmtDate(date)}`}
                description="Count the cash in the drawer. The difference from the expected amount is recorded."
                footer={
                    <Button type="submit" form="close-day" loading={close.processing}>
                        Close day
                    </Button>
                }
            >
                <form
                    id="close-day"
                    onSubmit={(e) => {
                        e.preventDefault();
                        close.transform((d) => ({ ...d, date, handed_to_owner: d.handed_to_owner || 0 }));
                        close.post(u('cash/close'), { preserveScroll: true, onSuccess: () => setClosing(false) });
                    }}
                    className="space-y-4 p-4"
                >
                    <div className="rounded-md bg-slate-50 px-3 py-2 text-[13px] text-slate-700">
                        {pkr(summary.opening)} opening + {pkr(summary.total_in)} in − {pkr(summary.total_out)} out = <strong>{pkr(summary.expected)} expected</strong>
                    </div>
                    <Field label="Cash counted (PKR)" htmlFor="counted" error={close.errors.counted_cash}>
                        <Input id="counted" autoFocus inputMode="numeric" value={close.data.counted_cash} onChange={(e) => close.setData('counted_cash', e.target.value.replace(/\D/g, ''))} />
                    </Field>
                    {variance !== null && variance !== 0 && (
                        <p className={cn('text-[13px] font-medium', variance < 0 ? 'text-rose-700' : 'text-amber-700')}>
                            {variance < 0 ? 'Short' : 'Over'} by {pkr(Math.abs(variance))}
                        </p>
                    )}
                    <Field label="Handed to owner / banked (PKR)" htmlFor="handed" error={close.errors.handed_to_owner} hint="The rest stays in the drawer as tomorrow's opening cash.">
                        <Input id="handed" inputMode="numeric" value={close.data.handed_to_owner} onChange={(e) => close.setData('handed_to_owner', e.target.value.replace(/\D/g, ''))} />
                    </Field>
                    <Field label="Notes" htmlFor="notes" error={close.errors.notes}>
                        <Input id="notes" value={close.data.notes} onChange={(e) => close.setData('notes', e.target.value)} />
                    </Field>
                </form>
            </Modal>

            <Modal
                open={!!voiding}
                onClose={() => setVoiding(null)}
                title="Void entry"
                description={voiding ? `${voiding.category} · ${pkr(voiding.amount)}` : ''}
                footer={
                    <Button
                        variant="danger"
                        loading={voidForm.processing}
                        onClick={() => voidForm.post(u(`cash/entries/${voiding!.id}/void`), { preserveScroll: true, onSuccess: () => (setVoiding(null), voidForm.reset()) })}
                    >
                        Void entry
                    </Button>
                }
            >
                <div className="p-4">
                    <Field label="Reason" htmlFor="reason" error={voidForm.errors.reason}>
                        <Input id="reason" autoFocus value={voidForm.data.reason} onChange={(e) => voidForm.setData('reason', e.target.value)} />
                    </Field>
                </div>
            </Modal>

            <Modal
                open={newCategory}
                onClose={() => setNewCategory(false)}
                title="New cash category"
                footer={
                    <Button loading={category.processing} onClick={() => category.post(u('cash/categories'), { preserveScroll: true, onSuccess: () => (setNewCategory(false), category.reset()) })}>
                        Add category
                    </Button>
                }
            >
                <div className="grid gap-4 p-4 sm:grid-cols-2">
                    <Field label="Name" htmlFor="cname" error={category.errors.name}>
                        <Input id="cname" autoFocus value={category.data.name} onChange={(e) => category.setData('name', e.target.value)} />
                    </Field>
                    <Field label="Name (Urdu)" htmlFor="cname_ur" error={category.errors.name_ur}>
                        <Input id="cname_ur" lang="ur" dir="rtl" className="h-10" value={category.data.name_ur} onChange={(e) => category.setData('name_ur', e.target.value)} />
                    </Field>
                    <Field label="Type" className="sm:col-span-2">
                        <Select value={category.data.direction} onChange={(e) => category.setData('direction', e.target.value)}>
                            <option value="out">Expense (cash out)</option>
                            <option value="in">Cash in</option>
                        </Select>
                    </Field>
                </div>
            </Modal>
        </>
    );
}
