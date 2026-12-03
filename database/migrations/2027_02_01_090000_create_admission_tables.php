<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online registration, R1 (sdp_doc/YASIS_Online_Registration.md): registration periods and the
 * applications sent through the public form. New tables only; nothing existing changes.
 *
 * - admission_periods: when the form is open, for which school year and grades, and the agreement
 *   wording (Parts III and IV, English and Myanmar) shown during that period.
 * - admission_applications: one per child per submission. The wording the applicant agreed to is
 *   copied onto the application. nrc_number is encrypted by the model. converted_student_id and
 *   converted_at stay empty until R2 turns a granted application into a student.
 * - contacts (father, mother, other guardian), checklist ticks, documents (files on the private
 *   "applications" disk) and events (every status change, with who and when).
 *
 * R2 adds admission_application_signoffs and new student and guardian columns; R3 changes users
 * and adds password_reset_codes. Neither changes these tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained('academic_years');
            $table->dateTime('opens_at');
            $table->dateTime('closes_at');
            $table->text('note')->nullable();
            $table->json('agreement_texts');
            $table->timestamp('closed_early_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('admission_period_grade_levels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_period_id')->constrained('admission_periods')->cascadeOnDelete();
            $table->foreignId('grade_level_id')->constrained('grade_levels');
            $table->unique(['admission_period_id', 'grade_level_id'], 'admission_period_grade_unique');
        });

        Schema::create('admission_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_period_id')->constrained('admission_periods');
            $table->string('reference', 20)->unique();
            $table->unsignedInteger('sequence');
            $table->enum('status', ['Submitted', 'Under review', 'Granted', 'Withheld', 'Denied'])->default('Submitted');
            $table->timestamp('status_changed_at')->nullable();
            // Part I
            $table->foreignId('grade_level_id')->constrained('grade_levels');
            $table->string('student_name');
            $table->string('student_name_my');
            $table->date('date_of_birth');
            $table->string('nationality', 60);
            $table->string('ethnicity', 60)->nullable();
            $table->string('gender', 20);
            $table->enum('applicant_type', ['new', 'returning']);
            $table->string('last_school')->nullable();
            $table->string('last_attended_yas', 40)->nullable();
            $table->string('blood_type', 12)->nullable();
            $table->string('religion', 60)->nullable();
            $table->string('denomination', 60)->nullable();
            $table->date('baptism_date')->nullable();
            $table->text('nrc_number')->nullable();
            // Parts III and IV: the typed signatures and the wording agreed to.
            $table->string('student_signature_name');
            $table->dateTime('student_signed_at');
            $table->string('parent_signature_name');
            $table->dateTime('parent_signed_at');
            $table->json('agreement_texts');
            $table->dateTime('submitted_at');
            $table->string('ip_hash', 64)->nullable();
            // R2: the student the application became.
            $table->foreignId('converted_student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['admission_period_id', 'status']);
            $table->index(['admission_period_id', 'grade_level_id']);
        });

        Schema::create('admission_application_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_application_id')->constrained('admission_applications')->cascadeOnDelete();
            $table->enum('role', ['father', 'mother', 'other']);
            $table->string('name')->nullable();
            $table->string('relationship', 50)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->text('address')->nullable();
            $table->boolean('same_address_as_father')->default(false);
            $table->string('phone', 30)->nullable();
            $table->string('viber', 30)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_main')->default(false);
            $table->timestamps();
            $table->unique(['admission_application_id', 'role'], 'admission_contact_role_unique');
        });

        Schema::create('admission_application_checklist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_application_id')->constrained('admission_applications')->cascadeOnDelete();
            $table->string('item_code', 4);
            $table->boolean('will_bring')->default(false);
            $table->unique(['admission_application_id', 'item_code'], 'admission_checklist_item_unique');
        });

        Schema::create('admission_application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_application_id')->constrained('admission_applications')->cascadeOnDelete();
            $table->string('item_code', 4);
            $table->string('stored_path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size');
            $table->dateTime('uploaded_at');
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('admission_application_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_application_id')->constrained('admission_applications')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 30)->nullable();
            $table->string('note', 500)->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_application_events');
        Schema::dropIfExists('admission_application_documents');
        Schema::dropIfExists('admission_application_checklist');
        Schema::dropIfExists('admission_application_contacts');
        Schema::dropIfExists('admission_applications');
        Schema::dropIfExists('admission_period_grade_levels');
        Schema::dropIfExists('admission_periods');
    }
};
