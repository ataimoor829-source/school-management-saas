import { Head, router } from '@inertiajs/react';
import { Check, Copy, ExternalLink, ListPlus, SkipForward, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Select } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { Pagination } from '@/components/ui/pagination';
import { date, todayIso } from '@/lib/format';
import { useFilters } from '@/lib/use-filters';
import { cn, copyText, u } from '@/lib/utils';
import type { Paginated } from '@/types';

interface Message {
    id: number;
    type: 'fee_reminder' | 'payment_receipt' | 'absence_alert' | 'general';
    status: 'queued' | 'opened' | 'sent' | 'skipped' | 'failed';
    recipient_name: string;
    phone_display: string;
    locale: 'en' | 'ur';
    body: string;
    link: string;
    family_id: number | null;
    student_name?: string | null;
    family_code?: string | null;
    opened_at: string | null;
    sent_at: string | null;
}

interface Props {
    messages: Paginated<Message>;
    counts: { queued: number; opened: number; sent: number; skipped: number };
    filters: { date: string; type?: string; status: string };
}

const TYPE_LABELS: Record<Message['type'], string> = {
    fee_reminder: 'Fee reminder',
    payment_receipt: 'Receipt',
    absence_alert: 'Absence',
    general: 'General',
};

const STATUS_TONES = { queued: 'slate', opened: 'amber', sent: 'emerald', skipped: 'slate', failed: 'rose' } as const;

function mark(message: Message, status: 'opened' | 'sent' | 'skipped' | 'queued') {
    router.patch(u(`fees/whatsapp/${message.id}`), { status }, { preserveScroll: true, preserveState: true });
}

