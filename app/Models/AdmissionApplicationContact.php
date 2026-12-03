<?php

namespace App\Models;

use App\Support\Admissions\ApplicationForm;
use Illuminate\Database\Eloquent\Model;

/** A father, mother or other guardian on an application (Part III, 3.11 to 3.20). */
class AdmissionApplicationContact extends Model
{
    protected $fillable = ['admission_application_id', 'role', 'name', 'relationship', 'occupation', 'address', 'same_address_as_father', 'phone', 'viber', 'email', 'is_main'];

    protected function casts(): array
    {
        return ['same_address_as_father' => 'boolean', 'is_main' => 'boolean'];
    }

    public function application()
    {
        return $this->belongsTo(AdmissionApplication::class, 'admission_application_id');
    }

    public function roleLabel(): string
    {
        return ApplicationForm::CONTACT_ROLES[$this->role] ?? ucfirst($this->role);
    }
}
