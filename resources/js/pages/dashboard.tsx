import { Head, Link, usePage } from '@inertiajs/react';
import { Banknote, FileStack, MessageCircle } from 'lucide-react';
import { openCollectFee } from '@/components/collect-fee-modal';
import { ChallanStatusBadge } from '@/components/ui/badge';
import { Button, ButtonLink } from '@/components/ui/button';
import { Card, CardHeader, EmptyState, PageHeader, Stat } from '@/components/ui/card';
import { Table, Td, Th } from '@/components/ui/table';
import { METHOD_LABELS, date, dateTime, month, pkr } from '@/lib/format';
import { u } from '@/lib/utils';
import type { ChallanStatus, Payment, PaymentMethod, SharedProps } from '@/types';

interface Props {
    today: string;
    students: { active: number; families: number };
    fees?: {
        today_total: number;
        today_count: number;
        today_by_method: { method: PaymentMethod; count: number; total: number }[];
        month_collected: number;
        outstanding: number;
        overdue_families: number;
        month_challans: { generated: number; paid: number; partial: number; unpaid: number; billed: number };
    };
    recent_payments?: Payment[];
    top_defaulters?: { family_id: number; family_code: string; father_name: string; balance: number; due_date: string; status: ChallanStatus }[];
}

export default function Dashboard({ today, students, fees, recent_payments = [], top_defaulters = [] }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const mc = fees?.month_challans;
    const paidShare = mc && mc.generated > 0 ? Math.round((mc.paid / mc.generated) * 100) : 0;

    return (
        <>
            <Head title="Dashboard" />
            <PageHeader
                title={`Assalam-o-Alaikum, ${auth.user?.name.split(' ')[0]}`}
                description={`${date(today)} · ${students.active} students in ${students.families} families`}
                actions={
                    fees && (
                        <>
                            <ButtonLink href={u('fees/whatsapp')}>
                                <MessageCircle className="size-4" /> WhatsApp queue
                            </ButtonLink>
                            <ButtonLink href={u('fees/generate')}>
                                <FileStack className="size-4" /> Generate challans
                            </ButtonLink>
                            <Button onClick={() => openCollectFee()}>
                                <Banknote className="size-4" /> Collect fee
                            </Button>
                        </>
                    )
                }
            />

            {fees ? (
                <>
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <Stat label="Collected today" value={pkr(fees.today_total)} hint={`${fees.today_count} receipt(s)`} tone="good" />
                        <Stat label="Collected this month" value={pkr(fees.month_collected)} />
                        <Stat label="Outstanding" value={pkr(fees.outstanding)} tone={fees.outstanding > 0 ? 'bad' : 'good'} />
                        <Stat label="Overdue families" value={fees.overdue_families} tone={fees.overdue_families > 0 ? 'warn' : 'good'} />
                    </div>

                    <div className="mt-4 grid gap-4 lg:grid-cols-3">
                        <Card className="lg:col-span-2">
                            <CardHeader
                                title="Recent receipts"
                                actions={
                                    <Link href={u('fees/payments')} className="text-[13px] font-medium text-brand-700 hover:underline">
                                        Daily collection →
                                    </Link>
                                }
                            />
                            {recent_payments.length === 0 ? (
                                <EmptyState title="No payments yet" description="Press F2 to collect a fee." />
                            ) : (
                                <Table>
                                    <thead>
                                        <tr>
                                            <Th>Receipt</Th>
                                            <Th>Family</Th>
                                            <Th>Method</Th>
                                            <Th>Time</Th>
                                            <Th align="right">Amount</Th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {recent_payments.map((p) => (
                                            <tr key={p.id} className="hover:bg-slate-50">
                                                <Td className="whitespace-nowrap">
                                                    <Link href={u(`fees/payments/${p.id}`)} className={p.voided_at ? 'text-slate-400 line-through' : 'font-medium text-slate-900 hover:underline'}>
                                                        {p.receipt_no}
                                                    </Link>
                                                </Td>
                                                <Td>
                                                    <span className="text-slate-500">{p.family?.family_code}</span> {p.family?.father_name}
                                                </Td>
                                                <Td>{METHOD_LABELS[p.method]}</Td>
                                                <Td className="whitespace-nowrap text-slate-500">{dateTime(p.received_at)}</Td>
                                                <Td align="right" className="font-medium">
                                                    {pkr(p.amount)}
                                                </Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </Table>
                            )}
                        </Card>

                        <div className="space-y-4">
                            <Card>
                                <CardHeader title={`${month(today.slice(0, 7) + '-01', true)} challans`} description={`${mc?.generated ?? 0} issued · ${pkr(mc?.billed ?? 0)} billed`} />
                                <div className="space-y-3 p-4">
                                    <div className="flex h-2 overflow-hidden rounded-full bg-slate-100">
                                        <div className="bg-emerald-500" style={{ width: `${paidShare}%` }} />
                                        <div className="bg-amber-400" style={{ width: `${mc && mc.generated ? (mc.partial / mc.generated) * 100 : 0}%` }} />
                                    </div>
                                    <dl className="grid grid-cols-3 gap-2 text-center text-[12.5px]">
                                        <div>
                                            <dt className="text-slate-500">Paid</dt>
                                            <dd className="tabular text-base font-semibold text-emerald-700">{mc?.paid ?? 0}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-500">Partial</dt>
                                            <dd className="tabular text-base font-semibold text-amber-700">{mc?.partial ?? 0}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-slate-500">Unpaid</dt>
                                            <dd className="tabular text-base font-semibold text-rose-700">{mc?.unpaid ?? 0}</dd>
                                        </div>
                                    </dl>
                                    {mc?.generated === 0 && (
                                        <ButtonLink href={u('fees/generate')} variant="primary" className="w-full">
                                            Generate this month's challans
                                        </ButtonLink>
                                    )}
                                </div>
                            </Card>

                            <Card>
                                <CardHeader title="Highest balances" />
                                <ul className="divide-y divide-slate-100">
                                    {top_defaulters.map((d) => (
                                        <li key={d.family_id}>
                                            <Link href={u(`families/${d.family_id}`)} className="flex items-center justify-between gap-2 px-4 py-2 hover:bg-slate-50">
                                                <span className="min-w-0">
                                                    <span className="block truncate text-[13px] font-medium text-slate-900">{d.father_name}</span>
                                                    <span className="text-[12px] text-slate-500">
                                                        {d.family_code} · due {date(d.due_date)}
                                                    </span>
                                                </span>
                                                <span className="text-right">
                                                    <span className="tabular block text-[13px] font-semibold text-rose-700">{pkr(d.balance)}</span>
                                                    <ChallanStatusBadge status={d.status} />
                                                </span>
                                            </Link>
                                        </li>
                                    ))}
                                    {top_defaulters.length === 0 && <li className="px-4 py-6 text-center text-[13px] text-slate-500">No outstanding balances.</li>}
                                </ul>
                            </Card>
                        </div>
                    </div>
                </>
            ) : (
                <Card>
                    <EmptyState title="Welcome" description="Attendance and marks entry for teachers arrive in the next update." />
                </Card>
            )}
        </>
    );
}
