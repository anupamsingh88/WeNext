<?php
$brandConfig = require __DIR__ . '/../config.php';
session_start();
require_once __DIR__ . '/../db.php';

function ensureAdminAccount(mysqli $conn): void
{
    $conn->query(
        "CREATE TABLE IF NOT EXISTS admins (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(100) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL DEFAULT '',
            password VARCHAR(255) NOT NULL DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $columns = $conn->query('SHOW COLUMNS FROM admins');
    if ($columns) {
        $existing = [];
        while ($row = $columns->fetch_assoc()) {
            $existing[$row['Field']] = true;
        }

        if (!isset($existing['password_hash'])) {
            $conn->query('ALTER TABLE admins ADD COLUMN password_hash VARCHAR(255) NOT NULL DEFAULT "" AFTER username');
        }
        if (!isset($existing['password'])) {
            $conn->query('ALTER TABLE admins ADD COLUMN password VARCHAR(255) NOT NULL DEFAULT "" AFTER password_hash');
        }
    }

    $defaultUser = 'admin';
    $defaultPassword = 'admin123';
    $defaultHash = password_hash($defaultPassword, PASSWORD_DEFAULT);

    $stmt = $conn->prepare('SELECT id, password_hash, password FROM admins WHERE username = ? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('s', $defaultUser);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$existing) {
            $insert = $conn->prepare('INSERT INTO admins (username, password_hash, password) VALUES (?, ?, ?)');
            if ($insert) {
                $insert->bind_param('sss', $defaultUser, $defaultHash, $defaultPassword);
                $insert->execute();
                $insert->close();
            }
        } elseif (empty($existing['password_hash']) && !empty($existing['password'])) {
            $update = $conn->prepare('UPDATE admins SET password_hash = ?, password = ? WHERE username = ? LIMIT 1');
            if ($update) {
                $update->bind_param('sss', $defaultHash, $defaultPassword, $defaultUser);
                $update->execute();
                $update->close();
            }
        }
    }
}

ensureAdminAccount($conn);

if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: admin/dashboard');
    exit;
}

$error = '';

