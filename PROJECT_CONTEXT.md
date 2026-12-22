# WeNext Project — Complete AI Onboarding Context

> **Purpose:** Single-file technical onboarding context for any AI coding assistant (Codex, Claude Code, etc.). Read this file before touching code. Everything below is derived strictly from the repository files; anything not verifiable in code is marked **unknown**.
> **Maintenance Rule:** Update this file whenever a major feature, schema change, page, or architectural decision is made.

---

## 1. Project Overview

* **What it is:** **WeNext** (an initiative by **WeKnow Technologies Pvt. Ltd.**, Hazratganj, Lucknow, UP) is a training institute web portal and admin console.
* **What it does:**
  * Showcases 3-month (12-week) career training programs across Technical (Full Stack Web & Software Development, App Development), Graphics (Graphic Design & Branding), and Non-Technical / Office (Digital & Computer Proficiency).
  * Provides an interactive landing experience (3-mode Studio Simulator, course syllabus drawer, mentor cards, partner marquee, 5-step journey) and a dedicated full-page curriculum & track comparison view (`course-details.php`).
  * Collects student admissions via an AJAX-enabled enrollment form (`enroll.php`), generates unique Student IDs (`WKT-YYYY-NNNN`), stores optional uploaded resumes, and sends email alerts via SMTP.
  * Provides a session-protected Admin Console (`admin/`) to manage courses, team/mentors, homepage/studio content, and student enrollments.
* **Target Users & Roles:**
  * **Prospective Students / Visitors (Public, unauthenticated):** Browse courses/syllabi, compare Foundation vs. Pro Production tracks, view mentors and schedule, and submit enrollment applications.
  * **Admin / Staff (Authenticated via PHP session):** Sign in at `admin/login.php` to view enrollment stats, filter/inspect/export student enrollments, download student resumes, and perform CRUD on courses, mentors, and site/studio content.
  * **Note:** There is no student login portal or multi-role RBAC; only public visitors and a single admin role (`admins` table) exist.

---

## 2. Tech Stack

* **Language & Runtime:**
  * **PHP** (procedural PHP with `mysqli` + strict helper functions; `database/codenest.sql` export indicates **PHP 8.2.7** on the local dev stack; exact production PHP version: **unknown**).
  * **HTML5**, **CSS3** (custom CSS variables, Grid/Flexbox, no CSS framework on public or admin pages), **Vanilla JavaScript (ES5/ES6+)** (no frontend framework or bundler).
* **Database:**
  * **MySQL** (`utf8mb4`; `codenest.sql` export indicates **MySQL 8.0.33**, managed via phpMyAdmin 5.2.3; database name: `codenest`).
* **Libraries & External Services:**
  * **PHPMailer `v6.12.0`** (`PHPMailer/src/` — bundled directly, no Composer): Sends enrollment notification emails via authenticated SSL SMTP (`weknowtech.in:465`).
  * **Lenis (`@1`)** via jsDelivr CDN (`https://cdn.jsdelivr.net/npm/lenis@1/dist/lenis.min.js`): Smooth scrolling on `index.php`.
  * **GSAP (`@3`) + ScrollTrigger (`@3`)** via jsDelivr CDN: Entrance reveals, staggered card animations, and scrubbed parallax layers on `index.php`.
  * **Google Fonts** (CDN): `Plus Jakarta Sans`, `Poppins`, `Instrument Serif`, `JetBrains Mono` (with local `Poppins` `.woff2` files also bundled in `assets/fonts/poppins/`).
  * **Google Maps Embed (`maps.google.com`)**: Embedded campus location iframe in `#contact` on `index.php` with an inline SVG vector fallback beneath it.
* **Build / Install / Run Commands:**
  * **No package manager or build step:** There is no `package.json`, `composer.json`, Webpack, Vite, or Tailwind build pipeline. All PHP, CSS, and JS files are served directly with cache-busting `?v=filemtime(...)` query parameters.
  * **How to run locally:**
    1. Place project inside your local Apache/PHP web root (currently `h:\htdocs\WeNext_Project`).
    2. Ensure MySQL is running and create/import `database/codenest.sql` into database `codenest`. (Additional tables `site_settings`, `studio_schedules`, `team_members` and newer columns also auto-initialize via helpers in `db.php`.)
    3. Configure DB connection in `db.php` and SMTP password in `private/smtp_private.php`.
    4. Enable Apache 2.4 `mod_rewrite` and allow `FileInfo AuthConfig Options=MultiViews` overrides for the project directory. Restart Apache after changing its server config.
    5. Open `http://localhost:8080/WeNext_Project/home` or `http://localhost:8080/WeNext_Project/login` on the local Apache installation.
    6. Use `H:\php8\php.exe` for PHP CLI commands on this machine.

### Extension-free URLs

The root `.htaccess` redirects `/` to `/home` and maps each public URL to its PHP handler. The existing staff login is at `/login`, and the dashboard is at `/admin/dashboard`. Course links keep their query strings, for example `/course-details?course=web-development`.

Deploy the root `.htaccess` alongside the lowercase `index.php` and the updated public pages, admin pages and `assets/js/main.js`. If the host already has a root `.htaccess`, merge the project rules ahead of any catch-all rewrite and keep hosting-specific directives.

