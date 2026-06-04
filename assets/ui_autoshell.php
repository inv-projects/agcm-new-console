<?php
// ui_autoshell.php
// Master layout shell for ERP Console – AGCM (non-Joomla, Pacific-style)

// ---------------------------------------------------------
// Bootstrap
// ---------------------------------------------------------
require_once __DIR__ . '/includes/initialize.php';   // gives $con, session etc.

// ---------------------------------------------------------
// Page variables (can be overridden by child page)
// ---------------------------------------------------------
$pageTitle    = $pageTitle    ?? 'ERP Console – AGCM';
$systemTitle  = $systemTitle  ?? 'ERP Console';
$systemCode   = $systemCode   ?? 'AGCM';

$userName     = $userName     ?? 'Ho Admin';
$userLoginId  = $userLoginId  ?? 'invhoadmin';

$CONTENT      = $CONTENT      ?? '';

// ---------------------------------------------------------
// Current user id (adjust as per your auth)
// ---------------------------------------------------------
$currentUserId = 0;
if (!empty($_SESSION['admin_user_id'])) {
    $currentUserId = (int) $_SESSION['admin_user_id'];
}

// ---------------------------------------------------------
// ACL: collect allowed menu IDs for this user
// Tables assumed:
//  - jos_admin_users_roles(user_id, role_id)
//  - jos_admin_rolenmenus(role_id, menu_id, can_view)
// ---------------------------------------------------------
$allowedMenuIds = [];

if ($currentUserId > 0 && isset($con) && $con instanceof mysqli) {

    // 1) Roles for this user
    $roleIds = [];
    $sqlRoles = "SELECT role_id FROM jos_admin_users_roles WHERE user_id = ?";
    if ($stmt = mysqli_prepare($con, $sqlRoles)) {
        mysqli_stmt_bind_param($stmt, "i", $currentUserId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($res)) {
            $roleIds[] = (int) $r['role_id'];
        }
        mysqli_stmt_close($stmt);
    }

    // 2) Menu IDs for those roles (can_view = 1)
    if (!empty($roleIds)) {
        $placeholders = implode(',', array_fill(0, count($roleIds), '?'));
        $types        = str_repeat('i', count($roleIds));

        $sqlMenus = "
            SELECT DISTINCT menu_id
            FROM jos_admin_rolenmenus
            WHERE role_id IN ($placeholders)
              AND can_view = 1
        ";

        if ($stmt = mysqli_prepare($con, $sqlMenus)) {
            mysqli_stmt_bind_param($stmt, $types, ...$roleIds);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);
            while ($m = mysqli_fetch_assoc($res)) {
                $allowedMenuIds[] = (int) $m['menu_id'];
            }
            mysqli_stmt_close($stmt);
        }
    }
}

// If no ACL rows found, you can:
//  - show nothing (strict) OR
//  - fall back to "all menus" for super-admin style
// I’ll do: if no roles/ACL, show all menus.
$menuTree = [];

if (isset($con) && $con instanceof mysqli) {

    $sql = "SELECT id, menu_name, menu_link, parent_id, icon, orderby
            FROM jos_admin_menus
            WHERE status = 1 AND can_view = 1";

    if (!empty($allowedMenuIds)) {
        $placeholders = implode(',', array_fill(0, count($allowedMenuIds), '?'));
        $types        = str_repeat('i', count($allowedMenuIds));
        $sql         .= " AND id IN ($placeholders)
                          ORDER BY parent_id ASC, orderby ASC, id ASC";

        if ($stmt = mysqli_prepare($con, $sql)) {
            mysqli_stmt_bind_param($stmt, $types, ...$allowedMenuIds);
            mysqli_stmt_execute($stmt);
            $res = mysqli_stmt_get_result($stmt);

            $flat = [];
            while ($row = mysqli_fetch_assoc($res)) {
                $row['children'] = [];
                $flat[$row['id']] = $row;
            }
            mysqli_stmt_close($stmt);
        }
    } else {
        // no ACL -> all menus
        $sql      .= " ORDER BY parent_id ASC, orderby ASC, id ASC";
        $res       = mysqli_query($con, $sql);
        $flat      = [];
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $row['children'] = [];
                $flat[$row['id']] = $row;
            }
        }
    }

    // Build parent/child tree
    if (!empty($flat)) {
        foreach ($flat as $id => &$item) {
            $pid = (int) $item['parent_id'];
            if ($pid > 0 && isset($flat[$pid])) {
                $flat[$pid]['children'][] =& $item;
            } else {
                $menuTree[] =& $item; // top level
            }
        }
        unset($item);
    }
}

