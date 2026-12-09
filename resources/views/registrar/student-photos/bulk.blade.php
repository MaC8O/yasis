{{--
    Bulk student photos (C9): upload a zip of photos named by student ID, see what would happen,
    then Save or Cancel. Nothing is saved before Save; Save checks the zip again.
--}}
@php
    use App\Services\StudentPhotos\BulkPhotoUpload;
    use App\Services\StudentPhotos\StudentPhotoService;
    $lists = [
        'matched' => ['Will be saved', 'text-success', 'One photo for a student with that ID.'],
        'duplicates' => ['Duplicates, not used', 'text-warning', 'More than one photo for the same student. None of them is used: keep one and upload again.'],
        'unmatched' => ['No matching student', 'text-warning', 'No student has the ID in the file name.'],
        'not_used' => ['Not used', 'text-danger', 'Not a JPEG or PNG photo within the limits.'],
    ];
@endphp
<x-app-layout title="Student Photos" subtitle="Upload many student photos at once from a zip, named by student ID." badge="Registrar" role="registrar">
    <div class="space-y-6">
        @if (! $preview)
            <x-card title="Upload a zip of photos">
                <ul class="text-sm text-neutral-700 list-disc pl-5 space-y-1">
                    <li>Name each photo by the student's ID, for example <span class="font-mono">A050.jpg</span>. Small or capital letters don't matter.</li>
                    <li>JPG or PNG photos only, each up to {{ StudentPhotoService::MAX_BYTES / 1024 / 1024 }} MB. Each is scaled to fit {{ StudentPhotoService::MAX_SIDE }} × {{ StudentPhotoService::MAX_SIDE }} pixels.</li>
                    <li>At most {{ BulkPhotoUpload::MAX_FILES }} files and {{ BulkPhotoUpload::MAX_TOTAL / 1024 / 1024 }} MB in one zip.</li>
                    <li>No folders and no zips inside the zip. {{ BulkPhotoUpload::FOLDER_HINT }}</li>
                    <li>A student who already has a photo gets the new one.</li>
                </ul>
                <form method="POST" action="{{ route('registrar.student-photos.upload') }}" enctype="multipart/form-data" class="mt-5 flex flex-col sm:flex-row sm:items-center gap-3" data-zip-form>
                    @csrf
                    <label for="zip" class="sr-only">Zip file</label>
                    <input id="zip" type="file" name="zip" accept=".zip,application/zip" required
                           class="text-sm file:mr-2 file:rounded-lg file:border-0 file:bg-neutral-900 file:text-white file:px-3 file:py-2 file:text-sm file:font-semibold max-w-full">
                    <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark">Check the zip</button>
                </form>
                @error('zip')<p class="mt-3 text-sm text-danger" data-zip-error>{{ $message }}</p>@enderror
            </x-card>
        @else
            <x-card title="Check before saving" subtitle="Nothing is saved yet.">
                <p class="text-sm text-neutral-700" data-preview-summary>
                    {{ $preview['files'] }} file(s) in the zip:
                    <span class="font-semibold text-success">{{ count($preview['matched']) }} will be saved</span>
                    ({{ collect($preview['matched'])->where('replaces', true)->count() }} replacing a photo) ·
                    {{ count($preview['duplicates']) }} duplicate(s) · {{ count($preview['unmatched']) }} unmatched · {{ count($preview['not_used']) }} not used.
                </p>
                <div class="mt-5 flex flex-wrap gap-3">
                    @if (count($preview['matched']) > 0)
                        <form method="POST" action="{{ route('registrar.student-photos.save') }}">
                            @csrf
                            <input type="hidden" name="upload" value="{{ $token }}">
                            <button type="submit" class="bg-brand text-white font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px] hover:bg-brand-dark" data-save>Save {{ count($preview['matched']) }} photo(s)</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('registrar.student-photos.cancel') }}">
                        @csrf
                        <input type="hidden" name="upload" value="{{ $token }}">
                        <button type="submit" class="border border-neutral-300 text-neutral-700 font-semibold rounded-lg px-5 py-2.5 text-sm min-h-[44px]" data-cancel>Cancel</button>
                    </form>
                </div>
            </x-card>

            @foreach ($lists as $key => [$title, $color, $help])
                @if (count($preview[$key]) > 0)
                    <x-card :title="$title.' ('.count($preview[$key]).')'" :subtitle="$help">
                        <ul class="divide-y divide-neutral-100 text-sm" data-list="{{ $key }}">
                            @foreach ($preview[$key] as $row)
                                <li class="py-2 flex flex-col sm:flex-row sm:items-center gap-1 sm:gap-4">
                                    <span class="font-mono break-all sm:w-48 shrink-0">{{ $row['name'] }}</span>
                                    @isset($row['student'])
                                        <span class="font-medium text-ink">{{ $row['student']->name }} <span class="text-neutral-500">({{ $row['student']->student_id_number }})</span></span>
                                    @endisset
                                    @if ($key === 'matched')
                                        <span class="{{ $color }} sm:ml-auto">{{ $row['replaces'] ? 'Replaces the current photo' : 'New photo' }}</span>
                                    @else
                                        <span class="{{ $color }} sm:ml-auto">{{ $row['reason'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif
            @endforeach
        @endif
    </div>
</x-app-layout>
