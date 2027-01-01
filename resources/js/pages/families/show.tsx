import { Head, Link } from '@inertiajs/react';
import { Banknote, Copy, Pencil, Printer, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { openCollectFee } from '@/components/collect-fee-modal';
import { Badge, ChallanStatusBadge } from '@/components/ui/badge';
import { Button, ButtonLink } from '@/components/ui/button';
import { Card, CardHeader, EmptyState, PageHeader } from '@/components/ui/card';
import { Table, Td, Th } from '@/components/ui/table';
import { WhatsAppButtons } from '@/components/whatsapp-buttons';
import { CHALLAN_TYPE_LABELS, METHOD_LABELS, date, dateTime, month, phoneDisplay, pkr } from '@/lib/format';
import { copyText, u } from '@/lib/utils';
import type { Challan, Family, Payment, Student } from '@/types';

interface Props {
    family: Family & { students: Student[] };
    balance: { outstanding: number; advance: number; net: number };
    open_challans: Challan[];
    challans: Challan[];
    payments: Payment[];
    reminder: { en: string; ur: string; text_en: string; text_ur: string } | null;
}

export default function FamilyShow({ family, balance, open_challans, challans, payments, reminder }: Props) {
    const [copied, setCopied] = useState(false);
    const current = open_challans[open_challans.length - 1];

    return (
        <>
            <Head title={`${family.family_code} · ${family.father_name}`} />
            <PageHeader
                back={
                    <Link href={u('families')} className="text-slate-500 hover:text-slate-900">
                        ← Families
                    </Link>
                }
                title={
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="text-slate-400">{family.family_code}</span> {family.father_name}
                        {family.father_name_ur && (
                            <span lang="ur" className="text-base font-normal text-slate-500">
                                {family.father_name_ur}
                            </span>
                        )}
                        {!family.is_active && <Badge>Inactive</Badge>}
                    </span>
                }
                description={[family.phone_display, family.father_cnic_display, family.area].filter(Boolean).join(' · ')}
                actions={
                    <>
                        <ButtonLink href={u(`families/${family.id}/edit`)}>
                            <Pencil className="size-4" /> Edit
                        </ButtonLink>
                        <ButtonLink href={u(`students/create?family_id=${family.id}`)}>
                            <UserPlus className="size-4" /> Add child
                        </ButtonLink>
                        <Button onClick={() => openCollectFee(family.id)}>
                            <Banknote className="size-4" /> Collect fee
                        </Button>
                    </>
                }
            />

            <div className="grid gap-4 lg:grid-cols-3">
                <div className="space-y-4 lg:col-span-2">
                    <Card>
                        <CardHeader title="Children" description={`${family.students.filter((s) => s.status === 'active').length} currently enrolled`} />
                        {family.students.length === 0 ? (
                            <EmptyState
                                title="No children added yet"
                                action={
                                    <ButtonLink href={u(`students/create?family_id=${family.id}`)} variant="primary">
                                        Add child
                                    </ButtonLink>
                                }
                            />
                        ) : (
                            <Table>
                                <thead>
                                    <tr>
                                        <Th>Adm #</Th>
                                        <Th>Name</Th>
                                        <Th>Class</Th>
                                        <Th>Transport</Th>
                                        <Th>Admitted</Th>
                                        <Th>Status</Th>
                                        <Th />
                                    </tr>
                                </thead>
                                <tbody>
                                    {family.students.map((s) => (
                                        <tr key={s.id} className={s.status !== 'active' ? 'text-slate-400' : undefined}>
                                            <Td className="text-slate-500">{s.admission_no}</Td>
                                            <Td className="font-medium text-slate-900">
                                                {s.name}
                                                {s.name_ur && (
                                                    <span lang="ur" className="ml-2 text-[13px] font-normal text-slate-500">
                                                        {s.name_ur}
                                                    </span>
                                                )}
                                            </Td>
                                            <Td>{[s.class_name, s.section_name].filter(Boolean).join(' ')}</Td>
                                            <Td className="text-slate-500">{s.route_name ?? '—'}</Td>
                                            <Td className="whitespace-nowrap">{date(s.admission_date)}</Td>
                                            <Td>{s.status === 'active' ? <Badge tone="emerald">Active</Badge> : <Badge>{s.status.replace('_', ' ')}</Badge>}</Td>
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
                    </Card>

                    <Card>
                        <CardHeader
                            title="Challans"
                            actions={
                                <Link href={u(`fees/challans?search=${family.family_code}`)} className="text-[13px] font-medium text-brand-700 hover:underline">
                                    All →
                                </Link>
                            }
                        />
                        {challans.length === 0 ? (
                            <EmptyState title="No challans yet" />
                        ) : (
                            <Table>
                                <thead>
                                    <tr>
                                        <Th>Challan</Th>
                                        <Th>Month</Th>
                                        <Th>Due</Th>
                                        <Th align="right">Total</Th>
                                        <Th align="right">Balance</Th>
                                        <Th>Status</Th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {challans.map((c) => (
                                        <tr key={c.id} className="hover:bg-slate-50">
                                            <Td>
                                                <Link href={u(`fees/challans/${c.id}`)} className="font-medium text-slate-900 hover:underline">
                                                    {c.challan_no}
                                                </Link>
                                            </Td>
                                            <Td>{c.billing_month ? month(c.billing_month) : CHALLAN_TYPE_LABELS[c.type]}</Td>
                                            <Td className="whitespace-nowrap">{date(c.due_date)}</Td>
                                            <Td align="right">{pkr(c.total_amount)}</Td>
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
                    </Card>

                    <Card>
                        <CardHeader title="Payment history" />
                        {payments.length === 0 ? (
                            <EmptyState title="No payments yet" />
                        ) : (
                            <Table>
                                <thead>
                                    <tr>
                                        <Th>Receipt</Th>
                                        <Th>Date</Th>
                                        <Th>Method</Th>
                                        <Th>Received by</Th>
                                        <Th align="right">Amount</Th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {payments.map((p) => (
                                        <tr key={p.id} className="hover:bg-slate-50">
                                            <Td>
                                                <Link href={u(`fees/payments/${p.id}`)} className={p.voided_at ? 'text-slate-400 line-through' : 'font-medium text-slate-900 hover:underline'}>
                                                    {p.receipt_no}
                                                </Link>
                                                {p.voided_at && (
                                                    <Badge tone="rose" className="ml-2">
                                                        Void
                                                    </Badge>
                                                )}
                                            </Td>
                                            <Td className="whitespace-nowrap">{dateTime(p.received_at)}</Td>
                                            <Td>{METHOD_LABELS[p.method]}</Td>
                                            <Td className="text-slate-500">{p.received_by}</Td>
                                            <Td align="right" className="font-medium">
                                                {pkr(p.amount)}
                                            </Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </Table>
                        )}
                    </Card>
                </div>

                <div className="space-y-4">
                    <Card className="p-4">
                        <p className="text-[12px] font-medium tracking-wide text-slate-500 uppercase">Balance</p>
                        <p className={`tabular mt-1 text-2xl font-semibold ${balance.outstanding > 0 ? 'text-rose-700' : 'text-emerald-700'}`}>
                            {balance.outstanding > 0 ? pkr(balance.outstanding) : 'All clear'}
                        </p>
                        {balance.advance > 0 && <p className="text-[13px] text-sky-700">Advance on account: {pkr(balance.advance)}</p>}
                        {current && (
                            <div className="mt-3 flex flex-wrap gap-2">
                                <a href={u(`fees/print/challans/${current.id}?autoprint=1`)} target="_blank" rel="noopener" className="inline-flex items-center gap-1.5 text-[13px] font-medium text-brand-700 hover:underline">
                                    <Printer className="size-3.5" /> Print {current.challan_no}
                                </a>
                            </div>
                        )}
                    </Card>

                    {reminder && (
                        <Card>
                            <CardHeader title="Fee reminder" description="Opens WhatsApp with the message ready to send." />
                            <div className="space-y-3 p-4">
                                <pre
                                    className={`max-h-56 overflow-y-auto rounded-md bg-slate-50 p-3 text-[12.5px] whitespace-pre-wrap text-slate-700 ${family.preferred_language === 'ur' ? 'urdu text-[14px]' : 'font-sans'}`}
                                    lang={family.preferred_language}
                                >
                                    {family.preferred_language === 'ur' ? reminder.text_ur : reminder.text_en}
                                </pre>
                                <div className="flex flex-wrap items-center gap-2">
                                    <WhatsAppButtons links={reminder} preferred={family.preferred_language} />
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={async () => {
                                            setCopied(await copyText(family.preferred_language === 'ur' ? reminder.text_ur : reminder.text_en));
                                            setTimeout(() => setCopied(false), 1500);
                                        }}
                                    >
                                        <Copy className="size-3.5" /> {copied ? 'Copied' : 'Copy'}
                                    </Button>
                                </div>
                            </div>
                        </Card>
                    )}

                    <Card>
                        <CardHeader title="Details" />
                        <dl className="divide-y divide-slate-100 text-[13px]">
                            {[
                                ['Father CNIC', family.father_cnic_display],
                                ['Occupation', family.father_occupation],
                                ['Mother', family.mother_name],
                                ['Guardian', family.guardian_name && `${family.guardian_name} (${family.guardian_relation ?? 'guardian'})`],
                                ['WhatsApp', family.phone_display],
                                ['Other phone', phoneDisplay(family.secondary_phone)],
                                ['Address', family.address],
                                ['Messages in', family.preferred_language === 'ur' ? 'Urdu' : 'English'],
                                ['Notes', family.notes],
                            ]
                                .filter(([, v]) => v)
                                .map(([k, v]) => (
                                    <div key={k} className="flex gap-3 px-4 py-2">
                                        <dt className="w-28 shrink-0 text-slate-500">{k}</dt>
                                        <dd className="text-slate-800">{v}</dd>
                                    </div>
                                ))}
                        </dl>
                    </Card>
                </div>
            </div>
        </>
    );
}
