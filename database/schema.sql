-- ISMS database schema (structure only, no data).
-- Generated from a fresh database migrated to commit 196193b of main (149 migrations, 102 tables),
-- with mysqldump --no-data --routines --skip-dump-date on MariaDB 10.4 (XAMPP). AUTO_INCREMENT values removed.
-- Rebuild it with: php artisan migrate (on an empty database), then mysqldump as above.


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
DROP TABLE IF EXISTS `absence_notices`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `absence_notices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `guardian_id` bigint(20) unsigned NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('Submitted','Acknowledged','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Submitted',
  `acknowledged_by` bigint(20) unsigned DEFAULT NULL,
  `acknowledged_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `absence_notices_student_id_foreign` (`student_id`),
  KEY `absence_notices_guardian_id_foreign` (`guardian_id`),
  KEY `absence_notices_acknowledged_by_foreign` (`acknowledged_by`),
  CONSTRAINT `absence_notices_acknowledged_by_foreign` FOREIGN KEY (`acknowledged_by`) REFERENCES `staff_profiles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `absence_notices_guardian_id_foreign` FOREIGN KEY (`guardian_id`) REFERENCES `guardians` (`id`) ON DELETE CASCADE,
  CONSTRAINT `absence_notices_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `academic_years`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `academic_years` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `year_label` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `starts_on` date DEFAULT NULL,
  `ends_on` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `academic_years_year_label_unique` (`year_label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_application_checklist`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_application_checklist` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_application_id` bigint(20) unsigned NOT NULL,
  `item_code` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `will_bring` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admission_checklist_item_unique` (`admission_application_id`,`item_code`),
  CONSTRAINT `admission_application_checklist_admission_application_id_foreign` FOREIGN KEY (`admission_application_id`) REFERENCES `admission_applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_application_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_application_contacts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_application_id` bigint(20) unsigned NOT NULL,
  `role` enum('father','mother','other') COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `relationship` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `occupation` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `same_address_as_father` tinyint(1) NOT NULL DEFAULT 0,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `viber` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_main` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admission_contact_role_unique` (`admission_application_id`,`role`),
  CONSTRAINT `admission_application_contacts_admission_application_id_foreign` FOREIGN KEY (`admission_application_id`) REFERENCES `admission_applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_application_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_application_documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_application_id` bigint(20) unsigned NOT NULL,
  `item_code` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `size` int(10) unsigned NOT NULL,
  `uploaded_at` datetime NOT NULL,
  `removed_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `admission_application_documents_admission_application_id_foreign` (`admission_application_id`),
  CONSTRAINT `admission_application_documents_admission_application_id_foreign` FOREIGN KEY (`admission_application_id`) REFERENCES `admission_applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_application_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_application_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_application_id` bigint(20) unsigned NOT NULL,
  `from_status` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `to_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `actor_user_id` bigint(20) unsigned DEFAULT NULL,
  `actor_role` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `admission_application_events_admission_application_id_foreign` (`admission_application_id`),
  KEY `admission_application_events_actor_user_id_foreign` (`actor_user_id`),
  CONSTRAINT `admission_application_events_actor_user_id_foreign` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `admission_application_events_admission_application_id_foreign` FOREIGN KEY (`admission_application_id`) REFERENCES `admission_applications` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_application_signoffs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_application_signoffs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_application_id` bigint(20) unsigned NOT NULL,
  `box` enum('treasurer','chaplain','transportation','vp_academic','principal','registrar') COLLATE utf8mb4_unicode_ci NOT NULL,
  `signed_by` bigint(20) unsigned NOT NULL,
  `signed_for_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `signed_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admission_signoff_box_unique` (`admission_application_id`,`box`),
  KEY `admission_application_signoffs_signed_by_foreign` (`signed_by`),
  CONSTRAINT `admission_application_signoffs_admission_application_id_foreign` FOREIGN KEY (`admission_application_id`) REFERENCES `admission_applications` (`id`) ON DELETE CASCADE,
  CONSTRAINT `admission_application_signoffs_signed_by_foreign` FOREIGN KEY (`signed_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_applications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_applications` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_period_id` bigint(20) unsigned NOT NULL,
  `reference` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sequence` int(10) unsigned NOT NULL,
  `status` enum('Submitted','Under review','Granted','Withheld','Denied') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Submitted',
  `status_changed_at` timestamp NULL DEFAULT NULL,
  `grade_level_id` bigint(20) unsigned NOT NULL,
  `student_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `student_name_my` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `date_of_birth` date NOT NULL,
  `nationality` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ethnicity` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `applicant_type` enum('new','returning') COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_school` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_attended_yas` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `blood_type` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `religion` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `denomination` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `baptism_date` date DEFAULT NULL,
  `nrc_number` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `student_signature_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `student_signed_at` datetime NOT NULL,
  `parent_signature_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `parent_signed_at` datetime NOT NULL,
  `agreement_texts` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`agreement_texts`)),
  `submitted_at` datetime NOT NULL,
  `ip_hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `converted_student_id` bigint(20) unsigned DEFAULT NULL,
  `converted_at` timestamp NULL DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admission_applications_reference_unique` (`reference`),
  KEY `admission_applications_grade_level_id_foreign` (`grade_level_id`),
  KEY `admission_applications_converted_student_id_foreign` (`converted_student_id`),
  KEY `admission_applications_admission_period_id_status_index` (`admission_period_id`,`status`),
  KEY `admission_applications_admission_period_id_grade_level_id_index` (`admission_period_id`,`grade_level_id`),
  CONSTRAINT `admission_applications_admission_period_id_foreign` FOREIGN KEY (`admission_period_id`) REFERENCES `admission_periods` (`id`),
  CONSTRAINT `admission_applications_converted_student_id_foreign` FOREIGN KEY (`converted_student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL,
  CONSTRAINT `admission_applications_grade_level_id_foreign` FOREIGN KEY (`grade_level_id`) REFERENCES `grade_levels` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_period_grade_levels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_period_grade_levels` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `admission_period_id` bigint(20) unsigned NOT NULL,
  `grade_level_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admission_period_grade_unique` (`admission_period_id`,`grade_level_id`),
  KEY `admission_period_grade_levels_grade_level_id_foreign` (`grade_level_id`),
  CONSTRAINT `admission_period_grade_levels_admission_period_id_foreign` FOREIGN KEY (`admission_period_id`) REFERENCES `admission_periods` (`id`) ON DELETE CASCADE,
  CONSTRAINT `admission_period_grade_levels_grade_level_id_foreign` FOREIGN KEY (`grade_level_id`) REFERENCES `grade_levels` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `admission_periods`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `admission_periods` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `opens_at` datetime NOT NULL,
  `closes_at` datetime NOT NULL,
  `note` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `agreement_texts` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`agreement_texts`)),
  `closed_early_at` timestamp NULL DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint(20) unsigned NOT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `admission_periods_academic_year_id_foreign` (`academic_year_id`),
  KEY `admission_periods_created_by_foreign` (`created_by`),
  KEY `admission_periods_updated_by_foreign` (`updated_by`),
  CONSTRAINT `admission_periods_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `admission_periods_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`),
  CONSTRAINT `admission_periods_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `announcements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `announcements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `author_id` bigint(20) unsigned NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `body` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `audience_type` enum('School','Department','Section','Staff','Guardians','Students') COLLATE utf8mb4_unicode_ci NOT NULL,
  `audience_id` bigint(20) unsigned DEFAULT NULL,
  `published_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `announcements_author_id_foreign` (`author_id`),
  CONSTRAINT `announcements_author_id_foreign` FOREIGN KEY (`author_id`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `archived_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `archived_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status_before` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `archived_by` bigint(20) unsigned DEFAULT NULL,
  `archived_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `reactivated_at` timestamp NULL DEFAULT NULL,
  `reactivated_how` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `reactivated_enrollment_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `archived_accounts_user_id_academic_year_id_unique` (`user_id`,`academic_year_id`),
  KEY `archived_accounts_archived_by_foreign` (`archived_by`),
  KEY `archived_accounts_reactivated_enrollment_id_foreign` (`reactivated_enrollment_id`),
  KEY `archived_accounts_academic_year_id_reactivated_at_index` (`academic_year_id`,`reactivated_at`),
  CONSTRAINT `archived_accounts_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE,
  CONSTRAINT `archived_accounts_archived_by_foreign` FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `archived_accounts_reactivated_enrollment_id_foreign` FOREIGN KEY (`reactivated_enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `archived_accounts_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assessment_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assessment_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `section_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `weight_pct` decimal(5,2) NOT NULL,
  `template_key` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `assessment_categories_subject_id_foreign` (`subject_id`),
  KEY `assessment_categories_term_id_foreign` (`term_id`),
  KEY `assessment_categories_template_key_idx` (`template_key`,`term_id`),
  KEY `assessment_categories_gradebook_index` (`section_id`,`subject_id`,`term_id`),
  CONSTRAINT `assessment_categories_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `assessment_categories_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `assessment_categories_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `assessments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `assessments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `category_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'assignment',
  `max_score` decimal(6,2) NOT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `assessments_category_id_foreign` (`category_id`),
  CONSTRAINT `assessments_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `assessment_categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `attendance_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `attendance_records` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('Present','Absent','Tardy','Excused') COLLATE utf8mb4_unicode_ci NOT NULL,
  `remark` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `absence_notice_id` bigint(20) unsigned DEFAULT NULL,
  `recorded_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `attendance_records_student_id_section_id_attendance_date_unique` (`student_id`,`section_id`,`attendance_date`),
  KEY `attendance_records_term_id_foreign` (`term_id`),
  KEY `attendance_records_absence_notice_id_foreign` (`absence_notice_id`),
  KEY `attendance_records_recorded_by_foreign` (`recorded_by`),
  KEY `attendance_records_section_date_index` (`section_id`,`attendance_date`),
  CONSTRAINT `attendance_records_absence_notice_id_foreign` FOREIGN KEY (`absence_notice_id`) REFERENCES `absence_notices` (`id`) ON DELETE SET NULL,
  CONSTRAINT `attendance_records_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `attendance_records_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendance_records_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `attendance_records_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `audit_chain_head`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_chain_head` (
  `id` tinyint(3) unsigned NOT NULL,
  `last_log_id` bigint(20) unsigned DEFAULT NULL,
  `hash` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `audit_logs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `role` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `device` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_type` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` bigint(20) unsigned DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`details`)),
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `prev_hash` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `hash` char(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `audit_logs_user_id_foreign` (`user_id`),
  CONSTRAINT `audit_logs_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `behavior_case_decisions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `behavior_case_decisions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `behavior_case_id` bigint(20) unsigned NOT NULL,
  `round` tinyint(3) unsigned NOT NULL,
  `role` enum('VP','Principal') COLLATE utf8mb4_unicode_ci NOT NULL,
  `decision` enum('Expel','Monitor','Close') COLLATE utf8mb4_unicode_ci NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `decided_by` bigint(20) unsigned NOT NULL,
  `decided_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `behavior_case_decisions_behavior_case_id_round_role_unique` (`behavior_case_id`,`round`,`role`),
  KEY `behavior_case_decisions_decided_by_foreign` (`decided_by`),
  CONSTRAINT `behavior_case_decisions_behavior_case_id_foreign` FOREIGN KEY (`behavior_case_id`) REFERENCES `behavior_cases` (`id`),
  CONSTRAINT `behavior_case_decisions_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `behavior_cases`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `behavior_cases` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `opened_by_flag_id` bigint(20) unsigned NOT NULL,
  `status` enum('Open','Decided') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Open',
  `round` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `awaiting` enum('VP','Principal') COLLATE utf8mb4_unicode_ci DEFAULT 'VP',
  `outcome` enum('Expel','Monitor','Close') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `resolution` enum('Agreed','DefaultAfterRounds') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `behavior_cases_academic_year_id_foreign` (`academic_year_id`),
  KEY `behavior_cases_opened_by_flag_id_foreign` (`opened_by_flag_id`),
  KEY `behavior_cases_student_id_status_index` (`student_id`,`status`),
  CONSTRAINT `behavior_cases_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `behavior_cases_opened_by_flag_id_foreign` FOREIGN KEY (`opened_by_flag_id`) REFERENCES `behavior_flags` (`id`),
  CONSTRAINT `behavior_cases_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `behavior_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `behavior_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `behavior_categories_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `behavior_flags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `behavior_flags` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `stage` enum('Warning','FinalWarning','ExpulsionReview') COLLATE utf8mb4_unicode_ci NOT NULL,
  `threshold_at_open` tinyint(3) unsigned NOT NULL,
  `score_at_open` tinyint(3) unsigned NOT NULL,
  `opened_by_entry_id` bigint(20) unsigned NOT NULL,
  `opened_at` datetime NOT NULL,
  `closed_at` datetime DEFAULT NULL,
  `closed_by_entry_id` bigint(20) unsigned DEFAULT NULL,
  `close_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `behavior_flags_academic_year_id_foreign` (`academic_year_id`),
  KEY `behavior_flags_opened_by_entry_id_foreign` (`opened_by_entry_id`),
  KEY `behavior_flags_closed_by_entry_id_foreign` (`closed_by_entry_id`),
  KEY `behavior_flags_student_id_academic_year_id_stage_closed_at_index` (`student_id`,`academic_year_id`,`stage`,`closed_at`),
  CONSTRAINT `behavior_flags_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `behavior_flags_closed_by_entry_id_foreign` FOREIGN KEY (`closed_by_entry_id`) REFERENCES `behavior_ledger_entries` (`id`),
  CONSTRAINT `behavior_flags_opened_by_entry_id_foreign` FOREIGN KEY (`opened_by_entry_id`) REFERENCES `behavior_ledger_entries` (`id`),
  CONSTRAINT `behavior_flags_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `behavior_ledger_entries`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `behavior_ledger_entries` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `type` enum('Deduction','Restoration') COLLATE utf8mb4_unicode_ci NOT NULL,
  `points_requested` smallint(5) unsigned NOT NULL,
  `points_applied` smallint(5) unsigned NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `behavior_report_id` bigint(20) unsigned DEFAULT NULL,
  `restores_entry_id` bigint(20) unsigned DEFAULT NULL,
  `score_before` tinyint(3) unsigned NOT NULL,
  `score_after` tinyint(3) unsigned NOT NULL,
  `actor_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `behavior_ledger_entries_academic_year_id_foreign` (`academic_year_id`),
  KEY `behavior_ledger_entries_behavior_report_id_foreign` (`behavior_report_id`),
  KEY `behavior_ledger_entries_restores_entry_id_foreign` (`restores_entry_id`),
  KEY `behavior_ledger_entries_actor_id_foreign` (`actor_id`),
  KEY `behavior_ledger_entries_student_id_academic_year_id_index` (`student_id`,`academic_year_id`),
  CONSTRAINT `behavior_ledger_entries_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `behavior_ledger_entries_actor_id_foreign` FOREIGN KEY (`actor_id`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `behavior_ledger_entries_behavior_report_id_foreign` FOREIGN KEY (`behavior_report_id`) REFERENCES `behavior_reports` (`id`),
  CONSTRAINT `behavior_ledger_entries_restores_entry_id_foreign` FOREIGN KEY (`restores_entry_id`) REFERENCES `behavior_ledger_entries` (`id`),
  CONSTRAINT `behavior_ledger_entries_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `behavior_report_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `behavior_report_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `behavior_report_id` bigint(20) unsigned NOT NULL,
  `version` smallint(5) unsigned NOT NULL,
  `incident_date` date NOT NULL,
  `behavior_category_id` bigint(20) unsigned NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_office_referral` tinyint(1) NOT NULL,
  `recorded_by` bigint(20) unsigned NOT NULL,
  `recorded_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `behavior_report_versions_behavior_report_id_version_unique` (`behavior_report_id`,`version`),
  KEY `behavior_report_versions_behavior_category_id_foreign` (`behavior_category_id`),
  KEY `behavior_report_versions_recorded_by_foreign` (`recorded_by`),
  CONSTRAINT `behavior_report_versions_behavior_category_id_foreign` FOREIGN KEY (`behavior_category_id`) REFERENCES `behavior_categories` (`id`),
  CONSTRAINT `behavior_report_versions_behavior_report_id_foreign` FOREIGN KEY (`behavior_report_id`) REFERENCES `behavior_reports` (`id`),
  CONSTRAINT `behavior_report_versions_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `behavior_reports`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `behavior_reports` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `reported_by` bigint(20) unsigned NOT NULL,
  `source` enum('Teacher','VP') COLLATE utf8mb4_unicode_ci NOT NULL,
  `incident_date` date NOT NULL,
  `behavior_category_id` bigint(20) unsigned NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_office_referral` tinyint(1) NOT NULL DEFAULT 0,
  `status` enum('Submitted','Dismissed','Deducted','Voided') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Submitted',
  `reviewed_by` bigint(20) unsigned DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `dismiss_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `voided_by` bigint(20) unsigned DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `void_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `version` smallint(5) unsigned NOT NULL DEFAULT 1,
  `edited_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `behavior_reports_academic_year_id_foreign` (`academic_year_id`),
  KEY `behavior_reports_reported_by_foreign` (`reported_by`),
  KEY `behavior_reports_behavior_category_id_foreign` (`behavior_category_id`),
  KEY `behavior_reports_reviewed_by_foreign` (`reviewed_by`),
  KEY `behavior_reports_voided_by_foreign` (`voided_by`),
  KEY `behavior_reports_student_id_academic_year_id_status_index` (`student_id`,`academic_year_id`,`status`),
  CONSTRAINT `behavior_reports_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `behavior_reports_behavior_category_id_foreign` FOREIGN KEY (`behavior_category_id`) REFERENCES `behavior_categories` (`id`),
  CONSTRAINT `behavior_reports_reported_by_foreign` FOREIGN KEY (`reported_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `behavior_reports_reviewed_by_foreign` FOREIGN KEY (`reviewed_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `behavior_reports_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `behavior_reports_voided_by_foreign` FOREIGN KEY (`voided_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `cache_locks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int(11) NOT NULL,
  PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `calendar_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `calendar_events` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Activity',
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Published',
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_by_role` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `published_by` bigint(20) unsigned DEFAULT NULL,
  `published_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `calendar_events_created_by_foreign` (`created_by`),
  KEY `calendar_events_academic_year_id_start_date_index` (`academic_year_id`,`start_date`),
  KEY `calendar_events_published_by_foreign` (`published_by`),
  CONSTRAINT `calendar_events_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE SET NULL,
  CONSTRAINT `calendar_events_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `calendar_events_published_by_foreign` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `departments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `departments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `level` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `departments_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `dhsc_result_documents`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dhsc_result_documents` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `size` int(10) unsigned NOT NULL,
  `sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `dhsc_result_documents_academic_year_id_foreign` (`academic_year_id`),
  KEY `dhsc_result_documents_uploaded_by_foreign` (`uploaded_by`),
  CONSTRAINT `dhsc_result_documents_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `dhsc_result_documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `dhsc_result_subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dhsc_result_subjects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `dhsc_result_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `report_label` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL DEFAULT 0,
  `mark` decimal(5,2) NOT NULL,
  `letter` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `points` decimal(5,2) DEFAULT NULL,
  `is_fail` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dhsc_result_subjects_dhsc_result_id_subject_id_unique` (`dhsc_result_id`,`subject_id`),
  KEY `dhsc_result_subjects_subject_id_foreign` (`subject_id`),
  CONSTRAINT `dhsc_result_subjects_dhsc_result_id_foreign` FOREIGN KEY (`dhsc_result_id`) REFERENCES `dhsc_results` (`id`) ON DELETE CASCADE,
  CONSTRAINT `dhsc_result_subjects_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `dhsc_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `dhsc_results` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `grading_scheme_id` bigint(20) unsigned NOT NULL,
  `total_points` decimal(6,2) NOT NULL,
  `calculated_class` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `class_label` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passed` tinyint(1) NOT NULL,
  `class_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `entered_by` bigint(20) unsigned NOT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `dhsc_results_student_id_academic_year_id_unique` (`student_id`,`academic_year_id`),
  KEY `dhsc_results_academic_year_id_foreign` (`academic_year_id`),
  KEY `dhsc_results_section_id_foreign` (`section_id`),
  KEY `dhsc_results_grading_scheme_id_foreign` (`grading_scheme_id`),
  KEY `dhsc_results_entered_by_foreign` (`entered_by`),
  KEY `dhsc_results_updated_by_foreign` (`updated_by`),
  CONSTRAINT `dhsc_results_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `dhsc_results_entered_by_foreign` FOREIGN KEY (`entered_by`) REFERENCES `users` (`id`),
  CONSTRAINT `dhsc_results_grading_scheme_id_foreign` FOREIGN KEY (`grading_scheme_id`) REFERENCES `grading_schemes` (`id`),
  CONSTRAINT `dhsc_results_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `dhsc_results_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `dhsc_results_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `document_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `document_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `type` enum('Transcript','Report Card','Transfer/Leaving Certificate','Completion Certificate','Enrollment Certificate','Statement of Marks') COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('Draft','Pending Approval','Approved','Returned','Ready','Printed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Draft',
  `prepared_by` bigint(20) unsigned NOT NULL,
  `approved_by` bigint(20) unsigned DEFAULT NULL,
  `approved_at` datetime DEFAULT NULL,
  `principal_approved_by` bigint(20) unsigned DEFAULT NULL,
  `principal_approved_at` datetime DEFAULT NULL,
  `return_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `generated_at` datetime DEFAULT NULL,
  `notes` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `document_requests_student_id_foreign` (`student_id`),
  KEY `document_requests_prepared_by_foreign` (`prepared_by`),
  KEY `document_requests_approved_by_foreign` (`approved_by`),
  KEY `document_requests_principal_approved_by_foreign` (`principal_approved_by`),
  CONSTRAINT `document_requests_approved_by_foreign` FOREIGN KEY (`approved_by`) REFERENCES `staff_profiles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `document_requests_prepared_by_foreign` FOREIGN KEY (`prepared_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `document_requests_principal_approved_by_foreign` FOREIGN KEY (`principal_approved_by`) REFERENCES `staff_profiles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `document_requests_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `enrollments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `enrollments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `status` enum('Active','Withdrawn','Completed') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `enrollments_student_id_section_id_unique` (`student_id`,`section_id`),
  KEY `enrollments_section_id_foreign` (`section_id`),
  CONSTRAINT `enrollments_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`) ON DELETE CASCADE,
  CONSTRAINT `enrollments_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `failed_jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `failed_jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fee_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fee_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `position` smallint(5) unsigned NOT NULL,
  `restricted_by_default` tinyint(1) NOT NULL DEFAULT 0,
  `pending_question` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fee_categories_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fee_category_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fee_category_rules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `fee_category_id` bigint(20) unsigned NOT NULL,
  `keyword` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cr_credit` tinyint(1) NOT NULL DEFAULT 0,
  `position` smallint(5) unsigned DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `fee_category_rules_fee_category_id_foreign` (`fee_category_id`),
  CONSTRAINT `fee_category_rules_fee_category_id_foreign` FOREIGN KEY (`fee_category_id`) REFERENCES `fee_categories` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fee_schedule_instalments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fee_schedule_instalments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `fee_schedule_item_id` bigint(20) unsigned NOT NULL,
  `number` tinyint(3) unsigned NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `due_month` date NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fee_schedule_instalments_fee_schedule_item_id_number_unique` (`fee_schedule_item_id`,`number`),
  CONSTRAINT `fee_schedule_instalments_fee_schedule_item_id_foreign` FOREIGN KEY (`fee_schedule_item_id`) REFERENCES `fee_schedule_items` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fee_schedule_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fee_schedule_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `fee_schedule_id` bigint(20) unsigned NOT NULL,
  `grade_level_id` bigint(20) unsigned NOT NULL,
  `fee_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `instalments` tinyint(3) unsigned NOT NULL DEFAULT 1,
  `new_students_only` tinyint(1) NOT NULL DEFAULT 0,
  `due_month` date DEFAULT NULL,
  `pending_question` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fee_schedule_items_one_per_type` (`fee_schedule_id`,`grade_level_id`,`fee_type`),
  KEY `fee_schedule_items_grade_level_id_foreign` (`grade_level_id`),
  CONSTRAINT `fee_schedule_items_fee_schedule_id_foreign` FOREIGN KEY (`fee_schedule_id`) REFERENCES `fee_schedules` (`id`),
  CONSTRAINT `fee_schedule_items_grade_level_id_foreign` FOREIGN KEY (`grade_level_id`) REFERENCES `grade_levels` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `fee_schedules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fee_schedules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `currency` char(3) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'MMK',
  `payment_note` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `discount_notes` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `published_at` datetime DEFAULT NULL,
  `published_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `fee_schedules_academic_year_id_unique` (`academic_year_id`),
  KEY `fee_schedules_published_by_foreign` (`published_by`),
  CONSTRAINT `fee_schedules_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `fee_schedules_published_by_foreign` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_change_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grade_change_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned NOT NULL,
  `old_score` decimal(8,2) DEFAULT NULL,
  `new_score` decimal(8,2) NOT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('Pending','VP_Approved','Applied','Rejected','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `requested_by` bigint(20) unsigned NOT NULL,
  `vp_approved_by` bigint(20) unsigned DEFAULT NULL,
  `vp_approved_at` timestamp NULL DEFAULT NULL,
  `principal_approved_by` bigint(20) unsigned DEFAULT NULL,
  `principal_approved_at` timestamp NULL DEFAULT NULL,
  `applied_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `grade_change_requests_assessment_id_foreign` (`assessment_id`),
  KEY `grade_change_requests_student_id_foreign` (`student_id`),
  KEY `grade_change_requests_term_id_foreign` (`term_id`),
  KEY `grade_change_requests_requested_by_foreign` (`requested_by`),
  KEY `grade_change_requests_vp_approved_by_foreign` (`vp_approved_by`),
  KEY `grade_change_requests_principal_approved_by_foreign` (`principal_approved_by`),
  CONSTRAINT `grade_change_requests_assessment_id_foreign` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`),
  CONSTRAINT `grade_change_requests_principal_approved_by_foreign` FOREIGN KEY (`principal_approved_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `grade_change_requests_requested_by_foreign` FOREIGN KEY (`requested_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `grade_change_requests_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `grade_change_requests_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`),
  CONSTRAINT `grade_change_requests_vp_approved_by_foreign` FOREIGN KEY (`vp_approved_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_levels`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grade_levels` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint(6) NOT NULL,
  `grading_scheme_id` bigint(20) unsigned DEFAULT NULL,
  `report_card_layout` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `statement_layout` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grade_levels_code_unique` (`code`),
  UNIQUE KEY `grade_levels_sort_order_unique` (`sort_order`),
  KEY `grade_levels_grading_scheme_id_foreign` (`grading_scheme_id`),
  CONSTRAINT `grade_levels_grading_scheme_id_foreign` FOREIGN KEY (`grading_scheme_id`) REFERENCES `grading_schemes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grade_scale_bands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grade_scale_bands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `department_id` bigint(20) unsigned NOT NULL,
  `letter` varchar(5) COLLATE utf8mb4_unicode_ci NOT NULL,
  `min_score` decimal(5,2) NOT NULL,
  `gpa_point` decimal(3,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `grade_scale_bands_department_id_foreign` (`department_id`),
  CONSTRAINT `grade_scale_bands_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `gradebook_template_categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `gradebook_template_categories` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `weight_pct` decimal(5,2) NOT NULL,
  `sort_order` tinyint(3) unsigned NOT NULL,
  `source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'items',
  `pending_question` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `gradebook_template_categories_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grades`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grades` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `assessment_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `score` decimal(6,2) NOT NULL,
  `entered_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grades_assessment_id_student_id_unique` (`assessment_id`,`student_id`),
  KEY `grades_student_id_foreign` (`student_id`),
  KEY `grades_entered_by_foreign` (`entered_by`),
  CONSTRAINT `grades_assessment_id_foreign` FOREIGN KEY (`assessment_id`) REFERENCES `assessments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `grades_entered_by_foreign` FOREIGN KEY (`entered_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `grades_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grading_scheme_bands`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grading_scheme_bands` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `grading_scheme_id` bigint(20) unsigned NOT NULL,
  `kind` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `label` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `min` decimal(5,2) NOT NULL,
  `max` decimal(5,2) NOT NULL,
  `value` decimal(4,2) DEFAULT NULL,
  `is_fail` tinyint(1) NOT NULL DEFAULT 0,
  `pending_question` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `grading_scheme_bands_grading_scheme_id_kind_archived_at_index` (`grading_scheme_id`,`kind`,`archived_at`),
  CONSTRAINT `grading_scheme_bands_grading_scheme_id_foreign` FOREIGN KEY (`grading_scheme_id`) REFERENCES `grading_schemes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `grading_schemes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `grading_schemes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `result_basis` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `result_max` decimal(5,2) NOT NULL,
  `mark_decimals` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `result_decimals` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `rounding_mode` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'half_up',
  `subject_fail_rule` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_ranking` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'not_ranked',
  `tie_ranking` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'dense',
  `rank_basis` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'result',
  `uses_gradebook_template` tinyint(1) NOT NULL DEFAULT 0,
  `pending_question` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `grading_schemes_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `guardians`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `guardians` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `relationship` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `occupation` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `viber` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_phones` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `contact_to_check` tinyint(1) NOT NULL DEFAULT 0,
  `address` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `guardians_user_id_foreign` (`user_id`),
  CONSTRAINT `guardians_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `import_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `import_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `period` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_file` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `row_count` int(11) NOT NULL DEFAULT 0,
  `uploaded_at` datetime NOT NULL,
  `published_at` datetime DEFAULT NULL,
  `restricted_confirmed_at` datetime DEFAULT NULL,
  `restricted_confirmed_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `import_batches_uploaded_by_foreign` (`uploaded_by`),
  KEY `import_batches_restricted_confirmed_by_foreign` (`restricted_confirmed_by`),
  CONSTRAINT `import_batches_restricted_confirmed_by_foreign` FOREIGN KEY (`restricted_confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `import_batches_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `imported_fee_records`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `imported_fee_records` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `import_batch_id` bigint(20) unsigned NOT NULL,
  `raw_student_key` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `raw_student_name` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `txn_date` date NOT NULL,
  `description` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `amount` decimal(12,2) NOT NULL,
  `balance` decimal(12,2) NOT NULL,
  `status` enum('Owed','Paid','Partial','Outstanding') COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_restricted` tinyint(1) NOT NULL DEFAULT 0,
  `is_held` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `imported_fee_records_import_batch_id_foreign` (`import_batch_id`),
  KEY `imported_fee_records_student_id_foreign` (`student_id`),
  CONSTRAINT `imported_fee_records_import_batch_id_foreign` FOREIGN KEY (`import_batch_id`) REFERENCES `import_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `imported_fee_records_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `issued_student_ids`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `issued_student_ids` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `student_id_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `issued_student_ids_key_unique` (`key`),
  KEY `issued_student_ids_student_id_foreign` (`student_id`),
  CONSTRAINT `issued_student_ids_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `job_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int(11) NOT NULL,
  `pending_jobs` int(11) NOT NULL,
  `failed_jobs` int(11) NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `cancelled_at` int(11) DEFAULT NULL,
  `created_at` int(11) NOT NULL,
  `finished_at` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `jobs`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `leave_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_balances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint(20) unsigned NOT NULL,
  `leave_type_id` bigint(20) unsigned NOT NULL,
  `year` smallint(6) NOT NULL,
  `allocated` smallint(6) NOT NULL,
  `pending` smallint(6) NOT NULL DEFAULT 0,
  `used` smallint(6) NOT NULL DEFAULT 0,
  `low_balance_notified_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `leave_balances_staff_id_leave_type_id_year_unique` (`staff_id`,`leave_type_id`,`year`),
  KEY `leave_balances_leave_type_id_foreign` (`leave_type_id`),
  CONSTRAINT `leave_balances_leave_type_id_foreign` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`id`),
  CONSTRAINT `leave_balances_staff_id_foreign` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `leave_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint(20) unsigned NOT NULL,
  `leave_type_id` bigint(20) unsigned NOT NULL,
  `from_date` date NOT NULL,
  `to_date` date NOT NULL,
  `days` smallint(6) NOT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('Pending','Approved','Rejected','Cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `submitted_by` bigint(20) unsigned NOT NULL,
  `decided_by` bigint(20) unsigned DEFAULT NULL,
  `decided_at` datetime DEFAULT NULL,
  `rejection_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `leave_requests_staff_id_foreign` (`staff_id`),
  KEY `leave_requests_leave_type_id_foreign` (`leave_type_id`),
  KEY `leave_requests_submitted_by_foreign` (`submitted_by`),
  KEY `leave_requests_decided_by_foreign` (`decided_by`),
  CONSTRAINT `leave_requests_decided_by_foreign` FOREIGN KEY (`decided_by`) REFERENCES `staff_profiles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `leave_requests_leave_type_id_foreign` FOREIGN KEY (`leave_type_id`) REFERENCES `leave_types` (`id`),
  CONSTRAINT `leave_requests_staff_id_foreign` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`id`) ON DELETE CASCADE,
  CONSTRAINT `leave_requests_submitted_by_foreign` FOREIGN KEY (`submitted_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `leave_types`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `leave_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_paid` tinyint(1) NOT NULL,
  `default_days` smallint(5) unsigned DEFAULT NULL,
  `pending_question` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `leave_types_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lesson_plan_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lesson_plan_reviews` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `lesson_plan_id` bigint(20) unsigned NOT NULL,
  `lesson_plan_version_id` bigint(20) unsigned NOT NULL,
  `reviewer_id` bigint(20) unsigned NOT NULL,
  `decision` enum('Approved','NeedsChanges') COLLATE utf8mb4_unicode_ci NOT NULL,
  `comment` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `lesson_plan_reviews_lesson_plan_version_id_foreign` (`lesson_plan_version_id`),
  KEY `lesson_plan_reviews_reviewer_id_foreign` (`reviewer_id`),
  KEY `lesson_plan_reviews_lesson_plan_id_index` (`lesson_plan_id`),
  CONSTRAINT `lesson_plan_reviews_lesson_plan_id_foreign` FOREIGN KEY (`lesson_plan_id`) REFERENCES `lesson_plans` (`id`),
  CONSTRAINT `lesson_plan_reviews_lesson_plan_version_id_foreign` FOREIGN KEY (`lesson_plan_version_id`) REFERENCES `lesson_plan_versions` (`id`),
  CONSTRAINT `lesson_plan_reviews_reviewer_id_foreign` FOREIGN KEY (`reviewer_id`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lesson_plan_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lesson_plan_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `lesson_plan_id` bigint(20) unsigned NOT NULL,
  `version` smallint(5) unsigned NOT NULL,
  `stored_path` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `original_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `mime_type` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `size_bytes` int(10) unsigned NOT NULL,
  `sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `lesson_plan_versions_lesson_plan_id_version_unique` (`lesson_plan_id`,`version`),
  KEY `lesson_plan_versions_uploaded_by_foreign` (`uploaded_by`),
  CONSTRAINT `lesson_plan_versions_lesson_plan_id_foreign` FOREIGN KEY (`lesson_plan_id`) REFERENCES `lesson_plans` (`id`) ON DELETE CASCADE,
  CONSTRAINT `lesson_plan_versions_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `lesson_plans`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `lesson_plans` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `teacher_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` varchar(1000) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('Submitted','Approved','NeedsChanges') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Submitted',
  `current_version` smallint(5) unsigned NOT NULL DEFAULT 1,
  `submitted_at` datetime NOT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `lesson_plans_subject_id_foreign` (`subject_id`),
  KEY `lesson_plans_term_id_foreign` (`term_id`),
  KEY `lesson_plans_teacher_id_index` (`teacher_id`),
  KEY `lesson_plans_status_submitted_at_index` (`status`,`submitted_at`),
  KEY `lesson_plans_section_id_subject_id_term_id_index` (`section_id`,`subject_id`,`term_id`),
  CONSTRAINT `lesson_plans_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `lesson_plans_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `lesson_plans_teacher_id_foreign` FOREIGN KEY (`teacher_id`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `lesson_plans_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `model_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`model_id`,`model_type`),
  KEY `model_has_permissions_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `model_has_roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `model_has_roles` (
  `role_id` bigint(20) unsigned NOT NULL,
  `model_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `model_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`role_id`,`model_id`,`model_type`),
  KEY `model_has_roles_model_id_model_type_index` (`model_id`,`model_type`),
  CONSTRAINT `model_has_roles_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `notifications`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `notifications` (
  `id` char(36) COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_type` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `notifiable_id` bigint(20) unsigned NOT NULL,
  `data` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `read_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `notifications_notifiable_type_notifiable_id_index` (`notifiable_type`,`notifiable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_codes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_codes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `code_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issued_by` bigint(20) unsigned NOT NULL,
  `expires_at` datetime NOT NULL,
  `failed_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `used_at` datetime DEFAULT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `password_reset_codes_issued_by_foreign` (`issued_by`),
  KEY `password_reset_codes_user_id_used_at_cancelled_at_index` (`user_id`,`used_at`,`cancelled_at`),
  CONSTRAINT `password_reset_codes_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`),
  CONSTRAINT `password_reset_codes_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `permissions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `permissions_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personality_ratings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `personality_ratings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned NOT NULL,
  `trait` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `rating` char(1) COLLATE utf8mb4_unicode_ci NOT NULL,
  `rated_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personality_ratings_student_id_term_id_trait_unique` (`student_id`,`term_id`,`trait`),
  KEY `personality_ratings_term_id_foreign` (`term_id`),
  KEY `personality_ratings_rated_by_foreign` (`rated_by`),
  CONSTRAINT `personality_ratings_rated_by_foreign` FOREIGN KEY (`rated_by`) REFERENCES `users` (`id`),
  CONSTRAINT `personality_ratings_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `personality_ratings_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `promotion_batch_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `promotion_batch_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `promotion_batch_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `action` enum('Promote','Retain','Graduate','Hold') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Promote',
  `to_section_id` bigint(20) unsigned DEFAULT NULL,
  `recommended_action` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `recommendation_basis` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `override_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `promotion_batch_items_promotion_batch_id_student_id_unique` (`promotion_batch_id`,`student_id`),
  KEY `promotion_batch_items_student_id_foreign` (`student_id`),
  KEY `promotion_batch_items_to_section_id_foreign` (`to_section_id`),
  CONSTRAINT `promotion_batch_items_promotion_batch_id_foreign` FOREIGN KEY (`promotion_batch_id`) REFERENCES `promotion_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `promotion_batch_items_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `promotion_batch_items_to_section_id_foreign` FOREIGN KEY (`to_section_id`) REFERENCES `sections` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `promotion_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `promotion_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `from_section_id` bigint(20) unsigned NOT NULL,
  `prepared_by` bigint(20) unsigned NOT NULL,
  `status` enum('Pending','VP_Approved','Rejected','Applied') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `vp_approved_by` bigint(20) unsigned DEFAULT NULL,
  `vp_approved_at` datetime DEFAULT NULL,
  `principal_approved_by` bigint(20) unsigned DEFAULT NULL,
  `principal_approved_at` datetime DEFAULT NULL,
  `return_reason` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `applied_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `promotion_batches_from_section_id_foreign` (`from_section_id`),
  KEY `promotion_batches_prepared_by_foreign` (`prepared_by`),
  KEY `promotion_batches_vp_approved_by_foreign` (`vp_approved_by`),
  KEY `promotion_batches_principal_approved_by_foreign` (`principal_approved_by`),
  CONSTRAINT `promotion_batches_from_section_id_foreign` FOREIGN KEY (`from_section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `promotion_batches_prepared_by_foreign` FOREIGN KEY (`prepared_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `promotion_batches_principal_approved_by_foreign` FOREIGN KEY (`principal_approved_by`) REFERENCES `staff_profiles` (`id`) ON DELETE SET NULL,
  CONSTRAINT `promotion_batches_vp_approved_by_foreign` FOREIGN KEY (`vp_approved_by`) REFERENCES `staff_profiles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_acknowledgements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `report_acknowledgements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `term_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `section_id` bigint(20) unsigned DEFAULT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `acknowledged_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `note` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `result_freeze_id` bigint(20) unsigned DEFAULT NULL,
  `withdrawn_at` timestamp NULL DEFAULT NULL,
  `withdrawn_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `report_acknowledgements_section_id_foreign` (`section_id`),
  KEY `report_acknowledgements_user_id_foreign` (`user_id`),
  KEY `report_acknowledgements_withdrawn_by_foreign` (`withdrawn_by`),
  KEY `report_acknowledgements_term_id_role_withdrawn_at_index` (`term_id`,`role`,`withdrawn_at`),
  KEY `report_acknowledgements_student_id_term_id_index` (`student_id`,`term_id`),
  KEY `report_acknowledgements_result_freeze_id_foreign` (`result_freeze_id`),
  CONSTRAINT `report_acknowledgements_result_freeze_id_foreign` FOREIGN KEY (`result_freeze_id`) REFERENCES `result_freezes` (`id`),
  CONSTRAINT `report_acknowledgements_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `report_acknowledgements_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `report_acknowledgements_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`),
  CONSTRAINT `report_acknowledgements_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  CONSTRAINT `report_acknowledgements_withdrawn_by_foreign` FOREIGN KEY (`withdrawn_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_card_comments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `report_card_comments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned NOT NULL,
  `staff_id` bigint(20) unsigned NOT NULL,
  `comment` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `report_card_comments_student_id_term_id_unique` (`student_id`,`term_id`),
  KEY `report_card_comments_term_id_foreign` (`term_id`),
  KEY `report_card_comments_staff_id_foreign` (`staff_id`),
  CONSTRAINT `report_card_comments_staff_id_foreign` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `report_card_comments_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `report_card_comments_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `report_rules`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `report_rules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(40) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pending_question` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `report_rules_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `result_freeze_schemes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_freeze_schemes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_freeze_id` bigint(20) unsigned NOT NULL,
  `grading_scheme_id` bigint(20) unsigned NOT NULL,
  `settings` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`settings`)),
  `mark_bands` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`mark_bands`)),
  `result_bands` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`result_bands`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `result_freeze_schemes_result_freeze_id_grading_scheme_id_unique` (`result_freeze_id`,`grading_scheme_id`),
  KEY `result_freeze_schemes_grading_scheme_id_foreign` (`grading_scheme_id`),
  CONSTRAINT `result_freeze_schemes_grading_scheme_id_foreign` FOREIGN KEY (`grading_scheme_id`) REFERENCES `grading_schemes` (`id`),
  CONSTRAINT `result_freeze_schemes_result_freeze_id_foreign` FOREIGN KEY (`result_freeze_id`) REFERENCES `result_freezes` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `result_freezes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `result_freezes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned DEFAULT NULL,
  `rules` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'current',
  `reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `curriculum` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`curriculum`)),
  `attendance_rules` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`attendance_rules`)),
  `result_rules` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`result_rules`)),
  `frozen_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `frozen_by` bigint(20) unsigned NOT NULL,
  `lifted_at` timestamp NULL DEFAULT NULL,
  `lifted_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `result_freezes_frozen_by_foreign` (`frozen_by`),
  KEY `result_freezes_lifted_by_foreign` (`lifted_by`),
  KEY `result_freezes_term_id_lifted_at_index` (`term_id`,`lifted_at`),
  KEY `result_freezes_academic_year_id_term_id_lifted_at_index` (`academic_year_id`,`term_id`,`lifted_at`),
  CONSTRAINT `result_freezes_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `result_freezes_frozen_by_foreign` FOREIGN KEY (`frozen_by`) REFERENCES `users` (`id`),
  CONSTRAINT `result_freezes_lifted_by_foreign` FOREIGN KEY (`lifted_by`) REFERENCES `users` (`id`),
  CONSTRAINT `result_freezes_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `role_has_permissions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `role_has_permissions` (
  `permission_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`permission_id`,`role_id`),
  KEY `role_has_permissions_role_id_foreign` (`role_id`),
  CONSTRAINT `role_has_permissions_permission_id_foreign` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
  CONSTRAINT `role_has_permissions_role_id_foreign` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `roles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `guard_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `roles_name_guard_name_unique` (`name`,`guard_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sections`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sections` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `department_id` bigint(20) unsigned NOT NULL,
  `grade_level_id` bigint(20) unsigned DEFAULT NULL,
  `letter` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `homeroom_teacher_id` bigint(20) unsigned DEFAULT NULL,
  `capacity` smallint(5) unsigned NOT NULL DEFAULT 35,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sections_year_level_letter_unique` (`academic_year_id`,`grade_level_id`,`letter`),
  KEY `sections_department_id_foreign` (`department_id`),
  KEY `sections_homeroom_teacher_id_foreign` (`homeroom_teacher_id`),
  KEY `sections_grade_level_id_foreign` (`grade_level_id`),
  CONSTRAINT `sections_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE,
  CONSTRAINT `sections_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
  CONSTRAINT `sections_grade_level_id_foreign` FOREIGN KEY (`grade_level_id`) REFERENCES `grade_levels` (`id`),
  CONSTRAINT `sections_homeroom_teacher_id_foreign` FOREIGN KEY (`homeroom_teacher_id`) REFERENCES `staff_profiles` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sessions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sessions` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_attendance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_attendance` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `staff_id` bigint(20) unsigned NOT NULL,
  `attendance_date` date NOT NULL,
  `status` enum('Present','Absent','Tardy','On-Leave') COLLATE utf8mb4_unicode_ci NOT NULL,
  `remark` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `leave_request_id` bigint(20) unsigned DEFAULT NULL,
  `recorded_by` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `staff_attendance_staff_id_attendance_date_unique` (`staff_id`,`attendance_date`),
  KEY `staff_attendance_leave_request_id_foreign` (`leave_request_id`),
  KEY `staff_attendance_recorded_by_foreign` (`recorded_by`),
  CONSTRAINT `staff_attendance_leave_request_id_foreign` FOREIGN KEY (`leave_request_id`) REFERENCES `leave_requests` (`id`) ON DELETE SET NULL,
  CONSTRAINT `staff_attendance_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `staff_attendance_staff_id_foreign` FOREIGN KEY (`staff_id`) REFERENCES `staff_profiles` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `staff_profiles`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `staff_profiles` (
  `id` bigint(20) unsigned NOT NULL,
  `staff_id_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role_type` enum('Admin','Principal','VP_Academic','Registrar','Teacher','Treasurer','HR_Office','Staff') COLLATE utf8mb4_unicode_ci NOT NULL,
  `job_title` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `status` enum('Active','On Leave','Probation','Inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `joined_date` date NOT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `staff_profiles_staff_id_number_unique` (`staff_id_number`),
  KEY `staff_profiles_department_id_foreign` (`department_id`),
  CONSTRAINT `staff_profiles_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `staff_profiles_id_foreign` FOREIGN KEY (`id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `statements_of_marks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `statements_of_marks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `document_request_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `grade_level_id` bigint(20) unsigned NOT NULL,
  `layout` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `examination_date` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `issue_date` date NOT NULL,
  `examination_centre` varchar(120) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `result_freeze_id` bigint(20) unsigned DEFAULT NULL,
  `content` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`content`)),
  `issued_at` datetime DEFAULT NULL,
  `issued_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `statements_of_marks_document_request_id_unique` (`document_request_id`),
  KEY `statements_of_marks_academic_year_id_foreign` (`academic_year_id`),
  KEY `statements_of_marks_section_id_foreign` (`section_id`),
  KEY `statements_of_marks_grade_level_id_foreign` (`grade_level_id`),
  KEY `statements_of_marks_result_freeze_id_foreign` (`result_freeze_id`),
  KEY `statements_of_marks_issued_by_foreign` (`issued_by`),
  CONSTRAINT `statements_of_marks_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `statements_of_marks_document_request_id_foreign` FOREIGN KEY (`document_request_id`) REFERENCES `document_requests` (`id`),
  CONSTRAINT `statements_of_marks_grade_level_id_foreign` FOREIGN KEY (`grade_level_id`) REFERENCES `grade_levels` (`id`),
  CONSTRAINT `statements_of_marks_issued_by_foreign` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`),
  CONSTRAINT `statements_of_marks_result_freeze_id_foreign` FOREIGN KEY (`result_freeze_id`) REFERENCES `result_freezes` (`id`),
  CONSTRAINT `statements_of_marks_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_electives`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_electives` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `elective_slot` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `subject_offering_id` bigint(20) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_electives_one_per_slot` (`student_id`,`academic_year_id`,`elective_slot`),
  KEY `student_electives_academic_year_id_foreign` (`academic_year_id`),
  KEY `student_electives_subject_offering_id_foreign` (`subject_offering_id`),
  CONSTRAINT `student_electives_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `student_electives_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE,
  CONSTRAINT `student_electives_subject_offering_id_foreign` FOREIGN KEY (`subject_offering_id`) REFERENCES `subject_offerings` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_exit_requests`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_exit_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `source_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_id` bigint(20) unsigned NOT NULL,
  `reason` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('Pending','Processed','Withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `processed_by` bigint(20) unsigned DEFAULT NULL,
  `processed_at` datetime DEFAULT NULL,
  `withdrawn_by` bigint(20) unsigned DEFAULT NULL,
  `withdrawn_at` datetime DEFAULT NULL,
  `withdraw_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_exit_requests_processed_by_foreign` (`processed_by`),
  KEY `student_exit_requests_withdrawn_by_foreign` (`withdrawn_by`),
  KEY `student_exit_requests_student_id_status_index` (`student_id`,`status`),
  KEY `student_exit_requests_source_type_source_id_index` (`source_type`,`source_id`),
  CONSTRAINT `student_exit_requests_processed_by_foreign` FOREIGN KEY (`processed_by`) REFERENCES `staff_profiles` (`id`),
  CONSTRAINT `student_exit_requests_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `student_exit_requests_withdrawn_by_foreign` FOREIGN KEY (`withdrawn_by`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_guardian`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_guardian` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `guardian_id` bigint(20) unsigned NOT NULL,
  `is_primary` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_guardian_student_id_guardian_id_unique` (`student_id`,`guardian_id`),
  KEY `student_guardian_guardian_id_foreign` (`guardian_id`),
  CONSTRAINT `student_guardian_guardian_id_foreign` FOREIGN KEY (`guardian_id`) REFERENCES `guardians` (`id`) ON DELETE CASCADE,
  CONSTRAINT `student_guardian_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_results` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `result_freeze_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `grade_level_id` bigint(20) unsigned DEFAULT NULL,
  `grading_scheme_id` bigint(20) unsigned DEFAULT NULL,
  `result_basis` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status_reason` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `result_value` decimal(5,2) DEFAULT NULL,
  `result_unrounded` decimal(9,4) DEFAULT NULL,
  `average_value` decimal(7,2) DEFAULT NULL,
  `class_label` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `class_pending` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `passed` tinyint(1) DEFAULT NULL,
  `outcome` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `dhsc_eligible` tinyint(1) DEFAULT NULL,
  `position` smallint(5) unsigned DEFAULT NULL,
  `ranked_count` smallint(5) unsigned DEFAULT NULL,
  `days_absent` smallint(5) unsigned DEFAULT NULL,
  `attendance_pct` decimal(6,2) DEFAULT NULL,
  `recommendation` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `superseded_at` timestamp NULL DEFAULT NULL,
  `superseded_reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_results_section_id_foreign` (`section_id`),
  KEY `student_results_grade_level_id_foreign` (`grade_level_id`),
  KEY `student_results_grading_scheme_id_foreign` (`grading_scheme_id`),
  KEY `student_results_result_freeze_id_section_id_superseded_at_index` (`result_freeze_id`,`section_id`,`superseded_at`),
  KEY `student_results_student_id_superseded_at_index` (`student_id`,`superseded_at`),
  CONSTRAINT `student_results_grade_level_id_foreign` FOREIGN KEY (`grade_level_id`) REFERENCES `grade_levels` (`id`),
  CONSTRAINT `student_results_grading_scheme_id_foreign` FOREIGN KEY (`grading_scheme_id`) REFERENCES `grading_schemes` (`id`),
  CONSTRAINT `student_results_result_freeze_id_foreign` FOREIGN KEY (`result_freeze_id`) REFERENCES `result_freezes` (`id`),
  CONSTRAINT `student_results_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `student_results_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_subject_results`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_subject_results` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_result_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `subject_offering_id` bigint(20) unsigned DEFAULT NULL,
  `report_label` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sort_order` smallint(5) unsigned NOT NULL,
  `in_curriculum` tinyint(1) NOT NULL DEFAULT 1,
  `is_compulsory` tinyint(1) NOT NULL DEFAULT 1,
  `elective_slot` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `track` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `taken` tinyint(1) NOT NULL DEFAULT 1,
  `counts_in_result` tinyint(1) NOT NULL DEFAULT 0,
  `grading_mode` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_hours` decimal(3,1) DEFAULT NULL,
  `mark` decimal(5,2) DEFAULT NULL,
  `rounded_mark` decimal(5,2) DEFAULT NULL,
  `band_label` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `band_value` decimal(4,2) DEFAULT NULL,
  `is_fail` tinyint(1) DEFAULT NULL,
  `pending_question` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `student_subject_results_student_result_id_foreign` (`student_result_id`),
  KEY `student_subject_results_subject_id_foreign` (`subject_id`),
  KEY `student_subject_results_subject_offering_id_foreign` (`subject_offering_id`),
  CONSTRAINT `student_subject_results_student_result_id_foreign` FOREIGN KEY (`student_result_id`) REFERENCES `student_results` (`id`),
  CONSTRAINT `student_subject_results_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `student_subject_results_subject_offering_id_foreign` FOREIGN KEY (`subject_offering_id`) REFERENCES `subject_offerings` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `student_tracks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `student_tracks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `track` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `set_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `student_tracks_student_id_academic_year_id_unique` (`student_id`,`academic_year_id`),
  KEY `student_tracks_academic_year_id_foreign` (`academic_year_id`),
  KEY `student_tracks_set_by_foreign` (`set_by`),
  CONSTRAINT `student_tracks_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`),
  CONSTRAINT `student_tracks_set_by_foreign` FOREIGN KEY (`set_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `student_tracks_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `students`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `students` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `student_id_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name_my` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `nationality` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ethnicity` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_school` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `blood_type` varchar(12) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `religious_background` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `denomination` varchar(60) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `church` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `baptism_date` date DEFAULT NULL,
  `nrc_number` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `admission_date` date NOT NULL,
  `admission_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `department_id` bigint(20) unsigned NOT NULL,
  `enrollment_status` enum('Enrolled','Transferred','Graduated','Dropped') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Enrolled',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `students_student_id_number_unique` (`student_id_number`),
  UNIQUE KEY `students_user_id_unique` (`user_id`),
  KEY `students_department_id_foreign` (`department_id`),
  CONSTRAINT `students_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`),
  CONSTRAINT `students_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `subject_offerings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `subject_offerings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `grade_level_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `report_label` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_compulsory` tinyint(1) NOT NULL DEFAULT 1,
  `elective_slot` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `track` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `credit_hours` decimal(3,1) DEFAULT NULL,
  `grading_mode` enum('score','pass_fail','completion') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'score',
  `counts_in_result` tinyint(1) NOT NULL DEFAULT 1,
  `sort_order` smallint(6) NOT NULL,
  `pending_question` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `subject_offerings_grade_level_id_subject_id_unique` (`grade_level_id`,`subject_id`),
  UNIQUE KEY `subject_offerings_grade_level_id_sort_order_unique` (`grade_level_id`,`sort_order`),
  KEY `subject_offerings_subject_id_foreign` (`subject_id`),
  CONSTRAINT `subject_offerings_grade_level_id_foreign` FOREIGN KEY (`grade_level_id`) REFERENCES `grade_levels` (`id`),
  CONSTRAINT `subject_offerings_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `subject_statuses`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `subject_statuses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint(20) unsigned NOT NULL,
  `section_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `term_id` bigint(20) unsigned NOT NULL,
  `status` enum('Pass','Incomplete','Complete') COLLATE utf8mb4_unicode_ci NOT NULL,
  `recorded_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `subject_statuses_student_id_subject_id_term_id_unique` (`student_id`,`subject_id`,`term_id`),
  KEY `subject_statuses_section_id_foreign` (`section_id`),
  KEY `subject_statuses_subject_id_foreign` (`subject_id`),
  KEY `subject_statuses_term_id_foreign` (`term_id`),
  KEY `subject_statuses_recorded_by_foreign` (`recorded_by`),
  CONSTRAINT `subject_statuses_recorded_by_foreign` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `subject_statuses_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `subject_statuses_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `subject_statuses_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`),
  CONSTRAINT `subject_statuses_term_id_foreign` FOREIGN KEY (`term_id`) REFERENCES `terms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `subjects`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `subjects` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `department_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `subjects_code_unique` (`code`),
  KEY `subjects_department_id_foreign` (`department_id`),
  CONSTRAINT `subjects_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_account_balances`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_account_balances` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sun_account_id` bigint(20) unsigned NOT NULL,
  `fiscal_year` smallint(5) unsigned NOT NULL,
  `opening_balance` decimal(14,2) NOT NULL,
  `closing_balance` decimal(14,2) NOT NULL,
  `account_name_as_printed` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_control` tinyint(1) NOT NULL DEFAULT 0,
  `created_batch_id` bigint(20) unsigned NOT NULL,
  `last_batch_id` bigint(20) unsigned NOT NULL,
  `removed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sun_account_balances_sun_account_id_fiscal_year_unique` (`sun_account_id`,`fiscal_year`),
  KEY `sun_account_balances_created_batch_id_foreign` (`created_batch_id`),
  KEY `sun_account_balances_last_batch_id_foreign` (`last_batch_id`),
  CONSTRAINT `sun_account_balances_created_batch_id_foreign` FOREIGN KEY (`created_batch_id`) REFERENCES `sun_import_batches` (`id`),
  CONSTRAINT `sun_account_balances_last_batch_id_foreign` FOREIGN KEY (`last_batch_id`) REFERENCES `sun_import_batches` (`id`),
  CONSTRAINT `sun_account_balances_sun_account_id_foreign` FOREIGN KEY (`sun_account_id`) REFERENCES `sun_accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_account_links`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_account_links` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sun_account_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned NOT NULL,
  `from_fiscal_year` smallint(5) unsigned NOT NULL,
  `to_fiscal_year` smallint(5) unsigned DEFAULT NULL,
  `accepted_name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `linked_by` bigint(20) unsigned DEFAULT NULL,
  `linked_at` datetime DEFAULT NULL,
  `ended_by` bigint(20) unsigned DEFAULT NULL,
  `ended_at` datetime DEFAULT NULL,
  `voided_by` bigint(20) unsigned DEFAULT NULL,
  `voided_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `open_account_id` bigint(20) unsigned GENERATED ALWAYS AS (if(`to_fiscal_year` is null and `voided_at` is null,`sun_account_id`,NULL)) STORED,
  `open_student_id` bigint(20) unsigned GENERATED ALWAYS AS (if(`to_fiscal_year` is null and `voided_at` is null,`student_id`,NULL)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sun_account_links_open_account_id_unique` (`open_account_id`),
  UNIQUE KEY `sun_account_links_open_student_id_unique` (`open_student_id`),
  KEY `sun_account_links_student_id_foreign` (`student_id`),
  KEY `sun_account_links_linked_by_foreign` (`linked_by`),
  KEY `sun_account_links_ended_by_foreign` (`ended_by`),
  KEY `sun_account_links_voided_by_foreign` (`voided_by`),
  KEY `sun_account_links_sun_account_id_from_fiscal_year_index` (`sun_account_id`,`from_fiscal_year`),
  CONSTRAINT `sun_account_links_ended_by_foreign` FOREIGN KEY (`ended_by`) REFERENCES `users` (`id`),
  CONSTRAINT `sun_account_links_linked_by_foreign` FOREIGN KEY (`linked_by`) REFERENCES `users` (`id`),
  CONSTRAINT `sun_account_links_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `sun_account_links_sun_account_id_foreign` FOREIGN KEY (`sun_account_id`) REFERENCES `sun_accounts` (`id`),
  CONSTRAINT `sun_account_links_voided_by_foreign` FOREIGN KEY (`voided_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_account_reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_account_reviews` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sun_account_id` bigint(20) unsigned NOT NULL,
  `fiscal_year` smallint(5) unsigned NOT NULL,
  `previous_name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `printed_name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `resolved_by` bigint(20) unsigned DEFAULT NULL,
  `resolved_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sun_account_reviews_sun_account_id_fiscal_year_unique` (`sun_account_id`,`fiscal_year`),
  KEY `sun_account_reviews_resolved_by_foreign` (`resolved_by`),
  CONSTRAINT `sun_account_reviews_resolved_by_foreign` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`),
  CONSTRAINT `sun_account_reviews_sun_account_id_foreign` FOREIGN KEY (`sun_account_id`) REFERENCES `sun_accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_accounts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_control` tinyint(1) NOT NULL DEFAULT 0,
  `not_isms_student` tinyint(1) NOT NULL DEFAULT 0,
  `name_as_printed` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
  `first_seen_year` smallint(5) unsigned NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sun_accounts_code_unique` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_family_statements`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_family_statements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sun_account_id` bigint(20) unsigned NOT NULL,
  `student_id` bigint(20) unsigned DEFAULT NULL,
  `fiscal_year` smallint(5) unsigned NOT NULL,
  `batch_id` bigint(20) unsigned NOT NULL,
  `content` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`content`)),
  `closing_balance` decimal(14,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sun_family_statements_key` (`sun_account_id`,`fiscal_year`,`batch_id`),
  KEY `sun_family_statements_batch_id_foreign` (`batch_id`),
  KEY `sun_family_statements_student_id_fiscal_year_index` (`student_id`,`fiscal_year`),
  CONSTRAINT `sun_family_statements_batch_id_foreign` FOREIGN KEY (`batch_id`) REFERENCES `sun_import_batches` (`id`),
  CONSTRAINT `sun_family_statements_student_id_foreign` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`),
  CONSTRAINT `sun_family_statements_sun_account_id_foreign` FOREIGN KEY (`sun_account_id`) REFERENCES `sun_accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_import_batches`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_import_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `uploaded_by` bigint(20) unsigned NOT NULL,
  `source_file` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_sha256` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `stored_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `fiscal_year` smallint(5) unsigned NOT NULL,
  `period_from` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `period_to` varchar(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_code_from` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_code_to` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `printed_at` varchar(16) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `accounts_count` int(10) unsigned NOT NULL DEFAULT 0,
  `lines_count` int(10) unsigned NOT NULL DEFAULT 0,
  `new_lines` int(10) unsigned NOT NULL DEFAULT 0,
  `updated_lines` int(10) unsigned NOT NULL DEFAULT 0,
  `missing_lines` int(10) unsigned NOT NULL DEFAULT 0,
  `matched_accounts` int(10) unsigned NOT NULL DEFAULT 0,
  `unmatched_accounts` int(10) unsigned NOT NULL DEFAULT 0,
  `new_accounts` int(10) unsigned NOT NULL DEFAULT 0,
  `warnings` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`warnings`)),
  `control_balance` decimal(14,2) NOT NULL DEFAULT 0.00,
  `published_at` datetime DEFAULT NULL,
  `published_by` bigint(20) unsigned DEFAULT NULL,
  `reverted_at` datetime DEFAULT NULL,
  `reverted_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sun_import_batches_uploaded_by_foreign` (`uploaded_by`),
  KEY `sun_import_batches_published_by_foreign` (`published_by`),
  KEY `sun_import_batches_reverted_by_foreign` (`reverted_by`),
  KEY `sun_import_batches_file_sha256_index` (`file_sha256`),
  CONSTRAINT `sun_import_batches_published_by_foreign` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`),
  CONSTRAINT `sun_import_batches_reverted_by_foreign` FOREIGN KEY (`reverted_by`) REFERENCES `users` (`id`),
  CONSTRAINT `sun_import_batches_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_ledger_lines`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_ledger_lines` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `sun_account_id` bigint(20) unsigned NOT NULL,
  `sun_account_code` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_batch_id` bigint(20) unsigned NOT NULL,
  `last_batch_id` bigint(20) unsigned NOT NULL,
  `fiscal_year` smallint(5) unsigned NOT NULL,
  `period` tinyint(3) unsigned NOT NULL,
  `period_month` date NOT NULL,
  `txn_date` date DEFAULT NULL,
  `date_suspect` tinyint(1) NOT NULL DEFAULT 0,
  `journal_type` varchar(4) COLLATE utf8mb4_unicode_ci NOT NULL,
  `reference` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_no` varchar(12) COLLATE utf8mb4_unicode_ci NOT NULL,
  `journal_line` int(10) unsigned NOT NULL,
  `allocated` tinyint(1) NOT NULL DEFAULT 1,
  `amount` decimal(14,2) NOT NULL,
  `running_balance` decimal(14,2) NOT NULL,
  `memo` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '',
  `category` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `category_overridden` tinyint(1) NOT NULL DEFAULT 0,
  `billed_month` date DEFAULT NULL,
  `is_restricted` tinyint(1) NOT NULL DEFAULT 0,
  `restricted_overridden` tinyint(1) NOT NULL DEFAULT 0,
  `missing_from_latest` tinyint(1) NOT NULL DEFAULT 0,
  `file_line` int(10) unsigned DEFAULT NULL,
  `removed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `sun_ledger_lines_key` (`fiscal_year`,`journal_type`,`journal_no`,`journal_line`,`sun_account_code`),
  KEY `sun_ledger_lines_created_batch_id_foreign` (`created_batch_id`),
  KEY `sun_ledger_lines_last_batch_id_foreign` (`last_batch_id`),
  KEY `sun_ledger_lines_sun_account_id_fiscal_year_index` (`sun_account_id`,`fiscal_year`),
  CONSTRAINT `sun_ledger_lines_created_batch_id_foreign` FOREIGN KEY (`created_batch_id`) REFERENCES `sun_import_batches` (`id`),
  CONSTRAINT `sun_ledger_lines_last_batch_id_foreign` FOREIGN KEY (`last_batch_id`) REFERENCES `sun_import_batches` (`id`),
  CONSTRAINT `sun_ledger_lines_sun_account_id_foreign` FOREIGN KEY (`sun_account_id`) REFERENCES `sun_accounts` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `sun_ledger_versions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `sun_ledger_versions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint(20) unsigned NOT NULL,
  `record_type` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `record_id` bigint(20) unsigned NOT NULL,
  `previous` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`previous`)),
  `reverted_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sun_ledger_versions_batch_id_foreign` (`batch_id`),
  KEY `sun_ledger_versions_record_type_record_id_index` (`record_type`,`record_id`),
  CONSTRAINT `sun_ledger_versions_batch_id_foreign` FOREIGN KEY (`batch_id`) REFERENCES `sun_import_batches` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `system_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `system_settings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` text COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `system_settings_key_unique` (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `teaching_assignments`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `teaching_assignments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `section_id` bigint(20) unsigned NOT NULL,
  `subject_id` bigint(20) unsigned NOT NULL,
  `teacher_id` bigint(20) unsigned NOT NULL,
  `starts_on` date NOT NULL,
  `ended_on` date DEFAULT NULL,
  `open_key` tinyint(1) GENERATED ALWAYS AS (if(`ended_on` is null,1,NULL)) STORED,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `teaching_assignments_open_unique` (`section_id`,`subject_id`,`open_key`),
  KEY `teaching_assignments_subject_id_foreign` (`subject_id`),
  KEY `teaching_assignments_section_id_index` (`section_id`),
  KEY `teaching_assignments_teacher_id_foreign` (`teacher_id`),
  CONSTRAINT `teaching_assignments_section_id_foreign` FOREIGN KEY (`section_id`) REFERENCES `sections` (`id`),
  CONSTRAINT `teaching_assignments_subject_id_foreign` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE CASCADE,
  CONSTRAINT `teaching_assignments_teacher_id_foreign` FOREIGN KEY (`teacher_id`) REFERENCES `staff_profiles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `terms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `terms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `academic_year_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sequence` tinyint(3) unsigned NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `is_locked` tinyint(1) NOT NULL DEFAULT 0,
  `results_released` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `terms_academic_year_id_foreign` (`academic_year_id`),
  CONSTRAINT `terms_academic_year_id_foreign` FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `login_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` enum('Active','Inactive','Pending') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `must_reset_password` tinyint(1) NOT NULL DEFAULT 0,
  `password_set_at` timestamp NULL DEFAULT NULL,
  `photo_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `gender` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `failed_login_attempts` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `locked_until` timestamp NULL DEFAULT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_login_phone_unique` (`login_phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

