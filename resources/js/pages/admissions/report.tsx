import { Head, Link, router } from '@inertiajs/react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

type Totals = { boys: number; girls: number; total: number };
type Bucket = Totals & { label: string };
type Section = { name: string; rows: ({ class: string } & Totals)[]; totals: Totals };
type BranchReport = { id: number; name: string; sections: Section[]; totals: Totals };
type Trend = { caption: string; buckets: Bucket[]; max: number };

type Props = {
    years: { id: number; name: string }[];
    terms: { id: number; number: number; has_dates: boolean }[];
    branches: { id: number; name: string }[];
    canPickBranch: boolean;
    filters: { period: string; academic_year_id: number | null; term_id: number | null; month: number; from: string; to: string; branch_id: number | null };
    report: {
        period_label: string;
        from: string;
        to: string;
        totals: Totals;
        branches: BranchReport[];
        show_branches: boolean;
        trend: Trend;
        last12: Trend;
        missing_dates: number;
    } | null;
    error: string | null;
};

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const BAR_AREA = 130; // pixels for the tallest bar

// A column chart made from plain boxes, so no chart library is needed. Boys and girls are stacked.
function BarChart({ trend, title }: { trend: Trend; title: string }) {
    const px = (n: number) => Math.round((n / trend.max) * BAR_AREA);

    return (
        <div className="rounded-lg border p-4">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-semibold">{title}</h3>
                    <p className="text-xs text-muted-foreground">{trend.caption}</p>
                </div>
                <div className="flex items-center gap-3 text-xs">
                    <span className="flex items-center gap-1">
                        <span className="inline-block size-2.5 rounded-sm bg-blue-500" /> Boys
                    </span>
                    <span className="flex items-center gap-1">
                        <span className="inline-block size-2.5 rounded-sm bg-pink-500" /> Girls
                    </span>
                </div>
            </div>

            <div className="overflow-x-auto">
                <div className="flex items-end gap-1" style={{ minWidth: trend.buckets.length * 26 }}>
                    {trend.buckets.map((b, i) => (
                        <div
                            key={i}
                            className="flex flex-1 flex-col items-center justify-end"
                            style={{ height: BAR_AREA + 40 }}
                            title={`${b.label}: ${b.total} (boys ${b.boys}, girls ${b.girls})`}
                        >
                            <span className="text-[10px] leading-none text-muted-foreground">{b.total || ''}</span>
                            <div className="mt-0.5 flex w-full max-w-8 flex-col justify-end">
                                <div className="w-full bg-pink-500" style={{ height: px(b.girls) }} />
                                <div className="w-full bg-blue-500" style={{ height: px(b.boys) }} />
                            </div>
                            <span className="mt-1 border-t pt-1 text-[10px] leading-none text-muted-foreground">{b.label}</span>
                        </div>
                    ))}
                </div>
            </div>
        </div>
    );
}

function ThreeCells({ t }: { t: Totals }) {
    return (
        <>
            <TableCell className="text-right">{t.boys}</TableCell>
            <TableCell className="text-right">{t.girls}</TableCell>
            <TableCell className="text-right">{t.total}</TableCell>
        </>
    );
}

