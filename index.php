<?php
/* ===== INDEX.PHP: WeNext Interactive Landing Page ===== */
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/course-catalog.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';

$siteCfg = require __DIR__ . '/config.php';

$cfg = array_merge($siteCfg, [
  'nav' => [
    ['#home', 'Home'],
    [
      '#about',
      'About',
      [
        ['#about', 'About Us'],
        ['#mentors', 'Our Team'],
        ['#partners', 'Partners'],
      ],
    ],
    ['#course', 'Courses'],
    ['#how', 'How it works'],
    ['#contact', 'Contact'],
  ],
  'footer_nav' => [
    ['#home', 'Home'],
    ['#about', 'About'],
    ['#course', 'Courses'],
    ['#mentors', 'Our Team'],
    ['#partners', 'Partners'],
    ['#how', 'How it works'],
    ['#enroll', 'Enroll'],
    ['#contact', 'Contact'],
  ],
  'features' => [
    ['calendar', '3 Months', 'Training', 'o', 'Practical Program'],
    ['layers', 'Practical', 'Projects', 'n', 'Real Workflows'],
    ['users', '1-on-1', 'Mentorship', 'n', 'Daily Guidance'],
    ['cert', 'Industry-Ready', 'Certificate', 'o', 'Verified WKT ID'],
    ['bag', 'Career', 'Placement', 'n', 'Interview Prep'],
  ],
  'skills_ticker' => [
    'HTML5 & CSS3',
    'JavaScript ES6+',
    'PHP & MySQL',
    'Git & GitHub',
    'Generative AI',
    'Photoshop',
    'CorelDRAW',
    'Canva Pro',
    'Brand Systems',
    'MS Excel',
    'Office Automation',
    'Live Client Projects',
  ],
  'commitments' => [
    'Delivering industry-grade practical training',
    'Developing technical & creative problem solving',
    'Strengthening communication & leadership',
    'Preparing trainees for jobs & entrepreneurship',
  ],
  'steps' => [
    ['Enroll', 'Register in under a minute and get your Student ID.', 'Receive your unique WKT-2026 Student ID and schedule an orientation session.', 'Step 01 · Instant Registration'],
    ['Explore', 'Choose a training track matched to your career goals.', 'Align with Full Stack Development, Graphic Design, or Digital Proficiency.', 'Step 02 · Track Selection'],
    ['Learn', 'Build real skills with mentor guidance and live labs.', 'Practice daily in guided studio sessions with live code and design feedback.', 'Step 03 · Studio Practice'],
    ['Build', 'Ship real-world projects and assemble your portfolio.', 'Publish working apps, brand systems, and structured office deliverables.', 'Step 04 · Portfolio Ship'],
    ['Achieve', 'Earn your certificate and step confidently into interviews.', 'Graduate with a verified certificate, resume review, and placement support.', 'Step 05 · Career Launch'],
  ],
]);

$partners = $cfg['partners'];
$benefits = $cfg['benefits'];
$activeBrand = loadBrandLogo($conn ?? null, $cfg);
$logoSrc = $activeBrand['logo_src'];
$cfg['logo_alt'] = $activeBrand['logo_alt'];
$faviconSrc = 'assets/image/favicon.webp?v=' . (@filemtime(__DIR__ . '/assets/image/favicon.webp') ?: 1);
$contact = $cfg['contact'];
$mapUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(implode(', ', $contact['address']));

$h = static fn($s): string => h($s);

$status = $_GET['status'] ?? '';
$preselectedCourse = trim((string) ($_GET['course'] ?? ''));
$preselectedPlan = trim((string) ($_GET['plan'] ?? ''));
$preselectedStack = trim((string) ($_GET['stack'] ?? ''));
$preselectedStackNormalized = '';
if (stripos($preselectedStack, 'counsel') !== false) {
  $preselectedStackNormalized = 'Need counseling (PHP or MERN)';
} elseif (stripos($preselectedStack, 'mern') !== false) {
  $preselectedStackNormalized = 'MERN Stack';
} elseif (stripos($preselectedStack, 'php') !== false) {
  $preselectedStackNormalized = 'PHP & MySQL';
}
$enrollmentCode = (string) ($_SESSION['enrollment_code'] ?? '');
unset($_SESSION['enrollment_code']);
$statusMessage = trim((string) ($_GET['message'] ?? ''));
if ($statusMessage === '') {
  $statusMessage = 'Something went wrong. Please check your details and try again.';
}

$siteContent = loadSiteContent($conn);
$studioSchedules = loadStudioSchedules($conn);
$heroCopy = $siteContent['hero_copy'];
$heroSim = $siteContent['hero_simulator'];
$studioBento = $siteContent['studio_bento'];
$cfg['skills_ticker'] = !empty($siteContent['skills_ticker']) ? $siteContent['skills_ticker'] : $cfg['skills_ticker'];
$cfg['commitments'] = !empty($siteContent['commitments']) ? $siteContent['commitments'] : $cfg['commitments'];

$homeCourses = loadHomeCourses($conn, $cfg['categories']);
$homeCourseCategories = loadHomeCourseCategories($conn, $cfg['categories']);
$detailedCourseCategories = loadCourseCatalogPayload($conn);
$teamMembers = loadTeamMembers($conn, true);

$enrollCourseOptions = [];
foreach ($homeCourses as $c) {
  if (!empty($c['title'])) {
    $enrollCourseOptions[] = $c['title'];
  }
}
$enrollCourseOptions = array_values(array_unique($enrollCourseOptions));
$nextYear = (int) date('Y') + 1;
$seatDeposits = array_unique(array_map(
    static fn(string $plan): string => '₹' . number_format(PayUConfig::seatLockAmountForPlan($plan)),
    ['3000', '5000']
));

$featIcons = [
  'calendar' => '<svg viewBox="0 0 48 48" aria-hidden="true"><rect x="6" y="9" width="36" height="32" rx="5"/><path d="M6 19h36M15 5v8M33 5v8M14 26h2M22 26h2M30 26h2M14 33h2M22 33h2"/></svg>',
  'layers' => '<svg viewBox="0 0 48 48" aria-hidden="true"><path d="M24 6l18 10-18 10L6 16z"/><path d="M6 25l18 10 18-10M6 33l18 10 18-10"/></svg>',
  'users' => '<svg viewBox="0 0 48 48" aria-hidden="true"><circle cx="18" cy="14" r="6"/><path d="M6 38c0-7 5-12 12-12s12 5 12 12"/><path d="M30 9a6 6 0 010 11M36 26c4 2 6 6 6 12"/></svg>',
  'cert' => '<svg viewBox="0 0 48 48" aria-hidden="true"><rect x="5" y="7" width="38" height="27" rx="4"/><path d="M12 16h24M12 23h12"/><circle cx="35" cy="33" r="6"/><path d="M32 38l-2 7 5-3 5 3-2-7"/></svg>',
  'bag' => '<svg viewBox="0 0 48 48" aria-hidden="true"><rect x="5" y="14" width="38" height="26" rx="4"/><path d="M17 14v-4a3 3 0 013-3h8a3 3 0 013 3v4M5 25h38M21 25v4h6v-4"/></svg>',
];
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="description"
    content="WeNext teaches full stack web development, graphic design, and digital productivity through real industry projects.">
  <title>WeNext – Empowering Talent. Building Careers.</title>
  <link rel="icon" type="image/png" href="<?= $h($faviconSrc) ?>">
  <link rel="stylesheet" href="assets/css/fonts.css?v=<?= @filemtime(__DIR__ . '/assets/css/fonts.css') ?: 1 ?>">
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/theme.css') ?: 1 ?>">
  <link rel="stylesheet" href="assets/css/style.css?v=<?= @filemtime(__DIR__ . '/assets/css/style.css') ?: 1 ?>">
</head>

