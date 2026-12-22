<?php
/**
 * Shared course catalog queries, syllabus parsing, and Basic-to-Advanced curriculum data.
 */

function resolveCourseImagePath(?string $rawImage, string $category): string
{
    $img = trim((string) ($rawImage ?? ''));
    if ($img !== '') {
        return $img;
    }
    $fallbacks = [
        'technical'     => 'assets/image/course-dev.jpg',
        'graphics'      => 'assets/image/course-design.jpg',
        'non-technical' => 'assets/image/course-office.jpg',
    ];
    return $fallbacks[$category] ?? $fallbacks['technical'];
}

/**
 * Load lightweight course categories and titles for backup templates and enrollment select.
 */
function loadHomeCourseCategories(mysqli $conn, array $categories): array
{
    if (function_exists('ensureCoursesImageSchema')) {
        ensureCoursesImageSchema($conn);
    }

    $data = [];
    foreach ($categories as $key => $meta) {
        $data[$key] = $meta + ['courses' => []];
    }

    $result = $conn->query(
        "SELECT c.id, c.title, ct.slug AS category, c.short_description, c.description, c.duration, c.image, c.featured
         FROM courses c
         INNER JOIN course_types ct ON ct.id = c.category
         WHERE c.deleted_at IS NULL AND c.is_active = 1
         ORDER BY ct.sort_order ASC, c.featured DESC, c.id ASC"
    );
    if (!$result) {
        return $data;
    }

    $firstKey = array_key_first($data);
    while ($row = $result->fetch_assoc()) {
        $cat = $row['category'] ?? $firstKey;
        if (!isset($data[$cat])) {
            $cat = $firstKey;
        }
        $title = trim((string) ($row['title'] ?? ''));
        if ($title !== '') {
            $data[$cat]['courses'][] = [
                'id'    => (int) ($row['id'] ?? 0),
                'title' => $title,
                'image' => resolveCourseImagePath($row['image'] ?? '', (string) $cat),
            ];
        }
    }

    return $data;
}

function parsePlanBullets(?string $raw, string $slug, string $tier, string $category): array
{
    $text = trim((string) ($raw ?? ''));
    if ($text === '' && function_exists('getDefaultCourseTierPresets')) {
        $presets = getDefaultCourseTierPresets();
        if (isset($presets[$slug][$tier === 'pro' ? 'plan_pro' : 'plan_basic'])) {
            $text = $presets[$slug][$tier === 'pro' ? 'plan_pro' : 'plan_basic'];
        } else {
            $catMap = [
                'technical'     => 'full-stack-web-development',
                'graphics'      => 'professional-graphics-design-branding',
                'non-technical' => 'digital-computer-proficiency',
            ];
            $fallbackSlug = $catMap[$category] ?? 'full-stack-web-development';
            $text = $presets[$fallbackSlug][$tier === 'pro' ? 'plan_pro' : 'plan_basic'] ?? '';
        }
    }
    $lines = preg_split('/\r?\n/', $text);
    $out = [];
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $clean = trim($line, " \t\n\r\0\x0B•-*");
            if ($clean !== '') {
                $out[] = $clean;
            }
        }
    }
    return $out;
}

function getCourseGalleryImages(string $mainImage, string $category, string $courseTitle = ''): array
{
    $titleLower = strtolower($courseTitle);

    if ($category === 'graphics') {
        $gallery = [
            ['src' => $mainImage ?: 'assets/image/course-design.jpg', 'caption' => 'Brand Identity, Photoshop & CorelDRAW Craft'],
            ['src' => 'assets/upload/admin/courses/studio-video-edit.jpg', 'caption' => 'Pro Studio · Adobe Pro, Filmora Pro & AI Media'],
            ['src' => 'assets/upload/admin/courses/studio-communication.jpg', 'caption' => 'Client Presentation & Portfolio Critiques'],
        ];
    } elseif ($category === 'non-technical') {
        $gallery = [
            ['src' => $mainImage ?: 'assets/image/course-office.jpg', 'caption' => 'Corporate Office Suites & Data Operator Mastery'],
            ['src' => 'assets/image/track-office-analytics.jpg', 'caption' => 'Pro Track · Automated MIS Dashboards & XLOOKUP'],
            ['src' => 'assets/upload/admin/courses/studio-communication.jpg', 'caption' => 'Workplace Communication & Interview Readiness'],
        ];
    } elseif (strpos($titleLower, 'app') !== false) {
        $gallery = [
            ['src' => $mainImage ?: 'assets/upload/admin/courses/course-app.jpg', 'caption' => 'Mobile App UI & Cross-Platform Screens'],
            ['src' => 'assets/upload/admin/courses/studio-ui-design.jpg', 'caption' => 'Live API Integration & Device Testing'],
            ['src' => 'assets/upload/admin/courses/course-prompt.jpg', 'caption' => 'Pro Track · App Architecture & Prompt Engineering'],
        ];
    } else {
        $gallery = [
            ['src' => 'assets/upload/admin/courses/studio-team-collab.jpg', 'caption' => 'Production Web Builds & Team Code Reviews'],
            ['src' => 'assets/upload/admin/courses/studio-code-ide.jpg', 'caption' => 'Clean Architecture · HTML5, JS, PHP & MySQL'],
            ['src' => 'assets/upload/admin/courses/course-prompt.jpg', 'caption' => 'Pro Track · System Design & Prompt Engineering'],
        ];
    }

    return $gallery;
}

