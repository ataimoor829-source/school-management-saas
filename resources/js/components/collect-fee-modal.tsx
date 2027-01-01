import { router, useForm } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Badge, ChallanStatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DateInput } from '@/components/ui/date-input';
import { Field, Input } from '@/components/ui/form';
import { Modal } from '@/components/ui/modal';
import { CHALLAN_TYPE_LABELS, METHOD_LABELS, date, month, pkr, todayIso } from '@/lib/format';
import { cn, u, uuid } from '@/lib/utils';
import type { ChallanStatus, PaymentMethod } from '@/types';

interface LookupFamily {
    id: number;
    family_code: string;
    father_name: string;
    phone_display: string;
    children: { id: number; name: string; class: string }[];
    advance: number;
    outstanding: number;
    open_challans: {
        id: number;
        challan_no: string;
        billing_month: string | null;
        type: string;
        due_date: string;
        status: ChallanStatus;
        total_amount: number;
        balance: number;
    }[];
}

const METHODS: PaymentMethod[] = ['cash', 'bank_deposit', 'jazzcash', 'easypaisa', 'bank_transfer', 'cheque'];

/**
 * The front-desk flow: find the family (code, father, child, phone, CNIC),
 * see what's owed, take full or partial payment, land on the receipt.
 * Keyboard: type -> ↑/↓ -> Enter to pick; amount is focused and pre-filled.
 */
