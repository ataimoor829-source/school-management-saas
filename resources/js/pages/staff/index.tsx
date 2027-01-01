import { Head, Link, router, usePage } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { ButtonLink } from '@/components/ui/button';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { Table, Td, Th } from '@/components/ui/table';
import { date, pkr } from '@/lib/format';
import { cn, u } from '@/lib/utils';
import type { SharedProps } from '@/types';

export interface StaffMember {
    id: number;
    employee_code: string | null;
    name: string;
    name_ur: string | null;
    father_or_husband_name: string | null;
    cnic: string | null;
    gender: 'male' | 'female' | null;
    phone: string | null;
    phone_display: string;
    designation: string | null;
    staff_type: 'teaching' | 'non_teaching';
    qualification: string | null;
    joining_date: string | null;
    address: string | null;
    is_active: boolean;
    base_salary: number | null;
    bank_account_number: string | null;
    sections_count?: number;
}

export default function StaffIndex({ staff, show_inactive }: { staff: StaffMember[]; show_inactive: boolean }) {
    const { auth } = usePage<SharedProps>().props;

    return (
        <>
            <Head title="Staff" />
            <PageHeader
                title="Staff"
                description={`${staff.length} ${show_inactive ? 'former' : 'current'} staff members`}
                actions={
                    <ButtonLink href={u('staff/create')} variant="primary">
                        <Plus className="size-4" /> Add staff
                    </ButtonLink>
                }
            />
            <div className="mb-3 flex gap-2">
                {[false, true].map((inactive) => (
                    <button
                        key={String(inactive)}
                        onClick={() => router.get(u('staff'), inactive ? { inactive: 1 } : {})}
                        className={cn('h-8 rounded-md border px-3 text-[13px] font-medium', show_inactive === inactive ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-700')}
                    >
                        {inactive ? 'Former staff' : 'Current staff'}
                    </button>
                ))}
            </div>
            <Card>
                {staff.length === 0 ? (
                    <EmptyState title="No staff here" />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Code</Th>
                                <Th>Name</Th>
                                <Th>Designation</Th>
                                <Th>Mobile</Th>
                                <Th>Joined</Th>
                                <Th align="center">Class teacher of</Th>
                                {auth.can.manage_payroll && <Th align="right">Salary</Th>}
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {staff.map((s) => (
                                <tr key={s.id} className="hover:bg-slate-50">
                                    <Td className="text-slate-500">{s.employee_code}</Td>
                                    <Td className="font-medium text-slate-900">
                                        {s.name}
                                        {s.staff_type === 'non_teaching' && (
                                            <Badge className="ml-2" tone="slate">
                                                Support
                                            </Badge>
                                        )}
                                    </Td>
                                    <Td>{s.designation}</Td>
                                    <Td className="tabular whitespace-nowrap">{s.phone_display}</Td>
                                    <Td className="whitespace-nowrap">{date(s.joining_date)}</Td>
                                    <Td align="center">{s.sections_count || '—'}</Td>
                                    {auth.can.manage_payroll && <Td align="right">{pkr(s.base_salary)}</Td>}
                                    <Td align="right">
                                        <Link href={u(`staff/${s.id}/edit`)} className="text-[13px] font-medium text-brand-700 hover:underline">
                                            Edit
                                        </Link>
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