To add a page such as `about.php`, add `about` to the existing `course-details|enroll|thank-you` lists in the root `.htaccess` (legacy redirect, trailing slash redirect and internal rewrite). Link to `href="about"` from public pages. A page under `admin/` can link back to it with `href="../about"`.

---

## 3. Folder Structure

```text
WeNext_Project/
├── index.php                     # Primary public landing page (Hero Simulator, About Bento, Courses, Mentors, Partners, Steps, Enroll, Contact)
├── index2.php                    # Legacy/alternate landing variant (right-side hero photo; lacks DB SiteContent & Mentors sections)
├── index3.php                    # Legacy/alternate landing variant (full-bleed layered hero photo; lacks DB SiteContent & Mentors sections)
├── course-details.php            # Full-width course curriculum, icon pillars, PHP/MERN stack switcher, Foundation vs Pro comparison & collapsible syllabus
├── enroll.php                    # POST endpoint for student enrollment: validation (incl. web_stack), MySQL GET_LOCK, WKT ID generation, resume upload, DB insert, SMTP email, JSON/redirect response
├── thank-you.php                 # Standalone post-enrollment confirmation page (legacy/unused by AJAX flow)
├── config.php                    # Central PHP config array (logo, fallback hero copy, contact info, SMTP host/port/user, partners, benefits, validation lists, categories)
├── db.php                        # MySQLi connection (`codenest`) + automatic schema/seed helpers (`ensureEnrollmentCodeSchema`, `ensureCoursesImageSchema`, `ensureSiteContentSchema`, `ensureTeamMembersSchema`)
├── PROJECT_CONTEXT.md            # This AI onboarding document
│
├── includes/
│   ├── helpers.php               # Shared `h()` (HTML escaping) and `postString()` (`$_POST` trimmer)
│   └── course-catalog.php        # Course queries, fallback curriculum, PHP/MERN stack variants (`getWebStackVariants()`), Foundation/Pro plan bullet parser & soft-skills module builders
│
├── admin/
│   ├── login.php                 # Admin login page + auto-bootstrap of `admins` table & default admin user
│   ├── logout.php                # Destroys admin session and redirects to `login.php`
│   ├── Index.php                 # Admin dashboard (stat cards, course-wise enrollment breakdown, quick actions)
│   ├── Courses.php               # CSRF-protected CRUD for `courses` table + image upload/gallery picker + Foundation/Pro fees & highlights
│   ├── Enrollments.php           # Searchable, filterable student enrollment table + slide-over detail drawer + CSV export
│   ├── Team.php                  # CSRF-protected CRUD + visibility toggle for `team_members` table + portrait upload
│   ├── SiteContent.php           # CSRF-protected editor for `studio_schedules`, `hero_copy`, `hero_simulator`, `studio_bento`, `skills_ticker`, `commitments`
│   ├── download-resume.php       # Authenticated file download endpoint for uploaded student resumes in `private/resumes/`
│   └── assets/
│       ├── admin-nav.js          # Injects mobile hamburger toggle (`.adm-menu-toggle`) into admin `.topbar`
│       └── admin-responsive.css  # Shared responsive rules, breakpoints, and iOS zoom prevention for all admin pages
│
├── assets/
│   ├── css/
│   │   ├── theme.css             # Core 5-color `:root` CSS design tokens & local `@font-face` Poppins definitions
│   │   ├── style.css             # Main stylesheet for `index.php`, `index2.php`, `index3.php`
│   │   ├── course-details.css    # Stylesheet for `course-details.php`
│   │   └── partners.css          # Standalone partner spotlight & marquee module (subset/reference)
│   ├── js/
│   │   └── main.js               # Frontend interactive engine (Lenis, GSAP, Flip Words, 3-mode Simulator, Schedule widget, Drawer, AJAX Enroll, Scroll-Spy, Mentor filter)
│   ├── fonts/poppins/            # Local `Poppins-*.woff2` font files (400, 600, 700, 800) + `OFL.txt`
│   └── image/                    # Production photos & logos; `courses/` (course & studio images), `team-mem/` (mentor portraits), `_unused/` (archived backups)
│
├── database/
│   └── codenest.sql              # phpMyAdmin SQL dump (schema + seed rows for all 6 tables)
│
├── docs/
│   └── ARCHITECTURE.md           # Earlier architecture documentation & Aceternity-style port plan (partially outdated)
│
├── PHPMailer/src/                # Bundled PHPMailer v6.12.0 source files
│
└── private/                      # Apache `.htaccess`-blocked directory for secrets, logs, and uploads
    ├── .htaccess                 # Denies all direct HTTP access (`Require all denied` / `Deny from all`)
    ├── .gitignore                # Ignores `smtp_private.php` and `mail_errors.txt`
    ├── smtp_private.php          # Returns SMTP password string for `enroll.php` (gitignored)
    ├── mail_errors.txt           # Timestamped PHPMailer `SENT` / `FAILED` delivery log (gitignored)
    └── resumes/                  # Created dynamically by `enroll.php` at runtime for uploaded CVs (not present until first upload)
```

---

## 4. Design System

