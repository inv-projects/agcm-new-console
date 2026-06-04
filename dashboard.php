<?php
// Bootstrap + auth (same as earlier index)
require_once __DIR__ . '/includes/auth.php';
require_login();

/**
 * current_user() is expected to return:
 *   ['id' => int, 'name' => string, 'role_id' => int?, 'role_name' => string?]
 * $con is available from includes/initialize.php via auth.php
 */
$u   = current_user();
$con = isset($GLOBALS['con']) ? $GLOBALS['con'] : null;

/* ============================================================
   Tiny helpers
   ============================================================ */
if (!function_exists('table_exists')) {
    function table_exists(mysqli $con, string $table): bool {
        $t = mysqli_real_escape_string($con, $table);
        $r = mysqli_query($con, "SHOW TABLES LIKE '$t'");
        return ($r && mysqli_num_rows($r) > 0);
    }
}
if (!function_exists('col_exists')) {
    function col_exists(mysqli $con, string $table, string $col): bool {
        $t = mysqli_real_escape_string($con, $table);
        $c = mysqli_real_escape_string($con, $col);
        $r = mysqli_query($con, "SHOW COLUMNS FROM `$t` LIKE '$c'");
        return ($r && mysqli_num_rows($r) > 0);
    }
}

/* ============================================================
   Resolve user + role
   ============================================================ */
$userId   = (int)($u['id'] ?? 0);
$userName = (string)($u['name'] ?? 'Administrator');
$roleId   = (int)($u['role_id'] ?? 0);

// Force name from DB (authoritative)
if ($userId > 0 && $con instanceof mysqli) {
    if ($st = $con->prepare("SELECT name FROM jos_admin_users WHERE id = ? LIMIT 1")) {
        $st->bind_param('i', $userId);
        $st->execute();
        $res = $st->get_result();
        if ($row = $res->fetch_assoc()) {
            $userName = $row['name'];
        }
        $st->close();
    }
}

// Resolve role if missing
if ($roleId <= 0 && $userId > 0 && $con instanceof mysqli) {
    if (table_exists($con, 'jos_admin_users_roles') && table_exists($con, 'jos_admin_roles')) {
        $sql = "
          SELECT r.id AS role_id
          FROM jos_admin_users_roles ur
          JOIN jos_admin_roles r ON r.id = ur.role_id
          WHERE ur.user_id = ?
          ORDER BY r.id ASC
          LIMIT 1
        ";
        if ($st = $con->prepare($sql)) {
            $st->bind_param('i', $userId);
            $st->execute();
            $res = $st->get_result();
            if ($row = $res->fetch_assoc()) {
                $roleId = (int)$row['role_id'];
            }
            $st->close();
        }
    }
}

/* ============================================================
   Fetch menus (STRICT ACL)
   ============================================================ */
$menus = [];
if ($con instanceof mysqli && $roleId > 0) {

    // check ACL tables/cols
    $acl_ok = table_exists($con, 'jos_admin_rolemenus')
        && col_exists($con, 'jos_admin_rolemenus', 'menu_id')
        && col_exists($con, 'jos_admin_rolemenus', 'role_id')
        && col_exists($con, 'jos_admin_rolemenus', 'can_view');

    if ($acl_ok && table_exists($con, 'jos_admin_menus')) {

        $need_cols = ['id','menu_name','menu_link','icon','parent_id','orderby','status'];
        foreach ($need_cols as $c) {
            if (!col_exists($con, 'jos_admin_menus', $c)) {
                $acl_ok = false;
                break;
            }
        }

        if ($acl_ok) {
            $has_section = col_exists($con, 'jos_admin_menus', 'section');

            $sql = "
              SELECT 
                m.id,
                m.menu_name,
                m.menu_link,
                m.icon,
                m.parent_id,
                m.orderby,
                " . ($has_section ? "COALESCE(m.section,'Main')" : "'Main'") . " AS section
              FROM jos_admin_menus m
              JOIN jos_admin_rolemenus rm 
                    ON rm.menu_id = m.id 
                   AND rm.can_view = 1
              WHERE m.status = 1
                AND m.parent_id = 0
                AND rm.role_id = ?
              ORDER BY m.orderby ASC, m.menu_name ASC
            ";

            if ($st = $con->prepare($sql)) {
                $st->bind_param('i', $roleId);
                $st->execute();
                $res = $st->get_result();
                while ($row = $res->fetch_assoc()) {
                    $sec = $row['section'] ?: 'Main';
                    $menus[$sec][] = $row;
                }
                $st->close();
            }
        }
    }
}