export function CollectFeeModal({ open, onClose, familyId }: { open: boolean; onClose: () => void; familyId?: number | null }) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<LookupFamily[]>([]);
    const [active, setActive] = useState(0);
    const [loading, setLoading] = useState(false);
    const [family, setFamily] = useState<LookupFamily | null>(null);
    const amountRef = useRef<HTMLInputElement>(null);

    const form = useForm({
        family_id: 0,
        challan_id: null as number | null,
        amount: '' as string | number,
        method: 'cash' as PaymentMethod,
        reference_no: '',
        paid_on: todayIso(),
        payer_name: '',
        notes: '',
        client_uuid: uuid(),
    });

    async function lookup(params: Record<string, string>) {
        setLoading(true);
        try {
            const res = await fetch(`${u('fees/lookup')}?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json' } });
            const json = (await res.json()) as { data: LookupFamily[] };
            return json.data;
        } finally {
            setLoading(false);
        }
    }

    function pick(f: LookupFamily) {
        setFamily(f);
        const current = f.open_challans[f.open_challans.length - 1];
        form.setData((d) => ({
            ...d,
            family_id: f.id,
            challan_id: current?.id ?? null,
            amount: f.outstanding || '',
            client_uuid: uuid(),
        }));
        setTimeout(() => amountRef.current?.select(), 50);
    }

    // Reset on open; preselect a family when opened from the family page.
    useEffect(() => {
        if (!open) return;
        setQuery('');
        setResults([]);
        setFamily(null);
        form.reset();
        form.clearErrors();
        if (familyId) lookup({ family_id: String(familyId) }).then((data) => data[0] && pick(data[0]));
    }, [open, familyId]);

    useEffect(() => {
        if (!open || family || query.trim().length < 2) {
            setResults([]);
            return;
        }
        const id = setTimeout(() => lookup({ q: query.trim() }).then((data) => (setResults(data), setActive(0))), 250);
        return () => clearTimeout(id);
    }, [query, open, family]);

    function submit(e: FormEvent) {
        e.preventDefault();
        form.post(u('fees/payments'), {
            preserveScroll: true,
            onSuccess: () => onClose(),
        });
    }

    const amount = Number(form.data.amount) || 0;
    const remaining = family ? family.outstanding - amount : 0;

    return (
        <Modal
            open={open}
            onClose={onClose}
            size="lg"
            title="Collect fee"
            description={family ? `${family.family_code} · ${family.father_name}` : 'Search by family code, father or child name, mobile number or CNIC.'}
            footer={
                family && (
                    <>
                        <Button variant="ghost" onClick={() => setFamily(null)}>
                            Change family
                        </Button>
                        <Button type="submit" form="collect-fee" loading={form.processing} disabled={amount <= 0}>
                            Save &amp; print receipt · {pkr(amount)}
                        </Button>
                    </>
                )
            }
        >
            {!family ? (
                <div className="p-4">
                    <div className="relative">
                        <Search className="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                        <Input
                            autoFocus
                            className="pl-9"
                            placeholder="e.g. F-0012, Aslam, Ayesha, 0300…"
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'ArrowDown') (e.preventDefault(), setActive((a) => Math.min(a + 1, results.length - 1)));
                                if (e.key === 'ArrowUp') (e.preventDefault(), setActive((a) => Math.max(a - 1, 0)));
                                if (e.key === 'Enter' && results[active]) (e.preventDefault(), pick(results[active]));
                            }}
                        />
                    </div>
                    <ul className="mt-3 divide-y divide-slate-100 rounded-md border border-slate-200 empty:hidden">
                        {results.map((f, i) => (
                            <li key={f.id}>
                                <button
                                    type="button"
                                    onMouseEnter={() => setActive(i)}
                                    onClick={() => pick(f)}
                                    className={cn('flex w-full items-center justify-between gap-3 px-3 py-2.5 text-left', i === active && 'bg-slate-50')}
                                >
                                    <div className="min-w-0">
                                        <p className="text-sm font-medium text-slate-900">
                                            <span className="text-slate-500">{f.family_code}</span> · {f.father_name}
                                        </p>
                                        <p className="truncate text-[12.5px] text-slate-500">
                                            {f.children.map((c) => `${c.name} (${c.class})`).join(', ') || 'No active children'} · {f.phone_display}
                                        </p>
                                    </div>
                                    <span className={cn('tabular shrink-0 text-sm font-semibold', f.outstanding > 0 ? 'text-rose-700' : 'text-emerald-700')}>
                                        {f.outstanding > 0 ? pkr(f.outstanding) : 'Clear'}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    {loading && <p className="mt-3 text-[13px] text-slate-500">Searching…</p>}
                    {!loading && query.trim().length >= 2 && results.length === 0 && <p className="mt-3 text-[13px] text-slate-500">No family found.</p>}
                </div>
            ) : (
                <form id="collect-fee" onSubmit={submit} className="grid gap-4 p-4 md:grid-cols-5">
                    <div className="space-y-3 md:col-span-2">
                        <div className="rounded-md border border-slate-200 bg-slate-50 p-3">
                            <p className="text-[12px] font-medium text-slate-500 uppercase">Outstanding</p>
                            <p className={cn('tabular text-2xl font-semibold', family.outstanding > 0 ? 'text-rose-700' : 'text-emerald-700')}>{pkr(family.outstanding)}</p>
                            {family.advance > 0 && <p className="text-[12.5px] text-emerald-700">Advance on account: {pkr(family.advance)}</p>}
                        </div>
                        <div>
                            <p className="mb-1 text-[12px] font-medium text-slate-500 uppercase">Children</p>
                            <ul className="space-y-0.5 text-[13px] text-slate-700">
                                {family.children.map((c) => (
                                    <li key={c.id}>
                                        {c.name} <span className="text-slate-500">· {c.class}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                        {family.open_challans.length > 0 && (
                            <div>
                                <p className="mb-1 text-[12px] font-medium text-slate-500 uppercase">Apply to challan first</p>
                                <div className="space-y-1.5">
                                    {family.open_challans.map((c) => (
                                        <label
                                            key={c.id}
                                            className={cn(
                                                'flex cursor-pointer items-center justify-between gap-2 rounded-md border px-2.5 py-2 text-[13px]',
                                                form.data.challan_id === c.id ? 'border-brand-700 bg-brand-50' : 'border-slate-200',
                                            )}
                                        >
                                            <span className="flex items-center gap-2">
                                                <input type="radio" name="challan" checked={form.data.challan_id === c.id} onChange={() => form.setData('challan_id', c.id)} />
                                                <span>
                                                    <span className="font-medium">{c.challan_no}</span>
                                                    <span className="block text-[12px] text-slate-500">
                                                        {c.billing_month ? month(c.billing_month) : CHALLAN_TYPE_LABELS[c.type]} · due {date(c.due_date)}
                                                    </span>
                                                </span>
                                            </span>
                                            <span className="text-right">
                                                <span className="tabular block font-medium">{pkr(c.balance)}</span>
                                                <ChallanStatusBadge status={c.status} />
                                            </span>
                                        </label>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>

                    <div className="space-y-3 md:col-span-3">
                        <Field label="Amount received (PKR)" htmlFor="amount" error={form.errors.amount} required>
                            <Input
                                ref={amountRef}
                                id="amount"
                                inputMode="numeric"
                                className="tabular h-11 text-lg font-semibold"
                                value={form.data.amount}
                                onChange={(e) => form.setData('amount', e.target.value.replace(/\D/g, ''))}
                                aria-invalid={!!form.errors.amount}
                            />
                        </Field>
                        {amount > 0 && family.outstanding > 0 && (
                            <p className="text-[13px]">
                                {remaining > 0 ? (
                                    <Badge tone="amber">Partial · {pkr(remaining)} will remain</Badge>
                                ) : remaining < 0 ? (
                                    <Badge tone="sky">{pkr(-remaining)} extra kept as advance</Badge>
                                ) : (
                                    <Badge tone="emerald">Clears the full balance</Badge>
                                )}
                            </p>
                        )}

                        <Field label="Payment method" error={form.errors.method}>
                            <div className="grid grid-cols-3 gap-1.5">
                                {METHODS.map((m) => (
                                    <button
                                        key={m}
                                        type="button"
                                        onClick={() => form.setData('method', m)}
                                        className={cn(
                                            'h-8 rounded-md border text-[12.5px] font-medium',
                                            form.data.method === m ? 'border-brand-700 bg-brand-700 text-white' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
                                        )}
                                    >
                                        {METHOD_LABELS[m]}
                                    </button>
                                ))}
                            </div>
                        </Field>

                        {form.data.method !== 'cash' && (
                            <Field label="Bank stamp / transaction ID" htmlFor="reference_no" error={form.errors.reference_no} required>
                                <Input id="reference_no" value={form.data.reference_no} onChange={(e) => form.setData('reference_no', e.target.value)} />
                            </Field>
                        )}

                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Date" error={form.errors.paid_on}>
                                <DateInput value={form.data.paid_on} onChange={(v) => form.setData('paid_on', v)} />
                            </Field>
                            <Field label="Paid by (optional)" htmlFor="payer_name">
                                <Input id="payer_name" placeholder="Father, mother…" value={form.data.payer_name} onChange={(e) => form.setData('payer_name', e.target.value)} />
                            </Field>
                        </div>
                        {form.errors.family_id && <p className="text-[12px] text-rose-600">{form.errors.family_id}</p>}
                    </div>
                </form>
            )}
        </Modal>
    );
}

/** Opens the collect-fee modal from anywhere (used by the layout's F2 shortcut). */
export function openCollectFee(familyId?: number) {
    window.dispatchEvent(new CustomEvent('collect-fee:open', { detail: { familyId } }));
}

export function reloadAfterCollect() {
    router.reload();
}
