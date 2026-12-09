<?php

use App\Support\StudentId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C5 (9 December 2026 decisions, sdp_doc/YASIS_School_Answers_3.md): a student ID is issued once
 * and never reused. Every ID ever given goes in `issued_student_ids` under a normalised key
 * (trimmed, upper case), with the ID as written; rows are never deleted, and erasing a student keeps the row, so the ID
 * stays reserved. The students already in the database are registered here. It stops, changing
 * nothing, when two of them have the same ID once normalised ("a050" and "A050").
 *
 * Erased students already hold ERASED-<id>: their original IDs are not recorded anywhere, so they
 * can't be reserved; the summary line counts them. Rolling back drops the registry.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Checked before anything is created, so a refusal leaves the database as it was.
        $rows = $this->existing();
        $clashes = $rows->groupBy('key')->filter(fn ($group) => $group->count() > 1);
        if ($clashes->isNotEmpty()) {
            throw new RuntimeException('Stopped: '.$clashes->count().' student ID(s) are held by more than one student once spaces and capitals are ignored: '
                .$clashes->keys()->implode(', ').'. Correct them on the students\' records first; nothing was changed.');
        }

        Schema::create('issued_student_ids', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('student_id_number', 30);
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        $this->backfill($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('issued_student_ids');
    }

    /** @return \Illuminate\Support\Collection<int, array{key: string, student_id_number: string, student_id: int}> */
    public function existing()
    {
        return DB::table('students')->orderBy('id')->get(['id', 'student_id_number'])
            ->reject(fn ($s) => StudentId::isErased((string) $s->student_id_number))
            ->map(fn ($s) => ['key' => StudentId::normalize((string) $s->student_id_number), 'student_id_number' => (string) $s->student_id_number, 'student_id' => $s->id])
            ->values();
    }

    public function backfill($rows): void
    {
        $now = now();
        foreach ($rows->chunk(500) as $chunk) {
            DB::table('issued_student_ids')->insert($chunk->map(fn ($r) => $r + ['created_at' => $now, 'updated_at' => $now])->all());
        }

        if (! app()->runningUnitTests()) {
            $erased = DB::table('students')->where('student_id_number', 'like', StudentId::ERASED_PREFIX.'%')->count();
            $unusual = $rows->reject(fn ($r) => StudentId::isStandard($r['key']))->count();
            echo "  Student IDs registered: {$rows->count()} ({$unusual} not in the letter + 3 digits form); erased students whose original ID is unknown: {$erased}.".PHP_EOL;
        }
    }
};