$page_title  = 'ERP Dashboard';
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= htmlspecialchars($page_title) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- shared light UI -->
    <link rel="stylesheet" href="/assets/ui.css">
    <style>
        /* Layout shell for this project */
        body { margin:0; background:#f4f5f7; }

        .topbar {
            display:flex;
            align-items:center;
            justify-content:space-between;
            padding:12px 20px;
            background:#ffffff;
            border-bottom:1px solid #e5e7eb;
            position:sticky;
            top:0;
            z-index:100;
        }
        .topbar-left { display:flex; align-items:center; gap:10px; }
        .topbar img.logo-small { height:32px; }

        .layout {
            display:grid;
            grid-template-columns:230px 1fr;
            min-height:100vh;
        }
        .sidebar {
            background:#ffffff;
            border-right:1px solid #e5e7eb;
            padding:18px 14px;
            overflow:auto;
            transition:0.25s;
        }
        .sidebar .nav-title {
            font-size:11px;
            text-transform:uppercase;
            letter-spacing:.06em;
            color:#6b7280;
            margin:6px 4px 4px;
        }
        .sidebar a {
            display:block;
            padding:8px 10px;
            border-radius:10px;
            margin-bottom:4px;
            text-decoration:none;
            color:#111827;
            font-size:14px;
        }
        .sidebar a:hover { background:#f3f4f6; }
        .sidebar a.active { background:#2563eb; color:#ffffff; }

        .content { padding:22px; }

        /* Collapse behaviour */
        body.sidebar-collapsed .layout {
            grid-template-columns:64px 1fr;
        }
        body.sidebar-collapsed .sidebar .label {
            display:none;
        }
        body.sidebar-collapsed .sidebar {
            padding-left:8px;
            padding-right:8px;
        }

        @media (max-width: 768px) {
            .layout { grid-template-columns:1fr; }
            .sidebar {
                position:fixed;
                inset:56px 0 0 0;
                width:230px;
                max-width:80%;
                transform:translateX(-100%);
                box-shadow:14px 0 30px rgba(0,0,0,.18);
            }
            body.sidebar-open .sidebar { transform:translateX(0); }
        }
    </style>
</head>
<body>

<div class="topbar">
    <div class="topbar-left">
        <!-- use HTML entity so encoding is safe -->
        <button id="toggleSide" type="button" class="btn secondary">&#9776;</button>
        <!-- change path if your logo is elsewhere -->
        <img src="/assets/logo.png" alt="Logo" class="logo-small">
        <strong>ERP Console</strong>
    </div>
    <div>
        <span style="margin-right:10px;">Hello, <?= htmlspecialchars($userName) ?></span>
        <a href="/logout.php" class="btn danger">Logout</a>
    </div>
</div>

<div class="layout">
    <aside class="sidebar">
        <?php if (!empty($menus)): ?>
            <?php foreach ($menus as $section => $items): ?>
                <div class="nav-title"><?= htmlspecialchars($section) ?></div>
                <?php foreach ($items as $m): ?>
                    <?php
                        $href = $m['menu_link'];
                        if (strpos($href, 'http://') !== 0 && strpos($href, 'https://') !== 0) {
                            if ($href === '' || $href[0] !== '/') {
                                $href = '/' . ltrim($href, '/');
                            }
                        }
                        $isActive = ($href === $currentPath);
                    ?>
                    <a href="<?= htmlspecialchars($href) ?>" class="<?= $isActive ? 'active' : '' ?>">
                        <span class="label"><?= htmlspecialchars($m['menu_name']) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="nav-title">Menu</div>
            <span class="text-muted">No menus assigned for your role.</span>
        <?php endif; ?>
    </aside>

    <main class="content">
        <!-- ===== DASHBOARD CARDS - sample, you can change later ===== -->
        <div class="card" style="margin-bottom:18px;">
            <h2 style="margin-top:0; margin-bottom:6px;">
                Welcome, <?= htmlspecialchars($userName) ?>
            </h2>
            <p class="text-muted" style="margin:0;">
                This is your ERP dashboard. Use the left menu to open modules.
            </p>
        </div>

        <div class="card">
            <h3 style="margin-top:0;">Quick Links</h3>
            <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:10px;">
                <a href="#" class="btn primary">Production Summary</a>
                <a href="#" class="btn secondary">Pending Approvals</a>
                <a href="#" class="btn secondary">Reports</a>
            </div>
        </div>
    </main>
</div>

<script>
(function(){
    var btn = document.getElementById('toggleSide');
    if (!btn) return;
    btn.addEventListener('click', function () {
        if (window.innerWidth <= 768) {
            document.body.classList.toggle('sidebar-open');
        } else {
            document.body.classList.toggle('sidebar-collapsed');
        }
    });
})();
</script>

</body>
</html>
