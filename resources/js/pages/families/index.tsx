import { Head, Link } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
import { ButtonLink } from '@/components/ui/button';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/form';
import { Pagination } from '@/components/ui/pagination';
import { Table, Td, Th } from '@/components/ui/table';
import { pkr } from '@/lib/format';
import { useFilters } from '@/lib/use-filters';
import { u } from '@/lib/utils';
import type { Family, Paginated } from '@/types';

interface Props {
    families: Paginated<Family>;
    filters: { search?: string; balance?: string; area?: string };
    areas: string[];
}

export default function FamiliesIndex({ families, filters: initial, areas }: Props) {
    const [filters, setFilter] = useFilters({ search: initial.search ?? '', balance: initial.balance ?? '', area: initial.area ?? '' });

    return (
        <>
            <Head title="Families" />
            <PageHeader
                title="Families"
                description="Siblings are grouped under one family account and billed on one challan."
                actions={
                    <ButtonLink href={u('families/create')} variant="primary">
                        <Plus className="size-4" /> New family
                    </ButtonLink>
                }
            />

            <Card>
                <div className="flex flex-wrap gap-2 border-b border-slate-200 p-3">
                    <div className="relative min-w-60 flex-1">
                        <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                        <Input
                            className="pl-9"
                            placeholder="Family code, father, child, phone or CNIC"
                            value={filters.search}
                            onChange={(e) => setFilter({ search: e.target.value })}
                        />
                    </div>
                    <Select className="w-44" value={filters.balance} onChange={(e) => setFilter({ balance: e.target.value })}>
                        <option value="">All balances</option>
                        <option value="due">Has dues</option>
                        <option value="overdue">Overdue</option>
                        <option value="clear">Fully paid</option>
                    </Select>
                    <Select className="w-44" value={filters.area} onChange={(e) => setFilter({ area: e.target.value })}>
                        <option value="">All areas</option>
                        {areas.map((a) => (
                            <option key={a}>{a}</option>
                        ))}
                    </Select>
                </div>

                {families.data.length === 0 ? (
                    <EmptyState title="No families found" description="Try another search, or add a new family." />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Code</Th>
                                <Th>Father / guardian</Th>
                                <Th>Mobile</Th>
                                <Th>Area</Th>
                                <Th align="center">Children</Th>
                                <Th align="right">Balance</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {families.data.map((f) => (
                                <tr key={f.id} className="hover:bg-slate-50">
                                    <Td className="font-medium text-slate-500">{f.family_code}</Td>
                                    <Td>
                                        <Link href={u(`families/${f.id}`)} className="font-medium text-slate-900 hover:underline">
                                            {f.father_name}
                                        </Link>
                                        {!f.is_active && <span className="ml-2 text-[12px] text-slate-400">(inactive)</span>}
                                    </Td>
                                    <Td className="tabular whitespace-nowrap">{f.phone_display}</Td>
                                    <Td className="text-slate-500">{f.area}</Td>
                                    <Td align="center">{f.active_students_count}</Td>
                                    <Td align="right">
                                        {(f.outstanding ?? 0) > 0 ? (
                                            <span className="font-semibold text-rose-700">{pkr(f.outstanding)}</span>
                                        ) : (f.advance ?? 0) > 0 ? (
                                            <span className="text-sky-700">Advance {pkr(f.advance)}</span>
                                        ) : (
                                            <span className="text-emerald-700">Clear</span>
                                        )}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
                <Pagination meta={families.meta} />
            </Card>
        </>
    );
}
