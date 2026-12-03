<?php

namespace App\Models;

use App\Support\Admissions\ApplicationForm;
use Illuminate\Database\Eloquent\Model;

/** Part II: whether the applicant ticked "I will bring this on registration day" for an item. */
class AdmissionApplicationChecklistItem extends Model
{
    protected $table = 'admission_application_checklist';

    public $timestamps = false;

    protected $fillable = ['admission_application_id', 'item_code', 'will_bring'];

    protected function casts(): array
    {
        return ['will_bring' => 'boolean'];
    }

    public function label(): string
    {
        return ApplicationForm::CHECKLIST[$this->item_code]['label'] ?? $this->item_code;
    }
}