/**
 * Render dropdown for children (level 1 = .dropdown, >=2 = .dropdown-submenu)
 */
function render_menu_children(array $children, int $level = 1)
{
    if (empty($children)) {
        return;
    }

    $wrapClass = ($level === 1) ? 'dropdown' : 'dropdown-submenu';
    echo '<div class="' . $wrapClass . '">';

    foreach ($children as $child) {
        $hasKids = !empty($child['children']);
        $link    = $child['menu_link'] !== '' ? $child['menu_link'] : '#';

        echo '<div class="dropdown-item">';
        echo '<a href="' . htmlspecialchars($link) . '" class="dropdown-link">';
        echo '<span>' . htmlspecialchars($child['menu_name']) . '</span>';

        if ($hasKids) {
            echo '<span class="dropdown-arrow">▸</span>';
        }

        echo '</a>';

        if ($hasKids) {
            render_menu_children($child['children'], $level + 1);
        }

        echo '</div>';
    }

    echo '</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($pageTitle); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <style>
        :root {
            --bg-body: #f4f5f7;
            --bg-topbar: #1f2933;
            --bg-topbar-hover: #111827;
            --bg-dropdown: #ffffff;
            --bg-card: #ffffff;
            --border-subtle: #e1e4ea;
            --accent: #2563eb;
            --accent-soft: rgba(37, 99, 235, 0.08);
            --text-main: #111827;
            --text-muted: #6b7280;
            --text-on-dark: #f9fafb;
            --danger: #dc2626;
            --shadow-soft: 0 8px 20px rgba(15, 23, 42, 0.10);
            --radius-lg: 14px;
            --radius-md: 10px;
            --radius-pill: 999px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: var(--bg-body);
            color: var(--text-main);
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        ul {
            list-style: none;
        }

        /* ========== TOP BAR ========== */

        .topbar {
            position: sticky;
            top: 0;
            z-index: 1000;
            background: var(--bg-topbar);
            color: var(--text-on-dark);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.35);
        }

        .topbar-inner {
            max-width: 1440px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.4rem 1rem;
            gap: 1rem;
        }

        .topbar-logo {
            display: flex;
            align-items: center;
            gap: 0.6rem;
            padding-right: 0.8rem;
            border-right: 1px solid rgba(156, 163, 175, 0.4);
        }

        .topbar-logo-circle {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: linear-gradient(135deg, #4f46e5, #06b6d4);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            font-weight: 700;
        }

        .topbar-logo-text {
            display: flex;
            flex-direction: column;
        }

        .topbar-logo-text span:first-child {
            font-size: 0.9rem;
            font-weight: 600;
            letter-spacing: 0.02em;
        }

        .topbar-logo-text span:last-child {
            font-size: 0.7rem;
            color: rgba(209, 213, 219, 0.9);
        }

        .top-nav-wrap {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            min-width: 0;
        }

        .nav-main {
            display: flex;
            align-items: stretch;
            gap: 0.4rem;
        }

        .nav-item {
            position: relative;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.45rem 0.85rem;
            border-radius: var(--radius-pill);
            font-size: 0.82rem;
            font-weight: 500;
            color: #e5e7eb;
            white-space: nowrap;
            transition: background 0.16s ease, color 0.16s ease, transform 0.08s ease;
        }

        .nav-link:hover {
            background: rgba(15, 118, 110, 0.18);
            color: #f9fafb;
            transform: translateY(-1px);
        }

        .nav-link.active {
            background: var(--accent-soft);
            color: #e5e7eb;
            border: 1px solid rgba(37, 99, 235, 0.9);
        }

        .nav-link-icon {
            font-size: 1rem;
        }

        .nav-caret {
            font-size: 0.6rem;
            opacity: 0.7;
        }

        /* Dropdowns – 1st level */

        .dropdown {
            position: absolute;
            top: 100%;
            left: 0;
            margin-top: -1px; /* remove vertical gap */
            min-width: 220px;
            background: var(--bg-dropdown);
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-soft);
            padding: 0.4rem 0;
            display: none;
            z-index: 2000;
        }

        .nav-item:hover > .dropdown {
            display: block;
        }

        .dropdown:hover {
            display: block;
        }

        .dropdown-group-title {
            padding: 0.4rem 0.9rem;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--text-muted);
        }

        .dropdown-item {
            position: relative;
        }

        .dropdown-link {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.45rem 0.9rem;
            font-size: 0.8rem;
            color: var(--text-main);
            transition: background 0.14s ease;
        }

        .dropdown-link-label {
            display: flex;
            flex-direction: column;
        }

        .dropdown-link-label span:first-child {
            font-weight: 500;
        }

        .dropdown-link-label span:last-child {
            font-size: 0.72rem;
            color: var(--text-muted);
        }

        .dropdown-arrow {
            font-size: 0.65rem;
            color: var(--text-muted);
            margin-left: 0.5rem;
        }

        /* Submenu (2nd level) */

        .dropdown-submenu {
            position: absolute;
            top: -4px;          /* overlap vertically */
            left: 100%;
            margin-left: -1px;  /* remove horizontal gap */
            min-width: 220px;
            background: var(--bg-dropdown);
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-soft);
            padding: 0.35rem 0;
            display: none;
            z-index: 2100;
        }

        .dropdown-item:hover > .dropdown-submenu {
            display: block;
        }

        .dropdown-submenu:hover {
            display: block;
        }

        .dropdown-submenu .dropdown-link {
            padding: 0.4rem 0.85rem;
        }

        /* ========== RIGHT PROFILE ========== */

        .top-right {
            display: flex;
            align-items: center;
            gap: 0.7rem;
        }

        .profile-wrap {
            position: relative;
        }

        .profile-pill {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.25rem 0.7rem;
            border-radius: var(--radius-pill);
            background: rgba(17, 24, 39, 0.85);
            cursor: pointer;
        }

        .profile-avatar {
            width: 26px;
            height: 26px;
            border-radius: 50%;
            background: #10b981;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .profile-info {
            display: flex;
            flex-direction: column;
        }

        .profile-info span:first-child {
            font-size: 0.78rem;
            font-weight: 500;
        }

        .profile-info span:last-child {
            font-size: 0.68rem;
            color: #9ca3af;
        }

        .profile-caret {
            font-size: 0.65rem;
            color: #9ca3af;
        }

        .profile-menu {
            position: absolute;
            right: 0;
            top: 120%;
            min-width: 190px;
            background: var(--bg-dropdown);
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-soft);
            padding: 0.35rem 0;
            display: none;
            z-index: 2300;
        }

        .profile-wrap:hover .profile-menu {
            display: block;
        }

        .profile-menu a {
            display: block;
            padding: 0.45rem 0.8rem;
            font-size: 0.8rem;
            color: var(--text-main);
        }

        .profile-menu a:hover {
            background: #f3f4ff;
        }

        .profile-menu .danger {
            color: var(--danger);
        }

        /* ========== MAIN LAYOUT (dashboard styles) ========== */

        .main-wrap {
            max-width: 1440px;
            margin: 0 auto;
            padding: 0.9rem 1rem 2rem;
        }

        .breadcrumbs {
            font-size: 0.78rem;
            color: var(--text-muted);
            margin-bottom: 0.5rem;
        }

        .breadcrumbs span + span::before {
            content: "›";
            margin: 0 0.3rem;
            color: #9ca3af;
        }

        .page-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0.9rem;
            gap: 0.8rem;
        }

        .page-title-block {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
        }

        .page-title {
            font-size: 1.1rem;
            font-weight: 600;
        }

        .page-subtitle {
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        .page-actions {
            display: flex;
            align-items: center;
            gap: 0.45rem;
        }

        .btn {
            border-radius: var(--radius-pill);
            border: 1px solid transparent;
            padding: 0.4rem 0.9rem;
            font-size: 0.78rem;
            font-weight: 500;
            cursor: pointer;
            background: transparent;
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }

        .btn.primary {
            background: var(--accent);
            color: white;
        }

        .btn.secondary {
            background: white;
            border-color: var(--border-subtle);
            color: var(--text-main);
        }

        .btn-icon {
            font-size: 0.9rem;
        }

        .grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.9rem;
            margin-bottom: 1rem;
        }

        @media (max-width: 1100px) {
            .grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .grid {
                grid-template-columns: 1fr;
            }
        }

        .card {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-subtle);
            padding: 0.8rem 0.9rem;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }

        .kpi-card {
            display: flex;
            flex-direction: column;
            gap: 0.2rem;
        }

        .kpi-label {
            font-size: 0.78rem;
            color: var(--text-muted);
        }

        .kpi-value {
            font-size: 1.2rem;
            font-weight: 600;
        }

        .kpi-badge {
            margin-top: 0.15rem;
            font-size: 0.72rem;
            display: inline-flex;
            align-items: center;
            gap: 0.2rem;
            padding: 0.14rem 0.45rem;
            border-radius: var(--radius-pill);
            background: #ecfdf3;
            color: #15803d;
        }

        .layout-columns {
            display: grid;
            grid-template-columns: 2.1fr 1.3fr;
            gap: 0.9rem;
        }

        @media (max-width: 1000px) {
            .layout-columns {
                grid-template-columns: 1fr;
            }
        }

        .table-wrap {
            background: var(--bg-card);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-subtle);
            padding: 0.7rem 0.9rem 0.9rem;
        }

        .table-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 0.5rem;
        }

        .table-header-title {
            font-size: 0.9rem;
            font-weight: 600;
        }

        .table-header-subtitle {
            font-size: 0.76rem;
            color: var(--text-muted);
        }

        .table-filter {
            font-size: 0.75rem;
            color: var(--text-muted);
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0.4rem;
            font-size: 0.78rem;
        }

        thead {
            background: #f9fafb;
        }

        th, td {
            padding: 0.45rem 0.25rem;
            text-align: left;
        }

        th {
            font-weight: 600;
            color: #4b5563;
            border-bottom: 1px solid var(--border-subtle);
            font-size: 0.75rem;
        }

        tbody tr:nth-child(even) {
            background: #f9fafb;
        }

        tbody tr:hover {
            background: #eef2ff;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            padding: 0.12rem 0.46rem;
            border-radius: var(--radius-pill);
            font-size: 0.7rem;
            font-weight: 500;
        }

        .badge.success {
            background: #ecfdf3;
            color: #15803d;
        }

        .badge.warn {
            background: #fffbeb;
            color: #b45309;
        }

        .badge.muted {
            background: #f3f4f6;
            color: #4b5563;
        }

        .side-card-title {
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 0.3rem;
        }

        .side-card-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.3rem 0;
            border-bottom: 1px dashed #e5e7eb;
            font-size: 0.78rem;
        }

        .side-card-item:last-child {
            border-bottom: none;
        }

        .side-card-label {
            color: var(--text-muted);
        }

        .side-card-value {
            font-weight: 500;
        }

        /* RESPONSIVE NAV TOGGLE */

        .nav-toggle {
            display: none;
            font-size: 1.4rem;
            cursor: pointer;
        }

        @media (max-width: 960px) {
            .topbar-inner {
                flex-wrap: wrap;
            }

            .topbar-logo {
                border-right: none;
            }

            .nav-main {
                position: absolute;
                top: 100%;
                left: 0;
                right: 0;
                background: var(--bg-topbar);
                flex-direction: column;
                padding: 0.35rem 0.5rem 0.6rem;
                border-bottom: 1px solid rgba(31, 41, 55, 0.9);
                display: none;
            }

            .nav-item {
                width: 100%;
            }

            .nav-link {
                width: 100%;
                border-radius: 8px;
                padding: 0.5rem 0.7rem;
            }

            .dropdown {
                position: static;
                box-shadow: none;
                background: #020617;
                margin-top: 0.25rem;
                border-radius: 8px;
                padding: 0.2rem 0;
            }

            .dropdown-link {
                color: #e5e7eb;
            }

            .dropdown-link-label span:last-child {
                color: #9ca3af;
            }

            .dropdown-submenu {
                position: static;
                margin-left: 0;
                box-shadow: none;
                background: #020617;
            }

            .nav-toggle {
                display: block;
                color: #e5e7eb;
            }

            .profile-wrap {
                margin-left: auto;
            }

            .nav-item:hover > .dropdown,
            .dropdown-item:hover > .dropdown-submenu {
                display: none;
            }

            .nav-item.open > .dropdown,
            .dropdown-item.open > .dropdown-submenu {
                display: block;
            }
        }

        /* Extra hover styling */

        .dropdown-link:hover {
            background: #0A4A7A;
            color: #ffffff;
        }

        .dropdown-submenu .dropdown-link:hover {
            background: #083554;
            color: #ffffff;
        }

        .dropdown-link {
            transition: background 0.15s ease-in-out;
        }
    </style>