### Color Palette (60 / 30 / 10 Rule in `assets/css/theme.css`)
* **60% Daylight Surfaces:**
  * `--beige` / `--bg` / `--page-bg`: `#F0F0DC` (main page background, light map base, scrollbar track)
  * `--wheat`: `#F0D8B6` (warm soft highlights, dark-card badges, radial ambient washes)
  * `--columbia`: `#D1E2F3` (cool soft highlights, soft bento card `.fc.soft`, code editor accents)
  * `--card` / `--card-bg`: `#FAF9F2` (admin panel/card surfaces, login input default background)
  * `--white` / `--pure-white`: `#FFFFFF` (cards, floating nav, enrollment card, inputs on hover/focus)
* **30% Prussian Blue Authority:**
  * `--prussian` / `--text` / `--ink`: `#032A42` (primary headings, primary text, dark cards, active tabs/nav)
  * `--prussian-mid`: `#083B5B` (dark gradients, hover states)
  * `--prussian-dark`: `#021D2E` (deepest gradient stop on dark schedule/brand panels)
  * `--teal`: `#3B6B8C` (secondary blue accents, gradients, progress bar start)
  * `--teal-soft`: `#E5EFF8` (course chip backgrounds)
* **10% Lion Architectural Bronze Accent:**
  * `--lion` / `--coral`: `#B3926F` (primary CTA buttons `.btn-coral`, `.btn-lion`, active focus borders, live indicator dots)
  * `--lion-hover` / `--coral-hover`: `#967552` (admin primary/lion button hover)
  * `--lion-text` / `--coral-text`: `#866542` (high-contrast bronze text on light backgrounds, mono IDs)
  * `--coral-soft`: `#F7ECDC` (badge/tag soft backgrounds, highlighted inputs)
* **Neutrals & Semantic:**
  * `--muted` / `--text-secondary`: `#3E596B` (body lead copy, form labels, secondary text)
  * `--border` / `--line`: `#DCD8C2` (card borders, input borders, dividers)
  * `--focus-ring`: `rgba(179, 146, 111, 0.36)`
  * Error / alert tones (inline in pages/CSS): `#FFF2F0` / `#FFF0EC` / `#FEF2F2` backgrounds, `#F3B8B2` / `#F2B1A1` / `#FCA5A5` borders, `#9A2B20` / `#9A3D2B` text.
  * Live indicator green (inline in admin hero): `#4ADE80`.

### Typography
* **Body Font (`--body`):** `"Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Arial, sans-serif` (16px base, `line-height: 1.6`).
* **Display Font (`--display`):** `"Poppins", "Plus Jakarta Sans", system-ui, sans-serif` (loaded both locally via `theme.css` `@font-face` and Google Fonts; weights 400–800).
* **Editorial Accent Serif (`--serif`):** `"Instrument Serif", Georgia, serif` (used italic at `1.16em`–`1.18em` for `.serif-word` / `.serif-inline` highlights).
* **Monospace (`--mono`):** `"JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, monospace` (tags `.tag` `11.5px`, student IDs `12px`, badges, simulator code).
* **Heading Scale:** `h2` is `clamp(28px, 3.6vw, 46px)` (`font-weight: 700`, `letter-spacing: -0.025em`); `thank-you.php` still uses `Arial, sans-serif` (`h1` `29px`).

### Spacing & Layout
* Container `.wrap`: `max-width: 1280px` (`1320px`–`1440px` in `admin/` and `course-details.php`), horizontal gutter `--g: clamp(20px, 4vw, 52px)`.
* Section vertical padding: `clamp(72px, 5.5vw, 80px) 0 clamp(26px, 3vw, 38px)`.
* Easing token: `--ease: cubic-bezier(0.22, 1, 0.36, 1)`.
* Responsive breakpoints (`style.css`): `1200px`, `1060px`, `960px` (mobile nav menu), `860px`, `680px`, `560px`, `390px`, plus large desktop (`1400px`, `1720px`). Admin (`admin-responsive.css`): `1440px`+, `1160px`, `920px` (collapsible nav drawer), `768px`, `560px` (forces `16px` input font-size to stop iOS zoom), `380px`.

### UI Component Styles
* **Buttons:**
  * Public `.btn`: Pill-shaped (`border-radius: 999px`), `padding: 13px 24px`, `font: 700 14.5px`. `.btn-coral` uses `--lion` (`#B3926F`) fill + `--prussian` text, inverting to `--prussian` fill + `--beige` text on hover. `.btn-ocean-outline` uses white fill + `--line` border, inverting to `--prussian` on hover.
  * Admin `.btn`: Rounded rectangle (`border-radius: 11px`–`12px`), `padding: 9px 14px` to `10px 16px`, `.btn-lion` (`--lion` fill, white text) or `.btn-outline` (white + `--line`).
* **Cards:**
  * Public `.fc` / `.cc` / `.tm-card`: `border-radius: 22px` (`--radius-card`), `1px solid var(--line)`, `--shadow-sm`/`--shadow-lg`, radial pointer-tracking spotlight (`::before` using `--mx`/`--my` on `.fc` and `.pc`).
  * Dark showcase cards (`.fc.dark`, `.sb-schedule-card`, `#enroll` section, `.brand-panel` on login): Prussian Blue gradient (`#083B5B` → `#032A42` → `#021D2E`) with white/beige/wheat typography.
