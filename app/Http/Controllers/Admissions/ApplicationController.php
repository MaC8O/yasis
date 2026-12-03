<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationDocument;
use App\Models\AdmissionApplicationSignoff;
use App\Models\AdmissionPeriod;
use App\Models\User;
use App\Services\AuditService;
use App\Support\Admissions\ApplicationForm;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * The applications list (R1): the Registrar's, read-only for the Principal, the VP and (to sign their
 * Part V box, R2) the Treasurer. Religion,
 * denomination, baptism date, ethnicity, blood type and NRC (and item 2.6's documents, which show
 * religion) are shown only to the Registrar and the Principal, and never in the CSV.
 */
class ApplicationController extends Controller
{
    public static function seesSensitive(User $user): bool
    {
        return $user->hasAnyRole(['registrar', 'principal']);
    }

    public function index(Request $request)
    {
        $periods = AdmissionPeriod::with('academicYear')->orderByDesc('opens_at')->get();
        $period = $periods->firstWhere('id', $request->integer('period'))
            ?? $periods->first(fn ($p) => $p->isOpen()) ?? $periods->first();

        $all = $period ? $period->applications()->with(['gradeLevel', 'contacts'])->orderByDesc('sequence')->get() : collect();
        $duplicates = $this->duplicateIds($all);
        $search = trim((string) $request->input('q'));

        $applications = $all
            ->when($request->filled('grade'), fn ($c) => $c->where('grade_level_id', $request->integer('grade')))
            ->when($request->filled('status'), fn ($c) => $c->where('status', $request->input('status')))
            ->when($search !== '', fn ($c) => $c->filter(fn (AdmissionApplication $a) => str_contains(mb_strtolower($a->reference.' '.$a->student_name.' '.$a->student_name_my), mb_strtolower($search))))
            ->values();

        return view('admissions.applications.index', [
            'role' => $request->user()->getRoleNames()->first(),
            'periods' => $periods,
            'period' => $period,
            'applications' => $applications,
            'total' => $all->count(),
            'perGrade' => $all->groupBy('grade_level_id')->map(fn ($g) => ['grade' => $g->first()->gradeLevel, 'count' => $g->count()])->sortBy(fn ($r) => $r['grade']->sort_order)->values(),
            'duplicates' => $duplicates,
            'filters' => ['grade' => $request->input('grade'), 'status' => $request->input('status'), 'q' => $search],
            'canManagePeriods' => $request->user()->hasAnyRole(['registrar', 'admin']),
        ]);
    }

    public function show(Request $request, AdmissionApplication $application)
    {
        $application->load(['period.academicYear', 'gradeLevel', 'contacts', 'checklist', 'documents', 'events.actor', 'signoffs.signer', 'convertedStudent']);
        $user = $request->user();
        $sensitive = self::seesSensitive($user);
        $open = ! $application->isConverted();
        $signoffs = $application->signoffs->keyBy('box');
        $signable = $open && $application->status === AdmissionApplication::UNDER_REVIEW
            ? collect(AdmissionApplicationSignoff::BOXES)->filter(fn ($b, $box) => $user->hasRole($b['role']) && ! $signoffs->has($box))
            : collect();
        $siblings = $application->period->applications()->whereKeyNot($application->id)->get(['id', 'reference', 'student_name', 'date_of_birth']);
        $duplicates = $siblings->filter(fn ($a) => $a->date_of_birth->isSameDay($application->date_of_birth)
            && AdmissionApplication::normalizedName($a->student_name) === AdmissionApplication::normalizedName($application->student_name))->values();

        return response()->view('admissions.applications.show', [
            'role' => $request->user()->getRoleNames()->first(),
            'application' => $application,
            'sensitive' => $sensitive,
            'documents' => $application->documents->filter(fn ($d) => $sensitive || ! $d->isSensitive())->values(),
            'hiddenDocuments' => $sensitive ? 0 : $application->documents->filter->isSensitive()->count(),
            'duplicates' => $duplicates,
            'signoffs' => $signoffs,
            'signable' => $signable,
            'canStart' => $open && $user->hasRole('registrar') && $application->status === AdmissionApplication::SUBMITTED,
            'canDecide' => $open && $user->hasRole('principal') && $application->status === AdmissionApplication::UNDER_REVIEW,
            'registrarSigned' => $signoffs->has('registrar'),
            'canReturn' => $open && $user->hasAnyRole(['registrar', 'principal']) && $application->status === AdmissionApplication::WITHHELD,
            'canConvert' => $open && $user->hasRole('registrar') && $application->status === AdmissionApplication::GRANTED,
        ])->header('Cache-Control', 'no-store, private, max-age=0');
    }

