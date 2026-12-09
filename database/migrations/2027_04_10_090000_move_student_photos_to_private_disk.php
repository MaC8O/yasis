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
