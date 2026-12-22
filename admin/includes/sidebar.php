<?php
/**
 * Shared admin navigation. Pages supply $activeNav, $logo and $brandConfig.
 */
require_once __DIR__ . '/enrollment-views.php';
require_once __DIR__ . '/cleanup-helper.php';

$activeNav = $activeNav ?? 'dashboard';
$activeEnrollView = $activeEnrollView ?? '';
$adminUser = (string) ($_SESSION['admin_username'] ?? 'admin');
$adminInitial = strtoupper(substr($adminUser !== '' ? $adminUser : 'A', 0, 1));
$faviconPath = '../assets/image/favicon.webp?v=' . (@filemtime(__DIR__ . '/../../assets/image/favicon.webp') ?: 1);
$sidebarCounts = isset($conn) ? getEnrollmentViewCounts($conn) : null;
$sidebarTrashCount = isset($conn) ? (int) (getTrashCounts($conn)['total'] ?? 0) : 0;

$sidebarItems = [
    [
        'key'   => 'dashboard',
        'href'  => 'dashboard',
        'label' => 'Dashboard',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>',
    ],
    [
        'key'   => 'enrollments',
        'href'  => 'enrollments',
        'label' => 'Students',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    ],
    [
        'key'   => 'payments',
        'href'  => 'payments',
        'label' => 'Payments',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>',
    ],
    [
        'key'   => 'notifications',
        'href'  => 'notifications',
        'label' => 'Notifications',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
    ],
    [
        'key'   => 'courses',
        'href'  => 'courses',
        'label' => 'Courses',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
    ],
    [
        'key'   => 'team',
        'href'  => 'team',
        'label' => 'Team & Mentors',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" y1="8" x2="19" y2="14"/><line x1="22" y1="11" x2="16" y2="11"/></svg>',
    ],
    [
        'key'   => 'site-content',
        'href'  => 'site-content',
        'label' => 'Website Content',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="9" y1="10" x2="9" y2="20"/></svg>',
    ],
    [
        'key'   => 'trash',
        'href'  => 'trash',
        'label' => 'Trash & Cleanup',
        'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6m4-6v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>',
    ],
];
?>
<!-- Small screens and touch devices -->
<header class="adm-mobile-bar">
    <a class="adm-mobile-brand" href="dashboard">
        <img src="<?= htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string) ($brandConfig['logo_alt'] ?? 'WeNext'), ENT_QUOTES, 'UTF-8') ?>">
        <span class="brand-pill">Admin</span>
    </a>
    <button type="button" class="adm-menu-toggle" id="admSidebarToggle" aria-expanded="false" aria-controls="admSidebar" aria-label="Open menu">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        <span>Menu</span>
    </button>
</header>

<div class="adm-sidebar-backdrop" id="admSidebarBackdrop" aria-hidden="true"></div>

<aside class="adm-sidebar" id="admSidebar" aria-label="Admin navigation">
  <div class="adm-sb-inner">
    <div class="adm-sb-top">
        <a href="dashboard" class="adm-sb-brand" aria-label="WeNext admin dashboard">
            <span class="adm-sb-mark">
                <img src="<?= htmlspecialchars($faviconPath, ENT_QUOTES, 'UTF-8') ?>" alt="">
            </span>
            <span class="adm-sb-full-brand">
                <img src="<?= htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string) ($brandConfig['logo_alt'] ?? 'WeNext'), ENT_QUOTES, 'UTF-8') ?>">
                <span class="brand-pill">Admin</span>
            </span>
        </a>
        <button type="button" class="adm-sb-close" id="admSidebarClose" aria-label="Close menu">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M6 18 18 6"/></svg>
        </button>
    </div>

    <nav class="adm-sb-nav" aria-label="Admin pages">
        <?php foreach ($sidebarItems as $item):
            $isActive = ($activeNav === $item['key']);
            $hasSub = ($item['key'] === 'enrollments');
            ?>
            <div class="adm-sb-item">
                <a href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                   class="adm-sb-link<?= $isActive ? ' is-active' : '' ?>"
                   <?= $isActive ? 'aria-current="' . ($hasSub ? 'true' : 'page') . '"' : '' ?>>
                    <span class="adm-sb-icon"><?= $item['icon'] ?></span>
                    <span class="adm-sb-label">
                        <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
                        <?php if ($item['key'] === 'trash' && $sidebarTrashCount > 0): ?>
                            <small><?= number_format($sidebarTrashCount) ?> in trash</small>
                        <?php elseif ($hasSub && $isActive && isset(ADMIN_STUDENT_VIEWS[$activeEnrollView])): ?>
                            <small><?= ADMIN_STUDENT_VIEWS[$activeEnrollView] ?></small>
                        <?php endif; ?>
                    </span>
                </a>
                <?php if ($hasSub): ?>
                    <button type="button" class="adm-sb-caret" id="admStudentsToggle"
                            aria-expanded="false" aria-controls="admStudentsTree" aria-label="Student views">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="6 9 12 15 18 9"/></svg>
                    </button>
                    <div class="adm-sb-tree" id="admStudentsTree" inert>
                        <div>
                            <?php foreach (ADMIN_STUDENT_VIEWS as $view => $label): ?>
                                <a href="enrollments?view=<?= $view ?>"
                                   class="adm-sb-branch"<?= $isActive && $activeEnrollView === $view ? ' aria-current="page"' : '' ?>>
                                    <span><?= $label ?></span>
                                    <?php if (isset($sidebarCounts[$view])): ?>
                                        <span class="adm-sb-count"><?= number_format((int) $sidebarCounts[$view]) ?></span>
                                    <?php endif; ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="adm-sb-foot">
        <a href="../home" target="_blank" rel="noopener noreferrer" class="adm-sb-link adm-sb-ext">
            <span class="adm-sb-icon">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            </span>
            <span class="adm-sb-label">Live Website</span>
        </a>

        <div class="adm-sb-user" title="<?= htmlspecialchars($adminUser, ENT_QUOTES, 'UTF-8') ?>">
            <span class="adm-sb-avatar"><?= htmlspecialchars($adminInitial, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="adm-sb-user-info">
                <strong><?= htmlspecialchars($adminUser, ENT_QUOTES, 'UTF-8') ?></strong>
                <small>Administrator</small>
            </span>
        </div>

        <a href="logout" class="adm-sb-link adm-sb-logout">
            <span class="adm-sb-icon">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            </span>
            <span class="adm-sb-label">Logout</span>
        </a>
    </div>
  </div>
</aside>
