<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * C9: student photos move from the public disk (storage/app/public/student-photos, reachable by
 * URL) to the private student_photos disk (served only through the access-checked route). Each
 * file is copied under a new random name, photo_path is updated, then the public copy is deleted
 * so the old URL stops working. A photo_path whose file is missing is cleared. Counts only are
 * printed (no names). Rollback copies them back the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('student_photos');
        $moved = $missing = 0;

        DB::table('students')->whereNotNull('photo_path')->where('photo_path', 'like', '%/%')->orderBy('id')
            ->each(function ($row) use ($public, $private, &$moved, &$missing) {
                $old = $row->photo_path;
                if (str_contains($old, '..') || ! $public->exists($old)) {
                    DB::table('students')->where('id', $row->id)->update(['photo_path' => null]);
                    $missing++;

                    return;
                }
                $new = Str::random(40).'.jpg';
                $private->put($new, $public->get($old));
                DB::table('students')->where('id', $row->id)->update(['photo_path' => $new]);
                $public->delete($old);
                $moved++;
            });

        echo "  Student photos: {$moved} moved to private storage, {$missing} cleared (file missing).".PHP_EOL;

        $this->clearStudentAccountPhotos($public, $private);
    }

    /**
     * A student account's own picture (users.photo_path, public disk, uploaded by the Admin) is no
     * longer used: the account shows the student's private photo. Each one becomes the student's
     * photo when the student has none, otherwise it is deleted; either way the public copy goes.
     * Not restored on rollback.
     */
    private function clearStudentAccountPhotos($public, $private): void
    {
        $adopted = $deleted = 0;
        DB::table('users')
            ->join('model_has_roles', fn ($j) => $j->on('model_has_roles.model_id', '=', 'users.id')->where('model_has_roles.model_type', \App\Models\User::class))
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'student')->whereNotNull('users.photo_path')
            ->orderBy('users.id')->select('users.id', 'users.photo_path')
            ->each(function ($row) use ($public, $private, &$adopted, &$deleted) {
                $old = $row->photo_path;
                $student = DB::table('students')->where('user_id', $row->id)->first(['id', 'photo_path']);
                $usable = ! str_contains($old, '..') && $public->exists($old);
                if ($usable && $student && $student->photo_path === null) {
                    $new = Str::random(40).'.jpg';
                    $private->put($new, $public->get($old));
                    DB::table('students')->where('id', $student->id)->update(['photo_path' => $new]);
                    $adopted++;
                } else {
                    $deleted++;
                }
                if ($usable) {
                    $public->delete($old);
                }
                DB::table('users')->where('id', $row->id)->update(['photo_path' => null]);
            });

        echo "  Student account pictures: {$adopted} kept as the student's photo, {$deleted} removed.".PHP_EOL;
    }

    public function down(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('student_photos');
        $moved = $missing = 0;

        DB::table('students')->whereNotNull('photo_path')->where('photo_path', 'not like', '%/%')->orderBy('id')
            ->each(function ($row) use ($public, $private, &$moved, &$missing) {
                $old = $row->photo_path;
                if (str_contains($old, '..') || ! $private->exists($old)) {
                    DB::table('students')->where('id', $row->id)->update(['photo_path' => null]);
                    $missing++;

                    return;
                }
                $new = 'student-photos/'.Str::random(40).'.jpg';
                $public->put($new, $private->get($old));
                DB::table('students')->where('id', $row->id)->update(['photo_path' => $new]);
                $private->delete($old);
                $moved++;
            });

        echo "  Student photos: {$moved} moved back to public storage, {$missing} cleared (file missing).".PHP_EOL;
    }
};
