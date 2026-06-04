<?php
// index.php – Home / Dashboard for ERP Console (AGCM)

// 1) Bootstrap + Auth
require_once __DIR__ . '/includes/auth.php';
require_login();

// Get logged-in user from helper (defined in initialize.php)
$user = current_user() ?? [];

// 2) Page variables used by ui_autoshell.php
$pageTitle   = 'Dashboard – ERP Console';
$systemTitle = 'ERP Console';
$systemCode  = 'AGCM';

// Which top menu tab should be active (used inside ui_autoshell.php)
$TOPNAV = 'dashboard';

// Logged-in user values (from session / current_user)
$userName    = $user['name']      ?? 'User';
$userLoginId = $user['login_id']  ?? ($user['email'] ?? ($user['mobile_no'] ?? ''));

// 3) Capture this page's HTML into $CONTENT
ob_start();
?>

    <style>
        /* Simple blank-state styling (non-intrusive) */
        .blank-state {
            min-height: calc(100vh - 140px);
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            flex-direction: column;
            gap: 8px;
        }
        .blank-state-title {
            font-size: 1.75rem;
            font-weight: 600;
            letter-spacing: 0.03em;
        }
        .blank-state-subtitle {
            font-size: 0.95rem;
            color: var(--muted-text, #6b7280);
        }
    </style>

    <div class="blank-state">
        <div class="blank-state-title">Welcome User</div>
        <div class="blank-state-subtitle">
            Your production control dashboard is being configured... 
        </div>
    </div>

<?php
// 4) Get buffer content
$CONTENT = ob_get_clean();

// 5) Render final page using master layout (ui_autoshell.php loads ui.css)
require __DIR__ . '/includes/ui_autoshell.php';