/**
 * Load all active courses individually from the database for dynamic card rendering on index.php.
 */
function loadHomeCourses(mysqli $conn, array $categories): array
{
    if (function_exists('ensureCoursesImageSchema')) {
        ensureCoursesImageSchema($conn);
    }

    $result = $conn->query(
        "SELECT c.id, c.title, c.slug, ct.slug AS category, c.category AS category_id,
                c.duration, c.short_description, c.description, c.syllabus, c.featured, c.image,
                cfb.id AS fee_basic_id, cfb.fee_inr AS fee_basic, cfb.plan_details AS plan_basic,
                cfp.id AS fee_pro_id,   cfp.fee_inr AS fee_pro,   cfp.plan_details AS plan_pro
         FROM courses c
         INNER JOIN course_types ct ON ct.id = c.category
         LEFT JOIN course_fees cfb ON cfb.course_id = c.id AND cfb.plan_type = 'basic' AND cfb.is_active = 1
         LEFT JOIN course_fees cfp ON cfp.course_id = c.id AND cfp.plan_type = 'pro'   AND cfp.is_active = 1
         WHERE c.deleted_at IS NULL AND c.is_active = 1
         ORDER BY ct.sort_order ASC, c.featured DESC, c.id ASC"
    );

    if (!$result || $result->num_rows === 0) {
        $fallback = [];
        foreach (getFallbackCourseCategories() as $catKey => $catData) {
            foreach ($catData['courses'] as $idx => $c) {
                $fallback[] = [
                    'id'                => $idx + 1,
                    'title'             => $c['title'],
                    'slug'              => $c['slug'] ?? '',
                    'category'          => $catKey,
                    'category_label'    => $categories[$catKey]['label'] ?? ucfirst($catKey),
                    'duration'          => $c['duration'] ?? '3 months',
                    'short_description' => $c['description'] ?? '',
                    'description'       => $c['description'] ?? '',
                    'image'             => resolveCourseImagePath('', $catKey),
                    'featured'          => 0,
                    'skills'            => $c['skills'] ?? [],
                    'fee_basic'         => 3000,
                    'fee_pro'           => 5000,
                    'plan_basic_list'   => parsePlanBullets('', '', 'basic', $catKey),
                    'plan_pro_list'     => parsePlanBullets('', '', 'pro', $catKey),
                ];
            }
        }
        return $fallback;
    }

    $courses = [];
    while ($row = $result->fetch_assoc()) {
        $cat  = trim((string) ($row['category'] ?? 'technical'));
        $slug = trim((string) ($row['slug'] ?? ''));
        $catMeta = $categories[$cat] ?? ['label' => ucfirst($cat)];
        $shortDesc = trim((string) ($row['short_description'] ?? ''));
        $longDesc  = trim((string) ($row['description'] ?? ''));
        if ($shortDesc === '' && $longDesc !== '') {
            $shortDesc = mb_strlen($longDesc) > 155 ? rtrim(mb_substr($longDesc, 0, 152)) . '...' : $longDesc;
        }
        $syllabus = trim((string) ($row['syllabus'] ?? ''));
        $skills = parseSkillTokens($syllabus);
        if ($skills === [] && $shortDesc !== '') {
            $skills = parseSkillTokens($shortDesc);
        }

        $courses[] = [
            'id'                => (int) ($row['id'] ?? 0),
            'title'             => trim((string) ($row['title'] ?? '')),
            'slug'              => $slug,
            'category'          => $cat,
            'category_label'    => (string) ($catMeta['label'] ?? ucfirst($cat)),
            'duration'          => trim((string) ($row['duration'] ?? '')) ?: '3 months',
            'short_description' => $shortDesc,
            'description'       => $longDesc,
            'image'             => resolveCourseImagePath($row['image'] ?? '', $cat),
            'featured'          => (int) ($row['featured'] ?? 0),
            'skills'            => array_slice($skills, 0, 4),
            'fee_basic'         => (int) ($row['fee_basic'] ?? 3000) ?: 3000,
            'fee_pro'           => (int) ($row['fee_pro'] ?? 5000) ?: 5000,
            'plan_basic_list'   => parsePlanBullets($row['plan_basic'] ?? '', $slug, 'basic', $cat),
            'plan_pro_list'     => parsePlanBullets($row['plan_pro'] ?? '', $slug, 'pro', $cat),
        ];
    }

    return $courses;
}

/**
 * Parse a JSON-encoded week-by-week syllabus into normalized phase/week arrays.
 */
