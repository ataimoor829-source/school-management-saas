import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Banknote, Printer, XCircle } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { openCollectFee } from '@/components/collect-fee-modal';
import { Badge, ChallanStatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, PageHeader } from '@/components/ui/card';
import { Field, Textarea } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { Table, Td, Th } from '@/components/ui/table';
import { WhatsAppButtons } from '@/components/whatsapp-buttons';
import { CHALLAN_TYPE_LABELS, METHOD_LABELS, date, dateTime, month, pkr } from '@/lib/format';
import { u } from '@/lib/utils';
import type { Challan, ChallanItem, SharedProps } from '@/types';

export default function ChallanShow({ challan, reminder }: { challan: Challan; reminder: { en: string; ur: string } | null }) {
    const { auth } = usePage<SharedProps>().props;
    const [cancelOpen, setCancelOpen] = useState(false);
    const cancelForm = useForm({ reason: '' });
    const open = ['unpaid', 'partial', 'overdue'].includes(challan.status);

    // Group lines by child; family-level lines (arrears, late fee) last.
    const groups = new Map<string, ChallanItem[]>();
    (challan.items ?? []).forEach((item) => {
        const key = item.student_name ?? '';
        groups.set(key, [...(groups.get(key) ?? []), item]);
    });
    const ordered = [...groups.entries()].sort(([a], [b]) => (a === '' ? 1 : b === '' ? -1 : 0));

    function cancel(e: FormEvent) {
        e.preventDefault();
        cancelForm.post(u(`fees/challans/${challan.id}/cancel`), { onSuccess: () => setCancelOpen(false) });
    }

    return (
        <>
            <Head title={challan.challan_no} />
            <PageHeader
                back={
                    <Link href={u(`families/${challan.family?.id}`)} className="text-slate-500 hover:text-slate-900">
                        ← {challan.family?.family_code} · {challan.family?.father_name}
                    </Link>
                }
                title={
                    <span className="flex items-center gap-2">
                        {challan.challan_no} <ChallanStatusBadge status={challan.status} />
                    </span>
                }
                description={`${challan.billing_month ? month(challan.billing_month, true) : CHALLAN_TYPE_LABELS[challan.type]} · issued ${date(challan.issue_date)} · due ${date(challan.due_date)}`}
                actions={
                    <>
                        {auth.can.cancel_challans && open && challan.paid_amount === 0 && (
                            <Button variant="ghost" onClick={() => setCancelOpen(true)}>
                                <XCircle className="size-4" /> Cancel
                            </Button>
                        )}
                        <a href={u(`fees/print/challans/${challan.id}?autoprint=1`)} target="_blank" rel="noopener" className="inline-flex h-9 items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3.5 text-sm font-medium text-slate-700 shadow-sm hover:bg-slate-50">
                            <Printer className="size-4" /> Print challan
                        </a>
                        {open && (
                            <Button onClick={() => openCollectFee(challan.family?.id)}>
                                <Banknote className="size-4" /> Collect fee
                            </Button>
                        )}
                    </>
                }
            />

            {challan.status === 'carried_forward' && challan.carried_forward_to && (
                <div className="mb-4 rounded-md border border-sky-200 bg-sky-50 px-3 py-2 text-[13px] text-sky-800">
                    The unpaid {pkr(challan.carried_forward_amount)} was moved to{' '}
                    <Link href={u(`fees/challans/${challan.carried_forward_to.id}`)} className="font-medium underline">
                        {challan.carried_forward_to.challan_no}
                    </Link>
                    . Collect payment against that challan.
                </div>
            )}
            {challan.status === 'cancelled' && (
                <div className="mb-4 rounded-md border border-slate-200 bg-slate-100 px-3 py-2 text-[13px] text-slate-700">
                    Cancelled {dateTime(challan.cancelled_at)}: {challan.cancel_reason}
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Fee details" />
                    <Table>
                        <thead>
                            <tr>
                                <Th>Particulars</Th>
                                <Th align="right">PKR</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {ordered.map(([student, items]) => (
                                <FeeGroup key={student} student={student} items={items} />
                            ))}
                        </tbody>
                        <tfoot className="text-[13px]">
                            <Row label="Current charges" value={challan.current_charges} />
                            {challan.discount_amount > 0 && <Row label="Discounts" value={-challan.discount_amount} />}
                            {challan.arrears_amount !== 0 && <Row label="Arrears" value={challan.arrears_amount} />}
                            {challan.late_fee_amount > 0 && <Row label="Late fee" value={challan.late_fee_amount} />}
                            <Row label="Total" value={challan.total_amount} strong />
                            {challan.paid_amount > 0 && <Row label="Paid" value={-challan.paid_amount} />}
                            {open && <Row label="Balance due" value={challan.balance} strong tone="text-rose-700" />}
                        </tfoot>
                    </Table>
                </Card>

                <div className="space-y-4">
                    {reminder && (
                        <Card>
                            <CardHeader title="Send reminder" description={`${pkr(challan.balance)} due ${date(challan.due_date)}`} />
                            <div className="p-4">
                                <WhatsAppButtons links={reminder} />
                            </div>
                        </Card>
                    )}

                    <Card>
                        <CardHeader title="Payments" />
                        {(challan.payments ?? []).length === 0 ? (
                            <p className="px-4 py-5 text-center text-[13px] text-slate-500">No payments against this challan.</p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {challan.payments!.map((p) => (
                                    <li key={p.id} className="flex items-center justify-between px-4 py-2 text-[13px]">
                                        <span>
                                            <Link href={u(`fees/payments/${p.id}`)} className={p.voided ? 'text-slate-400 line-through' : 'font-medium text-slate-900 hover:underline'}>
                                                {p.receipt_no}
                                            </Link>
                                            <span className="block text-[12px] text-slate-500">
                                                {date(p.paid_on)} · {METHOD_LABELS[p.method]}
                                            </span>
                                        </span>
                                        <span className="tabular font-medium">{pkr(p.amount)}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {(challan.carried_from ?? []).length > 0 && (
                        <Card>
                            <CardHeader title="Arrears brought from" />
                            <ul className="divide-y divide-slate-100">
                                {challan.carried_from!.map((c) => (
                                    <li key={c.id} className="flex items-center justify-between px-4 py-2 text-[13px]">
                                        <Link href={u(`fees/challans/${c.id}`)} className="font-medium hover:underline">
                                            {c.challan_no}
                                        </Link>
                                        <span className="tabular">{pkr(c.amount)}</span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                    <p className="px-1 text-[12px] text-slate-500">Printed {challan.print_count} time(s).</p>
                </div>
            </div>

            <Modal
                open={cancelOpen}
                onClose={() => setCancelOpen(false)}
                size="sm"
                title={`Cancel ${challan.challan_no}?`}
                description="Any arrears it carried are restored to the previous challans. This is recorded in the audit log."
                footer={
                    <>
                        <Button variant="ghost" onClick={() => setCancelOpen(false)}>
                            Keep
                        </Button>
                        <Button variant="danger" type="submit" form="cancel-challan" loading={cancelForm.processing}>
                            Cancel challan
                        </Button>
                    </>
                }
            >
                <form id="cancel-challan" onSubmit={cancel} className="p-4">
                    <Field label="Reason" htmlFor="reason" error={cancelForm.errors.reason} required>
                        <Textarea id="reason" autoFocus value={cancelForm.data.reason} onChange={(e) => cancelForm.setData('reason', e.target.value)} />
                    </Field>
                </form>
            </Modal>
        </>
    );
}

function FeeGroup({ student, items }: { student: string; items: ChallanItem[] }) {
    return (
        <>
            {student && (
                <tr>
                    <Td className="bg-slate-50/60 pt-3 text-[12.5px] font-semibold text-slate-900" colSpan={2}>
                        {student}
                    </Td>
                </tr>
            )}
            {items.map((i) => (
                <tr key={i.id}>
                    <Td className={i.line_type === 'discount' ? 'pl-6 text-slate-500 italic' : 'pl-6'}>
                        {i.description}
                        {i.line_type === 'arrears' && (
                            <Badge tone="sky" className="ml-2">
                                Arrears
                            </Badge>
                        )}
                        {i.line_type === 'late_fee' && (
                            <Badge tone="rose" className="ml-2">
                                Late fee
                            </Badge>
                        )}
                    </Td>
                    <Td align="right" className={i.amount < 0 ? 'text-slate-500' : undefined}>
                        {i.amount.toLocaleString('en-PK')}
                    </Td>
                </tr>
            ))}
        </>
    );
}

function Row({ label, value, strong, tone }: { label: string; value: number; strong?: boolean; tone?: string }) {
    return (
        <tr className={strong ? 'font-semibold text-slate-900' : 'text-slate-600'}>
            <Td className="text-right">{label}</Td>
            <Td align="right" className={tone}>
                {pkr(value)}
            </Td>
        </tr>
    );
}
