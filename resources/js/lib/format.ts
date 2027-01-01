import type { ChallanStatus, PaymentMethod } from '@/types';

const number = new Intl.NumberFormat('en-PK', { maximumFractionDigits: 0 });

/** 3500 -> "PKR 3,500" (whole rupees). */
export function pkr(amount: number | null | undefined): string {
    const value = Math.round(amount ?? 0);
    return `${value < 0 ? '-' : ''}PKR ${number.format(Math.abs(value))}`;
}

export function num(amount: number | null | undefined): string {
    return number.format(Math.round(amount ?? 0));
}

/** "2026-12-10" -> "10/12/2026". Works on the string, so no timezone shift. */
export function date(iso: string | null | undefined): string {
    if (!iso) return '';
    const [y, m, d] = iso.slice(0, 10).split('-');
    return `${d}/${m}/${y}`;
}

const dateTimeFormat = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Karachi',
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
});

export function dateTime(iso: string | null | undefined): string {
    return iso ? dateTimeFormat.format(new Date(iso)).replace(',', '') : '';
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const MONTHS_LONG = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

/** "2026-12-01" -> "Dec 2026" (or "December 2026" when long). */
export function month(iso: string | null | undefined, long = false): string {
    if (!iso) return '';
    const [y, m] = iso.split('-');
    return `${(long ? MONTHS_LONG : MONTHS)[Number(m) - 1]} ${y}`;
}

/** Today in Pakistan as "YYYY-MM-DD". */
export function todayIso(): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi' }).format(new Date());
}

export const METHOD_LABELS: Record<PaymentMethod, string> = {
    cash: 'Cash',
    bank_deposit: 'Bank deposit',
    bank_transfer: 'Bank transfer',
    jazzcash: 'JazzCash',
    easypaisa: 'Easypaisa',
    cheque: 'Cheque',
};

export const STATUS_LABELS: Record<ChallanStatus, string> = {
    unpaid: 'Unpaid',
    partial: 'Partial',
    paid: 'Paid',
    overdue: 'Overdue',
    carried_forward: 'Carried forward',
    cancelled: 'Cancelled',
};

export const CHALLAN_TYPE_LABELS: Record<string, string> = {
    monthly: 'Monthly',
    admission: 'Admission',
    ad_hoc: 'Ad hoc',
    opening_balance: 'Opening balance',
};

/** "923001234567" -> "0300-1234567"; landlines "92423..." -> "0423..." */
export function phoneDisplay(p: string | null | undefined): string {
    if (!p) return '';
    const local = p.startsWith('92') ? `0${p.slice(2)}` : p;
    return /^03\d{9}$/.test(local) ? `${local.slice(0, 4)}-${local.slice(4)}` : local;
}
