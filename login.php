<?php
require_once __DIR__ . '/includes/initialize.php';

if (is_logged_in()) {
    redirect('/index.php');
}

$err = '';

// OPTIONAL: set client logo path (leave empty string if no logo)
$CLIENT_LOGO = 'akash.jpeg'; // e.g. '/uploads/client-logo.png'

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login_id = trim($_POST['login_id'] ?? '');
    $pw       = strval($_POST['password'] ?? '');
    $tok      = $_POST['csrf'] ?? '';

    if (!verify_csrf($tok)) {
        $err = 'Invalid request. Please refresh and try again.';
    } elseif ($login_id === '' || $pw === '') {
        $err = 'Please enter username and password.';
    } else {
        // LOGIN USING USERNAME ONLY
        $sql = "SELECT id,name,username,email,mobile_no,password_hash,role_id,status 
                FROM jos_admin_users 
                WHERE status=1 AND username=? LIMIT 1";

        if ($st = $con->prepare($sql)) {
            $st->bind_param('s', $login_id);
            $st->execute();
            $u = $st->get_result()->fetch_assoc();
            $st->close();

            if ($u && password_verify($pw, $u['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_user'] = $u;
                redirect($_GET['next'] ?? '/index.php');
            } else {
                $err = 'Invalid username or password.';
            }
        } else {
            $err = 'Something went wrong. Please try again.';
        }
    }
}

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Production ERP &mdash; Admin Login</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <!-- Shared theme -->
    <link rel="stylesheet" href="/includes/ui.css">

    <style>
        /* Page layout */
        body {
            margin: 0;
            font-family: system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;
            background: radial-gradient(circle at top, #e5edff 0, #f4f5f7 40%, #f3f4f6 100%);
        }

        .login-shell {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }

        /* Light card overriding dark .card from ui.css */
        .card.login-card {
            max-width: 440px;
            width: 100%;
            background: #ffffff;
            color: #111827;
            border-radius: 18px;
            border: 1px solid #e5e7eb;
            box-shadow: 0 20px 45px rgba(15,23,42,0.12);
            padding: 28px 26px 22px;
        }

        @media (min-width: 640px) {
            .card.login-card {
                padding: 32px 30px 26px;
            }
        }

        /* Brand row (client logo + product branding) */
        .login-brand-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 10px;
        }

        .client-logo-wrap {
            flex-shrink: 0;
        }

        .client-logo {
            max-height: 54px;
            max-width: 140px;
            object-fit: contain;
            display: block;
        }

        .inventive-brand {
            text-align: right;
            font-size: 11px;
            line-height: 1.3;
            color: #6b7280;
        }

        .inventive-brand strong {
            display: block;
            font-weight: 600;
            color: #111827;
        }

        .login-header {
            margin-bottom: 18px;
        }

        .brand-text {
            font-size: 12px;
            letter-spacing: .18em;
            text-transform: uppercase;
            color: #9ca3af;
            margin-bottom: 6px;
        }

        .login-title {
            font-size: 24px;
            font-weight: 600;
            margin: 0 0 4px;
            display: flex;
            align-items: center;
            gap: 8px;
            color: #111827;
        }

        .login-title::before {
            content: "";
            width: 3px;
            height: 22px;
            border-radius: 999px;
            background: linear-gradient(135deg, #2563eb, #4f46e5); /* theme blue */
        }

        .login-subtitle {
            margin: 0;
            font-size: 13px;
            color: #6b7280;
        }

        /* Inputs – explicit override for .inp from ui.css */
        .card.login-card .inp {
            display: block;
            width: 100%;
            box-sizing: border-box;
            background: #ffffff;
            color: #111827;
            border: 1px solid #d1d5db;
            border-radius: 6px;
            padding: 8px 10px;
            font-size: 14px;
            line-height: 1.4;
        }

        .card.login-card .inp::placeholder {
            color: #9ca3af;
        }

        .card.login-card .inp:focus {
            outline: none;
            border-color: #2563eb;
            box-shadow: 0 0 0 1px rgba(37,99,235,.35);
        }

        .login-form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 14px;
        }

        .login-label {
            font-size: 13px;
            color: #4b5563;
        }

        .alert {
            border-radius: 8px;
            padding: 9px 11px;
            font-size: 13px;
            margin-bottom: 12px;
            border: 1px solid transparent;
        }

        .alert.error {
            background: #fef2f2;
            color: #b91c1c;
            border-color: #fecaca;
        }

        .login-actions {
            display: flex;
            align-items: center;
            justify-content: flex-start;
            gap: 8px;
            margin-top: 8px;
        }

        .login-footer {
            margin-top: 16px;
            font-size: 11px;
            color: #9ca3af;
            text-align: center;
        }

        .login-footer span {
            display: block;
        }

        .login-footer .powered {
            margin-top: 2px;
            color: #6b7280;
        }
    </style>
</head>
<body>
<div class="login-shell">
    <div class="card login-card">
        <div class="login-brand-row">
            <div class="client-logo-wrap">
                <?php if (!empty($CLIENT_LOGO)): ?>
                    <img src="<?= htmlspecialchars($CLIENT_LOGO) ?>"
                         alt="Client Logo"
                         class="client-logo">
                <?php else: ?>
                    <span style="font-size:11px;color:#9ca3af;">Client Logo</span>
                <?php endif; ?>
            </div>
            <div class="inventive-brand">
                <strong>Inventive ERP</strong>
                <span>Production ERP Console</span>
            </div>
        </div>

        <div class="login-header">
            <div class="brand-text">Production ERP Console</div>
            <h1 class="login-title">Admin Login</h1>
            <p class="login-subtitle">Sign in to access your dashboard.</p>
        </div>

        <?php if ($err): ?>
            <div class="alert error">
                <?= htmlspecialchars($err) ?>
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrf) ?>">

            <div class="login-form-group">
                <label for="login_id" class="login-label">Username</label>
                <input
                    id="login_id"
                    name="login_id"
                    class="inp"
                    value="<?= htmlspecialchars($_POST['login_id'] ?? '') ?>"
                    placeholder="Enter username"
                    autocomplete="username"
                    required
                >
            </div>

            <div class="login-form-group">
                <label for="password" class="login-label">Password</label>
                <input
                    id="password"
                    name="password"
                    type="password"
                    class="inp"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >
            </div>

            <div class="login-actions">
                <button class="btn primary" type="submit">Login</button>
            </div>
        </form>

        <div class="login-footer">
            <span>&copy; <?= date('Y') ?> Inventive Infotech. All rights reserved.</span>
            <span class="powered">Powered by Inventive ERP</span>
        </div>
    </div>
</div>
</body>
</html>