</head>
<body>

<header class="topbar">
    <div class="topbar-inner">
        <!-- Logo / System name -->
        <div class="topbar-logo">
            <div class="topbar-logo-circle">EC</div>
            <div class="topbar-logo-text">
                <span><?php echo htmlspecialchars($systemTitle); ?></span>
                <span><?php echo htmlspecialchars($systemCode); ?></span>
            </div>
        </div>

        <div class="top-nav-wrap">
            <!-- Mobile hamburger -->
            <div class="nav-toggle" id="navToggle">☰</div>

            <!-- MAIN NAV -->
            <nav>
                <ul class="nav-main" id="navMain">
                    <?php if (!empty($menuTree)): ?>
                        <?php foreach ($menuTree as $root): ?>
                            <?php
                                $hasChildren = !empty($root['children']);
                                $link        = $root['menu_link'] !== '' ? $root['menu_link'] : '#';

                                // very simple icon mapping – later you can use $root['icon']
                                $iconEmoji = '📁';
                                $mn        = strtolower($root['menu_name']);
                                if (strpos($mn, 'home') !== false || strpos($mn, 'dashboard') !== false) {
                                    $iconEmoji = '🏠';
                                } elseif (strpos($mn, 'master') !== false) {
                                    $iconEmoji = '🧩';
                                } elseif (strpos($mn, 'operation') !== false || strpos($mn, 'production') !== false) {
                                    $iconEmoji = '⚙️';
                                } elseif (strpos($mn, 'account') !== false) {
                                    $iconEmoji = '📘';
                                } elseif (strpos($mn, 'report') !== false) {
                                    $iconEmoji = '📑';
                                }
                            ?>
                            <li class="nav-item">
                                <a href="<?php echo htmlspecialchars($link); ?>" class="nav-link">
                                    <span class="nav-link-icon"><?php echo $iconEmoji; ?></span>
                                    <span><?php echo htmlspecialchars($root['menu_name']); ?></span>
                                    <?php if ($hasChildren): ?>
                                        <span class="nav-caret">▾</span>
                                    <?php endif; ?>
                                </a>

                                <?php
                                if ($hasChildren) {
                                    render_menu_children($root['children'], 1);
                                }
                                ?>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </nav>

            <!-- RIGHT: PROFILE -->
            <div class="top-right">
                <div class="profile-wrap">
                    <div class="profile-pill">
                        <div class="profile-avatar">
                            <?php
                            $a = strtoupper(substr($userName, 0, 1));
                            $b = strtoupper(substr($userLoginId, 0, 1));
                            echo htmlspecialchars($a . $b);
                            ?>
                        </div>
                        <div class="profile-info">
                            <span><?php echo htmlspecialchars($userName); ?></span>
                            <span><?php echo htmlspecialchars($userLoginId); ?></span>
                        </div>
                        <span class="profile-caret">▾</span>
                    </div>
                    <div class="profile-menu">
                        <a href="#">My Profile</a>
                        <a href="#">Settings</a>
                        <a href="logout.php" class="danger">Logout</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<main class="main-wrap">
    <?php echo $CONTENT; ?>
