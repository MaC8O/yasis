# Data dictionary

Generated from the schema after all 149 migrations (`scripts/data-dictionary.php`, information_schema only: no data is read). 102 tables in 14 groups. Keys: **PK** primary key, **UQ** part of a unique index, **FK** foreign key (with what happens on delete), **IX** part of another index.

## Contents

| Module | Tables |
|---|---|
| [People and accounts](#people-and-accounts) | `users`, `staff_profiles`, `students`, `guardians`, `student_guardian`, `issued_student_ids`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `password_reset_tokens`, `password_reset_codes`, `sessions`, `archived_accounts` |
| [School structure](#school-structure) | `academic_years`, `terms`, `departments`, `grade_levels`, `sections`, `subjects`, `subject_offerings`, `student_tracks`, `student_electives`, `teaching_assignments`, `enrollments`, `calendar_events` |
| [Admissions and online registration](#admissions-and-online-registration) | `admission_periods`, `admission_period_grade_levels`, `admission_applications`, `admission_application_contacts`, `admission_application_documents`, `admission_application_checklist`, `admission_application_events`, `admission_application_signoffs` |
| [Attendance](#attendance) | `attendance_records`, `absence_notices`, `staff_attendance` |
| [Gradebook and results](#gradebook-and-results) | `assessment_categories`, `assessments`, `grades`, `gradebook_template_categories`, `grade_change_requests`, `grading_schemes`, `grading_scheme_bands`, `grade_scale_bands`, `report_rules`, `result_freezes`, `result_freeze_schemes`, `student_results`, `student_subject_results`, `subject_statuses`, `dhsc_results`, `dhsc_result_subjects`, `dhsc_result_documents` |
| [Report cards, promotion and documents](#report-cards-promotion-and-documents) | `report_card_comments`, `personality_ratings`, `report_acknowledgements`, `promotion_batches`, `promotion_batch_items`, `document_requests`, `statements_of_marks`, `student_exit_requests` |
| [Behaviour](#behaviour) | `behavior_categories`, `behavior_reports`, `behavior_report_versions`, `behavior_ledger_entries`, `behavior_flags`, `behavior_cases`, `behavior_case_decisions` |
| [Lesson plans](#lesson-plans) | `lesson_plans`, `lesson_plan_versions`, `lesson_plan_reviews` |
| [Fees (school schedule)](#fees-school-schedule-) | `fee_categories`, `fee_category_rules`, `fee_schedules`, `fee_schedule_items`, `fee_schedule_instalments`, `imported_fee_records`, `import_batches` |
| [Fees (Sun ledger)](#fees-sun-ledger-) | `sun_import_batches`, `sun_accounts`, `sun_account_balances`, `sun_account_links`, `sun_account_reviews`, `sun_ledger_lines`, `sun_ledger_versions`, `sun_family_statements` |
| [Staff leave](#staff-leave) | `leave_types`, `leave_balances`, `leave_requests` |
| [Communication](#communication) | `announcements`, `notifications` |
| [Audit and settings](#audit-and-settings) | `audit_logs`, `audit_chain_head`, `system_settings` |
| [Framework (Laravel)](#framework-laravel-) | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` |

## People and accounts

### `users`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `name` | varchar(255) |  |  |  |
| `email` | varchar(255) | yes |  | UQ |
| `login_phone` | varchar(20) | yes |  | UQ |
| `email_verified_at` | timestamp | yes |  |  |
| `password` | varchar(255) |  |  |  |
| `status` | enum('Active','Inactive','Pending') |  | `Active` |  |
| `must_reset_password` | tinyint(1) |  | `0` |  |
| `password_set_at` | timestamp | yes |  |  |
| `photo_path` | varchar(255) | yes |  |  |
| `date_of_birth` | date | yes |  |  |
| `gender` | varchar(20) | yes |  |  |
| `phone` | varchar(30) | yes |  |  |
| `address` | varchar(255) | yes |  |  |
| `failed_login_attempts` | tinyint(3) unsigned |  | `0` |  |
| `locked_until` | timestamp | yes |  |  |
| `last_login_at` | timestamp | yes |  |  |
| `remember_token` | varchar(100) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `staff_profiles`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned |  |  | PK, FK → `users.id` (cascade) |
| `staff_id_number` | varchar(30) |  |  | UQ |
| `role_type` | enum('Admin','Principal','VP_Academic','Registrar','Teacher','Treasurer','HR_Office','Staff') |  |  |  |
| `job_title` | varchar(60) | yes |  |  |
| `department_id` | bigint(20) unsigned | yes |  | FK → `departments.id` (set null) |
| `status` | enum('Active','On Leave','Probation','Inactive') |  | `Active` |  |
| `joined_date` | date |  |  |  |
| `phone` | varchar(30) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `students`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `user_id` | bigint(20) unsigned | yes |  | UQ, FK → `users.id` (set null) |
| `student_id_number` | varchar(30) |  |  | UQ |
| `name` | varchar(255) |  |  |  |
| `name_my` | varchar(255) | yes |  |  |
| `photo_path` | varchar(255) | yes |  |  |
| `date_of_birth` | date | yes |  |  |
| `gender` | varchar(20) | yes |  |  |
| `nationality` | varchar(60) | yes |  |  |
| `ethnicity` | varchar(60) | yes |  |  |
| `last_school` | varchar(255) | yes |  |  |
| `blood_type` | varchar(12) | yes |  |  |
| `religious_background` | varchar(60) | yes |  |  |
| `denomination` | varchar(60) | yes |  |  |
| `church` | varchar(100) | yes |  |  |
| `baptism_date` | date | yes |  |  |
| `nrc_number` | text | yes |  |  |
| `admission_date` | date |  |  |  |
| `admission_number` | varchar(20) | yes |  |  |
| `department_id` | bigint(20) unsigned |  |  | FK → `departments.id` (restrict) |
| `enrollment_status` | enum('Enrolled','Transferred','Graduated','Dropped') |  | `Enrolled` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `guardians`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `user_id` | bigint(20) unsigned | yes |  | FK → `users.id` (cascade) |
| `name` | varchar(255) | yes |  |  |
| `relationship` | varchar(50) | yes |  |  |
| `phone` | varchar(30) | yes |  |  |
| `occupation` | varchar(100) | yes |  |  |
| `viber` | varchar(30) | yes |  |  |
| `contact_email` | varchar(255) | yes |  |  |
| `other_phones` | varchar(255) | yes |  |  |
| `contact_to_check` | tinyint(1) |  | `0` |  |
| `address` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `student_guardian`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (cascade) |
| `guardian_id` | bigint(20) unsigned |  |  | UQ, FK → `guardians.id` (cascade) |
| `is_primary` | tinyint(1) |  | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `issued_student_ids`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `key` | varchar(30) |  |  | UQ |
| `student_id_number` | varchar(30) |  |  |  |
| `student_id` | bigint(20) unsigned | yes |  | FK → `students.id` (set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `roles`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `name` | varchar(255) |  |  | UQ |
| `guard_name` | varchar(255) |  |  | UQ |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `permissions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `name` | varchar(255) |  |  | UQ |
| `guard_name` | varchar(255) |  |  | UQ |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `model_has_roles`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `role_id` | bigint(20) unsigned |  |  | PK, FK → `roles.id` (cascade) |
| `model_type` | varchar(255) |  |  | PK |
| `model_id` | bigint(20) unsigned |  |  | PK |

### `model_has_permissions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `permission_id` | bigint(20) unsigned |  |  | PK, FK → `permissions.id` (cascade) |
| `model_type` | varchar(255) |  |  | PK |
| `model_id` | bigint(20) unsigned |  |  | PK |

### `role_has_permissions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `permission_id` | bigint(20) unsigned |  |  | PK, FK → `permissions.id` (cascade) |
| `role_id` | bigint(20) unsigned |  |  | PK, FK → `roles.id` (cascade) |

### `password_reset_tokens`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `email` | varchar(255) |  |  | PK |
| `token` | varchar(255) |  |  |  |
| `created_at` | timestamp | yes |  |  |

### `password_reset_codes`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `user_id` | bigint(20) unsigned |  |  | FK → `users.id` (cascade) |
| `code_hash` | varchar(255) |  |  |  |
| `issued_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `expires_at` | datetime |  |  |  |
| `failed_attempts` | tinyint(3) unsigned |  | `0` |  |
| `used_at` | datetime | yes |  | IX |
| `cancelled_at` | datetime | yes |  | IX |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sessions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | varchar(255) |  |  | PK |
| `user_id` | bigint(20) unsigned | yes |  | IX |
| `ip_address` | varchar(45) | yes |  |  |
| `user_agent` | text | yes |  |  |
| `payload` | longtext |  |  |  |
| `last_activity` | int(11) |  |  | IX |

### `archived_accounts`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `user_id` | bigint(20) unsigned |  |  | UQ, FK → `users.id` (cascade) |
| `academic_year_id` | bigint(20) unsigned |  |  | UQ, FK → `academic_years.id` (cascade) |
| `kind` | varchar(10) |  |  |  |
| `status_before` | varchar(10) |  |  |  |
| `archived_by` | bigint(20) unsigned | yes |  | FK → `users.id` (set null) |
| `archived_at` | timestamp on update current_timestamp() |  | `current_timestamp()` |  |
| `reactivated_at` | timestamp | yes |  | IX |
| `reactivated_how` | varchar(20) | yes |  |  |
| `reactivated_enrollment_id` | bigint(20) unsigned | yes |  | FK → `enrollments.id` (set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## School structure

### `academic_years`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `year_label` | varchar(255) |  |  | UQ |
| `is_active` | tinyint(1) |  | `0` |  |
| `starts_on` | date | yes |  |  |
| `ends_on` | date | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `terms`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (cascade) |
| `name` | varchar(255) |  |  |  |
| `sequence` | tinyint(3) unsigned |  |  |  |
| `start_date` | date |  |  |  |
| `end_date` | date |  |  |  |
| `is_locked` | tinyint(1) |  | `0` |  |
| `results_released` | tinyint(1) |  | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `departments`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `name` | varchar(255) |  |  | UQ |
| `level` | varchar(255) |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `grade_levels`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `code` | varchar(10) |  |  | UQ |
| `name` | varchar(255) |  |  |  |
| `sort_order` | smallint(6) |  |  | UQ |
| `grading_scheme_id` | bigint(20) unsigned | yes |  | FK → `grading_schemes.id` (restrict) |
| `report_card_layout` | varchar(20) | yes |  |  |
| `statement_layout` | varchar(10) | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sections`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `academic_year_id` | bigint(20) unsigned |  |  | UQ, FK → `academic_years.id` (cascade) |
| `department_id` | bigint(20) unsigned |  |  | FK → `departments.id` (restrict) |
| `grade_level_id` | bigint(20) unsigned | yes |  | UQ, FK → `grade_levels.id` (restrict) |
| `letter` | varchar(10) | yes |  | UQ |
| `name` | varchar(255) |  |  |  |
| `homeroom_teacher_id` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (set null) |
| `capacity` | smallint(5) unsigned |  | `35` |  |
| `archived_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `subjects`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `code` | varchar(20) |  |  | UQ |
| `name` | varchar(255) |  |  |  |
| `department_id` | bigint(20) unsigned | yes |  | FK → `departments.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `subject_offerings`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `grade_level_id` | bigint(20) unsigned |  |  | UQ, FK → `grade_levels.id` (restrict) |
| `subject_id` | bigint(20) unsigned |  |  | UQ, FK → `subjects.id` (restrict) |
| `report_label` | varchar(60) |  |  |  |
| `is_compulsory` | tinyint(1) |  | `1` |  |
| `elective_slot` | varchar(10) | yes |  |  |
| `track` | varchar(20) | yes |  |  |
| `credit_hours` | decimal(3,1) | yes |  |  |
| `grading_mode` | enum('score','pass_fail','completion') |  | `score` |  |
| `counts_in_result` | tinyint(1) |  | `1` |  |
| `sort_order` | smallint(6) |  |  | UQ |
| `pending_question` | varchar(10) | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `student_tracks`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (restrict) |
| `academic_year_id` | bigint(20) unsigned |  |  | UQ, FK → `academic_years.id` (restrict) |
| `track` | varchar(20) |  |  |  |
| `set_by` | bigint(20) unsigned | yes |  | FK → `users.id` (set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `student_electives`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (cascade) |
| `academic_year_id` | bigint(20) unsigned |  |  | UQ, FK → `academic_years.id` (restrict) |
| `elective_slot` | varchar(10) |  |  | UQ |
| `subject_offering_id` | bigint(20) unsigned |  |  | FK → `subject_offerings.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `teaching_assignments`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `section_id` | bigint(20) unsigned |  |  | UQ, FK → `sections.id` (restrict) |
| `subject_id` | bigint(20) unsigned |  |  | UQ, FK → `subjects.id` (cascade) |
| `teacher_id` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `starts_on` | date |  |  |  |
| `ended_on` | date | yes |  |  |
| `open_key` | tinyint(1) STORED GENERATED | yes |  | UQ |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `enrollments`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (cascade) |
| `section_id` | bigint(20) unsigned |  |  | UQ, FK → `sections.id` (cascade) |
| `status` | enum('Active','Withdrawn','Completed') |  | `Active` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `calendar_events`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `academic_year_id` | bigint(20) unsigned | yes |  | FK → `academic_years.id` (set null) |
| `title` | varchar(255) |  |  |  |
| `event_type` | varchar(30) |  | `Activity` |  |
| `status` | varchar(20) |  | `Published` |  |
| `start_date` | date |  |  | IX |
| `end_date` | date | yes |  |  |
| `description` | text | yes |  |  |
| `created_by` | bigint(20) unsigned | yes |  | FK → `users.id` (set null) |
| `created_by_role` | varchar(30) | yes |  |  |
| `published_by` | bigint(20) unsigned | yes |  | FK → `users.id` (set null) |
| `published_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Admissions and online registration

### `admission_periods`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `opens_at` | datetime |  |  |  |
| `closes_at` | datetime |  |  |  |
| `note` | text | yes |  |  |
| `agreement_texts` | longtext |  |  |  |
| `closed_early_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `created_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `updated_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `admission_period_grade_levels`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `admission_period_id` | bigint(20) unsigned |  |  | UQ, FK → `admission_periods.id` (cascade) |
| `grade_level_id` | bigint(20) unsigned |  |  | UQ, FK → `grade_levels.id` (restrict) |

### `admission_applications`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `admission_period_id` | bigint(20) unsigned |  |  | FK → `admission_periods.id` (restrict) |
| `reference` | varchar(20) |  |  | UQ |
| `sequence` | int(10) unsigned |  |  |  |
| `status` | enum('Submitted','Under review','Granted','Withheld','Denied') |  | `Submitted` | IX |
| `status_changed_at` | timestamp | yes |  |  |
| `grade_level_id` | bigint(20) unsigned |  |  | FK → `grade_levels.id` (restrict) |
| `student_name` | varchar(255) |  |  |  |
| `student_name_my` | varchar(255) |  |  |  |
| `date_of_birth` | date |  |  |  |
| `nationality` | varchar(60) |  |  |  |
| `ethnicity` | varchar(60) | yes |  |  |
| `gender` | varchar(20) |  |  |  |
| `applicant_type` | enum('new','returning') |  |  |  |
| `last_school` | varchar(255) | yes |  |  |
| `last_attended_yas` | varchar(40) | yes |  |  |
| `blood_type` | varchar(12) | yes |  |  |
| `religion` | varchar(60) | yes |  |  |
| `denomination` | varchar(60) | yes |  |  |
| `baptism_date` | date | yes |  |  |
| `nrc_number` | text | yes |  |  |
| `student_signature_name` | varchar(255) |  |  |  |
| `student_signed_at` | datetime |  |  |  |
| `parent_signature_name` | varchar(255) |  |  |  |
| `parent_signed_at` | datetime |  |  |  |
| `agreement_texts` | longtext |  |  |  |
| `submitted_at` | datetime |  |  |  |
| `ip_hash` | varchar(64) | yes |  |  |
| `converted_student_id` | bigint(20) unsigned | yes |  | FK → `students.id` (set null) |
| `converted_at` | timestamp | yes |  |  |
| `archived_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `admission_application_contacts`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `admission_application_id` | bigint(20) unsigned |  |  | UQ, FK → `admission_applications.id` (cascade) |
| `role` | enum('father','mother','other') |  |  | UQ |
| `name` | varchar(255) | yes |  |  |
| `relationship` | varchar(50) | yes |  |  |
| `occupation` | varchar(100) | yes |  |  |
| `address` | text | yes |  |  |
| `same_address_as_father` | tinyint(1) |  | `0` |  |
| `phone` | varchar(30) | yes |  |  |
| `viber` | varchar(30) | yes |  |  |
| `email` | varchar(255) | yes |  |  |
| `is_main` | tinyint(1) |  | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `admission_application_documents`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `admission_application_id` | bigint(20) unsigned |  |  | FK → `admission_applications.id` (cascade) |
| `item_code` | varchar(4) |  |  |  |
| `stored_path` | varchar(255) |  |  |  |
| `original_name` | varchar(255) |  |  |  |
| `mime` | varchar(100) |  |  |  |
| `size` | int(10) unsigned |  |  |  |
| `uploaded_at` | datetime |  |  |  |
| `removed_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `admission_application_checklist`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `admission_application_id` | bigint(20) unsigned |  |  | UQ, FK → `admission_applications.id` (cascade) |
| `item_code` | varchar(4) |  |  | UQ |
| `will_bring` | tinyint(1) |  | `0` |  |

### `admission_application_events`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `admission_application_id` | bigint(20) unsigned |  |  | FK → `admission_applications.id` (cascade) |
| `from_status` | varchar(20) | yes |  |  |
| `to_status` | varchar(20) |  |  |  |
| `actor_user_id` | bigint(20) unsigned | yes |  | FK → `users.id` (set null) |
| `actor_role` | varchar(30) | yes |  |  |
| `note` | varchar(500) | yes |  |  |
| `created_at` | datetime |  |  |  |

### `admission_application_signoffs`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `admission_application_id` | bigint(20) unsigned |  |  | UQ, FK → `admission_applications.id` (cascade) |
| `box` | enum('treasurer','chaplain','transportation','vp_academic','principal','registrar') |  |  | UQ |
| `signed_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `signed_for_name` | varchar(255) | yes |  |  |
| `note` | varchar(500) | yes |  |  |
| `signed_at` | datetime |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Attendance

### `attendance_records`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (cascade) |
| `section_id` | bigint(20) unsigned |  |  | UQ, FK → `sections.id` (cascade) |
| `term_id` | bigint(20) unsigned |  |  | FK → `terms.id` (restrict) |
| `attendance_date` | date |  |  | UQ |
| `status` | enum('Present','Absent','Tardy','Excused') |  |  |  |
| `remark` | varchar(150) | yes |  |  |
| `absence_notice_id` | bigint(20) unsigned | yes |  | FK → `absence_notices.id` (set null) |
| `recorded_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `absence_notices`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (cascade) |
| `guardian_id` | bigint(20) unsigned |  |  | FK → `guardians.id` (cascade) |
| `from_date` | date |  |  |  |
| `to_date` | date |  |  |  |
| `reason` | varchar(255) | yes |  |  |
| `status` | enum('Submitted','Acknowledged','Cancelled') |  | `Submitted` |  |
| `acknowledged_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (set null) |
| `acknowledged_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `staff_attendance`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `staff_id` | bigint(20) unsigned |  |  | UQ, FK → `staff_profiles.id` (cascade) |
| `attendance_date` | date |  |  | UQ |
| `status` | enum('Present','Absent','Tardy','On-Leave') |  |  |  |
| `remark` | varchar(150) | yes |  |  |
| `leave_request_id` | bigint(20) unsigned | yes |  | FK → `leave_requests.id` (set null) |
| `recorded_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Gradebook and results

### `assessment_categories`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `section_id` | bigint(20) unsigned |  |  | FK → `sections.id` (cascade) |
| `subject_id` | bigint(20) unsigned |  |  | FK → `subjects.id` (cascade) |
| `term_id` | bigint(20) unsigned |  |  | FK → `terms.id` (restrict) |
| `name` | varchar(255) |  |  |  |
| `weight_pct` | decimal(5,2) |  |  |  |
| `template_key` | varchar(20) | yes |  | IX |
| `archived_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `assessments`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `category_id` | bigint(20) unsigned |  |  | FK → `assessment_categories.id` (cascade) |
| `name` | varchar(255) |  |  |  |
| `type` | varchar(20) |  | `assignment` |  |
| `max_score` | decimal(6,2) |  |  |  |
| `archived_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `grades`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `assessment_id` | bigint(20) unsigned |  |  | UQ, FK → `assessments.id` (cascade) |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (cascade) |
| `score` | decimal(6,2) |  |  |  |
| `entered_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `gradebook_template_categories`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `key` | varchar(20) |  |  | UQ |
| `name` | varchar(80) |  |  |  |
| `weight_pct` | decimal(5,2) |  |  |  |
| `sort_order` | tinyint(3) unsigned |  |  |  |
| `source` | varchar(20) |  | `items` |  |
| `pending_question` | varchar(20) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `grade_change_requests`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `assessment_id` | bigint(20) unsigned |  |  | FK → `assessments.id` (restrict) |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `term_id` | bigint(20) unsigned |  |  | FK → `terms.id` (restrict) |
| `old_score` | decimal(8,2) | yes |  |  |
| `new_score` | decimal(8,2) |  |  |  |
| `reason` | varchar(255) |  |  |  |
| `status` | enum('Pending','VP_Approved','Applied','Rejected','Cancelled') |  | `Pending` |  |
| `requested_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `vp_approved_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (restrict) |
| `vp_approved_at` | timestamp | yes |  |  |
| `principal_approved_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (restrict) |
| `principal_approved_at` | timestamp | yes |  |  |
| `applied_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `grading_schemes`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `code` | varchar(20) |  |  | UQ |
| `name` | varchar(60) |  |  |  |
| `result_basis` | varchar(20) |  |  |  |
| `result_max` | decimal(5,2) |  |  |  |
| `mark_decimals` | tinyint(3) unsigned |  | `0` |  |
| `result_decimals` | tinyint(3) unsigned |  | `0` |  |
| `rounding_mode` | varchar(10) |  | `half_up` |  |
| `subject_fail_rule` | varchar(20) |  |  |  |
| `failed_ranking` | varchar(20) |  | `not_ranked` |  |
| `tie_ranking` | varchar(10) |  | `dense` |  |
| `rank_basis` | varchar(10) |  | `result` |  |
| `uses_gradebook_template` | tinyint(1) |  | `0` |  |
| `pending_question` | varchar(20) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `grading_scheme_bands`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `grading_scheme_id` | bigint(20) unsigned |  |  | FK → `grading_schemes.id` (restrict) |
| `kind` | varchar(10) |  |  | IX |
| `label` | varchar(20) |  |  |  |
| `min` | decimal(5,2) |  |  |  |
| `max` | decimal(5,2) |  |  |  |
| `value` | decimal(4,2) | yes |  |  |
| `is_fail` | tinyint(1) |  | `0` |  |
| `pending_question` | varchar(10) | yes |  |  |
| `archived_at` | timestamp | yes |  | IX |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `grade_scale_bands`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `department_id` | bigint(20) unsigned |  |  | FK → `departments.id` (cascade) |
| `letter` | varchar(5) |  |  |  |
| `min_score` | decimal(5,2) |  |  |  |
| `gpa_point` | decimal(3,2) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `report_rules`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `key` | varchar(40) |  |  | UQ |
| `value` | varchar(120) |  |  |  |
| `pending_question` | varchar(20) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `result_freezes`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `term_id` | bigint(20) unsigned | yes |  | FK → `terms.id` (restrict) |
| `rules` | varchar(20) |  | `current` |  |
| `reason` | text | yes |  |  |
| `curriculum` | longtext | yes |  |  |
| `attendance_rules` | longtext | yes |  |  |
| `result_rules` | longtext | yes |  |  |
| `frozen_at` | timestamp on update current_timestamp() |  | `current_timestamp()` |  |
| `frozen_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `lifted_at` | timestamp | yes |  | IX |
| `lifted_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `result_freeze_schemes`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `result_freeze_id` | bigint(20) unsigned |  |  | UQ, FK → `result_freezes.id` (restrict) |
| `grading_scheme_id` | bigint(20) unsigned |  |  | UQ, FK → `grading_schemes.id` (restrict) |
| `settings` | longtext |  |  |  |
| `mark_bands` | longtext |  |  |  |
| `result_bands` | longtext |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `student_results`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `result_freeze_id` | bigint(20) unsigned |  |  | FK → `result_freezes.id` (restrict) |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `section_id` | bigint(20) unsigned |  |  | FK → `sections.id` (restrict) |
| `grade_level_id` | bigint(20) unsigned | yes |  | FK → `grade_levels.id` (restrict) |
| `grading_scheme_id` | bigint(20) unsigned | yes |  | FK → `grading_schemes.id` (restrict) |
| `result_basis` | varchar(20) | yes |  |  |
| `status` | varchar(20) |  |  |  |
| `status_reason` | text | yes |  |  |
| `result_value` | decimal(5,2) | yes |  |  |
| `result_unrounded` | decimal(9,4) | yes |  |  |
| `average_value` | decimal(7,2) | yes |  |  |
| `class_label` | varchar(20) | yes |  |  |
| `class_pending` | varchar(20) | yes |  |  |
| `passed` | tinyint(1) | yes |  |  |
| `outcome` | varchar(12) | yes |  |  |
| `dhsc_eligible` | tinyint(1) | yes |  |  |
| `position` | smallint(5) unsigned | yes |  |  |
| `ranked_count` | smallint(5) unsigned | yes |  |  |
| `days_absent` | smallint(5) unsigned | yes |  |  |
| `attendance_pct` | decimal(6,2) | yes |  |  |
| `recommendation` | varchar(20) | yes |  |  |
| `superseded_at` | timestamp | yes |  | IX |
| `superseded_reason` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `student_subject_results`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_result_id` | bigint(20) unsigned |  |  | FK → `student_results.id` (restrict) |
| `subject_id` | bigint(20) unsigned |  |  | FK → `subjects.id` (restrict) |
| `subject_offering_id` | bigint(20) unsigned | yes |  | FK → `subject_offerings.id` (restrict) |
| `report_label` | varchar(60) |  |  |  |
| `sort_order` | smallint(5) unsigned |  |  |  |
| `in_curriculum` | tinyint(1) |  | `1` |  |
| `is_compulsory` | tinyint(1) |  | `1` |  |
| `elective_slot` | varchar(10) | yes |  |  |
| `track` | varchar(20) | yes |  |  |
| `taken` | tinyint(1) |  | `1` |  |
| `counts_in_result` | tinyint(1) |  | `0` |  |
| `grading_mode` | varchar(20) | yes |  |  |
| `credit_hours` | decimal(3,1) | yes |  |  |
| `mark` | decimal(5,2) | yes |  |  |
| `rounded_mark` | decimal(5,2) | yes |  |  |
| `band_label` | varchar(20) | yes |  |  |
| `band_value` | decimal(4,2) | yes |  |  |
| `is_fail` | tinyint(1) | yes |  |  |
| `pending_question` | varchar(10) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `subject_statuses`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (restrict) |
| `section_id` | bigint(20) unsigned |  |  | FK → `sections.id` (restrict) |
| `subject_id` | bigint(20) unsigned |  |  | UQ, FK → `subjects.id` (restrict) |
| `term_id` | bigint(20) unsigned |  |  | UQ, FK → `terms.id` (restrict) |
| `status` | enum('Pass','Incomplete','Complete') |  |  |  |
| `recorded_by` | bigint(20) unsigned | yes |  | FK → `users.id` (set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `dhsc_results`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (restrict) |
| `academic_year_id` | bigint(20) unsigned |  |  | UQ, FK → `academic_years.id` (restrict) |
| `section_id` | bigint(20) unsigned |  |  | FK → `sections.id` (restrict) |
| `grading_scheme_id` | bigint(20) unsigned |  |  | FK → `grading_schemes.id` (restrict) |
| `total_points` | decimal(6,2) |  |  |  |
| `calculated_class` | varchar(20) | yes |  |  |
| `class_label` | varchar(20) | yes |  |  |
| `passed` | tinyint(1) |  |  |  |
| `class_reason` | varchar(500) | yes |  |  |
| `entered_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `updated_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `dhsc_result_subjects`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `dhsc_result_id` | bigint(20) unsigned |  |  | UQ, FK → `dhsc_results.id` (cascade) |
| `subject_id` | bigint(20) unsigned |  |  | UQ, FK → `subjects.id` (restrict) |
| `report_label` | varchar(60) |  |  |  |
| `sort_order` | smallint(5) unsigned |  | `0` |  |
| `mark` | decimal(5,2) |  |  |  |
| `letter` | varchar(20) | yes |  |  |
| `points` | decimal(5,2) | yes |  |  |
| `is_fail` | tinyint(1) |  | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `dhsc_result_documents`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `path` | varchar(255) |  |  |  |
| `original_name` | varchar(255) |  |  |  |
| `mime` | varchar(50) |  |  |  |
| `size` | int(10) unsigned |  |  |  |
| `sha256` | char(64) |  |  |  |
| `uploaded_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Report cards, promotion and documents

### `report_card_comments`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (cascade) |
| `term_id` | bigint(20) unsigned |  |  | UQ, FK → `terms.id` (restrict) |
| `staff_id` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `comment` | varchar(500) |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `personality_ratings`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (restrict) |
| `term_id` | bigint(20) unsigned |  |  | UQ, FK → `terms.id` (restrict) |
| `trait` | varchar(30) |  |  | UQ |
| `rating` | char(1) |  |  |  |
| `rated_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `report_acknowledgements`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `term_id` | bigint(20) unsigned |  |  | FK → `terms.id` (restrict) |
| `student_id` | bigint(20) unsigned | yes |  | FK → `students.id` (restrict) |
| `section_id` | bigint(20) unsigned | yes |  | FK → `sections.id` (restrict) |
| `role` | varchar(20) |  |  | IX |
| `user_id` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `acknowledged_at` | timestamp on update current_timestamp() |  | `current_timestamp()` |  |
| `note` | varchar(500) | yes |  |  |
| `result_freeze_id` | bigint(20) unsigned | yes |  | FK → `result_freezes.id` (restrict) |
| `withdrawn_at` | timestamp | yes |  | IX |
| `withdrawn_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `promotion_batches`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `from_section_id` | bigint(20) unsigned |  |  | FK → `sections.id` (restrict) |
| `prepared_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `status` | enum('Pending','VP_Approved','Rejected','Applied') |  | `Pending` |  |
| `vp_approved_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (set null) |
| `vp_approved_at` | datetime | yes |  |  |
| `principal_approved_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (set null) |
| `principal_approved_at` | datetime | yes |  |  |
| `return_reason` | varchar(500) | yes |  |  |
| `applied_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `promotion_batch_items`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `promotion_batch_id` | bigint(20) unsigned |  |  | UQ, FK → `promotion_batches.id` (cascade) |
| `student_id` | bigint(20) unsigned |  |  | UQ, FK → `students.id` (cascade) |
| `action` | enum('Promote','Retain','Graduate','Hold') |  | `Promote` |  |
| `to_section_id` | bigint(20) unsigned | yes |  | FK → `sections.id` (set null) |
| `recommended_action` | varchar(20) | yes |  |  |
| `recommendation_basis` | varchar(255) | yes |  |  |
| `override_reason` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `document_requests`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (cascade) |
| `type` | enum('Transcript','Report Card','Transfer/Leaving Certificate','Completion Certificate','Enrollment Certificate','Statement of Marks') |  |  |  |
| `status` | enum('Draft','Pending Approval','Approved','Returned','Ready','Printed') |  | `Draft` |  |
| `prepared_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `approved_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (set null) |
| `approved_at` | datetime | yes |  |  |
| `principal_approved_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (set null) |
| `principal_approved_at` | datetime | yes |  |  |
| `return_reason` | varchar(500) | yes |  |  |
| `generated_at` | datetime | yes |  |  |
| `notes` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `statements_of_marks`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `document_request_id` | bigint(20) unsigned |  |  | UQ, FK → `document_requests.id` (restrict) |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `section_id` | bigint(20) unsigned |  |  | FK → `sections.id` (restrict) |
| `grade_level_id` | bigint(20) unsigned |  |  | FK → `grade_levels.id` (restrict) |
| `layout` | varchar(10) |  |  |  |
| `examination_date` | varchar(60) |  |  |  |
| `issue_date` | date |  |  |  |
| `examination_centre` | varchar(120) | yes |  |  |
| `result_freeze_id` | bigint(20) unsigned | yes |  | FK → `result_freezes.id` (restrict) |
| `content` | longtext | yes |  |  |
| `issued_at` | datetime | yes |  |  |
| `issued_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `student_exit_requests`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `source_type` | varchar(50) |  |  | IX |
| `source_id` | bigint(20) unsigned |  |  | IX |
| `reason` | text |  |  |  |
| `status` | enum('Pending','Processed','Withdrawn') |  | `Pending` | IX |
| `processed_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (restrict) |
| `processed_at` | datetime | yes |  |  |
| `withdrawn_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (restrict) |
| `withdrawn_at` | datetime | yes |  |  |
| `withdraw_reason` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Behaviour

### `behavior_categories`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `name` | varchar(100) |  |  | UQ |
| `description` | varchar(255) | yes |  |  |
| `is_active` | tinyint(1) |  | `1` |  |
| `sort_order` | smallint(5) unsigned |  | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `behavior_reports`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `reported_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `source` | enum('Teacher','VP') |  |  |  |
| `incident_date` | date |  |  |  |
| `behavior_category_id` | bigint(20) unsigned |  |  | FK → `behavior_categories.id` (restrict) |
| `description` | text |  |  |  |
| `is_office_referral` | tinyint(1) |  | `0` |  |
| `status` | enum('Submitted','Dismissed','Deducted','Voided') |  | `Submitted` | IX |
| `reviewed_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (restrict) |
| `reviewed_at` | datetime | yes |  |  |
| `dismiss_reason` | text | yes |  |  |
| `voided_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (restrict) |
| `voided_at` | datetime | yes |  |  |
| `void_reason` | text | yes |  |  |
| `version` | smallint(5) unsigned |  | `1` |  |
| `edited_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `behavior_report_versions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `behavior_report_id` | bigint(20) unsigned |  |  | UQ, FK → `behavior_reports.id` (restrict) |
| `version` | smallint(5) unsigned |  |  | UQ |
| `incident_date` | date |  |  |  |
| `behavior_category_id` | bigint(20) unsigned |  |  | FK → `behavior_categories.id` (restrict) |
| `description` | text |  |  |  |
| `is_office_referral` | tinyint(1) |  |  |  |
| `recorded_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `recorded_at` | datetime |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `behavior_ledger_entries`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `type` | enum('Deduction','Restoration') |  |  |  |
| `points_requested` | smallint(5) unsigned |  |  |  |
| `points_applied` | smallint(5) unsigned |  |  |  |
| `reason` | text |  |  |  |
| `behavior_report_id` | bigint(20) unsigned | yes |  | FK → `behavior_reports.id` (restrict) |
| `restores_entry_id` | bigint(20) unsigned | yes |  | FK → `behavior_ledger_entries.id` (restrict) |
| `score_before` | tinyint(3) unsigned |  |  |  |
| `score_after` | tinyint(3) unsigned |  |  |  |
| `actor_id` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `behavior_flags`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `stage` | enum('Warning','FinalWarning','ExpulsionReview') |  |  | IX |
| `threshold_at_open` | tinyint(3) unsigned |  |  |  |
| `score_at_open` | tinyint(3) unsigned |  |  |  |
| `opened_by_entry_id` | bigint(20) unsigned |  |  | FK → `behavior_ledger_entries.id` (restrict) |
| `opened_at` | datetime |  |  |  |
| `closed_at` | datetime | yes |  | IX |
| `closed_by_entry_id` | bigint(20) unsigned | yes |  | FK → `behavior_ledger_entries.id` (restrict) |
| `close_reason` | varchar(255) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `behavior_cases`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `academic_year_id` | bigint(20) unsigned |  |  | FK → `academic_years.id` (restrict) |
| `opened_by_flag_id` | bigint(20) unsigned |  |  | FK → `behavior_flags.id` (restrict) |
| `status` | enum('Open','Decided') |  | `Open` | IX |
| `round` | tinyint(3) unsigned |  | `1` |  |
| `awaiting` | enum('VP','Principal') | yes | `VP` |  |
| `outcome` | enum('Expel','Monitor','Close') | yes |  |  |
| `resolution` | enum('Agreed','DefaultAfterRounds') | yes |  |  |
| `decided_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `behavior_case_decisions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `behavior_case_id` | bigint(20) unsigned |  |  | UQ, FK → `behavior_cases.id` (restrict) |
| `round` | tinyint(3) unsigned |  |  | UQ |
| `role` | enum('VP','Principal') |  |  | UQ |
| `decision` | enum('Expel','Monitor','Close') |  |  |  |
| `reason` | text |  |  |  |
| `decided_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `decided_at` | datetime |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Lesson plans

### `lesson_plans`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `teacher_id` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `section_id` | bigint(20) unsigned |  |  | FK → `sections.id` (restrict) |
| `subject_id` | bigint(20) unsigned |  |  | FK → `subjects.id` (restrict) |
| `term_id` | bigint(20) unsigned |  |  | FK → `terms.id` (restrict) |
| `title` | varchar(150) |  |  |  |
| `note` | varchar(1000) | yes |  |  |
| `status` | enum('Submitted','Approved','NeedsChanges') |  | `Submitted` | IX |
| `current_version` | smallint(5) unsigned |  | `1` |  |
| `submitted_at` | datetime |  |  | IX |
| `reviewed_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `lesson_plan_versions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `lesson_plan_id` | bigint(20) unsigned |  |  | UQ, FK → `lesson_plans.id` (cascade) |
| `version` | smallint(5) unsigned |  |  | UQ |
| `stored_path` | varchar(255) |  |  |  |
| `original_name` | varchar(255) |  |  |  |
| `mime_type` | varchar(100) |  |  |  |
| `size_bytes` | int(10) unsigned |  |  |  |
| `sha256` | char(64) |  |  |  |
| `uploaded_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `created_at` | timestamp | yes |  |  |

### `lesson_plan_reviews`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `lesson_plan_id` | bigint(20) unsigned |  |  | FK → `lesson_plans.id` (restrict) |
| `lesson_plan_version_id` | bigint(20) unsigned |  |  | FK → `lesson_plan_versions.id` (restrict) |
| `reviewer_id` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `decision` | enum('Approved','NeedsChanges') |  |  |  |
| `comment` | varchar(1000) | yes |  |  |
| `created_at` | timestamp | yes |  |  |

## Fees (school schedule)

### `fee_categories`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `key` | varchar(20) |  |  | UQ |
| `label` | varchar(40) |  |  |  |
| `position` | smallint(5) unsigned |  |  |  |
| `restricted_by_default` | tinyint(1) |  | `0` |  |
| `pending_question` | varchar(20) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `fee_category_rules`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `fee_category_id` | bigint(20) unsigned |  |  | FK → `fee_categories.id` (restrict) |
| `keyword` | varchar(60) | yes |  |  |
| `cr_credit` | tinyint(1) |  | `0` |  |
| `position` | smallint(5) unsigned | yes |  |  |
| `active` | tinyint(1) |  | `1` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `fee_schedules`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `academic_year_id` | bigint(20) unsigned |  |  | UQ, FK → `academic_years.id` (restrict) |
| `currency` | char(3) |  | `MMK` |  |
| `payment_note` | varchar(255) | yes |  |  |
| `discount_notes` | text | yes |  |  |
| `published_at` | datetime | yes |  |  |
| `published_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `fee_schedule_items`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `fee_schedule_id` | bigint(20) unsigned |  |  | UQ, FK → `fee_schedules.id` (restrict) |
| `grade_level_id` | bigint(20) unsigned |  |  | UQ, FK → `grade_levels.id` (restrict) |
| `fee_type` | varchar(10) |  |  | UQ |
| `amount` | decimal(12,2) |  |  |  |
| `instalments` | tinyint(3) unsigned |  | `1` |  |
| `new_students_only` | tinyint(1) |  | `0` |  |
| `due_month` | date | yes |  |  |
| `pending_question` | varchar(20) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `fee_schedule_instalments`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `fee_schedule_item_id` | bigint(20) unsigned |  |  | UQ, FK → `fee_schedule_items.id` (restrict) |
| `number` | tinyint(3) unsigned |  |  | UQ |
| `amount` | decimal(12,2) |  |  |  |
| `due_month` | date |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `imported_fee_records`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `student_id` | bigint(20) unsigned | yes |  | FK → `students.id` (set null) |
| `import_batch_id` | bigint(20) unsigned |  |  | FK → `import_batches.id` (cascade) |
| `raw_student_key` | varchar(60) | yes |  |  |
| `raw_student_name` | varchar(150) | yes |  |  |
| `txn_date` | date |  |  |  |
| `description` | varchar(150) | yes |  |  |
| `amount` | decimal(12,2) |  |  |  |
| `balance` | decimal(12,2) |  |  |  |
| `status` | enum('Owed','Paid','Partial','Outstanding') |  |  |  |
| `is_restricted` | tinyint(1) |  | `0` |  |
| `is_held` | tinyint(1) |  | `0` |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `import_batches`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `uploaded_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `period` | varchar(255) |  |  |  |
| `source_file` | varchar(255) | yes |  |  |
| `row_count` | int(11) |  | `0` |  |
| `uploaded_at` | datetime |  |  |  |
| `published_at` | datetime | yes |  |  |
| `restricted_confirmed_at` | datetime | yes |  |  |
| `restricted_confirmed_by` | bigint(20) unsigned | yes |  | FK → `users.id` (set null) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Fees (Sun ledger)

### `sun_import_batches`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `uploaded_by` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `source_file` | varchar(255) |  |  |  |
| `file_sha256` | char(64) |  |  | IX |
| `stored_path` | varchar(255) | yes |  |  |
| `fiscal_year` | smallint(5) unsigned |  |  |  |
| `period_from` | varchar(7) |  |  |  |
| `period_to` | varchar(7) |  |  |  |
| `account_code_from` | varchar(20) |  |  |  |
| `account_code_to` | varchar(20) |  |  |  |
| `printed_at` | varchar(16) | yes |  |  |
| `accounts_count` | int(10) unsigned |  | `0` |  |
| `lines_count` | int(10) unsigned |  | `0` |  |
| `new_lines` | int(10) unsigned |  | `0` |  |
| `updated_lines` | int(10) unsigned |  | `0` |  |
| `missing_lines` | int(10) unsigned |  | `0` |  |
| `matched_accounts` | int(10) unsigned |  | `0` |  |
| `unmatched_accounts` | int(10) unsigned |  | `0` |  |
| `new_accounts` | int(10) unsigned |  | `0` |  |
| `warnings` | longtext | yes |  |  |
| `control_balance` | decimal(14,2) |  | `0.00` |  |
| `published_at` | datetime | yes |  |  |
| `published_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `reverted_at` | datetime | yes |  |  |
| `reverted_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sun_accounts`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `code` | varchar(20) |  |  | UQ |
| `is_control` | tinyint(1) |  | `0` |  |
| `not_isms_student` | tinyint(1) |  | `0` |  |
| `name_as_printed` | varchar(80) |  |  |  |
| `first_seen_year` | smallint(5) unsigned |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sun_account_balances`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `sun_account_id` | bigint(20) unsigned |  |  | UQ, FK → `sun_accounts.id` (restrict) |
| `fiscal_year` | smallint(5) unsigned |  |  | UQ |
| `opening_balance` | decimal(14,2) |  |  |  |
| `closing_balance` | decimal(14,2) |  |  |  |
| `account_name_as_printed` | varchar(80) |  |  |  |
| `is_control` | tinyint(1) |  | `0` |  |
| `created_batch_id` | bigint(20) unsigned |  |  | FK → `sun_import_batches.id` (restrict) |
| `last_batch_id` | bigint(20) unsigned |  |  | FK → `sun_import_batches.id` (restrict) |
| `removed_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sun_account_links`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `sun_account_id` | bigint(20) unsigned |  |  | FK → `sun_accounts.id` (restrict) |
| `student_id` | bigint(20) unsigned |  |  | FK → `students.id` (restrict) |
| `from_fiscal_year` | smallint(5) unsigned |  |  | IX |
| `to_fiscal_year` | smallint(5) unsigned | yes |  |  |
| `accepted_name` | varchar(80) |  |  |  |
| `linked_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `linked_at` | datetime | yes |  |  |
| `ended_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `ended_at` | datetime | yes |  |  |
| `voided_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `voided_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |
| `open_account_id` | bigint(20) unsigned STORED GENERATED | yes |  | UQ |
| `open_student_id` | bigint(20) unsigned STORED GENERATED | yes |  | UQ |

### `sun_account_reviews`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `sun_account_id` | bigint(20) unsigned |  |  | UQ, FK → `sun_accounts.id` (restrict) |
| `fiscal_year` | smallint(5) unsigned |  |  | UQ |
| `previous_name` | varchar(80) |  |  |  |
| `printed_name` | varchar(80) |  |  |  |
| `status` | varchar(10) |  | `pending` |  |
| `resolved_by` | bigint(20) unsigned | yes |  | FK → `users.id` (restrict) |
| `resolved_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sun_ledger_lines`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `sun_account_id` | bigint(20) unsigned |  |  | FK → `sun_accounts.id` (restrict) |
| `sun_account_code` | varchar(20) |  |  | UQ |
| `created_batch_id` | bigint(20) unsigned |  |  | FK → `sun_import_batches.id` (restrict) |
| `last_batch_id` | bigint(20) unsigned |  |  | FK → `sun_import_batches.id` (restrict) |
| `fiscal_year` | smallint(5) unsigned |  |  | UQ |
| `period` | tinyint(3) unsigned |  |  |  |
| `period_month` | date |  |  |  |
| `txn_date` | date | yes |  |  |
| `date_suspect` | tinyint(1) |  | `0` |  |
| `journal_type` | varchar(4) |  |  | UQ |
| `reference` | varchar(20) |  |  |  |
| `journal_no` | varchar(12) |  |  | UQ |
| `journal_line` | int(10) unsigned |  |  | UQ |
| `allocated` | tinyint(1) |  | `1` |  |
| `amount` | decimal(14,2) |  |  |  |
| `running_balance` | decimal(14,2) |  |  |  |
| `memo` | varchar(255) |  | `` |  |
| `category` | varchar(20) |  |  |  |
| `category_overridden` | tinyint(1) |  | `0` |  |
| `billed_month` | date | yes |  |  |
| `is_restricted` | tinyint(1) |  | `0` |  |
| `restricted_overridden` | tinyint(1) |  | `0` |  |
| `missing_from_latest` | tinyint(1) |  | `0` |  |
| `file_line` | int(10) unsigned | yes |  |  |
| `removed_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sun_ledger_versions`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `batch_id` | bigint(20) unsigned |  |  | FK → `sun_import_batches.id` (restrict) |
| `record_type` | varchar(10) |  |  | IX |
| `record_id` | bigint(20) unsigned |  |  | IX |
| `previous` | longtext | yes |  |  |
| `reverted_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `sun_family_statements`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `sun_account_id` | bigint(20) unsigned |  |  | UQ, FK → `sun_accounts.id` (restrict) |
| `student_id` | bigint(20) unsigned | yes |  | FK → `students.id` (restrict) |
| `fiscal_year` | smallint(5) unsigned |  |  | UQ |
| `batch_id` | bigint(20) unsigned |  |  | UQ, FK → `sun_import_batches.id` (restrict) |
| `content` | longtext |  |  |  |
| `closing_balance` | decimal(14,2) |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Staff leave

### `leave_types`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `name` | varchar(30) |  |  | UQ |
| `is_paid` | tinyint(1) |  |  |  |
| `default_days` | smallint(5) unsigned | yes |  |  |
| `pending_question` | varchar(20) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `leave_balances`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `staff_id` | bigint(20) unsigned |  |  | UQ, FK → `staff_profiles.id` (cascade) |
| `leave_type_id` | bigint(20) unsigned |  |  | UQ, FK → `leave_types.id` (restrict) |
| `year` | smallint(6) |  |  | UQ |
| `allocated` | smallint(6) |  |  |  |
| `pending` | smallint(6) |  | `0` |  |
| `used` | smallint(6) |  | `0` |  |
| `low_balance_notified_at` | datetime | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `leave_requests`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `staff_id` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (cascade) |
| `leave_type_id` | bigint(20) unsigned |  |  | FK → `leave_types.id` (restrict) |
| `from_date` | date |  |  |  |
| `to_date` | date |  |  |  |
| `days` | smallint(6) |  |  |  |
| `reason` | varchar(255) | yes |  |  |
| `status` | enum('Pending','Approved','Rejected','Cancelled') |  | `Pending` |  |
| `submitted_by` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `decided_by` | bigint(20) unsigned | yes |  | FK → `staff_profiles.id` (set null) |
| `decided_at` | datetime | yes |  |  |
| `rejection_reason` | varchar(500) | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Communication

### `announcements`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `author_id` | bigint(20) unsigned |  |  | FK → `staff_profiles.id` (restrict) |
| `title` | varchar(255) |  |  |  |
| `body` | text |  |  |  |
| `audience_type` | enum('School','Department','Section','Staff','Guardians','Students') |  |  |  |
| `audience_id` | bigint(20) unsigned | yes |  |  |
| `published_at` | datetime |  |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `notifications`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | char(36) |  |  | PK |
| `type` | varchar(255) |  |  |  |
| `notifiable_type` | varchar(255) |  |  | IX |
| `notifiable_id` | bigint(20) unsigned |  |  | IX |
| `data` | text |  |  |  |
| `read_at` | timestamp | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Audit and settings

### `audit_logs`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `user_id` | bigint(20) unsigned |  |  | FK → `users.id` (restrict) |
| `role` | varchar(30) |  |  |  |
| `ip_address` | varchar(45) | yes |  |  |
| `user_agent` | varchar(500) | yes |  |  |
| `device` | varchar(60) | yes |  |  |
| `action` | varchar(255) |  |  |  |
| `entity_type` | varchar(80) |  |  |  |
| `entity_id` | bigint(20) unsigned | yes |  |  |
| `details` | longtext | yes |  |  |
| `created_at` | timestamp |  | `current_timestamp()` |  |
| `prev_hash` | char(64) | yes |  |  |
| `hash` | char(64) | yes |  |  |

### `audit_chain_head`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | tinyint(3) unsigned |  |  | PK |
| `last_log_id` | bigint(20) unsigned | yes |  |  |
| `hash` | varchar(64) | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

### `system_settings`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `key` | varchar(255) |  |  | UQ |
| `value` | text | yes |  |  |
| `created_at` | timestamp | yes |  |  |
| `updated_at` | timestamp | yes |  |  |

## Framework (Laravel)

### `cache`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `key` | varchar(255) |  |  | PK |
| `value` | mediumtext |  |  |  |
| `expiration` | int(11) |  |  |  |

### `cache_locks`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `key` | varchar(255) |  |  | PK |
| `owner` | varchar(255) |  |  |  |
| `expiration` | int(11) |  |  |  |

### `jobs`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `queue` | varchar(255) |  |  | IX |
| `payload` | longtext |  |  |  |
| `attempts` | tinyint(3) unsigned |  |  |  |
| `reserved_at` | int(10) unsigned | yes |  |  |
| `available_at` | int(10) unsigned |  |  |  |
| `created_at` | int(10) unsigned |  |  |  |

### `job_batches`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | varchar(255) |  |  | PK |
| `name` | varchar(255) |  |  |  |
| `total_jobs` | int(11) |  |  |  |
| `pending_jobs` | int(11) |  |  |  |
| `failed_jobs` | int(11) |  |  |  |
| `failed_job_ids` | longtext |  |  |  |
| `options` | mediumtext | yes |  |  |
| `cancelled_at` | int(11) | yes |  |  |
| `created_at` | int(11) |  |  |  |
| `finished_at` | int(11) | yes |  |  |

### `failed_jobs`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | bigint(20) unsigned auto_increment |  |  | PK |
| `uuid` | varchar(255) |  |  | UQ |
| `connection` | text |  |  |  |
| `queue` | text |  |  |  |
| `payload` | longtext |  |  |  |
| `exception` | longtext |  |  |  |
| `failed_at` | timestamp |  | `current_timestamp()` |  |

### `migrations`

| Column | Type | Null | Default | Keys |
|---|---|---|---|---|
| `id` | int(10) unsigned auto_increment |  |  | PK |
| `migration` | varchar(255) |  |  |  |
| `batch` | int(11) |  |  |  |
