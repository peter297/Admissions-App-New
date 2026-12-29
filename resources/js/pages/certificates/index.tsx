import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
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
import { useCan } from '@/hooks/use-can';

type Row = {
    enrollment_id: number;
    full_name: string;
    admission_number: string;
    assessment_number: string | null;
    kemis_code: string | null;
    class: string;
    admission_date: string | null;
    grade_joined: string | null;
    cocurricular: string;
    last_issued: string | null;
};

type Props = {
    years: { id: number; name: string }[];
    branches: { id: number; name: string }[];
    classes: { id: number; label: string }[];
    filters: { academic_year_id: number | null; branch_id: number | null; class_id: number | null };
    canPickBranch: boolean;
    isCurrentYear: boolean;
    rows: Row[];
    defaults: { school_name: string; principal_name: string; course: string; today: string };
};

type Edit = { admission_date: string; grade_joined: string; ability: string; conduct: string; cocurricular: string };

const NONE = 'none';
const ABILITIES = ['ABOVE AVERAGE', 'AVERAGE', 'BELOW AVERAGE'];
const DEFAULT_CONDUCT = 'A WELL-BEHAVED LEARNER';

/* The part that holds what you type. It is rebuilt whenever the list of learners changes (see "key" below). */
function Editor({ rows, filters, defaults, isCurrentYear }: Pick<Props, 'rows' | 'filters' | 'defaults' | 'isCurrentYear'>) {
    const can = useCan();

    const [selected, setSelected] = useState<number[]>(rows.map((r) => r.enrollment_id));
    const [edits, setEdits] = useState<Record<number, Edit>>(() =>
        Object.fromEntries(
            rows.map((r) => [
                r.enrollment_id,
                {
                    admission_date: r.admission_date ?? '',
                    grade_joined: r.grade_joined ?? '',
                    ability: '',
                    conduct: DEFAULT_CONDUCT,
                    cocurricular: r.cocurricular,
                },
            ]),
        ),
    );
    const [details, setDetails] = useState({
        left_on: defaults.today,
        issued_on: defaults.today,
        school_name: defaults.school_name,
        principal_name: defaults.principal_name,
        course: defaults.course,
    });
    const [bulk, setBulk] = useState({ ability: '', conduct: '' });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const allSelected = rows.length > 0 && selected.length === rows.length;

    function setField(id: number, key: keyof Edit, value: string) {
        setEdits((prev) => ({ ...prev, [id]: { ...prev[id], [key]: value } }));
    }

    function toggle(id: number, checked: boolean) {
        setSelected((prev) => (checked ? [...prev, id] : prev.filter((x) => x !== id)));
    }

    // Set the same academic ability and conduct for every selected learner in one go.
    function applyToSelected() {
        setEdits((prev) => {
            const next = { ...prev };
            selected.forEach((id) => {
                next[id] = {
                    ...next[id],
                    ability: bulk.ability || next[id].ability,
                    conduct: bulk.conduct.trim() || next[id].conduct,
                };
            });
            return next;
        });
    }

    async function generate() {
        setBusy(true);
        setError(null);

        try {
            // A file download from a form with many fields: send it as JSON and save the reply.
            const token = decodeURIComponent(
                document.cookie
                    .split('; ')
                    .find((c) => c.startsWith('XSRF-TOKEN='))
                    ?.split('=')[1] ?? '',
            );

            const res = await fetch('/certificates/generate', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
                body: JSON.stringify({
                    academic_year_id: filters.academic_year_id,
                    ...details,
                    learners: rows
                        .filter((r) => selected.includes(r.enrollment_id))
                        .map((r) => ({ enrollment_id: r.enrollment_id, ...edits[r.enrollment_id] })),
                }),
            });

            if (!res.ok) {
                const body = await res.json().catch(() => null);
                const first = body?.errors ? (Object.values(body.errors).flat()[0] as string) : body?.message;
                setError(first ?? 'The certificates could not be created.');
                return;
            }

            const name = /filename="?([^";]+)"?/i.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? 'leaving-certificates.docx';
            const url = URL.createObjectURL(await res.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = name;
            link.click();
            URL.revokeObjectURL(url);

            // Refresh "last issued" and the dates and grades that were saved on the learners.
            router.reload({ only: ['rows'] });
        } catch {
            setError('The certificates could not be created. Check your connection and try again.');
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="flex flex-col gap-4">
            {/* Details printed on every certificate */}
            <div className="grid gap-4 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-3">
                <div className="flex flex-col gap-2">
                    <Label>Date left</Label>
                    <Input type="date" value={details.left_on} onChange={(e) => setDetails({ ...details, left_on: e.target.value })} />
                </div>
                <div className="flex flex-col gap-2">
                    <Label>Date of issue</Label>
                    <Input type="date" value={details.issued_on} onChange={(e) => setDetails({ ...details, issued_on: e.target.value })} />
                </div>
                <div className="flex flex-col gap-2">
                    <Label>Course completed</Label>
                    <Input value={details.course} onChange={(e) => setDetails({ ...details, course: e.target.value })} />
                </div>
                <div className="flex flex-col gap-2">
                    <Label>School name</Label>
                    <Input value={details.school_name} onChange={(e) => setDetails({ ...details, school_name: e.target.value })} />
                </div>
                <div className="flex flex-col gap-2">
                    <Label>Principal's name</Label>
                    <Input value={details.principal_name} onChange={(e) => setDetails({ ...details, principal_name: e.target.value })} />
                </div>
            </div>

            {/* Same ability and conduct for everyone selected */}
            <div className="flex flex-wrap items-end gap-3 rounded-lg border p-4">
                <div className="flex flex-col gap-2">
                    <Label>Academic ability, for all selected</Label>
                    <Select value={bulk.ability || NONE} onValueChange={(v) => setBulk({ ...bulk, ability: v === NONE ? '' : v })}>
                        <SelectTrigger className="w-52">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={NONE}>Leave as it is</SelectItem>
                            {ABILITIES.map((a) => (
                                <SelectItem key={
                                    a} value={a}>
                                    {a}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
                <div className="flex flex-col gap-2">
                    <Label>Conduct, for all selected</Label>
                    <Input
                        className="w-72"
                        placeholder="Leave empty to keep each one"
                        value={bulk.conduct}
                        onChange={(e) => setBulk({ ...bulk, conduct: e.target.value })}
                    />
                </div>
                <Button variant="outline" onClick={applyToSelected} disabled={selected.length === 0 || (!bulk.ability && !bulk.conduct.trim())}>
                    Apply to selected
                </Button>
            </div>

            <div className="overflow-x-auto rounded-lg border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead className="w-10">
                                <Checkbox
                                    checked={allSelected}
                                    onCheckedChange={(c) => setSelected(c === true ? rows.map((r) => r.enrollment_id) : [])}
                                    aria-label="Select all"
                                />
                            </TableHead>
                            <TableHead className="w-12">No.</TableHead>
                            <TableHead>Learner</TableHead>
                            <TableHead>Adm. No.</TableHead>
                            <TableHead>Enrolled on</TableHead>
                            <TableHead>Grade joined</TableHead>
                            <TableHead>Academic ability</TableHead>
                            <TableHead>Conduct</TableHead>
                            <TableHead>Co-curricular</TableHead>
                            <TableHead>Last issued</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {rows.map((r, i) => {
                            const e = edits[r.enrollment_id];
                            const missing = [!r.kemis_code && 'UPI', !r.assessment_number && 'assessment no.'].filter(Boolean);

                            return (
                                <TableRow key={r.enrollment_id}>
                                    <TableCell>
                                        <Checkbox
                                            checked={selected.includes(r.enrollment_id)}
                                            onCheckedChange={(c) => toggle(r.enrollment_id, c === true)}
                                            aria-label={`Select ${r.full_name}`}
                                        />
                                    </TableCell>
                                    <TableCell className="text-muted-foreground">{i + 1}</TableCell>
                                    <TableCell className="min-w-56">
                                        <div className="font-medium">{r.full_name}</div>
                                        <div className="text-xs text-muted-foreground">
                                            {r.class} · UPI {r.kemis_code ?? '-'} · Assessment {r.assessment_number ?? '-'}
                                        </div>
                                        {missing.length > 0 && (
                                            <div className="text-xs text-destructive">
                                                Missing {missing.join(' and ')}: the certificate will have a blank line.{' '}
                                                {isCurrentYear && can('learners.edit') && (
                                                    <Link className="underline" href={`/enrollments/${r.enrollment_id}/edit`}>
                                                        Edit learner
                                                    </Link>
                                                )}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell>{r.admission_number}</TableCell>
                                    <TableCell>
                                        <Input
                                            type="date"
                                            className="w-40"
                                            value={e.admission_date}
                                            onChange={(ev) => setField(r.enrollment_id, 'admission_date', ev.target.value)}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <Input
                                            className="w-32"
                                            placeholder="e.g. FOUR"
                                            value={e.grade_joined}
                                            onChange={(ev) => setField(r.enrollment_id, 'grade_joined', ev.target.value)}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <Select
                                            value={e.ability || NONE}
                                            onValueChange={(v) => setField(r.enrollment_id, 'ability', v === NONE ? '' : v)}
                                        >
                                            <SelectTrigger className="w-44">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value={NONE}>Not set</SelectItem>
                                                {ABILITIES.map((a) => (
                                                    <SelectItem key={a} value={a}>
                                                        {a}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </TableCell>
                                    <TableCell>
                                        <Input
                                            className="w-56"
                                            value={e.conduct}
                                            onChange={(ev) => setField(r.enrollment_id, 'conduct', ev.target.value)}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <Input
                                            className="w-64"
                                            placeholder="Blank line if empty"
                                            value={e.cocurricular}
                                            onChange={(ev) => setField(r.enrollment_id, 'cocurricular', ev.target.value)}
                                        />
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">{r.last_issued ?? '-'}</TableCell>
                                </TableRow>
                            );
                        })}

                        {rows.length === 0 && (
                            <TableRow>
                                <TableCell colSpan={10} className="py-8 text-center text-muted-foreground">
                                    No Grade 9 learners found for this selection.
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>

            {error && <div className="rounded-md border border-destructive/40 p-3 text-sm text-destructive">{error}</div>}

            <div className="flex flex-wrap items-center gap-3">
                <Button onClick={generate} disabled={busy || selected.length === 0}>
                    {busy ? 'Creating...' : `Generate certificates (${selected.length})`}
                </Button>
                <p className="text-sm text-muted-foreground">
                    You get one Word file with a certificate on each page. Print it, or save it as a PDF from Word. The enrolled-on
                    date and grade joined are saved on each learner for next time.
                </p>
            </div>
        </div>
    );
}

export default function CertificatesIndex(props: Props) {
    const { years, branches, classes, filters, canPickBranch, rows } = props;

    // Year, branch and class change which learners are listed, so they go back to Laravel.
    function apply(next: Record<string, string>) {
        const merged: Record<string, string> = {
            academic_year_id: String(filters.academic_year_id ?? ''),
            branch_id: String(filters.branch_id ?? ''),
            class_id: String(filters.class_id ?? ''),
            ...next,
        };
        if (next.branch_id !== undefined) merged.class_id = ''; // a different branch has different classes

        const params: Record<string, string> = {};
        Object.entries(merged).forEach(([k, v]) => v && (params[k] = v));

        router.get('/certificates', params, { preserveState: true, preserveScroll: true, replace: true });
    }

    return (
        <>
            <Head title="Leaving certificates" />

            <div className="flex flex-col gap-4 p-4">
                <div>
                    <h1 className="text-xl font-semibold">Leaving certificates</h1>
                    <p className="text-sm text-muted-foreground">Kenya Junior School Leaving Certificate, for Grade 9 learners.</p>
                </div>

                <div className="flex flex-wrap items-center gap-3">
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

                    <Select value={String(filters.class_id ?? 'all')} onValueChange={(v) => apply({ class_id: v === 'all' ? '' : v })}>
                        <SelectTrigger className="w-64">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Grade 9 classes</SelectItem>
                            {classes.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {/* Rebuilt whenever the list changes, so what you typed always belongs to the learners shown. */}
                <Editor key={`${filters.academic_year_id}-${filters.branch_id}-${filters.class_id}`} {...props} />
            </div>
        </>
    );
}

// Add the same breadcrumb pattern you used on the other pages.
