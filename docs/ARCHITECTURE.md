# WeNext Project Architecture & File Documentation

This document maps the clean folder structure, explains what every file does, visualizes how files connect to each other, and outlines the **Aceternity UI** component plan for modernizing the frontend.

---

## 1. Clean Folder Structure

```text
WeNext_Project/
├── index.php                  # Public landing page (Hero, About, Courses, Partners, Steps, Enroll, Contact)
├── course-details.php         # Course category & 12-week syllabus detail page
├── enroll.php                 # Enrollment form POST handler (validation, duplicate lock, Student ID, DB, SMTP)
├── thank-you.php              # Post-enrollment confirmation page
├── config.php                 # Central editable site configuration (single source of truth)
├── db.php                     # MySQL connection (`codenest`) & enrollment_code schema helper
│
├── includes/                  # Shared server-side PHP modules
│   ├── helpers.php            # HTML escaping `h()` and POST helper `postString()`
│   └── course-catalog.php     # DB course queries, JSON syllabus parser, & fallback curriculum
│
├── admin/                     # Session-protected Admin Portal
│   ├── login.php              # Admin login & default admin account initialization
│   ├── Index.php              # Admin dashboard with live DB stats & quick actions
│   ├── Courses.php            # CRUD management for `courses` table
│   ├── Enrollments.php        # Search & filter view for `enrollments` table
│   └── logout.php             # Admin session destruction & redirect
│
├── assets/                    # Static frontend assets (separated from PHP views)
│   ├── css/
│   │   ├── theme.css          # Shared Prussian Blue · Columbia Blue · Beige · Wheat · Lion `:root` design tokens
│   │   ├── style.css          # Component-driven animated UI styles (Prussian/Beige/Wheat/Lion, Simulator, Bento, Drawer, Contact Hub)
│   │   ├── course-details.css # Course syllabus page styles
│   │   └── partners.css       # Partner spotlight & marquee styles
│   ├── js/
│   │   └── main.js            # Lenis + GSAP ScrollTrigger parallax/reveals, Hero Canvas, 3-mode Simulator, Tabs Glider, Drawer, AJAX Pass, Clipboard
│   ├── fonts/
│   │   └── poppins/           # Local Poppins `.woff2` font files & OFL license
│   └── image/                 # Active production images + `_unused/` backup folder
│       ├── wenextlogo.png
│       ├── hero-students.jpg
│       ├── track-code.jpg
│       ├── track-design.jpg
│       ├── track-office.jpg
│       ├── weknow-technologies-logo.png
│       ├── webpro-technologies-logo.png
│       └── _unused/           # Archived unreferenced/duplicate assets
│
├── database/
│   └── codenest.sql           # MySQL database schema & seed dump
│
├── docs/
│   └── ARCHITECTURE.md        # This architecture & dependency reference
│
├── private/                   # Apache-protected secrets & runtime logs (`.htaccess` denied)
│   ├── .htaccess
│   ├── .gitignore
│   ├── smtp_private.php       # SMTP password (gitignored)
│   └── mail_errors.txt        # PHPMailer delivery status & error log
│
└── PHPMailer/                 # Third-party SMTP email library
```

---

## 2. File Connection & Data-Flow Graph

