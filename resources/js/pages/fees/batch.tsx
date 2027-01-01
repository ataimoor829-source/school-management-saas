import { Head, Link, router } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { useEffect } from 'react';
import { Badge } from '@/components/ui/badge';
import { ButtonLink } from '@/components/ui/button';
import { Card, PageHeader, Stat } from '@/components/ui/card';
import { date, month, pkr } from '@/lib/format';
import { u } from '@/lib/utils';
import type { Batch } from '@/types';
import { BATCH_TONES } from './generate';

export default function BatchShow({ batch }: { batch: Batch }) {
    const running = batch.status === 'pending' || batch.status === 'processing';

    // Poll every 2 s while the queue is working through families.
    useEffect(() => {
        if (!running) return;
        const id = setInterval(() => router.reload({ only: ['batch'] }), 2000);
        return () => clearInterval(id);
    }, [running]);

    return (
        <>
            <Head title={`Challans ${month(batch.billing_month)}`} />
            <PageHeader
                back={
                    <Link href={u('fees/generate')} className="text-slate-500 hover:text-slate-900">
                        ← Generate challans
                    </Link>
                }
                title={
                    <span className="flex items-center gap-2">
                        {month(batch.billing_month, true)} · {batch.scope_label} <Badge tone={BATCH_TONES[batch.status]}>{batch.status}</Badge>
                    </span>
                }
                description={`Issued ${date(batch.issue_date)} · due ${date(batch.due_date)}`}
                actions={
                    batch.status === 'completed' &&
                    batch.generated_count > 0 && (
                        <>
                            <ButtonLink href={u(`fees/challans?month=${batch.billing_month.slice(0, 7)}`)}>View challans</ButtonLink>
                            <a
                                href={u(`fees/print/batches/${batch.id}`)}
                                target="_blank"
                                rel="noopener"
                                className="inline-flex h-9 items-center gap-1.5 rounded-md bg-brand-700 px-3.5 text-sm font-medium text-white shadow-sm hover:bg-brand-800"
                            >
                                <Printer className="size-4" /> Print all ({batch.generated_count})
                            </a>
                        </>
                    )
                }
            />

            {running && (
                <Card className="mb-4 p-4">
                    <div className="mb-2 flex justify-between text-[13px] text-slate-600">
                        <span>Generating challans… you can leave this page; it keeps running.</span>
                        <span className="tabular">{batch.progress}%</span>
                    </div>
                    <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                        <div className="h-full bg-brand-700 transition-all" style={{ width: `${Math.max(batch.progress, 3)}%` }} />
                    </div>
                </Card>
            )}

            {batch.error && <div className="mb-4 rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] whitespace-pre-line text-rose-800">{batch.error}</div>}

            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Challans created" value={batch.generated_count} tone="good" />
                <Stat label="Skipped" value={batch.skipped_count} hint="Already billed or nothing to charge" />
                <Stat label="Failed" value={batch.failed_count} tone={batch.failed_count ? 'bad' : 'default'} />
                <Stat label="Total billed" value={pkr(batch.total_amount)} />
            </div>
        </>
    );
}
