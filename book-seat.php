<?php
session_start();
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/course-catalog.php';
require_once __DIR__ . '/includes/payment/PayUConfig.php';

$cfg = require __DIR__ . '/config.php';
$h = static fn($value): string => h($value);

$activeBrand = loadBrandLogo($conn ?? null, $cfg);
$logoSrc = $activeBrand['logo_src'];
$cfg['logo_alt'] = $activeBrand['logo_alt'];

$homeCourses = loadHomeCourses($conn, $cfg['categories']);
$courseOptions = [];
$courseSlugMap = [];
foreach ($homeCourses as $c) {
    $title = (string) ($c['title'] ?? '');
    $slug  = (string) ($c['slug'] ?? '');
    if ($title !== '') {
        $courseOptions[] = $title;
        if ($slug !== '') {
            $courseSlugMap[strtolower($title)] = $slug;
            $courseSlugMap[strtolower($slug)]  = $slug;
        }
    }
}
$courseOptions = array_values(array_unique($courseOptions));

$preselectedCourse = trim((string) ($_GET['course'] ?? ''));
if ($preselectedCourse !== '' && !in_array($preselectedCourse, $courseOptions, true)) {
    foreach ($homeCourses as $c) {
        if (strcasecmp((string) ($c['slug'] ?? ''), $preselectedCourse) === 0) {
            $preselectedCourse = (string) $c['title'];
            break;
        }
    }
}
$preselectedStack = strtolower(trim((string) ($_GET['stack'] ?? '')));
$preselectedPlan  = trim((string) ($_GET['plan'] ?? '5000'));
if ($preselectedPlan !== '3000' && $preselectedPlan !== '5000') {
    $preselectedPlan = '5000';
}

$lock3000 = (int) round(PayUConfig::seatLockAmountForPlan('3000'));
$lock5000 = (int) round(PayUConfig::seatLockAmountForPlan('5000'));
$payuReady = PayUConfig::isConfigured();
$nextYear  = (int) date('Y') + 1;
$faviconSrc = 'assets/image/favicon.webp?v=' . (@filemtime(__DIR__ . '/assets/image/favicon.webp') ?: 1);

$initialLock = $preselectedPlan === '3000' ? $lock3000 : $lock5000;
$initialTotal = $preselectedPlan === '3000' ? 3000 : 5000;
$initialBalance = $initialTotal - $initialLock;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Lock your batch seat at WeNext Tech Academy. Compare ₹3,000 Foundation and ₹5,000 Pro Production plans and reserve your seat online.">
  <title>Book Your Seat &mdash; WeNext Tech Academy</title>
  <link rel="icon" type="image/webp" href="<?= $h($faviconSrc) ?>">
  <link rel="stylesheet" href="assets/css/fonts.css?v=<?= @filemtime(__DIR__ . '/assets/css/fonts.css') ?: 1 ?>">
  <link rel="stylesheet" href="assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/assets/css/theme.css') ?: 1 ?>">
  <link rel="stylesheet" href="assets/css/book-seat.css?v=<?= @filemtime(__DIR__ . '/assets/css/book-seat.css') ?: 1 ?>">