* **Inputs:**
  * Public `#enroll` inputs/selects: `min-height: 44px`, `padding: 8px 14px 8px 42px` (left icon via `.ctl::before` CSS SVG mask), `border-radius: 12px`, `border: 1.5px solid var(--line)`, `background: var(--sky-base)` (`#F0F0DC`), turning `#FFFFFF` with `--lion` border and `4px` focus ring on focus. File input uses `.ctl-file` dashed border container.
* **Dark / Light Mode:**
  * **No user-toggleable dark/light theme.** The app uses a fixed daylight palette (`#F0F0DC` Beige base) paired with high-contrast Prussian Blue dark sections/cards (`.fc.dark`, `.sb-schedule-card`, `#enroll`, `admin/login.php` left panel, `admin/Index.php` hero).
* **Reusable Components & Locations:**
  * HTML escaping & POST helpers: `includes/helpers.php` (`h()`, `postString()`).
  * Course catalog, tier bullets, structured phases, gallery images: `includes/course-catalog.php`.
  * Admin mobile navigation drawer: `admin/assets/admin-nav.js` + `admin/assets/admin-responsive.css`.
  * Interactive frontend modules: `assets/js/main.js` (nav glider, simulator, syllabus drawer, AJAX enrollment pass, mentor filters, scroll-spy).

---

## 5. Features & Functionality

### Public Pages
1. **Landing Page (`index.php`):**
   * **Floating Pill Navbar + Glider:** Tracks active section on scroll (`home`, `about`, `course`, `mentors`, `partners`, `how`, `enroll`, `contact`) with sliding indicator pill and mobile menu toggle.
   * **Hero & 3-Mode Studio Simulator (`#home`):** Displays DB-editable hero copy, Flip Words (`heroFlipWord`), animated metric counters (`data-count`), and an auto-cycling 3-tab Studio Simulator (`Full Stack` code typing → live mini browser, `Design` Bezier vector artboard + color swatches, `Data & Office` Excel entry + `#REF!`/`#VALUE!` formula repair). Pauses on hover/offscreen.
   * **Skills Ticker & Feature Strip:** Infinite CSS marquee (`skills_ticker`) + 5 spotlight cards with pointer tracking and auto-cycling `.is-live` state.
   * **About Bento & Daily Studio Showcase (`#about`):** 3-card Bento grid (Vision with SVG sparkline, interactive 3-stage `Plan → Build → Ship` pipeline card, Commitments checklist) + 2-card Studio Bento (left photo card with rotating quotes; right Prussian Blue interactive schedule widget with prev/next day switcher loaded from `studio_schedules`).
   * **Courses Grid & Slide-Over Syllabus Drawer (`#course`):** Renders 3 category cards (`Technical`, `Non-technical`, `Graphics`) populated from MySQL `courses` (web courses show `(PHP / MERN)` pill suffix). Clicking any course chip pre-selects that course in `#enroll`. Clicking `Preview syllabus` opens `#syllabusDrawer` (populated from `#wnCourseData` JSON) with multi-course tabs, a PHP & MySQL vs MERN Stack switcher (`.drawer-stack-box`) for web courses, 12-week phases, outcomes, link to `course-details.php` (carrying `&stack=`), and enroll CTA (`data-enroll-stack`).
   * **Mentors & Trainers (`#mentors`):** Loaded from `team_members` (`is_active = 1`). Includes role filter pills (`All Mentors`, dynamic role counts) and cards that reveal floating detail sheets (`.tm-float-sheet`) on hover/focus (or tap on touch devices).
   * **Partners (`#partners`):** Displays `WeKnow Technologies` and `WebPro Technologies` connected via animated `WeNext` hub + benefits marquee.
   * **How It Works (`#how`):** Sequential 5-step animated pipeline (`01 Enroll` → `05 Achieve`) that auto-advances when in viewport and supports clicking any step.
   * **Enrollment Form & AJAX Student Pass (`#enroll`):** Real-time progress bar (`% complete`), course, web stack (`?stack=` / `#webStackGroup` shown dynamically when selected course includes `"web"`), and plan tier pre-selection (`?course=&plan=&stack=` or `[data-enroll-course]`), optional resume upload (`PDF`/`DOC`/`DOCX`, max 5 MB), honeypot field (`website`), and `fetch()` submission to `enroll.php`. On success, hides form and displays `#studentPass` with generated `WKT-YYYY-NNNN` ID (appending chosen web stack to `#passCourse`).
   * **Contact Hub (`#contact`):** Click-to-copy phone numbers, email, and address + Google Maps iframe over vector street fallback.
2. **Course Details Page (`course-details.php`):**
   * Supports `?course=<slug>`, `?category=<cat>`, and `?stack=php|mern`, or defaults to the first active course.
   * Top sticky navbar with course switcher strip (hover-open on desktop pointer, dropdown toggle on `<=1024px`).
   * Concise 3-pillar SVG icon strip (`Real Production Builds`, `Pro AI & Career Kit`, `Free Communication Dev`).
   * **PHP & MySQL vs MERN Stack Switcher:** For web courses (`stack_options` from `getWebStackVariants()`), `.stack-choice-box` reads `.cd-stack-payload` JSON and dynamically switches skills, Foundation/Pro deliverables, collapsible curriculum modules, and all `[data-stack-enroll]` links (`&stack=...`).
   * **Foundation vs. Pro Track Switcher:** Interactive comparison cards and toggle that updates the track highlight, footer CTA (`&plan=3000` vs `&plan=5000`), and hides `Pro Track` modules when `Foundation` is chosen.
   * **Collapsible Curriculum Roadmap:** Uses `<details class="cd-phase-card">` accordion items (first phase open by default) with an `Expand all phases` / `Collapse all` button (`[data-toggle-all-phases]`).