export default function WhatsAppQueue({ messages, counts, filters: initial }: Props) {
    const [filters, setFilter] = useFilters({ date: initial.date, type: initial.type ?? '', status: initial.status }, 0);
    const [builder, setBuilder] = useState(false);
    const [preview, setPreview] = useState<Message | null>(null);
    const [copiedId, setCopiedId] = useState<number | null>(null);
    const total = counts.queued + counts.opened + counts.sent + counts.skipped;
    const pending = messages.data.filter((m) => m.status === 'queued' || m.status === 'opened');
    const next = pending.find((m) => m.status === 'queued') ?? pending[0];

    function open(m: Message) {
        window.open(m.link, '_blank', 'noopener');
        if (m.status === 'queued') mark(m, 'opened');
    }

    async function copy(m: Message) {
        if (await copyText(m.body)) {
            setCopiedId(m.id);
            setTimeout(() => setCopiedId(null), 1500);
        }
    }

    return (
        <>
            <Head title="WhatsApp queue" />
            <PageHeader
                title="WhatsApp queue"
                description="Free messaging: each button opens WhatsApp with the message typed. Press send in WhatsApp, then mark it sent here."
                actions={
                    <>
                        {next && filters.date === todayIso() && (
                            <Button variant="secondary" onClick={() => open(next)}>
                                <ExternalLink className="size-4" /> Open next ({next.recipient_name})
                            </Button>
                        )}
                        <Button onClick={() => setBuilder(true)}>
                            <ListPlus className="size-4" /> Build today's queue
                        </Button>
                    </>
                }
            />

            <div className="mb-4 flex flex-wrap items-center gap-2">
                {(
                    [
                        ['pending', 'To send', counts.queued + counts.opened],
                        ['sent', 'Sent', counts.sent],
                        ['skipped', 'Skipped', counts.skipped],
                    ] as const
                ).map(([key, label, n]) => (
                    <button
                        key={key}
                        onClick={() => setFilter({ status: key })}
                        className={cn(
                            'h-8 rounded-md border px-3 text-[13px] font-medium',
                            filters.status === key ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                        )}
                    >
                        {label} <span className="tabular ml-1 opacity-70">{n}</span>
                    </button>
                ))}
                <div className="ml-auto flex gap-2">
                    <div className="w-40">
                        <DateInput value={filters.date} onChange={(v) => setFilter({ date: v })} aria-label="Queue date" />
                    </div>
                    <Select className="w-40" value={filters.type} onChange={(e) => setFilter({ type: e.target.value })}>
                        <option value="">All types</option>
                        <option value="fee_reminder">Fee reminders</option>
                        <option value="absence_alert">Absence alerts</option>
                        <option value="payment_receipt">Receipts</option>
                    </Select>
                </div>
            </div>

            {total > 0 && (
                <div className="mb-4 h-1.5 overflow-hidden rounded-full bg-slate-200">
                    <div className="h-full bg-emerald-500 transition-all" style={{ width: `${((counts.sent + counts.skipped) / total) * 100}%` }} />
                </div>
            )}

            <Card>
                {messages.data.length === 0 ? (
                    <EmptyState
                        title={filters.status === 'pending' ? 'Nothing waiting to send' : 'No messages'}
                        description={`Queue for ${date(filters.date)}.`}
                        action={
                            filters.status === 'pending' && (
                                <Button onClick={() => setBuilder(true)}>
                                    <ListPlus className="size-4" /> Build queue
                                </Button>
                            )
                        }
                    />
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {messages.data.map((m) => (
                            <li key={m.id} className={cn('flex flex-wrap items-center gap-3 px-4 py-3', m.status === 'opened' && 'bg-amber-50/40')}>
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-sm font-medium text-slate-900">{m.recipient_name}</span>
                                        <span className="tabular text-[12.5px] text-slate-500">{m.phone_display}</span>
                                        <Badge tone="brand">{TYPE_LABELS[m.type]}</Badge>
                                        {m.locale === 'ur' && <Badge>اردو</Badge>}
                                        {m.status !== 'queued' && <Badge tone={STATUS_TONES[m.status]}>{m.status}</Badge>}
                                    </div>
                                    <button onClick={() => setPreview(m)} className="mt-0.5 block max-w-full truncate text-left text-[12.5px] text-slate-500 hover:text-slate-800" lang={m.locale}>
                                        {m.student_name ? `${m.student_name} · ` : ''}
                                        {m.body.split('\n').filter(Boolean).slice(0, 2).join(' · ')}
                                    </button>
                                </div>
                                <div className="flex items-center gap-1.5">
                                    <Button variant="ghost" size="sm" onClick={() => copy(m)} title="Copy message">
                                        {copiedId === m.id ? <Check className="size-3.5 text-emerald-600" /> : <Copy className="size-3.5" />}
                                        {copiedId === m.id ? 'Copied' : 'Copy'}
                                    </Button>
                                    {(m.status === 'queued' || m.status === 'opened') && (
                                        <>
                                            <Button size="sm" className="bg-emerald-600 hover:bg-emerald-700" onClick={() => open(m)}>
                                                <ExternalLink className="size-3.5" /> Open in WhatsApp
                                            </Button>
                                            <Button variant="secondary" size="sm" onClick={() => mark(m, 'sent')}>
                                                <Check className="size-3.5" /> Sent
                                            </Button>
                                            <Button variant="ghost" size="sm" onClick={() => mark(m, 'skipped')} title="Skip">
                                                <SkipForward className="size-3.5" />
                                            </Button>
                                        </>
                                    )}
                                    {(m.status === 'sent' || m.status === 'skipped') && (
                                        <Button variant="ghost" size="sm" onClick={() => mark(m, 'queued')} title="Move back to the queue">
                                            <Undo2 className="size-3.5" /> Undo
                                        </Button>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={messages.meta} />
            </Card>

            <QueueBuilder open={builder} onClose={() => setBuilder(false)} date={filters.date} />

            <Modal open={!!preview} onClose={() => setPreview(null)} side size="md" title={preview?.recipient_name} description={preview ? `${preview.phone_display} · ${TYPE_LABELS[preview.type]}` : undefined}
                footer={
                    preview && (
                        <>
                            <Button variant="ghost" onClick={() => copy(preview)}>
                                <Copy className="size-4" /> {copiedId === preview.id ? 'Copied' : 'Copy message'}
                            </Button>
                            <Button className="bg-emerald-600 hover:bg-emerald-700" onClick={() => (open(preview), setPreview(null))}>
                                <ExternalLink className="size-4" /> Open in WhatsApp
                            </Button>
                        </>
                    )
                }
            >
                {preview && (
                    <div className="p-4">
                        <div className="rounded-lg bg-[#e7ffdb] p-3 text-[13.5px] whitespace-pre-wrap text-slate-800 shadow-sm" lang={preview.locale}>
                            {preview.body}
                        </div>
                    </div>
                )}
            </Modal>
        </>
    );
}

function QueueBuilder({ open, onClose, date: queueDate }: { open: boolean; onClose: () => void; date: string }) {
    const [kind, setKind] = useState<'fee_reminders' | 'overdue_reminders' | 'absence_alerts'>('overdue_reminders');
    const [busy, setBusy] = useState(false);

    const options = [
        { value: 'overdue_reminders', title: 'Overdue fee reminders', text: 'Families whose challan is past its due date and still unpaid.' },
        { value: 'fee_reminders', title: 'All fee reminders', text: 'Every family with an unpaid or partly paid challan (e.g. a few days before the due date).' },
        { value: 'absence_alerts', title: 'Absence alerts', text: "Parents of students marked absent in today's attendance." },
    ] as const;

    return (
        <Modal
            open={open}
            onClose={onClose}
            side
            title="Build the WhatsApp queue"
            description={`Messages for ${date(queueDate)}. Families already queued today are not added twice.`}
            footer={
                <>
                    <Button variant="ghost" onClick={onClose}>
                        Close
                    </Button>
                    <Button
                        loading={busy}
                        onClick={() =>
                            router.post(
                                u('fees/whatsapp/queue'),
                                { kind, date: queueDate },
                                { onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: onClose },
                            )
                        }
                    >
                        Add to queue
                    </Button>
                </>
            }
        >
            <div className="space-y-2 p-4">
                {options.map((o) => (
                    <label key={o.value} className={cn('flex cursor-pointer gap-3 rounded-md border p-3', kind === o.value ? 'border-brand-700 bg-brand-50' : 'border-slate-200 hover:bg-slate-50')}>
                        <input type="radio" name="kind" className="mt-1" checked={kind === o.value} onChange={() => setKind(o.value)} />
                        <span>
                            <span className="block text-sm font-medium text-slate-900">{o.title}</span>
                            <span className="text-[12.5px] text-slate-500">{o.text}</span>
                        </span>
                    </label>
                ))}
                <p className="pt-2 text-[12.5px] text-slate-500">Messages use each family's chosen language (English or Urdu). Families without a valid mobile number are left out.</p>
            </div>
        </Modal>
    );
}
