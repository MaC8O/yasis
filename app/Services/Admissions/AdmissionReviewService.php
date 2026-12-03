<?php

namespace App\Services\Admissions;

use App\Exceptions\ActionRefused;
use App\Models\AdmissionApplication;
use App\Models\AdmissionApplicationEvent;
use App\Models\AdmissionApplicationSignoff;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Facades\DB;

/**
 * The office review of an application (R2): Submitted, then Under review when the Registrar
 * presses Start review, then the Principal's decision: Granted, Withheld or Denied. A Withheld
 * application can go back to Under review. The six Part V boxes are signed while it is under
 * review; the Principal decides only after the Registrar has signed, and the other boxes are a
 * checklist (a warning when missing, never a block). Every step is an event and is audited.
 */
class AdmissionReviewService
{
    public function __construct(private AuditService $audit) {}

    public function startReview(AdmissionApplication $application, User $actor): void
    {
        $this->assertNotConverted($application);
        if ($application->status !== AdmissionApplication::SUBMITTED) {
            throw new ActionRefused("This application is already {$this->lower($application->status)}.");
        }
        $this->move($application, AdmissionApplication::UNDER_REVIEW, $actor, null, 'Started application review');
    }

    public function signOff(AdmissionApplication $application, string $box, User $actor, ?string $signedForName, ?string $note): AdmissionApplicationSignoff
    {
        $this->assertNotConverted($application);
        $spec = AdmissionApplicationSignoff::BOXES[$box] ?? throw new ActionRefused('There is no such box.');
        if ($application->status !== AdmissionApplication::UNDER_REVIEW) {
            throw new ActionRefused("Boxes are signed while the application is under review. It is {$this->lower($application->status)}.");
        }
        if (! $actor->hasRole($spec['role'])) {
            throw new ActionRefused("The {$spec['label']} box is signed by the ".str_replace('_', ' ', $spec['role']).'.');
        }
        $signedForName = trim((string) $signedForName) ?: null;
        if ($spec['on_behalf'] && ! $signedForName) {
            throw new ActionRefused("Type the name of the person who signed the {$spec['label']} box on paper.");
        }

        return DB::transaction(function () use ($application, $box, $spec, $actor, $signedForName, $note) {
            if ($application->signoffs()->where('box', $box)->lockForUpdate()->exists()) {
                throw new ActionRefused("The {$spec['label']} box is already signed.");
            }
            $signoff = $application->signoffs()->create([
                'box' => $box,
                'signed_by' => $actor->id,
                'signed_for_name' => $spec['on_behalf'] ? $signedForName : null,
                'note' => trim((string) $note) ?: null,
                'signed_at' => now(),
            ]);
            $this->audit->log($actor, $spec['on_behalf'] ? 'Signed application box on behalf' : 'Signed application box', 'AdmissionApplication', $application->id,
                array_filter(['box' => $box, 'signed_for' => $signoff->signed_for_name, 'note' => $signoff->note]));

            return $signoff;
        });
    }

    /**
     * The Principal's decision. Returns the boxes still unsigned (shown as a warning).
     *
     * @return list<string>
     */
    public function decide(AdmissionApplication $application, string $decision, ?string $note, User $actor): array
    {
        $this->assertNotConverted($application);
        if (! in_array($decision, [AdmissionApplication::GRANTED, AdmissionApplication::WITHHELD, AdmissionApplication::DENIED], true)) {
            throw new ActionRefused('Choose Granted, Withheld or Denied.');
        }
        if (! $actor->hasRole('principal')) {
            throw new ActionRefused('The Principal decides on an application.');
        }
        if ($application->status !== AdmissionApplication::UNDER_REVIEW) {
            throw new ActionRefused("Only an application under review can be decided. This one is {$this->lower($application->status)}.");
        }
        if (! $application->signoffs()->where('box', 'registrar')->exists()) {
            throw new ActionRefused('The Registrar signs the application before the Principal decides.');
        }
        $note = trim((string) $note) ?: null;
        if ($decision !== AdmissionApplication::GRANTED && ! $note) {
            throw new ActionRefused("Give a short reason for {$decision}.");
        }

        $missing = $this->missingBoxes($application);
        $this->move($application, $decision, $actor, $note, 'Decided application', ['missing_signoffs' => $missing ?: null]);

        return $missing;
    }

    public function returnToReview(AdmissionApplication $application, ?string $note, User $actor): void
    {
        $this->assertNotConverted($application);
        if ($application->status !== AdmissionApplication::WITHHELD) {
            throw new ActionRefused('Only a withheld application can go back to review.');
        }
        $this->move($application, AdmissionApplication::UNDER_REVIEW, $actor, trim((string) $note) ?: null, 'Returned application to review');
    }

    /** @return list<string> labels of the boxes not signed yet */
    public function missingBoxes(AdmissionApplication $application): array
    {
        $signed = $application->signoffs()->pluck('box')->all();

        return collect(AdmissionApplicationSignoff::BOXES)->reject(fn ($b, $key) => in_array($key, $signed, true))->pluck('label')->values()->all();
    }

    private function move(AdmissionApplication $application, string $to, User $actor, ?string $note, string $action, array $extra = []): void
    {
        DB::transaction(function () use ($application, $to, $actor, $note, $action, $extra) {
            $from = $application->status;
            $application->update(['status' => $to, 'status_changed_at' => now()]);
            AdmissionApplicationEvent::create([
                'admission_application_id' => $application->id,
                'from_status' => $from,
                'to_status' => $to,
                'actor_user_id' => $actor->id,
                'actor_role' => $actor->getRoleNames()->first(),
                'note' => $note,
            ]);
            $this->audit->log($actor, $action, 'AdmissionApplication', $application->id, array_filter(['from' => $from, 'to' => $to, 'note' => $note] + $extra));
        });
    }

    private function assertNotConverted(AdmissionApplication $application): void
    {
        if ($application->isConverted()) {
            throw new ActionRefused('This application has become a student record and can no longer change.');
        }
    }

    private function lower(string $status): string
    {
        return mb_strtolower($status);
    }
}
