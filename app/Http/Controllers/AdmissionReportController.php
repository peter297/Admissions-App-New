<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\Term;
use App\Support\AdmissionsReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AdmissionReportController extends Controller
{
    private const PERIODS = ['monthly' => 'Monthly', 'termly' => 'Termly', 'range' => 'Date range'];

    public function index(Request $request, AdmissionsReport $builder): Response
    {
        $p = $this->params($request);

        $report = null;
        $error = null;

        try {
            [$from, $to, $label] = $this->window($p);
            $report = $builder->build($from, $to, $label, $p['selected']);
        } catch (ValidationException $e) {
            $error = $e->validator->errors()->first();
        }

        return Inertia::render('admissions/report', [
            'years' => $p['years'],
            'terms' => $p['terms']->map(fn (Term $t) => [
                'id' => $t->id,
                'number' => $t->number,
                'has_dates' => $t->start_date && $t->end_date,
            ])->values(),
            'branches' => $p['branches'],
            'canPickBranch' => $p['branches']->count() > 1,
            'filters' => [
                'period' => $p['period'],
                'academic_year_id' => $p['year']?->id,
                'term_id' => $p['term']?->id,
                'month' => $p['month'],
                'from' => $p['from']->toDateString(),
                'to' => $p['to']->toDateString(),
                'branch_id' => $p['branchId'],
            ],
            'report' => $report,
            'error' => $error,
        ]);
    }

    public function pdf(Request $request, AdmissionsReport $builder)
    {
        $p = $this->params($request);
        [$from, $to, $label] = $this->window($p);

        $report = $builder->build($from, $to, $label, $p['selected']);

        $branchLabel = $p['branchId'] ? $p['selected']->first()->name : 'All branches';
        $title = 'Admissions report';
        $subtitle = self::PERIODS[$p['period']].' | '.$label.' | '.$branchLabel;

        return Pdf::loadView('reports.admissions', compact('report', 'title', 'subtitle'))
            ->setPaper('a4', 'portrait')
            ->download(Str::slug("admissions report {$p['period']} {$label} {$branchLabel}").'.pdf');
    }

    /** The first and last day of the period, and a label for it. */
    private function window(array $p): array
    {
        if ($p['period'] === 'termly') {
            $term = $p['term'];
            if (! $term) {
                throw ValidationException::withMessages(['term_id' => 'Choose a term.']);
            }
            if (! $term->start_date || ! $term->end_date) {
                throw ValidationException::withMessages([
                    'term_id' => "Term {$term->number} of {$p['year']->name} has no dates yet. Set them under Academic years, then Term dates.",
                ]);
            }

            return [
                Carbon::parse($term->start_date)->startOfDay(),
                Carbon::parse($term->end_date)->endOfDay(),
                "Term {$term->number}, {$p['year']->name}",
            ];
        }

        if ($p['period'] === 'range') {
            if ($p['from']->gt($p['to'])) {
                throw ValidationException::withMessages(['from' => 'The start date must not be after the end date.']);
            }
            if ($p['from']->diffInDays($p['to']) > 3660) {
                throw ValidationException::withMessages(['from' => 'Choose a range of no more than 10 years.']);
            }

            return [$p['from']->copy()->startOfDay(), $p['to']->copy()->endOfDay(), $p['from']->format('j M Y').' to '.$p['to']->format('j M Y')];
        }

        // Monthly: the academic year is read as the calendar year it is named after.
        if (! $p['year'] || ! ctype_digit($p['year']->name)) {
            throw ValidationException::withMessages([
                'academic_year_id' => 'Monthly reports need an academic year named after its calendar year, such as 2026.',
            ]);
        }

        $first = Carbon::create((int) $p['year']->name, $p['month'], 1)->startOfDay();

        return [$first, $first->copy()->endOfMonth(), $first->format('F Y')];
    }

    /** One place that reads the filters, so the preview and the PDF can never disagree. */
    private function params(Request $request): array
    {
        $user = $request->user();

        $years = AcademicYear::orderByDesc('name')->get(['id', 'name', 'is_current']);
        $year = $years->firstWhere('id', (int) $request->query('academic_year_id'))
            ?? $years->firstWhere('is_current', true)
            ?? $years->first();

        $terms = Term::where('academic_year_id', $year?->id)->orderBy('number')->get();
        $term = $terms->firstWhere('id', (int) $request->query('term_id'))
            ?? $terms->firstWhere('is_current', true)
            ?? $terms->first();

        $period = array_key_exists((string) $request->query('period'), self::PERIODS) ? $request->query('period') : 'monthly';

        $month = (int) $request->query('month');
        $month = ($month >= 1 && $month <= 12) ? $month : (int) now()->month;

        $parse = function (?string $value, CarbonInterface $fallback): CarbonInterface {
            try {
                return $value ? Carbon::createFromFormat('Y-m-d', $value)->startOfDay() : $fallback;
            } catch (\Throwable) {
                return $fallback;
            }
        };

        $branches = Branch::query()
            ->when($user->branch_id, fn ($q) => $q->where('id', $user->branch_id))
            ->orderBy('name')
            ->get(['id', 'name']);

        $branchId = $request->integer('branch_id') ?: null;
        if ($branchId && ! $branches->contains('id', $branchId)) {
            $branchId = null;
        }

        return [
            'years' => $years, 'year' => $year, 'terms' => $terms, 'term' => $term,
            'period' => $period, 'month' => $month,
            'from' => $parse($request->query('from'), Carbon::create(now()->year, 1, 1)->startOfDay()->toMutable()),
            'to' => $parse($request->query('to'), now()->startOfDay()),
            'branches' => $branches, 'branchId' => $branchId,
            'selected' => $branchId ? $branches->where('id', $branchId)->values() : $branches,
        ];
    }
}
