<?php
/**
 * Full-Width Course Curriculum, Studio Gallery & Interactive Foundation vs Pro Track Explorer.
 * Note: Pricing is intentionally revealed only during enrollment on #enroll.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/course-catalog.php';

$h = static fn($value): string => h($value);

$siteCfg        = require __DIR__ . '/config.php';
$homeCourses    = loadHomeCourses($conn, $siteCfg['categories']);
$catalogPayload = loadCourseCatalogPayload($conn);

$requestedSlug  = trim((string) ($_GET['course'] ?? ''));
$requestedCat   = trim((string) ($_GET['category'] ?? ''));
$requestedStack = strtolower(trim((string) ($_GET['stack'] ?? '')));

$activeCourse      = null;
$activeCoursesList = [];
$pageTitle         = '';
$pageDesc          = '';
$activeTabKey      = '';

if ($requestedSlug !== '' && isset($catalogPayload['_bySlug'][$requestedSlug])) {
    $activeCourse      = $catalogPayload['_bySlug'][$requestedSlug];
    $activeCoursesList = [$activeCourse];
    $activeTabKey      = $requestedSlug;
    $pageTitle         = $activeCourse['title'];
    $pageDesc          = $activeCourse['description'];
} elseif ($requestedCat !== '' && isset($catalogPayload[$requestedCat])) {
    $catData           = $catalogPayload[$requestedCat];
    $activeCoursesList = $catData['courses'];
    $activeCourse      = $activeCoursesList[0] ?? null;
    $activeTabKey      = $activeCourse['slug'] ?? $requestedCat;
    $pageTitle         = $catData['title'];
    $pageDesc          = $catData['description'];
} elseif ($requestedSlug === '' && $requestedCat === '' && !empty($homeCourses)) {
    $firstSlug         = (string) ($homeCourses[0]['slug'] ?? '');
    $activeCourse      = $firstSlug !== '' && isset($catalogPayload['_bySlug'][$firstSlug]) ? $catalogPayload['_bySlug'][$firstSlug] : null;
    $activeCoursesList = $activeCourse ? [$activeCourse] : [];
    $activeTabKey      = $firstSlug;
    $pageTitle         = $activeCourse ? $activeCourse['title'] : 'Course Details';
    $pageDesc          = $activeCourse ? $activeCourse['description'] : '';
} else {
    http_response_code(404);
}

$heroCourseTitle = $activeCourse['title'] ?? ($activeCoursesList[0]['title'] ?? '');
$enrollBaseHref  = 'home' . ($heroCourseTitle !== '' ? '?course=' . rawurlencode($heroCourseTitle) : '');
$heroStackOptions = (!empty($activeCourse['stack_options']) && is_array($activeCourse['stack_options'])) ? $activeCourse['stack_options'] : [];
$heroInitialStackKey = ($heroStackOptions !== [] && isset($heroStackOptions[$requestedStack])) ? $requestedStack : ($heroStackOptions !== [] ? 'php' : '');
$heroStackParam = $heroInitialStackKey !== '' ? '&stack=' . rawurlencode($heroStackOptions[$heroInitialStackKey]['label']) : '';
$heroImage       = $activeCourse['image'] ?? 'assets/image/course-dev.jpg';
/*
$logoVer         = @filemtime(__DIR__ . '/assets/image/wenextlogo.png') ?: 1;
$logoSrc         = 'assets/image/wenextlogo.png?v=' . $logoVer;
*/
$logoSrc = $siteCfg['logo_src'];
$faviconSrc      = 'assets/image/favicon.png?v=' . (@filemtime(__DIR__ . '/assets/image/favicon.png') ?: 1);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="description" content="<?= $activeCourse ? $h($pageDesc) : 'Course not found.' ?>">
    <title><?= $activeCourse ? $h($pageTitle) . ' | WeNext Program' : 'Course not found | WeNext' ?></title>
    <link rel="icon" type="image/png" href="<?= $h($faviconSrc) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/theme.css') ?: 1 ?>">
    <link rel="stylesheet" href="assets/css/course-details.css?v=<?= @filemtime(__DIR__ . '/assets/css/course-details.css') ?: 1 ?>">