function normalizeCourseWeeks($rawSyllabus): array
{
    if (!is_string($rawSyllabus) || trim($rawSyllabus) === '') {
        return [];
    }

    $decoded = json_decode($rawSyllabus, true);
    if (!is_array($decoded)) {
        return [];
    }

    $weeks = [];
    foreach ($decoded as $index => $week) {
        if (!is_array($week)) {
            continue;
        }

        $topics = $week['topics'] ?? [];
        if (!is_array($topics)) {
            $topics = [];
        }

        $weeks[] = [
            'label'  => (string) ($week['label'] ?? 'Module ' . ($index + 1)),
            'level'  => (string) ($week['level'] ?? ''),
            'topics' => array_values(array_map('strval', $topics)),
            'task'   => (string) ($week['task'] ?? ''),
        ];
    }

    return $weeks;
}

/**
 * Extract readable skill tags from bullet-separated DB syllabus text.
 */
function parseSkillTokens(string $rawSyllabus): array
{
    if (trim($rawSyllabus) === '' || substr(trim($rawSyllabus), 0, 1) === '[') {
        return [];
    }
    $parts = preg_split('/\s*(?:\x{2022}|,|;|\r?\n|\|)\s*/u', $rawSyllabus);
    if (!is_array($parts)) {
        return [];
    }
    $clean = [];
    foreach ($parts as $part) {
        $item = trim($part);
        if ($item !== '' && mb_strlen($item) <= 46) {
            $clean[] = $item;
        }
    }
    return array_values(array_unique($clean));
}

function getProTrackModule(string $category, string $courseTitle = ''): array
{
    $titleLower = strtolower($courseTitle);
    if ($category === 'graphics') {
        return [
            'label'  => 'Pro Production · Canva Pro, Adobe Pro, Filmora Pro & AI Media',
            'level'  => 'Pro Track',
            'topics' => [
                'Full company-provided Pro access: Canva Pro, Adobe Pro & Filmora Pro',
                'AI-generated voiceovers, AI video reels & motion commercial ad workflows',
                'Prompt Engineering + LinkedIn optimization & ATS creative resume building',
            ],
            'task'   => 'Ship a commercial Brand + AI Video campaign alongside your LinkedIn & Resume profile',
        ];
    }
    if ($category === 'non-technical') {
        return [
            'label'  => 'Pro Production · MIS Automation, Prompt Engineering & Career Kit',
            'level'  => 'Pro Track',
            'topics' => [
                'Production-grade automated GST invoicing, payroll trackers & KPI MIS Dashboards',
                'Fixing #REF!, #VALUE! & #N/A workbook errors with XLOOKUP & Pivot Tables',
                'Prompt Engineering + LinkedIn optimization & corporate ATS Resume building',
            ],
            'task'   => 'Deliver an automated MIS Dashboard, AI report suite & recruiter-ready LinkedIn/Resume',
        ];
    }
    if ($titleLower !== '' && strpos($titleLower, 'app') !== false) {
        return [
            'label'  => 'Pro Production · Real Apps, System Design, Prompt Eng & Career Kit',
            'level'  => 'Pro Track',
            'topics' => [
                'Mobile System Design: how scalable apps, auth & REST APIs architect end-to-end',
                'Building production-grade real-world mobile apps ready for live deployment',
                'Prompt Engineering workflows + LinkedIn optimization & ATS Tech Resume building',
            ],
            'task'   => 'Architect & ship a production mobile app plus recruiter-ready LinkedIn & Resume',
        ];
    }
    return [
        'label'  => 'Pro Production · Real Projects, System Design, Prompt Eng & Career Kit',
        'level'  => 'Pro Track',
        'topics' => [
            'System Design mastery: how production websites & scalable apps are architected end-to-end',
            'Shipping real-world production full-stack projects with authentication, CRUD & security',
            'Prompt Engineering + LinkedIn optimization & ATS Tech Resume building guidance',
        ],
        'task'   => 'Architect & deploy a production web app plus recruiter-ready LinkedIn & Resume',
    ];
}

/**
 * Shared complimentary Communication & Personality Development bonus module included with every course.
 */
function getComplimentarySoftSkillsModule(): array
{
    return [
        'label'  => 'Complimentary Bonus · Communication & Personality Development',
        'level'  => 'Complimentary',
        'topics' => [
            'Present ideas clearly and persuasively in meetings and client pitches',
            'Build confidence in workplace conversations through active listening and effective body language',
            'Give constructive feedback and handle differences of opinion professionally',
        ],
        'task'   => 'Included free with every course: Deliver a live portfolio pitch & complete mock HR interview',
    ];
}

/**
 * Structured Basic -> Intermediate -> Advanced -> Real Work curriculum blueprints by track/course.
 */