</main>

<script>
    (function () {
        var navToggle = document.getElementById('navToggle');
        var navMain   = document.getElementById('navMain');

        if (navToggle && navMain) {
            navToggle.addEventListener('click', function () {
                var isOpen = navMain.style.display === 'flex' || navMain.style.display === 'block';
                navMain.style.display = isOpen ? 'none' : 'flex';
            });
        }

        function setupMobileMenus() {
            var isMobile      = window.innerWidth <= 960;
            var navItems      = document.querySelectorAll('.nav-item');
            var dropdownItems = document.querySelectorAll('.dropdown-item');

            navItems.forEach(function (item) {
                item.classList.remove('open');
            });
            dropdownItems.forEach(function (item) {
                item.classList.remove('open');
            });

            if (isMobile) {
                navItems.forEach(function (item) {
                    var link     = item.querySelector('.nav-link');
                    var dropdown = item.querySelector('.dropdown');
                    if (link && dropdown) {
                        link.onclick = function (e) {
                            e.preventDefault();
                            item.classList.toggle('open');
                        };
                    }
                });

                dropdownItems.forEach(function (item) {
                    var link    = item.querySelector('.dropdown-link');
                    var submenu = item.querySelector('.dropdown-submenu');
                    if (link && submenu) {
                        link.onclick = function (e) {
                            e.preventDefault();
                            e.stopPropagation();
                            item.classList.toggle('open');
                        };
                    }
                });
            } else {
                navItems.forEach(function (item) {
                    var link = item.querySelector('.nav-link');
                    if (link) link.onclick = null;
                });
                dropdownItems.forEach(function (item) {
                    var link = item.querySelector('.dropdown-link');
                    if (link) link.onclick = null;
                });
            }
        }

        window.addEventListener('resize', setupMobileMenus);
        setupMobileMenus();
    })();
</script>

</body>
</html>