3. **Enrollment Endpoint (`enroll.php`) — Step-by-Step Flow:**
   1. Ensures `enrollments` table & columns exist (`ensureEnrollmentsTable()`).
   2. Rejects non-POST requests (redirects to `index.php`).
   3. Honeypot check on `$_POST['website']`.
   4. Validates inputs against `config.php` (`qualifications`, `statuses`), 10-digit numeric phone, email format, required fields, consent checkbox, `web_stack` (`PHP & MySQL`, `MERN Stack`, or `Need counseling (PHP or MERN)` — required whenever `stripos($course, 'web') !== false`, appended as `Course (Stack)` up to 100 chars), and optional resume (`<=5MB`, `.pdf`/`.doc`/`.docx`).
   5. Acquires sorted MySQL `GET_LOCK`s on email hash and phone hash (5s wait) to prevent race-condition duplicates; queries existing rows matching normalized email or digits-only phone.
   6. Acquires `GET_LOCK` on `enrollment-id-YYYY` (10s wait) and computes next sequential `WKT-YYYY-NNNN` code (up to `9999`/year).
   7. Saves uploaded resume to `private/resumes/<code>-<rand>.<ext>`.
   8. Inserts row into `enrollments` via prepared statement (deletes saved resume on insert failure).
   9. Sets `$_SESSION['enrollment_code']`, sends HTML/plain-text notification email via PHPMailer to `config.php['contact']['email']`, logs `SENT`/`FAILED` to `private/mail_errors.txt`.
   10. Returns JSON (`{ok, status, message, enrollment_code}`) for AJAX requests or redirects to `index.php?status=...#enroll`.

### Admin Portal (`admin/`)
4. **Admin Login (`admin/login.php`) & Logout (`admin/logout.php`):**
   * Ensures `admins` table exists and seeds default `admin` account if missing. Verifies against `password_hash` (with legacy plaintext `password` column fallback), sets `$_SESSION['admin_logged_in'] = true`. Includes password visibility toggle and Caps Lock indicator.
5. **Admin Dashboard (`admin/Index.php`):**
   * Displays 4 KPI cards (`Total Courses`, `Featured`, `Categories`, `Enrolled Students`), course-wise enrollment breakdown bars linking to `Enrollments.php?course=...`, and 4 quick action cards.
6. **Course Manager (`admin/Courses.php`):**
   * CSRF-protected create, update, and delete for `courses`. Supports image upload (`assets/image/courses/`), gallery picker, slug auto-generation, short/full description, syllabus, Foundation/Pro fees and bullet highlights, and featured toggle.
7. **Enrollments Explorer (`admin/Enrollments.php`) & Resume Download (`admin/download-resume.php`):**
   * Course filter tabs (and mobile `<select>`), live text search, location/status dropdowns, slide-over student detail drawer with keyboard (`Esc`, `Left`/`Right`) navigation, copy phone/email, client-side CSV export (`wenext-enrollments-YYYY-MM-DD.csv`), and authenticated resume download (`download-resume.php?id=...` with path-traversal protection).
8. **Team Manager (`admin/Team.php`):**
   * CSRF-protected create, edit, delete, and active visibility toggle (`Show`/`Hide`) for `team_members`, with portrait upload (`assets/image/team-mem/`) and sort order.
9. **Site & Studio Content Editor (`admin/SiteContent.php`):**
   * 3-tab CSRF-protected CMS (`schedule`, `hero`, `studio`) managing `studio_schedules` CRUD and JSON settings in `site_settings` (`hero_copy`, `hero_simulator`, `studio_bento`, `skills_ticker`, `commitments`).

### Feature Completion Status
* **Completed:** Public landing page (`index.php`), Course details & track comparison (`course-details.php`), AJAX + fallback enrollment with Student IDs, resume upload, duplicate locking, and PHPMailer SMTP (`enroll.php`), Admin Login/Dashboard/Courses/Enrollments/Team/SiteContent/Resume Download.
* **Partially Implemented / Outdated:**
  * `index2.php` & `index3.php`: Alternate hero prototypes that lack newer DB-driven `site_settings`, `studio_schedules`, `team_members`, `plan_tier`, and `resume` fields.
  * `thank-you.php`: Standalone success page not connected to current `enroll.php` flow.
  * `admin/Enrollments.php`: Read + export + resume download only; no edit/status/delete actions.
  * `admin/Courses.php`: Editing a JSON-structured syllabus converts it to plain text via `syllabusToText()` on load, losing structured JSON week objects on save (falling back to category blueprints).
* **Not Started (Referenced in `docs/ARCHITECTURE.md` or missing):**
  * Optional React/Next.js + Aceternity UI path (currently using Path A: PHP + CSS/GSAP).
  * Admin password change / multi-admin user management UI.
  * Automated tests (no test suite exists).

---

## 6. Data & Backend

### Database (`codenest` in MySQL)
All connections run through `db.php` (`mysqli`, `utf8mb4`). Schema auto-migration helpers run on page/admin loads to add missing tables/columns safely.