function getStructuredCurriculumByCategory(string $category, string $courseTitle = ''): array
{
    $titleLower = strtolower($courseTitle);

    if ($titleLower !== '' && strpos($titleLower, 'prompt') !== false) {
        $phases = [
            [
                'label'  => 'Phase 01 · Weeks 1–3: AI & Prompt Foundations',
                'level'  => 'Basic',
                'topics' => [
                    'How Large Language Models (ChatGPT, Claude, Gemini) reason & tokenize context',
                    'Role, Context, Constraints & Output Format framing for accurate responses',
                    'Zero-shot, One-shot & Few-shot prompting patterns for everyday workflows',
                ],
                'task'   => 'Build a reusable 25-prompt Productivity Playbook for research, writing & analysis',
            ],
            [
                'label'  => 'Phase 02 · Weeks 4–6: Structured Outputs & Reasoning',
                'level'  => 'Intermediate',
                'topics' => [
                    'Chain-of-Thought, Tree-of-Thought & step-by-step verification prompts',
                    'Extracting clean JSON schemas, SQL queries & spreadsheet automations',
                    'Prompt evaluation, hallucination reduction & tone/brand voice locking',
                ],
                'task'   => 'Create an automated Content & Structured Data Extraction prompt suite',
            ],
            [
                'label'  => 'Phase 03 · Weeks 7–9: AI Agents, APIs & Coding Copilots',
                'level'  => 'Advanced',
                'topics' => [
                    'Designing custom GPTs, Gemini Gems & system instruction architectures',
                    'RAG fundamentals, document Q&A workflows & API prompt chaining',
                    'AI-assisted software building, debugging & rapid UI prototyping',
                ],
                'task'   => 'Build an AI Customer Support & Knowledge Assistant tailored to a business brief',
            ],
            [
                'label'  => 'Phase 04 · Weeks 10–12: Client Automation & Portfolio',
                'level'  => 'Real Work',
                'topics' => [
                    'Integrating AI workflows into web apps, marketing pipelines & office MIS',
                    'Cost/latency optimization, prompt safety & ethical AI usage guidelines',
                    'Publishing Prompt Engineering case studies & freelancing pitch prep',
                ],
                'task'   => 'Ship an end-to-end AI Workflow Case Study & present it in mentor demo day',
            ],
        ];
        $phases[] = getProTrackModule($category, $courseTitle);
        $phases[] = getComplimentarySoftSkillsModule();
        return $phases;
    }

    if ($titleLower !== '' && strpos($titleLower, 'app') !== false) {
        $phases = [
            [
                'label'  => 'Phase 01 · Weeks 1–3: Mobile UI & App Foundations',
                'level'  => 'Basic',
                'topics' => [
                    'Mobile screen architecture, touch ergonomics, safe areas & component trees',
                    'Building cross-platform layouts, typography & reusable UI cards',
                    'Git version control, emulator setup & mobile debugging basics',
                ],
                'task'   => 'Design & build a multi-screen Onboarding & Student Profile mobile app UI',
            ],
            [
                'label'  => 'Phase 02 · Weeks 4–6: Navigation & Interactive State',
                'level'  => 'Intermediate',
                'topics' => [
                    'Stack, tab & drawer navigation patterns across iOS and Android flows',
                    'Managing forms, input validation, search/filter lists & local storage',
                    'Smooth micro-interactions, loading states & responsive screen adaptation',
                ],
                'task'   => 'Build an interactive Task & Batch Tracker app with persistent local state',
            ],
            [
                'label'  => 'Phase 03 · Weeks 7–9: Backend APIs & Authentication',
                'level'  => 'Advanced',
                'topics' => [
                    'Connecting mobile apps to PHP/REST JSON APIs & MySQL databases',
                    'User login flows, secure tokens, image uploads & real-time updates',
                    'Offline error handling, performance profiling & device testing',
                ],
                'task'   => 'Create a full-stack Mobile Commerce or Course Companion app backed by live API',
            ],
            [
                'label'  => 'Phase 04 · Weeks 10–12: Release Polish & Portfolio Ship',
                'level'  => 'Real Work',
                'topics' => [
                    'App icons, splash screens, APK/build packaging & release checklists',
                    'Debugging edge cases on physical devices & optimizing app startup speed',
                    'Portfolio demo video recording, Play Store readiness & interview prep',
                ],
                'task'   => 'Ship a production-ready APK / cross-platform capstone app with live demo',
            ],
        ];
        $phases[] = getProTrackModule($category, $courseTitle);
        $phases[] = getComplimentarySoftSkillsModule();
        return $phases;
    }

    $blueprints = [
        'technical' => [
            [
                'label'  => 'Phase 01 · Weeks 1–3: Web Foundations',
                'level'  => 'Basic',
                'topics' => [
                    'HTML5 semantic structure, accessible forms & modern page anatomy',
                    'CSS3 Flexbox, Grid, responsive breakpoints & Bootstrap layouts',
                    'VS Code workflow, browser DevTools & pixel-accurate UI implementation',
                ],
                'task'   => 'Build & style a responsive multi-section business landing page from scratch',
            ],
            [
                'label'  => 'Phase 02 · Weeks 4–6: Interactive UI & PHP Core',
                'level'  => 'Intermediate',
                'topics' => [
                    'JavaScript ES6+, DOM events, interactive tabs, modals & client validation',
                    'PHP fundamentals: form handling, sessions, sanitization & modular includes',
                    'AJAX JSON requests for seamless zero-reload user experiences',
                ],
                'task'   => 'Create an interactive registration flow generating instant digital Student IDs',
            ],
            [
                'label'  => 'Phase 03 · Weeks 7–9: Databases, Git & Debugging',
                'level'  => 'Advanced',
                'topics' => [
                    'MySQL schema modeling, prepared statements & full CRUD admin operations',
                    'Search, multi-column filtering, CSRF protection & error debugging',
                    'Git & GitHub branching, commits, pull requests & code reviews',
                ],
                'task'   => 'Build a complete Admin Portal with live database CRUD & filtered reporting',
            ],
            [
                'label'  => 'Phase 04 · Weeks 10–12: AI Workflows & Live Ship',
                'level'  => 'Real Work',
                'topics' => [
                    'Generative AI & prompt engineering for faster code & test generation',
                    'Performance optimization, deployment checklist & live bug-bashing',
                    'GitHub portfolio curation, architecture docs & technical mock interviews',
                ],
                'task'   => 'Deploy 4 production-grade apps to GitHub & present in mentor demo day',
            ],
        ],
        'graphics' => [
            [
                'label'  => 'Phase 01 · Weeks 1–3: Design Grammar & Canva',
                'level'  => 'Basic',
                'topics' => [
                    'Visual hierarchy, contrast, grid alignment & whitespace discipline',
                    'Color harmony systems (60/30/10 rule) & expressive typography pairing',
                    'Canva Pro reusable templates for fast social & digital marketing assets',
                ],
                'task'   => 'Produce a cohesive 6-post social media launch campaign for a startup brief',
            ],
            [
                'label'  => 'Phase 02 · Weeks 4–6: Photoshop & Vector Craft',
                'level'  => 'Intermediate',
                'topics' => [
                    'Adobe Photoshop masking, layer styles, color grading & product retouching',
                    'CorelDRAW Bezier curve mastery, pen tool precision & geometric icons',
                    'Realistic device, packaging & billboard mockup presentation',
                ],
                'task'   => 'Design 3 custom vector brand marks & photorealistic product mockups',
            ],
            [
                'label'  => 'Phase 03 · Weeks 7–9: Brand Systems & Print Specs',
                'level'  => 'Advanced',
                'topics' => [
                    'Complete Brand Identity systems: logos, typography scales & color tokens',
                    'Multi-page brochures, flyers & packaging with CMYK, 300 DPI & bleed rules',
                    'Conversion-focused ad creatives, thumbnails & digital campaign banners',
                ],
                'task'   => 'Deliver a full print-ready Brand Kit (business cards, brochure & banner)',
            ],
            [
                'label'  => 'Phase 04 · Weeks 10–12: Agency Briefs & Portfolio',
                'level'  => 'Real Work',
                'topics' => [
                    'Interpreting real client briefs, handling revisions & print-house handoff',
                    'Building interactive Behance/portfolio case studies explaining design rationale',
                    'Freelance pricing, client communication & creative interview prep',
                ],
                'task'   => 'Ship a client-grade Branding Case Study & pass live design critique',
            ],
        ],
        'non-technical' => [
            [
                'label'  => 'Phase 01 · Weeks 1–3: Workplace & Docs Mastery',
                'level'  => 'Basic',
                'topics' => [
                    'Windows fluency, fast keyboard shortcuts, file management & typing accuracy',
                    'Corporate email etiquette, Google Workspace / cloud sharing & PDF tools',
                    'MS Word professional formatting, styles, tables & official business letters',
                ],
                'task'   => 'Structure a shared company drive & automate a batch Mail-Merge letter pack',
            ],
            [
                'label'  => 'Phase 02 · Weeks 4–6: Excel Core & Clean Data Entry',
                'level'  => 'Intermediate',
                'topics' => [
                    'Structured Excel formatting, custom number/currency rules & print setup',
                    'Essential formulas: SUM, COUNTIF, AVERAGEIF, TEXT, TRIM & date math',
                    'PowerPoint visual storytelling, smart charts & executive deck design',
                ],
                'task'   => 'Prepare a monthly sales & attendance workbook with a 6-slide summary deck',
            ],
            [
                'label'  => 'Phase 03 · Weeks 7–9: Advanced Excel & Bug Fixing',
                'level'  => 'Advanced',
                'topics' => [
                    'Lookup mastery: VLOOKUP, XLOOKUP, INDEX-MATCH across linked sheets',
                    'Auditing & fixing #REF!, #VALUE!, #N/A, broken ranges & duplicate rows',
                    'Pivot Tables, Slicers, Conditional Formatting & Data Validation guardrails',
                ],
                'task'   => 'Debug a broken 500-row MIS workbook and achieve 0 formula errors',
            ],
            [
                'label'  => 'Phase 04 · Weeks 10–12: Office Automation & MIS',
                'level'  => 'Real Work',
                'topics' => [
                    'Automated GST invoice sheets, payroll trackers & KPI dashboards',
                    'AI productivity assistants for drafting reports, summaries & spreadsheets',
                    'Timed workplace simulation tests & data-operator/MIS interview readiness',
                ],
                'task'   => 'Build an automated Office MIS Dashboard & pass a timed Excel audit test',
            ],
        ],
    ];

    $phases = $blueprints[$category] ?? $blueprints['technical'];
    $phases[] = getProTrackModule($category, $courseTitle);
    $phases[] = getComplimentarySoftSkillsModule();
    return $phases;
}

