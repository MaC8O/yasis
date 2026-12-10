<?php

namespace App\Http\Controllers\Registrar;

use App\Http\Controllers\Controller;
use App\Services\StudentList\StudentListImport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * C8, the school's student list (Registrar): upload the workbook, see the preview, choose a class
 * per sheet, tick the rows and families to confirm, then Import or Cancel. The choices live in
 * the session, keyed by the upload, until Import.
 */
class StudentListImportController extends Controller
{
    public function __construct(private StudentListImport $import) {}

    public function index(Request $request)
    {
        $token = (string) $request->query('upload', '');
        if ($token === '') {
            // REG-4: a list checked earlier and not yet imported or cancelled is offered again.
            return view('registrar.student-list.index', ['plan' => null, 'token' => null, 'choices' => [],
                'pending' => $this->import->pendingFor($request->user())]);
        }

        $choices = $request->session()->get($this->key($token), []);
        try {
            $plan = $this->import->plan($token, $request->user(), $choices);
        } catch (ValidationException $e) {
            return redirect()->route('registrar.student-list.index')->withErrors($e->errors());
        }

        return view('registrar.student-list.index', ['plan' => $plan, 'token' => $token, 'choices' => $choices]);
    }

    public function upload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.(StudentListImport::MAX_BYTES / 1024), function ($attribute, $value, $fail) {
                $head = (string) @file_get_contents($value->getRealPath(), false, null, 0, 4);
                if (strtolower($value->getClientOriginalExtension()) !== 'xlsx' || $head !== "PK\x03\x04") {
                    $fail('Upload the student list as an Excel workbook (.xlsx).');
                }
            }],
        ]);

        try {
            $token = $this->import->stage($request->file('file'), $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('registrar.student-list.index')->withErrors($e->errors());
        }

        return redirect()->route('registrar.student-list.index', ['upload' => $token]);
    }

    public function submit(Request $request)
    {
        $data = $request->validate([
            'upload' => ['required', 'uuid'],
            'do' => ['required', 'in:check,import'],
            'sheets' => ['nullable', 'array'],
            'sheets.*.target' => ['nullable', 'string', 'max:40'],
            'sheets.*.letter' => ['nullable', 'string', 'max:2'],
            'sheets.*.capacity' => ['nullable', 'integer', 'min:0', 'max:999'],
            'confirm' => ['nullable', 'array'],
            'confirm.*' => ['string', 'max:20'],
            'families' => ['nullable', 'array'],
            'families.*' => ['string', 'max:20'],
        ]);
        $choices = ['sheets' => $data['sheets'] ?? [], 'confirm' => $data['confirm'] ?? [], 'families' => $data['families'] ?? []];
        $request->session()->put($this->key($data['upload']), $choices);

        if ($data['do'] === 'check') {
            return redirect()->route('registrar.student-list.index', ['upload' => $data['upload']]);
        }

        try {
            $counts = $this->import->import($data['upload'], $request->user(), $choices);
        } catch (ValidationException $e) {
            return redirect()->route('registrar.student-list.index', ['upload' => $data['upload']])->withErrors($e->errors());
        }
        $request->session()->forget($this->key($data['upload']));

        return redirect()->route('registrar.student-list.index')->with('status',
            "Student list imported: {$counts['new']} new, {$counts['returning']} returning, {$counts['updated']} updated"
            .($counts['moved'] ? ", {$counts['moved']} moved" : '')
            .", {$counts['guardians_created']} parent record(s) added"
            .($counts['classes_created'] ? ", {$counts['classes_created']} class(es) created" : '').'.');
    }

    public function cancel(Request $request)
    {
        $token = (string) $request->input('upload', '');
        if (Str::isUuid($token)) {
            $this->import->cancel($token, $request->user());
            $request->session()->forget($this->key($token));
        }

        return redirect()->route('registrar.student-list.index')->with('status', 'Upload cancelled. Nothing was saved.');
    }

    private function key(string $token): string
    {
        return 'student-list.'.$token;
    }
}