<body>
  <a class="skip" href="#about">Skip to content</a>

  <!-- ===== FLOATING PILL NAVBAR ===== -->
  <div class="home-logo-row">
    <div class="wrap">
      <?php include __DIR__ . '/includes/home-brand.php'; ?>
    </div>
  </div>
  <div class="home-masthead" id="homeMasthead">
    <div class="wrap home-masthead-row">
      <nav class="home-nav" id="nav" aria-label="Main navigation">
        <div class="nav-in">
          <button class="menu" id="menuButton" type="button" aria-expanded="false"
            aria-controls="navRight">Menu</button>
          <div class="nav-right" id="navRight">
            <div class="links" id="navLinks">
              <span class="nav-glider" id="navGlider" aria-hidden="true"></span>
              <?php foreach ($cfg['nav'] as $ni => $item):
                $subItems = $item[2] ?? [];
                if (!empty($subItems)): ?>
                  <div class="nav-dd" data-nav-dd>
                    <a href="<?= $h($item[0]) ?>" class="nav-dd-trigger" aria-haspopup="true" aria-expanded="false">
                      <?= $h($item[1]) ?>
                      <svg class="nav-caret" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg>
                    </a>
                    <div class="nav-dd-menu" role="menu">
                      <?php foreach ($subItems as $sub): ?>
                        <a href="<?= $h($sub[0]) ?>" role="menuitem"><?= $h($sub[1]) ?></a>
                      <?php endforeach; ?>
                    </div>
                  </div>
                <?php else: ?>
                  <a href="<?= $h($item[0]) ?>"<?= $ni === 0 ? ' class="active"' : '' ?>><?= $h($item[1]) ?></a>
                <?php endif;
              endforeach; ?>
            </div>
            <div class="nav-dd nav-portal-dd" data-nav-dd>
              <button type="button" class="btn nav-portal-btn nav-dd-trigger" aria-haspopup="true" aria-expanded="false">
                Portals
                <svg class="nav-caret" viewBox="0 0 16 16" aria-hidden="true"><path d="M4 6l4 4 4-4"/></svg>
              </button>
              <div class="nav-dd-menu nav-dd-menu-right" role="menu">
                <a href="student" role="menuitem">Student Portal</a>
                <a href="https://risingayodhya.com/WENEXT1/public/" role="menuitem">Exam Portal</a>
              </div>
            </div>
            <a class="btn btn-coral nav-cta" id="navCta" href="book-seat">
              Lock Seat / Enroll
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M5 12h14M13 6l6 6-6 6" />
              </svg>
            </a>
          </div>
        </div>
      </nav>
    </div>
  </div>

  <!-- ===== HERO: SOBER SOFT PEACH CANVAS + INTERACTIVE STUDIO SIMULATOR ===== -->
  <header class="hero" id="home">
    <div class="wrap hero-grid">
      <div class="px-layer">
        <div class="hero-copy">
          <span class="tag is-live hero-anim"><?= $h($heroCopy['eyebrow']) ?></span>
          <h1 class="hero-anim">
            <?= $h($heroCopy['heading']) ?>
            <span class="flip-wrap">
              <span class="flip-word" id="heroFlipWord"
                data-words="<?= $h(json_encode($heroCopy['flip_words'] ?? ['Shaping Futures.'])) ?>"><?= $h(($heroCopy['flip_words'][0] ?? 'Shaping Futures.')) ?></span>
            </span>
          </h1>
          <p class="hero-sub hero-anim"><?= $h($heroCopy['sub']) ?></p>
          <div class="actions hero-anim">
            <a class="btn btn-coral" href="#course">
              Explore Programs
              <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M5 12h14M13 6l6 6-6 6" />
              </svg>
            </a>
            <a class="btn btn-ocean-outline" href="#enroll">Book Free Counseling</a>
          </div>
          <div class="hero-metrics hero-anim" aria-label="Program highlights">
            <div class="metric-item"><strong data-count="<?= (int) ($heroCopy['m1_val'] ?? 3) ?>"
                data-suffix="<?= $h($heroCopy['m1_suffix'] ?? ' Months') ?>"><?= $h(($heroCopy['m1_val'] ?? '3') . ($heroCopy['m1_suffix'] ?? ' Months')) ?></strong><span><?= $h($heroCopy['m1_label'] ?? 'Intensive Training') ?></span>
            </div>
            <div class="metric-item"><strong data-count="<?= (int) ($heroCopy['m2_val'] ?? 100) ?>"
                data-suffix="<?= $h($heroCopy['m2_suffix'] ?? '%') ?>"><?= $h(($heroCopy['m2_val'] ?? '100') . ($heroCopy['m2_suffix'] ?? '%')) ?></strong><span><?= $h($heroCopy['m2_label'] ?? 'Live Projects') ?></span>
            </div>
            <div class="metric-item"><strong data-count="<?= (int) ($heroCopy['m3_val'] ?? 12) ?>"
                data-suffix="<?= $h($heroCopy['m3_suffix'] ?? ' Weeks') ?>"><?= $h(($heroCopy['m3_val'] ?? '12') . ($heroCopy['m3_suffix'] ?? ' Weeks')) ?></strong><span><?= $h($heroCopy['m3_label'] ?? 'Structured Roadmap') ?></span>
            </div>
          </div>
        </div>
      </div>

      <div class="px-layer">
        <div class="hero-stage hero-anim">
          <div class="hero-orbit-rings" aria-hidden="true">
            <span class="orbit-ring r1"></span>
            <span class="orbit-ring r2"></span>
          </div>

          <!-- Floating Status Pill Top (Positioned cleanly above simulator chrome) -->
          <div class="float-badge fb-top" aria-hidden="true">
            <span class="fb-dot"></span>
            <div><strong><?= $h($heroSim['top_title']) ?></strong><small><?= $h($heroSim['top_sub']) ?></small></div>
          </div>

          <!-- Interactive Auto-Cycling 3-Mode Studio Playground -->
          <div class="sim-card" id="simCard" data-tilt="4">
            <div class="sim-chrome">
              <div class="sim-chrome-left">
                <div class="sim-dots" aria-hidden="true"><span></span><span></span><span></span></div>
                <span class="sim-live-tag" id="simAutoStatus"><span class="live-pulse"></span>Auto Demo</span>
              </div>
              <div class="sim-tabs" role="tablist" aria-label="Interactive career track preview">
                <button type="button" role="tab" class="sim-tab is-active" data-sim="code"
                  aria-selected="true">&lt;/&gt; <?= $h($heroSim['tab_code']) ?></button>
                <button type="button" role="tab" class="sim-tab" data-sim="design" aria-selected="false">&#10022;
                  <?= $h($heroSim['tab_design']) ?></button>
                <button type="button" role="tab" class="sim-tab" data-sim="office" aria-selected="false">&#8862;
                  <?= $h($heroSim['tab_office']) ?></button>
              </div>
              <div class="sim-progress" aria-hidden="true"><span id="simProgressBar"></span></div>
            </div>

            <div class="sim-viewport">
              <!-- Panel 1: Code Typing -> Live Website Build -->
              <div class="sim-pane is-active" data-sim-pane="code">
                <div class="sim-code-head">
                  <span class="sim-file"><?= $h($heroSim['code_file']) ?></span>
                  <span class="sim-pill-ok" id="simCodeBadge"><?= $h($heroSim['code_badge']) ?></span>
                </div>

                <div class="sim-split">
                  <div class="sim-editor-box">
                    <div class="editor-gutter" aria-hidden="true">
                      <span>1</span><span>2</span><span>3</span><span>4</span><span>5</span>
                    </div>
                    <pre class="sim-code" id="simCodeTarget"
                      aria-live="off"><code><span class="sim-line is-shown"><span class="c-muted">// 1. Navbar Component</span></span><span class="sim-line" data-build-step="1"><span class="c-kw">&lt;nav&gt;</span><span class="c-str">WeNext Studio</span><span class="c-kw">&lt;/nav&gt;</span></span><span class="sim-line" data-build-step="2"><span class="c-kw">$hero</span> = <span class="c-str">"<?= $h($heroSim['site_title']) ?>"</span>;</span><span class="sim-line" data-build-step="3"><span class="c-fn">&lt;btn</span> <span class="c-num">coral</span><span class="c-fn">&gt;</span><?= $h($heroSim['site_btn']) ?><span class="c-fn">&lt;/btn&gt;</span></span><span class="sim-line" data-build-step="4"><span class="c-fn">deploySite</span>(<span class="c-str">"live"</span>);<span class="code-caret" aria-hidden="true"></span></span></code></pre>
                  </div>

                  <div class="sim-browser-box" id="simBuiltSite">
                    <div class="mini-browser-bar">
                      <span class="mb-dots" aria-hidden="true"><i></i><i></i></span>
                      <span class="mb-url"><?= $h($heroSim['site_url']) ?></span>
                      <span class="mb-live" id="mbLiveState">Building</span>
                    </div>
                    <div class="mini-site-canvas">
                      <div class="ms-nav" data-site-part="1">
                        <span class="ms-logo">WKT</span>
                        <span class="ms-links"><i></i><i></i></span>
                      </div>
                      <div class="ms-hero" data-site-part="2">
                        <span class="ms-chip"><?= $h($heroSim['site_chip']) ?></span>
                        <strong><?= $h($heroSim['site_title']) ?></strong>
                      </div>
                      <div class="ms-actions" data-site-part="3">
                        <span class="ms-btn"><?= $h($heroSim['site_btn']) ?></span>
                        <span class="ms-stat"><?= $h($heroSim['site_stat']) ?></span>
                      </div>
                    </div>
                  </div>
                </div>

                <div class="sim-terminal">
                  <span class="term-prompt">&gt;_</span>
                  <span id="simTerminalLine"><?= $h($heroSim['terminal_text']) ?></span>
                </div>
              </div>

              <!-- Panel 2: Graphic Design Artboard & Live Vector Work -->
              <div class="sim-pane" data-sim-pane="design">
                <div class="sim-code-head">
                  <span class="sim-file"><?= $h($heroSim['design_file']) ?></span>
                  <span class="sim-pill-ok" id="simDesignBadge">Drawing Vector Path...</span>
                </div>

                <div class="sim-design-studio">
                  <div class="design-toolbar" aria-hidden="true">
                    <span class="dt-tool is-active" data-tool="move" title="Move">&#9654;</span>
                    <span class="dt-tool" data-tool="pen" title="Pen Vector">&#9998;</span>
                    <span class="dt-tool" data-tool="type" title="Typography">T</span>
                    <span class="dt-tool" data-tool="palette" title="Color Tokens">&#9673;</span>
                  </div>

                  <div class="design-artboard" id="simPoster" data-accent="coral">
                    <span class="snap-guide snap-x" aria-hidden="true"></span>
                    <span class="snap-guide snap-y" aria-hidden="true"></span>

                    <!-- Animated Vector Bezier Curve & Anchor Nodes -->
                    <svg class="pen-vector-svg" viewBox="0 0 220 140" fill="none" aria-hidden="true">
                      <path class="vector-stroke" id="designVectorPath" d="M18 112 C 62 24, 134 128, 202 32"
                        stroke="currentColor" stroke-width="3" stroke-linecap="round" />
                      <line class="vector-handle" x1="18" y1="112" x2="62" y2="24" stroke="rgba(255,255,255,0.45)"
                        stroke-width="1" stroke-dasharray="3 3" />
                      <circle class="vector-node vn1" cx="18" cy="112" r="4.5" />
                      <circle class="vector-node vn2" cx="110" cy="74" r="4" />
                      <circle class="vector-node vn3" cx="202" cy="32" r="4.5" />
                    </svg>

                    <div class="artboard-card">
                      <span class="poster-tag" id="posterTagText"><?= $h($heroSim['design_tag']) ?></span>
                      <h4 id="posterTitleText"><?= $h($heroSim['design_title']) ?></h4>
                      <div class="poster-meta">
                        <span class="pm-pill" id="designStepLabel">Aligning Grid 12px</span>
                        <span class="pm-size">1080 &times; 1350</span>
                      </div>
                    </div>

                    <span class="design-cursor" id="designCursor" aria-hidden="true">
                      <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                        <path d="M2 1.5L13.5 7.2L8.2 8.7L6.3 14L2 1.5Z" fill="#B3926F" stroke="#ffffff"
                          stroke-width="1.4" stroke-linejoin="round" />
                      </svg>
                    </span>
                  </div>

                  <div class="sim-swatches">
                    <small>Live Layers &amp; Tokens</small>
                    <button type="button" class="swatch-btn is-active" data-poster-accent="coral"><span
                        class="sw sw-coral"></span>Prussian Lion</button>
                    <button type="button" class="swatch-btn" data-poster-accent="ocean"><span
                        class="sw sw-ocean"></span>Columbia Blue</button>
                    <button type="button" class="swatch-btn" data-poster-accent="sky"><span
                        class="sw sw-sky"></span>Warm
                      Wheat</button>
                    <div class="layer-chip" id="designExportChip">Export: Brand_Deck.svg</div>
                  </div>
                </div>
              </div>

              <!-- Panel 3: Data Operator Entries & Excel Issue Fixing -->
              <div class="sim-pane" data-sim-pane="office">
                <div class="sim-code-head">
                  <span class="sim-file"><?= $h($heroSim['office_file']) ?></span>
                  <span class="sim-pill-ok" id="simOfficeBadge">Entering Records...</span>
                </div>

                <div class="sim-formula-bar">
                  <span class="fx">fx</span>
                  <code id="simFormulaText">Entering Row 02: Priya K. &rarr; Ops...</code>
                </div>

                <div class="xl-grid" id="simExcelGrid" role="region"
                  aria-label="Automated spreadsheet entry and formula repair demo">
                  <div class="xl-head">
                    <span>ID</span><span>Student</span><span>Track</span><span>CTC / Score</span>
                  </div>
                  <div class="xl-row is-entered" data-xl-row="1">
                    <span>101</span><span>Aarav S.</span><span>Full Stack</span><span class="xl-val">42,500</span>
                  </div>
                  <div class="xl-row" data-xl-row="2" id="xlErrorRow">
                    <span>102</span><span>Priya K.</span><span>MIS Ops</span><span class="xl-val xl-cell-fix"
                      id="xlFixCell">#REF!</span>
                  </div>
                  <div class="xl-row" data-xl-row="3">
                    <span>103</span><span>Rohan M.</span><span>Graphics</span><span class="xl-val">38,900</span>
                  </div>
                  <div class="xl-row xl-total" data-xl-row="4">
                    <span>SUM</span><span>3 Verified</span><span>Audit</span><span class="xl-val"
                      id="xlTotalCell">#VALUE!</span>
                  </div>
                </div>

                <div class="sim-terminal xl-term">
                  <span class="term-prompt" id="xlStatusDot">!</span>
                  <span id="xlStatusLine">Scanning rows for formula mismatches...</span>
                </div>
              </div>
            </div>

            <div class="sim-foot">
              <span id="simFootCaption"><?= $h($heroSim['foot_caption']) ?></span>
              <a href="#enroll" class="sim-cta"><?= $h($heroSim['foot_cta']) ?></a>
            </div>
          </div>

          <!-- Floating Certificate Pill Bottom (Offset left so it never overlaps CTA) -->
          <div class="float-badge fb-bottom" aria-hidden="true">
            <span class="fb-tag">WKT</span>
            <div><strong><?= $h($heroSim['bottom_title']) ?></strong><small><?= $h($heroSim['bottom_sub']) ?></small>
            </div>
          </div>
        </div>
      </div>
    </div>
  </header>

  <!-- ===== SKILLS TICKER RIBBON ===== -->
  <div class="ticker-band" aria-label="Skills you will learn">
    <div class="ticker-track">
      <?php foreach ([0, 1] as $pass):
        foreach ($cfg['skills_ticker'] as $skill): ?>
          <span<?= $pass ? ' aria-hidden="true"' : '' ?>><?= $h($skill) ?></span>
          <?php endforeach; endforeach; ?>
    </div>
  </div>

  <!-- ===== FEATURE HIGHLIGHTS STRIP ===== -->
  <div class="feat" id="featStrip" aria-label="Program highlights">
    <div class="wrap">
      <div class="feat-grid">
        <?php foreach ($cfg['features'] as $idx => $f): ?>
          <div class="fi <?= $h($f[3]) ?><?= $idx === 0 ? ' is-live' : '' ?>">
            <div class="fi-card">
              <span class="fi-beam" aria-hidden="true"></span>
              <div class="fi-ico"><?= $featIcons[$f[0]] ?? '' ?></div>
              <div class="fi-copy">
                <b><?= $h($f[1]) ?><br><?= $h($f[2]) ?></b>
                <span class="fi-sub"><?= $h($f[4]) ?></span>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <main>
    <!-- ===== ABOUT: COMPONENT-DRIVEN BENTO GRID ===== -->
    <section id="about">
      <div class="sec-bg" aria-hidden="true">
        <div class="sec-bg-grid-soft"></div>
        <span class="sec-ring sec-ring-about" data-parallax="0.16"></span>
      </div>
      <div class="wrap">
        <div class="about-head">
          <div class="rv">
            <span class="tag is-live">01 &middot; About Us</span>
            <h2>Empowering skills. <span class="grad serif-word">Building careers.</span></h2>
          </div>
          <div class="about-copy-col rv">
            <p>WeNext, an initiative by WeKnow Technologies Pvt. Ltd., bridges academic learning and real industry
              execution. Learners work with real workflows, live projects, and dedicated mentorship to graduate
              confident and job-ready.</p>
            <div class="about-micro-stats" aria-hidden="true">
              <span><strong>3 Months</strong> Training</span>
              <span><strong>Live</strong> Projects</span>
              <span><strong>1:1</strong> Mentorship</span>
            </div>
          </div>
        </div>

        <div class="cards3">
          <!-- Card 1: Deep Ocean Vision Card with Live Telemetry & Animated Trajectory -->
          <article class="fc dark rv" data-tilt="3">
            <div class="fc-head">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24">
                  <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
                  <circle cx="12" cy="12" r="3" />
                </svg></span>
              <span class="fc-badge">Vision</span>
            </div>
            <h3>Tomorrow’s <span class="serif-inline">Professionals</span></h3>
            <p>Equipping students with hands-on technical skills, real project experience, and career readiness.</p>
            <div class="vision-pills" aria-hidden="true">
              <span><strong>3 Months</strong> Training</span>
              <span><strong>12 Weeks</strong> Roadmap</span>
              <span><strong>1:1</strong> Mentor Guidance</span>
            </div>
            <div class="bento-spark" aria-hidden="true">
              <div class="spark-kpis">
                <span class="spark-pill"><i class="sp-dot"></i>Skill Growth</span>
                <span class="spark-metric">12 Weeks</span>
              </div>
              <svg viewBox="0 0 260 66" fill="none">
                <path class="spark-grid" d="M0 54H260M0 32H260M0 10H260" />
                <path class="spark-area" d="M8 54 C 58 50, 88 36, 134 29 C 176 23, 210 13, 252 8 L 252 62 L 8 62 Z" />
                <path class="spark-line" d="M8 54 C 58 50, 88 36, 134 29 C 176 23, 210 13, 252 8" />
                <circle class="spark-dot" cx="252" cy="8" r="4.5" />
              </svg>
              <div class="spark-foot">
                <span>Week 01</span>
                <span>Week 12</span>
              </div>
            </div>
          </article>

          <!-- Card 2: Auto-Cycling Studio Methodology Card -->
          <article class="fc rv" id="aboutPipeCard" data-tilt="3" style="--d:.08s">
            <div class="fc-head">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24">
                  <rect x="3" y="4" width="18" height="12" rx="2" />
                  <path d="M2 20h20M9.5 8.5L8 10l1.5 1.5M14.5 8.5L16 10l-1.5 1.5" />
                </svg></span>
              <span class="fc-badge">How You Learn</span>
            </div>
            <h3>Learning by <span class="serif-inline">Doing</span></h3>
            <p>Every week follows a clear, practical build cycle:</p>
            <div class="pipe-box">
              <div class="pipe-pills" role="tablist" aria-label="Learning pipeline stages">
                <button type="button" class="pipe-pill is-active" data-pipe-idx="0"
                  data-pipe="Plan and structure real project requirements."
                  data-deliverable="Step 01 · Project Plan">01 Plan</button>
                <button type="button" class="pipe-pill" data-pipe-idx="1"
                  data-pipe="Build real websites, designs, and office workflows."
                  data-deliverable="Step 02 · Hands-on Build">02 Build</button>
                <button type="button" class="pipe-pill" data-pipe-idx="2"
                  data-pipe="Review with mentors and add to your portfolio."
                  data-deliverable="Step 03 · Portfolio Ready">03 Ship</button>
              </div>
              <div class="pipe-track" aria-hidden="true"><span id="pipeProgress" style="width: 33.3%;"></span></div>
              <div class="pipe-output">
                <svg class="pipe-art" data-stage="0" viewBox="0 0 300 116" aria-hidden="true"
                  fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                  <defs>
                    <g id="pipeSite">
                      <rect x="3" y="5" width="156" height="88" rx="9" fill="currentColor" opacity=".1" stroke="none"/>
                      <rect width="156" height="88" rx="9" fill="white"/>
                      <path d="M1 16h154"/>
                      <path d="M10 8h.1m6 0h.1m6 0h.1" stroke="var(--lion)" stroke-width="4"/>
                      <rect x="86" y="25" width="60" height="38" rx="4" fill="#cfe4f5" stroke="none"/>
                      <path d="M86 59l19-19 14 14 10-9 17 14v4H86Z" fill="#5686a6" stroke="none"/>
                      <circle cx="124" cy="35" r="5" fill="var(--lion)" stroke="none"/>
                      <path d="M13 30h52m-52 8h36" stroke-width="5"/>
                      <path d="M12 47h58m-58 5h44" opacity=".4"/>
                      <path d="M14 61h24" stroke="var(--lion)" stroke-width="6"/>
                      <path d="M16 76h31m16 0h31m16 0h30" stroke="#dce9ed" stroke-width="10"/>
                    </g>
                  </defs>
                  <!-- Plan -->
                  <g class="pipe-scene">
                    <path class="pipe-draw" pathLength="1" d="M48 37h18q8 0 8 8v13h152V37h26m-26 21v24h26" stroke="var(--lion)"/>
                    <rect x="83" y="12" width="134" height="92" rx="9" fill="white"/>
                    <path d="M83 29h134M94 21h16m68 0h7m8 0h11"/>
                    <g class="pipe-pop">
                      <rect x="94" y="39" width="51" height="39" rx="3" fill="#e0edf6"/>
                      <path d="M96 41l47 35m0-35L96 76" opacity=".45"/>
                      <path d="M155 43h46m-46 9h33m-33 8h42"/>
                      <rect x="155" y="68" width="25" height="9" rx="3" fill="var(--lion)" stroke="none"/>
                      <path d="M94 90h111" stroke-dasharray="4 5" opacity=".5"/>
                    </g>
                    <g fill="white">
                      <rect x="16" y="21" width="32" height="32" rx="8"/>
                      <rect x="252" y="23" width="28" height="28" rx="7"/>
                      <rect x="252" y="68" width="28" height="28" rx="7"/>
                    </g>
                    <path d="M25 32h14m-14 5h14m-14 5h8M260 37h12m-6-6v12M260 82l4 4 8-9"/>
                  </g>
                  <!-- Build -->
                  <g class="pipe-scene">
                    <rect x="22" y="9" width="145" height="91" rx="9" fill="currentColor"/>
                    <path d="M34 20h.1m7 0h.1m7 0h.1" stroke="var(--lion)" stroke-width="4"/>
                    <path d="M23 29h143M37 39v49" stroke="white" opacity=".25"/>
                    <g stroke-width="4">
                      <path class="pipe-draw" pathLength="1" d="M48 41h29m9 0h24M60 52h34M60 63h49M48 85h23" stroke="#b6dcf6"/>
                      <path class="pipe-draw" pathLength="1" d="M104 52h11M60 74h19m9 0h19" stroke="#e2bc91"/>
                    </g>
                    <use href="#pipeSite" x="121" y="20" class="pipe-pop"/>
                  </g>
                  <!-- Ship -->
                  <g class="pipe-scene">
                    <use href="#pipeSite" x="66" y="13"/>
                    <g class="pipe-pop">
                      <circle cx="219" cy="79" r="25" fill="currentColor" stroke="white" stroke-width="4"/>
                      <path class="pipe-draw" pathLength="1" d="M208 79l8 8 15-17" stroke="white" stroke-width="4"/>
                      <path d="M38 35h14m-7-7v14m200-11h16m-8-8v16M34 81l6-6m215 12 7 5" stroke="var(--lion)" stroke-width="3"/>
                    </g>
                  </g>
                </svg>
                <span id="pipeOutput">Plan and structure real project requirements.</span>
              </div>
              <span class="pipe-deliv" id="pipeDeliverable">Step 01 · Project Plan</span>
            </div>
          </article>

          <!-- Card 3: Interactive Commitments Card -->
          <article class="fc soft rv" id="aboutCommitCard" data-tilt="3" style="--d:.16s">
            <div class="fc-head">
              <span class="ico" aria-hidden="true"><svg viewBox="0 0 24 24">
                  <circle cx="12" cy="9" r="6" />
                  <path d="M8.5 14L7 22l5-3 5 3-1.5-8" />
                </svg></span>
              <span class="fc-badge">Our Promise</span>
            </div>
            <h3>Our <span class="serif-inline">Commitment</span></h3>
            <ul class="ticks" id="commitList">
              <?php foreach ($cfg['commitments'] as $ci => $t): ?>
                <li class="<?= $ci === 0 ? 'is-focused' : '' ?>"><svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M5 12.5l4.5 4.5L19 7.5" />
                  </svg><span><?= $h($t) ?></span></li>
              <?php endforeach; ?>
            </ul>
            <div class="commit-foot">
              <span class="commit-dot" aria-hidden="true"></span>
              <span>Practical Training Focus</span>
            </div>
          </article>
        </div>

        <!-- 2-Card Editorial Studio Showcase (DB-Driven Image, Quotes & Schedule) -->
        <?php $firstSched = $studioSchedules[0] ?? []; ?>
        <div class="studio-bento rv" id="studioBento">
          <!-- Left: Sunset-Ocean Student Feature Card + Tilted Glass Tiles -->
          <div class="sb-hero-card" data-tilt="2.5">
            <img class="sb-bg-img" src="<?= $h($studioBento['bg_image']) ?>" alt="" loading="lazy">
            <div class="sb-scrim" aria-hidden="true"></div>

            <div class="sb-content">
              <div class="sb-copy">
                <span class="sb-eyebrow"><?= $h($studioBento['eyebrow']) ?></span>
                <h3><?= $h($studioBento['headline']) ?></h3>
                <p><?= $h($studioBento['subtext']) ?></p>
                <a class="sb-cta" href="#course">
                  <?= $h($studioBento['cta_label']) ?>
                  <svg viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M5 12h14M13 6l6 6-6 6" />
                  </svg>
                </a>
              </div>

              <div class="sb-glass-cluster" aria-hidden="true">
                <div class="sb-tile sb-tile-ico">
                  <svg viewBox="0 0 24 24">
                    <path d="M2 10l10-5 10 5-10 5-10-5z" />
                    <path d="M6 12v5c3 2.5 9 2.5 12 0v-5" />
                  </svg>
                </div>
                <div class="sb-tile sb-tile-quote" id="sbQuoteCard"
                  data-quotes="<?= $h(json_encode($studioBento['quotes'] ?? [])) ?>">
                  <p id="sbQuoteText"><?= $h($studioBento['quotes'][0] ?? 'A brighter you, a bolder tomorrow.') ?></p>
                  <div class="sb-quote-dots" id="sbQuoteDots">
                    <?php foreach ((array) ($studioBento['quotes'] ?? ['']) as $qi => $_q): ?>
                      <span class="<?= $qi === 0 ? 'is-on' : '' ?>"></span>
                    <?php endforeach; ?>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Right: Deep Prussian Interactive Daily Studio Schedule Widget -->
          <div class="sb-schedule-card" id="sbScheduleCard">
            <svg class="sb-horizon" viewBox="0 0 400 120" preserveAspectRatio="none" aria-hidden="true">
              <path d="M0 120 L0 88 Q 90 54, 185 84 T 400 66 L 400 120 Z" fill="rgba(209,226,243,0.06)" />
              <path d="M0 120 L0 96 Q 130 72, 240 94 T 400 84 L 400 120 Z" fill="rgba(179,146,111,0.14)" />
            </svg>
            <div class="sb-sched-head">
              <strong id="sbDayTitle"><?= $h($firstSched['day_title'] ?? 'Mon, Batch 2026') ?></strong>
              <div class="sb-sched-nav">
                <span class="sb-today-pill" id="sbTodayBadge"><?= $h($firstSched['badge_text'] ?? 'Today') ?></span>
                <button type="button" class="sb-day-btn" id="sbPrevDay"
                  aria-label="Previous day schedule">&lsaquo;</button>
                <button type="button" class="sb-day-btn" id="sbNextDay" aria-label="Next day schedule">&rsaquo;</button>
              </div>
            </div>
            <div class="sb-hours" aria-hidden="true">
              <span>10AM</span><span>12PM</span><span>2PM</span><span>4PM</span><span>6PM</span>
            </div>
            <div class="sb-lanes">
              <div class="sb-event ev-coral" id="sbEv1"
                style="grid-column: <?= $h($firstSched['ev1_span'] ?? '1 / 4') ?>;">
                <b><?= $h($firstSched['ev1_title'] ?? 'Full Stack Lab') ?></b>
                <small><?= $h($firstSched['ev1_time'] ?? '10:00 AM – 12:30 PM') ?></small>
              </div>
              <div class="sb-event ev-white" id="sbEv2"
                style="grid-column: <?= $h($firstSched['ev2_span'] ?? '4 / 6') ?>;">
                <b><?= $h($firstSched['ev2_title'] ?? 'Mentor Review') ?></b>
                <small><?= $h($firstSched['ev2_time'] ?? '4:00 PM – 5:30 PM') ?></small>
              </div>
              <div class="sb-event ev-white" id="sbEv3"
                style="grid-column: <?= $h($firstSched['ev3_span'] ?? '3 / 5') ?>;">
                <b><?= $h($firstSched['ev3_title'] ?? 'Design Critique') ?></b>
                <small><?= $h($firstSched['ev3_time'] ?? '1:00 PM – 2:30 PM') ?></small>
              </div>
              <div class="sb-event ev-mint" id="sbEv4"
                style="grid-column: <?= $h($firstSched['ev4_span'] ?? '2 / 6') ?>;">
                <b><?= $h($firstSched['ev4_title'] ?? 'Live Project Sprint') ?></b>
                <small><?= $h($firstSched['ev4_time'] ?? '11:30 AM – 5:30 PM') ?></small>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ===== COURSES: DYNAMIC DB COURSES & UPLOADED IMAGES ===== -->
    <section id="course">
      <div class="sec-bg" aria-hidden="true">
        <div class="sec-bg-dots"></div>
        <span class="ambient-orb sec-orb-course"></span>
      </div>
      <div class="wrap">
        <div class="px-layer">
          <div class="rv course-intro">
            <span class="tag">02 &middot; Our Courses</span>
            <h2>Pick the path that <span class="serif-word">fits you</span></h2>
            <p class="lead">Preview the 12-week syllabus or click any course pill to enroll instantly.</p>
          </div>
        </div>

        <div class="grid">
          <?php $i = 0;
          $trackPhotos = [
            'technical' => 'assets/image/course-dev.jpg',
            'graphics' => 'assets/image/course-design.jpg',
            'non-technical' => 'assets/image/course-office.jpg',
          ];
          foreach ($homeCourseCategories as $key => $cat):
            $n = count($cat['courses']);
            $firstCourseTitle = $cat['courses'][0]['title'] ?? '';
            $trackPhotoSrc = $trackPhotos[$key] ?? $trackPhotos['non-technical'];
            ?>
            <article class="cc rv" data-cat="<?= $h($key) ?>" data-tilt="3" style="--d:<?= $i++ * 0.08 ?>s">
              <div class="cc-top <?= $h($key) ?>">
                <img class="cc-photo" src="<?= $h($trackPhotoSrc) ?>" alt="" loading="lazy" decoding="async">
                <span class="cc-photo-scrim" aria-hidden="true"></span>
                <span class="cc-count"><?= $n === 0 ? 'Coming soon' : $n . ($n === 1 ? ' course' : ' courses') ?></span>
              </div>

              <div class="cc-body">
                <span class="meta"><?= $h($cat['label']) ?></span>
                <h3><?= $h($cat['heading']) ?></h3>
                <p><?= $h($cat['description']) ?></p>
                <?php if ($n > 0): ?>
                  <ul class="chips">
                    <?php foreach (array_unique(array_column($cat['courses'], 'title')) as $title):
                      $chipLabel = ($key === 'technical' && stripos($title, 'web') !== false)
                        ? $title . ' (PHP / MERN)'
                        : $title;
                      ?>
                      <li><a class="chip-link" href="#enroll" data-enroll-course="<?= $h($title) ?>"><?= $h($chipLabel) ?></a>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                <?php else: ?>
                  <div class="course-empty">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <path d="M4 5.5A2.5 2.5 0 0 1 6.5 3H20v17H6.5A2.5 2.5 0 0 1 4 17.5z" />
                      <path d="M4 17.5A2.5 2.5 0 0 1 6.5 15H20M8 7h8M8 10h6" />
                    </svg>
                    <span><strong>New courses are on the way</strong><small>Check back soon for the latest
                        options.</small></span>
                  </div>
                <?php endif; ?>
                <div class="cc-act">
                  <button type="button" class="explore explore-btn" data-syllabus-cat="<?= $h($key) ?>">Preview syllabus
                    <span aria-hidden="true">&rarr;</span></button>
                  <a class="btn btn-coral btn-sm" href="#enroll" <?= $firstCourseTitle !== '' ? ' data-enroll-course="' . $h($firstCourseTitle) . '"' : '' ?>>Enroll</a>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <?php if (!empty($teamMembers)): ?>
      <!-- ===== MENTORS & TRAINERS: DYNAMIC DB PROFILES + ROLE FILTERS + FLOATING SUMMARY ===== -->
      <section id="mentors">
        <div class="sec-bg" aria-hidden="true">
          <div class="sec-bg-dots"></div>
        </div>
        <div class="wrap">
            <?php
            $mentorRoleCounts = [];
            foreach ($teamMembers as $tmItem) {
              $rLabel = trim((string) ($tmItem['role'] ?? 'Software Developer'));
              if ($rLabel === '') {
                $rLabel = 'Software Developer';
              }
              $mentorRoleCounts[$rLabel] = ($mentorRoleCounts[$rLabel] ?? 0) + 1;
            }
            $totalMentors = count($teamMembers);
            ?>
          <div class="px-layer">
            <div class="mentors-head rv">
              <span class="mentors-top-pill">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                  stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                  <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                  <circle cx="9" cy="7" r="4" />
                  <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                  <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                </svg>
                Our Mentors &amp; Trainers
              </span>

              <div class="mentors-hero-row">
                <div class="mentors-hero-copy">
                  <h2>
                    Learn Directly from
                    <span class="serif-word mentors-accent">
                      Real Builders
                      <svg class="mentors-swoosh" viewBox="0 0 220 14" fill="none" preserveAspectRatio="none"
                        aria-hidden="true">
                        <path d="M3 11.5C68 3 150 2 217 9.5" stroke="currentColor" stroke-width="3.2"
                          stroke-linecap="round" />
                      </svg>
                    </span>
                  </h2>
                  <p class="lead">Get guided by industry experts who build, deploy, and scale real-world solutions. Learn
                    from their practical experience, not just theory.</p>
                </div>

                <div class="mentors-highlights" aria-label="Training mentorship highlights">
                  <div class="mh-item">
                    <span class="mh-ic" aria-hidden="true">
                      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="16 18 22 12 16 6" />
                        <polyline points="8 6 2 12 8 18" />
                      </svg>
                    </span>
                    <div class="mh-txt">
                      <strong>Industry</strong>
                      <span>Professionals</span>
                    </div>
                  </div>
                  <div class="mh-item">
                    <span class="mh-ic" aria-hidden="true">
                      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path
                          d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z" />
                        <path
                          d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z" />
                        <path d="M9 12H4s.55-3.03 2-4c1.62-1.08 5 0 5 0" />
                        <path d="M12 15v5s3.03-.55 4-2c1.08-1.62 0-5 0-5" />
                      </svg>
                    </span>
                    <div class="mh-txt">
                      <strong>Real-World</strong>
                      <span>Experience</span>
                    </div>
                  </div>
                  <div class="mh-item">
                    <span class="mh-ic" aria-hidden="true">
                      <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <polygon points="12 2 2 7 12 12 22 7 12 2" />
                        <polyline points="2 17 12 22 22 17" />
                        <polyline points="2 12 12 17 22 12" />
                      </svg>
                    </span>
                    <div class="mh-txt">
                      <strong>Project-Driven</strong>
                      <span>Learning</span>
                    </div>
                  </div>
                </div>
              </div>

              <div class="mentors-filter-bar">
                <label for="mentorRole" class="mf-role-label">Filter by role</label>
                <div class="mf-role-field ctl ic-filter">
                  <select id="mentorRole" class="choice-select" aria-controls="mentorsGrid">
                    <option value="all">All Mentors (<?= $totalMentors ?>)</option>
                      <?php foreach ($mentorRoleCounts as $roleLabel => $roleCount): ?>
                      <option value="<?= $h(strtolower($roleLabel)) ?>"><?= $h($roleLabel) ?> (<?= $roleCount ?>)</option>
                      <?php endforeach; ?>
                  </select>
                </div>
                <div class="mf-pills" role="group" aria-label="Filter mentors by role">
                  <button type="button" class="mf-pill is-active" data-mentor-filter="all" aria-pressed="true">
                    All Mentors <span class="mf-cnt"><?= $totalMentors ?></span>
                  </button>
                    <?php foreach ($mentorRoleCounts as $roleLabel => $roleCount): ?>
                    <button type="button" class="mf-pill" data-mentor-filter="<?= $h(strtolower($roleLabel)) ?>"
                      aria-pressed="false">
                        <?= $h($roleLabel) ?> <span class="mf-cnt"><?= $roleCount ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
                <span class="mf-showing" role="status" aria-atomic="true">Showing <strong
                    id="mentorVisibleCount"><?= $totalMentors ?></strong> of <?= $totalMentors ?> builders</span>
              </div>
            </div>
          </div>

          <div class="mentors-grid" id="mentorsGrid">
              <?php foreach ($teamMembers as $ti => $tm):
                $tmSkills = array_values(array_filter(array_map('trim', explode(',', (string) ($tm['skills'] ?? '')))));
                $tmPrimaryTrack = trim((string) explode(',', (string) ($tm['track'] ?? ''))[0]);
                $tmRoleVal = trim((string) ($tm['role'] ?? 'Software Developer'));
                ?>
              <article class="tm-card rv" tabindex="0"
                data-role="<?= $h(strtolower($tmRoleVal === '' ? 'Software Developer' : $tmRoleVal)) ?>"
                style="--d:<?= ($ti % 4) * 0.06 ?>s">
                <div class="tm-photo-wrap">
                  <img class="tm-photo" src="<?= $h($tm['image']) ?>"
                    alt="<?= $h($tm['name']) ?> &mdash; <?= $h($tm['role']) ?>" loading="lazy" decoding="async">
                  <span class="tm-scrim" aria-hidden="true"></span>

                  <div class="tm-badges">
                    <span class="tm-exp"><i aria-hidden="true"></i><?= $h($tm['experience']) ?></span>
                      <?php if ($tmPrimaryTrack !== ''): ?>
                      <span class="tm-track"><?= $h($tmPrimaryTrack) ?></span>
                      <?php endif; ?>
                  </div>

                  <div class="tm-base">
                    <h3><?= $h($tm['name']) ?></h3>
                    <span class="tm-role"><?= $h($tm['role']) ?></span>
                    <span class="tm-hint" aria-hidden="true">View expertise &rarr;</span>
                  </div>
                </div>

                <!-- Floating Summary Panel (reveals cleanly on hover / focus / tap) -->
                <div class="tm-float-sheet" aria-label="<?= $h($tm['name']) ?> trainer details">
                  <div class="tm-sheet-top">
                    <div>
                      <span class="tm-sheet-track"><?= $h($tm['track']) ?></span>
                      <h4><?= $h($tm['name']) ?></h4>
                      <span class="tm-sheet-role"><?= $h($tm['role']) ?></span>
                    </div>
                    <span class="tm-sheet-exp"><?= $h($tm['experience']) ?></span>
                  </div>
                  <p class="tm-sheet-summary"><?= $h($tm['summary']) ?></p>
                    <?php if ($tmSkills !== []): ?>
                    <div class="tm-sheet-skills-wrap">
                      <span class="tm-sheet-label">Core Expertise</span>
                      <div class="tm-sheet-skills">
                          <?php foreach ($tmSkills as $sk): ?>
                          <span><?= $h($sk) ?></span>
                          <?php endforeach; ?>
                      </div>
                    </div>
                    <?php endif; ?>
                </div>
              </article>
              <?php endforeach; ?>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <!-- ===== OUR PARTNERS (PRESERVED COMPONENT · UPDATED SKY/OCEAN/CORAL BACKGROUND & SIZE) ===== -->
    <section id="partners">
      <div class="sec-bg" aria-hidden="true">
        <div class="sec-bg-grid-soft"></div>
        <span class="sec-ring sec-ring-partners" data-parallax="0.16"></span>
      </div>
      <div class="wrap">
        <div class="px-layer">
          <div class="rv">
            <span class="tag">03 &middot; Our Partners</span>
            <h2>Our <span class="serif-word">partners</span></h2>
            <p class="lead">The teams we grow with, and the experience they bring to every learner.</p>
          </div>
        </div>
        <div class="pstage">
          <?php foreach ($partners as $i => $p): ?>
            <?php if ($i === 1): ?>
              <div class="hubwrap" aria-hidden="true"><span class="line"></span><span class="dot"></span><span
                  class="hub">We<br>Next</span></div>
            <?php endif; ?>
            <div class="pwrap rv" style="--d:<?= $i ? '.15s' : '0s' ?>">
              <?php if (!empty($p[4])): ?>
                <a class="pc" href="<?= $h($p[4]) ?>" aria-label="<?= $h($p[0]) ?> website">
                  <?php else: ?>
                  <article class="pc">
                      <?php endif; ?>
                    <?php if (!empty($p[3])): ?>
                    <div class="ring partner-logo" aria-label="<?= $h($p[0]) ?> logo"><img src="<?= $h($p[3]) ?>"
                        alt="<?= $h($p[0]) ?> logo"></div>
                    <?php else: ?>
                    <div class="ring" aria-hidden="true"><?= $h($p[1]) ?></div>
                    <?php endif; ?>
                  <h4><?= $h($p[0]) ?></h4>
                  <div class="pline"></div>
                  <p><?= $h($p[2]) ?></p>
                      <?= !empty($p[4]) ? '</a>' : '</article>' ?>
            </div>
          <?php endforeach; ?>
        </div>
        <p class="mcap">What our partners bring to your learning</p>
        <div class="marquee">
          <ul class="mtrack">
            <?php foreach ([0, 1] as $pass):
              foreach ($benefits as $b): ?>
                <li<?= $pass ? ' aria-hidden="true"' : '' ?>><?= $h($b) ?></li>
                <?php endforeach; endforeach; ?>
          </ul>
        </div>
      </div>
    </section>

    <!-- ===== HOW IT WORKS: VISUAL SEQUENTIAL PIPELINE ===== -->
    <section id="how">
      <div class="sec-bg" aria-hidden="true">
        <span class="sec-ring sec-ring-how" data-parallax="0.16"></span>
      </div>
      <div class="wrap">
        <div class="how-box" id="howBox">
          <div class="how-top-row">
            <div class="rv">
              <span class="tag is-live">04 &middot; How It Works</span>
              <h2>From enrollment to <span class="serif-word">first job</span></h2>
            </div>
            <a class="btn btn-coral btn-sm" href="#enroll">
              Start Step 01 &rarr;
            </a>
          </div>

          <ol class="how-flow" id="howFlow" aria-label="5-step visual journey">
            <!-- Step 01: Enroll -->
            <li class="hf-step is-lit" data-flow-step="0">
              <div class="hf-card" data-tilt="3">
                <div class="hf-head">
                  <span class="hf-num">01</span>
                  <span class="hf-badge">&lt; 1 Min</span>
                </div>
                <h3>Enroll</h3>
                <div class="hf-visual hf-v-enroll" aria-hidden="true">
                  <div class="hv-pill-row"><span class="hv-dot"></span><b>WKT-<?= date('Y') ?></b><i>ID</i></div>
                  <div class="hv-bar"><span></span></div>
                </div>
                <span class="hf-cap">Instant Student Pass</span>
              </div>
              <div class="hf-pipe" aria-hidden="true"><span class="hf-pipe-fill"></span><i class="hf-spark"></i></div>
            </li>

            <!-- Step 02: Explore -->
            <li class="hf-step" data-flow-step="1">
              <div class="hf-card" data-tilt="3">
                <div class="hf-head">
                  <span class="hf-num">02</span>
                  <span class="hf-badge">Pick Track</span>
                </div>
                <h3>Explore</h3>
                <div class="hf-visual hf-v-explore" aria-hidden="true">
                  <span class="hv-chip is-pick">Code</span>
                  <span class="hv-chip">Design</span>
                  <span class="hv-chip">Excel</span>
                </div>
                <span class="hf-cap">12-Week Roadmap</span>
              </div>
              <div class="hf-pipe" aria-hidden="true"><span class="hf-pipe-fill"></span><i class="hf-spark"></i></div>
            </li>

            <!-- Step 03: Learn -->
            <li class="hf-step" data-flow-step="2">
              <div class="hf-card" data-tilt="3">
                <div class="hf-head">
                  <span class="hf-num">03</span>
                  <span class="hf-badge">Live Labs</span>
                </div>
                <h3>Learn</h3>
                <div class="hf-visual hf-v-learn" aria-hidden="true">
                  <div class="hv-screen">
                    <span class="hv-l1"></span>
                    <span class="hv-l2"></span>
                  </div>
                  <span class="hv-mentor">1:1 Mentor</span>
                </div>
                <span class="hf-cap">Daily Guided Practice</span>
              </div>
              <div class="hf-pipe" aria-hidden="true"><span class="hf-pipe-fill"></span><i class="hf-spark"></i></div>
            </li>

            <!-- Step 04: Build -->
            <li class="hf-step" data-flow-step="3">
              <div class="hf-card" data-tilt="3">
                <div class="hf-head">
                  <span class="hf-num">04</span>
                  <span class="hf-badge">Ship Real</span>
                </div>
                <h3>Build</h3>
                <div class="hf-visual hf-v-build" aria-hidden="true">
                  <span class="hv-tile">UI</span>
                  <span class="hv-tile">App</span>
                  <span class="hv-tile">Brand</span>
                  <span class="hv-tile is-ok">Live</span>
                </div>
                <span class="hf-cap">4+ Live Projects</span>
              </div>
              <div class="hf-pipe" aria-hidden="true"><span class="hf-pipe-fill"></span><i class="hf-spark"></i></div>
            </li>

            <!-- Step 05: Achieve -->
            <li class="hf-step" data-flow-step="4">
              <div class="hf-card" data-tilt="3">
                <div class="hf-head">
                  <span class="hf-num">05</span>
                  <span class="hf-badge">Verified</span>
                </div>
                <h3>Achieve</h3>
                <div class="hf-visual hf-v-achieve" aria-hidden="true">
                  <span class="hv-seal">WKT</span>
                  <div class="hv-cert-lines">
                    <b>Certified</b>
                    <span>Job Ready</span>
                  </div>
                </div>
                <span class="hf-cap">Career Launch</span>
              </div>
            </li>
          </ol>
        </div>
      </div>
    </section>

    <!-- ===== ENROLL: DEEP OCEAN SECTION + AJAX STUDENT PASS ===== -->
    <section id="enroll">
      <div class="sec-bg" aria-hidden="true">
        <div class="sec-bg-dots enroll-dots"></div>
        <span class="enroll-ring" data-parallax="0.18"></span>
        <span class="ambient-orb enroll-orb"></span>
      </div>
      <div class="wrap">
        <div class="enroll-box">
          <div class="px-layer">
            <div class="enroll-info rv">
              <span class="tag">05 &middot; Enroll Now</span>
              <h2>Enroll <span class="serif-word">today</span></h2>
              <p class="lead"><strong>Your Future Starts with WeNext. From Classroom Learning to Career
                  Success.</strong></p>
              <ul class="enroll-perks">
                <li>Instant digital Student ID (WKT-<?= date('Y') ?>)</li>
                <li>Free 1-on-1 career track counseling call</li>
                <li>Hands-on 3-month studio batches</li>
              </ul>
              <div class="enroll-meta">
                <p>Prefer to talk? Call <a
                    href="tel:<?= $h($contact['phones'][1]['tel']) ?>"><?= $h($contact['phones'][1]['label']) ?></a></p>
              </div>
            </div>
          </div>

          <div class="px-layer">
            <div class="enroll-card rv" style="--d:.15s">
              <div class="ecard-progress" aria-hidden="true"><span id="formProgressBar"></span></div>
              <div class="ecard-header">
                <div class="ecard-head-row">
                  <h3>Start your journey</h3>
                  <span class="form-pct" id="formProgressPct">0% complete</span>
                </div>
                <p class="sub">It takes less than a minute.</p>
              </div>

              <div id="enrollFeedback">
                <?php if ($status === 'ok'): ?>
                  <p class="notice" role="status"><svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                      stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"
                      aria-hidden="true">
                      <path d="M20 6L9 17l-5-5" />
                    </svg> Thanks! We have received your
                    details<?= $enrollmentCode !== '' ? ' (Student ID: ' . $h($enrollmentCode) . ')' : '' ?> and will
                    contact you soon.</p>
                <?php elseif ($status === 'error'): ?>
                  <div class="form-alert" role="alert"><span class="alert-mark">!</span><?= $h($statusMessage) ?></div>
                <?php endif; ?>
              </div>

              <!-- Instant Animated Student Pass (shown via AJAX submit) -->
              <div class="student-pass" id="studentPass" hidden>
                <div class="pass-badge">Enrollment Confirmed</div>
                <h4>Welcome to WeNext!</h4>
                <p>Your enrollment has been registered. Our training team will reach out shortly.</p>
                <div class="pass-id-box">
                  <small>Your Student ID</small>
                  <strong id="passCode">WKT-<?= date('Y') ?>-0001</strong>
                </div>
                <div class="pass-meta">
                  <span id="passName">Student</span>
                  <span id="passCourse">Career Track</span>
                </div>
                <button type="button" class="btn btn-ocean-outline" id="passResetBtn">Submit another inquiry</button>
              </div>

              <form id="enrollmentForm" action="enroll" method="post" enctype="multipart/form-data">
                <div class="row2">
                  <div>
                    <label for="name">Full name <span class="req">*</span></label>
                    <div class="ctl ic-user">
                      <input id="name" type="text" name="full_name" placeholder="Your full name" autocomplete="name"
                        maxlength="100" required>
                    </div>
                  </div>
                  <div>
                    <label for="email">Email <span class="req">*</span></label>
                    <div class="ctl ic-mail">
                      <input id="email" type="email" name="email" placeholder="you@example.com" autocomplete="email"
                        maxlength="190" required>
                    </div>
                  </div>
                </div>

                <div class="row2">
                  <div>
                    <label for="qualification">Qualification <span class="req">*</span></label>
                    <div class="ctl ic-cap">
                      <select class="choice-select" id="qualification" name="qualification" required>
                        <option value="" selected disabled hidden>Select</option>
                        <?php foreach ($cfg['qualifications'] as $q): ?>
                          <option value="<?= $h($q) ?>"><?= $h($q) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                  <div>
                    <label for="current_course">Current status <span class="req">*</span></label>
                    <div class="ctl ic-work">
                      <select class="choice-select" id="current_course" name="current_course" required>
                        <option value="" selected disabled hidden>Select</option>
                        <?php foreach ($cfg['statuses'] as $s): ?>
                          <option value="<?= $h($s) ?>"><?= $h($s) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                  </div>
                </div>

                <div class="row2">
                  <div>
                    <label for="college">College / Institute <span class="req">*</span></label>
                    <div class="ctl ic-cap">
                      <input id="college" type="text" name="college" placeholder="Your college or institute name"
                        autocomplete="organization" maxlength="120" required>
                    </div>
                  </div>
                  <div>
                    <label for="student_location">Location <span class="req">*</span></label>
                    <div class="ctl ic-pin">
                      <input id="student_location" type="text" name="student_location" placeholder="City / location"
                        autocomplete="address-level2" maxlength="100" required>
                    </div>
                  </div>
                </div>

                <div>
                  <label for="course_pick">Interested course</label>
                  <div class="ctl ic-book">
                    <select class="choice-select" id="course_pick" name="course">
                      <option value="" <?= $preselectedCourse === '' ? ' selected' : '' ?> disabled hidden>Select course
                      </option>
                      <option value="">Not sure yet</option>
                      <?php foreach ($enrollCourseOptions as $option): ?>
                        <option value="<?= $h($option) ?>" <?= $preselectedCourse === $option ? ' selected' : '' ?>>
                          <?= $h($option) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>

                <?php $isWebSelected = stripos($preselectedCourse, 'web') !== false; ?>
                <div id="webStackGroup" <?= $isWebSelected ? '' : ' hidden' ?>>
                  <label for="web_stack">Preferred Web Development Stack (PHP or MERN) <span
                      class="req">*</span></label>
                  <div class="ctl ic-book">
                    <select class="choice-select" id="web_stack" name="web_stack" <?= $isWebSelected ? ' required' : ' disabled' ?>>
                      <option value="" <?= $preselectedStackNormalized === '' ? ' selected' : '' ?> disabled hidden>Choose
                        PHP &amp; MySQL or MERN Stack</option>
                      <option value="PHP &amp; MySQL" <?= $preselectedStackNormalized === 'PHP & MySQL' ? ' selected' : '' ?>>PHP &amp; MySQL (Apache, PHP, MySQL &amp; CRUD)</option>
                      <option value="MERN Stack" <?= $preselectedStackNormalized === 'MERN Stack' ? ' selected' : '' ?>>
                        MERN Stack (MongoDB, Express.js, React.js, Node.js)</option>
                      <option value="Need counseling (PHP or MERN)" <?= $preselectedStackNormalized === 'Need counseling (PHP or MERN)' ? ' selected' : '' ?>>Not sure yet &mdash; Help me choose (PHP vs MERN)</option>
                    </select>
                  </div>
                </div>

                <div class="row2">
                  <div>
                    <label for="phone">Phone <span class="req">*</span></label>
                    <div class="ctl ic-phone">
                      <input id="phone" type="tel" name="phone" placeholder="10-digit phone number" autocomplete="tel"
                        inputmode="numeric" minlength="10" maxlength="10" pattern="[0-9]{10}"
                        title="Enter exactly 10 digits" required>
                    </div>
                  </div>
                  <div>
                    <label for="completion_year">Completion year <span class="req">*</span></label>
                    <div class="ctl ic-cal">
                      <input id="completion_year" type="number" name="completion_year"
                        placeholder="e.g. <?= $nextYear ?>" inputmode="numeric" min="<?= date('Y') - 25 ?>"
                        max="<?= date('Y') + 8 ?>" title="Enter a year, for example <?= $nextYear ?>" required>
                    </div>
                  </div>
                </div>

                <div>
                  <label for="plan_tier">Preferred training plan</label>
                  <div class="ctl ic-book">
                    <select class="choice-select" id="plan_tier" name="plan_tier">
                      <option value="₹5,000 · Pro Production + LinkedIn &amp; Resume" <?= ($preselectedPlan === '' || $preselectedPlan === '5000') ? ' selected' : '' ?>>&#8377;5,000 &mdash; Pro Production, System
                        Design, Prompt Eng. &amp; LinkedIn/Resume (Recommended)</option>
                      <option value="₹3,000 · Foundation & Small Projects" <?= $preselectedPlan === '3000' ? ' selected' : '' ?>>&#8377;3,000 &mdash; Foundation Training &amp; Starter Projects</option>
                      <option value="Need counseling on plan" <?= $preselectedPlan === 'counsel' ? ' selected' : '' ?>>Not
                        sure yet &mdash; Help me decide</option>
                    </select>
                  </div>
                </div>

                <div>
                  <label for="resume">Resume / CV <span class="req">*</span> <span class="label-note">(PDF, DOC, DOCX &middot; Max 5 MB)</span></label>
                  <label class="ctl ctl-file ic-doc" for="resume">
                    <input id="resume" type="file" name="resume"
                      accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                    <span class="file-name" id="resumeFileLabel">Upload PDF or Word resume (Required &middot; Max 5 MB)</span>
                    <span class="file-badge">Browse</span>
                  </label>
                </div>

                <input class="hp" type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
                <div class="consent-row">
                  <label for="consent"><input id="consent" type="checkbox" name="consent" value="1" required><span>I
                      agree to let WeNext contact me about courses.</span></label>
                </div>
                <div class="enroll-actions">
                  <button class="btn btn-ocean-outline submit" type="submit" id="enquireSubmitBtn" data-enroll-action="enquire">
                    <span class="enroll-icon" aria-hidden="true">
                      <svg viewBox="0 0 24 24"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z" /></svg>
                    </span>
                    <span class="enroll-copy">
                      <span class="btn-label" aria-live="polite">Enquire now</span>
                      <small>Get a free callback</small>
                    </span>
                    <svg class="enroll-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                  </button>
                  <a class="btn btn-coral submit" href="book-seat" id="goBookSeatBtn">
                    <span class="enroll-icon" aria-hidden="true">
                      <svg viewBox="0 0 24 24">
                        <rect x="4" y="10" width="16" height="12" rx="2.5"/>
                        <path class="enroll-shackle" d="M7 10V7a5 5 0 0 1 10 0v3"/>
                        <path d="M12 15v2"/>
                      </svg>
                    </span>
                    <span class="enroll-copy">
                      <span class="btn-label">Book Seat</span>
                      <small><?= $h(implode(' or ', $seatDeposits)) ?> deposit</small>
                    </span>
                    <svg class="enroll-arrow" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                  </a>
                </div>
              </form>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ===== CONTACT: INTERACTIVE COPY-TO-CLIPBOARD + OCEAN STUDIO CARD ===== -->
    <section id="contact">
      <div class="sec-bg" aria-hidden="true">
        <div class="sec-bg-grid-soft"></div>
      </div>
      <div class="wrap">
        <div class="contact-grid">
          <div class="px-layer px-stretch">
            <div class="contact-panel rv">
              <span class="tag">06 &middot; Contact Us</span>
              <h2>Let’s <span class="serif-word">connect</span></h2>
              <p class="lead">Questions about a course or ready to get started? Call, email, or copy our details in one
                click.</p>
              <div class="contact-details">
                  <?php foreach ($contact['phones'] as $ph): ?>
                  <div class="ccard">
                    <a class="ccard-main" href="tel:<?= $h($ph['tel']) ?>">
                      <span class="icon" aria-hidden="true"><svg viewBox="0 0 24 24">
                          <path
                            d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z" />
                        </svg></span>
                      <span><small>Call us</small><b><?= $h($ph['label']) ?></b></span>
                    </a>
                    <button type="button" class="copy-btn" data-copy="<?= $h($ph['label']) ?>"
                      aria-label="Copy <?= $h($ph['label']) ?>">Copy</button>
                  </div>
                <?php endforeach; ?>
                  <?php if (!empty($contact['email'])): ?>
                  <div class="ccard">
                    <a class="ccard-main" href="mailto:<?= $h($contact['email']) ?>">
                      <span class="icon icon-coral" aria-hidden="true"><svg viewBox="0 0 24 24">
                          <rect x="3" y="5" width="18" height="14" rx="2" />
                          <path d="M3 7l9 6 9-6" />
                        </svg></span>
                      <span><small>Email us</small><b><?= $h($contact['email']) ?></b></span>
                    </a>
                    <button type="button" class="copy-btn" data-copy="<?= $h($contact['email']) ?>"
                      aria-label="Copy <?= $h($contact['email']) ?>">Copy</button>
                  </div>
                <?php endif; ?>
              </div>
              <?php include __DIR__ . '/includes/social-links.php'; ?>
            </div>
          </div>

          <div class="px-layer px-stretch">
            <div class="location-panel rv" style="--d:.1s">
              <!-- Full-Bleed Light Map Background (Live Embed + Crisp Vector Fallback) + Directional Sky Filter -->
              <div class="loc-map-bg" aria-hidden="true">
                <svg class="loc-map-svg" viewBox="0 0 640 420" preserveAspectRatio="xMidYMid slice" fill="none">
                  <rect width="640" height="420" fill="#F0F0DC" />
                  <!-- High-Contrast Urban Blocks & Parkland -->
                  <rect x="24" y="20" width="144" height="88" rx="12" fill="#E6E5CF" />
                  <rect x="194" y="16" width="166" height="92" rx="12" fill="#ECEBD5" />
                  <rect x="386" y="20" width="222" height="98" rx="14" fill="#F0D8B6" />
                  <rect x="28" y="136" width="134" height="114" rx="12" fill="#ECEBD5" />
                  <rect x="188" y="136" width="170" height="110" rx="12" fill="#E6E5CF" />
                  <rect x="386" y="144" width="114" height="108" rx="12" fill="#D1E2F3" />
                  <rect x="520" y="144" width="96" height="108" rx="12" fill="#ECEBD5" />
                  <rect x="24" y="276" width="194" height="122" rx="14" fill="#E6E5CF" />
                  <rect x="244" y="274" width="168" height="124" rx="14" fill="#F0D8B6" />
                  <rect x="434" y="276" width="182" height="122" rx="14" fill="#E6E5CF" />
                  <!-- Outlined Street Grid -->
                  <path d="M180 0 V420 M372 0 V420 M508 0 V420 M0 124 H640 M0 264 H640" stroke="#D7D2B9"
                    stroke-width="11" />
                  <path d="M180 0 V420 M372 0 V420 M508 0 V420 M0 124 H640 M0 264 H640" stroke="#FFFFFF"
                    stroke-width="8" />
                  <!-- Main Arteries (Vidhan Sabha Marg & MG Marg) -->
                  <path d="M-20 126 Q 220 112, 372 132 T 660 116" stroke="#C8BD9F" stroke-width="19" />
                  <path d="M-20 126 Q 220 112, 372 132 T 660 116" stroke="#FFFFFF" stroke-width="15" />
                  <path d="M-20 126 Q 220 112, 372 132 T 660 116" stroke="#032A42" stroke-opacity="0.32"
                    stroke-width="1.5" stroke-dasharray="6 6" />
                  <path d="M368 -10 C 354 140, 384 260, 422 430" stroke="#C8BD9F" stroke-width="17" />
                  <path d="M368 -10 C 354 140, 384 260, 422 430" stroke="#FFFFFF" stroke-width="13" />
                  <path d="M-10 268 C 190 256, 420 278, 650 258" stroke="#D7D2B9" stroke-width="15" />
                  <path d="M-10 268 C 190 256, 420 278, 650 258" stroke="#FFFFFF" stroke-width="11" />
                  <!-- Hazratganj Crossing Roundabout -->
                  <circle cx="372" cy="132" r="24" fill="#F0F0DC" stroke="#C8BD9F" stroke-width="12" />
                  <circle cx="372" cy="132" r="22" fill="#F0F0DC" stroke="#FFFFFF" stroke-width="9" />
                  <circle cx="372" cy="132" r="9" fill="#B3926F" fill-opacity="0.55" />
                  <!-- Metro Transit Nodes -->
                  <circle cx="242" cy="122" r="6.5" fill="#032A42" stroke="#FFFFFF" stroke-width="2.5" />
                  <circle cx="508" cy="266" r="6.5" fill="#032A42" stroke="#FFFFFF" stroke-width="2.5" />
                </svg>
                <iframe class="loc-map-iframe" title="WeNext Campus Location Map" loading="lazy"
                  referrerpolicy="no-referrer-when-downgrade" tabindex="-1"
                  src="https://maps.google.com/maps?q=<?= rawurlencode(implode(', ', $contact['address'])) ?>&amp;t=&amp;z=15&amp;ie=UTF8&amp;iwloc=&amp;output=embed"></iframe>
                <div class="loc-map-filter"></div>
              </div>

              <!-- Crisp Foreground Content Over Filtered Light Map -->
              <div class="loc-fg">
                <div class="loc-top">
                  <div class="loc-pin-wrap">
                    <span class="icon icon-coral" aria-hidden="true"><svg viewBox="0 0 24 24">
                        <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1116 0z" />
                        <circle cx="12" cy="10" r="2.5" />
                      </svg></span>
                    <span class="loc-radar" aria-hidden="true"></span>
                  </div>
                  <span class="loc-hours"><i class="loc-live-dot" aria-hidden="true"></i>Mon – Sat &middot; 10:00 AM –
                    6:30 PM</span>
                </div>

                <div class="loc-glass-dock">
                  <div class="loc-head">
                    <h3>Visit our <span class="serif-inline">campus</span></h3>
                    <p><?= implode(', ', array_map($h, $contact['address'])) ?></p>
                  </div>
                  <div class="loc-actions">
                    <a class="map-link" href="<?= $h($mapUrl) ?>" target="_blank" rel="noopener noreferrer">
                      <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M14 3h7v7" />
                        <path d="M10 14L21 3" />
                        <path d="M19 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h6" />
                      </svg>
                      Open in Google Maps
                    </a>
                    <button type="button" class="copy-btn loc-copy-btn"
                      data-copy="<?= $h(implode(', ', $contact['address'])) ?>">Copy Address</button>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <footer>
    <div class="wrap foot">
      <div class="foot-grid">
        <div class="foot-brand">
          <?php include __DIR__ . '/includes/home-brand.php'; ?>
          <p class="foot-note">Practical Full Stack, Graphic Design &amp; Office Automation training in Hazratganj, Lucknow.</p>
          <div class="foot-contact-meta">
            <?php if (!empty($contact['phones'][0])): ?>
              <a href="tel:<?= $h($contact['phones'][0]['tel']) ?>"><?= $h($contact['phones'][0]['label']) ?></a>
            <?php endif; ?>
            <?php if (!empty($contact['email'])): ?>
              <a href="mailto:<?= $h($contact['email']) ?>"><?= $h($contact['email']) ?></a>
            <?php endif; ?>
            <span>Mon – Sat &middot; 10:00 AM – 6:30 PM</span>
          </div>
          <?php include __DIR__ . '/includes/social-links.php'; ?>
        </div>

        <div class="foot-col">
          <h3 class="foot-heading">Explore</h3>
          <div class="foot-links" role="navigation" aria-label="Footer navigation">
            <?php foreach ($cfg['footer_nav'] as $item): ?>
              <a href="<?= $h($item[0]) ?>"><?= $h($item[1]) ?></a>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="foot-col foot-col-actions">
          <h3 class="foot-heading">Portals &amp; Enrollment</h3>
          <div class="foot-portal-links">
            <a class="foot-portal-chip" href="student">Student Portal</a>
            <a class="foot-portal-chip" href="https://risingayodhya.com/WENEXT1/">Exam Portal</a>
            <a class="foot-portal-chip foot-portal-chip-primary" href="book-seat">Lock Seat / Enroll &rarr;</a>
          </div>
          <div class="foot-powered" aria-label="Powered by partners">
            <span class="foot-powered-label">Powered by</span>
            <div class="foot-partner-logos">
              <?php foreach ($partners as $p): ?>
                <a class="foot-partner-pill" href="#partners" title="<?= $h($p[0]) ?>">
                  <?php if (!empty($p[3])): ?>
                    <span class="foot-partner-mark">
                      <img src="<?= $h($p[3]) ?>" alt="<?= $h($p[0]) ?> logo" loading="lazy">
                    </span>
                  <?php endif; ?>
                  <span class="foot-partner-info">
                    <span class="foot-partner-name"><?= $h($p[0]) ?></span>
                    <span class="foot-partner-role"><?= $h($p[2]) ?></span>
                  </span>
                </a>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>

      <div class="copy">
        <span>&copy; <?= date('Y') ?> WeNext &middot; A WeKnow Technologies Initiative.</span>
        <div class="copy-right">
          <a class="foot-loc" href="<?= $h($mapUrl) ?>" target="_blank" rel="noopener noreferrer">Hazratganj, Lucknow</a>
        </div>
      </div>
    </div>
  </footer>

  <!-- Interactive Slide-Over Syllabus Drawer -->
  <div class="wn-drawer-backdrop" id="syllabusBackdrop" hidden></div>
  <aside class="wn-drawer" id="syllabusDrawer" role="dialog" aria-modal="true" aria-labelledby="drawerTitle"
    data-lenis-prevent data-lenis-prevent-wheel data-lenis-prevent-touch hidden>
    <div class="wn-drawer-head">
      <div>
        <span class="wn-drawer-eyebrow" id="drawerCat">Training Track</span>
        <h3 id="drawerTitle">Course Syllabus</h3>
      </div>
      <button type="button" class="wn-drawer-close" id="drawerClose"
        aria-label="Close syllabus preview">&times;</button>
    </div>
    <div class="drawer-scroll-track" aria-hidden="true"><span id="drawerScrollBar"></span></div>
    <div class="wn-drawer-body" id="drawerBody" data-lenis-prevent data-lenis-prevent-wheel data-lenis-prevent-touch>
    </div>
    <div class="wn-drawer-foot">
      <a class="btn btn-ocean-outline" id="drawerFullLink" href="course-details">Open full page</a>
      <a class="btn btn-coral" id="drawerEnrollBtn" href="#enroll">Enroll in track &rarr;</a>
    </div>
  </aside>

  <script id="wnCourseData"
    type="application/json"><?= json_encode($detailedCourseCategories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
  <script id="wnStudioScheduleData" type="application/json"><?= json_encode(array_map(static fn($s): array => [
    'title' => (string) ($s['day_title'] ?? 'Mon, Batch 2026'),
    'badge' => (string) ($s['badge_text'] ?? 'Today'),
    'e1' => [(string) ($s['ev1_title'] ?? ''), (string) ($s['ev1_time'] ?? ''), (string) ($s['ev1_span'] ?? '1 / 4')],
    'e2' => [(string) ($s['ev2_title'] ?? ''), (string) ($s['ev2_time'] ?? ''), (string) ($s['ev2_span'] ?? '4 / 6')],
    'e3' => [(string) ($s['ev3_title'] ?? ''), (string) ($s['ev3_time'] ?? ''), (string) ($s['ev3_span'] ?? '3 / 5')],
    'e4' => [(string) ($s['ev4_title'] ?? ''), (string) ($s['ev4_time'] ?? ''), (string) ($s['ev4_span'] ?? '2 / 6')],
  ], $studioSchedules), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
  <script src="https://cdn.jsdelivr.net/npm/lenis@1/dist/lenis.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3/dist/gsap.min.js" defer></script>
  <script src="https://cdn.jsdelivr.net/npm/gsap@3/dist/ScrollTrigger.min.js" defer></script>
  <script src="assets/js/main.js?v=<?= @filemtime(__DIR__ . '/assets/js/main.js') ?: 1 ?>" defer></script>
</body>

</html>
