import { Head, router, useForm } from '@inertiajs/react';
import { Download, FileUp, Upload } from 'lucide-react';
import { Fragment, useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, EmptyState, PageHeader } from '@/components/ui/card';
import { Field, Select } from '@/components/ui/form';
import { Table, Td, Th } from '@/components/ui/table';
import { dateTime } from '@/lib/format';
import { u } from '@/lib/utils';

type ImportType = 'families_students' | 'staff';

interface ImportRow {
    id: number;
    type: ImportType;
    file: string;
    status: 'pending' | 'validating' | 'validated' | 'importing' | 'completed' | 'failed';
    total_rows: number;
    failed_rows: number;
    imported_rows: number;
    errors: { row: number; field: string; message: string }[];
    created_at: string;
}

const TYPE_LABELS: Record<ImportType, string> = { families_students: 'Families & students', staff: 'Staff' };
const STATUS: Record<ImportRow['status'], { label: string; tone: 'slate' | 'amber' | 'emerald' | 'rose' }> = {
    pending: { label: 'Pending', tone: 'slate' },
    validating: { label: 'Checking', tone: 'slate' },
    validated: { label: 'Ready to import', tone: 'amber' },
    importing: { label: 'Importing', tone: 'amber' },
    completed: { label: 'Imported', tone: 'emerald' },
    failed: { label: 'Has errors', tone: 'rose' },
};

export default function DataPage({ columns, imports }: { columns: Record<ImportType, string[]>; imports: ImportRow[] }) {
    const form = useForm<{ type: ImportType; file: File | null }>({ type: 'families_students', file: null });
    const [open, setOpen] = useState<number | null>(imports.find((i) => i.status === 'failed' || i.status === 'validated')?.id ?? null);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(u('data/imports'), { forceFormData: true, onSuccess: () => form.setData('file', null) });
    }

    return (
        <>
            <Head title="Import & export" />
            <PageHeader title="Import & export" description="Bring in an existing register from Excel, or download everything as a backup." />

            <div className="grid gap-4 lg:grid-cols-2">
                <Card>
                    <CardHeader title="Import from Excel" description="Save the sheet as CSV (File → Save As → CSV UTF-8). Files are checked first; nothing is added until you press Import." />
                    <form onSubmit={submit} className="space-y-4 p-4">
                        <Field label="What are you importing?">
                            <Select value={form.data.type} onChange={(e) => form.setData('type', e.target.value as ImportType)}>
                                <option value="families_students">Families & students (with opening dues)</option>
                                <option value="staff">Staff</option>
                            </Select>
                        </Field>
                        <div className="rounded-md bg-slate-50 px-3 py-2 text-[12.5px] text-slate-600">
                            Columns: <span className="font-mono text-[12px]">{columns[form.data.type].join(', ')}</span>
                            <a href={u(`data/templates/${form.data.type}`)} className="ml-2 font-medium text-brand-700 hover:underline">
                                Download template
                            </a>
                            {form.data.type === 'families_students' && (
                                <p className="mt-1">One row per child. Siblings with the same father CNIC or WhatsApp number become one family. Put the family's old unpaid dues in opening_balance on one child.</p>
                            )}
                        </div>
                        <Field label="CSV file" error={form.errors.file}>
                            <label className="flex h-20 cursor-pointer items-center justify-center gap-2 rounded-md border border-dashed border-slate-300 text-[13px] text-slate-600 hover:border-slate-400 hover:bg-slate-50">
                                <FileUp className="size-4" />
                                {form.data.file ? form.data.file.name : 'Choose a .csv file'}
                                <input type="file" accept=".csv,text/csv" className="sr-only" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                            </label>
                        </Field>
                        <Button type="submit" loading={form.processing} disabled={!form.data.file}>
                            <Upload className="size-4" /> Upload and check
                        </Button>
                    </form>
                </Card>

                <Card>
                    <CardHeader title="Export everything" description="A ZIP of CSV files (families, students, challans, receipts, cash book, attendance, results, staff, payroll) that open in Excel." />
                    <div className="p-4">
                        <a href={u('data/export')} className="inline-flex h-9 items-center gap-1.5 rounded-md bg-brand-700 px-3.5 text-sm font-medium text-white shadow-sm hover:bg-brand-800">
                            <Download className="size-4" /> Download full backup
                        </a>
                        <p className="mt-3 text-[12.5px] text-slate-500">The data is yours. Keep a copy every month on a USB drive or Google Drive.</p>
                    </div>
                </Card>
            </div>

            <Card className="mt-4">
                <CardHeader title="Recent imports" />
                {imports.length === 0 ? (
                    <EmptyState title="No imports yet" />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>File</Th>
                                <Th>Type</Th>
                                <Th>Uploaded</Th>
                                <Th align="right">Rows</Th>
                                <Th>Status</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {imports.map((i) => (
                                <Fragment key={i.id}>
                                    <tr className="hover:bg-slate-50">
                                        <Td className="font-medium text-slate-900">{i.file}</Td>
                                        <Td>{TYPE_LABELS[i.type]}</Td>
                                        <Td className="whitespace-nowrap">{dateTime(i.created_at)}</Td>
                                        <Td align="right">
                                            {i.total_rows}
                                            {i.failed_rows > 0 && <span className="text-rose-600"> ({i.failed_rows} with errors)</span>}
                                        </Td>
                                        <Td>
                                            <Badge tone={STATUS[i.status].tone}>{STATUS[i.status].label}</Badge>
                                        </Td>
                                        <Td align="right" className="space-x-3 whitespace-nowrap">
                                            {i.errors.length > 0 && (
                                                <button className="text-[13px] font-medium text-brand-700 hover:underline" onClick={() => setOpen(open === i.id ? null : i.id)}>
                                                    {open === i.id ? 'Hide' : 'Show'} errors
                                                </button>
                                            )}
                                            {i.status === 'validated' && (
                                                <Button size="sm" onClick={() => confirm(`Import ${i.total_rows} rows now?`) && router.post(u(`data/imports/${i.id}/run`))}>
                                                    Import
                                                </Button>
                                            )}
                                        </Td>
                                    </tr>
                                    {open === i.id && i.errors.length > 0 && (
                                        <tr>
                                            <td colSpan={6} className="bg-rose-50/50 px-4 py-2">
                                                <ul className="max-h-64 space-y-0.5 overflow-auto text-[12.5px] text-rose-800">
                                                    {i.errors.map((e, n) => (
                                                        <li key={n}>
                                                            {e.row > 0 && <strong>Row {e.row}</strong>} {e.field !== 'file' && e.field !== 'import' && <span className="text-rose-600">({e.field})</span>} {e.message}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </td>
                                        </tr>
                                    )}
                                </Fragment>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>
        </>
    );
}
