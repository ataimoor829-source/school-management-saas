import { Link, router, usePage } from '@inertiajs/react';
import {
    Banknote,
    BookOpenCheck,
    CalendarCheck,
    DatabaseBackup,
    UserCheck,
    Repeat,
    Wallet,
    IdCard,
    HandCoins,
    ListChecks,
    FileStack,
    FileText,
    LayoutDashboard,
    LogOut,
    Menu,
    MessageCircle,
    ReceiptText,
    Search,
    Users,
    UsersRound,
    X,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { CollectFeeModal } from '@/components/collect-fee-modal';
import { cn, u } from '@/lib/utils';
import type { SharedProps } from '@/types';

interface NavItem {
    label: string;
    href?: string;
    icon: LucideIcon;
    match?: string;
    onClick?: () => void;
    shortcut?: string;
}

export default function AppLayout({ children }: { children: ReactNode }) {
    const { school, auth, flash } = usePage<SharedProps>().props;
    const [mobileOpen, setMobileOpen] = useState(false);
    const [collect, setCollect] = useState<{ open: boolean; familyId: number | null }>({ open: false, familyId: null });
    const searchRef = useRef<HTMLInputElement>(null);
    const path = typeof window !== 'undefined' ? window.location.pathname : '';
    const base = u();

    const openCollect = (familyId: number | null = null) => setCollect({ open: true, familyId });

    // Keyboard: "/" focuses search, F2 opens "Collect fee".
    useEffect(() => {
        function onKey(e: KeyboardEvent) {
            const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes((e.target as HTMLElement)?.tagName);
            if (e.key === '/' && !typing) {
                e.preventDefault();
                searchRef.current?.focus();
            }
            if (e.key === 'F2' && auth.can.manage_fees) {
                e.preventDefault();
                openCollect();
            }
        }
        function onOpen(e: Event) {
            openCollect((e as CustomEvent<{ familyId?: number }>).detail?.familyId ?? null);
        }
        window.addEventListener('keydown', onKey);
        window.addEventListener('collect-fee:open', onOpen);
        return () => {
            window.removeEventListener('keydown', onKey);
            window.removeEventListener('collect-fee:open', onOpen);
        };
    }, [auth.can.manage_fees]);

    useEffect(() => router.on('navigate', () => setMobileOpen(false)), []);

    const sections: { title?: string; items: NavItem[] }[] = [
        { items: [{ label: 'Dashboard', href: base, icon: LayoutDashboard, match: `${base}$` }] },
    ];

    if (auth.can.manage_students) {
        sections.push({
            title: 'Students',
            items: [
                { label: 'Families', href: u('families'), icon: UsersRound, match: u('families') },
                { label: 'Students', href: u('students'), icon: Users, match: u('students') },
            ],
        });
    }

    if (auth.can.manage_fees) {
        sections.push({
            title: 'Fees',
            items: [
                { label: 'Collect fee', icon: Banknote, onClick: () => openCollect(), shortcut: 'F2' },
                { label: 'Challans', href: u('fees/challans'), icon: FileText, match: u('fees/challans') },
                { label: 'Generate challans', href: u('fees/generate'), icon: FileStack, match: `${u('fees/(generate|batches)')}` },
                { label: 'Daily collection', href: u('fees/payments'), icon: ReceiptText, match: u('fees/payments') },
                { label: 'WhatsApp queue', href: u('fees/whatsapp'), icon: MessageCircle, match: u('fees/whatsapp') },
            ],
        });
    }

    const end = '(\\?|/|$)';

    if (auth.can.take_attendance || auth.can.enter_marks) {
        const items: NavItem[] = [];
        if (auth.can.take_attendance) items.push({ label: 'Roll call', href: u('attendance'), icon: CalendarCheck, match: `${u('attendance')}(\\?|$)` });
        if (auth.can.manage_students) items.push({ label: 'Attendance report', href: u('attendance/report'), icon: ListChecks, match: u('attendance/report') });
        if (auth.can.enter_marks) items.push({ label: 'Exams & results', href: u('exams'), icon: BookOpenCheck, match: u('exams') });
        sections.push({ title: 'Classroom', items });
    }

    if (auth.can.manage_staff) {
        sections.push({
            title: 'Staff',
            items: [
                { label: 'Staff register', href: u('staff-attendance'), icon: UserCheck, match: u('staff-attendance') },
                { label: 'Proxy board', href: u('proxy'), icon: Repeat, match: u('proxy') },
                { label: 'Staff directory', href: u('staff'), icon: IdCard, match: `${u('staff')}${end}` },
            ],
        });
    }

    if (auth.can.manage_cash || auth.can.manage_payroll || auth.can.manage_data) {
        const items: NavItem[] = [];
        if (auth.can.manage_cash) items.push({ label: 'Cash book', href: u('cash'), icon: Wallet, match: u('cash') });
        if (auth.can.manage_payroll) items.push({ label: 'Payroll', href: u('payroll'), icon: HandCoins, match: u('payroll') });
        if (auth.can.manage_data) items.push({ label: 'Import & export', href: u('data'), icon: DatabaseBackup, match: u('data') });
        sections.push({ title: 'Office', items });
    }

    const isActive = (item: NavItem) => !!item.match && new RegExp(`^${item.match}`).test(path);

    const sidebar = (
        <div className="flex h-full flex-col">
            {/* School branding slot: logo + name, customisable per school. */}
            <div className="flex h-14 items-center gap-2.5 border-b border-slate-800 px-4">
                {school?.logo_url ? (
                    <img src={school.logo_url} alt="" className="size-8 rounded bg-white object-contain p-0.5" />
                ) : (
                    <div className="flex size-8 items-center justify-center rounded bg-brand-700 text-[13px] font-bold text-white">
                        {(school?.name ?? 'S').slice(0, 1)}
                    </div>
                )}
                <div className="min-w-0 leading-tight">
                    <p className="truncate text-[13px] font-semibold text-white">{school?.name ?? 'School'}</p>
                    <p className="truncate text-[11.5px] text-slate-400">{school?.campus_name ?? 'School Ops'}</p>
                </div>
            </div>

            <nav className="flex-1 space-y-5 overflow-y-auto px-2.5 py-4">
                {sections.map((section, i) => (
                    <div key={i}>
                        {section.title && <p className="mb-1 px-2 text-[11px] font-semibold tracking-wider text-slate-500 uppercase">{section.title}</p>}
                        <ul className="space-y-0.5">
                            {section.items.map((item) => {
                                const cls = cn(
                                    'flex w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-[13px] font-medium transition-colors',
                                    isActive(item) ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800/60 hover:text-white',
                                );
                                const inner = (
                                    <>
                                        <item.icon className="size-4 shrink-0 opacity-80" />
                                        <span className="flex-1 text-left">{item.label}</span>
                                        {item.shortcut && <kbd className="rounded border border-slate-700 px-1 text-[10.5px] text-slate-400">{item.shortcut}</kbd>}
                                    </>
                                );
                                return (
                                    <li key={item.label}>
                                        {item.href ? (
                                            <Link href={item.href} className={cls}>
                                                {inner}
                                            </Link>
                                        ) : (
                                            <button type="button" onClick={item.onClick} className={cls}>
                                                {inner}
                                            </button>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                ))}
            </nav>

            <div className="border-t border-slate-800 p-3">
                <div className="flex items-center gap-2.5">
                    <div className="flex size-8 items-center justify-center rounded-full bg-slate-700 text-[12px] font-semibold text-white">
                        {auth.user?.name.slice(0, 1)}
                    </div>
                    <div className="min-w-0 flex-1 leading-tight">
                        <p className="truncate text-[13px] font-medium text-white">{auth.user?.name}</p>
                        <p className="truncate text-[11.5px] text-slate-400">{auth.user?.role_label}</p>
                    </div>
                    <Link href={u('logout')} method="post" as="button" className="rounded p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white" title="Sign out">
                        <LogOut className="size-4" />
                    </Link>
                </div>
            </div>
        </div>
    );

    return (
        <div className="min-h-full">
            <aside className="fixed inset-y-0 left-0 z-30 hidden w-60 bg-slate-900 lg:block">{sidebar}</aside>

            {mobileOpen && (
                <div className="fixed inset-0 z-40 lg:hidden">
                    <div className="absolute inset-0 bg-slate-900/50" onClick={() => setMobileOpen(false)} />
                    <aside className="absolute inset-y-0 left-0 w-64 bg-slate-900">
                        <button className="absolute top-4 right-3 text-slate-400" onClick={() => setMobileOpen(false)} aria-label="Close menu">
                            <X className="size-5" />
                        </button>
                        {sidebar}
                    </aside>
                </div>
            )}

            <div className="lg:pl-60">
                <header className="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-slate-200 bg-white/95 px-4 backdrop-blur lg:px-6">
                    <button className="text-slate-500 lg:hidden" onClick={() => setMobileOpen(true)} aria-label="Open menu">
                        <Menu className="size-5" />
                    </button>
                    {auth.can.manage_students && (
                        <form
                            className="relative w-full max-w-md"
                            onSubmit={(e) => {
                                e.preventDefault();
                                const q = searchRef.current?.value.trim();
                                if (q) router.get(u('families'), { search: q });
                            }}
                        >
                            <Search className="pointer-events-none absolute top-2 left-2.5 size-4 text-slate-400" />
                            <input
                                ref={searchRef}
                                placeholder="Search families, students, phone, CNIC…"
                                className="h-8 w-full rounded-md border border-slate-200 bg-slate-50 pr-8 pl-8 text-[13px] placeholder:text-slate-400 focus:border-brand-700 focus:bg-white focus:outline-none"
                            />
                            <kbd className="absolute top-1.5 right-2 rounded border border-slate-200 px-1 text-[10.5px] text-slate-400">/</kbd>
                        </form>
                    )}
                    <div className="ml-auto flex items-center gap-2">
                        {auth.can.manage_fees && (
                            <button
                                onClick={() => openCollect()}
                                className="inline-flex h-8 items-center gap-1.5 rounded-md bg-brand-700 px-3 text-[13px] font-medium text-white hover:bg-brand-800"
                            >
                                <Banknote className="size-4" /> Collect fee
                            </button>
                        )}
                    </div>
                </header>

                <main className="mx-auto max-w-7xl px-4 py-6 lg:px-6">
                    <Flash success={flash.success} error={flash.error} />
                    {children}
                </main>
            </div>

            {auth.can.manage_fees && <CollectFeeModal open={collect.open} familyId={collect.familyId} onClose={() => setCollect({ open: false, familyId: null })} />}
        </div>
    );
}

function Flash({ success, error }: { success: string | null; error: string | null }) {
    const [visible, setVisible] = useState<{ success: string | null; error: string | null }>({ success, error });

    useEffect(() => {
        setVisible({ success, error });
        if (success) {
            const id = setTimeout(() => setVisible((v) => ({ ...v, success: null })), 5000);
            return () => clearTimeout(id);
        }
    }, [success, error]);

    if (!visible.success && !visible.error) return null;

    return (
        <div className="mb-4 space-y-2">
            {visible.success && (
                <div className="flex items-center justify-between rounded-md border border-emerald-200 bg-emerald-50 px-3 py-2 text-[13px] text-emerald-800">
                    {visible.success}
                    <button onClick={() => setVisible((v) => ({ ...v, success: null }))} aria-label="Dismiss">
                        <X className="size-3.5" />
                    </button>
                </div>
            )}
            {visible.error && (
                <div className="flex items-center justify-between rounded-md border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-800">
                    {visible.error}
                    <button onClick={() => setVisible((v) => ({ ...v, error: null }))} aria-label="Dismiss">
                        <X className="size-3.5" />
                    </button>
                </div>
            )}
        </div>
    );
}