/**
 * Stack choices (PHP & MySQL vs MERN Stack) for Full Stack Web & Software Development.
 */
function getWebStackVariants(): array
{
    $softSkills = getComplimentarySoftSkillsModule();

    $phpWeeks = [
        [
            'label'  => 'Phase 01 · Weeks 1–3: Web Foundations',
            'level'  => 'Basic',
            'topics' => [
                'HTML5 semantic structure, accessible forms & modern page anatomy',
                'CSS3 Flexbox, Grid, responsive breakpoints & Bootstrap layouts',
                'VS Code workflow, browser DevTools & pixel-accurate UI implementation',
            ],
            'task'   => 'Build & style a responsive multi-section business landing page from scratch',
        ],
        [
            'label'  => 'Phase 02 · Weeks 4–6: Interactive UI & PHP Core',
            'level'  => 'Intermediate',
            'topics' => [
                'JavaScript ES6+, DOM events, interactive tabs, modals & client validation',
                'PHP fundamentals: form handling, sessions, sanitization & modular includes',
                'AJAX JSON requests for seamless zero-reload user experiences',
            ],
            'task'   => 'Create an interactive registration flow generating instant digital Student IDs',
        ],
        [
            'label'  => 'Phase 03 · Weeks 7–9: MySQL Databases, Git & Debugging',
            'level'  => 'Advanced',
            'topics' => [
                'MySQL schema modeling, prepared statements & full CRUD admin operations',
                'Search, multi-column filtering, CSRF protection & error debugging',
                'Git & GitHub branching, commits, pull requests & code reviews',
            ],
            'task'   => 'Build a complete Admin Portal with live MySQL CRUD & filtered reporting',
        ],
        [
            'label'  => 'Phase 04 · Weeks 10–12: AI Workflows & Live Ship',
            'level'  => 'Real Work',
            'topics' => [
                'Generative AI & prompt engineering for faster PHP code & test generation',
                'Performance optimization, deployment checklist & live bug-bashing',
                'GitHub portfolio curation, architecture docs & technical mock interviews',
            ],
            'task'   => 'Deploy 4 production-grade PHP/MySQL apps to GitHub & present in demo day',
        ],
        [
            'label'  => 'Pro Production · Real PHP Apps, System Design, Prompt Eng & Career Kit',
            'level'  => 'Pro Track',
            'topics' => [
                'System Design mastery: how production PHP/MySQL apps & APIs scale end-to-end',
                'Shipping real-world production full-stack projects with authentication, CRUD & security',
                'Prompt Engineering + LinkedIn optimization & ATS Tech Resume building guidance',
            ],
            'task'   => 'Architect & deploy a production PHP/MySQL web app plus LinkedIn & ATS Resume',
        ],
        $softSkills,
    ];

    $mernWeeks = [
        [
            'label'  => 'Phase 01 · Weeks 1–3: Modern Web & JS ES6+ Foundations',
            'level'  => 'Basic',
            'topics' => [
                'HTML5 semantic structure, CSS3 Flexbox/Grid & responsive Tailwind/Bootstrap UI',
                'JavaScript ES6+, promises, async/await, Fetch API & modular clean code',
                'VS Code workflow, browser DevTools & Git/GitHub version control basics',
            ],
            'task'   => 'Build & deploy a responsive interactive multi-section landing page from scratch',
        ],
        [
            'label'  => 'Phase 02 · Weeks 4–6: React.js Frontend & Component State',
            'level'  => 'Intermediate',
            'topics' => [
                'React.js components, JSX, props, hooks (useState, useEffect) & React Router',
                'Reusable UI architecture, client-side validation & live REST API consumption',
                'Managing dynamic state, search filters & zero-reload SPA user flows',
            ],
            'task'   => 'Create a multi-view interactive React Student Dashboard & registration flow',
        ],
        [
            'label'  => 'Phase 03 · Weeks 7–9: Node.js, Express & MongoDB',
            'level'  => 'Advanced',
            'topics' => [
                'Node.js & Express.js REST API architecture, middleware & clean route controllers',
                'MongoDB & Mongoose schema modeling, queries & full backend CRUD operations',
                'JWT authentication, bcrypt password hashing, CORS & GitHub PR reviews',
            ],
            'task'   => 'Build a complete full-stack Admin Portal with JWT auth & live MongoDB CRUD',
        ],
        [
            'label'  => 'Phase 04 · Weeks 10–12: AI Workflows & Live Cloud Ship',
            'level'  => 'Real Work',
            'topics' => [
                'Generative AI & prompt engineering for faster React/Node code & debugging',
                'Environment config, API security hardening & live cloud deployment workflows',
                'GitHub portfolio curation, architecture docs & technical mock interviews',
            ],
            'task'   => 'Deploy 4 production-grade MERN apps to GitHub/cloud & present in demo day',
        ],
        [
            'label'  => 'Pro Production · Real MERN Apps, System Design, Prompt Eng & Career Kit',
            'level'  => 'Pro Track',
            'topics' => [
                'System Design mastery: scalable React frontends, Node/Express APIs & MongoDB schemas',
                'Shipping real-world production MERN projects with JWT auth, role access & cloud deploy',
                'Prompt Engineering + LinkedIn optimization & ATS Tech Resume building guidance',
            ],
            'task'   => 'Architect & deploy a production MERN web app plus LinkedIn & ATS Resume',
        ],
        $softSkills,
    ];

    return [
        'php' => [
            'key'             => 'php',
            'label'           => 'PHP & MySQL',
            'badge'           => 'Apache · PHP · MySQL',
            'summary'         => 'Classic full stack track: master HTML5, CSS3, JavaScript, PHP & MySQL with server-side CRUD portals and production deployments.',
            'skills'          => ['HTML5', 'CSS3', 'JavaScript', 'Bootstrap', 'PHP', 'MySQL', 'Git & GitHub', 'Generative AI'],
            'plan_basic_list' => [
                'Guided full stack training (HTML, CSS, JS, PHP & MySQL)',
                'Small starter practice websites & CRUD demos',
                'Complimentary Communication & Personality Development',
            ],
            'plan_pro_list'   => [
                'Production-grade real-world PHP/MySQL web apps & client deployments',
                'End-to-end System Design: how websites & scalable apps are architected',
                'Full Prompt Engineering training for AI-assisted coding & debugging',
                'LinkedIn Profile optimization & ATS Resume Building guidance',
                'Complimentary Communication & Personality Development',
            ],
            'weeks'           => $phpWeeks,
        ],
        'mern' => [
            'key'             => 'mern',
            'label'           => 'MERN Stack',
            'badge'           => 'MongoDB · Express · React · Node',
            'summary'         => 'Modern JavaScript full stack track: master React.js, Node.js, Express.js & MongoDB with REST APIs, JWT auth and cloud deployments.',
            'skills'          => ['HTML5 & CSS3', 'JavaScript ES6+', 'React.js', 'Node.js', 'Express.js', 'MongoDB', 'Git & GitHub', 'Generative AI'],
            'plan_basic_list' => [
                'Guided MERN training (HTML, CSS, JS, React, Node, Express & MongoDB)',
                'Small starter React UIs, REST APIs & CRUD demos',
                'Complimentary Communication & Personality Development',
            ],
            'plan_pro_list'   => [
                'Production-grade real-world MERN web apps with JWT auth & cloud deployments',
                'End-to-end System Design: scalable React frontends, Node APIs & MongoDB schemas',
                'Full Prompt Engineering training for AI-assisted coding & debugging',
                'LinkedIn Profile optimization & ATS Resume Building guidance',
                'Complimentary Communication & Personality Development',
            ],
            'weeks'           => $mernWeeks,
        ],
    ];
}

