import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, PageHeader } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Field, Input, Select } from '@/components/ui/form';
import { phoneDisplay } from '@/lib/format';
import { u } from '@/lib/utils';
import type { SharedProps } from '@/types';
import type { StaffMember } from './index';

export default function StaffForm({ member }: { member: StaffMember | null }) {
    const { auth } = usePage<SharedProps>().props;
    const form = useForm({
        name: member?.name ?? '',
        name_ur: member?.name_ur ?? '',
        employee_code: member?.employee_code ?? '',
        father_or_husband_name: member?.father_or_husband_name ?? '',
        cnic: member?.cnic ?? '',
        gender: member?.gender ?? 'female',
        phone: phoneDisplay(member?.phone),
        designation: member?.designation ?? 'Teacher',
        staff_type: member?.staff_type ?? 'teaching',
        qualification: member?.qualification ?? '',
        joining_date: member?.joining_date ?? '',
        base_salary: member?.base_salary ?? '',
        bank_account_number: member?.bank_account_number ?? '',
        address: member?.address ?? '',
        is_active: member?.is_active ?? true,
    });
    const e = form.errors;

    function submit(ev: FormEvent) {
        ev.preventDefault();
        if (member) form.put(u(`staff/${member.id}`));
        else form.post(u('staff'));
    }

    return (
        <>
            <Head title={member ? `Edit ${member.name}` : 'Add staff'} />
            <PageHeader
                back={
                    <Link href={u('staff')} className="text-slate-500 hover:text-slate-900">
                        ← Staff
                    </Link>
                }
                title={member ? `Edit ${member.name}` : 'Add staff member'}
            />
            <form onSubmit={submit}>
                <Card className="max-w-3xl">
                    <div className="grid gap-4 p-5 sm:grid-cols-2">
                        <Field label="Name" htmlFor="name" error={e.name} required>
                            <Input id="name" autoFocus value={form.data.name} onChange={(ev) => form.setData('name', ev.target.value)} />
                        </Field>
                        <Field label="Name (Urdu)" htmlFor="name_ur" error={e.name_ur}>
                            <Input id="name_ur" lang="ur" dir="rtl" className="h-10" value={form.data.name_ur} onChange={(ev) => form.setData('name_ur', ev.target.value)} />
                        </Field>
                        <Field label="Employee code" htmlFor="employee_code" error={e.employee_code}>
                            <Input id="employee_code" value={form.data.employee_code} onChange={(ev) => form.setData('employee_code', ev.target.value)} />
                        </Field>
                        <Field label="Father / husband name" htmlFor="fh" error={e.father_or_husband_name}>
                            <Input id="fh" value={form.data.father_or_husband_name} onChange={(ev) => form.setData('father_or_husband_name', ev.target.value)} />
                        </Field>
                        <Field label="Designation" htmlFor="designation" error={e.designation}>
                            <Input id="designation" value={form.data.designation} onChange={(ev) => form.setData('designation', ev.target.value)} />
                        </Field>
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Type" error={e.staff_type}>
                                <Select value={form.data.staff_type} onChange={(ev) => form.setData('staff_type', ev.target.value as StaffMember['staff_type'])}>
                                    <option value="teaching">Teaching</option>
                                    <option value="non_teaching">Support staff</option>
                                </Select>
                            </Field>
                            <Field label="Gender" error={e.gender}>
                                <Select value={form.data.gender ?? ''} onChange={(ev) => form.setData('gender', ev.target.value as 'male' | 'female')}>
                                    <option value="female">Female</option>
                                    <option value="male">Male</option>
                                </Select>
                            </Field>
                        </div>
                        <Field label="Mobile" htmlFor="phone" error={e.phone} hint="0300-1234567">
                            <Input id="phone" inputMode="tel" value={form.data.phone} onChange={(ev) => form.setData('phone', ev.target.value)} />
                        </Field>
                        <Field label="CNIC" htmlFor="cnic" error={e.cnic}>
                            <Input id="cnic" inputMode="numeric" value={form.data.cnic} onChange={(ev) => form.setData('cnic', ev.target.value)} />
                        </Field>
                        <Field label="Qualification" htmlFor="qualification" error={e.qualification}>
                            <Input id="qualification" value={form.data.qualification} onChange={(ev) => form.setData('qualification', ev.target.value)} />
                        </Field>
                        <Field label="Joining date" error={e.joining_date}>
                            <DateInput value={form.data.joining_date} onChange={(v) => form.setData('joining_date', v)} />
                        </Field>
                        {auth.can.manage_payroll && (
                            <>
                                <Field label="Monthly salary (PKR)" htmlFor="base_salary" error={e.base_salary}>
                                    <Input id="base_salary" inputMode="numeric" value={form.data.base_salary} onChange={(ev) => form.setData('base_salary', ev.target.value.replace(/\D/g, ''))} />
                                </Field>
                                <Field label="Bank account" htmlFor="bank" error={e.bank_account_number}>
                                    <Input id="bank" value={form.data.bank_account_number} onChange={(ev) => form.setData('bank_account_number', ev.target.value)} />
                                </Field>
                            </>
                        )}
                        <Field label="Address" htmlFor="address" error={e.address} className="sm:col-span-2">
                            <Input id="address" value={form.data.address} onChange={(ev) => form.setData('address', ev.target.value)} />
                        </Field>
                        {member && (
                            <label className="flex items-center gap-2 text-[13px] text-slate-700 sm:col-span-2">
                                <input type="checkbox" checked={form.data.is_active} onChange={(ev) => form.setData('is_active', ev.target.checked)} />
                                Currently working here (untick when they leave)
                            </label>
                        )}
                    </div>
                    <div className="flex justify-end border-t border-slate-200 bg-slate-50 px-5 py-3">
                        <Button type="submit" loading={form.processing}>
                            {member ? 'Save changes' : 'Add staff member'}
                        </Button>
                    </div>
                </Card>
            </form>
        </>
    );
}