| Table | Purpose | Key Columns |
| :--- | :--- | :--- |
| `admins` | Admin authentication | `id`, `username` (unique), `password_hash`, `password` (legacy plaintext), `created_at` |
| `courses` | Training catalog & tier pricing | `id`, `title`, `slug` (unique), `category` (`enum('technical','non-technical','graphics')`), `duration`, `short_description`, `description`, `syllabus` (text or JSON), `featured`, `image`, `fee_basic`, `fee_pro`, `plan_basic`, `plan_pro`, `created_at`, `updated_at` |
| `enrollments` | Student admission records | `id`, `enrollment_code` (`WKT-YYYY-NNNN`, unique), `full_name`, `phone`, `email`, `Qualification`, `course`, `plan_tier`, `resume_path`, `current_status`, `Current_location`, `Completion_year`, `consent`, `created_at` |
| `site_settings` | Key-value JSON CMS settings | `setting_key` (PK: `hero_copy`, `hero_simulator`, `studio_bento`, `skills_ticker`, `commitments`), `setting_value` (`MEDIUMTEXT` JSON), `updated_at` |
| `studio_schedules` | Daily Studio Schedule widget rows | `id`, `day_title`, `badge_text`, `ev1_title`/`time`/`span` .. `ev4_title`/`time`/`span`, `sort_order`, `updated_at` |
| `team_members` | Mentors & trainers | `id`, `name`, `role`, `track`, `experience`, `summary`, `skills`, `image`, `sort_order`, `is_active`, `updated_at` |

### Endpoints & Data Flow
* **Public Pages:** `index.php`, `course-details.php`, `index2.php`, `index3.php`, `thank-you.php` (server-rendered PHP).
* **Public API / Form Handler:** `POST enroll.php` (returns JSON when `Accept: application/json` or `X-Requested-With: XMLHttpRequest`, otherwise redirects to `index.php?status=...#enroll`).
* **Admin Pages / Handlers:** `admin/login.php`, `admin/logout.php`, `admin/Index.php`, `admin/Courses.php`, `admin/Enrollments.php`, `admin/Team.php`, `admin/SiteContent.php`, `admin/download-resume.php?id=<int>`.

### Real vs. Dummy/Fallback Data
* **Real / DB-driven Data:**
  * `courses` (4 live courses seeded in `codenest.sql`: Full Stack Web & Software Development, Professional Graphic Design & Branding, Digital & Computer Proficiency, App Development).
  * `team_members` (7 active mentors seeded in `codenest.sql`: Samarth, Vivek, Ankur, Anupam, Roshan, Suraj, Sneha).
  * `site_settings` & `studio_schedules` (editable via `admin/SiteContent.php`, backed by defaults in `db.php`).
  * `enrollments` (seed dump in `codenest.sql` contains 28 rows `WKT-2026-0001`–`WKT-2026-0028`, mixing real inquiries and test entries like `Test1`, `Test Ar`, `test@gmail.com`).
* **Static / Fallback / Mock Data:**
  * `config.php`: Static partner list (`WeKnow Technologies`, `WebPro Technologies`), benefits, contact info, qualifications, statuses.
  * `includes/course-catalog.php`: Hardcoded 4-phase structured curriculum blueprints, `getWebStackVariants()` (`PHP & MySQL` vs `MERN Stack`), Pro Track, and Complimentary Soft Skills module used whenever a DB course's `syllabus` column is a flat bullet string rather than JSON.
  * `index.php` Hero Simulator (`#simCard`) & About Sparkline (`94% Readiness`, `+3.4x Skill Velocity`, Excel simulator names `Aarav S.`, `Priya K.`, `Rohan M.`): Illustrative frontend demo data.

---

## 7. History & Key Decisions

* **Timeline (from `codenest.sql`, `private/mail_errors.txt`, and file timestamps):**
  * **Oct 31 – Nov 17, 2026:** Initial `admins`, `courses` (first 3 tracks), and `enrollments` schema + `WKT-2026-XXXX` ID system built.
  * **Nov 23 – Dec 01, 2026 (SMTP Fixes):** `private/mail_errors.txt` shows early mail failures (`Extension missing: openssl`, `Could not connect to SMTP host`, and SSL peer CN mismatch `*.webhostbox.net` vs `mail.weknowtech.in`). Resolved by enabling OpenSSL and updating `config.php` `smtp['host']` to `'weknowtech.in'`, after which enrollments `WKT-2026-0021`–`0027` succeeded.
  * **Dec 05–06, 2026:** Cleaned up unused assets into `assets/image/_unused/`, centralized helpers (`includes/helpers.php`, `includes/course-catalog.php`), unified 5-color Prussian/Columbia/Beige/Wheat/Lion theme (`theme.css`), documented architecture (`docs/ARCHITECTURE.md`), and tested alternate hero layouts (`index2.php`, `index3.php`).
  * **Dec 07, 2026:** Major feature expansion — added `App Development` course, Foundation vs. Pro (`₹3,000` vs `₹5,000`) course tiers (`fee_basic`, `fee_pro`, `plan_basic`, `plan_pro`), `plan_tier` and optional `resume_path` upload + `admin/download-resume.php`, `site_settings` & `studio_schedules` CMS (`admin/SiteContent.php`), `team_members` management (`admin/Team.php`) + `#mentors` section on `index.php`, revamped `course-details.php` with interactive track comparison, and added responsive admin navigation (`admin/assets/admin-nav.js`, `admin-responsive.css`).
  * **Dec 08, 2026:** Added `PHP & MySQL` vs `MERN Stack` track choice end-to-end (`includes/course-catalog.php` `getWebStackVariants()`, `#syllabusDrawer` stack switcher in `main.js`, `#webStackGroup` in `index.php`, `web_stack` validation/storage in `enroll.php`, and `.stack-choice-box` in `course-details.php`). Refactored `course-details.php` to use SVG icon pillars and collapsible `<details>` curriculum phases (`Expand all phases` / `Collapse all`). Replaced `assets/image/wenextlogo.png` (`2172x724`, alt `WeNext Tech Academy`), removed `.logo-sub` subtitle from public nav/footer, and added `filemtime` cache-busting to logo/admin asset URLs across public and `admin/*.php` pages.
