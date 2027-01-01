import { Dialog, DialogPanel, DialogTitle } from '@headlessui/react';
import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function Modal({
    open,
    onClose,
    title,
    description,
    size = 'md',
    side = false,
    children,
    footer,
}: {
    open: boolean;
    onClose: () => void;
    title: ReactNode;
    description?: ReactNode;
    size?: 'sm' | 'md' | 'lg' | 'xl';
    /** Render as a right-side drawer instead of a centred dialog. */
    side?: boolean;
    children: ReactNode;
    footer?: ReactNode;
}) {
    const widths = { sm: 'max-w-sm', md: 'max-w-lg', lg: 'max-w-2xl', xl: 'max-w-4xl' };

    return (
        <Dialog open={open} onClose={onClose} className="relative z-50">
            <div className="fixed inset-0 bg-slate-900/40" aria-hidden />
            <div className={cn('fixed inset-0 flex', side ? 'justify-end' : 'items-start justify-center overflow-y-auto p-4 sm:pt-[8vh]')}>
                <DialogPanel
                    className={cn(
                        'flex w-full flex-col bg-white shadow-xl',
                        widths[size],
                        side ? 'h-full border-l border-slate-200' : 'max-h-[88vh] rounded-lg border border-slate-200',
                    )}
                >
                    <div className="flex items-start justify-between gap-3 border-b border-slate-200 px-4 py-3">
                        <div>
                            <DialogTitle className="text-sm font-semibold text-slate-900">{title}</DialogTitle>
                            {description && <p className="mt-0.5 text-[13px] text-slate-500">{description}</p>}
                        </div>
                        <button type="button" onClick={onClose} className="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600" aria-label="Close">
                            <X className="size-4" />
                        </button>
                    </div>
                    <div className="min-h-0 flex-1 overflow-y-auto">{children}</div>
                    {footer && <div className="flex items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-4 py-3">{footer}</div>}
                </DialogPanel>
            </div>
        </Dialog>
    );
}
