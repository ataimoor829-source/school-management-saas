import { Head, Link } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/form';
import { Pagination } from '@/components/ui/pagination';
import { Table, Td, Th } from '@/components/ui/table';
import { date } from '@/lib/format';
import { useFilters } from '@/lib/use-filters';
import { u } from '@/lib/utils';
import type { ClassOption, Paginated, Student } from '@/types';

interface Props {
    students: Paginated<Student>;
    filters: { search?: string; class_id?: number | string; section_id?: number | string; status: string };
    classes: ClassOption[];
}

export default function StudentsIndex({ students, filters: initial, classes }: Props) {
    const [filters, setFilter] = useFilters({
        search: initial.search ?? '',
        class_id: String(initial.class_id ?? ''),
        section_id: String(initial.section_id ?? ''),
        status: initial.status,
    });
    const sections = classes.find((c) => String(c.id) === filters.class_id)?.sections ?? [];

    return (
        <>
            <Head title="Students" />
            <PageHeader title="Students" description="To admit a new student, open the family first (or create one), then add the child." />

            <Card>
                <div className="flex flex-wrap gap-2 border-b border-slate-200 p-3">
                    <div className="relative min-w-60 flex-1">
                        <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                        <Input className="pl-9" placeholder="Name, admission no., father or family code" value={filters.search} onChange={(e) => setFilter({ search: e.target.value })} />
                    </div>
                    <Select className="w-40" value={filters.class_id} onChange={(e) => setFilter({ class_id: e.target.value, section_id: '' })}>
                        <option value="">All classes</option>
                        {classes.map((c) => (
                            <option key={c.id} value={c.id}>
                                {c.name}
                            </option>
                        ))}
                    </Select>
                    <Select className="w-32" value={filters.section_id} onChange={(e) => setFilter({ section_id: e.target.value })} disabled={sections.length === 0}>
                        <option value="">All sections</option>
                        {sections.map((s) => (
                            <option key={s.id} value={s.id}>
                                {s.name}
                            </option>
                        ))}
                    </Select>
                    <Select className="w-36" value={filters.status} onChange={(e) => setFilter({ status: e.target.value })}>
                        <option value="active">Active</option>
                        <option value="left">Left</option>
                        <option value="graduated">Graduated</option>
                        <option value="struck_off">Struck off</option>
                    </Select>
                </div>

                {students.data.length === 0 ? (
                    <EmptyState title="No students found" />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Adm #</Th>
                                <Th>Name</Th>
                                <Th>Class</Th>
                                <Th>Roll</Th>
                                <Th>Family</Th>
                                <Th>Admitted</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {students.data.map((s) => (
                                <tr key={s.id} className="hover:bg-slate-50">
                                    <Td className="text-slate-500">{s.admission_no}</Td>
                                    <Td className="font-medium text-slate-900">
                                        {s.name}
                                        {s.gender === 'female' && (
                                            <Badge tone="slate" className="ml-2">
                                                F
                                            </Badge>
                                        )}
                                    </Td>
                                    <Td>{[s.class_name, s.section_name].filter(Boolean).join(' ')}</Td>
                                    <Td className="text-slate-500">{s.roll_no}</Td>
                                    <Td>
                                        <Link href={u(`families/${s.family_id}`)} className="hover:underline">
                                            <span className="text-slate-500">{s.family?.family_code}</span> {s.family?.father_name}
                                        </Link>
                                    </Td>
                                    <Td className="whitespace-nowrap">{date(s.admission_date)}</Td>
                                    <Td align="right">
                                        <Link href={u(`students/${s.id}/edit`)} className="text-[13px] font-medium text-brand-700 hover:underline">
                                            Edit
                                        </Link>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
                <Pagination meta={students.meta} />
            </Card>
        </>
    );
}