    /** The only way to read an application document. Permission is checked on every request. */
    public function document(Request $request, AdmissionApplication $application, AdmissionApplicationDocument $document, AuditService $audit)
    {
        abort_unless($document->admission_application_id === $application->id && ! $document->removed_at, 404);
        abort_if($document->isSensitive() && ! self::seesSensitive($request->user()), 403);

        $disk = Storage::disk(AdmissionApplicationDocument::DISK);
        abort_unless($disk->exists($document->stored_path), 404, 'The file for this document is missing.');

        $audit->log($request->user(), 'Downloaded application document', 'AdmissionApplication', $application->id, ['item' => $document->item_code, 'document_id' => $document->id]);

        return $disk->download($document->stored_path, $document->original_name, [
            'Content-Type' => $document->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /** CSV of a period's applications, without the sensitive fields. */
    public function export(Request $request, AdmissionPeriod $period, AuditService $audit)
    {
        $applications = $period->applications()->with(['gradeLevel', 'contacts', 'checklist'])->orderBy('sequence')->get();
        $duplicates = $this->duplicateIds($applications);
        $audit->log($request->user(), 'Exported applications', 'AdmissionPeriod', $period->id, ['rows' => $applications->count()]);

        $columns = ['Reference', 'Status', 'Submitted', 'Grade', 'Name (English)', 'Name (Myanmar)', 'Date of birth', 'Gender', 'Nationality',
            'New or returning', 'Last school', 'Last attended YAS', 'Father', 'Father phone', 'Father e-mail', 'Mother', 'Mother phone', 'Mother e-mail',
            'Other guardian', 'Other guardian phone', 'Main contact', 'Will bring', 'Possible duplicate'];
        $name = 'applications-'.$period->referenceYear().'-'.now()->format('Ymd-Hi').'.csv';

        return response()->streamDownload(function () use ($applications, $columns, $duplicates) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel reads the Myanmar names
            fputcsv($out, $columns);
            foreach ($applications as $a) {
                $c = fn (string $role, string $field) => $a->contacts->firstWhere('role', $role)?->{$field};
                fputcsv($out, array_map([$this, 'cell'], [
                    $a->reference, $a->status, $a->submitted_at->format('Y-m-d H:i'), $a->gradeLevel?->name, $a->student_name, $a->student_name_my,
                    $a->date_of_birth->format('Y-m-d'), $a->gender, $a->nationality, ApplicationForm::APPLICANT_TYPES[$a->applicant_type] ?? $a->applicant_type,
                    $a->last_school, $a->last_attended_yas,
                    $c('father', 'name'), $c('father', 'phone'), $c('father', 'email'), $c('mother', 'name'), $c('mother', 'phone'), $c('mother', 'email'),
                    $c('other', 'name'), $c('other', 'phone'), $a->contacts->firstWhere('is_main', true)?->roleLabel(),
                    $a->checklist->where('will_bring', true)->pluck('item_code')->implode(' '),
                    $duplicates->contains($a->id) ? 'Yes' : '',
                ]));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store, max-age=0']);
    }

    /** A cell that a spreadsheet won't run as a formula. */
    public function cell($value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** Applications with the same child name and date of birth in the period. */
    private function duplicateIds(Collection $applications): Collection
    {
        return $applications->groupBy(fn ($a) => AdmissionApplication::normalizedName($a->student_name).'|'.$a->date_of_birth->toDateString())
            ->filter(fn ($g) => $g->count() > 1)->flatten()->pluck('id');
    }
}
