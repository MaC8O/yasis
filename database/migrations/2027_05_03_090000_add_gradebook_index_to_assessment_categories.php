<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One gradebook's categories (class, subject, term) found through one index. Before it, the lookup
 * combined the three single-column indexes, so locking one gradebook's categories also locked rows of
 * other gradebooks, and two teachers opening gradebooks at once could deadlock (load test, 10 December).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assessment_categories', function (Blueprint $table) {
            $table->index(['section_id', 'subject_id', 'term_id'], 'assessment_categories_gradebook_index');
        });
    }

    public function down(): void
    {
        Schema::table('assessment_categories', function (Blueprint $table) {
            $table->dropIndex('assessment_categories_gradebook_index');
        });
    }
};
