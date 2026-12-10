<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\ArchivedAccount;
use Illuminate\Http\Request;

/**
 * PR E: the student and guardian accounts the school-year switch deactivated, for the Admin and the
 * Registrar, read-only. Reactivating one by hand is done on the account as before.
 */
class ArchivedAccountController extends Controller
{
    public function index(Request $request)
    {
        $years = AcademicYear::whereIn('id', ArchivedAccount::distinct()->pluck('academic_year_id'))->orderByDesc('year_label')->get();
        $yearId = $request->integer('year') ?: $years->first()?->id;
        $show = in_array($request->query('show'), ['archived', 'reactivated'], true) ? $request->query('show') : 'all';

        $rows = ArchivedAccount::with('user', 'academicYear', 'archivedBy')
            ->where('academic_year_id', $yearId)
            ->when($show === 'archived', fn ($q) => $q->whereNull('reactivated_at'))
            ->when($show === 'reactivated', fn ($q) => $q->whereNotNull('reactivated_at'))
            ->join('users', 'users.id', '=', 'archived_accounts.user_id')
            ->orderBy('archived_accounts.kind', 'desc')->orderBy('users.name')
            ->select('archived_accounts.*')
            ->paginate(50)->withQueryString();

        return view('archived-accounts.index', [
            'years' => $years, 'yearId' => $yearId, 'show' => $show, 'rows' => $rows,
            'counts' => ArchivedAccount::where('academic_year_id', $yearId)->selectRaw('COUNT(*) total, SUM(reactivated_at IS NULL) still')->first(),
        ]);
    }
}