```mermaid
flowchart LR
    %% Core Config & Data
    DB[(MySQL: codenest)]
    SQL["database/codenest.sql"] -.->|imports schema| DB
    DBPHP["db.php"] -->|mysqli $conn| DB
    CFG["config.php"]
    HELP["includes/helpers.php"]
    CAT["includes/course-catalog.php"]
    PRIV["private/smtp_private.php"]
    LOG["private/mail_errors.txt"]
    MAIL["PHPMailer/src/*"]

    %% Frontend Assets
    THEME["assets/css/theme.css"]
    STYLE["assets/css/style.css"]
    CDCSS["assets/css/course-details.css"]
    MAINJS["assets/js/main.js"]
    IMGS["assets/image/*"]

    %% Public Pages
    IDX["index.php"]
    CD["course-details.php"]
    ENR["enroll.php"]
    TY["thank-you.php"]

    %% Admin Pages
    ALGN["admin/login.php"]
    ADSH["admin/Index.php"]
    ACRS["admin/Courses.php"]
    AENR["admin/Enrollments.php"]
    ALGT["admin/logout.php"]

    %% Public Page Dependencies
    IDX -->|requires| DBPHP
    IDX -->|requires| CFG
    IDX -->|requires| HELP
    IDX -->|requires| CAT
    IDX -->|loads| THEME
    IDX -->|loads| STYLE
    IDX -->|loads| MAINJS
    IDX -->|loads| IMGS
    IDX -->|links ?category=| CD
    IDX -->|POST #enrollmentForm| ENR

    CD -->|requires| DBPHP
    CD -->|requires| HELP
    CD -->|requires| CAT
    CD -->|loads| THEME
    CD -->|loads| CDCSS
    CD -->|back link| IDX

    ENR -->|requires| DBPHP
    ENR -->|requires| CFG
    ENR -->|requires| HELP
    ENR -->|requires| MAIL
    ENR -->|reads password| PRIV
    ENR -->|appends log| LOG
    ENR -->|INSERT enrollment| DB
    ENR -->|redirect status / JSON| IDX

    TY -->|loads| THEME
    TY -->|home link| IDX

    CAT -->|queries courses| DBPHP

    %% Admin Dependencies
    ALGN -->|requires| DBPHP
    ALGN -->|session redirect| ADSH
    ADSH -->|requires| DBPHP
    ADSH -->|links| ACRS
    ADSH -->|links| AENR
    ADSH -->|links| ALGT
    ADSH -->|preview link| CD
    ADSH -->|website link| IDX
    ACRS -->|requires| DBPHP
    AENR -->|requires| DBPHP
    ALGT -->|session redirect| ALGN
```

---

## 3. File-by-File Reference ("Kaunsa File Kya Karta Hai")

### Public Entry Points (Root)
| File | Responsibility |
| :--- | :--- |
| `index.php` | Main landing page: renders floating pill navbar, interactive Hero Canvas + 3-mode Studio Simulator, ticker band, interactive Bento `#about` (SVG growth sparkline + pipeline pills), animated component-header DB courses with tab glider & `#syllabusDrawer`, `#partners` stage/marquee, 5-step process, AJAX `#enroll` Student Pass form, and 2-column `#contact` hub with copy buttons & radar map. |
| `course-details.php` | Displays detailed course descriptions, durations, and 12-week syllabus breakdowns per category (`?category=technical|non-technical|graphics`). |
| `enroll.php` | Handles enrollment `POST` submissions: honeypot spam check, field validation against `config.php` lists, MySQL `GET_LOCK` duplicate prevention, `WKT-YYYY-NNNN` Student ID generation, DB insert, PHPMailer SMTP notification, and JSON responses for AJAX (`Accept: application/json`) alongside redirect fallback. |
| `thank-you.php` | Standalone enrollment confirmation page with link back to `index.php`. |

### Configuration & Database
| File | Responsibility |
| :--- | :--- |
| `config.php` | Central configuration array: logo paths, hero copy, contact phone/email/address, SMTP host/port/username, partner metadata, benefits, allowed qualifications/statuses, and category metadata. |
| `db.php` | Establishes `$conn` (`mysqli`, `utf8mb4`) to the `codenest` database and provides `ensureEnrollmentCodeSchema()` to ensure `enrollment_code` and its unique index exist. |
| `database/codenest.sql` | SQL dump containing table definitions and seed rows for `admins`, `courses`, and `enrollments`. |

### Shared PHP Modules (`includes/`)
| File | Responsibility |
| :--- | :--- |
| `includes/helpers.php` | Defines `h()` for XSS-safe HTML escaping and `postString()` for trimmed `$_POST` extraction. |
| `includes/course-catalog.php` | Centralizes `loadHomeCourseCategories()`, `normalizeCourseWeeks()`, `getFallbackCourseCategories()`, and `loadDetailedCourseCategories()` so `index.php` and `course-details.php` share one data layer. |

