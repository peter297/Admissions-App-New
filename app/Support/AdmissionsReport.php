<?php

namespace App\Support;

use App\Models\AcademicYear;
use App\Models\ClassRoom;
use App\Models\Learner;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Learners admitted to the school in a period.
 *
 * "Admitted" means the learner's admission date falls inside the period. The class is the class
 * the learner was in during the year they were admitted; if that year has no record, their
 * earliest recorded class is used. Learners with no admission date cannot be placed in any
 * period, so they are not counted (the report says how many there are).
 */
class AdmissionsReport
{
    public function build(Carbon $from, Carbon $to, string $periodLabel, Collection $branches): array
    {
        $branchIds = $branches->pluck('id')->all();

        $admitted = $this->admitted($from, $to, $branchIds);

        /* ---- per class ---- */
        $perClass = [];
        foreach ($admitted as $a) {
            $perClass[$a['class_id']] ??= ['boys' => 0, 'girls' => 0, 'total' => 0];
            $perClass[$a['class_id']][$a['gender'] === 'male' ? 'boys' : 'girls']++;
            $perClass[$a['class_id']]['total']++;
        }

        $classesByBranch = ClassRoom::query()
            ->with(['gradeLevel:id,name,level', 'stream:id,name'])
            ->whereIn('branch_id', $branchIds)
            ->get()
            ->groupBy('branch_id');

        $zero = ['boys' => 0, 'girls' => 0, 'total' => 0];
        $grand = $zero;
        $out = [];

        foreach ($branches as $branch) {
            $classes = ($classesByBranch[$branch->id] ?? collect())->sortBy([
                fn ($a, $b) => $a->gradeLevel->level <=> $b->gradeLevel->level,
                fn ($a, $b) => $a->stream->name <=> $b->stream->name,
            ]);

            $sections = [];
            $branchTotals = $zero;

            foreach (LearnerReport::SECTIONS as $section) {
                $rows = [];
                $totals = $zero;

                foreach ($classes->filter(fn ($c) => $c->gradeLevel->level >= $section['from'] && $c->gradeLevel->level <= $section['to']) as $c) {
                    $n = $perClass[$c->id] ?? $zero;
                    if ($n['total'] === 0) {
                        continue; // classes that admitted nobody are not listed
                    }
                    $rows[] = ['class' => $c->name] + $n;
                    foreach ($zero as $k => $_) {
                        $totals[$k] += $n[$k];
                    }
                }

                if ($rows) {
                    $sections[] = ['name' => $section['name'], 'rows' => $rows, 'totals' => $totals];
                    foreach ($zero as $k => $_) {
                        $branchTotals[$k] += $totals[$k];
                    }
                }
            }

            foreach ($zero as $k => $_) {
                $grand[$k] += $branchTotals[$k];
            }
            $out[] = ['id' => $branch->id, 'name' => $branch->name, 'sections' => $sections, 'totals' => $branchTotals];
        }

        /* ---- trend inside the period ---- */
        $trend = $this->trend($from, $to, $admitted);

        /* ---- trend over the last 12 months, ending with the period's last month ---- */
        $start12 = $to->copy()->startOfMonth()->subMonths(11);
        $last12 = $this->admitted($start12, $to->copy()->endOfMonth(), $branchIds);
        $monthly12 = $this->monthly($start12, $to->copy()->startOfMonth(), $last12, true);

        return [
            'period_label' => $periodLabel,
            'from' => $from->format('d/m/Y'),
            'to' => $to->format('d/m/Y'),
            'totals' => $grand,
            'branches' => $out,
            'show_branches' => count($out) > 1,
            'trend' => $trend,
            'last12' => ['caption' => 'Admissions per month, last 12 months', 'buckets' => $monthly12, 'max' => $this->max($monthly12)],
            'missing_dates' => $this->missingDates($branchIds),
        ];
    }

