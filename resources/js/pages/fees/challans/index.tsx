import { Head, Link } from '@inertiajs/react';
import { FileStack, Search } from 'lucide-react';
import { ChallanStatusBadge } from '@/components/ui/badge';
import { ButtonLink } from '@/components/ui/button';
import { Card, EmptyState, PageHeader, Stat } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/form';
import { Pagination } from '@/components/ui/pagination';
import { Table, Td, Th } from '@/components/ui/table';
import { CHALLAN_TYPE_LABELS, STATUS_LABELS, date, month, pkr } from '@/lib/format';
import { useFilters } from '@/lib/use-filters';
import { u } from '@/lib/utils';
import type { Challan, ChallanStatus, Paginated } from '@/types';

interface Props {
    challans: Paginated<Challan>;
    summary: { count: number; total: number; paid: number; balance: number };
    filters: { month?: string; status?: string; class_id?: string | number; search?: string };
    classes: { id: number; name: string }[];
}

export default function ChallansIndex({ challans, summary, filters: initial, classes }: Props) {
    const [filters, setFilter] = useFilters({
        month: initial.month ?? '',
        status: initial.status ?? '',
        class_id: String(initial.class_id ?? ''),
        search: initial.search ?? '',
    });

    return (
        <>
            <Head title="Challans" />
            <PageHeader
                title="Challans"
                description="Fee vouchers. Unpaid challans are rolled into the next month's challan as arrears."
                actions={
                    <ButtonLink href={u('fees/generate')} variant="primary">
                        <FileStack className="size-4" /> Generate challans
                    </ButtonLink>
                }
            />

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Challans" value={summary.count} />
                <Stat label="Billed" value={pkr(summary.total)} />
                <Stat label="Received" value={pkr(summary.paid)} tone="good" />
                <Stat label="Balance" value={pkr(summary.balance)} tone={summary.balance > 0 ? 'bad' : 'good'} />
            </div>

            <Card>
                <div className="flex flex-wrap gap-2 border-b border-slate-200 p-3">
                    <div className="relative min-w-56 flex-1">
                        <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                        <Input className="pl-9" placeholder="Challan no., family code, father name, phone" value={filters.search} onChange={(e) => setFilter({ search: e.target.value })} />
                    </div>
                    <Input type="month" className="w-40" value={filters.month} onChange={(e) => setFilter({ month: e.target.value })} aria-label="Fee month" />
                    <Select className="w-40" value={filters.status} onChange={(e) => setFilter({ status: e.target.value })}>
                        <option value="">All statuses</option>
                        <option value="open">Open (not paid)</option>
                        {(Object.keys(STATUS_LABELS) as ChallanStatus[]).map((s) => (
                            <option key={s} value={s}>
                                {STATUS_LABELS[s]}
                            </option>
                        ))}
                    </Select>
                    <Select className="w-36" value={filters.class_id} onChange={(e) => setFilter({ class_id: e.target.value })}>
                        <option value="">All classes</option>
                        {classes.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </Select>
                </div>

                {challans.data.length === 0 ? (
                    <EmptyState title="No challans match" />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Challan</Th>
                                <Th>Family</Th>
                                <Th>Month</Th>
                                <Th>Due</Th>
                                <Th align="right">Total</Th>
                                <Th align="right">Paid</Th>
                                <Th align="right">Balance</Th>
                                <Th>Status</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {challans.data.map((c) => (
                                <tr key={c.id} className="hover:bg-slate-50">
                                    <Td>
                                        <Link href={u(`fees/challans/${c.id}`)} className="font-medium text-slate-900 hover:underline">
                                            {c.challan_no}
                                        </Link>
                                    </Td>
                                    <Td>
                                        <Link href={u(`families/${c.family?.id}`)} className="hover:underline">
                                            <span className="text-slate-500">{c.family?.family_code}</span> {c.family?.father_name}
                                        </Link>
                                    </Td>
                                    <Td>{c.billing_month ? month(c.billing_month) : CHALLAN_TYPE_LABELS[c.type]}</Td>
                                    <Td className="whitespace-nowrap">{date(c.due_date)}</Td>
                                    <Td align="right">{pkr(c.total_amount)}</Td>
                                    <Td align="right" className="text-slate-500">
                                        {c.paid_amount ? pkr(c.paid_amount) : '—'}
                                    </Td>
                                    <Td align="right" className="font-medium">
                                        {['carried_forward', 'cancelled'].includes(c.status) ? '—' : pkr(c.balance)}
                                    </Td>
                                    <Td>
                                        <ChallanStatusBadge status={c.status} />
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
                <Pagination meta={challans.meta} />
            </Card>
        </>
    );
}
