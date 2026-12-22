-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 18, 2026 at 12:06 AM
-- Server version: 8.0.46-37
-- PHP Version: 8.4.29

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `wenextco_codenest`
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
  `category` enum('technical','non-technical','graphics') NOT NULL,
  `duration` varchar(80) NOT NULL DEFAULT '12 Weeks',
  `short_description` varchar(255) NOT NULL DEFAULT '',
  `description` text NOT NULL,
  `syllabus` longtext NOT NULL,
  `featured` tinyint(1) NOT NULL DEFAULT '0',
  `image` varchar(255) DEFAULT NULL,
  `fee_basic` int UNSIGNED NOT NULL DEFAULT '3000',
  `fee_pro` int UNSIGNED NOT NULL DEFAULT '5000',
  `plan_basic` text,
  `plan_pro` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `courses`
--

INSERT INTO `courses` (`id`, `title`, `slug`, `category`, `duration`, `short_description`, `description`, `syllabus`, `featured`, `image`, `fee_basic`, `fee_pro`, `plan_basic`, `plan_pro`, `created_at`, `updated_at`) VALUES
(5, 'Full Stack Web & Software Development', 'full-stack-web-development', 'technical', '3 months', 'Website Development • Backend & Database Projects • GitHub-Based Project Management • Debugging & Problem Solving • AI-Assisted Development', 'Build complete, modern and responsive web applications while learning frontend development, backend programming, databases, software development tools and the practical use of AI in development. This course provides hands-on exposure to the complete development workflow, from designing a website to managing data, debugging applications and using AI-powered tools for smarter development.', 'HTML5 • CSS3 • JavaScript • Bootstrap • Responsive Web Design • PHP • MySQL • Database Management • CRUD Operations • VS Code • Git & GitHub • Version Control • Debugging • Generative AI • Prompt Engineering • AI Tools • AI-Assisted Development', 0, 'assets/image/course-dev.jpg', 3000, 5000, 'Guided full stack training (HTML, CSS, JS, PHP & MySQL)\nSmall starter practice websites & CRUD demos\nComplimentary Communication & Personality Development', 'Production-grade real-world web apps & client deployments\nEnd-to-end System Design: how websites & scalable apps are architected\nFull Prompt Engineering training for AI-assisted coding & debugging\nGitHub portfolio review + Complimentary Communication & Personality Dev', '2026-11-14 09:18:03', '2026-12-07 11:53:35'),
(6, 'Professional Graphic Design & Branding', 'professional-graphics-design-branding', 'graphics', '3 months', 'Develop creative and professional designs for digital platforms, marketing campaigns and business branding while learning industry-standard design tools.', 'Canva • Photoshop • CorelDRAW • Logo Design • Social Media Creatives • Branding & Marketing Designs', 'Canva • Photoshop • CorelDRAW • Logo Design • Social Media Creatives • Branding & Marketing Designs', 0, 'assets/image/course-design.jpg', 3000, 5000, 'Hands-on design training in Canva, Photoshop, Filmora & CorelDRAW (Free Plans)\nEssential posters, social posts & layout fundamentals\nComplimentary Communication & Personality Development', 'Company-provided Pro Tool Access: Canva Pro, Adobe Pro & Filmora Pro\nAI-Generated Voice & AI Video production workflows for reels & ads\nProduction client brand kits, print packaging & Prompt Engineering for visuals\nAgency portfolio case studies + Complimentary Communication & Personality Dev', '2026-11-16 10:06:44', '2026-12-07 11:53:35'),
(7, 'Digital & Computer Proficiency', 'digital-computer-proficiency', 'non-technical', '3 months', 'Build essential computer and office skills required for academic, professional and day-to-day workplace environments.', 'MS Word • MS Excel • PowerPoint • Internet & Email • Digital Documentation • Office Automation • Basic Computer Skills', 'MS Word • MS Excel • PowerPoint • Internet & Email • Digital Documentation • Office Automation • Basic Computer Skills', 0, 'assets/image/course-office.jpg', 3000, 5000, 'Core computer fluency, typing accuracy, MS Word & PowerPoint basics\nStructured data-entry sheets & essential Excel formulas\nComplimentary Communication & Personality Development', 'Real-world corporate MIS Dashboards, automated GST & payroll workbooks\nAdvanced Excel (XLOOKUP, VLOOKUP, Pivot Tables) & broken formula auditing\nPrompt Engineering for AI-powered office automation, reports & mailers\nWorkplace simulation tests + Complimentary Communication & Personality Dev', '2026-11-16 10:07:42', '2026-12-07 11:53:35'),
(9, 'App Development', 'app-development', 'technical', '3 months', 'Design & build responsive mobile applications with real UI screens, REST APIs & live publishing — with complimentary Communication & Personality Dev.', 'Build real cross-platform and mobile applications from UI screen design and multi-screen navigation to backend REST APIs, database integration, device debugging, and deployment readiness. Includes complimentary Communication & Personality Development module.', 'Mobile UI Design • Cross-Platform Screens • Navigation & State • REST APIs • Database Auth • Device Testing • App Launch • Communication & Personality Development', 0, 'assets/upload/admin/courses/course-app.jpg', 3000, 5000, 'Core mobile UI layouts, navigation & screen state training\nSmall demo mobile apps & guided UI practice builds\nComplimentary Communication & Personality Development', 'Production-grade real-world mobile apps with REST APIs & auth\nMobile System Design: how scalable apps & backends connect end-to-end\nFull Prompt Engineering training for rapid app architecture & testing\nStore-ready APK showcase + Complimentary Communication & Personality Dev', '2026-12-07 11:03:11', '2026-12-14 12:18:20');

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
  `course` varchar(100) NOT NULL,
  `plan_tier` varchar(60) DEFAULT NULL,
  `resume_path` varchar(255) DEFAULT NULL,
  `current_status` varchar(100) DEFAULT NULL,
  `Current_location` varchar(50) DEFAULT NULL,
  `Completion_year` text,
  `consent` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `enrollment_code` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

