<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A status change on an application: the applicant's submission (no actor) or a staff step. */
class AdmissionApplicationEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['admission_application_id', 'from_status', 'to_status', 'actor_user_id', 'actor_role', 'note'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