</head>
<body class="bs-page">
  <!-- Clean Top Header on Cream Canvas (Zero Logo Collision) -->
  <header class="bs-topbar">
    <div class="bs-wrap bs-topbar-in">
      <a class="bs-brand" href="home">
        <img src="<?= $h($logoSrc) ?>" alt="<?= $h($cfg['logo_alt']) ?>">
      </a>
      <nav class="bs-pill-nav" aria-label="Main navigation">
        <a class="bs-nav-link" href="home">Home</a>
        <a class="bs-nav-link" href="home#course">Courses</a>
        <a class="bs-nav-link" href="home#enroll">Free Enquiry</a>
        <a class="bs-nav-link is-active" href="book-seat">Book Seat</a>
        <a class="bs-nav-portal" href="student">Student Portal</a>
        <a class="bs-nav-cta" href="home#enroll">Free Callback</a>
      </nav>
    </div>
  </header>

  <section class="bs-page-head">
    <div class="bs-wrap bs-page-head-in">
      <div>
        <span class="bs-kicker">Seat Reservation &middot; 2027 Batch</span>
        <h1>Choose your plan &amp; lock your seat</h1>
        <p>Compare the &#8377;3,000 Foundation and &#8377;5,000 Pro Production tracks, upload your resume, and reserve your batch seat online.</p>
      </div>
      <div class="bs-head-meta">
        <span>100% Adjusted in Total Fee</span>
        <span>Instant WKT Student ID</span>
      </div>
    </div>
  </section>

  <form id="seatBookingForm" enctype="multipart/form-data">
    <input type="hidden" name="plan_code" id="bsPlanCode" value="<?= $h($preselectedPlan) ?>">
    <input type="hidden" name="plan_tier" id="bsPlanTier" value="<?= $h(PayUConfig::canonicalPlanTierLabel($preselectedPlan)) ?>">
    <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;opacity:0">

    <main class="bs-wrap bs-main">
      <div>
        <!-- STEP 1: COURSE & PLAN -->
        <section class="bs-card" id="bsStep1Card">
          <h2 class="bs-step-title"><span class="bs-step-num">1</span> Select Course &amp; Training Plan</h2>

          <div class="bs-grid2 is-single" id="bsCourseRow">
            <div class="bs-field">
              <label for="bsCourseSelect">Interested course <span class="bs-req">*</span></label>
              <select class="bs-select" id="bsCourseSelect" name="course" required>
                <option value="" <?= $preselectedCourse === '' ? 'selected disabled hidden' : '' ?>>Select your course</option>
                <?php foreach ($courseOptions as $courseName): ?>
                  <option value="<?= $h($courseName) ?>" <?= strcasecmp($preselectedCourse, $courseName) === 0 ? 'selected' : '' ?>><?= $h($courseName) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="bs-field" id="bsWebStackWrap" style="<?= stripos($preselectedCourse, 'web') !== false ? '' : 'display:none;' ?>">
              <label for="bsWebStack">Preferred web stack <span class="bs-req">*</span></label>
              <select class="bs-select" id="bsWebStack" name="web_stack">
                <option value="">Select stack</option>
                <option data-stack="php" value="PHP &amp; MySQL" <?= in_array($preselectedStack, ['php', 'php & mysql'], true) ? 'selected' : '' ?>>PHP &amp; MySQL</option>
                <option data-stack="mern" value="MERN Stack" <?= in_array($preselectedStack, ['mern', 'mern stack'], true) ? 'selected' : '' ?>>MERN Stack</option>
                <option value="Need counseling (PHP or MERN)">Need counseling (PHP or MERN)</option>
              </select>
            </div>
          </div>

          <div class="bs-plans" role="radiogroup" aria-label="Training Plans">
            <button type="button" class="bs-plan-card <?= $preselectedPlan === '3000' ? 'is-active' : '' ?>" data-plan-card="3000" data-lock="<?= $lock3000 ?>" data-total="3000">
              <div>
                <div class="bs-plan-top">
                  <span class="bs-plan-name">Foundation Track</span>
                  <span class="bs-plan-price">&#8377;3,000</span>
                </div>
                <div class="bs-plan-sub">Pay &#8377;<?= number_format($lock3000) ?> today &middot; &#8377;<?= number_format(3000 - $lock3000) ?> at batch start</div>
                <ul class="bs-plan-list">
                  <li>Core guided practical training</li>
                  <li>Starter practice projects &amp; demos</li>
                  <li>Communication &amp; Personality Dev.</li>
                </ul>
              </div>
              <div class="bs-plan-select-ind" data-ind="3000"><?= $preselectedPlan === '3000' ? '● Selected Plan' : '○ Select ₹3,000 Plan' ?></div>
            </button>

            <button type="button" class="bs-plan-card <?= $preselectedPlan === '5000' ? 'is-active' : '' ?>" data-plan-card="5000" data-lock="<?= $lock5000 ?>" data-total="5000">
              <span class="bs-plan-badge">Recommended</span>
              <div>
                <div class="bs-plan-top">
                  <span class="bs-plan-name">Pro Production Track</span>
                  <span class="bs-plan-price">&#8377;5,000</span>
                </div>
                <div class="bs-plan-sub">Pay &#8377;<?= number_format($lock5000) ?> today &middot; &#8377;<?= number_format(5000 - $lock5000) ?> at batch start</div>
                <ul class="bs-plan-list">
                  <li>Production-grade live projects</li>
                  <li>System Design &amp; Prompt Engineering</li>
                  <li>LinkedIn &amp; ATS Resume optimization</li>
                </ul>
              </div>
              <div class="bs-plan-select-ind" data-ind="5000"><?= $preselectedPlan === '5000' ? '● Selected Plan' : '○ Select ₹5,000 Plan' ?></div>
            </button>
          </div>

          <div class="bs-diff-bar">
            <svg class="bs-diff-book" viewBox="0 0 24 24" aria-hidden="true">
              <path d="M12 6c-3-2-6-2-10-1v14c4-1 7-1 10 1 3-2 6-2 10-1V5c-4-1-7-1-10 1Zm0 0v14"/>
              <path d="M5.5 9c1-.2 2-.1 3 .2m-3 3.3c1-.2 2-.1 3 .2m7-3.5c1-.3 2-.4 3-.2m-3 3.7c1-.3 2-.4 3-.2"/>
            </svg>
            <div class="bs-diff-copy">
              <strong>Compare syllabi</strong>
              <span id="bsDiffHint" aria-live="polite">See what the &#8377;3,000 and &#8377;5,000 plans cover.</span>
            </div>
            <a class="bs-diff-btn" id="bsSeeDiffLink" href="#bsCourseSelect" aria-describedby="bsDiffHint" rel="noopener">
              <span>Choose course</span>
              <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20V4m-7 7 7-7 7 7"/></svg>
            </a>
          </div>
        </section>

        <!-- STEP 2: STUDENT DETAILS & MANDATORY RESUME -->
        <section class="bs-card" id="bsStep2Card">
          <h2 class="bs-step-title"><span class="bs-step-num">2</span> Student Details &amp; Resume</h2>

          <div id="bsFeedback"></div>

          <div class="bs-grid2">
            <div class="bs-field">
              <label for="bsName">Full name <span class="bs-req">*</span></label>
              <input class="bs-input" id="bsName" type="text" name="full_name" placeholder="Your full name" maxlength="100" required>
            </div>
            <div class="bs-field">
              <label for="bsEmail">Email <span class="bs-req">*</span></label>
              <input class="bs-input" id="bsEmail" type="email" name="email" placeholder="you@example.com" maxlength="190" required>
            </div>
          </div>

          <div class="bs-grid2">
            <div class="bs-field">
              <label for="bsPhone">Phone (10 digits) <span class="bs-req">*</span></label>
              <input class="bs-input" id="bsPhone" type="tel" name="phone" placeholder="10-digit mobile number" inputmode="numeric" minlength="10" maxlength="10" pattern="[0-9]{10}" required>
            </div>
            <div class="bs-field">
              <label for="bsQualification">Qualification <span class="bs-req">*</span></label>
              <select class="bs-select" id="bsQualification" name="qualification" required>
                <option value="" selected disabled hidden>Select</option>
                <?php foreach ($cfg['qualifications'] as $q): ?>
                  <option value="<?= $h($q) ?>"><?= $h($q) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="bs-grid2">
            <div class="bs-field">
              <label for="bsCollege">College / Institute <span class="bs-req">*</span></label>
              <input class="bs-input" id="bsCollege" type="text" name="college" placeholder="Your college or institute" maxlength="120" required>
            </div>
            <div class="bs-field">
              <label for="bsStatus">Current status <span class="bs-req">*</span></label>
              <select class="bs-select" id="bsStatus" name="current_course" required>
                <option value="" selected disabled hidden>Select</option>
                <?php foreach ($cfg['statuses'] as $st): ?>
                  <option value="<?= $h($st) ?>"><?= $h($st) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="bs-grid2">
            <div class="bs-field">
              <label for="bsLocation">City / Location <span class="bs-req">*</span></label>
              <input class="bs-input" id="bsLocation" type="text" name="student_location" placeholder="e.g. Lucknow" maxlength="100" required>
            </div>
            <div class="bs-field">
              <label for="bsYear">Completion year <span class="bs-req">*</span></label>
              <input class="bs-input" id="bsYear" type="number" name="completion_year" placeholder="e.g. <?= $nextYear ?>" min="<?= date('Y') - 25 ?>" max="<?= date('Y') + 8 ?>" required>
            </div>
          </div>

          <div class="bs-field">
            <label for="bsResume">Resume / CV <span class="bs-req">* (Required &middot; PDF, DOC, DOCX &middot; Max 5 MB)</span></label>
            <label class="bs-file-box" id="bsResumeBox" for="bsResume">
              <input id="bsResume" type="file" name="resume" accept=".pdf,.doc,.docx,application/pdf,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
              <span class="bs-file-name" id="bsResumeLabel">Click to upload your Resume / CV (Required)</span>
              <span class="bs-file-badge" id="bsResumeBadge">Upload</span>
            </label>
          </div>

          <label class="bs-consent" for="bsConsent">
            <input id="bsConsent" type="checkbox" name="consent" value="1" required>
            <span>I agree to let WeNext Tech Academy contact me regarding my batch and enrollment.</span>
          </label>
        </section>
      </div>

      <!-- RIGHT STICKY SUMMARY -->
      <aside class="bs-summary">
        <h3>Fee Summary</h3>
        <div class="bs-sum-rows">
          <div class="bs-sum-row">
            <span>Course</span>
            <strong id="bsSumCourse"><?= $preselectedCourse !== '' ? $h($preselectedCourse) : 'Select a course' ?></strong>
          </div>
          <div class="bs-sum-row">
            <span>Selected Plan</span>
            <strong id="bsSumPlan"><?= $preselectedPlan === '3000' ? 'Foundation (₹3,000)' : 'Pro Production (₹5,000)' ?></strong>
          </div>
          <div class="bs-sum-row">
            <span>Total Course Fee</span>
            <strong id="bsSumTotal">&#8377;<?= number_format($initialTotal) ?></strong>
          </div>
          <div class="bs-sum-row">
            <span>Balance at Batch Start</span>
            <strong id="bsSumBalance">&#8377;<?= number_format($initialBalance) ?></strong>
          </div>
        </div>

        <div class="bs-sum-pay-row" id="bsSumPayBox">
          <div>
            <strong>Pay Today (Seat Lock)</strong>
            <small>100% adjusted in total fee</small>
          </div>
          <span class="bs-sum-pay-amt" id="bsSumPayToday">&#8377;<?= number_format($initialLock) ?></span>
        </div>

        <div class="bs-cta-wrap">
          <button type="button" class="bs-pay-btn" id="bsPayBtn" data-pay-url="payment/create-order" <?= $payuReady ? '' : 'data-payu-unconfigured="1"' ?>>
            <span class="bs-spinner" aria-hidden="true"></span>
            <span id="bsPayBtnLabel">Lock My Seat &middot; &#8377;<?= number_format($initialLock) ?> &rarr;</span>
          </button>

          <p class="bs-sum-note">Secured by PayU &middot; UPI, Cards, NetBanking supported. Instant WKT Student ID after payment.</p>
          <a class="bs-enq-link" href="home#enroll">Have questions? Submit Free Enquiry &rarr;</a>
        </div>
      </aside>
    </main>
  </form>

  <section class="bs-wrap bs-faq" aria-label="Seat Lock FAQs">
    <h2>Quick Questions</h2>
    <div class="bs-faq-grid">
      <div class="bs-faq-item">
        <h4>Is &#8377;500 / &#8377;1,000 extra charge?</h4>
        <p>No. It is 100% adjusted in your total fee. For &#8377;3,000 you pay &#8377;2,500 later; for &#8377;5,000 you pay &#8377;4,000 later.</p>
      </div>
      <div class="bs-faq-item">
        <h4>When do I pay the remaining fee?</h4>
        <p>You pay the remaining balance when your batch starts at the academy. Your seat lock confirms your spot immediately.</p>
      </div>
      <div class="bs-faq-item">
        <h4>Can I upgrade from &#8377;3,000 to &#8377;5,000 later?</h4>
        <p>Yes, you can upgrade anytime from your Student Portal by paying only the plan difference.</p>
      </div>
    </div>
  </section>

  <script>
    (function () {
      var slugMap = <?= json_encode($courseSlugMap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
      var form = document.getElementById('seatBookingForm');
      var step2Card = document.getElementById('bsStep2Card');
      var courseRow = document.getElementById('bsCourseRow');
      var courseSelect = document.getElementById('bsCourseSelect');
      var webStackWrap = document.getElementById('bsWebStackWrap');
      var webStackSelect = document.getElementById('bsWebStack');
      var planCodeInput = document.getElementById('bsPlanCode');
      var planTierInput = document.getElementById('bsPlanTier');
      var seeDiffLink = document.getElementById('bsSeeDiffLink');
      var diffHint = document.getElementById('bsDiffHint');
      var defaultDiffHint = diffHint.textContent;
      var diffLabel = seeDiffLink.querySelector('span');
      var resumeInput = document.getElementById('bsResume');
      var resumeBox = document.getElementById('bsResumeBox');
      var resumeLabel = document.getElementById('bsResumeLabel');
      var resumeBadge = document.getElementById('bsResumeBadge');
      var feedback = document.getElementById('bsFeedback');
      var payBtn = document.getElementById('bsPayBtn');
      var payBtnLabel = document.getElementById('bsPayBtnLabel');
      var sumPayBox = document.getElementById('bsSumPayBox');

      var sumCourse = document.getElementById('bsSumCourse');
      var sumPlan = document.getElementById('bsSumPlan');
      var sumTotal = document.getElementById('bsSumTotal');
      var sumBalance = document.getElementById('bsSumBalance');
      var sumPayToday = document.getElementById('bsSumPayToday');

      var currentPlan = planCodeInput.value === '3000' ? '3000' : '5000';
      var isSubmitting = false;
      var stageTimers = [];

      function clearStageTimers() {
        stageTimers.forEach(clearTimeout);
        stageTimers = [];
      }

      function esc(str) {
        return String(str).replace(/[&<>"']/g, function (c) {
          return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
      }

      function pulseFocusEl(el) {
        if (!el) return;
        el.classList.remove('bs-focus-pulse');
        void el.offsetWidth;
        el.classList.add('bs-focus-pulse');
        var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        el.scrollIntoView({ behavior: reduced ? 'instant' : 'smooth', block: 'center' });
        if (typeof el.focus === 'function') el.focus({ preventScroll: true });
      }

      function showAlert(msg) {
        if (!feedback) return;
        feedback.innerHTML = '<div class="bs-alert" role="alert">' + esc(msg) + '</div>';
        feedback.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }

      function syncCourseUI() {
        var courseVal = (courseSelect.value || '').trim();
        sumCourse.textContent = courseVal || 'Select a course';

        var isWeb = /web/i.test(courseVal);
        if (courseRow) courseRow.classList.toggle('is-single', !isWeb);
        if (webStackWrap && webStackSelect) {
          webStackWrap.style.display = isWeb ? '' : 'none';
          webStackSelect.required = isWeb;
          if (!isWeb) webStackSelect.value = '';
        }

        var slug = slugMap[courseVal.toLowerCase()] || '';
        if (slug) {
          var url = 'course-details?course=' + encodeURIComponent(slug);
          var stack = isWeb && webStackSelect ? webStackSelect.selectedOptions[0] : null;
          var stackKey = stack && stack.dataset.stack;
          if (stackKey) url += '&stack=' + encodeURIComponent(stackKey);
          seeDiffLink.href = url + '#plans-compare';
          seeDiffLink.target = '_blank';
          diffLabel.textContent = 'View comparison';
          diffHint.textContent = courseVal + (stackKey ? ' · ' + stack.value : '');
        } else {
          seeDiffLink.href = '#bsCourseSelect';
          seeDiffLink.removeAttribute('target');
          diffLabel.textContent = courseVal ? 'Change course' : 'Choose course';
          diffHint.textContent = courseVal ? 'No syllabus comparison is available for this course.' : defaultDiffHint;
        }
      }

      function selectPlan(code, animate) {
        currentPlan = code === '3000' ? '3000' : '5000';
        planCodeInput.value = currentPlan;
        planTierInput.value = currentPlan === '3000'
          ? '₹3,000 · Foundation & Small Projects'
          : '₹5,000 · Pro Production + LinkedIn & Resume';

        var activeCard = document.querySelector('[data-plan-card="' + currentPlan + '"]');
        var lockAmt = activeCard ? Number(activeCard.getAttribute('data-lock')) : (currentPlan === '3000' ? 500 : 1000);
        var totalAmt = activeCard ? Number(activeCard.getAttribute('data-total')) : Number(currentPlan);
        var balanceAmt = Math.max(0, totalAmt - lockAmt);

        document.querySelectorAll('[data-plan-card]').forEach(function (card) {
          var c = card.getAttribute('data-plan-card');
          var isSel = c === currentPlan;
          card.classList.toggle('is-active', isSel);
          var ind = card.querySelector('[data-ind]');
          if (ind) ind.textContent = isSel ? '● Selected Plan' : ('○ Select ₹' + Number(c).toLocaleString('en-IN') + ' Plan');
        });

        sumPlan.textContent = currentPlan === '3000' ? 'Foundation (₹3,000)' : 'Pro Production (₹5,000)';
        sumTotal.textContent = '₹' + totalAmt.toLocaleString('en-IN');
        sumBalance.textContent = '₹' + balanceAmt.toLocaleString('en-IN');
        sumPayToday.textContent = '₹' + lockAmt.toLocaleString('en-IN');

        if (animate && sumPayBox) {
          sumPayBox.classList.remove('is-popping');
          void sumPayBox.offsetWidth;
          sumPayBox.classList.add('is-popping');
        }
        if (!isSubmitting) {
          payBtnLabel.textContent = 'Lock My Seat · ₹' + lockAmt.toLocaleString('en-IN') + ' →';
        }
      }

      document.querySelectorAll('[data-plan-card]').forEach(function (card) {
        card.addEventListener('click', function () {
          selectPlan(card.getAttribute('data-plan-card'), true);
          if (step2Card) {
            step2Card.classList.add('is-staged');
            setTimeout(function () { step2Card.classList.remove('is-staged'); }, 800);
          }
        });
      });

      courseSelect.addEventListener('change', syncCourseUI);
      if (webStackSelect) webStackSelect.addEventListener('change', syncCourseUI);

      seeDiffLink.addEventListener('click', function (e) {
        if (seeDiffLink.hash === '#bsCourseSelect') {
          e.preventDefault();
          pulseFocusEl(courseSelect);
        }
      });

      resumeInput.addEventListener('change', function () {
        var file = resumeInput.files && resumeInput.files[0];
        if (file) {
          var sizeMb = (file.size / (1024 * 1024)).toFixed(2);
          resumeLabel.textContent = file.name + ' (' + sizeMb + ' MB)';
          resumeBadge.textContent = '✓ Attached';
          resumeBox.classList.add('has-file');
        } else {
          resumeLabel.textContent = 'Click to upload your Resume / CV (Required)';
          resumeBadge.textContent = 'Upload';
          resumeBox.classList.remove('has-file');
        }
      });

      function submitPayUCheckout(checkout) {
        var f = document.createElement('form');
        f.method = 'POST';
        f.action = checkout.action;
        f.style.display = 'none';
        var fields = checkout.fields || {};
        Object.keys(fields).forEach(function (k) {
          var inp = document.createElement('input');
          inp.type = 'hidden';
          inp.name = k;
          inp.value = String(fields[k] == null ? '' : fields[k]);
          f.appendChild(inp);
        });
        document.body.appendChild(f);
        f.submit();
      }

      function startStagedButtonAnimation() {
        clearStageTimers();
        payBtn.disabled = true;
        payBtn.classList.add('is-pulsing');
        payBtnLabel.textContent = 'Validating details…';
        stageTimers.push(setTimeout(function () {
          if (isSubmitting) payBtnLabel.textContent = 'Confirming seat availability…';
        }, 700));
        stageTimers.push(setTimeout(function () {
          if (isSubmitting) payBtnLabel.textContent = 'Connecting to PayU…';
        }, 1600));
        stageTimers.push(setTimeout(function () {
          if (isSubmitting) payBtnLabel.textContent = 'Preparing secure payment…';
        }, 2800));
      }

      function stopStagedButtonAnimation() {
        clearStageTimers();
        isSubmitting = false;
        payBtn.disabled = false;
        payBtn.classList.remove('is-pulsing');
        selectPlan(currentPlan, false);
      }

      payBtn.addEventListener('click', function () {
        if (isSubmitting) return;
        feedback.innerHTML = '';

        if (!courseSelect.value.trim()) {
          showAlert('Please select your course before locking your seat.');
          pulseFocusEl(courseSelect);
          return;
        }
        if (!resumeInput.files || !resumeInput.files.length) {
          showAlert('Please upload your Resume / CV (PDF, DOC, or DOCX) before locking your seat.');
          pulseFocusEl(resumeBox);
          return;
        }
        if (!form.checkValidity()) {
          var firstInvalid = form.querySelector(':invalid');
          if (firstInvalid) pulseFocusEl(firstInvalid);
          form.reportValidity();
          return;
        }

        isSubmitting = true;
        startStagedButtonAnimation();

        fetch(payBtn.getAttribute('data-pay-url') || 'payment/create-order', {
          method: 'POST',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body: new FormData(form)
        })
          .then(function (res) {
            return res.json().catch(function () {
              return { ok: false, message: 'Unexpected server response.' };
            });
          })
          .then(function (data) {
            if (data && data.ok && data.payment_link_url) {
              payBtnLabel.textContent = 'Redirecting to PayU…';
              if (data.is_local_host && data.status_url) {
                var win = window.open(data.payment_link_url, '_blank', 'noopener');
                if (win) { window.location.href = data.status_url; return; }
              }
              window.location.href = data.payment_link_url;
              return;
            }
            if (data && data.ok && data.checkout && data.checkout.action) {
              payBtnLabel.textContent = 'Redirecting to PayU…';
              submitPayUCheckout(data.checkout);
              return;
            }
            if (data && data.ok && data.status_url) {
              payBtnLabel.textContent = 'Confirming order…';
              window.location.href = data.status_url;
              return;
            }
            stopStagedButtonAnimation();
            showAlert((data && data.message) || 'Unable to start payment. Please try again.');
          })
          .catch(function () {
            stopStagedButtonAnimation();
            showAlert('Network error. Please try again.');
          });
      });

      syncCourseUI();
      selectPlan(currentPlan, false);
    })();
  </script>
</body>
</html>
