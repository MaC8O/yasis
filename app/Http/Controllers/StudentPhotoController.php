<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\StudentPhotos\BulkPhotoUpload;
use App\Services\StudentPhotos\PhotoRule;
use App\Services\StudentPhotos\StudentPhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Student photos (C9). show() serves a photo to anyone who may see the student (checked on every
 * request, before anything else: 403 otherwise, 404 only when there is no photo). The Registrar
 * uploads, replaces or removes one photo on the profile, or many at once from a zip (preview, then
 * Save or Cancel).
 */
class StudentPhotoController extends Controller
{
    public function __construct(private StudentPhotoService $photos, private BulkPhotoUpload $bulk) {}

    public function show(Request $request, string $student)
    {
        $student = Student::findBasic($student);
        abort_unless($this->photos->canView($request->user(), $student), 403);
        $disk = Storage::disk(StudentPhotoService::DISK);
        $path = $student->photo_path;
        abort_unless($path && ! str_contains($path, '/') && $disk->exists($path), 404);

        // Private: the browser may keep it for an hour, shared caches never (a file response is
        // public by default, so it is set on the response). The URL carries ?v=…, so a replaced
        // photo is a new URL.
        return response()->file($disk->path($path), [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="student-photo.jpg"',
        ])->setPrivate()->setMaxAge(3600);
    }

    public function update(Request $request, string $student)
    {
        $student = Student::findBasic($student);
        $request->validate(['photo' => ['required', 'file', PhotoRule::make()]], ['photo.required' => 'Choose a photo to upload.']);
        $had = $student->photo_path !== null;
        $this->photos->store($request->user(), $student, $request->file('photo')->get(), 'profile');

        return back()->with('status', ($had ? 'Photo replaced for ' : 'Photo added for ').$student->name.'.');
    }

    public function destroy(Request $request, string $student)
    {
        $student = Student::findBasic($student);
        $this->photos->remove($request->user(), $student);

        return back()->with('status', "Photo removed for {$student->name}.");
    }

    // ── Bulk (zip) ──────────────────────────────────────────────────────────────────────────

    public function bulk(Request $request)
    {
        $token = $request->query('upload');
        try {
            $preview = is_string($token) ? $this->bulk->preview($token, $request->user()) : null;
        } catch (\Illuminate\Validation\ValidationException $e) {
            // An expired or unknown upload: back to the empty form with the reason (never back to this URL).
            return redirect()->route('registrar.student-photos.bulk')->withErrors($e->errors());
        }

        return view('registrar.student-photos.bulk', ['token' => $preview ? $token : null, 'preview' => $preview]);
    }

    public function bulkUpload(Request $request)
    {
        $request->validate(['zip' => ['required', 'file', 'max:'.(BulkPhotoUpload::MAX_TOTAL / 1024)]], [
            'zip.required' => 'Choose a zip file of photos.',
            'zip.max' => 'The zip is larger than '.(BulkPhotoUpload::MAX_TOTAL / 1024 / 1024).' MB. Split it into smaller zips.',
        ]);
        $staged = $this->bulk->stage($request->file('zip'), $request->user());

        return redirect()->route('registrar.student-photos.bulk', ['upload' => $staged['token']]);
    }

    public function bulkSave(Request $request)
    {
        $token = (string) $request->input('upload');
        $saved = $this->bulk->save($token, $request->user());

        return redirect()->route('registrar.student-photos.bulk')->with('status', "{$saved} photo(s) saved.");
    }

    public function bulkCancel(Request $request)
    {
        $this->bulk->cancel((string) $request->input('upload'), $request->user());

        return redirect()->route('registrar.student-photos.bulk')->with('status', 'Upload cancelled. Nothing was saved.');
    }
}
