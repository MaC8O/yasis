<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One office box of Part V, signed in ISMS (or by the Registrar on behalf of the paper signer). */
class AdmissionApplicationSignoff extends Model
{
    /** Box => label and the role that signs it in ISMS. */
    public const BOXES = [
        'treasurer' => ['label' => 'Treasurer', 'role' => 'treasurer', 'on_behalf' => false],
        'chaplain' => ['label' => 'Chaplain & Disciplinary', 'role' => 'registrar', 'on_behalf' => true],
        'transportation' => ['label' => 'Transportation', 'role' => 'registrar', 'on_behalf' => true],
        'vp_academic' => ['label' => 'VP Academic', 'role' => 'vp_academic', 'on_behalf' => false],
        'principal' => ['label' => 'Principal', 'role' => 'principal', 'on_behalf' => false],
        'registrar' => ['label' => 'Registrar', 'role' => 'registrar', 'on_behalf' => false],
    ];

    protected $fillable = ['admission_application_id', 'box', 'signed_by', 'signed_for_name', 'note', 'signed_at'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    public function signer()
    {
        return $this->belongsTo(User::class, 'signed_by');
    }

    public function label(): string
    {
        return self::BOXES[$this->box]['label'] ?? $this->box;
    }
}
