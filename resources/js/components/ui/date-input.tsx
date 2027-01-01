import { useEffect, useState, type InputHTMLAttributes } from 'react';
import { date as formatDate } from '@/lib/format';
import { Input } from './form';

/**
 * Always DD/MM/YYYY, whatever the PC's regional settings (native date pickers
 * follow the OS locale and often show MM/DD/YYYY on office PCs).
 * Accepts "14/12/2026", "14-12-2026" or "14122026"; emits "2026-12-14".
 */
export function DateInput({
    value,
    onChange,
    ...props
}: Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange'> & { value: string; onChange: (iso: string) => void }) {
    const [text, setText] = useState(formatDate(value));

    useEffect(() => setText(formatDate(value)), [value]);

    function commit(raw: string) {
        const digits = raw.replace(/\D/g, '');
        if (digits.length !== 8) return;
        const d = digits.slice(0, 2);
        const m = digits.slice(2, 4);
        const y = digits.slice(4);
        const parsed = new Date(`${y}-${m}-${d}T00:00:00`);
        if (!Number.isNaN(parsed.getTime()) && parsed.getDate() === Number(d) && parsed.getMonth() + 1 === Number(m)) {
            onChange(`${y}-${m}-${d}`);
        }
    }

    return (
        <Input
            inputMode="numeric"
            placeholder="DD/MM/YYYY"
            maxLength={10}
            value={text}
            onChange={(e) => {
                let digits = e.target.value.replace(/\D/g, '').slice(0, 8);
                if (digits.length > 4) digits = `${digits.slice(0, 2)}/${digits.slice(2, 4)}/${digits.slice(4)}`;
                else if (digits.length > 2) digits = `${digits.slice(0, 2)}/${digits.slice(2)}`;
                setText(digits);
                commit(digits);
            }}
            onBlur={() => setText(formatDate(value))}
            {...props}
        />
    );
}
