import { Head, Link, router } from '@inertiajs/react';
import { MessageCircle } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button, ButtonLink } from '@/components/ui/button';
import { Card, CardHeader, EmptyState, PageHeader, Stat } from '@/components/ui/card';
import { DateInput } from '@/components/ui/date-input';
import { Table, Td, Th } from '@/components/ui/table';
import { date as fmtDate, phoneDisplay } from '@/lib/format';
import { u } from '@/lib/utils';

interface Props {
    date: string;
    closed: string | null;
    sections: { section_id: number; name: string; class_teacher: string | null; strength: number; taken: boolean; taken_by: string | null; present: number | null; absent: number | null; late: number | null; leave: number | null }[];
    absentees: { id: number; status: 'absent' | 'late' | 'leave'; student: string; class: string; family_id: number; father_name: string; phone: string; alert_sent: boolean }[];
    can_queue_alerts: boolean;
}

const TONE = { absent: 'rose', late: 'amber', leave: 'sky' } as const;

export default function AttendanceReport({ date, closed, sections, absentees, can_queue_alerts }: Props) {
    const taken = sections.filter((s) => s.taken);
    const strength = sections.reduce((n, s) => n + s.strength, 0);
    const present = taken.reduce((n, s) => n + (s.present ?? 0) + (s.late ?? 0), 0);
    const marked = taken.reduce((n, s) => n + s.strength, 0);
    const absentCount = absentees.filter((a) => a.status === 'absent').length;

    return (
        <>
            <Head title="Attendance report" />
            <PageHeader
                title="Attendance report"
                description={`${fmtDate(date)}${closed ? ` · ${closed}` : ''}`}
                actions={
                    <>
                        <div className="w-40">
                            <DateInput value={date} onChange={(v) => router.get(u('attendance/report'), { date: v }, { preserveScroll: true })} aria-label="Date" />
                        </div>
                        <ButtonLink href={u('attendance')}>Take roll call</ButtonLink>
                    </>
                }
            />

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label="Classes marked" value={`${taken.length} / ${sections.length}`} tone={taken.length === sections.length ? 'good' : 'warn'} />
                <Stat label="Present" value={marked ? `${Math.round((present / marked) * 100)}%` : '—'} hint={`${present} of ${marked} marked`} />
                <Stat label="Absent" value={absentCount} tone={absentCount ? 'bad' : 'good'} />
                <Stat label="Enrolled" value={strength} />
            </div>

            <div className="grid gap-4 lg:grid-cols-5">
                <Card className="lg:col-span-3">
                    <CardHeader title="Classes" />
                    <Table>
                        <thead>
                            <tr>
                                <Th>Class</Th>
                                <Th>Class teacher</Th>
                                <Th align="right">Strength</Th>
                                <Th align="right">Present</Th>
                                <Th align="right">Absent</Th>
                                <Th align="right">Late</Th>
                                <Th>Marked by</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {sections.map((s) => (
                                <tr key={s.section_id} className={s.taken ? undefined : 'bg-amber-50/40'}>
                                    <Td className="font-medium text-slate-900">{s.name}</Td>
                                    <Td className="text-slate-500">{s.class_teacher}</Td>
                                    <Td align="right">{s.strength}</Td>
                                    <Td align="right">{s.taken ? s.present : '—'}</Td>
                                    <Td align="right" className={s.absent ? 'font-medium text-rose-700' : undefined}>
                                        {s.taken ? s.absent : '—'}
                                    </Td>
                                    <Td align="right">{s.taken ? s.late : '—'}</Td>
                                    <Td>{s.taken ? <span className="text-slate-500">{s.taken_by}</span> : <Badge tone="amber">Not marked</Badge>}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </Table>
                </Card>

                <Card className="lg:col-span-2">
                    <CardHeader
                        title="Absent, late and on leave"
                        actions={
                            can_queue_alerts &&
                            absentCount > 0 && (
                                <Button size="sm" onClick={() => router.post(u('fees/whatsapp/queue'), { kind: 'absence_alerts', date })}>
                                    <MessageCircle className="size-3.5" /> Queue absence alerts
                                </Button>
                            )
                        }
                    />
                    {absentees.length === 0 ? (
                        <EmptyState title="Everyone marked is present" />
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {absentees.map((a) => (
                                <li key={a.id} className="flex items-center justify-between gap-2 px-4 py-2 text-[13px]">
                                    <span className="min-w-0">
                                        <span className="block font-medium text-slate-900">
                                            {a.student} <span className="font-normal text-slate-500">· {a.class}</span>
                                        </span>
                                        <Link href={u(`families/${a.family_id}`)} className="text-[12px] text-slate-500 hover:underline">
                                            {a.father_name} · {phoneDisplay(a.phone)}
                                        </Link>
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1.5">
                                        {a.alert_sent && <Badge tone="emerald">Alert sent</Badge>}
                                        <Badge tone={TONE[a.status]}>{a.status}</Badge>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </>
    );
}