* **Architectural Decisions & Rationale:**
  * **Zero-build PHP + Vanilla JS/CSS:** Kept PHP backend (`db.php`, `enroll.php`, `admin/`) intact and ported Aceternity-style UI effects (floating pill nav, flip words, bento spotlight, drawer, timeline) directly into CSS + GSAP/Lenis instead of rewriting into React/Next.js.
  * **Idempotent Auto-Migrations in `db.php`:** Schema helpers (`ensure*Schema()`) run `SHOW COLUMNS`/`CREATE TABLE IF NOT EXISTS` at runtime so new features work without manual SQL migrations.
  * **MySQL Named Locks (`GET_LOCK`):** Used in `enroll.php` to guarantee unique sequential `WKT-YYYY-NNNN` Student IDs and prevent duplicate email/phone race conditions under concurrent submissions.

---

## 8. Pending Work & Known Issues

### Pending Work (Priority Order)
1. **Fix Duplicate `#webStackGroup` / `#web_stack` Blocks in `index.php` (Critical):** Remove the two extra duplicate copies of `#webStackGroup` (currently repeated 3 times in `#enrollmentForm` at lines 1111, 1149, and 1185) so web-course enrollment submits cleanly.
2. **Dynamic Course Fee Labels on `index.php`:** Update `#plan_tier` `<select>` in `index.php` so displayed fees (`₹3,000` / `₹5,000`) reflect the selected course's `fee_basic` / `fee_pro` from MySQL instead of hardcoded strings.
3. **Enrollment Management Actions in Admin (`admin/Enrollments.php`):** Add ability to update follow-up/admission status, edit notes, or delete test/spam enrollment rows (currently read + CSV export only).
4. **Admin Account Security & Password Management:** Add a UI to change admin passwords, remove legacy plaintext `password` column checks once migrated to `password_hash`, and add CSRF protection + rate limiting to `admin/login.php`.
5. **Sync or Remove Legacy Entry Files (`index2.php`, `index3.php`, `thank-you.php`):** Either update `index2.php`/`index3.php` with `#mentors`, `loadSiteContent()`, `plan_tier`, `web_stack`, and `resume`, or remove them if `index.php` is final.
6. **Update `docs/ARCHITECTURE.md` & Clean Up Unused Assets:** Refresh `docs/ARCHITECTURE.md` to reflect `SiteContent.php`, `Team.php`, `download-resume.php`, and new tables; decide whether to delete `assets/image/_unused/`.

### Known Bugs & Edge Cases
* **Duplicate `#webStackGroup` / `#web_stack` Elements in `index.php` (Lines 1111–1122, 1149–1160, 1185–1196):** `#enrollmentForm` renders 3 identical `<div id="webStackGroup">` / `<select id="web_stack" name="web_stack">` blocks. `document.getElementById()` in `main.js` only toggles/disables the first one, leaving the other two enabled with empty `""` values that overwrite `$_POST['web_stack']` on submit and break HTML ID uniqueness.
* **Undefined variable in `enroll.php` honeypot branch (Line 247):** `goBack('ok', ..., $enrollmentCode)` references `$enrollmentCode` before it is assigned (line 425), which can trigger a PHP 8 warning and corrupt JSON responses if a bot triggers the honeypot while `display_errors` is enabled.
* **JSON Syllabus Flattening on Edit (`admin/Courses.php` line 311):** If a course uses JSON-formatted week data in `courses.syllabus`, opening it in `Courses.php?edit=...` converts it to plain text via `syllabusToText()`, and saving overwrites the JSON with plain text (causing `course-details.php` to fall back to `getStructuredCurriculumByCategory()`).
* **Course Fee Zero-Value Bug (`admin/Courses.php` lines 216–217):** `max(0, (int) ...) ?: 3000` prevents setting a free (`0`) fee tier because `0` is falsy.
* **Orphaned Uploaded Files on Delete:** Deleting a course in `admin/Courses.php` or a mentor in `admin/Team.php` deletes the DB row but leaves uploaded images on disk (`assets/image/courses/`, `assets/image/team-mem/`).
* **Unused Course Tab Glider Code (`assets/js/main.js` lines 660–700):** References `.course-tab` / `.tab-glider` elements that are not currently rendered in `index.php` (guarded safely, but dead code).
* **Unreferenced `sendEnrollmentEmail` `$replyTo` parameter (`enroll.php` line 77):** Validates `$replyTo`, then passes `$details['email']` to `$mail->addReplyTo()`.