</head>

<body>
    <!-- ===== FLOATING FULL-WIDTH COURSE NAVIGATION ===== -->
    <div class="cd-nav-wrap">
        <nav class="cd-nav" aria-label="Course navigation">
            <a class="cd-brand" href="home" aria-label="WeNext home">
                <span class="cd-logo-frame">
                    <span class="cd-logo-clip">
                        <?php /*
                        <img src="<?= $h($logoSrc) ?>" alt="WeNext Tech Academy" width="2172" height="724">
                        */ ?>
                        <img src="<?= $h($logoSrc) ?>" alt="<?= $h($siteCfg['logo_alt']) ?>" width="<?= (int) $siteCfg['logo_width'] ?>" height="<?= (int) $siteCfg['logo_height'] ?>">
                    </span>
                </span>
            </a>

            <?php if (!empty($homeCourses)): ?>
                <div class="cd-courses-nav" id="cdCoursesNav">
                    <button
                        type="button"
                        class="cd-courses-toggle"
                        id="cdCoursesToggle"
                        aria-expanded="false"
                        aria-controls="cdProgramStrip"
                    >
                        <span>Courses</span>
                        <svg class="cd-chevron" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>

                    <div class="cd-program-strip" id="cdProgramStrip" role="navigation" aria-label="Switch training program">
                        <?php foreach ($homeCourses as $hc):
                            $cSlug = (string) ($hc['slug'] ?? '');
                            $tabHref = $cSlug !== '' ? 'course-details?course=' . rawurlencode($cSlug) : 'course-details?category=' . rawurlencode($hc['category']);
                            $isActive = ($cSlug !== '' && $activeTabKey === $cSlug);
                            ?>
                            <a class="cd-program-pill<?= $isActive ? ' is-active' : '' ?>" href="<?= $h($tabHref) ?>">
                                <?= $h($hc['title']) ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="cd-nav-actions">
                <a class="cd-back-link" href="home#course">&larr; All Courses</a>
                <a class="cd-enroll-btn" data-stack-enroll data-base-href="<?= $h($enrollBaseHref) ?>" data-plan="5000" href="<?= $h($enrollBaseHref . $heroStackParam) ?>&amp;plan=5000#enroll">Enroll Now &rarr;</a>
            </div>
        </nav>
    </div>

    <main class="cd-main">
        <?php if ($activeCoursesList !== []): ?>
            <?php $isMultiCourseView = count($activeCoursesList) > 1; ?>

            <!-- ===== CLEAN HERO + VALUE OVERVIEW ===== -->
            <header class="cd-hero">
                <div class="cd-hero-copy">
                    <span class="cd-eyebrow">
                        <svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><circle cx="10" cy="10" r="7.5" stroke="currentColor" stroke-width="1.8"/><path d="M10 6v4.2l2.8 1.6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <?= $h($activeCourse['duration'] ?? '3 months') ?> &middot; Practical Studio Program
                    </span>
                    <h1><?= $h($pageTitle) ?></h1>
                    <p class="cd-lead"><?= $h($pageDesc) ?></p>

                    <div class="cd-hero-cta">
                        <a class="cd-enroll-btn" href="#plans-compare">Compare Tracks &amp; Syllabus &darr;</a>
                        <a class="cd-outline-btn" data-stack-enroll data-base-href="<?= $h($enrollBaseHref) ?>" data-plan="5000" href="<?= $h($enrollBaseHref . $heroStackParam) ?>&amp;plan=5000#enroll">Apply for Admission &rarr;</a>
                    </div>

                    <div class="cd-hero-stats" aria-label="Program highlights">
                        <div class="cd-stat"><strong><?= $h($activeCourse['duration'] ?? '3 months') ?></strong><span>Structured Training</span></div>
                        <div class="cd-stat"><strong>2 Tracks</strong><span>Foundation &amp; Pro Production</span></div>
                        <div class="cd-stat"><strong>Soft Skills Free</strong><span>Communication &amp; Interviews</span></div>
                    </div>
                </div>

                <!-- Right Hero Photo Showcase (Hidden on <= 640px Phones) -->
                <div class="cd-hero-media">
                    <img class="cd-hero-photo" src="<?= $h($heroImage) ?>" alt="<?= $h($pageTitle) ?>">
                    <span class="cd-hero-scrim" aria-hidden="true"></span>
                    <div class="cd-hero-dock">
                        <div>
                            <small>Two Learning Depths</small>
                            <strong>Foundation Builds or Pro Production &amp; Career Kit</strong>
                        </div>
                    </div>
                </div>
            </header>

            <!-- ===== CONCISE 3-PILLAR VALUE STRIP ===== -->
            <section class="cd-pillars" aria-label="Included in WeNext training">
                <article class="cd-pillar">
                    <span class="cd-pillar-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M4 6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6Z" stroke="currentColor" stroke-width="1.8"/><path d="M9 20h6M12 17v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    </span>
                    <div class="cd-pillar-body">
                        <h3>Real Production Builds</h3>
                        <p>Architect and ship complete client-grade projects with clean workflows.</p>
                    </div>
                </article>
                <article class="cd-pillar">
                    <span class="cd-pillar-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M12 3l2.4 5 5.6.8-4 3.9 1 5.5-5-2.7-5 2.7 1-5.5-4-3.9 5.6-.8L12 3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
                    </span>
                    <div class="cd-pillar-body">
                        <h3>Pro AI &amp; Career Kit</h3>
                        <p>Prompt Engineering, Pro Tools access, LinkedIn optimization &amp; ATS Resume.</p>
                    </div>
                </article>
                <article class="cd-pillar is-bonus">
                    <span class="cd-pillar-ico" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none"><path d="M7 10h10M7 14h6M5 4h14a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H9l-4 3v-3H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    <div class="cd-pillar-body">
                        <h3>Free Communication Dev</h3>
                        <p>Spoken confidence, client pitching &amp; mock interviews included at no cost.</p>
                    </div>
                </article>
            </section>

            <!-- ===== COURSE WORKSPACE: STACK CHOICE, TRACK COMPARISON & COLLAPSIBLE SYLLABUS ===== -->
            <div class="course-list">
                <?php foreach ($activeCoursesList as $courseIndex => $course):
                    $courseEnrollHref = 'home?course=' . rawurlencode((string) $course['title']);
                    $stackOptions     = (!empty($course['stack_options']) && is_array($course['stack_options'])) ? $course['stack_options'] : [];
                    $activeStackKey   = $stackOptions !== [] ? (isset($stackOptions[$requestedStack]) ? $requestedStack : 'php') : '';
                    $activeStack      = $activeStackKey !== '' ? $stackOptions[$activeStackKey] : null;
                    $activeStackParam = $activeStack ? '&stack=' . rawurlencode((string) $activeStack['label']) : '';

                    $skills    = $activeStack ? $activeStack['skills'] : (is_array($course['skills'] ?? null) ? $course['skills'] : []);
                    $weeks     = $activeStack ? $activeStack['weeks'] : (is_array($course['weeks'] ?? null) ? $course['weeks'] : []);
                    $basicList = $activeStack ? $activeStack['plan_basic_list'] : (is_array($course['plan_basic_list'] ?? null) ? $course['plan_basic_list'] : []);
                    $proList   = $activeStack ? $activeStack['plan_pro_list'] : (is_array($course['plan_pro_list'] ?? null) ? $course['plan_pro_list'] : []);
                    ?>
                    <article class="course-plan cd-reveal" data-active-track="pro"<?= $activeStackKey !== '' ? ' data-active-stack="' . $h($activeStackKey) . '"' : '' ?>>
                        <?php if ($stackOptions !== []): ?>
                            <script type="application/json" class="cd-stack-payload"><?= json_encode($stackOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
                        <?php endif; ?>

                        <?php if ($isMultiCourseView || $stackOptions !== [] || $skills !== []): ?>
                            <div class="course-heading<?= $isMultiCourseView ? '' : ' is-compact' ?>">
                                <?php if ($isMultiCourseView): ?>
                                    <div class="course-thumb-wrap">
                                        <img src="<?= $h($course['image'] ?? $heroImage) ?>" alt="<?= $h($course['title']) ?>">
                                        <span class="course-number"><?= $h(str_pad((string) ($courseIndex + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                                    </div>
                                <?php endif; ?>

                                <div class="course-title-col">
                                    <?php if ($isMultiCourseView): ?>
                                        <div class="course-title-top">
                                            <h2><?= $h($course['title']) ?></h2>
                                            <span class="course-duration"><?= $h($course['duration'] ?? '3 months') ?></span>
                                        </div>
                                        <p class="course-desc"><?= $h($course['description']) ?></p>
                                    <?php endif; ?>

                                    <?php if ($stackOptions !== []): ?>
                                        <div class="stack-choice-box" role="region" aria-label="Choose PHP or MERN development stack">
                                            <div class="stack-choice-head">
                                                <div>
                                                    <span class="stack-choice-eyebrow">Stack Choice &middot; Pick Either</span>
                                                    <strong>Choose PHP &amp; MySQL or MERN Stack</strong>
                                                </div>
                                                <div class="stack-choice-btns" role="group" aria-label="Development stack options">
                                                    <?php foreach ($stackOptions as $sKey => $sData):
                                                        $isStackActive = ($sKey === $activeStackKey);
                                                        ?>
                                                        <button
                                                            type="button"
                                                            class="stack-choice-btn<?= $isStackActive ? ' is-active' : '' ?>"
                                                            data-select-stack="<?= $h($sKey) ?>"
                                                            aria-pressed="<?= $isStackActive ? 'true' : 'false' ?>"
                                                        >
                                                            <span><?= $h($sData['label']) ?></span>
                                                            <small><?= $h($sData['badge']) ?></small>
                                                        </button>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                            <p class="stack-choice-summary" data-stack-summary><?= $h($activeStack['summary'] ?? '') ?></p>
                                        </div>
                                    <?php endif; ?>

                                    <?php if ($skills !== []): ?>
                                        <div class="cd-skills-row">
                                            <span class="cd-skills-label">Tools &amp; Stack</span>
                                            <div class="skill-chips" data-skill-chips aria-label="Tools and skills covered">
                                                <?php foreach ($skills as $skill): ?>
                                                    <span class="skill-chip"><?= $h($skill) ?></span>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Track Comparison -->
                        <div class="cd-tiers-wrap" id="plans-compare">
                            <div class="cd-tiers-head">
                                <div>
                                    <h2>Choose Your Training Track</h2>
                                    <span>Select a track below to filter the syllabus and apply</span>
                                </div>
                                <div class="track-switcher" role="tablist" aria-label="Switch Foundation or Pro Production syllabus">
                                    <button type="button" class="track-switch-btn" data-select-track="basic" aria-selected="false">
                                        Foundation Track
                                    </button>
                                    <button type="button" class="track-switch-btn is-active" data-select-track="pro" aria-selected="true">
                                        Pro Production <em>Recommended</em>
                                    </button>
                                </div>
                            </div>

                            <div class="cd-tier-grid">
                                <!-- Foundation Track -->
                                <div class="cd-tier-card" data-tier-card="basic">
                                    <div class="ct-top">
                                        <span class="ct-tag">Foundation Track</span>
                                        <span class="ct-badge-label">Core &amp; Starter Builds</span>
                                    </div>
                                    <p class="ct-title">Guided Training &amp; Practice Projects</p>
                                    <ul class="ct-list" data-tier-list="basic">
                                        <?php foreach ($basicList as $item): ?>
                                            <li><?= $h($item) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <div class="ct-actions">
                                        <button type="button" class="ct-preview-btn" data-select-track="basic">Preview Syllabus</button>
                                        <a class="ct-cta" data-stack-enroll data-base-href="<?= $h($courseEnrollHref) ?>" data-plan="3000" href="<?= $h($courseEnrollHref . $activeStackParam) ?>&amp;plan=3000#enroll">Enroll in Foundation &rarr;</a>
                                    </div>
                                </div>

                                <!-- Pro Production Track -->
                                <div class="cd-tier-card is-pro is-focused" data-tier-card="pro">
                                    <div class="ct-top">
                                        <span class="ct-tag">
                                            <svg viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M8 1.5l1.9 3.9 4.3.6-3.1 3 .7 4.3L8 11.3l-3.8 2 .7-4.3-3.1-3 4.3-.6L8 1.5Z"/></svg>
                                            Recommended &middot; Pro Production
                                        </span>
                                        <span class="ct-badge-label">Job-Ready</span>
                                    </div>
                                    <p class="ct-title">Real Production, System Design, Prompt Eng &amp; Career Kit</p>
                                    <div class="ct-pro-perks" aria-label="Pro track highlights">
                                        <span>Real Client Builds</span>
                                        <span>System Design</span>
                                        <span>Prompt Eng.</span>
                                        <span>LinkedIn + ATS Resume</span>
                                    </div>
                                    <ul class="ct-list" data-tier-list="pro">
                                        <?php foreach ($proList as $item): ?>
                                            <li><?= $h($item) ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                    <div class="ct-actions">
                                        <button type="button" class="ct-preview-btn" data-select-track="pro">Viewing Pro Syllabus &#10003;</button>
                                        <a class="ct-cta" data-stack-enroll data-base-href="<?= $h($courseEnrollHref) ?>" data-plan="5000" href="<?= $h($courseEnrollHref . $activeStackParam) ?>&amp;plan=5000#enroll">Enroll in Pro Track &rarr;</a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Collapsible 12-Week Curriculum Roadmap -->
                        <?php if ($weeks !== []): ?>
                            <section class="cd-curriculum-wrap" aria-label="Course curriculum roadmap">
                                <div class="cd-curriculum-head">
                                    <div>
                                        <h3>Curriculum Roadmap</h3>
                                        <span>Click any phase below to view topics and project deliverables</span>
                                    </div>
                                    <button type="button" class="cd-expand-all-btn" data-toggle-all-phases aria-expanded="false">Expand all phases</button>
                                </div>

                                <div class="cd-phase-list">
                                    <?php foreach ($weeks as $wi => $week):
                                        $lvl = trim((string) ($week['level'] ?? ''));
                                        if ($lvl === '') {
                                            $lvl = $wi < 3 ? 'Basic' : ($wi < 6 ? 'Intermediate' : ($wi < 9 ? 'Advanced' : 'Real Work'));
                                        }
                                        $lvlSlug = strtolower(str_replace(' ', '-', $lvl));
                                        $phaseStep = $lvl === 'Pro Track' ? 'PRO' : ($lvl === 'Complimentary' ? 'FREE' : str_pad((string) ($wi + 1), 2, '0', STR_PAD_LEFT));
                                        ?>
                                        <details class="cd-phase-card week cd-reveal" data-phase-level="<?= $h($lvl) ?>"<?= $wi === 0 ? ' open' : '' ?>>
                                            <summary class="cd-phase-summary">
                                                <span class="cd-phase-step"><?= $h($phaseStep) ?></span>
                                                <div class="cd-phase-title-wrap">
                                                    <strong><?= $h($week['label']) ?></strong>
                                                    <?php if (!empty($week['task'])): ?>
                                                        <small><?= $h($week['task']) ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <span class="lvl-badge lvl-<?= $h($lvlSlug) ?>"><?= $h($lvl) ?></span>
                                                <span class="cd-phase-arrow" aria-hidden="true">
                                                    <svg viewBox="0 0 20 20" fill="none"><path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                </span>
                                            </summary>
                                            <div class="cd-phase-body">
                                                <ul>
                                                    <?php foreach ($week['topics'] as $topic): ?>
                                                        <li><?= $h($topic) ?></li>
                                                    <?php endforeach; ?>
                                                </ul>
                                                <?php if (!empty($week['task'])): ?>
                                                    <div class="task-box">
                                                        <span class="task-tag">Outcome Deliverable</span>
                                                        <p><?= $h($week['task']) ?></p>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </details>
                                    <?php endforeach; ?>
                                </div>
                            </section>
                        <?php elseif (!empty($course['plan'])): ?>
                            <div class="plan-text"><?= nl2br($h($course['plan'])) ?></div>
                        <?php endif; ?>

                        <div class="course-plan-foot">
                            <div class="cpf-copy">
                                <strong>Ready to start <?= $h($course['title']) ?>?</strong>
                                <span>Complimentary Communication &amp; Personality Development included &middot; Fee plan chosen at enrollment</span>
                            </div>
                            <a class="cd-enroll-btn" data-plan-foot-cta
                               data-base-href="<?= $h($courseEnrollHref) ?>"
                               href="<?= $h($courseEnrollHref . $activeStackParam) ?>&amp;plan=5000#enroll">Apply for Pro Track &rarr;</a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="cd-not-found">
                <h1>Course not found</h1>
                <p class="cd-lead">Please pick one of our active courses above or return to the homepage courses section.</p>
                <a class="cd-enroll-btn" href="home#course">Back to Courses &rarr;</a>
            </div>
        <?php endif; ?>
    </main>

    <script>
      (function () {
        var reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

        var coursesNav = document.getElementById("cdCoursesNav");
        var coursesToggle = document.getElementById("cdCoursesToggle");
        if (coursesNav && coursesToggle) {
          var closeTimer = 0;
          var lastHoverOpenAt = 0;

          function setCoursesOpen(open) {
            clearTimeout(closeTimer);
            coursesNav.classList.toggle("is-open", open);
            coursesToggle.setAttribute("aria-expanded", String(open));
          }

          coursesNav.addEventListener("pointerenter", function (e) {
            if (e.pointerType !== "mouse") return;
            if (!coursesNav.classList.contains("is-open")) {
              lastHoverOpenAt = Date.now();
            }
            setCoursesOpen(true);
          });

          coursesNav.addEventListener("pointerleave", function (e) {
            if (e.pointerType !== "mouse") return;
            clearTimeout(closeTimer);
            closeTimer = setTimeout(function () {
              setCoursesOpen(false);
            }, 140);
          });

          coursesToggle.addEventListener("click", function (e) {
            e.stopPropagation();
            if (Date.now() - lastHoverOpenAt < 280 && coursesNav.classList.contains("is-open")) {
              return;
            }
            setCoursesOpen(!coursesNav.classList.contains("is-open"));
          });

          document.addEventListener("click", function (e) {
            if (coursesNav.classList.contains("is-open") && !coursesNav.contains(e.target)) {
              setCoursesOpen(false);
            }
          });

          document.addEventListener("keydown", function (e) {
            if (e.key === "Escape" && coursesNav.classList.contains("is-open")) {
              setCoursesOpen(false);
              coursesToggle.focus();
            }
          });
        }

        document.querySelectorAll(".course-plan").forEach(function (plan) {
          var trackBtns   = Array.prototype.slice.call(plan.querySelectorAll("[data-select-track]"));
          var tierCards   = Array.prototype.slice.call(plan.querySelectorAll("[data-tier-card]"));
          var footCta     = plan.querySelector("[data-plan-foot-cta]");
          var stackBtns   = Array.prototype.slice.call(plan.querySelectorAll("[data-select-stack]"));
          var stackSummary = plan.querySelector("[data-stack-summary]");
          var skillChipsEl = plan.querySelector("[data-skill-chips]");
          var basicListEl  = plan.querySelector('[data-tier-list="basic"]');
          var proListEl    = plan.querySelector('[data-tier-list="pro"]');
          var phaseListEl  = plan.querySelector(".cd-phase-list");
          var toggleAllBtn = plan.querySelector("[data-toggle-all-phases]");
          var stackPayloadEl = plan.querySelector(".cd-stack-payload");
          var stackData = null;
          if (stackPayloadEl) {
            try { stackData = JSON.parse(stackPayloadEl.textContent || "{}"); } catch (err) { stackData = null; }
          }
          var currentTrack = "pro";
          var currentStack = plan.getAttribute("data-active-stack") || "";

          function escapeText(val) {
            var d = document.createElement("div");
            d.textContent = val == null ? "" : String(val);
            return d.innerHTML;
          }

          function syncExpandAllLabel() {
            if (!toggleAllBtn || !phaseListEl) return;
            var visiblePhases = Array.prototype.slice.call(phaseListEl.querySelectorAll(".cd-phase-card:not(.is-hidden)"));
            var allOpen = visiblePhases.length > 0 && visiblePhases.every(function (d) { return d.open; });
            toggleAllBtn.setAttribute("aria-expanded", String(allOpen));
            toggleAllBtn.textContent = allOpen ? "Collapse all" : "Expand all phases";
          }

          function syncModules() {
            plan.querySelectorAll(".cd-phase-card[data-phase-level]").forEach(function (card) {
              var lvl = card.getAttribute("data-phase-level") || "";
              var hiddenForFoundation = (currentTrack === "basic" && lvl === "Pro Track");
              card.classList.toggle("is-hidden", hiddenForFoundation);
            });
            syncExpandAllLabel();
          }

          function syncStackEnrollLinks() {
            if (!stackData || !currentStack || !stackData[currentStack]) return;
            var stackLabel = stackData[currentStack].label || "";
            var stackQuery = stackLabel ? "&stack=" + encodeURIComponent(stackLabel) : "";
            document.querySelectorAll("[data-stack-enroll]").forEach(function (link) {
              var base = link.getAttribute("data-base-href") || "home";
              var pl = link.getAttribute("data-plan") || "5000";
              link.href = base + stackQuery + "&plan=" + encodeURIComponent(pl) + "#enroll";
            });
            if (footCta) {
              var fBase = footCta.getAttribute("data-base-href") || "home";
              var fPlan = currentTrack === "basic" ? "3000" : "5000";
              footCta.href = fBase + stackQuery + "&plan=" + fPlan + "#enroll";
            }
          }

          function selectStack(stackKey) {
            if (!stackData || !stackData[stackKey]) return;
            currentStack = stackKey;
            plan.setAttribute("data-active-stack", currentStack);
            var st = stackData[currentStack];

            stackBtns.forEach(function (btn) {
              var isMatch = btn.getAttribute("data-select-stack") === currentStack;
              btn.classList.toggle("is-active", isMatch);
              btn.setAttribute("aria-pressed", String(isMatch));
            });

            if (stackSummary) stackSummary.textContent = st.summary || "";

            if (skillChipsEl && Array.isArray(st.skills)) {
              skillChipsEl.innerHTML = st.skills.map(function (sk) {
                return '<span class="skill-chip">' + escapeText(sk) + "</span>";
              }).join("");
            }

            if (basicListEl && Array.isArray(st.plan_basic_list)) {
              basicListEl.innerHTML = st.plan_basic_list.map(function (item) {
                return "<li>" + escapeText(item) + "</li>";
              }).join("");
            }

            if (proListEl && Array.isArray(st.plan_pro_list)) {
              proListEl.innerHTML = st.plan_pro_list.map(function (item) {
                return "<li>" + escapeText(item) + "</li>";
              }).join("");
            }

            if (phaseListEl && Array.isArray(st.weeks)) {
              phaseListEl.innerHTML = st.weeks.map(function (w, idx) {
                var lvl = String(w.level || "Basic");
                var lvlSlug = lvl.toLowerCase().replace(/\s+/g, "-");
                var stepCode = lvl === "Pro Track" ? "PRO" : (lvl === "Complimentary" ? "FREE" : (idx + 1 < 10 ? "0" + (idx + 1) : String(idx + 1)));
                var topicsHtml = (w.topics || []).map(function (t) {
                  return "<li>" + escapeText(t) + "</li>";
                }).join("");
                var taskPreview = w.task ? "<small>" + escapeText(w.task) + "</small>" : "";
                var taskHtml = w.task
                  ? '<div class="task-box"><span class="task-tag">Outcome Deliverable</span><p>' + escapeText(w.task) + "</p></div>"
                  : "";
                return '<details class="cd-phase-card week cd-reveal is-in" data-phase-level="' + escapeText(lvl) + '"' + (idx === 0 ? " open" : "") + ">" +
                  '<summary class="cd-phase-summary">' +
                    '<span class="cd-phase-step">' + escapeText(stepCode) + "</span>" +
                    '<div class="cd-phase-title-wrap"><strong>' + escapeText(w.label || "") + "</strong>" + taskPreview + "</div>" +
                    '<span class="lvl-badge lvl-' + escapeText(lvlSlug) + '">' + escapeText(lvl) + "</span>" +
                    '<span class="cd-phase-arrow" aria-hidden="true"><svg viewBox="0 0 20 20" fill="none"><path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>' +
                  "</summary>" +
                  '<div class="cd-phase-body"><ul>' + topicsHtml + "</ul>" + taskHtml + "</div></details>";
              }).join("");
            }

            syncModules();
            syncStackEnrollLinks();
          }

          function selectTrack(track) {
            currentTrack = (track === "basic") ? "basic" : "pro";
            plan.setAttribute("data-active-track", currentTrack);

            plan.querySelectorAll(".track-switch-btn").forEach(function (btn) {
              var active = btn.getAttribute("data-select-track") === currentTrack;
              btn.classList.toggle("is-active", active);
              btn.setAttribute("aria-selected", String(active));
            });

            tierCards.forEach(function (card) {
              var isMatch = card.getAttribute("data-tier-card") === currentTrack;
              card.classList.toggle("is-focused", isMatch);
              var pBtn = card.querySelector(".ct-preview-btn");
              if (pBtn) {
                if (card.getAttribute("data-tier-card") === "basic") {
                  pBtn.textContent = isMatch ? "Viewing Syllabus \u2713" : "Preview Syllabus";
                } else {
                  pBtn.textContent = isMatch ? "Viewing Pro Syllabus \u2713" : "Preview Pro Syllabus";
                }
              }
            });

            if (footCta) {
              var baseHref = footCta.getAttribute("data-base-href") || "home";
              var stackQuery = (stackData && currentStack && stackData[currentStack])
                ? "&stack=" + encodeURIComponent(stackData[currentStack].label || "")
                : "";
              if (currentTrack === "basic") {
                footCta.href = baseHref + stackQuery + "&plan=3000#enroll";
                footCta.textContent = "Apply for Foundation Track \u2192";
              } else {
                footCta.href = baseHref + stackQuery + "&plan=5000#enroll";
                footCta.textContent = "Apply for Pro Track \u2192";
              }
            }

            syncModules();
          }

          if (phaseListEl) {
            phaseListEl.addEventListener("toggle", syncExpandAllLabel, true);
          }

          if (toggleAllBtn && phaseListEl) {
            toggleAllBtn.addEventListener("click", function () {
              var visiblePhases = Array.prototype.slice.call(phaseListEl.querySelectorAll(".cd-phase-card:not(.is-hidden)"));
              var shouldOpen = visiblePhases.some(function (d) { return !d.open; });
              visiblePhases.forEach(function (d) { d.open = shouldOpen; });
              syncExpandAllLabel();
            });
          }

          trackBtns.forEach(function (btn) {
            btn.addEventListener("click", function () {
              selectTrack(btn.getAttribute("data-select-track") || "pro");
            });
          });

          stackBtns.forEach(function (btn) {
            btn.addEventListener("click", function () {
              selectStack(btn.getAttribute("data-select-stack") || "php");
            });
          });

          if (currentStack && stackData && stackData[currentStack]) {
            selectStack(currentStack);
          }
          selectTrack("pro");
        });

        // Smooth Scroll Reveal
        var revEls = Array.prototype.slice.call(document.querySelectorAll(".cd-reveal"));
        if ("IntersectionObserver" in window && !reduce) {
          var ro = new IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
              if (!entry.isIntersecting) return;
              entry.target.classList.add("is-in");
              ro.unobserve(entry.target);
            });
          }, { threshold: 0.06 });
          revEls.forEach(function (el) { ro.observe(el); });
        } else {
          revEls.forEach(function (el) { el.classList.add("is-in"); });
        }
      })();
    </script>
</body>

</html>