    /** @return Collection<int, array{date: Carbon, gender: string, class_id: int, branch_id: int}> */
    private function admitted(Carbon $from, Carbon $to, array $branchIds): Collection
    {
        $learners = Learner::query()
            ->whereBetween('admission_date', [$from->toDateString(), $to->toDateString()])
            ->with(['enrollments' => fn ($q) => $q
                ->select('id', 'learner_id', 'academic_year_id', 'class_id', 'branch_id')
                ->with('academicYear:id,name')
                ->orderBy('academic_year_id')])
            ->get(['id', 'gender', 'admission_date']);

        return $learners->map(function (Learner $l) {
            // The enrollment of the year the learner was admitted in, else the earliest one.
            $e = $l->enrollments->first(fn ($e) => $e->academicYear?->name === $l->admission_date->format('Y'))
                ?? $l->enrollments->first();

            return $e ? [
                'date' => $l->admission_date,
                'gender' => $l->gender,
                'class_id' => $e->class_id,
                'branch_id' => $e->branch_id,
            ] : null;
        })->filter()->filter(fn ($a) => in_array($a['branch_id'], $branchIds, true))->values();
    }

    /** Buckets: one per day (up to 31 days), per week (up to 120 days), otherwise per month. */
    private function trend(Carbon $from, Carbon $to, Collection $admitted): array
    {
        $days = $from->day;
        if ($days <= 31) {
            $crossesMonth = $from->format('Y-m') !== $to->format('Y-m');
            $buckets = [];
            for ($d = $from->copy(); $d <= $to; $d->addDay()) {
                $buckets[$d->toDateString()] = $this->bucket($d->format($crossesMonth ? 'j/n' : 'j'));
            }
            foreach ($admitted as $a) {
                $this->add($buckets[$a['date']->toDateString()], $a['gender']);
            }
            $caption = 'Admissions per day';
        } elseif ($days <= 120) {
            $buckets = [];
            for ($s = $from->copy(), $i = 0; $s <= $to; $s->addDays(7), $i++) {
                $buckets[$i] = $this->bucket($s->format('j/n'));
            }
            foreach ($admitted as $a) {
                $this->add($buckets[intdiv($from->diffInDays($a['date']), 7)], $a['gender']);
            }
            $caption = 'Admissions per week (each bar starts on the date shown)';
        } else {
            $buckets = $this->monthly($from->copy()->startOfMonth(), $to->copy()->startOfMonth(), $admitted, $from->format('Y') !== $to->format('Y'));
            $caption = 'Admissions per month';
        }

        $buckets = array_values($buckets);

        return ['caption' => $caption, 'buckets' => $buckets, 'max' => $this->max($buckets)];
    }

    private function monthly(Carbon $first, Carbon $last, Collection $admitted, bool $withYear): array
    {
        $buckets = [];
        for ($m = $first->copy(); $m <= $last; $m->addMonth()) {
            $buckets[$m->format('Y-m')] = $this->bucket($m->format($withYear ? 'M y' : 'M'));
        }
        foreach ($admitted as $a) {
            $key = $a['date']->format('Y-m');
            if (isset($buckets[$key])) {
                $this->add($buckets[$key], $a['gender']);
            }
        }

        return array_values($buckets);
    }

    private function bucket(string $label): array
    {
        return ['label' => $label, 'boys' => 0, 'girls' => 0, 'total' => 0];
    }

    private function add(array &$bucket, string $gender): void
    {
        $bucket[$gender === 'male' ? 'boys' : 'girls']++;
        $bucket['total']++;
    }

    private function max(array $buckets): int
    {
        return max(1, ...array_column($buckets, 'total'));
    }

    /** Learners in this year's classes who have no admission date, so they can never appear in this report. */
    private function missingDates(array $branchIds): int
    {
        $current = AcademicYear::where('is_current', true)->pluck('id');

        return Learner::query()
            ->whereNull('admission_date')
            ->whereHas('enrollments', fn ($q) => $q
                ->whereIn('branch_id', $branchIds)
                ->where('status', 'active')
                ->whereIn('academic_year_id', $current))
            ->count();
    }
}