### Future Updates (Deferred)
* **Returning Candidate Auto-Fill Popup on `book-seat.php` (Email/Phone Lookup + Free Email OTP):**
  * **Goal:** When a student who already submitted an enquiry (or had a failed/cancelled/expired payment attempt) enters their email or phone on `book-seat.php`, prompt them to auto-fill their previously saved details instead of retyping the whole form.
  * **Security Requirement (Do NOT Leak PII):** Never return raw stored profile fields (`full_name`, `email`, `phone`, `college`, `location`, `resume_path`, etc.) directly from an unauthenticated email/phone lookup endpoint.
  * **Planned 2-Tier Architecture:**
    1. **Non-PII Lookup on Email/Phone Blur** (debounced + rate-limited via `RateLimiter`):
       * If already paid/confirmed → show modal/banner redirecting to Student Portal (`student`) and keep submission blocked.
       * If unpaid enquiry or incomplete/failed booking exists → show a polite *"Welcome back! We found an earlier enquiry / incomplete booking"* prompt (with masked email hint like `an***@gmail.com` if looked up by phone).
    2. **Two Safe Prefill Paths:**
       * **Same browser/session (zero friction, no OTP):** Auto-fill immediately from `$_SESSION['enrollment_code']` (already set by `enroll.php`) or session-tracked pending booking ID.
       * **Different device / returning session:** Send a free **6-digit Email OTP** (5–10 min expiry, rate-limited) via the existing bundled `PHPMailer` + `weknowtech.in:465` SSL SMTP setup (no paid SMS/WhatsApp API needed). Once verified, prefill text fields and mark the verification flag in `$_SESSION`.
    3. **UX Details to Preserve:**
       * Keep `<input type="file">` resume optional when reusing a valid existing `resume_path` (show *"Saved resume on file — upload only to replace"*).
       * Do **not** overwrite a newly selected Course / Plan in Step 1 when prefilling personal details.
       * Optionally place Email / Phone fields early in Step 2 so the prompt fires before the user retypes other fields.

---

## 9. Rules & Important Guidelines

### Code Style & Naming Conventions
* **XSS & SQL Safety:**
  * Always escape output with `h()` (or `$h()`).
  * Always use `mysqli` prepared statements (`prepare` + `bind_param`) for any user/admin input.
  * Protect all state-changing admin POST forms with session CSRF tokens (`hash_equals`) and check `$_SESSION['admin_logged_in'] === true` at the top of every `admin/*.php` file.
* **Uploads & Protected Files:**
  * Public resume uploads go strictly into `private/resumes/` (never inside `assets/`) and must only be served through `admin/download-resume.php` (which enforces admin session and `realpath` traversal checks).
  * Course and mentor image uploads must validate extension (`jpg`, `jpeg`, `png`, `webp`), size (`<= 5 MB`), and `getimagesize()`.
* **CSS / JS Conventions:**
  * Keep all theme color tokens centralized in `assets/css/theme.css`. Do not introduce off-palette colors without updating tokens.
  * Maintain `prefers-reduced-motion: reduce` support in CSS and JS (`main.js` checks `reduce` before starting intervals/GSAP/Lenis).
  * Keep `#enroll` form field `name` attributes backwards-compatible with `enroll.php` (`full_name`, `email`, `qualification`, `current_course`, `student_location`, `course`, `web_stack`, `plan_tier`, `phone`, `completion_year`, `resume`, `website`, `consent`).

### What Should Never Be Changed Casually
* **Student ID Format (`WKT-YYYY-NNNN`) & `GET_LOCK` Logic in `enroll.php`:** Preserves sequential ID integrity and duplicate-submission locking.
* **`private/.htaccess` & `private/.gitignore`:** Never expose `private/` over HTTP or remove secrets/logs from `.gitignore`.
* **`config.php` Shared Validation Lists (`qualifications`, `statuses`):** `index.php` and `enroll.php` both validate against this single source of truth; changing form `<select>` options without updating `config.php` will break enrollment validation.
* **Database Table/Column Names (`Qualification`, `Current_location`, `Completion_year`, `current_status`):** Note the mixed PascalCase/snake_case column names in `enrollments` — `enroll.php`, `admin/Enrollments.php`, and `codenest.sql` all depend on these exact spellings.

### Where Credentials & Secrets Live (Do NOT Hardcode Here)
* **MySQL Database Credentials (`$host`, `$username`, `$password`, `$database`):** Configured in `db.php` (root).
* **SMTP Host, Port, Encryption & Username:** Configured in `config.php` under the `'smtp'` key (`host`, `port`, `secure`, `username`).
* **SMTP Password:** Stored outside Git in `private/smtp_private.php` (a PHP file returning the password string, required by `enroll.php`).
* **Admin Credentials:** Initial bootstrap credentials are defined in `admin/login.php` inside `ensureAdminAccount()` and stored in the `admins` MySQL table (`password_hash` and legacy `password` columns).
* **Note:** There is no `.env` file in this project; all configuration is PHP-file-based. Never commit `private/smtp_private.php` or `private/mail_errors.txt`, and never print secrets into logs or documentation.
