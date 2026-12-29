<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Branch;
use App\Models\ClassRoom;
use App\Models\Enrollment;
use App\Models\LeavingCertificate;
use App\Support\LeavingCertificateDocx;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Kenya Junior School Leaving Certificates, for learners in Grade 9. */
class LeavingCertificateController extends Controller
{
    private const LEVEL = 9; // the grade level these certificates are for

    private const WORDS = [1 => 'ONE', 2 => 'TWO', 3 => 'THREE', 4 => 'FOUR', 5 => 'FIVE', 6 => 'SIX', 7 => 'SEVEN', 8 => 'EIGHT', 9 => 'NINE'];

    public function index(Request $request): Response
    {
        $user = $request->user();

        $years = AcademicYear::orderByDesc('name')->get(['id', 'name', 'is_current']);
        $year = $years->firstWhere('id', (int) $request->query('academic_year_id'))
            ?? $years->firstWhere('is_current', true)
            ?? $years->first();

        $branches = Branch::query()
            ->when($user->branch_id, fn ($q) => $q->where('id', $user->branch_id))
            ->orderBy('name')
            ->get(['id', 'name']);
        $branchId = $request->integer('branch_id') ?: null;
        if ($branchId && ! $branches->contains('id', $branchId)) {
            $branchId = null;
        }

        $classes = $this->gradeNineClasses($user)
            ->when($branchId, fn ($c) => $c->where('branch_id', $branchId))
            ->values();

        $classId = $request->integer('class_id') ?: null;
        if ($classId && ! $classes->contains('id', $classId)) {
            $classId = null;
        }

        $enrollments = Enrollment::query()
            ->where('academic_year_id', $year?->id)
            ->whereIn('class_id', $classId ? [$classId] : $classes->pluck('id'))
            ->whereIn('status', ['active', 'graduated'])
            ->with(['learner', 'classRoom.gradeLevel', 'classRoom.stream', 'activities:id,name'])
            ->get()
            ->filter(fn (Enrollment $e) => $e->learner !== null)
            ->sortBy(fn (Enrollment $e) => $e->learner->full_name)
            ->values();

        $lastIssued = LeavingCertificate::query()
            ->whereIn('learner_id', $enrollments->pluck('learner_id'))
            ->selectRaw('learner_id, max(issued_on) as last_issued')
            ->groupBy('learner_id')
            ->pluck('last_issued', 'learner_id');

        return Inertia::render('certificates/index', [
            'years' => $years,
            'branches' => $branches,
            'classes' => $classes->map(fn (ClassRoom $c) => ['id' => $c->id, 'label' => $c->name.' ('.$c->branch->name.')'])->values(),
            'filters' => ['academic_year_id' => $year?->id, 'branch_id' => $branchId, 'class_id' => $classId],
            'canPickBranch' => $branches->count() > 1,
            'isCurrentYear' => (bool) $year?->is_current,
            'rows' => $enrollments->map(fn (Enrollment $e) => [
                'enrollment_id' => $e->id,
                'full_name' => $e->learner->full_name,
                'admission_number' => $e->learner->admission_number,
                'assessment_number' => $e->learner->assessment_number,
                'kemis_code' => $e->learner->kemis_code,
                'class' => $e->classRoom->name,
                'admission_date' => $e->learner->admission_date?->format('Y-m-d'),
                'grade_joined' => $e->learner->admission_grade,
                'cocurricular' => $this->cocurricular($e),
                'last_issued' => isset($lastIssued[$e->learner_id]) ? Carbon::parse($lastIssued[$e->learner_id])->format('d/m/Y') : null,
            ])->values(),
            'defaults' => [
                'school_name' => config('school.name'),
                'principal_name' => config('school.principal'),
                'course' => config('school.leaving_course'),
                'today' => now()->toDateString(),
            ],
        ]);
    }

