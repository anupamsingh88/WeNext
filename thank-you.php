<?php
$brandConfig = require __DIR__ . '/config.php';
session_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enrollment Successful | WeNext</title>
    <link rel="icon" type="image/png" href="assets/image/favicon.png?v=<?= @filemtime(__DIR__ . '/assets/image/favicon.png') ?: 1 ?>">
    <link rel="stylesheet" href="assets/css/theme.css">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: linear-gradient(135deg, var(--blue-soft), var(--light));
            color: var(--text);
            min-height: 100vh;
            min-height: 100svh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: max(20px, env(safe-area-inset-top, 0px)) max(20px, env(safe-area-inset-right, 0px)) max(20px, env(safe-area-inset-bottom, 0px)) max(20px, env(safe-area-inset-left, 0px));
        }

        .success-card {
            background: var(--white);
            border: 1px solid var(--border);
            width: 100%;
            max-width: 520px;
            padding: clamp(30px, 6vw, 42px) clamp(20px, 5vw, 30px);
            text-align: center;
            border-radius: 18px;
            box-shadow: 0 12px 32px rgba(15, 27, 77, 0.1);
        }

        .site-logo {
            display: block;
            width: min(250px, 82%);
            margin: 0 auto 24px;
        }

        .site-logo img {
            display: block;
            width: 100%;
            height: auto;
        }

        .success-icon {
            width: 85px;
            height: 85px;
            background: var(--green-soft);
            color: var(--green-dark);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 45px;
            margin: 0 auto 25px;
        }

        h1 {
            color: var(--brown);
            font-size: 29px;
            margin-bottom: 15px;
        }

        .message {
            color: var(--muted);
            font-size: 16px;
            line-height: 1.7;
            margin-bottom: 25px;
        }

        .notice {
            background: var(--blue-soft);
            padding: 16px;
            border-radius: 10px;
            color: var(--text);
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 28px;
        }

        .home-btn {
            display: inline-block;
            background: var(--blue);
            color: #FFFFFF;
            text-decoration: none;
            padding: 14px 28px;
            border-radius: 8px;
            font-weight: bold;
            transition: background 0.2s;
        }

        .home-btn:hover {
            background: var(--blue-hover);
        }

        .home-btn:focus-visible {
            outline: 3px solid var(--blue);
            outline-offset: 3px;
        }
        .brand {
            margin-top: 28px;
            color: var(--muted);
            font-size: 13px;
        }

        @media (max-width: 480px) {
            .success-card {
                padding: 28px 18px;
                border-radius: 14px;
            }
            .home-btn {
                display: block;
                width: 100%;
                text-align: center;
            }
            h1 {
                font-size: 24px;
            }
        }
    </style>
</head>

<body>
    <main class="success-card">
        <a class="site-logo" href="home" aria-label="WeNext home">
            <?php /*
            <img src="assets/image/wenextlogo.png?v=<?= @filemtime(__DIR__ . '/assets/image/wenextlogo.png') ?: 1 ?>" alt="WeNext Tech Academy" width="2172" height="724">
            */ ?>
            <img src="<?= htmlspecialchars($brandConfig['logo_src'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($brandConfig['logo_alt'], ENT_QUOTES, 'UTF-8') ?>" width="<?= (int) $brandConfig['logo_width'] ?>" height="<?= (int) $brandConfig['logo_height'] ?>">
        </a>
        <div class="success-icon">&#10003;</div>

        <h1>Enrollment Successful!</h1>

        <p class="message">
            Thank you for choosing WeNext.
            Your enrollment application has been submitted successfully.
        </p>

        <div class="notice">
            Our team will review your details and contact you regarding
            your selected training program.
        </div>

        <a href="home" class="home-btn">Back to Home</a>

        <p class="brand">© <?php echo date("Y"); ?> WeNext. All rights reserved.</p>
    </main>
</body>
</html>