/**
 * Fallback course catalog used if the database has no courses for a category.
 */
function getFallbackCourseCategories(): array
{
    return [
        'technical' => [
            'title'       => 'Technical Courses',
            'description' => 'Master frontend, backend, databases, Git & AI-assisted workflows from Basic to Job-Ready through real client tasks.',
            'courses'     => [
                [
                    'title'         => 'Full Stack Web & Software Development',
                    'slug'          => 'full-stack-web-development',
                    'description'   => 'Choose PHP & MySQL or MERN Stack (MongoDB, Express, React, Node) — go from first HTML tag to deploying production web apps with GitHub and AI tools.',
                    'duration'      => '3 months (12 weeks)',
                    'skills'        => ['HTML5', 'CSS3', 'JavaScript', 'PHP / MERN', 'MySQL / MongoDB', 'React & Node', 'Git & GitHub', 'Generative AI'],
                    'weeks'         => getStructuredCurriculumByCategory('technical'),
                    'stack_options' => getWebStackVariants(),
                ],
            ],
        ],
        'graphics' => [
            'title'       => 'Graphics Courses',
            'description' => 'Turn creative eye into commercial visual identity, print packaging, and social marketing skills.',
            'courses'     => [
                [
                    'title'       => 'Professional Graphic Design & Branding',
                    'description' => 'Master Canva, Photoshop & CorelDRAW from layout fundamentals to print-ready agency campaigns.',
                    'duration'    => '3 months (12 weeks)',
                    'skills'      => ['Canva Pro', 'Photoshop', 'CorelDRAW', 'Logo Design', 'Brand Identity', 'Print Prep'],
                    'weeks'       => getStructuredCurriculumByCategory('graphics'),
                ],
            ],
        ],
        'non-technical' => [
            'title'       => 'Data & Office Courses',
            'description' => 'Become workplace-ready in MS Excel, VLOOKUP/Pivot error fixing, Word, PowerPoint, and Office Automation.',
            'courses'     => [
                [
                    'title'       => 'Digital & Computer Proficiency',
                    'description' => 'Master real office documentation, Excel MIS dashboards, formula repair, and workplace automation.',
                    'duration'    => '3 months (12 weeks)',
                    'skills'      => ['MS Word', 'MS Excel', 'VLOOKUP & Pivot', 'PowerPoint', 'Office Automation', 'MIS Reporting'],
                    'weeks'       => getStructuredCurriculumByCategory('non-technical'),
                ],
            ],
        ],
    ];
}

