<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\OwnPasswordCheck;
use App\Services\RetentionService;
use Illuminate\Http\Request;

class RetentionActionController extends Controller
{
    /**
     * §6.2: action an erasure/retention request against a named student or
     * guardian, with a required reason and the Admin's own password. Audited; never a hard delete.
     */
    public function store(Request $request, RetentionService $retention, OwnPasswordCheck $password)
    {
        $data = $request->validate([
            'subject_type' => ['required', 'in:student,guardian'],
            'identifier' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        if ($data['subject_type'] === 'student') {
            $student = Student::where('student_id_number', $data['identifier'])->first();

            if (! $student) {
                return back()->withErrors(['identifier' => 'No student found with that student ID.'])->withInput();
            }

            $password->confirm($request, 'erase a student record', 'Student', $student->id);
            $retention->eraseStudent($student, $data['reason'], $request->user());

            return back()->with('status', 'Student record erased and anonymized; academic history retained without PII.');
        }

        // R3: a guardian may have no login, so find them by login e-mail, by phone (the phone
        // login or the guardian's own phone) or by the guardian record number shown on the
        // Registrar's guardian page (G-123). Several matches: list them and ask for the number.
        $matches = $this->guardianMatches($data['identifier']);

        if ($matches->isEmpty()) {
            return back()->withErrors(['identifier' => 'No guardian found with that e-mail, phone number or record number (G-123).'])->withInput();
        }
        if ($matches->count() > 1) {
            return back()->withErrors(['identifier' => 'More than one guardian matches: '
                .$matches->map(fn ($g) => "G-{$g->id} {$g->displayName()}")->implode(', ')
                .'. Enter the record number of the one to erase.'])->withInput();
        }
        $guardian = $matches->first();

        $password->confirm($request, 'erase a guardian record', 'Guardian', $guardian->id);
        $retention->eraseGuardian($guardian, $data['reason'], $request->user());

        return back()->with('status', 'Guardian record erased and anonymized; portal access revoked.');
    }

    /** @return \Illuminate\Support\Collection<int, Guardian> */
    private function guardianMatches(string $identifier)
    {
        $identifier = trim($identifier);
        if (preg_match('/^G-?(\d+)$/i', $identifier, $m)) {
            return Guardian::whereKey((int) $m[1])->get();
        }
        if (str_contains($identifier, '@')) {
            $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower($identifier)])->first();

            return $user ? Guardian::where('user_id', $user->id)->get() : collect();
        }
        $phone = \App\Support\PhoneNumber::normalize($identifier);
        if (! $phone) {
            return collect();
        }
        $byLogin = User::where('login_phone', $phone)->pluck('id');

        return Guardian::with('user')->get()
            ->filter(fn (Guardian $g) => $byLogin->contains($g->user_id) || \App\Support\PhoneNumber::normalize($g->phone) === $phone)
            ->values();
    }
}