export default function AdmissionReport({ years, terms, branches, canPickBranch, filters, report, error }: Props) {
    // Every filter change asks Laravel for a fresh preview.
    function apply(next: Record<string, string>) {
        const merged: Record<string, string> = {
            period: filters.period,
            academic_year_id: String(filters.academic_year_id ?? ''),
            term_id: String(filters.term_id ?? ''),
            month: String(filters.month),
            from: filters.from,
            to: filters.to,
            branch_id: String(filters.branch_id ?? ''),
            ...next,
        };

        // A different year has different terms, so the term starts again.
        if (next.academic_year_id) merged.term_id = '';

        const params: Record<string, string> = {};
        Object.entries(merged).forEach(([k, v]) => v && (params[k] = v));

        router.get('/admissions/report', params, { preserveState: true, preserveScroll: true, replace: true });
    }

    function download() {
        const params = new URLSearchParams({
            period: filters.period,
            month: String(filters.month),
            from: filters.from,
            to: filters.to,
        });
        if (filters.academic_year_id) params.set('academic_year_id', String(filters.academic_year_id));
        if (filters.term_id) params.set('term_id', String(filters.term_id));
        if (filters.branch_id) params.set('branch_id', String(filters.branch_id));

        // A file download, so a normal browser navigation and not an Inertia visit.
        window.location.href = `/admissions/report/pdf?${params.toString()}`;
    }

    const yearNeeded = filters.period !== 'range';

    return (
        <>
            <Head title="Admissions report" />

            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-xl font-semibold">Admissions report</h1>
                        <p className="text-sm text-muted-foreground">Learners admitted to the school, by period and by class.</p>
                    </div>
                    <div className="flex gap-2">
                        <Button asChild variant="outline">
                            <Link href="/admissions">Back to admissions</Link>
                        </Button>
                        <Button onClick={download} disabled={!report}>
                            Download PDF
                        </Button>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <Select value={filters.period} onValueChange={(v) => apply({ period: v })}>
                        <SelectTrigger className="w-40">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="monthly">Monthly</SelectItem>
                            <SelectItem value="termly">Termly</SelectItem>
                            <SelectItem value="range">Date range</SelectItem>
                        </SelectContent>
                    </Select>

                    {yearNeeded && (
                        <Select value={String(filters.academic_year_id ?? '')} onValueChange={(v) => apply({ academic_year_id: v })}>
                            <SelectTrigger className="w-32">
                                <SelectValue placeholder="Year" />
                            </SelectTrigger>
                            <SelectContent>
                                {years.map((y) => (
                                    <SelectItem key={y.id} value={String(y.id)}>
                                        {y.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}

                    {filters.period === 'monthly' && (
                        <Select value={String(filters.month)} onValueChange={(v) => apply({ month: v })}>
                            <SelectTrigger className="w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {MONTHS.map((m, i) => (
                                    <SelectItem key={m} value={String(i + 1)}>
                                        {m}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}

                    {filters.period === 'termly' && (
                        <Select value={String(filters.term_id ?? '')} onValueChange={(v) => apply({ term_id: v })}>
                            <SelectTrigger className="w-52">
                                <SelectValue placeholder="Term" />
                            </SelectTrigger>
                            <SelectContent>
                                {terms.map((t) => (
                                    <SelectItem key={t.id} value={String(t.id)}>
                                        Term {t.number}
                                        {t.has_dates ? '' : ' (dates not set)'}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}

                    {filters.period === 'range' && (
                        <>
                            <div className="flex items-center gap-2 text-sm">
                                From
                                <Input type="date" className="w-40" value={filters.from} onChange={(e) => e.target.value && apply({ from: e.target.value })} />
                            </div>
                            <div className="flex items-center gap-2 text-sm">
                                To
                                <Input type="date" className="w-40" value={filters.to} onChange={(e) => e.target.value && apply({ to: e.target.value })} />
                            </div>
                        </>
                    )}

                    {canPickBranch && (
                        <Select value={String(filters.branch_id ?? 'all')} onValueChange={(v) => apply({ branch_id: v === 'all' ? '' : v })}>
                            <SelectTrigger className="w-40">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All branches</SelectItem>
                                {branches.map((b) => (
                                    <SelectItem key={b.id} value={String(b.id)}>
                                        {b.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    )}
                </div>

                {error && (
                    <div className="rounded-md border border-destructive/40 p-3 text-sm text-destructive">
                        {error}{' '}
                        {error.includes('Term dates') && (
                            <Link className="underline" href="/academic-years">
                                Open Academic years
                            </Link>
                        )}
                    </div>
                )}

                {report && (
                    <>
                        <div>
                            <h2 className="text-lg font-semibold">{report.period_label}</h2>
                            <p className="text-xs text-muted-foreground">
                                {report.from} to {report.to}
                            </p>
                        </div>

                        <div className="grid grid-cols-3 gap-3">
                            {(
                                [
                                    ['Learners admitted', report.totals.total],
                                    ['Boys', report.totals.boys],
                                    ['Girls', report.totals.girls],
                                ] as const
                            ).map(([label, value]) => (
                                <div key={label} className="rounded-lg border p-4">
                                    <div className="text-3xl font-semibold">{value}</div>
                                    <div className="text-sm text-muted-foreground">{label}</div>
                                </div>
                            ))}
                        </div>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <BarChart title="Trend in this period" trend={report.trend} />
                            <BarChart title="Trend over 12 months" trend={report.last12} />
                        </div>

                        {report.branches.map((b) => (
                            <section key={b.id} className="flex flex-col gap-3">
                                <h3 className="border-b pb-1 text-base font-semibold">{b.name}</h3>

                                {b.sections.length === 0 && <p className="text-sm text-muted-foreground">Nobody was admitted in this period.</p>}

                                {b.sections.map((s) => (
                                    <div key={s.name} className="flex flex-col gap-1">
                                        <div className="text-sm font-medium">{s.name}</div>
                                        <div className="overflow-x-auto rounded-lg border">
                                            <Table>
                                                <TableHeader>
                                                    <TableRow>
                                                        <TableHead>Class</TableHead>
                                                        <TableHead className="text-right">Boys</TableHead>
                                                        <TableHead className="text-right">Girls</TableHead>
                                                        <TableHead className="text-right">Total</TableHead>
                                                    </TableRow>
                                                </TableHeader>
                                                <TableBody>
                                                    {s.rows.map((r) => (
                                                        <TableRow key={r.class}>
                                                            <TableCell className="font-medium">{r.class}</TableCell>
                                                            <ThreeCells t={r} />
                                                        </TableRow>
                                                    ))}
                                                    <TableRow className="bg-muted/50 font-semibold">
                                                        <TableCell>Total {s.name}</TableCell>
                                                        <ThreeCells t={s.totals} />
                                                    </TableRow>
                                                </TableBody>
                                            </Table>
                                        </div>
                                    </div>
                                ))}

                                {b.sections.length > 0 && report.show_branches && (
                                    <div className="overflow-x-auto rounded-lg border">
                                        <Table>
                                            <TableBody>
                                                <TableRow className="bg-muted font-semibold">
                                                    <TableCell>Total {b.name}</TableCell>
                                                    <ThreeCells t={b.totals} />
                                                </TableRow>
                                            </TableBody>
                                        </Table>
                                    </div>
                                )}
                            </section>
                        ))}

                        <div className="flex flex-col gap-1 text-xs text-muted-foreground">
                            <p>
                                Admitted means the learner's admission date falls in the period. The class is the one they were in during the year they were admitted
                                (or their earliest recorded class). Classes that admitted nobody are not listed.
                            </p>
                            {report.missing_dates > 0 && (
                                <p className="text-destructive">
                                    {report.missing_dates} learners in this year's classes have no admission date, so they cannot appear in any period. Add their dates by
                                    editing the learner, or with the import.
                                </p>
                            )}
                        </div>
                    </>
                )}
            </div>
        </>
    );
}

// Add the same breadcrumb pattern you used on the other pages.
