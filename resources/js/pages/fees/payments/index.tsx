import { Head, Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, EmptyState, PageHeader, Stat } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Select } from '@/components/ui/form';
import { Table, Td, Th } from '@/components/ui/table';
import { METHOD_LABELS, date, dateTime, pkr } from '@/lib/format';
import { useFilters } from '@/lib/use-filters';
import { u } from '@/lib/utils';
import type { Payment, PaymentMethod } from '@/types';

interface Props {
    payments: Payment[];
    totals: { count: number; amount: number; by_method: { method: PaymentMethod; count: number; total: number }[] };
    filters: { date: string; method?: string; received_by?: string | number };
    clerks: { id: number; name: string }[];
}

export default function PaymentsIndex({ payments, totals, filters: initial, clerks }: Props) {
    const [filters, setFilter] = useFilters(
        { date: initial.date, method: initial.method ?? '', received_by: String(initial.received_by ?? '') },
        0,
    );
    const cash = totals.by_method.find((m) => m.method === 'cash')?.total ?? 0;

    return (
        <>
            <Head title="Daily collection" />
            <PageHeader
                title="Daily collection"
                description={`Receipts issued on ${date(filters.date)}. Count the cash drawer against the cash total.`}
                actions={
                    <button onClick={() => window.print()} className="inline-flex h-9 items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50 print:hidden">
                        <Printer className="size-4" /> Print
                    </button>
                }
            />

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Total received" value={pkr(totals.amount)} hint={`${totals.count} receipt(s)`} tone="good" />
                <Stat label="Cash in drawer" value={pkr(cash)} />
                <Stat label="Bank / mobile" value={pkr(totals.amount - cash)} />
                <Card className="px-4 py-3">
                    <p className="text-[12px] font-medium tracking-wide text-slate-500 uppercase">By method</p>
                    <ul className="mt-1 space-y-0.5 text-[12.5px]">
                        {totals.by_method.map((m) => (
                            <li key={m.method} className="flex justify-between">
                                <span className="text-slate-600">
                                    {METHOD_LABELS[m.method]} ({m.count})
                                </span>
                                <span className="tabular font-medium">{pkr(m.total)}</span>
                            </li>
                        ))}
                        {totals.by_method.length === 0 && <li className="text-slate-400">—</li>}
                    </ul>
                </Card>
            </div>

            <Card>
                <div className="flex flex-wrap gap-2 border-b border-slate-200 p-3 print:hidden">
                    <div className="w-40">
                        <DateInput value={filters.date} onChange={(v) => setFilter({ date: v })} aria-label="Date" />
                    </div>
                    <Select className="w-40" value={filters.method} onChange={(e) => setFilter({ method: e.target.value })}>
                        <option value="">All methods</option>
                        {(Object.keys(METHOD_LABELS) as PaymentMethod[]).map((m) => (
                            <option key={m} value={m}>
                                {METHOD_LABELS[m]}
                            </option>
                        ))}
                    </Select>
                    <Select className="w-44" value={filters.received_by} onChange={(e) => setFilter({ received_by: e.target.value })}>
                        <option value="">All staff</option>
                        {clerks.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </Select>
                </div>
                {payments.length === 0 ? (
                    <EmptyState title="No receipts on this day" />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Receipt</Th>
                                <Th>Time</Th>
                                <Th>Family</Th>
                                <Th>Method</Th>
                                <Th>Reference</Th>
                                <Th>Received by</Th>
                                <Th align="right">Amount</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {payments.map((p) => (
                                <tr key={p.id} className={p.voided_at ? 'text-slate-400' : 'hover:bg-slate-50'}>
                                    <Td>
                                        <Link href={u(`fees/payments/${p.id}`)} className={p.voided_at ? 'line-through' : 'font-medium text-slate-900 hover:underline'}>
                                            {p.receipt_no}
                                        </Link>
                                        {p.voided_at && (
                                            <Badge tone="rose" className="ml-2">
                                                Void
                                            </Badge>
                                        )}
                                    </Td>
                                    <Td className="whitespace-nowrap">{dateTime(p.received_at).split(' ').slice(1).join(' ')}</Td>
                                    <Td>
                                        <span className="text-slate-500">{p.family?.family_code}</span> {p.family?.father_name}
                                    </Td>
                                    <Td>{METHOD_LABELS[p.method]}</Td>
                                    <Td className="text-slate-500">{p.reference_no}</Td>
                                    <Td className="text-slate-500">{p.received_by}</Td>
                                    <Td align="right" className={p.voided_at ? 'line-through' : 'font-medium'}>
                                        {pkr(p.amount)}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>
        </>
    );
}