function admin_can_login(mysqli $conn, string $username, string $password): bool
{
    $username = trim($username);
    $password = (string) $password;

    if ($username === '' || $password === '') {
        return false;
    }

    $stmt = $conn->prepare('SELECT password_hash, password FROM admins WHERE username = ? LIMIT 1');
    if ($stmt === false) {
        return false;
    }

    $stmt->bind_param('s', $username);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();

    if (!$row) {
        return false;
    }

    if (!empty($row['password_hash']) && password_verify($password, $row['password_hash'])) {
        return true;
    }

    if (isset($row['password']) && $row['password'] !== '' && hash_equals((string) $row['password'], $password)) {
        return true;
    }

    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (admin_can_login($conn, $username, $password)) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_username'] = $username;
        header('Location: admin/dashboard');
        exit;
    }

    $error = 'Invalid username or password!';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>WeNext Admin Console — Sign In</title>
    <link rel="icon" type="image/png" href="assets/image/favicon.png?v=<?= @filemtime(__DIR__ . '/../assets/image/favicon.png') ?: 1 ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/theme.css?v=<?= @filemtime(__DIR__ . '/../assets/css/theme.css') ?: 1 ?>">
    <style>
        :root {
            --display: "Poppins", "Plus Jakarta Sans", system-ui, sans-serif;
            --body: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", Arial, sans-serif;
            --serif: "Instrument Serif", Georgia, serif;
            --mono: "JetBrains Mono", ui-monospace, SFMono-Regular, Menlo, monospace;
            --ease: cubic-bezier(0.22, 1, 0.36, 1);
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            min-height: 100svh;
            display: grid;
            place-items: center;
            padding: clamp(18px, 3vw, 36px);
            font-family: var(--body);
            color: var(--prussian);
            background:
                radial-gradient(640px 380px at 10% 10%, rgba(240, 216, 182, 0.72), transparent 65%),
                radial-gradient(620px 380px at 92% 90%, rgba(209, 226, 243, 0.72), transparent 65%),
                var(--beige);
            -webkit-font-smoothing: antialiased;
        }

        .auth-shell {
            width: min(100%, 980px);
            display: grid;
            grid-template-columns: 1.08fr 0.92fr;
            background: #FFFFFF;
            border: 1px solid var(--line);
            border-radius: 28px;
            overflow: hidden;
            box-shadow:
                0 30px 68px -20px rgba(3, 42, 66, 0.18),
                0 10px 24px -10px rgba(3, 42, 66, 0.08);
            animation: cardRise 0.65s var(--ease) both;
        }

        @keyframes cardRise {
            from { opacity: 0; transform: translateY(18px) scale(0.985); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        /* Left Visual / Brand Showcase Panel */
        .brand-panel {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 28px;
            padding: clamp(28px, 4vw, 44px);
            color: var(--beige);
            background:
                radial-gradient(circle at 86% 14%, rgba(179, 146, 111, 0.24), transparent 46%),
                radial-gradient(circle at 12% 92%, rgba(209, 226, 243, 0.14), transparent 44%),
                linear-gradient(150deg, var(--prussian-mid) 0%, var(--prussian) 62%, var(--prussian-dark) 100%);
        }

        .brand-grid-bg {
            position: absolute;
            inset: 0;
            pointer-events: none;
            background-image: radial-gradient(rgba(209, 226, 243, 0.12) 1px, transparent 1px);
            background-size: 22px 22px;
            -webkit-mask-image: radial-gradient(circle at 30% 30%, #000 10%, transparent 80%);
            mask-image: radial-gradient(circle at 30% 30%, #000 10%, transparent 80%);
        }

        .brand-ring {
            position: absolute;
            width: 340px;
            height: 340px;
            right: -130px;
            bottom: -130px;
            border-radius: 50%;
            border: 1.5px dashed rgba(240, 216, 182, 0.2);
            box-shadow: 0 0 0 32px rgba(255, 255, 255, 0.025);
            pointer-events: none;
        }

        .brand-top {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }

        .brand-logo-pill {
            display: inline-flex;
            align-items: center;
            padding: 8px 14px;
            border-radius: 999px;
            background: #FFFFFF;
            box-shadow: 0 10px 24px rgba(2, 29, 46, 0.28);
        }

        .brand-logo {
            display: block;
            height: 40px;
            width: auto;
        }

        .status-chip {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.14);
            font: 700 11px var(--mono);
            letter-spacing: 0.04em;
            color: var(--columbia);
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--lion);
            box-shadow: 0 0 0 3px rgba(179, 146, 111, 0.28);
            animation: statusPulse 1.8s ease-in-out infinite;
        }

        @keyframes statusPulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(0.8); opacity: 0.55; }
        }

        .brand-copy {
            position: relative;
            z-index: 1;
        }

        .brand-copy h1 {
            margin: 0;
            font-family: var(--display);
            font-size: clamp(28px, 3.2vw, 40px);
            font-weight: 700;
            line-height: 1.12;
            letter-spacing: -0.025em;
            color: #FFFFFF;
        }

        .serif-accent {
            display: block;
            font-family: var(--serif);
            font-style: italic;
            font-weight: 400;
            font-size: 1.16em;
            color: var(--wheat);
            letter-spacing: -0.015em;
            margin-top: 2px;
        }

        .brand-copy p {
            margin: 14px 0 0;
            font-size: 14.5px;
            line-height: 1.65;
            color: rgba(240, 240, 220, 0.78);
            max-width: 39ch;
        }

        .telemetry-box {
            position: relative;
            z-index: 1;
            display: grid;
            gap: 10px;
            padding: 16px;
            border-radius: 18px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
        }

        .tel-item {
            display: flex;
            align-items: center;
            gap: 11px;
            font-size: 13px;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.9);
        }

        .tel-ico {
            flex: none;
            width: 28px;
            height: 28px;
            border-radius: 8px;
            display: grid;
            place-items: center;
            background: rgba(179, 146, 111, 0.22);
            color: var(--wheat);
        }

        .tel-ico svg {
            width: 14px;
            height: 14px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2.2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        /* Right Form Panel */
        .form-panel {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: clamp(28px, 4vw, 44px);
            background: #FFFFFF;
        }

        .form-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 24px;
        }

        .back-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 13px;
            border-radius: 999px;
            border: 1px solid var(--line);
            background: var(--beige);
            color: var(--prussian);
            font-size: 12.5px;
            font-weight: 700;
            text-decoration: none;
            transition: background 0.2s var(--ease), border-color 0.2s, transform 0.2s var(--ease);
        }

        .back-pill:hover {
            background: var(--columbia);
            border-color: rgba(3, 42, 66, 0.22);
            transform: translateX(-2px);
        }

        .back-pill svg {
            width: 14px;
            height: 14px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2.2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .portal-tag {
            font: 700 11px var(--mono);
            color: var(--lion-text);
            padding: 5px 10px;
            border-radius: 999px;
            background: var(--coral-soft);
        }

        .login-box h2 {
            margin: 0;
            font-family: var(--display);
            font-size: clamp(26px, 2.5vw, 32px);
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--prussian);
        }

        .subtitle {
            margin: 6px 0 24px;
            font-size: 14.5px;
            color: var(--muted);
            line-height: 1.5;
        }

        .alert-error {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 0 0 18px;
            padding: 11px 14px;
            border-radius: 13px;
            border: 1px solid #F3B8B2;
            background: #FFF2F0;
            color: #9A2B20;
            font-size: 13.5px;
            font-weight: 700;
            animation: shakeAlert 0.35s var(--ease);
        }

        @keyframes shakeAlert {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-5px); }
            75% { transform: translateX(5px); }
        }

        .form-group {
            margin-bottom: 16px;
        }

        .field-label {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 7px;
            color: var(--prussian);
            font-size: 12.5px;
            font-weight: 700;
        }

        .caps-hint {
            display: none;
            font: 700 10.5px var(--mono);
            color: var(--lion-text);
        }
        .caps-hint.is-on { display: inline; }

        .input-group {
            display: flex;
            align-items: center;
            border-radius: 14px;
            overflow: hidden;
            border: 1.5px solid var(--line);
            background: #FAF9F2;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }

        .input-group:hover {
            border-color: var(--lion);
            background: #FFFFFF;
        }

        .input-group:focus-within {
            border-color: var(--lion);
            background: #FFFFFF;
            box-shadow: 0 0 0 4px rgba(179, 146, 111, 0.2);
        }

        .input-ico {
            width: 44px;
            height: 48px;
            display: inline-grid;
            place-items: center;
            color: var(--muted);
            flex: none;
            transition: color 0.2s;
        }

        .input-group:focus-within .input-ico {
            color: var(--prussian);
        }

        .form-control {
            flex: 1;
            min-width: 0;
            width: 100%;
            height: 48px;
            border: 0;
            border-radius: 0;
            background: transparent;
            color: var(--prussian);
            font: 600 14.5px var(--body);
            padding: 0 14px 0 2px;
        }

        .form-control::placeholder {
            color: #7D8E9A;
            font-weight: 500;
        }

        .form-control:focus {
            outline: none;
        }

        .form-control:-webkit-autofill,
        .form-control:-webkit-autofill:hover,
        .form-control:-webkit-autofill:focus {
            -webkit-text-fill-color: var(--prussian);
            -webkit-box-shadow: 0 0 0 100px #FAF9F2 inset;
            box-shadow: 0 0 0 100px #FAF9F2 inset;
            transition: background-color 9999s ease-out 0s;
            caret-color: var(--prussian);
        }

        .input-group:hover .form-control:-webkit-autofill,
        .input-group:focus-within .form-control:-webkit-autofill {
            -webkit-box-shadow: 0 0 0 100px #FFFFFF inset;
            box-shadow: 0 0 0 100px #FFFFFF inset;
        }

        .pw-toggle {
            width: 42px;
            height: 42px;
            margin-right: 4px;
            border: 0;
            border-radius: 10px;
            background: transparent;
            color: var(--muted);
            display: inline-grid;
            place-items: center;
            cursor: pointer;
            flex: none;
            transition: background 0.2s, color 0.2s;
        }

        .pw-toggle:hover {
            background: var(--beige);
            color: var(--prussian);
        }

        .pw-toggle svg {
            width: 17px;
            height: 17px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .btn-signin {
            width: 100%;
            height: 50px;
            margin-top: 6px;
            border: 1.5px solid transparent;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            background: var(--lion);
            color: var(--prussian);
            font: 800 14.5px var(--body);
            cursor: pointer;
            box-shadow: 0 12px 26px -10px rgba(3, 42, 66, 0.28);
            transition: background 0.22s var(--ease), color 0.22s var(--ease), transform 0.22s var(--ease), box-shadow 0.22s var(--ease);
        }

        .btn-signin:hover {
            background: var(--prussian);
            color: var(--beige);
            transform: translateY(-2px);
            box-shadow: 0 16px 32px -10px rgba(3, 42, 66, 0.36);
        }

        .btn-signin:active {
            transform: translateY(0) scale(0.99);
        }

        .btn-signin svg {
            width: 17px;
            height: 17px;
            stroke: currentColor;
            fill: none;
            stroke-width: 2.2;
            stroke-linecap: round;
            stroke-linejoin: round;
            transition: transform 0.22s var(--ease);
        }

        .btn-signin:hover svg {
            transform: translateX(3px);
        }

        .btn-signin:focus-visible,
        .back-pill:focus-visible,
        .pw-toggle:focus-visible {
            outline: 3px solid var(--lion);
            outline-offset: 2px;
        }

        .form-foot {
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid var(--line);
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            font-size: 12px;
            color: var(--muted);
            font-weight: 600;
        }

        .form-foot code {
            font-family: var(--mono);
            font-size: 11px;
            padding: 2px 7px;
            border-radius: 6px;
            background: var(--columbia);
            color: var(--prussian);
        }

        @media (max-width: 820px) {
            .auth-shell {
                grid-template-columns: 1fr;
                max-width: 480px;
            }
            .brand-panel {
                gap: 20px;
                padding: 26px 24px;
            }
            .telemetry-box {
                display: none;
            }
            .form-panel {
                padding: 26px 24px 28px;
            }
        }
        @media (max-width: 480px) {
            body { padding: 12px; }
            .auth-shell { border-radius: 20px; }
            .brand-panel { padding: 20px 18px; gap: 14px; }
            .form-panel { padding: 22px 18px 24px; }
            .form-foot { flex-direction: column; align-items: flex-start; gap: 6px; }
            input[type="text"], input[type="password"] { font-size: 16px; }
        }
    </style>
</head>
<body>
    <main class="auth-shell">
        <section class="brand-panel" aria-label="WeNext Admin Overview">
            <div class="brand-grid-bg" aria-hidden="true"></div>
            <span class="brand-ring" aria-hidden="true"></span>

            <div class="brand-top">
                <div class="brand-logo-pill">
                    <?php /*
                    <img class="brand-logo" src="assets/image/wenextlogo.png?v=<?= @filemtime(__DIR__ . '/../assets/image/wenextlogo.png') ?: 1 ?>" alt="WeNext Tech Academy" width="2172" height="724">
                    */ ?>
                    <img class="brand-logo" src="<?= htmlspecialchars($brandConfig['logo_src'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($brandConfig['logo_alt'], ENT_QUOTES, 'UTF-8') ?>" width="<?= (int) $brandConfig['logo_width'] ?>" height="<?= (int) $brandConfig['logo_height'] ?>">
                </div>
                <span class="status-chip"><span class="status-dot" aria-hidden="true"></span>Admin Console</span>
            </div>

            <div class="brand-copy">
                <h1>Control Center,<span class="serif-accent">Built for Clarity.</span></h1>
                <p>Manage training programs, 12-week syllabi, and live student admissions from one unified workspace.</p>
            </div>

            <div class="telemetry-box" aria-hidden="true">
                <div class="tel-item">
                    <span class="tel-ico"><svg viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M4 19.5A2.5 2.5 0 006.5 22H20V2H6.5A2.5 2.5 0 004 4.5z"/></svg></span>
                    <span>Live Courses &amp; Syllabus Publisher</span>
                </div>
                <div class="tel-item">
                    <span class="tel-ico"><svg viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg></span>
                    <span>Student Enrollments &amp; WKT ID Tracker</span>
                </div>
                <div class="tel-item">
                    <span class="tel-ico"><svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg></span>
                    <span>Session-Protected Access Control</span>
                </div>
            </div>
        </section>

        <section class="form-panel" aria-label="Sign in form">
            <div>
                <div class="form-top">
                    <a class="back-pill" href="home">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M19 12H5M12 19l-7-7 7-7"/></svg>
                        Back to Site
                    </a>
                    <span class="portal-tag">WKT &middot; Staff Only</span>
                </div>

                <div class="login-box">
                    <h2>Welcome back</h2>
                    <p class="subtitle">Enter your administrator credentials to access the dashboard.</p>

                    <?php if ($error !== ''): ?>
                        <div class="alert-error" role="alert">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
                        </div>
                    <?php endif; ?>

                    <form method="POST" id="adminLoginForm" autocomplete="off">
                        <div class="form-group">
                            <label class="field-label" for="username">Username</label>
                            <div class="input-group">
                                <span class="input-ico" aria-hidden="true">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                </span>
                                <input id="username" name="username" type="text" class="form-control" placeholder="Enter admin username" autocomplete="username" autofocus required>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="field-label" for="password">
                                <span>Password</span>
                                <span class="caps-hint" id="capsHint">CAPS LOCK ON</span>
                            </label>
                            <div class="input-group">
                                <span class="input-ico" aria-hidden="true">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                </span>
                                <input id="password" name="password" type="password" class="form-control" placeholder="Enter your password" autocomplete="current-password" required>
                                <button type="button" class="pw-toggle" id="togglePw" aria-label="Show password" aria-pressed="false">
                                    <svg id="eyeIcon" viewBox="0 0 24 24" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn-signin" id="loginSubmit">
                            <span>Sign In to Dashboard</span>
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                        </button>
                    </form>
                </div>
            </div>

            <div class="form-foot">
                <span>WeKnow Technologies &middot; Hazratganj</span>
                <code>TLS / Session Guard</code>
            </div>
        </section>
    </main>

    <script>
        (function () {
            var pw = document.getElementById('password');
            var toggle = document.getElementById('togglePw');
            var caps = document.getElementById('capsHint');
            var form = document.getElementById('adminLoginForm');
            var submitBtn = document.getElementById('loginSubmit');

            if (pw && toggle) {
                var eyeIcon = document.getElementById('eyeIcon');
                toggle.addEventListener('click', function () {
                    var hidden = pw.type === 'password';
                    pw.type = hidden ? 'text' : 'password';
                    toggle.setAttribute('aria-pressed', String(hidden));
                    toggle.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
                    if (eyeIcon) {
                        eyeIcon.innerHTML = hidden
                            ? '<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>'
                            : '<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>';
                    }
                });
            }

            if (pw && caps) {
                ['keyup', 'keydown'].forEach(function (ev) {
                    pw.addEventListener(ev, function (e) {
                        if (typeof e.getModifierState === 'function') {
                            caps.classList.toggle('is-on', e.getModifierState('CapsLock'));
                        }
                    });
                });
            }

            if (form && submitBtn) {
                form.addEventListener('submit', function () {
                    var label = submitBtn.querySelector('span');
                    if (label) label.textContent = 'Signing in...';
                    submitBtn.disabled = true;
                });
            }
        })();
    </script>
</body>
</html>
