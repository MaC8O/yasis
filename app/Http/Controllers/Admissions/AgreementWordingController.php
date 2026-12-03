<?php

namespace App\Http\Controllers\Admissions;

use App\Http\Controllers\Controller;
use App\Models\AdmissionPeriod;
use App\Services\Admissions\AgreementWordingService;
use Illuminate\Http\Request;

/**
 * A period's "Agreement wording" page (R4c, section 11.3), for the Registrar and the Admin: add,
 * edit, reorder and remove the Part III statements and edit the Part IV paragraph, in English and
 * Myanmar, with a preview in both languages. Checked and audited by AgreementWordingService.
 */
class AgreementWordingController extends Controller
{
    public function __construct(private AgreementWordingService $wording) {}

    public function edit(Request $request, AdmissionPeriod $period)
    {
        abort_if($period->archived_at, 404);
        $period->load('academicYear');

        return view('admissions.periods.wording', [
            'role' => $request->user()->getRoleNames()->first(),
            'period' => $period,
            // After a refused save, the page shows what was typed, not the saved wording.
            'texts' => [
                'student' => old('student', $period->agreement_texts['student']),
                'parent' => old('parent', $period->agreement_texts['parent']),
            ],
            'applications' => $period->applications()->count(),
            'limits' => ['statement' => AgreementWordingService::MAX_STATEMENT, 'parent' => AgreementWordingService::MAX_PARENT, 'max' => AgreementWordingService::MAX_STATEMENTS],
        ]);
    }

    public function update(Request $request, AdmissionPeriod $period)
    {
        $this->wording->save($period, $request->only(['student', 'parent']), $request->user());

        return redirect()->route('admissions.periods.wording.edit', $period)
            ->with('status', 'The agreement wording is saved. Applications already sent keep the wording they agreed to.');
    }
}