### Frontend Assets (`assets/`)
| File | Responsibility |
| :--- | :--- |
| `assets/css/theme.css` | Shared **Prussian Blue (`#032A42`) · Columbia Blue (`#D1E2F3`) · Beige (`#F0F0DC`) · Wheat (`#F0D8B6`) · Lion (`#B3926F`)** CSS tokens. |
| `assets/css/style.css` | Complete 5-color palette stylesheet for `index.php` (floating nav, clean sober hero + 3-mode Simulator, compact `.cc-anim-*` course cards, sliding tab glider, syllabus drawer, Bento + 2-card `.studio-bento`, AJAX Student Pass, Light Map Contact Hub). |
| `assets/css/course-details.css` | Styling for `course-details.php` (course plan cards, 2-column week grid, duration badges). |
| `assets/css/partners.css` | Standalone partner spotlight & marquee CSS module. |
| `assets/js/main.js` | Lenis smooth scroll synced with GSAP 3 + ScrollTrigger staggered reveals & scrubbed `.px-layer` parallax, interactive Hero Canvas constellation, Flip Words, 3-mode Simulator, pipeline pills, course tab glider & Syllabus Drawer, AJAX Student Pass, and Contact clipboard copy. |
| `assets/image/` | Production logos and hero photo (`_unused/` holds archived duplicate assets). |

### Admin Portal (`admin/`)
| File | Responsibility |
| :--- | :--- |
| `admin/login.php` | Admin login form, `admins` table auto-bootstrap, and `password_verify` / hash authentication. |
| `admin/Index.php` | Protected dashboard displaying total courses, featured courses, categories, and enrollment counts. |
| `admin/Courses.php` | CSRF-protected CRUD interface to add, edit, feature, or delete courses in MySQL. |
| `admin/Enrollments.php` | Searchable and filterable table of enrolled students (filter by course, location, status, or text search). |
| `admin/logout.php` | Clears session and redirects to `admin/login.php`. |

### Protected & Third-Party (`private/`, `PHPMailer/`)
| File | Responsibility |
| :--- | :--- |
| `private/.htaccess` & `.gitignore` | Blocks direct HTTP access to `private/` and keeps secrets out of Git. |
| `private/smtp_private.php` | Returns the SMTP password string required by `enroll.php`. |
| `private/mail_errors.txt` | Timestamped audit log of `SENT` / `FAILED` enrollment notification emails. |
| `PHPMailer/` | Official PHPMailer library used by `enroll.php` to send SMTP mail. |

---

## 4. Aceternity UI Component Blueprint (Without Overwhelming the User)

**Important Technical Note:** Components from [Aceternity UI](https://ui.aceternity.com) are built for **React + Tailwind CSS + Motion (Framer Motion)**. You have two ways to use them:
- **Path A (Recommended — Keep PHP Backend):** Port the exact Aceternity UI visual mechanics (CSS + lightweight JS / GSAP) directly into `assets/css/` and `assets/js/` while keeping `db.php`, `enroll.php`, and `admin/` 100% intact.
- **Path B (React / Next.js Frontend):** Build a separate React + Tailwind + Aceternity UI frontend and expose `courses` & `enroll.php` as JSON REST APIs.

### Recommended Aceternity UI Components Mapped to WeNext Sections
To maintain clean visual hierarchy (Beige `#F0F0DC` & Wheat `#F0D8B6` + Prussian Blue `#032A42` & Columbia Blue `#D1E2F3` + Lion `#B3926F`, zero visual clutter):

1. **Floating Navbar (`floating-navbar`)** → *Top Navigation*
   - Smooth scroll-aware floating pill navbar that stays compact while scrolling without covering hero content.
2. **Flip Words (`flip-words`) + Background Beams (`background-beams`)** → *Hero Section*
   - Subtle animated word cycling in the hero sub-highlight (e.g., *"Build Careers / Learn Real Projects / Launch Your Future"*) over delicate navy/blue SVG beams (low opacity, never noisy).
3. **Bento Grid (`bento-grid`) + Card Spotlight (`card-spotlight`)** → *About & Learning Highlights*
   - Asymmetric Bento grid for Vision, Practical Learning, and Commitments, with mouse-tracking radial spotlight (extending the pattern already started in `.pc`).
4. **Animated Tabs (`tabs`) + Glowing Effect (`glowing-effect`)** → *Training Programs (`#course`)*
   - Interactive category switcher (*All / Technical / Graphics / Non-technical*) with sliding pill indicator + subtle border glow on hover, paired with a quick syllabus drawer.
5. **Timeline (`timeline`)** → *How It Works (`#how`)*
   - Scroll-linked progress beam (`tracing-beam` / `timeline`) lighting up `01 Enroll` → `05 Achieve` sequentially as the student scrolls.
6. **Infinite Moving Cards (`infinite-moving-cards`)** → *Partners & Student Outcomes*
   - Smooth, pause-on-hover dual-direction pill/card marquee showcasing partner benefits (*Real client projects, Mentor sessions, Portfolio reviews*).
