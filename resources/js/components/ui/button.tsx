import { Link, type InertiaLinkProps } from '@inertiajs/react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger';
type Size = 'sm' | 'md';

const base =
    'inline-flex items-center justify-center gap-1.5 rounded-md font-medium whitespace-nowrap transition-colors disabled:pointer-events-none disabled:opacity-50';

const variants: Record<Variant, string> = {
    primary: 'bg-brand-700 text-white shadow-sm hover:bg-brand-800',
    secondary: 'border border-slate-300 bg-white text-slate-700 shadow-sm hover:bg-slate-50',
    ghost: 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
    danger: 'bg-rose-600 text-white shadow-sm hover:bg-rose-700',
};

const sizes: Record<Size, string> = {
    sm: 'h-8 px-2.5 text-[13px]',
    md: 'h-9 px-3.5 text-sm',
};

export function buttonClass(variant: Variant = 'primary', size: Size = 'md', className?: string) {
    return cn(base, variants[variant], sizes[size], className);
}

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { variant?: Variant; size?: Size; loading?: boolean };

export function Button({ variant = 'primary', size = 'md', loading, className, children, disabled, type = 'button', ...props }: ButtonProps) {
    return (
        <button type={type} className={buttonClass(variant, size, className)} disabled={disabled || loading} {...props}>
            {loading && <span className="size-3.5 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden />}
            {children}
        </button>
    );
}

export function ButtonLink({
    variant = 'secondary',
    size = 'md',
    className,
    children,
    ...props
}: Omit<InertiaLinkProps, 'size'> & { variant?: Variant; size?: Size; children: ReactNode }) {
    return (
        <Link className={buttonClass(variant, size, className)} {...props}>
            {children}
        </Link>
    );
}
