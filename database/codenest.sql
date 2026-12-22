-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Dec 19, 2026 at 08:07 AM
-- Server version: 8.0.33
-- PHP Version: 8.2.7

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `codenest`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `id` int NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`id`, `username`, `password_hash`, `password`, `created_at`) VALUES
(1, 'admin', '$2y$10$M932S4edhD4as5LfsUt6VeGq5uiqqv/Meij3evSbXFkQi3OgMHKj.', 'admin123', '2026-10-31 12:16:37');

-- --------------------------------------------------------

--
-- Table structure for table `courses`
--

CREATE TABLE `courses` (
  `id` int UNSIGNED NOT NULL,
  `title` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL DEFAULT '',
  `category` int UNSIGNED NOT NULL,
  `duration` varchar(80) NOT NULL DEFAULT '12 Weeks',
  `short_description` varchar(255) NOT NULL DEFAULT '',
  `description` text NOT NULL,
  `syllabus` longtext NOT NULL,
  `featured` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int NOT NULL DEFAULT '0',
  `image` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` datetime(3) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `title`, `slug`, `category`, `duration`, `short_description`, `description`, `syllabus`, `featured`, `is_active`, `sort_order`, `image`, `created_at`, `updated_at`, `deleted_at`) VALUES
(5, 'Full Stack Web & Software Development', 'full-stack-web-development', 1, '3 months', 'Website Development • Backend & Database Projects • GitHub-Based Project Management • Debugging & Problem Solving • AI-Assisted Development', 'Build complete, modern and responsive web applications while learning frontend development, backend programming, databases, software development tools and the practical use of AI in development. This course provides hands-on exposure to the complete development workflow, from designing a website to managing data, debugging applications and using AI-powered tools for smarter development.', 'HTML5 • CSS3 • JavaScript • Bootstrap • Responsive Web Design • PHP • MySQL • Database Management • CRUD Operations • VS Code • Git & GitHub • Version Control • Debugging • Generative AI • Prompt Engineering • AI Tools • AI-Assisted Development', 0, 1, 0, 'assets/image/course-dev.jpg', '2026-11-14 09:18:03', '2026-12-18 10:13:02', NULL),
(6, 'Professional Graphic Design & Branding', 'professional-graphics-design-branding', 2, '3 months', 'Develop creative and professional designs for digital platforms, marketing campaigns and business branding while learning industry-standard design tools.', 'Canva • Photoshop • CorelDRAW • Logo Design • Social Media Creatives • Branding & Marketing Designs', 'Canva • Photoshop • CorelDRAW • Logo Design • Social Media Creatives • Branding & Marketing Designs', 0, 1, 0, 'assets/image/course-design.jpg', '2026-11-16 10:06:44', '2026-12-18 10:13:02', NULL),
(7, 'Digital & Computer Proficiency', 'digital-computer-proficiency', 3, '3 months', 'Build essential computer and office skills required for academic, professional and day-to-day workplace environments.', 'MS Word • MS Excel • PowerPoint • Internet & Email • Digital Documentation • Office Automation • Basic Computer Skills', 'MS Word • MS Excel • PowerPoint • Internet & Email • Digital Documentation • Office Automation • Basic Computer Skills', 0, 1, 0, 'assets/image/course-office.jpg', '2026-11-16 10:07:42', '2026-12-18 10:13:02', NULL),
(9, 'App Development', 'app-development', 1, '3 months', 'Design & build responsive mobile applications with real UI screens, REST APIs & live publishing — with complimentary Communication & Personality Dev.', 'Build real cross-platform and mobile applications from UI screen design and multi-screen navigation to backend REST APIs, database integration, device debugging, and deployment readiness. Includes complimentary Communication & Personality Development module.', 'Mobile UI Design • Cross-Platform Screens • Navigation & State • REST APIs • Database Auth • Device Testing • App Launch • Communication & Personality Development', 0, 1, 0, 'assets/upload/admin/courses/course-app.jpg', '2026-12-07 11:03:11', '2026-12-18 10:13:02', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `course_fees`
--

CREATE TABLE `course_fees` (
  `id` bigint UNSIGNED NOT NULL,
  `course_id` int UNSIGNED NOT NULL,
  `plan_type` enum('basic','pro') NOT NULL,
  `display_name` varchar(100) NOT NULL,
  `fee_inr` decimal(10,2) NOT NULL,
  `plan_details` text,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `course_fees`
--

INSERT INTO `course_fees` (`id`, `course_id`, `plan_type`, `display_name`, `fee_inr`, `plan_details`, `is_active`, `created_at`, `updated_at`) VALUES
(1, 5, 'basic', 'Foundation & Small Projects', 3000.00, 'Guided full stack training (HTML, CSS, JS, PHP & MySQL)\nSmall starter practice websites & CRUD demos\nComplimentary Communication & Personality Development', 1, '2026-12-18 10:13:02.651', '2026-12-18 10:13:02.651'),
(2, 6, 'basic', 'Foundation & Small Projects', 3000.00, 'Hands-on design training in Canva, Photoshop, Filmora & CorelDRAW (Free Plans)\nEssential posters, social posts & layout fundamentals\nComplimentary Communication & Personality Development', 1, '2026-12-18 10:13:02.651', '2026-12-18 10:13:02.651'),
(3, 7, 'basic', 'Foundation & Small Projects', 3000.00, 'Core computer fluency, typing accuracy, MS Word & PowerPoint basics\nStructured data-entry sheets & essential Excel formulas\nComplimentary Communication & Personality Development', 1, '2026-12-18 10:13:02.651', '2026-12-18 10:13:02.651'),
(4, 9, 'basic', 'Foundation & Small Projects', 3000.00, 'Core mobile UI layouts, navigation & screen state training\nSmall demo mobile apps & guided UI practice builds\nComplimentary Communication & Personality Development', 1, '2026-12-18 10:13:02.651', '2026-12-18 10:13:02.651'),
(8, 5, 'pro', 'Pro Production + LinkedIn & Resume', 5000.00, 'Production-grade real-world web apps & client deployments\nEnd-to-end System Design: how websites & scalable apps are architected\nFull Prompt Engineering training for AI-assisted coding & debugging\nGitHub portfolio review + Complimentary Communication & Personality Dev', 1, '2026-12-18 10:13:02.657', '2026-12-18 10:13:02.657'),
(9, 6, 'pro', 'Pro Production + LinkedIn & Resume', 5000.00, 'Company-provided Pro Tool Access: Canva Pro, Adobe Pro & Filmora Pro\nAI-Generated Voice & AI Video production workflows for reels & ads\nProduction client brand kits, print packaging & Prompt Engineering for visuals\nAgency portfolio case studies + Complimentary Communication & Personality Dev', 1, '2026-12-18 10:13:02.657', '2026-12-18 10:13:02.657'),
(10, 7, 'pro', 'Pro Production + LinkedIn & Resume', 5000.00, 'Real-world corporate MIS Dashboards, automated GST & payroll workbooks\nAdvanced Excel (XLOOKUP, VLOOKUP, Pivot Tables) & broken formula auditing\nPrompt Engineering for AI-powered office automation, reports & mailers\nWorkplace simulation tests + Complimentary Communication & Personality Dev', 1, '2026-12-18 10:13:02.657', '2026-12-18 10:13:02.657'),
(11, 9, 'pro', 'Pro Production + LinkedIn & Resume', 5000.00, 'Production-grade real-world mobile apps with REST APIs & auth\nMobile System Design: how scalable apps & backends connect end-to-end\nFull Prompt Engineering training for rapid app architecture & testing\nStore-ready APK showcase + Complimentary Communication & Personality Dev', 1, '2026-12-18 10:13:02.657', '2026-12-18 10:13:02.657');

-- --------------------------------------------------------

--
-- Table structure for table `course_types`
--

CREATE TABLE `course_types` (
  `id` int UNSIGNED NOT NULL,
  `slug` varchar(64) NOT NULL,
  `name` varchar(100) NOT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `course_types`
--

INSERT INTO `course_types` (`id`, `slug`, `name`, `sort_order`, `is_active`, `created_at`) VALUES
(1, 'technical', 'Technical & Development', 1, 1, '2026-12-18 10:13:02.500'),
(2, 'graphics', 'Graphic Design & Branding', 2, 1, '2026-12-18 10:13:02.500'),
(3, 'non-technical', 'Digital & Office Proficiency', 3, 1, '2026-12-18 10:13:02.500');

-- --------------------------------------------------------

--
-- Table structure for table `enrollments`
--

CREATE TABLE `enrollments` (
  `id` int NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(15) NOT NULL,
  `email` varchar(150) NOT NULL,
  `Qualification` varchar(100) DEFAULT NULL,
  `college` varchar(120) DEFAULT NULL,
  `course` int UNSIGNED NOT NULL,
  `fee_id` bigint UNSIGNED DEFAULT NULL,
  `web_stack` varchar(80) DEFAULT NULL,
  `resume_path` varchar(255) DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `current_status` varchar(100) DEFAULT NULL,
  `Current_location` varchar(50) DEFAULT NULL,
  `Completion_year` text,
  `consent` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  `deleted_at` datetime(3) DEFAULT NULL,
  `enrollment_code` varchar(20) DEFAULT NULL,
  `booking_type` enum('enquiry','seat_lock','direct') NOT NULL DEFAULT 'enquiry',
  `seat_lock_amount` decimal(10,2) NOT NULL DEFAULT '0.00',
  `total_fee_inr` decimal(10,2) NOT NULL DEFAULT '0.00',
  `batch_start_date` date DEFAULT NULL,
  `status` enum('enquiry','pending_payment','seat_locked','active','completed','dropped') NOT NULL DEFAULT 'enquiry'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`id`, `full_name`, `phone`, `email`, `Qualification`, `college`, `course`, `fee_id`, `web_stack`, `resume_path`, `profile_photo`, `current_status`, `Current_location`, `Completion_year`, `consent`, `created_at`, `updated_at`, `deleted_at`, `enrollment_code`, `booking_type`, `seat_lock_amount`, `total_fee_inr`, `batch_start_date`, `status`) VALUES
(65, 'Anupam Singh', '8765782107', 'anupam03122003@gmail.com', 'BCA', 'LU', 5, 8, 'MERN Stack', 'assets/upload/student/mern/5000/anupam-singh_lu_WKT-2026-0001.pdf', NULL, 'Graduate', 'Lucknow India', '2026', 1, '2026-12-14 12:19:29', '2026-12-18 10:13:03.384', NULL, 'WKT-2026-0001', 'enquiry', 0.00, 5000.00, NULL, 'enquiry'),
(66, 'Shaurya Tripathi', '7275533175', 'shauryatripaathi78@gmail.com', 'B.TECH', 'lu', 5, 8, 'MERN Stack', NULL, NULL, 'Student', 'LUCKNOW', '2027', 1, '2026-12-14 12:25:39', '2026-12-18 10:13:03.384', NULL, 'WKT-2026-0002', 'enquiry', 0.00, 5000.00, NULL, 'enquiry'),
(67, 'Ashra Sayeed', '9236835490', 'ashrasayeed6@gmail.com', 'BCA', 'National P. G College Lucknow', 9, 11, NULL, 'assets/upload/student/app-development/3000/ashra-sayeed_national-p-g-college-lucknow_WKT-2026-0003.docx', NULL, 'Student', 'Hari nagar, balaganj, lucknow', '2027', 1, '2026-12-15 06:36:10', '2026-12-18 10:13:03.384', NULL, 'WKT-2026-0003', 'enquiry', 0.00, 5000.00, NULL, 'enquiry'),
(68, 'Vansh', '7275471075', 'yadav7275471075@gmail.com', 'Other', 'Bansal Institute of Engineering and Technology', 5, NULL, 'MERN Stack', NULL, NULL, 'Student', 'Lucknow', '2028', 1, '2026-12-15 07:19:40', '2026-12-18 10:13:03.377', NULL, 'WKT-2026-0004', 'enquiry', 0.00, 0.00, NULL, 'enquiry'),
(69, 'Mahima Verma', '8528289573', 'mahimaverma558@gmail.com', 'B.TECH', 'T.S. Mishra University', 5, 8, 'PHP & MySQL', 'assets/upload/student/php/5000/mahima-verma_t-s-mishra-university_WKT-2026-0005.docx', NULL, 'Student', 'Lucknow', '2028', 1, '2026-12-16 13:35:01', '2026-12-18 10:13:03.384', NULL, 'WKT-2026-0005', 'enquiry', 0.00, 5000.00, NULL, 'enquiry');

-- --------------------------------------------------------

--
-- Table structure for table `payments`
--

CREATE TABLE `payments` (
  `id` bigint UNSIGNED NOT NULL,
  `receipt_no` varchar(40) DEFAULT NULL,
  `enrollment_id` int NOT NULL,
  `seat_order_id` bigint UNSIGNED DEFAULT NULL,
  `payment_type` enum('enrollment','full_fee','monthly_fee','remaining_fee','upgrade','refund') NOT NULL DEFAULT 'enrollment',
  `payment_month` enum('none','full_course','remaining_all','month_1','month_2','month_3','month_4','month_5','month_6') NOT NULL DEFAULT 'none',
  `payment_mode` enum('payu','cash','upi','bank_transfer') NOT NULL DEFAULT 'payu',
  `amount_inr` decimal(10,2) NOT NULL,
  `status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'paid',
  `txnid` varchar(40) DEFAULT NULL,
  `gateway_txn_id` varchar(80) DEFAULT NULL,
  `notes` varchar(255) DEFAULT NULL,
  `recorded_by_admin_id` int DEFAULT NULL,
  `paid_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `payment_audit_logs`
--

CREATE TABLE `payment_audit_logs` (
  `id` bigint UNSIGNED NOT NULL,
  `order_id` bigint UNSIGNED DEFAULT NULL,
  `enrollment_id` int DEFAULT NULL,
  `txnid` varchar(40) NOT NULL,
  `student_email` varchar(190) DEFAULT NULL,
  `student_phone` varchar(20) DEFAULT NULL,
  `event_type` varchar(50) NOT NULL,
  `old_status` varchar(20) DEFAULT NULL,
  `new_status` varchar(20) DEFAULT NULL,
  `gateway_status` varchar(40) DEFAULT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `payload_summary` text,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rate_limits`
--

CREATE TABLE `rate_limits` (
  `rate_key` varchar(80) NOT NULL,
  `hits` int UNSIGNED NOT NULL DEFAULT '1',
  `window_start` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `rate_limits`
--

INSERT INTO `rate_limits` (`rate_key`, `hits`, `window_start`) VALUES
('63bbdd12d2b212f289ade3d63e40af46a8348a8d8cd1c9b1e76a9838b6fd9d76', 1, '2026-12-18 16:08:14');

-- --------------------------------------------------------

--
-- Table structure for table `schema_migrations`
--

CREATE TABLE `schema_migrations` (
  `version` varchar(64) NOT NULL,
  `description` varchar(255) NOT NULL,
  `applied_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `schema_migrations`
--

INSERT INTO `schema_migrations` (`version`, `description`, `applied_at`) VALUES
('001', 'Option A: Create course_types, course_fees, payments, seat_orders, and audit logs', '2026-12-18 10:12:53.200'),
('002', 'Option A: Convert courses.category and enrollments.course to PKs, map fee_id, drop redundant text columns', '2026-12-18 10:13:04.141'),
('003', 'Option A: Final index hardening', '2026-12-18 10:13:17.369');

-- --------------------------------------------------------

--
-- Table structure for table `seat_orders`
--

CREATE TABLE `seat_orders` (
  `id` bigint UNSIGNED NOT NULL,
  `txnid` varchar(40) NOT NULL,
  `payu_mihpayid` varchar(64) DEFAULT NULL,
  `payment_link_id` varchar(64) DEFAULT NULL,
  `payment_link_url` varchar(500) DEFAULT NULL,
  `seat_key` char(64) NOT NULL,
  `enrollment_id` int DEFAULT NULL,
  `amount_inr` decimal(10,2) NOT NULL,
  `currency` char(3) NOT NULL DEFAULT 'INR',
  `gateway_mode` enum('test','live') NOT NULL DEFAULT 'test',
  `status` enum('created','pending','paid','failed','expired','refunded') NOT NULL DEFAULT 'created',
  `needs_manual_refund` tinyint(1) NOT NULL DEFAULT '0',
  `refund_id` varchar(64) DEFAULT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `expires_at` datetime(3) NOT NULL,
  `paid_at` datetime(3) DEFAULT NULL,
  `refunded_at` datetime(3) DEFAULT NULL,
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `site_settings`
--

CREATE TABLE `site_settings` (
  `setting_key` varchar(64) NOT NULL,
  `setting_value` mediumtext NOT NULL,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `site_settings`
--

INSERT INTO `site_settings` (`setting_key`, `setting_value`, `updated_at`) VALUES
('brand_logo', '{\"logo_path\":\"assets\\/image\\/logo.svg\",\"logo_alt\":\"WeNext Tech Academy\"}', '2026-12-14 12:18:20'),
('commitments', '[\"Delivering industry-grade practical training\",\"Developing technical & creative problem solving\",\"Strengthening communication & leadership\",\"Preparing trainees for jobs & entrepreneurship\"]', '2026-12-07 05:51:41'),
('hero_copy', '{\"eyebrow\":\"Admissions Open · Hazratganj, Lucknow\",\"heading\":\"Empowering Talent. Building Careers.\",\"flip_words\":[\"Shaping Futures.\",\"Building Real Projects.\",\"Launching Careers.\"],\"sub\":\"Your next step towards a successful career begins here. Practical, mentor-led training designed to turn learners into industry-ready professionals.\",\"m1_val\":\"3\",\"m1_suffix\":\"Months\",\"m1_label\":\"Intensive Training\",\"m2_val\":\"100\",\"m2_suffix\":\"%\",\"m2_label\":\"Live Projects\",\"m3_val\":\"12\",\"m3_suffix\":\"Weeks\",\"m3_label\":\"Structured Roadmap\"}', '2026-12-10 07:08:31'),
('hero_simulator', '{\"top_title\":\"Batch 2027 Open\",\"top_sub\":\"Mentor-led Studio\",\"bottom_title\":\"Industry Certified\",\"bottom_sub\":\"Portfolio Verified\",\"tab_code\":\"Full Stack\",\"tab_design\":\"Design\",\"tab_office\":\"Data & Office\",\"code_file\":\"app\\/landing.php → live preview\",\"code_badge\":\"Writing Code...\",\"site_url\":\"wenext.app\\/student\",\"site_chip\":\"Portfolio v1\",\"site_title\":\"Build Real Apps\",\"site_btn\":\"Join Batch\",\"site_stat\":\"4 Live Projects\",\"terminal_text\":\"Typing layout & PHP modules...\",\"design_file\":\"Artboard 01 · Brand_Poster.fig\",\"design_tag\":\"Brand Identity\",\"design_title\":\"Visual System\",\"office_file\":\"Placement_MIS_2026.xlsx\",\"foot_caption\":\"Interactive Auto Studio · Click any tab\",\"foot_cta\":\"Join Next Batch →\"}', '2026-12-10 07:08:31'),
('skills_ticker', '[\"HTML5 & CSS3\",\"JavaScript ES6+\",\"PHP & MySQL\",\"Git & GitHub\",\"Generative AI\",\"Photoshop\",\"CorelDRAW\",\"Canva Pro\",\"Brand Systems\",\"MS Excel\",\"Office Automation\",\"Live Client Projects\"]', '2026-12-07 05:51:41'),
('studio_bento', '{\"eyebrow\":\"DAILY STUDIO EXPERIENCE\",\"headline\":\"Make Every Session Count\",\"subtext\":\"Live projects, mentor feedback, and real career workflows — all in one studio.\",\"cta_label\":\"Explore Studio\",\"bg_image\":\"assets\\/image\\/hero-students.jpg\",\"quotes\":[\"A brighter you, a bolder tomorrow.\",\"Learn by building, ship real work.\",\"Every project unlocks confidence.\"]}', '2026-12-07 05:51:41');

-- --------------------------------------------------------

--
-- Table structure for table `student_fee_payments`
--

CREATE TABLE `student_fee_payments` (
  `id` bigint UNSIGNED NOT NULL,
  `txnid` varchar(64) NOT NULL,
  `enrollment_id` int NOT NULL,
  `month_no` tinyint UNSIGNED NOT NULL,
  `amount_inr` decimal(10,2) NOT NULL,
  `gateway_mode` enum('test','live') NOT NULL DEFAULT 'test',
  `status` enum('created','pending','paid','failed') NOT NULL DEFAULT 'created',
  `payu_mihpayid` varchar(80) DEFAULT NULL,
  `payment_link_id` varchar(120) DEFAULT NULL,
  `payment_link_url` varchar(500) DEFAULT NULL,
  `paid_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_notifications`
--

CREATE TABLE `student_notifications` (
  `id` bigint UNSIGNED NOT NULL,
  `enrollment_id` int NOT NULL,
  `title` varchar(160) NOT NULL,
  `message` text NOT NULL,
  `type` enum('fee_due','fee_overdue','general') NOT NULL DEFAULT 'fee_due',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_profile_requests`
--

CREATE TABLE `student_profile_requests` (
  `id` bigint UNSIGNED NOT NULL,
  `enrollment_id` int NOT NULL,
  `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  `previous_data_json` longtext NOT NULL,
  `requested_data_json` longtext NOT NULL,
  `admin_note` varchar(255) DEFAULT NULL,
  `reviewed_by` varchar(80) DEFAULT NULL,
  `reviewed_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `student_pro_profiles`
--

CREATE TABLE `student_pro_profiles` (
  `id` bigint UNSIGNED NOT NULL,
  `enrollment_id` int NOT NULL,
  `upgrade_status` enum('none','requested','approved','rejected') NOT NULL DEFAULT 'none',
  `upgrade_requested_at` datetime(3) DEFAULT NULL,
  `upgrade_approved_at` datetime(3) DEFAULT NULL,
  `upgrade_fee_collected_inr` decimal(10,2) NOT NULL DEFAULT '0.00',
  `upgrade_notes` varchar(255) DEFAULT NULL,
  `pro_tools_status` enum('pending','active') NOT NULL DEFAULT 'pending',
  `pro_tools_notes` varchar(500) DEFAULT NULL,
  `pro_tool_name` varchar(120) DEFAULT NULL,
  `pro_tool_login_url` varchar(255) DEFAULT NULL,
  `pro_tool_username` varchar(190) DEFAULT NULL,
  `pro_tool_secret` varchar(255) DEFAULT NULL,
  `batch_start_date` date DEFAULT NULL,
  `linkedin_url` varchar(255) DEFAULT NULL,
  `ats_resume_status` enum('not_submitted','in_review','approved') NOT NULL DEFAULT 'not_submitted',
  `mentor_feedback` text,
  `milestones_json` longtext,
  `nudge_dismissed_at` datetime(3) DEFAULT NULL,
  `created_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  `updated_at` datetime(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------

--
-- Table structure for table `studio_schedules`
--

CREATE TABLE `studio_schedules` (
  `id` int UNSIGNED NOT NULL,
  `day_title` varchar(80) NOT NULL,
  `badge_text` varchar(40) NOT NULL DEFAULT 'Today',
  `ev1_title` varchar(100) NOT NULL,
  `ev1_time` varchar(60) NOT NULL,
  `ev1_span` varchar(24) NOT NULL DEFAULT '1 / 4',
  `ev2_title` varchar(100) NOT NULL,
  `ev2_time` varchar(60) NOT NULL,
  `ev2_span` varchar(24) NOT NULL DEFAULT '4 / 6',
  `ev3_title` varchar(100) NOT NULL,
  `ev3_time` varchar(60) NOT NULL,
  `ev3_span` varchar(24) NOT NULL DEFAULT '3 / 5',
  `ev4_title` varchar(100) NOT NULL,
  `ev4_time` varchar(60) NOT NULL,
  `ev4_span` varchar(24) NOT NULL DEFAULT '2 / 6',
  `sort_order` int NOT NULL DEFAULT '0',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `studio_schedules`
--

INSERT INTO `studio_schedules` (`id`, `day_title`, `badge_text`, `ev1_title`, `ev1_time`, `ev1_span`, `ev2_title`, `ev2_time`, `ev2_span`, `ev3_title`, `ev3_time`, `ev3_span`, `ev4_title`, `ev4_time`, `ev4_span`, `sort_order`, `updated_at`) VALUES
(1, 'Mon, Batch 2027', 'Today', 'Full Stack Lab', '10:00 AM – 12:30 PM', '1 / 4', 'Mentor Review', '4:00 PM – 5:30 PM', '4 / 6', 'Design Critique', '1:00 PM – 2:30 PM', '3 / 5', 'Live Project Sprint', '11:30 AM – 5:30 PM', '2 / 6', 0, '2026-12-10 07:07:47'),
(2, 'Wed, Build Day', 'Midweek', 'PHP & MySQL CRUD', '10:00 AM – 12:00 PM', '1 / 3', 'Portfolio Audit', '4:30 PM – 6:00 PM', '4 / 6', 'Brand Vector UI', '12:30 PM – 3:00 PM', '2 / 5', 'Excel Formula Clinic', '1:30 PM – 5:00 PM', '3 / 6', 1, '2026-12-07 05:51:41'),
(3, 'Fri, Demo Day', 'Showcase', 'GitHub Ship & Deploy', '10:00 AM – 1:00 PM', '1 / 4', 'Hiring Prep', '4:00 PM – 6:00 PM', '4 / 6', 'MIS Case Evaluation', '1:30 PM – 3:00 PM', '3 / 5', '1-on-1 Live Showcase', '11:00 AM – 5:30 PM', '2 / 6', 2, '2026-12-07 05:51:41');

-- --------------------------------------------------------

--
-- Table structure for table `team_members`
--

CREATE TABLE `team_members` (
  `id` int UNSIGNED NOT NULL,
  `name` varchar(100) NOT NULL,
  `role` varchar(120) NOT NULL,
  `track` varchar(80) NOT NULL DEFAULT 'Mentorship',
  `experience` varchar(50) NOT NULL DEFAULT '3+ Years',
  `summary` text NOT NULL,
  `skills` varchar(255) NOT NULL DEFAULT '',
  `image` varchar(255) NOT NULL,
  `sort_order` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `team_members`
--

INSERT INTO `team_members` (`id`, `name`, `role`, `track`, `experience`, `summary`, `skills`, `image`, `sort_order`, `is_active`, `updated_at`) VALUES
(1, 'Samarth', 'Corporate Trainer', 'Career & Strategy', '10+ Years', 'Guides WeNext training standards, client-grade project benchmarks, and placement interview mentoring.', 'Program Leadership, Software Architecture, Client Strategy, Career Mentoring', 'assets/upload/admin/team-member/Samarth.jpeg', 3, 1, '2026-12-14 12:18:20'),
(2, 'Vivek', 'Sr. Software Developer', 'Backend & Systems', '7+ Years', 'Mentors learners on production backend logic, scalable database design, and real-world code reviews.', 'PHP, MySQL, System Design, REST APIs, Debugging, Cloud Hosting', 'assets/upload/admin/team-member/Vivek.jpeg', 1, 1, '2026-12-14 12:18:20'),
(3, 'Ankur', 'Software Developer', 'Web Development', '3+ Years', 'Leads hands-on full stack coding sessions covering responsive interfaces, backend integration, and Git.', 'JAVA, JavaScript, PHP, MySQL, Git & GitHub, System Design .', 'assets/upload/admin/team-member/Ankur.jpeg', 4, 1, '2026-12-14 12:18:20'),
(5, 'Roshan', 'Sr. Software Developer', 'Software Development, Web Development, ERP', '4+ Years', 'Helps students ship modern web apps faster with structured UI craft, clean JavaScript, and AI tooling.', 'HTML5, CSS3, JavaScript, PHP, Laravel, MySQL, Git & GitHub', 'assets/upload/admin/team-member/roshan.jpeg', 4, 1, '2026-12-14 12:18:20'),
(6, 'Suraj', 'Sr. Software Developer', 'Web Development, ERP, App Development', '4+ Years', 'Develops responsive web applications and cross-platform mobile apps using PHP, Flutter, Dart, Kotlin, and JavaScript, with expertise in MySQL, system design, and DevOps.', 'PHP, JavaScript, MySQL, Flutter, Dart, Kotlin, App Development, System Design, DevOps, CI/CD pipeline', 'assets/upload/admin/team-member/suraj.jpeg', 1, 1, '2026-12-14 12:18:20'),
(7, 'Sneha', 'Graphic Designer', 'Graphic Design,Canva, Adobe', '3+ Years', 'Trains students in visual branding, social campaigns, vector craft, and agency-ready design portfolios.', 'Canva, Adobe, CorelDRAW, Premiere PRO, Filmora, CapCut', 'assets/upload/admin/team-member/Sneha.jpeg', 5, 1, '2026-12-14 12:18:20');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `courses`
--
ALTER TABLE `courses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_courses_slug` (`slug`),
  ADD KEY `idx_courses_category` (`category`);

--
-- Indexes for table `course_fees`
--
ALTER TABLE `course_fees`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_course_fees_plan` (`course_id`,`plan_type`);

--
-- Indexes for table `course_types`
--
ALTER TABLE `course_types`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_course_types_slug` (`slug`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_enrollments_code` (`enrollment_code`),
  ADD KEY `idx_enrollments_course` (`course`),
  ADD KEY `idx_enrollments_fee` (`fee_id`),
  ADD KEY `idx_enrollments_email` (`email`),
  ADD KEY `idx_enrollments_phone` (`phone`),
  ADD KEY `idx_enrollments_status_created` (`status`,`created_at`);

--
-- Indexes for table `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_payments_receipt` (`receipt_no`),
  ADD KEY `idx_payments_enrollment` (`enrollment_id`,`status`,`payment_month`),
  ADD KEY `idx_payments_paid_at` (`paid_at`),
  ADD KEY `idx_payments_txnid` (`txnid`),
  ADD KEY `fk_payments_seat_order` (`seat_order_id`),
  ADD KEY `fk_payments_admin` (`recorded_by_admin_id`);

--
-- Indexes for table `payment_audit_logs`
--
ALTER TABLE `payment_audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_audit_txnid` (`txnid`),
  ADD KEY `idx_audit_order_id` (`order_id`),
  ADD KEY `idx_audit_enrollment` (`enrollment_id`),
  ADD KEY `idx_audit_event` (`event_type`),
  ADD KEY `idx_audit_created` (`created_at`);

--
-- Indexes for table `rate_limits`
--
ALTER TABLE `rate_limits`
  ADD PRIMARY KEY (`rate_key`),
  ADD KEY `idx_rate_limits_window` (`window_start`);

--
-- Indexes for table `schema_migrations`
--
ALTER TABLE `schema_migrations`
  ADD PRIMARY KEY (`version`);

--
-- Indexes for table `seat_orders`
--
ALTER TABLE `seat_orders`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_seat_orders_txnid` (`txnid`),
  ADD KEY `idx_seat_orders_seat_status` (`seat_key`,`status`),
  ADD KEY `idx_seat_orders_expires` (`status`,`expires_at`),
  ADD KEY `idx_seat_orders_mihpayid` (`payu_mihpayid`),
  ADD KEY `idx_seat_orders_enrollment_id` (`enrollment_id`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `student_fee_payments`
--
ALTER TABLE `student_fee_payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_student_fee_txnid` (`txnid`),
  ADD KEY `idx_student_fee_enrollment` (`enrollment_id`,`month_no`,`status`);

--
-- Indexes for table `student_notifications`
--
ALTER TABLE `student_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notif_enrollment` (`enrollment_id`,`is_read`,`id`);

--
-- Indexes for table `student_profile_requests`
--
ALTER TABLE `student_profile_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_prof_req_enrollment` (`enrollment_id`,`status`,`id`);

--
-- Indexes for table `student_pro_profiles`
--
ALTER TABLE `student_pro_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_student_pro_enrollment` (`enrollment_id`),
  ADD KEY `idx_student_pro_upgrade` (`upgrade_status`);

--
-- Indexes for table `studio_schedules`
--
ALTER TABLE `studio_schedules`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `team_members`
--
ALTER TABLE `team_members`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_team_active_sort` (`is_active`,`sort_order`,`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `courses`
--
ALTER TABLE `courses`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `course_fees`
--
ALTER TABLE `course_fees`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT for table `course_types`
--
ALTER TABLE `course_types`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=70;

--
-- AUTO_INCREMENT for table `payments`
--
ALTER TABLE `payments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `payment_audit_logs`
--
ALTER TABLE `payment_audit_logs`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `seat_orders`
--
ALTER TABLE `seat_orders`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9003;

--
-- AUTO_INCREMENT for table `student_fee_payments`
--
ALTER TABLE `student_fee_payments`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_notifications`
--
ALTER TABLE `student_notifications`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_profile_requests`
--
ALTER TABLE `student_profile_requests`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `student_pro_profiles`
--
ALTER TABLE `student_pro_profiles`
  MODIFY `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `studio_schedules`
--
ALTER TABLE `studio_schedules`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `team_members`
--
ALTER TABLE `team_members`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `courses`
--
ALTER TABLE `courses`
  ADD CONSTRAINT `fk_courses_category` FOREIGN KEY (`category`) REFERENCES `course_types` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `course_fees`
--
ALTER TABLE `course_fees`
  ADD CONSTRAINT `fk_course_fees_course` FOREIGN KEY (`course_id`) REFERENCES `courses` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD CONSTRAINT `fk_enrollments_course` FOREIGN KEY (`course`) REFERENCES `courses` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_enrollments_fee` FOREIGN KEY (`fee_id`) REFERENCES `course_fees` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `fk_payments_admin` FOREIGN KEY (`recorded_by_admin_id`) REFERENCES `admins` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_payments_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT,
  ADD CONSTRAINT `fk_payments_seat_order` FOREIGN KEY (`seat_order_id`) REFERENCES `seat_orders` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `payment_audit_logs`
--
ALTER TABLE `payment_audit_logs`
  ADD CONSTRAINT `fk_audit_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_audit_order` FOREIGN KEY (`order_id`) REFERENCES `seat_orders` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `seat_orders`
--
ALTER TABLE `seat_orders`
  ADD CONSTRAINT `fk_seat_orders_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT;

--
-- Constraints for table `student_fee_payments`
--
ALTER TABLE `student_fee_payments`
  ADD CONSTRAINT `fk_student_fee_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_notifications`
--
ALTER TABLE `student_notifications`
  ADD CONSTRAINT `fk_notif_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_profile_requests`
--
ALTER TABLE `student_profile_requests`
  ADD CONSTRAINT `fk_prof_req_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_pro_profiles`
--
ALTER TABLE `student_pro_profiles`
  ADD CONSTRAINT `fk_student_pro_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
