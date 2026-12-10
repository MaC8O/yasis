<?php

namespace App\Http\Controllers;

use App\Models\DhscResultDocument;
use App\Services\Dhsc\DhscDocuments;
use App\Services\Dhsc\DhscResultUpload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * DHSC results from a file (PR B). The Registrar downloads the template ISMS makes, uploads it
 * filled in, checks the preview and saves; and attaches MYUM's official result document. The VP
 * and the Principal can open the documents (the results themselves are on the DHSC Results page).
 */
class DhscUploadController extends Controller
{
    public function __construct(private DhscResultUpload $upload, private DhscDocuments $documents) {}

    public function index(Request $request)
    {
        $year = $this->upload->year() ?? abort(404, 'There is no active school year.');
        $token = (string) $request->query('upload', '');
        $plan = null;
        if ($token !== '') {
            try {
                $plan = $this->upload->plan($token, $request->user(), array_map('intval', (array) session('dhsc-upload.'.$token, [])));
            } catch (ValidationException $e) {
                return redirect()->route('dhsc-results.upload')->withErrors($e->errors());
            }
        }
        $roster = $this->upload->roster($year);

        return view('dhsc-results.upload', [
            'year' => $year,
            'roster' => $roster,
            'noTrack' => $roster->filter(fn ($e) => $e['subjects']->isEmpty())->values(),
            'subjects' => $this->upload->subjectColumns($year),
            'plan' => $plan,
        ]);
    }

    public function template()
    {
        $year = $this->upload->year() ?? abort(404, 'There is no active school year.');
        $book = $this->upload->template($year);
        $name = 'DHSC results template '.Str::slug($year->year_label).'.xlsx';

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.(DhscResultUpload::MAX_BYTES / 1024), function ($attribute, $value, $fail) {
                $head = (string) @file_get_contents($value->getRealPath(), false, null, 0, 4);
                if (strtolower($value->getClientOriginalExtension()) !== 'xlsx' || $head !== "PK\x03\x04") {
                    $fail('Upload the filled template as an Excel workbook (.xlsx).');
                }
            }],
        ]);

        try {
            $token = $this->upload->stage($request->file('file'), $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('dhsc-results.upload')->withErrors($e->errors());
        }

        return redirect()->route('dhsc-results.upload', ['upload' => $token]);
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'upload' => ['required', 'uuid'],
            'do' => ['required', 'in:check,save'],
            'overwrite' => ['nullable', 'array'],
            'overwrite.*' => ['integer'],
        ]);
        $overwrite = array_map('intval', $data['overwrite'] ?? []);
        session(['dhsc-upload.'.$data['upload'] => $overwrite]);
        if ($data['do'] === 'check') {
            return redirect()->route('dhsc-results.upload', ['upload' => $data['upload']]);
        }

        try {
            $c = $this->upload->save($data['upload'], $request->user(), $overwrite);
        } catch (ValidationException $e) {
            return redirect()->route('dhsc-results.upload', ['upload' => $data['upload']])->withErrors($e->errors());
        }
        session()->forget('dhsc-upload.'.$data['upload']);

        return redirect()->route('dhsc-results.index')->with('status', "DHSC results saved: {$c['new']} new"
            .($c['ticked'] ? ", {$c['ticked']} changed" : '')
            .($c['change'] - $c['ticked'] ? ', '.($c['change'] - $c['ticked']).' change(s) not ticked, left as they were' : '')
            .($c['refused'] ? ", {$c['refused']} row(s) refused" : '').'.');
    }

    public function cancel(Request $request)
    {
        $token = (string) $request->input('upload', '');
        if (Str::isUuid($token)) {
            $this->upload->cancel($token, $request->user());
            session()->forget('dhsc-upload.'.$token);
        }

        return redirect()->route('dhsc-results.upload')->with('status', 'Upload cancelled. Nothing was saved.');
    }

    public function attach(Request $request)
    {
        $year = $this->upload->year() ?? abort(404, 'There is no active school year.');
        $request->validate(['document' => ['required', 'file', 'max:'.(DhscDocuments::MAX_BYTES / 1024)]],
            ['document.max' => 'The document must be at most 10 MB.'], ['document' => "MYUM's document"]);
        $doc = $this->documents->store($request->file('document'), $year, $request->user());

        return redirect()->route('dhsc-results.index')->with('status', "Attached MYUM's document \"{$doc->original_name}\".");
    }

    public function download(DhscResultDocument $document)
    {
        $disk = Storage::disk(DhscResultUpload::DISK);
        abort_unless($disk->exists($document->path), 404);

        return $disk->download($document->path, $document->original_name, [
            'Content-Type' => $document->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function remove(Request $request, DhscResultDocument $document)
    {
        $this->documents->remove($document, $request->user());

        return redirect()->route('dhsc-results.index')->with('status', "Removed MYUM's document \"{$document->original_name}\".");
    }
}
