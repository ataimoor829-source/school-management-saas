import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Card, PageHeader } from '@/components/ui/card';
import { Field, Input, Select, Textarea } from '@/components/ui/form';
import { phoneDisplay } from '@/lib/format';
import { u } from '@/lib/utils';
import type { Family } from '@/types';


export default function FamilyForm({ family }: { family: Family | null }) {
    const form = useForm({
        father_name: family?.father_name ?? '',
        father_name_ur: family?.father_name_ur ?? '',
        father_cnic: family?.father_cnic_display ?? '',
        father_occupation: family?.father_occupation ?? '',
        mother_name: family?.mother_name ?? '',
        guardian_name: family?.guardian_name ?? '',
        guardian_relation: family?.guardian_relation ?? '',
        primary_whatsapp_number: phoneDisplay(family?.primary_whatsapp_number),
        secondary_phone: phoneDisplay(family?.secondary_phone),
        address: family?.address ?? '',
        area: family?.area ?? '',
        preferred_language: family?.preferred_language ?? 'en',
        notes: family?.notes ?? '',
        is_active: family?.is_active ?? true,
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        if (family) form.put(u(`families/${family.id}`));
        else form.post(u('families'));
    }

    const e = form.errors;

    return (
        <>
            <Head title={family ? `Edit ${family.family_code}` : 'New family'} />
            <PageHeader
                back={
                    <Link href={family ? u(`families/${family.id}`) : u('families')} className="text-slate-500 hover:text-slate-900">
                        ← Back
                    </Link>
                }
                title={family ? `Edit family ${family.family_code}` : 'New family'}
                description="One family account for all siblings. Fee reminders and receipts go to the WhatsApp number."
            />
            <form onSubmit={submit}>
                <Card className="max-w-3xl">
                    <div className="grid gap-4 p-5 sm:grid-cols-2">
                        <Field label="Father's name" htmlFor="father_name" error={e.father_name} required>
                            <Input id="father_name" autoFocus value={form.data.father_name} onChange={(ev) => form.setData('father_name', ev.target.value)} aria-invalid={!!e.father_name} />
                        </Field>
                        <Field label="Father's name (Urdu)" htmlFor="father_name_ur" error={e.father_name_ur}>
                            <Input id="father_name_ur" lang="ur" dir="rtl" className="h-10" value={form.data.father_name_ur} onChange={(ev) => form.setData('father_name_ur', ev.target.value)} />
                        </Field>
                        <Field label="WhatsApp number" htmlFor="phone" error={e.primary_whatsapp_number} required hint="e.g. 0300-1234567">
                            <Input
                                id="phone"
                                inputMode="tel"
                                value={form.data.primary_whatsapp_number}
                                onChange={(ev) => form.setData('primary_whatsapp_number', ev.target.value)}
                                aria-invalid={!!e.primary_whatsapp_number}
                            />
                        </Field>
                        <Field label="Other phone" htmlFor="secondary_phone" error={e.secondary_phone}>
                            <Input id="secondary_phone" inputMode="tel" value={form.data.secondary_phone} onChange={(ev) => form.setData('secondary_phone', ev.target.value)} />
                        </Field>
                        <Field label="Father's CNIC" htmlFor="father_cnic" error={e.father_cnic} hint="35202-1234567-1">
                            <Input id="father_cnic" inputMode="numeric" value={form.data.father_cnic} onChange={(ev) => form.setData('father_cnic', ev.target.value)} aria-invalid={!!e.father_cnic} />
                        </Field>
                        <Field label="Occupation" htmlFor="father_occupation" error={e.father_occupation}>
                            <Input id="father_occupation" value={form.data.father_occupation} onChange={(ev) => form.setData('father_occupation', ev.target.value)} />
                        </Field>
                        <Field label="Mother's name" htmlFor="mother_name" error={e.mother_name}>
                            <Input id="mother_name" value={form.data.mother_name} onChange={(ev) => form.setData('mother_name', ev.target.value)} />
                        </Field>
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Guardian (if not father)" htmlFor="guardian_name" error={e.guardian_name}>
                                <Input id="guardian_name" value={form.data.guardian_name} onChange={(ev) => form.setData('guardian_name', ev.target.value)} />
                            </Field>
                            <Field label="Relation" htmlFor="guardian_relation" error={e.guardian_relation}>
                                <Input id="guardian_relation" placeholder="Uncle, grandfather…" value={form.data.guardian_relation} onChange={(ev) => form.setData('guardian_relation', ev.target.value)} />
                            </Field>
                        </div>
                        <Field label="Address" htmlFor="address" error={e.address} className="sm:col-span-2">
                            <Input id="address" value={form.data.address} onChange={(ev) => form.setData('address', ev.target.value)} />
                        </Field>
                        <Field label="Area" htmlFor="area" error={e.area} hint="e.g. Johar Town, Township">
                            <Input id="area" value={form.data.area} onChange={(ev) => form.setData('area', ev.target.value)} />
                        </Field>
                        <Field label="WhatsApp message language" htmlFor="preferred_language" error={e.preferred_language}>
                            <Select id="preferred_language" value={form.data.preferred_language} onChange={(ev) => form.setData('preferred_language', ev.target.value as 'en' | 'ur')}>
                                <option value="en">English</option>
                                <option value="ur">Urdu (اردو)</option>
                            </Select>
                        </Field>
                        <Field label="Notes" htmlFor="notes" error={e.notes} className="sm:col-span-2">
                            <Textarea id="notes" value={form.data.notes} onChange={(ev) => form.setData('notes', ev.target.value)} />
                        </Field>
                        {family && (
                            <label className="flex items-center gap-2 text-[13px] text-slate-700 sm:col-span-2">
                                <input type="checkbox" checked={form.data.is_active} onChange={(ev) => form.setData('is_active', ev.target.checked)} />
                                Family is active (untick when all children have left)
                            </label>
                        )}
                    </div>
                    <div className="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-5 py-3">
                        <Button type="submit" loading={form.processing}>
                            {family ? 'Save changes' : 'Create family'}
                        </Button>
                    </div>
                </Card>
            </form>
        </>
    );
}
