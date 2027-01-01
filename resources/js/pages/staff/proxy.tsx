import { Head, Link, router } from '@inertiajs/react';
import { Printer, X } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, EmptyState, PageHeader } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Select } from '@/components/ui/form';
import { Table, Td, Th } from '@/components/ui/table';
import { date as fmtDate } from '@/lib/format';
import { u } from '@/lib/utils';

interface Slot {
    timetable_entry_id: number;
    period: { id: number; number: number; name: string; starts_at: string; ends_at: string };
    section: string;
    subject: string | null;
    absent_teacher: { id: number; name: string };
    substitute: { id: number; name: string; assignment_id: number } | null;
    free: { id: number; name: string; load: number }[];
}

export default function ProxyBoard({ date, slots, absent }: { date: string; slots: Slot[]; absent: string[] }) {
    const covered = slots.filter((s) => s.substitute).length;

    function assign(slot: Slot, staffId: string) {
        if (!staffId) return;
        router.post(u('proxy'), { date, timetable_entry_id: slot.timetable_entry_id, substitute_staff_id: Number(staffId) }, { preserveScroll: true });
    }

    return (
        <>
            <Head title="Proxy board" />
            <PageHeader
                title="Proxy board"
                description={`${fmtDate(date)} · ${absent.length ? `Away: ${absent.join(', ')}` : 'No teacher marked absent'}`}
                actions={
                    <>
                        <div className="w-40 print:hidden">
                            <DateInput value={date} onChange={(v) => router.get(u('proxy'), { date: v })} aria-label="Date" />
                        </div>
                        <Link href={u(`staff-attendance?date=${date}`)} className="text-[13px] font-medium text-brand-700 hover:underline print:hidden">
                            Staff register
                        </Link>
                        {slots.length > 0 && (
                            <Button variant="secondary" className="print:hidden" onClick={() => window.print()}>
                                <Printer className="size-4" /> Print
                            </Button>
                        )}
                    </>
                }
            />

            {slots.length > 0 && (
                <div className="mb-3 flex items-center gap-2 text-[13px]">
                    <Badge tone={covered === slots.length ? 'emerald' : 'amber'}>
                        {covered} of {slots.length} periods covered
                    </Badge>
                    <span className="text-slate-500">Free teachers with the fewest proxies today are listed first.</span>
                </div>
            )}

            <Card>
                {slots.length === 0 ? (
                    <EmptyState
                        title="No periods need cover"
                        description={absent.length ? 'The absent staff have no timetabled periods today.' : 'Mark absent teachers in the staff register first.'}
                    />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>Period</Th>
                                <Th>Class</Th>
                                <Th>Subject</Th>
                                <Th>Absent teacher</Th>
                                <Th>Cover</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {slots.map((slot) => (
                                <tr key={slot.timetable_entry_id} className={slot.substitute ? undefined : 'bg-amber-50/40'}>
                                    <Td className="whitespace-nowrap">
                                        <span className="font-medium text-slate-900">{slot.period.name}</span>
                                        <span className="block text-[12px] text-slate-500">
                                            {slot.period.starts_at}–{slot.period.ends_at}
                                        </span>
                                    </Td>
                                    <Td className="font-medium">{slot.section}</Td>
                                    <Td>{slot.subject}</Td>
                                    <Td className="text-slate-500">{slot.absent_teacher.name}</Td>
                                    <Td>
                                        {slot.substitute ? (
                                            <span className="inline-flex items-center gap-2">
                                                <Badge tone="emerald">{slot.substitute.name}</Badge>
                                                <button
                                                    className="rounded p-0.5 text-slate-400 hover:bg-slate-100 hover:text-rose-600 print:hidden"
                                                    title="Remove cover"
                                                    onClick={() => router.delete(u(`proxy/${slot.substitute!.assignment_id}`), { preserveScroll: true })}
                                                >
                                                    <X className="size-3.5" />
                                                </button>
                                            </span>
                                        ) : slot.free.length === 0 ? (
                                            <span className="text-[13px] text-rose-600">No teacher free</span>
                                        ) : (
                                            <Select className="h-8 w-56 text-[13px] print:hidden" value="" onChange={(e) => assign(slot, e.target.value)} aria-label={`Cover for ${slot.section} ${slot.period.name}`}>
                                                <option value="">Assign a free teacher…</option>
                                                {slot.free.map((t) => (
                                                    <option key={t.id} value={t.id}>
                                                        {t.name} {t.load ? `(${t.load} proxy today)` : ''}
                                                    </option>
                                                ))}
                                            </Select>
                                        )}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>
        </>
    );
}
