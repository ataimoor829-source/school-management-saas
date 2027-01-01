import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, PageHeader } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Field, Input, Select, Textarea } from '@/components/ui/form';
import { pkr, todayIso } from '@/lib/format';
import { u } from '@/lib/utils';
import type { ClassOption, Family, Student } from '@/types';

interface Props {
    student: Student | null;
    family: Family | null;
    classes: ClassOption[];
    routes: { id: number; name: string; monthly_fee: number }[];
}

export default function StudentForm({ student, family, classes, routes }: Props) {
    const form = useForm({
        family_id: student?.family_id ?? family?.id ?? '',
        name: student?.name ?? '',
        name_ur: student?.name_ur ?? '',
        gender: student?.gender ?? 'male',
        date_of_birth: student?.date_of_birth ?? '',
        b_form_no: student?.b_form_no ?? '',
        school_class_id: student?.school_class_id ?? '',
        section_id: student?.section_id ?? '',
        roll_no: student?.roll_no ?? '',
        admission_date: student?.admission_date ?? todayIso(),
        status: student?.status ?? 'active',
        left_on: student?.left_on ?? '',
        leaving_reason: student?.leaving_reason ?? '',
        transport_route_id: student?.transport_route_id ?? '',
        tuition_fee_override: student?.tuition_fee_override ?? '',
        blood_group: student?.blood_group ?? '',
        previous_school: student?.previous_school ?? '',
        notes: student?.notes ?? '',
    });

    const sections = classes.find((c) => String(c.id) === String(form.data.school_class_id))?.sections ?? [];
    const e = form.errors;

    function submit(ev: FormEvent) {
        ev.preventDefault();
        if (student) form.put(u(`students/${student.id}`));
        else form.post(u('students'));
    }

    if (!family) {
        return (
            <>
                <Head title="Admit student" />
                <PageHeader title="Admit student" />
                <Card className="max-w-lg p-6 text-[13px] text-slate-600">
                    Every student belongs to a family account. Open the family (or{' '}
                    <Link href={u('families/create')} className="font-medium text-brand-700 hover:underline">
                        create a new one
                    </Link>
                    ) and press <strong>Add child</strong>.
                </Card>
            </>
        );
    }

    return (
        <>
            <Head title={student ? `Edit ${student.name}` : 'Admit student'} />
            <PageHeader
                back={
                    <Link href={u(`families/${family.id}`)} className="text-slate-500 hover:text-slate-900">
                        ← {family.family_code} · {family.father_name}
                    </Link>
                }
                title={student ? `Edit ${student.name}` : 'Admit student'}
                description={student ? `Admission No. ${student.admission_no}` : `New child in the ${family.father_name} family. Admission number is assigned automatically.`}
            />
            <form onSubmit={submit}>
                <Card className="max-w-3xl">
                    <div className="grid gap-4 p-5 sm:grid-cols-2">
                        <Field label="Student name" htmlFor="name" error={e.name} required>
                            <Input id="name" autoFocus value={form.data.name} onChange={(ev) => form.setData('name', ev.target.value)} aria-invalid={!!e.name} />
                        </Field>
                        <Field label="Name (Urdu)" htmlFor="name_ur" error={e.name_ur}>
                            <Input id="name_ur" lang="ur" dir="rtl" className="h-10" value={form.data.name_ur} onChange={(ev) => form.setData('name_ur', ev.target.value)} />
                        </Field>
                        <Field label="Gender" error={e.gender} required>
                            <Select value={form.data.gender} onChange={(ev) => form.setData('gender', ev.target.value as 'male' | 'female')}>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                            </Select>
                        </Field>
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Date of birth" error={e.date_of_birth}>
                                <DateInput value={form.data.date_of_birth} onChange={(v) => form.setData('date_of_birth', v)} />
                            </Field>
                            <Field label="B-Form no." htmlFor="b_form_no" error={e.b_form_no}>
                                <Input id="b_form_no" inputMode="numeric" value={form.data.b_form_no} onChange={(ev) => form.setData('b_form_no', ev.target.value)} />
                            </Field>
                        </div>
                        <div className="grid grid-cols-3 gap-3 sm:col-span-2">
                            <Field label="Class" error={e.school_class_id} required>
                                <Select value={form.data.school_class_id} onChange={(ev) => form.setData((d) => ({ ...d, school_class_id: ev.target.value, section_id: '' }))} aria-invalid={!!e.school_class_id}>
                                    <option value="">Choose…</option>
                                    {classes.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field label="Section" error={e.section_id}>
                                <Select value={form.data.section_id} onChange={(ev) => form.setData('section_id', ev.target.value)} disabled={sections.length === 0}>
                                    <option value="">—</option>
                                    {sections.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field label="Roll no." htmlFor="roll_no" error={e.roll_no}>
                                <Input id="roll_no" value={form.data.roll_no} onChange={(ev) => form.setData('roll_no', ev.target.value)} />
                            </Field>
                        </div>
                        <Field label="Admission date" error={e.admission_date} required hint="Admission fee is charged on the challan for this month.">
                            <DateInput value={form.data.admission_date} onChange={(v) => form.setData('admission_date', v)} />
                        </Field>
                        <Field label="Transport route" error={e.transport_route_id}>
                            <Select value={form.data.transport_route_id} onChange={(ev) => form.setData('transport_route_id', ev.target.value)}>
                                <option value="">No school van</option>
                                {routes.map((r) => (
                                    <option key={r.id} value={r.id}>
                                        {r.name} · {pkr(r.monthly_fee)}/month
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field label="Special tuition fee (PKR)" htmlFor="tuition_fee_override" error={e.tuition_fee_override} hint="Leave blank to use the class fee. Use for staff children or agreed rates.">
                            <Input
                                id="tuition_fee_override"
                                inputMode="numeric"
                                value={form.data.tuition_fee_override}
                                onChange={(ev) => form.setData('tuition_fee_override', ev.target.value.replace(/\D/g, ''))}
                            />
                        </Field>
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Blood group" htmlFor="blood_group" error={e.blood_group}>
                                <Input id="blood_group" value={form.data.blood_group} onChange={(ev) => form.setData('blood_group', ev.target.value)} />
                            </Field>
                            <Field label="Previous school" htmlFor="previous_school" error={e.previous_school}>
                                <Input id="previous_school" value={form.data.previous_school} onChange={(ev) => form.setData('previous_school', ev.target.value)} />
                            </Field>
                        </div>

                        {student && (
                            <div className="grid gap-3 rounded-md border border-slate-200 bg-slate-50 p-3 sm:col-span-2 sm:grid-cols-3">
                                <Field label="Status" error={e.status}>
                                    <Select value={form.data.status} onChange={(ev) => form.setData('status', ev.target.value as Student['status'])}>
                                        <option value="active">Active</option>
                                        <option value="left">Left</option>
                                        <option value="graduated">Graduated</option>
                                        <option value="struck_off">Struck off</option>
                                    </Select>
                                </Field>
                                {form.data.status !== 'active' && (
                                    <>
                                        <Field label="Leaving date" error={e.left_on} required>
                                            <DateInput value={form.data.left_on} onChange={(v) => form.setData('left_on', v)} />
                                        </Field>
                                        <Field label="Reason" htmlFor="leaving_reason" error={e.leaving_reason}>
                                            <Input id="leaving_reason" value={form.data.leaving_reason} onChange={(ev) => form.setData('leaving_reason', ev.target.value)} />
                                        </Field>
                                    </>
                                )}
                            </div>
                        )}

                        <Field label="Notes" htmlFor="notes" error={e.notes} className="sm:col-span-2">
                            <Textarea id="notes" value={form.data.notes} onChange={(ev) => form.setData('notes', ev.target.value)} />
                        </Field>
                        {e.family_id && <p className="text-[12px] text-rose-600 sm:col-span-2">{e.family_id}</p>}
                    </div>
                    <div className="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3">
                        <Button type="submit" loading={form.processing}>
                            {student ? 'Save changes' : 'Admit student'}
                        </Button>
                    </div>
                </Card>
            </form>
        </>
    );
}