--
-- Dumping data for table `enrollments`
--

INSERT INTO `enrollments` (`id`, `full_name`, `phone`, `email`, `Qualification`, `college`, `course`, `plan_tier`, `resume_path`, `current_status`, `Current_location`, `Completion_year`, `consent`, `created_at`, `enrollment_code`) VALUES
(65, 'Anupam Singh', '8765782107', 'anupam03122003@gmail.com', 'BCA', 'LU', 'Full Stack Web & Software Development (MERN Stack)', '₹5,000 · Pro Production + LinkedIn & Resume', 'assets/upload/student/mern/5000/anupam-singh_lu_WKT-2026-0001.pdf', 'Graduate', 'Lucknow India', '2026', 1, '2026-12-14 12:19:29', 'WKT-2026-0001'),
(66, 'Shaurya Tripathi', '7275533175', 'shauryatripaathi78@gmail.com', 'B.TECH', 'lu', 'Full Stack Web & Software Development (MERN Stack)', '₹5,000 · Pro Production + LinkedIn & Resume', NULL, 'Student', 'LUCKNOW', '2027', 1, '2026-12-14 12:25:39', 'WKT-2026-0002'),
(67, 'Ashra Sayeed', '9236835490', 'ashrasayeed6@gmail.com', 'BCA', 'National P. G College Lucknow', 'App Development', '₹3,000 · Foundation & Small Projects', 'assets/upload/student/app-development/3000/ashra-sayeed_national-p-g-college-lucknow_WKT-2026-0003.docx', 'Student', 'Hari nagar, balaganj, lucknow', '2027', 1, '2026-12-15 06:36:10', 'WKT-2026-0003'),
(68, 'Vansh', '7275471075', 'yadav7275471075@gmail.com', 'Other', 'Bansal Institute of Engineering and Technology', 'Full Stack Web & Software Development (MERN Stack)', 'Need counseling on plan', NULL, 'Student', 'Lucknow', '2028', 1, '2026-12-15 07:19:40', 'WKT-2026-0004'),
(69, 'Mahima Verma', '8528289573', 'mahimaverma558@gmail.com', 'B.TECH', 'T.S. Mishra University', 'Full Stack Web & Software Development (PHP & MySQL)', '₹5,000 · Pro Production + LinkedIn & Resume', 'assets/upload/student/php/5000/mahima-verma_t-s-mishra-university_WKT-2026-0005.docx', 'Student', 'Lucknow', '2028', 1, '2026-12-16 13:35:01', 'WKT-2026-0005');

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
  ADD UNIQUE KEY `uq_courses_slug` (`slug`);

--
-- Indexes for table `enrollments`
--
ALTER TABLE `enrollments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_enrollments_code` (`enrollment_code`);

--
-- Indexes for table `site_settings`
--
ALTER TABLE `site_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indexes for table `studio_schedules`
--
ALTER TABLE `studio_schedules`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `team_members`
--
ALTER TABLE `team_members`
  ADD PRIMARY KEY (`id`);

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
-- AUTO_INCREMENT for table `enrollments`
--
ALTER TABLE `enrollments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=70;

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
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