    public function generate(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'left_on' => ['required', 'date'],
            'issued_on' => ['required', 'date'],
            'school_name' => ['required', 'string', 'max:150'],
            'principal_name' => ['nullable', 'string', 'max:150'],
            'course' => ['required', 'string', 'max:100'],
            'learners' => ['required', 'array', 'min:1', 'max:200'],
            'learners.*.enrollment_id' => ['required', 'integer'],
            'learners.*.admission_date' => ['nullable', 'date', 'before_or_equal:today'],
            'learners.*.grade_joined' => ['nullable', 'string', 'max:50'],
            'learners.*.ability' => ['nullable', 'string', 'max:100'],
            'learners.*.conduct' => ['nullable', 'string', 'max:150'],
            'learners.*.cocurricular' => ['nullable', 'string', 'max:200'],
        ], [
            'learners.*.admission_date.before_or_equal' => 'An enrolled-on date is in the future.',
        ]);

        $ids = array_values(array_unique(array_column($data['learners'], 'enrollment_id')));

        // Only Grade 9 learners of this year, in classes this user is allowed to see.
        $enrollments = Enrollment::query()
            ->whereIn('id', $ids)
            ->where('academic_year_id', $data['academic_year_id'])
            ->whereIn('status', ['active', 'graduated'])
            ->whereIn('class_id', $this->gradeNineClasses($user)->pluck('id'))
            ->with(['learner', 'classRoom.gradeLevel', 'classRoom.stream', 'classRoom.branch', 'activities:id,name'])
            ->get()
            ->keyBy('id');

        if ($enrollments->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'learners' => 'Some of the selected learners are not Grade 9 learners that you can issue certificates for.',
            ]);
        }

        $left = Carbon::parse($data['left_on']);
        $issued = Carbon::parse($data['issued_on']);
        $certificates = [];

        foreach ($data['learners'] as $row) {
            $e = $enrollments[$row['enrollment_id']];
            $l = $e->learner;

            $enrolled = ! empty($row['admission_date']) ? Carbon::parse($row['admission_date']) : $l->admission_date;

            if ($enrolled && $l->date_of_birth && $enrolled->lt($l->date_of_birth)) {
                throw ValidationException::withMessages(['learners' => "The enrolled-on date for {$l->full_name} is before their date of birth."]);
            }
            if ($enrolled && $enrolled->gt($left)) {
                throw ValidationException::withMessages(['learners' => "The enrolled-on date for {$l->full_name} is after the date they left."]);
            }

            $certificates[] = [
                'enrollment' => $e,
                'enrolled' => $enrolled,
                'grade_joined' => trim((string) ($row['grade_joined'] ?? '')) ?: $l->admission_grade,
                'ability' => $row['ability'] ?? '',
                'conduct' => $row['conduct'] ?? '',
                'cocurricular' => $row['cocurricular'] ?? '',
            ];
        }

        // Keep what was typed on the learner's record, so it never has to be typed again.
        DB::transaction(function () use ($certificates, $left, $issued, $data, $user) {
            foreach ($certificates as $c) {
                /** @var Enrollment $e */
                $e = $c['enrollment'];
                $l = $e->learner;

                $changes = [];
                if ($c['enrolled'] && ! $l->admission_date) {
                    $changes['admission_date'] = $c['enrolled']->toDateString();
                }
                if ($c['grade_joined'] && $c['grade_joined'] !== $l->admission_grade) {
                    $changes['admission_grade'] = $c['grade_joined'];
                }
                if ($changes) {
                    $l->update($changes);
                }

                LeavingCertificate::create([
                    'learner_id' => $l->id,
                    'enrollment_id' => $e->id,
                    'issued_on' => $issued->toDateString(),
                    'left_on' => $left->toDateString(),
                    'issued_by' => $user->id,
                    'details' => [
                        'school' => $data['school_name'],
                        'principal' => $data['principal_name'] ?? null,
                        'course' => $data['course'],
                        'enrolled_on' => $c['enrolled']?->toDateString(),
                        'grade_joined' => $c['grade_joined'],
                        'ability' => $c['ability'],
                        'conduct' => $c['conduct'],
                        'cocurricular' => $c['cocurricular'],
                    ],
                ]);
            }
        });

        $file = (new LeavingCertificateDocx())->build(array_map(function ($c) use ($left, $issued, $data) {
            $e = $c['enrollment'];
            $l = $e->learner;

            return [
                'name' => $l->full_name,
                'adm_no' => $l->admission_number,
                'upi' => $l->kemis_code,
                'assessment_no' => $l->assessment_number,
                'dob' => $l->date_of_birth,
                'school' => $data['school_name'],
                'enrolled' => $c['enrolled'],
                'grade_joined' => $c['grade_joined'],
                'left' => $left,
                'leaving_grade' => $this->gradeWord($e->classRoom->gradeLevel->name),
                'course' => $data['course'],
                'ability' => $c['ability'],
                'conduct' => $c['conduct'],
                'cocurricular' => $c['cocurricular'],
                'principal' => $data['principal_name'] ?? '',
                'issued' => $issued,
            ];
        }, $certificates));

        $first = $certificates[0]['enrollment'];
        $label = count($certificates) === 1 ? $first->learner->full_name : $first->classRoom->branch->name.' '.count($certificates).' learners';
        $year = AcademicYear::find($data['academic_year_id'])?->name;
        $filename = Str::slug("leaving certificates {$label} {$year}").'.docx';

        return response()->download($file, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    /** Grade 9 classes this user may see, with their branch and stream loaded. */
    private function gradeNineClasses($user)
    {
        return ClassRoom::query()
            ->visibleTo($user)
            ->whereHas('gradeLevel', fn ($q) => $q->where('level', self::LEVEL))
            ->with(['gradeLevel:id,name,level', 'stream:id,name', 'branch:id,name'])
            ->get()
            ->sortBy([
                fn ($a, $b) => $a->branch->name <=> $b->branch->name,
                fn ($a, $b) => $a->stream->name <=> $b->stream->name,
            ])
            ->values();
    }

    /** "ACTIVELY PARTICIPATED IN SOCCER AND TAEKWONDO", or nothing when no activity is recorded. */
    private function cocurricular(Enrollment $e): string
    {
        $names = $e->activities->pluck('name')->map(fn ($n) => mb_strtoupper($n))->values();

        if ($names->isEmpty()) {
            return '';
        }

        $list = $names->count() === 1
            ? $names->first()
            : $names->slice(0, -1)->implode(', ').' AND '.$names->last();

        return 'ACTIVELY PARTICIPATED IN '.$list;
    }

    /** "Grade 9" becomes "NINE", as the certificate is written. Anything else is printed as it is named. */
    private function gradeWord(string $name): string
    {
        if (preg_match('/^grade\s+(\d+)$/i', $name, $m) && isset(self::WORDS[(int) $m[1]])) {
            return self::WORDS[(int) $m[1]];
        }

        return mb_strtoupper($name);
    }
}
