import { Link } from '@inertiajs/react';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types';

export function Pagination({ meta }: { meta: Paginated<unknown>['meta'] }) {
    if (meta.last_page <= 1) {
        return meta.total > 0 ? <p className="px-3 py-2.5 text-[12.5px] text-slate-500">{meta.total} records</p> : null;
    }

    return (
        <div className="flex flex-wrap items-center justify-between gap-2 px-3 py-2.5">
            <p className="text-[12.5px] text-slate-500">
                {meta.from}–{meta.to} of {meta.total}
            </p>
            <nav className="flex items-center gap-1">
                {meta.links.map((link, i) => (
                    <Link
                        key={i}
                        href={link.url ?? ''}
                        preserveScroll
                        preserveState
                        disabled={!link.url}
                        className={cn(
                            'min-w-8 rounded px-2 py-1 text-center text-[12.5px]',
                            link.active ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100',
                            !link.url && 'pointer-events-none opacity-40',
                        )}
                        dangerouslySetInnerHTML={{ __html: link.label.replace('&laquo; Previous', '‹').replace('Next &raquo;', '›') }}
                    />
                ))}
            </nav>
        </div>
    );
}
