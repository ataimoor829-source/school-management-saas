import type { ReactNode, TdHTMLAttributes, ThHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export function Table({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <div className="overflow-x-auto">
            <table className={cn('min-w-full text-sm', className)}>{children}</table>
        </div>
    );
}

export function Th({ className, align, ...props }: ThHTMLAttributes<HTMLTableCellElement> & { align?: 'right' | 'center' }) {
    return (
        <th
            className={cn(
                'border-b border-slate-200 bg-slate-50/70 px-3 py-2 text-left text-[11.5px] font-semibold tracking-wide whitespace-nowrap text-slate-500 uppercase',
                align === 'right' && 'text-right',
                align === 'center' && 'text-center',
                className,
            )}
            {...props}
        />
    );
}

export function Td({ className, align, ...props }: TdHTMLAttributes<HTMLTableCellElement> & { align?: 'right' | 'center' }) {
    return (
        <td
            className={cn(
                'border-b border-slate-100 px-3 py-2 align-middle text-slate-700',
                align === 'right' && 'tabular text-right whitespace-nowrap',
                align === 'center' && 'text-center',
                className,
            )}
            {...props}
        />
    );
}
