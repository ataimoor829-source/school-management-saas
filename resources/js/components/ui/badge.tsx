import type { ReactNode } from 'react';
import { STATUS_LABELS } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { ChallanStatus } from '@/types';

type Tone = 'slate' | 'emerald' | 'amber' | 'rose' | 'sky' | 'brand';

const tones: Record<Tone, string> = {
    slate: 'bg-slate-100 text-slate-700 ring-slate-200',
    emerald: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    amber: 'bg-amber-50 text-amber-800 ring-amber-200',
    rose: 'bg-rose-50 text-rose-700 ring-rose-200',
    sky: 'bg-sky-50 text-sky-700 ring-sky-200',
    brand: 'bg-brand-50 text-brand-800 ring-brand-100',
};

export function Badge({ tone = 'slate', className, children }: { tone?: Tone; className?: string; children: ReactNode }) {
    return <span className={cn('inline-flex items-center rounded px-1.5 py-0.5 text-[11.5px] font-medium ring-1 ring-inset', tones[tone], className)}>{children}</span>;
}

const STATUS_TONES: Record<ChallanStatus, Tone> = {
    paid: 'emerald',
    partial: 'amber',
    unpaid: 'slate',
    overdue: 'rose',
    carried_forward: 'sky',
    cancelled: 'slate',
};

export function ChallanStatusBadge({ status }: { status: ChallanStatus }) {
    return (
        <Badge tone={STATUS_TONES[status]} className={status === 'cancelled' ? 'line-through' : undefined}>
            {STATUS_LABELS[status]}
        </Badge>
    );
}
