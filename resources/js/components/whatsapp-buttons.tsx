import { MessageCircle } from 'lucide-react';
import { buttonClass } from '@/components/ui/button';

/**
 * Opens WhatsApp (app or web) with the message pre-filled, in English or Urdu.
 * `onOpen` lets callers record that the clerk dispatched it.
 */
export function WhatsAppButtons({
    links,
    preferred,
    onOpen,
    size = 'sm',
}: {
    links: { en: string; ur: string };
    preferred?: 'en' | 'ur';
    onOpen?: (locale: 'en' | 'ur') => void;
    size?: 'sm' | 'md';
}) {
    const order: ('en' | 'ur')[] = preferred === 'ur' ? ['ur', 'en'] : ['en', 'ur'];

    return (
        <div className="inline-flex items-center gap-1.5">
            {order.map((locale, i) => (
                <a
                    key={locale}
                    href={links[locale]}
                    target="_blank"
                    rel="noopener noreferrer"
                    onClick={() => onOpen?.(locale)}
                    className={buttonClass(i === 0 ? 'primary' : 'secondary', size, i === 0 ? 'bg-emerald-600 hover:bg-emerald-700' : '')}
                >
                    {i === 0 && <MessageCircle className="size-3.5" />}
                    {locale === 'ur' ? <span lang="ur" className="text-[13px] leading-none">اردو</span> : 'English'}
                </a>
            ))}
        </div>
    );
}