/**
 * Load detailed courses and syllabi from the database, enriching flat syllabus strings with phased modules & real tasks.
 */
function loadDetailedCourseCategories(mysqli $conn): array
{
    if (function_exists('ensureCoursesImageSchema')) {
        ensureCoursesImageSchema($conn);
    }

    $categories = getFallbackCourseCategories();

    $result = $conn->query(
        "SELECT c.id, c.title, c.slug, ct.slug AS category, c.category AS category_id,
                c.duration, c.short_description, c.description, c.syllabus, c.featured, c.image,
                cfb.id AS fee_basic_id, cfb.fee_inr AS fee_basic, cfb.plan_details AS plan_basic,
                cfp.id AS fee_pro_id,   cfp.fee_inr AS fee_pro,   cfp.plan_details AS plan_pro
         FROM courses c
         INNER JOIN course_types ct ON ct.id = c.category
         LEFT JOIN course_fees cfb ON cfb.course_id = c.id AND cfb.plan_type = 'basic' AND cfb.is_active = 1
         LEFT JOIN course_fees cfp ON cfp.course_id = c.id AND cfp.plan_type = 'pro'   AND cfp.is_active = 1
         WHERE c.deleted_at IS NULL AND c.is_active = 1
         ORDER BY c.featured DESC, ct.sort_order ASC, c.id ASC"
    );

    if (!$result || $result->num_rows === 0) {
        return $categories;
    }

    $groupedCourses = [];
    while ($row = $result->fetch_assoc()) {
        $category = $row['category'] ?? 'technical';
        $syllabus = trim((string) ($row['syllabus'] ?? ''));
        $weeks    = normalizeCourseWeeks($syllabus);
        $skills   = parseSkillTokens($syllabus);
        $plan     = $weeks === [] ? $syllabus : '';

        if ($weeks === []) {
            $weeks = getStructuredCurriculumByCategory($category, (string) ($row['title'] ?? ''));
        } else {
            $weeks[] = getProTrackModule($category, (string) ($row['title'] ?? ''));
            $weeks[] = getComplimentarySoftSkillsModule();
        }

        $slug = trim((string) ($row['slug'] ?? ''));
        $img  = resolveCourseImagePath($row['image'] ?? '', (string) $category);
        $isWebCourse = ($slug === 'full-stack-web-development')
            || ($category === 'technical' && stripos((string) ($row['title'] ?? ''), 'web') !== false);

        $courseItem = [
            'id'              => (int) ($row['id'] ?? 0),
            'slug'            => $slug,
            'title'           => $row['title'],
            'description'     => $row['short_description'] !== '' ? $row['short_description'] : $row['description'],
            'long_desc'       => $row['description'] ?? '',
            'duration'        => $row['duration'] ?: '3 months (12 weeks)',
            'image'           => $img,
            'gallery'         => getCourseGalleryImages($img, (string) $category, (string) ($row['title'] ?? '')),
            'category'        => $category,
            'skills'          => $skills,
            'weeks'           => $weeks,
            'plan'            => $plan !== '' ? $plan : ($row['description'] ?? ''),
            'fee_basic'       => (int) ($row['fee_basic'] ?? 3000) ?: 3000,
            'fee_pro'         => (int) ($row['fee_pro'] ?? 5000) ?: 5000,
            'plan_basic_list' => parsePlanBullets($row['plan_basic'] ?? '', $slug, 'basic', (string) $category),
            'plan_pro_list'   => parsePlanBullets($row['plan_pro'] ?? '', $slug, 'pro', (string) $category),
        ];
        if ($isWebCourse) {
            $courseItem['stack_options'] = getWebStackVariants();
        }
        $groupedCourses[$category][] = $courseItem;
    }

    foreach ($groupedCourses as $category => $courses) {
        if (isset($categories[$category])) {
            $categories[$category]['courses'] = $courses;
        }
    }

    return $categories;
}

/**
 * Load detailed categories plus direct ID and slug maps.
 */
function loadCourseCatalogPayload(mysqli $conn): array
{
    $categories = loadDetailedCourseCategories($conn);
    $byId = [];
    $bySlug = [];
    foreach ($categories as $catKey => $catData) {
        foreach ($catData['courses'] as $courseItem) {
            $courseItem['category'] = $catKey;
            $courseItem['category_title'] = $catData['title'] ?? ucfirst($catKey);
            $cid = (int) ($courseItem['id'] ?? 0);
            if ($cid > 0) {
                $byId[(string) $cid] = $courseItem;
            }
            $cSlug = trim((string) ($courseItem['slug'] ?? ''));
            if ($cSlug !== '') {
                $bySlug[$cSlug] = $courseItem;
            }
        }
    }
    $categories['_byId'] = $byId;
    $categories['_bySlug'] = $bySlug;
    return $categories;
}
