-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 08, 2025 at 10:47 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `tb_ai_platform`
--

-- --------------------------------------------------------

--
-- Table structure for table `adjudication_results`
--

CREATE TABLE `adjudication_results` (
  `adjudication_id` int(11) NOT NULL,
  `slide_id` int(11) NOT NULL,
  `expert_id` int(11) NOT NULL,
  `reason` enum('discordant_results','quality_concerns','low_confidence','random_qc','other') NOT NULL,
  `final_result` enum('positive','negative','indeterminate') NOT NULL,
  `final_grade` enum('negative','scanty','1+','2+','3+') DEFAULT NULL,
  `final_bacilli_count` int(11) DEFAULT NULL,
  `agreement_with_ai` enum('agree','disagree','partial') DEFAULT NULL,
  `agreement_with_microscopy` enum('agree','disagree','partial') DEFAULT NULL,
  `expert_confidence` enum('high','medium','low') DEFAULT NULL,
  `expert_comments` text DEFAULT NULL,
  `discrepancy_reason` text DEFAULT NULL,
  `recommendations` text DEFAULT NULL,
  `adjudicated_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ai_analyses`
--

CREATE TABLE `ai_analyses` (
  `analysis_id` int(11) NOT NULL,
  `image_id` int(11) NOT NULL,
  `model_name` enum('resnet','densenet','ensemble') NOT NULL,
  `model_version` varchar(50) NOT NULL,
  `prediction` enum('positive','negative','indeterminate') NOT NULL,
  `confidence_score` decimal(5,4) NOT NULL,
  `predicted_grade` enum('negative','scanty','1+','2+','3+') DEFAULT NULL,
  `predicted_bacilli_count` int(11) DEFAULT NULL,
  `detections_json` text DEFAULT NULL COMMENT 'JSON array of bounding boxes with coordinates and scores',
  `processing_time_ms` int(11) DEFAULT NULL,
  `gpu_used` varchar(50) DEFAULT NULL,
  `batch_id` varchar(50) DEFAULT NULL,
  `classification_threshold` decimal(5,4) DEFAULT NULL,
  `preprocessing_steps` text DEFAULT NULL COMMENT 'JSON array of preprocessing operations',
  `heatmap_path` text DEFAULT NULL,
  `annotated_image_path` text DEFAULT NULL,
  `analyzed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Triggers `ai_analyses`
--
DELIMITER $$
CREATE TRIGGER `trg_update_slide_on_ai_analysis` AFTER INSERT ON `ai_analyses` FOR EACH ROW BEGIN
    DECLARE v_slide_id INT;
    SELECT slide_id INTO v_slide_id FROM images WHERE image_id = NEW.image_id;

    UPDATE slides
    SET status = 'analyzed', updated_at = NOW()
    WHERE slide_id = v_slide_id AND status = 'digitized';
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `ai_results`
--

CREATE TABLE `ai_results` (
  `result_id` int(11) NOT NULL,
  `slide_id` int(11) NOT NULL,
  `model_name` enum('resnet','densenet','ensemble') NOT NULL,
  `model_version` varchar(50) NOT NULL COMMENT 'e.g., v1.0, v1.1',
  `analysis_datetime` datetime DEFAULT current_timestamp(),
  `prediction` enum('positive','negative','indeterminate') NOT NULL,
  `confidence_score` decimal(5,4) NOT NULL COMMENT 'Probability score 0-1',
  `predicted_grade` enum('negative','scanty','1+','2+','3+') DEFAULT NULL,
  `predicted_bacilli_count` int(11) DEFAULT NULL,
  `processing_notes` text DEFAULT NULL,
  `inference_failed` tinyint(1) DEFAULT 0,
  `error_message` text DEFAULT NULL,
  `review_status` varchar(30) NOT NULL DEFAULT 'Pending',
  `reviewed_by` int(11) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `detections_json` text DEFAULT NULL COMMENT 'JSON array of bounding boxes',
  `heatmap_path` text DEFAULT NULL COMMENT 'Attention/saliency heatmap',
  `annotated_image_path` text DEFAULT NULL COMMENT 'Image with bounding boxes',
  `json_report_path` text DEFAULT NULL,
  `classification_threshold` decimal(5,4) DEFAULT NULL,
  `postprocessing_applied` tinyint(1) DEFAULT 0,
  `postprocessing_description` text DEFAULT NULL,
  `preprocessing_steps` text DEFAULT NULL COMMENT 'JSON: transformations',
  `inference_time_ms` int(11) DEFAULT NULL,
  `batch_id` varchar(50) DEFAULT NULL,
  `gpu_used` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `analyzed_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='AI model predictions';

--
-- Triggers `ai_results`
--
DELIMITER $$
CREATE TRIGGER `trg_slide_ai_complete` AFTER INSERT ON `ai_results` FOR EACH ROW BEGIN
    DECLARE ai_count INT;

    SELECT COUNT(DISTINCT model_name)
    INTO ai_count
    FROM ai_results
    WHERE slide_id = NEW.slide_id
      AND model_name IN ('resnet', 'densenet');

    IF ai_count >= 2 THEN
        UPDATE slides
        SET status = 'ai_analysis_completed'
        WHERE slide_id = NEW.slide_id
          AND status IN ('microscopy_completed', 'pending_ai_analysis');
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `log_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(50) DEFAULT NULL,
  `entity_id` int(11) DEFAULT NULL,
  `old_values` text DEFAULT NULL COMMENT 'JSON object',
  `new_values` text DEFAULT NULL COMMENT 'JSON object',
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- No seed data for table `audit_logs`. Runtime records are intentionally excluded from source control.
--

-- --------------------------------------------------------

--
-- Table structure for table `batch_jobs`
--

CREATE TABLE `batch_jobs` (
  `job_id` int(11) NOT NULL,
  `job_type` varchar(50) NOT NULL COMMENT 'ai_batch_analysis, export_data, bulk_upload',
  `job_name` varchar(100) DEFAULT NULL,
  `job_description` text DEFAULT NULL,
  `status` enum('pending','running','completed','failed','cancelled') DEFAULT 'pending',
  `progress_percentage` tinyint(4) DEFAULT 0,
  `parameters_json` text DEFAULT NULL,
  `slide_ids_json` text DEFAULT NULL COMMENT 'JSON array of slide IDs',
  `total_items` int(11) DEFAULT NULL,
  `processed_items` int(11) DEFAULT 0,
  `failed_items` int(11) DEFAULT 0,
  `result_summary_json` text DEFAULT NULL,
  `error_message` text DEFAULT NULL,
  `output_file_path` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `estimated_completion_time` datetime DEFAULT NULL,
  `worker_id` varchar(100) DEFAULT NULL,
  `priority` tinyint(4) DEFAULT 5,
  `created_by` int(11) DEFAULT NULL
) ;

-- --------------------------------------------------------

--
-- Table structure for table `dataset_exports`
--

CREATE TABLE `dataset_exports` (
  `export_id` int(11) NOT NULL,
  `export_name` varchar(200) NOT NULL,
  `export_code` varchar(50) NOT NULL COMMENT 'e.g., dataset_2026-01-15_143045',
  `export_type` enum('training','validation','testing','analysis','complete') NOT NULL,
  `file_format` enum('csv','json','zip','tar') DEFAULT 'zip',
  `total_slides` int(11) DEFAULT NULL,
  `positive_slides` int(11) DEFAULT NULL,
  `negative_slides` int(11) DEFAULT NULL,
  `filter_criteria` text DEFAULT NULL COMMENT 'JSON: filters used',
  `include_images` tinyint(1) DEFAULT 1,
  `include_metadata` tinyint(1) DEFAULT 1,
  `include_labels` tinyint(1) DEFAULT 0,
  `export_path` text DEFAULT NULL,
  `metadata_file` varchar(255) DEFAULT NULL,
  `readme_file` varchar(255) DEFAULT NULL,
  `file_size_mb` decimal(10,2) DEFAULT NULL,
  `status` enum('pending','processing','completed','failed') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` datetime DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Dataset export tracking';

-- --------------------------------------------------------

--
-- Table structure for table `exports`
--

CREATE TABLE `exports` (
  `export_id` int(11) NOT NULL,
  `export_name` varchar(255) NOT NULL,
  `export_type` enum('training_dataset','analysis_results','full_backup') NOT NULL,
  `file_path` text DEFAULT NULL,
  `file_size_bytes` bigint(20) DEFAULT NULL,
  `record_count` int(11) DEFAULT NULL,
  `filter_criteria` text DEFAULT NULL COMMENT 'JSON object with export filters',
  `status` enum('pending','in_progress','completed','failed') DEFAULT 'pending',
  `error_message` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `completed_at` timestamp NULL DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `final_determinations`
--

CREATE TABLE `final_determinations` (
  `determination_id` int(11) NOT NULL,
  `slide_id` int(11) NOT NULL,
  `reference_standard_used` enum('conventional_zn_microscopy','adjudicated_expert_result','composite_zn_genexpert_culture','other') NOT NULL,
  `reference_standard_description` text DEFAULT NULL,
  `final_classification` enum('positive','negative','indeterminate') NOT NULL,
  `final_afb_status` tinyint(1) NOT NULL,
  `final_grade` enum('negative','scanty','1+','2+','3+') DEFAULT NULL,
  `include_in_analysis` tinyint(1) DEFAULT 1,
  `exclusion_reason` text DEFAULT NULL,
  `determination_notes` text DEFAULT NULL,
  `determined_by` int(11) DEFAULT NULL,
  `determined_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Final study determinations';

-- --------------------------------------------------------

--
-- Table structure for table `images`
--

CREATE TABLE `images` (
  `image_id` int(11) NOT NULL,
  `slide_id` int(11) NOT NULL,
  `filename` varchar(255) NOT NULL,
  `filepath` text NOT NULL,
  `thumbnail_path` text DEFAULT NULL,
  `file_size_bytes` bigint(20) DEFAULT NULL,
  `image_format` varchar(10) DEFAULT NULL,
  `width_px` int(11) DEFAULT NULL,
  `height_px` int(11) DEFAULT NULL,
  `resolution_dpi` int(11) DEFAULT NULL,
  `magnification` varchar(20) DEFAULT NULL,
  `focus_score` decimal(5,2) DEFAULT NULL,
  `brightness_score` decimal(5,2) DEFAULT NULL,
  `contrast_score` decimal(5,2) DEFAULT NULL,
  `overall_quality` enum('excellent','good','acceptable','poor','reject') DEFAULT NULL,
  `artifacts_detected` tinyint(1) DEFAULT 0,
  `artifact_description` text DEFAULT NULL,
  `field_number` int(11) DEFAULT NULL,
  `field_position` varchar(50) DEFAULT NULL,
  `status` enum('uploaded','quality_checked','ready_for_ai','ai_analyzed','reviewed') DEFAULT 'uploaded',
  `uploaded_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `uploaded_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- No seed data for table `images`. Runtime records are intentionally excluded from source control.
--

--
-- Triggers `images`
--
DELIMITER $$
CREATE TRIGGER `trg_update_slide_on_image_upload` AFTER INSERT ON `images` FOR EACH ROW BEGIN
    UPDATE slides
    SET status = 'digitized', updated_at = NOW()
    WHERE slide_id = NEW.slide_id AND status = 'pending';
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `image_labels_backup`
--

CREATE TABLE `image_labels_backup` (
  `label_id` int(11) NOT NULL DEFAULT 0,
  `slide_id` int(11) NOT NULL,
  `label_type` enum('classification','detection','segmentation') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `label_category` enum('positive','negative','bacilli_region') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL,
  `bounding_boxes_json` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL COMMENT 'JSON array of boxes with coordinates',
  `labeled_by` int(11) NOT NULL,
  `labeled_at` datetime DEFAULT current_timestamp(),
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `is_verified` tinyint(1) DEFAULT 0,
  `label_quality` enum('high','medium','low') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT 'high',
  `notes` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `labels`
--

CREATE TABLE `labels` (
  `label_id` int(11) NOT NULL,
  `image_id` int(11) NOT NULL,
  `label` enum('positive','negative') NOT NULL,
  `grade` enum('negative','scanty','1+','2+','3+') DEFAULT NULL,
  `image_quality` enum('good','fair','poor') DEFAULT NULL,
  `bacilli_count` int(11) DEFAULT NULL,
  `labeled_by` int(11) NOT NULL,
  `verification_status` enum('pending','approved','rejected','needs_review') DEFAULT 'pending',
  `verified_by` int(11) DEFAULT NULL,
  `bounding_boxes` text DEFAULT NULL COMMENT 'JSON array of bacilli locations',
  `labeling_confidence` enum('high','medium','low') DEFAULT NULL,
  `labeling_notes` text DEFAULT NULL,
  `dataset_split` enum('train','validation','test','excluded') DEFAULT NULL,
  `labeled_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `verified_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- No seed data for table `labels`. Runtime records are intentionally excluded from source control.
--

-- --------------------------------------------------------

--
-- Table structure for table `microscopy_results`
--

CREATE TABLE `microscopy_results` (
  `microscopy_id` int(11) NOT NULL,
  `slide_id` int(11) NOT NULL,
  `microscopist_id` int(11) NOT NULL,
  `result` enum('positive','negative','indeterminate') NOT NULL,
  `smear_grade` enum('negative','scanty','1+','2+','3+') DEFAULT NULL,
  `bacilli_count` int(11) DEFAULT NULL,
  `fields_examined` int(11) DEFAULT 100,
  `slide_quality` enum('excellent','good','fair','poor') DEFAULT NULL,
  `staining_quality` enum('excellent','good','fair','poor') DEFAULT NULL,
  `morphology_notes` text DEFAULT NULL,
  `artifacts_observed` text DEFAULT NULL,
  `confidence_level` enum('high','medium','low') DEFAULT NULL,
  `reading_time_minutes` int(11) DEFAULT NULL,
  `reviewed_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Triggers `microscopy_results`
--
DELIMITER $$
CREATE TRIGGER `trg_slide_microscopy_complete` AFTER INSERT ON `microscopy_results` FOR EACH ROW BEGIN
    DECLARE reading_count INT;

    SELECT COUNT(DISTINCT microscopist_id)
    INTO reading_count
    FROM microscopy_results
    WHERE slide_id = NEW.slide_id;

    IF reading_count >= 2 THEN
        UPDATE slides
        SET status = 'microscopy_completed'
        WHERE slide_id = NEW.slide_id
          AND status IN ('quality_checked', 'pending_microscopy');
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `patients`
--

CREATE TABLE `patients` (
  `patient_id` int(11) NOT NULL,
  `patient_number` varchar(50) NOT NULL,
  `first_name` varchar(100) DEFAULT NULL,
  `surname` varchar(100) DEFAULT NULL,
  `date_of_birth` date DEFAULT NULL,
  `age` int(11) DEFAULT NULL,
  `gender` enum('male','female','other') DEFAULT NULL,
  `sex` enum('male','female') DEFAULT NULL,
  `hiv_status` enum('positive','negative','unknown') DEFAULT 'unknown',
  `diabetes` tinyint(1) DEFAULT 0,
  `smoking_status` enum('never','former','current') DEFAULT 'never',
  `previous_tb` tinyint(1) DEFAULT 0,
  `contact_number` varchar(20) DEFAULT NULL,
  `next_of_kin_name` varchar(150) DEFAULT NULL,
  `next_of_kin_relationship` varchar(50) DEFAULT NULL,
  `next_of_kin_contact_number` varchar(20) DEFAULT NULL,
  `tribe` varchar(100) DEFAULT NULL,
  `race` varchar(100) DEFAULT 'African',
  `hospital` varchar(200) DEFAULT 'Mbarara Regional Referral Hospital',
  `unit` varchar(100) DEFAULT NULL,
  `ward` varchar(100) DEFAULT NULL,
  `ip_number` varchar(50) DEFAULT NULL,
  `op_number` varchar(50) DEFAULT NULL,
  `district` varchar(100) DEFAULT NULL,
  `village` varchar(100) DEFAULT NULL,
  `sub_county` varchar(100) DEFAULT NULL,
  `county` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- No seed data for table `patients`. Runtime records are intentionally excluded from source control.
--

-- --------------------------------------------------------

--
-- Table structure for table `quality_control_checks`
--

CREATE TABLE `quality_control_checks` (
  `qc_id` int(11) NOT NULL,
  `image_id` int(11) NOT NULL,
  `check_type` varchar(50) NOT NULL COMMENT 'blur_detection, brightness_check, contrast_check, artifact_detection',
  `check_version` varchar(20) DEFAULT NULL,
  `passed` tinyint(1) NOT NULL,
  `score` decimal(5,2) DEFAULT NULL,
  `threshold_value` decimal(5,2) DEFAULT NULL,
  `check_parameters` text DEFAULT NULL COMMENT 'JSON object with check configuration',
  `check_output` text DEFAULT NULL COMMENT 'JSON object with detailed results',
  `failure_reason` text DEFAULT NULL,
  `processing_time_ms` int(11) DEFAULT NULL,
  `checked_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reference_tests`
--

CREATE TABLE `reference_tests` (
  `test_id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `specimen_id` int(11) DEFAULT NULL,
  `genexpert_performed` tinyint(1) DEFAULT 0,
  `genexpert_date` date DEFAULT NULL,
  `genexpert_result` enum('mtb_detected','not_detected','error','invalid') DEFAULT NULL,
  `rif_resistance` enum('detected','not_detected','indeterminate') DEFAULT NULL,
  `genexpert_notes` text DEFAULT NULL,
  `culture_performed` tinyint(1) DEFAULT 0,
  `culture_date` date DEFAULT NULL,
  `culture_result` enum('positive','negative','contaminated','not_done') DEFAULT NULL,
  `culture_method` varchar(50) DEFAULT NULL COMMENT 'e.g., MGIT, LJ',
  `days_to_positive` int(11) DEFAULT NULL,
  `culture_notes` text DEFAULT NULL,
  `dst_performed` tinyint(1) DEFAULT 0,
  `dst_date` date DEFAULT NULL,
  `isoniazid_result` enum('susceptible','resistant','not_tested') DEFAULT NULL,
  `rifampicin_result` enum('susceptible','resistant','not_tested') DEFAULT NULL,
  `pyrazinamide_result` enum('susceptible','resistant','not_tested') DEFAULT NULL,
  `ethambutol_result` enum('susceptible','resistant','not_tested') DEFAULT NULL,
  `dst_notes` text DEFAULT NULL,
  `other_molecular_tests` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `entered_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Reference laboratory tests';

-- --------------------------------------------------------

--
-- Table structure for table `sessions`
--
-- Error reading structure for table tb_ai_platform.sessions: #1932 - Table &#039;tb_ai_platform.sessions&#039; doesn&#039;t exist in engine
-- Error reading data for table tb_ai_platform.sessions: #1064 - You have an error in your SQL syntax; check the manual that corresponds to your MariaDB server version for the right syntax to use near &#039;FROM `tb_ai_platform`.`sessions`&#039; at line 1

-- --------------------------------------------------------

--
-- Table structure for table `slides`
--

CREATE TABLE `slides` (
  `slide_id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `slide_code` varchar(50) NOT NULL,
  `lab_number` varchar(50) DEFAULT NULL,
  `collection_date` date NOT NULL,
  `staining_date` date DEFAULT NULL,
  `sample_type` enum('sputum','induced_sputum','gastric_aspirate','other') DEFAULT 'sputum',
  `sample_quality` enum('excellent','good','fair','poor') DEFAULT 'good',
  `staining_method` enum('ziehl_neelsen','auramine','other') DEFAULT 'ziehl_neelsen',
  `staining_quality` enum('excellent','good','fair','poor') DEFAULT NULL,
  `technician_notes` text DEFAULT NULL,
  `smear_grade` enum('negative','scanty','1+','2+','3+') DEFAULT NULL,
  `bacilli_count` int(11) DEFAULT NULL,
  `status` enum('pending','digitized','analyzed','reviewed','adjudicated','excluded') DEFAULT 'pending',
  `exclusion_reason` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `is_active` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- No seed data for table `slides`. Runtime records are intentionally excluded from source control.
--

--
-- Triggers `slides`
--
DELIMITER $$
CREATE TRIGGER `trg_prevent_slide_deletion_with_images` BEFORE DELETE ON `slides` FOR EACH ROW BEGIN
    DECLARE v_image_count INT;
    SELECT COUNT(*) INTO v_image_count FROM images WHERE slide_id = OLD.slide_id;

    IF v_image_count > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Cannot delete slide with associated images. Delete images first.';
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `specimens`
--

CREATE TABLE `specimens` (
  `specimen_id` int(11) NOT NULL,
  `patient_id` int(11) NOT NULL,
  `specimen_code` varchar(50) NOT NULL COMMENT 'e.g., SPEC-001, SPEC-002',
  `lab_number` varchar(50) DEFAULT NULL COMMENT 'Original lab accession number',
  `collection_date` date NOT NULL,
  `collection_time` time DEFAULT NULL,
  `collection_type` enum('spot','morning','induced') DEFAULT 'spot',
  `specimen_volume` varchar(20) DEFAULT NULL COMMENT 'e.g., 2-5ml, >5ml',
  `specimen_appearance` enum('salivary','mucopurulent','bloody','adequate') DEFAULT 'adequate',
  `specimen_quality` enum('good','fair','poor') DEFAULT 'good',
  `received_date` date DEFAULT NULL,
  `processed_date` date DEFAULT NULL,
  `processed_by` int(11) DEFAULT NULL,
  `storage_location` varchar(100) DEFAULT NULL COMMENT 'e.g., Freezer A, Shelf 2',
  `storage_temperature` varchar(20) DEFAULT NULL COMMENT 'e.g., -80?C, Room temperature',
  `visit_number` int(11) DEFAULT 1 COMMENT 'Baseline=1, Follow-up=2,3,4...',
  `visit_type` enum('baseline','follow_up','repeat') DEFAULT 'baseline',
  `days_from_baseline` int(11) DEFAULT NULL COMMENT 'Days since baseline specimen',
  `status` enum('collected','received','processed','archived','depleted') DEFAULT 'collected',
  `collection_notes` text DEFAULT NULL,
  `processing_notes` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `created_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='Sputum specimen tracking';

-- --------------------------------------------------------

--
-- Table structure for table `system_settings`
--

CREATE TABLE `system_settings` (
  `setting_id` int(11) NOT NULL,
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `setting_type` enum('string','integer','boolean','json') DEFAULT 'string',
  `description` text DEFAULT NULL,
  `is_editable` tinyint(1) DEFAULT 1,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `updated_by` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `system_settings`
--

INSERT INTO `system_settings` (`setting_id`, `setting_key`, `setting_value`, `setting_type`, `description`, `is_editable`, `updated_at`, `updated_by`) VALUES
(1, 'site_name', 'TB AI Platform', 'string', 'Application name', 1, '2025-10-29 11:47:53', NULL),
(2, 'site_version', '1.0.0', 'string', 'Current version', 0, '2025-10-29 11:47:53', NULL),
(3, 'max_upload_size_mb', '10', 'integer', 'Maximum file upload size in MB', 1, '2025-10-29 11:47:53', NULL),
(4, 'allowed_image_formats', 'jpg,jpeg,png,tiff', 'string', 'Allowed image file formats', 1, '2025-10-29 11:47:53', NULL),
(5, 'ai_confidence_threshold', '0.7', 'string', 'Minimum confidence score for AI predictions', 1, '2025-10-29 11:47:53', NULL),
(6, 'enable_ai_analysis', 'true', 'boolean', 'Enable/disable AI analysis module', 1, '2025-10-29 11:47:53', NULL),
(7, 'enable_quality_checks', 'true', 'boolean', 'Enable/disable automated quality checks', 1, '2025-10-29 11:47:53', NULL),
(8, 'resnet_model_version', '1.0', 'string', 'Current ResNet model version', 1, '2025-10-29 11:47:53', NULL),
(9, 'densenet_model_version', '1.0', 'string', 'Current DenseNet model version', 1, '2025-10-29 11:47:53', NULL),
(10, 'default_microscopy_fields', '100', 'integer', 'Default number of fields to examine', 1, '2025-10-29 11:47:53', NULL),
(11, 'session_timeout_minutes', '30', 'integer', 'Session timeout in minutes', 1, '2025-10-29 11:47:53', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `first_name` varchar(50) NOT NULL,
  `last_name` varchar(50) NOT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `role` enum('admin','researcher','technician','microscopist','viewer') DEFAULT 'viewer',
  `is_active` tinyint(1) DEFAULT 1,
  `email_verified` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `last_login` timestamp NULL DEFAULT NULL,
  `created_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `username`, `email`, `password_hash`, `first_name`, `last_name`, `phone`, `role`, `is_active`, `email_verified`, `created_at`, `updated_at`, `last_login`, `created_by`, `notes`) VALUES
(1, 'admin', 'admin@afyascan.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System', 'Administrator', NULL, 'admin', 1, 1, '2025-10-29 11:47:53', '2025-10-29 11:47:53', NULL, NULL, 'Default local account. Change this password immediately after installation.');

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `token_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `used_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`token_id`),
  KEY `idx_token_hash` (`token_hash`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Triggers `users`
--
DELIMITER $$
CREATE TRIGGER `trg_audit_user_changes` AFTER UPDATE ON `users` FOR EACH ROW BEGIN
    INSERT INTO audit_logs (user_id, action, entity_type, entity_id, old_values, new_values)
    VALUES (
        NEW.user_id,
        'USER_UPDATED',
        'user',
        NEW.user_id,
        JSON_OBJECT('role', OLD.role, 'is_active', OLD.is_active),
        JSON_OBJECT('role', NEW.role, 'is_active', NEW.is_active)
    );
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Stand-in structure for view `view_ai_analysis_summary`
-- (See below for the actual view)
--
CREATE TABLE `view_ai_analysis_summary` (
`slide_id` int(11)
,`slide_code` varchar(50)
,`image_id` int(11)
,`filename` varchar(255)
,`model_name` enum('resnet','densenet','ensemble')
,`prediction` enum('positive','negative','indeterminate')
,`confidence_score` decimal(5,4)
,`predicted_grade` enum('negative','scanty','1+','2+','3+')
,`analyzed_at` timestamp
,`microscopy_result` enum('positive','negative','indeterminate')
,`microscopy_grade` enum('negative','scanty','1+','2+','3+')
,`concordance_status` varchar(10)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `view_slide_details`
-- (See below for the actual view)
--
CREATE TABLE `view_slide_details` (
`slide_id` int(11)
,`slide_code` varchar(50)
,`lab_number` varchar(100)
,`collection_date` date
,`sample_type` enum('sputum','induced_sputum','bronchial_wash','gastric_lavage','other')
,`sample_quality` enum('excellent','good','acceptable','poor','saliva','insufficient')
,`smear_grade` enum('negative','scanty','1+','2+','3+')
,`status` enum('pending','digitized','analyzed','reviewed','adjudicated','excluded')
,`patient_code` varchar(50)
,`age` int(11)
,`gender` varchar(20)
,`hiv_status` enum('positive','negative','unknown','not_tested')
,`image_count` bigint(21)
,`last_image_upload` timestamp NULL
,`created_by_username` varchar(50)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_model_performance`
-- (See below for the actual view)
--
CREATE TABLE `v_model_performance` (
`model_name` enum('resnet','densenet','ensemble')
,`model_version` varchar(50)
,`total_predictions` bigint(21)
,`true_positives` decimal(22,0)
,`false_positives` decimal(22,0)
,`true_negatives` decimal(22,0)
,`false_negatives` decimal(22,0)
,`sensitivity` decimal(26,4)
,`specificity` decimal(26,4)
,`ppv` decimal(26,4)
,`npv` decimal(26,4)
,`accuracy` decimal(27,4)
);

-- --------------------------------------------------------

--
-- Structure for view `view_ai_analysis_summary`
--
DROP TABLE IF EXISTS `view_ai_analysis_summary`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_ai_analysis_summary`  AS SELECT `s`.`slide_id` AS `slide_id`, `s`.`slide_code` AS `slide_code`, `i`.`image_id` AS `image_id`, `i`.`filename` AS `filename`, `a`.`model_name` AS `model_name`, `a`.`prediction` AS `prediction`, `a`.`confidence_score` AS `confidence_score`, `a`.`predicted_grade` AS `predicted_grade`, `a`.`analyzed_at` AS `analyzed_at`, `m`.`result` AS `microscopy_result`, `m`.`smear_grade` AS `microscopy_grade`, CASE WHEN `a`.`prediction` = `m`.`result` THEN 'concordant' ELSE 'discordant' END AS `concordance_status` FROM (((`ai_analyses` `a` join `images` `i` on(`a`.`image_id` = `i`.`image_id`)) join `slides` `s` on(`i`.`slide_id` = `s`.`slide_id`)) left join `microscopy_results` `m` on(`s`.`slide_id` = `m`.`slide_id`)) ;

-- --------------------------------------------------------

--
-- Structure for view `view_slide_details`
--
DROP TABLE IF EXISTS `view_slide_details`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_slide_details`  AS SELECT `s`.`slide_id` AS `slide_id`, `s`.`slide_code` AS `slide_code`, `s`.`lab_number` AS `lab_number`, `s`.`collection_date` AS `collection_date`, `s`.`sample_type` AS `sample_type`, `s`.`sample_quality` AS `sample_quality`, `s`.`smear_grade` AS `smear_grade`, `s`.`status` AS `status`, `p`.`patient_number` AS `patient_code`, `p`.`age` AS `age`, `p`.`gender` AS `gender`, `p`.`hiv_status` AS `hiv_status`, count(distinct `i`.`image_id`) AS `image_count`, max(`i`.`uploaded_at`) AS `last_image_upload`, `u`.`username` AS `created_by_username` FROM (((`slides` `s` left join `patients` `p` on(`s`.`patient_id` = `p`.`patient_id`)) left join `images` `i` on(`s`.`slide_id` = `i`.`slide_id`)) left join `users` `u` on(`s`.`created_by` = `u`.`user_id`)) GROUP BY `s`.`slide_id` ;

-- --------------------------------------------------------

--
-- Structure for view `v_model_performance`
--
DROP TABLE IF EXISTS `v_model_performance`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_model_performance`  AS WITH final_results AS (SELECT `s`.`slide_id` AS `slide_id`, `fd`.`final_afb_status` AS `true_positive` FROM (`slides` `s` join `final_determinations` `fd` on(`s`.`slide_id` = `fd`.`slide_id`)) WHERE `fd`.`include_in_analysis` = 1) SELECT `ar`.`model_name` AS `model_name`, `ar`.`model_version` AS `model_version`, count(0) AS `total_predictions`, sum(case when `ar`.`prediction` = 'positive' and `fr`.`true_positive` = 1 then 1 else 0 end) AS `true_positives`, sum(case when `ar`.`prediction` = 'positive' and `fr`.`true_positive` = 0 then 1 else 0 end) AS `false_positives`, sum(case when `ar`.`prediction` = 'negative' and `fr`.`true_positive` = 0 then 1 else 0 end) AS `true_negatives`, sum(case when `ar`.`prediction` = 'negative' and `fr`.`true_positive` = 1 then 1 else 0 end) AS `false_negatives`, round(sum(case when `ar`.`prediction` = 'positive' and `fr`.`true_positive` = 1 then 1 else 0 end) / nullif(sum(case when `fr`.`true_positive` = 1 then 1 else 0 end),0),4) AS `sensitivity`, round(sum(case when `ar`.`prediction` = 'negative' and `fr`.`true_positive` = 0 then 1 else 0 end) / nullif(sum(case when `fr`.`true_positive` = 0 then 1 else 0 end),0),4) AS `specificity`, round(sum(case when `ar`.`prediction` = 'positive' and `fr`.`true_positive` = 1 then 1 else 0 end) / nullif(sum(case when `ar`.`prediction` = 'positive' then 1 else 0 end),0),4) AS `ppv`, round(sum(case when `ar`.`prediction` = 'negative' and `fr`.`true_positive` = 0 then 1 else 0 end) / nullif(sum(case when `ar`.`prediction` = 'negative' then 1 else 0 end),0),4) AS `npv`, round((sum(case when `ar`.`prediction` = 'positive' and `fr`.`true_positive` = 1 then 1 else 0 end) + sum(case when `ar`.`prediction` = 'negative' and `fr`.`true_positive` = 0 then 1 else 0 end)) / count(0),4) AS `accuracy` FROM (`ai_results` `ar` join `final_results` `fr` on(`ar`.`slide_id` = `fr`.`slide_id`)) WHERE `ar`.`prediction` in ('positive','negative') GROUP BY `ar`.`model_name`, `ar`.`model_version`  ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `adjudication_results`
--
ALTER TABLE `adjudication_results`
  ADD PRIMARY KEY (`adjudication_id`),
  ADD KEY `idx_slide_id` (`slide_id`),
  ADD KEY `idx_expert_id` (`expert_id`),
  ADD KEY `idx_final_result` (`final_result`),
  ADD KEY `idx_reason` (`reason`);

--
-- Indexes for table `ai_analyses`
--
ALTER TABLE `ai_analyses`
  ADD PRIMARY KEY (`analysis_id`),
  ADD UNIQUE KEY `unique_analysis` (`image_id`,`model_name`,`model_version`),
  ADD KEY `idx_image_id` (`image_id`),
  ADD KEY `idx_model` (`model_name`,`model_version`),
  ADD KEY `idx_prediction` (`prediction`);

--
-- Indexes for table `ai_results`
--
ALTER TABLE `ai_results`
  ADD PRIMARY KEY (`result_id`),
  ADD UNIQUE KEY `unique_slide_model_version` (`slide_id`,`model_name`,`model_version`),
  ADD KEY `analyzed_by` (`analyzed_by`),
  ADD KEY `idx_slide_id` (`slide_id`),
  ADD KEY `idx_model` (`model_name`,`model_version`),
  ADD KEY `idx_prediction` (`prediction`),
  ADD KEY `idx_analysis_date` (`analysis_datetime`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_user_id` (`user_id`),
  ADD KEY `idx_action` (`action`),
  ADD KEY `idx_entity` (`entity_type`,`entity_id`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `batch_jobs`
--
ALTER TABLE `batch_jobs`
  ADD PRIMARY KEY (`job_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_job_type` (`job_type`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `dataset_exports`
--
ALTER TABLE `dataset_exports`
  ADD PRIMARY KEY (`export_id`),
  ADD UNIQUE KEY `export_code` (`export_code`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_export_code` (`export_code`),
  ADD KEY `idx_export_type` (`export_type`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `exports`
--
ALTER TABLE `exports`
  ADD PRIMARY KEY (`export_id`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_export_type` (`export_type`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_created_at` (`created_at`);

--
-- Indexes for table `final_determinations`
--
ALTER TABLE `final_determinations`
  ADD PRIMARY KEY (`determination_id`),
  ADD UNIQUE KEY `slide_id` (`slide_id`),
  ADD KEY `determined_by` (`determined_by`),
  ADD KEY `idx_slide_id` (`slide_id`),
  ADD KEY `idx_final_classification` (`final_classification`),
  ADD KEY `idx_include_in_analysis` (`include_in_analysis`);

--
-- Indexes for table `images`
--
ALTER TABLE `images`
  ADD PRIMARY KEY (`image_id`),
  ADD UNIQUE KEY `unique_image` (`slide_id`,`filename`),
  ADD KEY `uploaded_by` (`uploaded_by`),
  ADD KEY `idx_slide_id` (`slide_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_overall_quality` (`overall_quality`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `labels`
--
ALTER TABLE `labels`
  ADD PRIMARY KEY (`label_id`),
  ADD UNIQUE KEY `unique_label` (`image_id`),
  ADD KEY `labeled_by` (`labeled_by`),
  ADD KEY `verified_by` (`verified_by`),
  ADD KEY `idx_image_id` (`image_id`),
  ADD KEY `idx_label` (`label`),
  ADD KEY `idx_verification_status` (`verification_status`),
  ADD KEY `idx_dataset_split` (`dataset_split`),
  ADD KEY `idx_grade` (`grade`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `microscopy_results`
--
ALTER TABLE `microscopy_results`
  ADD PRIMARY KEY (`microscopy_id`),
  ADD KEY `idx_slide_id` (`slide_id`),
  ADD KEY `idx_microscopist_id` (`microscopist_id`),
  ADD KEY `idx_result` (`result`),
  ADD KEY `idx_reviewed_at` (`reviewed_at`);

--
-- Indexes for table `patients`
--
ALTER TABLE `patients`
  ADD PRIMARY KEY (`patient_id`),
  ADD UNIQUE KEY `patient_code` (`patient_number`),
  ADD UNIQUE KEY `patient_number` (`patient_number`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_patient_code` (`patient_number`),
  ADD KEY `idx_gender` (`gender`),
  ADD KEY `idx_hiv_status` (`hiv_status`);

--
-- Indexes for table `quality_control_checks`
--
ALTER TABLE `quality_control_checks`
  ADD PRIMARY KEY (`qc_id`),
  ADD KEY `idx_image_id` (`image_id`),
  ADD KEY `idx_check_type` (`check_type`),
  ADD KEY `idx_passed` (`passed`);

--
-- Indexes for table `reference_tests`
--
ALTER TABLE `reference_tests`
  ADD PRIMARY KEY (`test_id`),
  ADD KEY `entered_by` (`entered_by`),
  ADD KEY `idx_patient_id` (`patient_id`),
  ADD KEY `idx_specimen_id` (`specimen_id`),
  ADD KEY `idx_genexpert_date` (`genexpert_date`),
  ADD KEY `idx_culture_date` (`culture_date`);

--
-- Indexes for table `slides`
--
ALTER TABLE `slides`
  ADD PRIMARY KEY (`slide_id`),
  ADD UNIQUE KEY `slide_code` (`slide_code`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_slide_code` (`slide_code`),
  ADD KEY `idx_patient_id` (`patient_id`),
  ADD KEY `idx_collection_date` (`collection_date`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_smear_grade` (`smear_grade`),
  ADD KEY `idx_active` (`is_active`);

--
-- Indexes for table `specimens`
--
ALTER TABLE `specimens`
  ADD PRIMARY KEY (`specimen_id`),
  ADD UNIQUE KEY `specimen_code` (`specimen_code`),
  ADD KEY `processed_by` (`processed_by`),
  ADD KEY `created_by` (`created_by`),
  ADD KEY `idx_patient_id` (`patient_id`),
  ADD KEY `idx_specimen_code` (`specimen_code`),
  ADD KEY `idx_lab_number` (`lab_number`),
  ADD KEY `idx_collection_date` (`collection_date`),
  ADD KEY `idx_visit_number` (`visit_number`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD PRIMARY KEY (`setting_id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`),
  ADD KEY `updated_by` (`updated_by`),
  ADD KEY `idx_setting_key` (`setting_key`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_role` (`role`),
  ADD KEY `idx_active` (`is_active`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `adjudication_results`
--
ALTER TABLE `adjudication_results`
  MODIFY `adjudication_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_analyses`
--
ALTER TABLE `ai_analyses`
  MODIFY `analysis_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ai_results`
--
ALTER TABLE `ai_results`
  MODIFY `result_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=35;

--
-- AUTO_INCREMENT for table `batch_jobs`
--
ALTER TABLE `batch_jobs`
  MODIFY `job_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `dataset_exports`
--
ALTER TABLE `dataset_exports`
  MODIFY `export_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `exports`
--
ALTER TABLE `exports`
  MODIFY `export_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `final_determinations`
--
ALTER TABLE `final_determinations`
  MODIFY `determination_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `images`
--
ALTER TABLE `images`
  MODIFY `image_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `labels`
--
ALTER TABLE `labels`
  MODIFY `label_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `microscopy_results`
--
ALTER TABLE `microscopy_results`
  MODIFY `microscopy_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `patients`
--
ALTER TABLE `patients`
  MODIFY `patient_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `quality_control_checks`
--
ALTER TABLE `quality_control_checks`
  MODIFY `qc_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reference_tests`
--
ALTER TABLE `reference_tests`
  MODIFY `test_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `slides`
--
ALTER TABLE `slides`
  MODIFY `slide_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `specimens`
--
ALTER TABLE `specimens`
  MODIFY `specimen_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `system_settings`
--
ALTER TABLE `system_settings`
  MODIFY `setting_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `adjudication_results`
--
ALTER TABLE `adjudication_results`
  ADD CONSTRAINT `adjudication_results_ibfk_1` FOREIGN KEY (`slide_id`) REFERENCES `slides` (`slide_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `adjudication_results_ibfk_2` FOREIGN KEY (`expert_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `ai_analyses`
--
ALTER TABLE `ai_analyses`
  ADD CONSTRAINT `ai_analyses_ibfk_1` FOREIGN KEY (`image_id`) REFERENCES `images` (`image_id`) ON DELETE CASCADE;

--
-- Constraints for table `ai_results`
--
ALTER TABLE `ai_results`
  ADD CONSTRAINT `ai_results_ibfk_1` FOREIGN KEY (`slide_id`) REFERENCES `slides` (`slide_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ai_results_ibfk_2` FOREIGN KEY (`analyzed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `batch_jobs`
--
ALTER TABLE `batch_jobs`
  ADD CONSTRAINT `batch_jobs_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `dataset_exports`
--
ALTER TABLE `dataset_exports`
  ADD CONSTRAINT `dataset_exports_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `exports`
--
ALTER TABLE `exports`
  ADD CONSTRAINT `exports_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `final_determinations`
--
ALTER TABLE `final_determinations`
  ADD CONSTRAINT `final_determinations_ibfk_1` FOREIGN KEY (`slide_id`) REFERENCES `slides` (`slide_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `final_determinations_ibfk_2` FOREIGN KEY (`determined_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `images`
--
ALTER TABLE `images`
  ADD CONSTRAINT `images_ibfk_1` FOREIGN KEY (`slide_id`) REFERENCES `slides` (`slide_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `images_ibfk_2` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `labels`
--
ALTER TABLE `labels`
  ADD CONSTRAINT `labels_ibfk_1` FOREIGN KEY (`image_id`) REFERENCES `images` (`image_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `labels_ibfk_2` FOREIGN KEY (`labeled_by`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `labels_ibfk_3` FOREIGN KEY (`verified_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `microscopy_results`
--
ALTER TABLE `microscopy_results`
  ADD CONSTRAINT `microscopy_results_ibfk_1` FOREIGN KEY (`slide_id`) REFERENCES `slides` (`slide_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `microscopy_results_ibfk_2` FOREIGN KEY (`microscopist_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `patients`
--
ALTER TABLE `patients`
  ADD CONSTRAINT `patients_ibfk_1` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD CONSTRAINT `fk_password_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `quality_control_checks`
--
ALTER TABLE `quality_control_checks`
  ADD CONSTRAINT `quality_control_checks_ibfk_1` FOREIGN KEY (`image_id`) REFERENCES `images` (`image_id`) ON DELETE CASCADE;

--
-- Constraints for table `reference_tests`
--
ALTER TABLE `reference_tests`
  ADD CONSTRAINT `reference_tests_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`),
  ADD CONSTRAINT `reference_tests_ibfk_2` FOREIGN KEY (`specimen_id`) REFERENCES `specimens` (`specimen_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `reference_tests_ibfk_3` FOREIGN KEY (`entered_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `slides`
--
ALTER TABLE `slides`
  ADD CONSTRAINT `slides_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `slides_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `specimens`
--
ALTER TABLE `specimens`
  ADD CONSTRAINT `specimens_ibfk_1` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`),
  ADD CONSTRAINT `specimens_ibfk_2` FOREIGN KEY (`processed_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `specimens_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

--
-- Constraints for table `system_settings`
--
ALTER TABLE `system_settings`
  ADD CONSTRAINT `system_settings_ibfk_1` FOREIGN KEY (`updated_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
