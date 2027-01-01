import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CheckCircle2, Printer, Undo2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, PageHeader } from '@/components/ui/card';
import { Field, Textarea } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { WhatsAppButtons } from '@/components/whatsapp-buttons';
import { METHOD_LABELS, date, dateTime, month, pkr } from '@/lib/format';
import { u } from '@/lib/utils';
import type { Payment, SharedProps } from '@/types';

interface Props {
    payment: Payment;
    balance: { outstanding: number; advance: number };
    whatsapp: { en: string; ur: string; preferred: 'en' | 'ur' } | null;
}

export default function PaymentShow({ payment, balance, whatsapp }: Props) {
    const { auth } = usePage<SharedProps>().props;
    const [voidOpen, setVoidOpen] = useState(false);
    const voidForm = useForm({ reason: '' });
    const [width, setWidth] = useState<58 | 80>(() => (Number(localStorage.getItem('receipt-width')) === 58 ? 58 : 80));

    function printReceipt() {
        localStorage.setItem('receipt-width', String(width));
        window.open(u(`fees/print/receipts/${payment.id}?width=${width}&autoprint=1`), '_blank', 'noopener');
    }

    function submitVoid(e: FormEvent) {
        e.preventDefault();
        voidForm.post(u(`fees/payments/${payment.id}/void`), { onSuccess: () => setVoidOpen(false) });
    }

    const rows: [string, string | null | undefined][] = [
        ['Date', dateTime(payment.received_at)],
        ['Method', METHOD_LABELS[payment.method]],
        ['Reference', payment.reference_no],
        ['Paid by', payment.payer_name],
        ['Received by', payment.received_by],
    ];

    return (
        <>
            <Head title={payment.receipt_no} />
            <PageHeader
                back={
                    <Link href={u(`families/${payment.family?.id}`)} className="text-slate-500 hover:text-slate-900">
                        ← {payment.family?.family_code} · {payment.family?.father_name}
                    </Link>
                }
                title={
                    <span className="flex items-center gap-2">
                        Receipt {payment.receipt_no} {payment.voided_at && <Badge tone="rose">Void</Badge>}
                    </span>
                }
                actions={
                    auth.can.void_payments &&
                    !payment.voided_at && (
                        <Button variant="ghost" onClick={() => setVoidOpen(true)}>
                            <Undo2 className="size-4" /> Void receipt
                        </Button>
                    )
                }
            />

            {payment.voided_at && (
                <div className="mb-4 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-800">
                    Voided {dateTime(payment.voided_at)}: {payment.void_reason}
                </div>
            )}

            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 p-5">
                        <div>
                            <p className="text-[12px] font-medium tracking-wide text-slate-500 uppercase">Amount received</p>
                            <p className={`tabular text-3xl font-semibold ${payment.voided_at ? 'text-slate-400 line-through' : 'text-slate-900'}`}>{pkr(payment.amount)}</p>
                        </div>
                        {!payment.voided_at && (
                            <div className="text-right">
                                <p className="text-[12px] font-medium tracking-wide text-slate-500 uppercase">Family balance now</p>
                                <p className={`tabular text-xl font-semibold ${balance.outstanding > 0 ? 'text-rose-700' : 'text-emerald-700'}`}>
                                    {balance.outstanding > 0 ? pkr(balance.outstanding) : 'All clear'}
                                </p>
                                {balance.advance > 0 && <p className="text-[12.5px] text-sky-700">Advance {pkr(balance.advance)}</p>}
                            </div>
                        )}
                    </div>
                    <dl className="grid gap-x-6 gap-y-2 p-5 text-[13px] sm:grid-cols-2">
                        {rows
                            .filter(([, v]) => v)
                            .map(([k, v]) => (
                                <div key={k} className="flex gap-3">
                                    <dt className="w-24 shrink-0 text-slate-500">{k}</dt>
                                    <dd className="text-slate-800">{v}</dd>
                                </div>
                            ))}
                    </dl>
                    <div className="border-t border-slate-200">
                        <p className="px-5 pt-3 text-[12px] font-medium tracking-wide text-slate-500 uppercase">Applied to</p>
                        <ul className="divide-y divide-slate-100 px-5 pb-2 text-[13px]">
                            {(payment.allocations ?? []).map((a) => (
                                <li key={a.challan_id} className="flex justify-between py-2">
                                    <Link href={u(`fees/challans/${a.challan_id}`)} className="hover:underline">
                                        {a.challan_no} {a.billing_month && <span className="text-slate-500">· {month(a.billing_month)}</span>}
                                    </Link>
                                    <span className="tabular">{pkr(a.amount)}</span>
                                </li>
                            ))}
                            {payment.unallocated_amount > 0 && (
                                <li className="flex justify-between py-2 text-sky-700">
                                    <span>Kept as advance for the next challan</span>
                                    <span className="tabular">{pkr(payment.unallocated_amount)}</span>
                                </li>
                            )}
                        </ul>
                    </div>
                </Card>

                {!payment.voided_at && (
                    <div className="space-y-4">
                        <Card>
                            <CardHeader title="Print receipt" description="Thermal printer roll width" />
                            <div className="space-y-3 p-4">
                                <div className="grid grid-cols-2 gap-1.5">
                                    {([80, 58] as const).map((w) => (
                                        <button
                                            key={w}
                                            onClick={() => setWidth(w)}
                                            className={`h-8 rounded-md border text-[13px] font-medium ${width === w ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 bg-white text-slate-700'}`}
                                        >
                                            {w} mm
                                        </button>
                                    ))}
                                </div>
                                <Button className="w-full" onClick={printReceipt} autoFocus>
                                    <Printer className="size-4" /> Print receipt
                                </Button>
                            </div>
                        </Card>
                        {whatsapp && (
                            <Card>
                                <CardHeader title="Send receipt on WhatsApp" description={payment.receipt_sent_at ? `Sent ${dateTime(payment.receipt_sent_at)}` : 'Free: opens WhatsApp with the receipt typed out.'} />
                                <div className="flex items-center gap-2 p-4">
                                    <WhatsAppButtons
                                        links={whatsapp}
                                        preferred={whatsapp.preferred}
                                        onOpen={(locale) => router.post(u(`fees/payments/${payment.id}/whatsapp`), { locale }, { preserveScroll: true })}
                                    />
                                    {payment.receipt_sent_at && <CheckCircle2 className="size-4 text-emerald-600" />}
                                </div>
                            </Card>
                        )}
                        <p className="px-1 text-[12px] text-slate-500">Payment date {date(payment.paid_on)}.</p>
                    </div>
                )}
            </div>

            <Modal
                open={voidOpen}
                onClose={() => setVoidOpen(false)}
                size="sm"
                title={`Void receipt ${payment.receipt_no}?`}
                description={`${pkr(payment.amount)} is added back to the family's balance and reversed in the cash register. The receipt stays on record as VOID.`}
                footer={
                    <>
                        <Button variant="ghost" onClick={() => setVoidOpen(false)}>
                            Keep
                        </Button>
                        <Button variant="danger" type="submit" form="void-payment" loading={voidForm.processing}>
                            Void receipt
                        </Button>
                    </>
                }
            >
                <form id="void-payment" onSubmit={submitVoid} className="p-4">
                    <Field label="Reason" htmlFor="reason" error={voidForm.errors.reason} required>
                        <Textarea id="reason" autoFocus value={voidForm.data.reason} onChange={(e) => voidForm.setData('reason', e.target.value)} />
                    </Field>
                </form>
            </Modal>
        </>
    );
}
