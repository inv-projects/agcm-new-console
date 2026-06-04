<?php
// ui_autoshell.php – Master layout shell for ERP Console – AGCM
// ✅ UPDATED: Menu rendering now strictly follows ACL (can_view) AND
//            shows parent menus if any child/grandchild is allowed.

require_once __DIR__ . '/initialize.php';

if (!function_exists('is_logged_in') || !is_logged_in()) {
    header('Location: login.php');
    exit;
}

// current user helper (adjust according to your project)
if (function_exists('current_user')) {
    $user = current_user();
} else {
    $user = [
        'id'        => (int)($_SESSION['admin_user_id'] ?? 0),
        'role_id'   => (int)($_SESSION['admin_role_id'] ?? 0),
        'name'      => $_SESSION['admin_name']  ?? 'User',
        'login_id'  => $_SESSION['admin_login'] ?? '',
        'email'     => $_SESSION['admin_email'] ?? '',
    ];
}

$userName    = $user['name'] ?? 'User';
$userLoginId = $user['login_id'] ?? ($user['email'] ?? '');

// page variables from child page
$pageTitle   = $pageTitle   ?? 'ERP Console – AGCM';
$systemTitle = $systemTitle ?? 'ERP Console';
$systemCode  = $systemCode  ?? 'AGCM';
$CONTENT     = $CONTENT     ?? '';

// ---------------------------------------------------------
// FLASH MESSAGE (success)
// ---------------------------------------------------------
$flash_ok = $_SESSION['flash_ok'] ?? '';
if ($flash_ok !== '') {
    unset($_SESSION['flash_ok']);
}

// ---------------------------------------------------------
// MENU + ACL
// ---------------------------------------------------------
$con->set_charset('utf8mb4');

$currentUserId = (int)($user['id'] ?? ($_SESSION['admin_user_id'] ?? 0));
$currentRoleId = (int)($user['role_id'] ?? 0);

/**
 * Fetch all role_ids for current user (primary + extra roles).
 */
function erp_get_user_role_ids(mysqli $con, int $userId, int $primaryRoleId = 0): array {
    $roleIds = [];
    if ($primaryRoleId > 0) $roleIds[] = $primaryRoleId;

    if ($userId > 0) {
        // extra roles from jos_admin_users_roles
        if ($stmt = $con->prepare("SELECT role_id FROM jos_admin_users_roles WHERE user_id = ?")) {
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $res = $stmt->get_result();
            while ($r = $res->fetch_assoc()) {
                $rid = (int)$r['role_id'];
                if ($rid > 0 && !in_array($rid, $roleIds, true)) {
                    $roleIds[] = $rid;
                }
            }
            $stmt->close();
        }
    }

    return $roleIds;
}

/**
 * Build allowed menu ids for can_view across ALL roles of the user.
 * Uses jos_admin_rolemenus (your fixed table).
 */
function erp_get_allowed_menu_ids(mysqli $con, array $roleIds): array {
    $allowed = [];
    if (empty($roleIds)) return $allowed;

    // Prepared IN (...) safely
    $place = implode(',', array_fill(0, count($roleIds), '?'));
    $types = str_repeat('i', count($roleIds));

    $sql = "SELECT DISTINCT menu_id FROM jos_admin_rolemenus WHERE can_view = 1 AND role_id IN ($place)";
    if ($stmt = $con->prepare($sql)) {
        // bind dynamically
        $bind = [];
        $bind[] = $types;
        foreach ($roleIds as $rid) $bind[] = (int)$rid;

        // PHP 5.6+ style for call_user_func_array
        $tmp = [];
        foreach ($bind as $k => $v) $tmp[$k] = &$bind[$k];
        call_user_func_array([$stmt, 'bind_param'], $tmp);

        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $allowed[(int)$row['menu_id']] = true;
        }
        $stmt->close();
    }
    return $allowed;
}

/**
 * Expand allowed ids to include ancestors (so parent menus appear
 * when a child is permitted).
 */
function erp_expand_allowed_with_parents(array $allowedIds, array $menuById): array {
    if (empty($allowedIds)) return $allowedIds;

    foreach (array_keys($allowedIds) as $mid) {
        $cur = $mid;
        $guard = 0;
        while (isset($menuById[$cur]) && $guard < 50) {
            $pid = (int)($menuById[$cur]['parent_id'] ?? 0);
            if ($pid <= 0) break;
            if (!isset($allowedIds[$pid])) $allowedIds[$pid] = true;
            $cur = $pid;
            $guard++;
        }
    }
    return $allowedIds;
}

/**
 * Active detection: marks parent as active if any descendant matches current script.
 */
function erp_menu_is_active_deep(int $menuId, string $currentScript, array $menuById, array $childrenByParent): bool {
    if (!isset($menuById[$menuId])) return false;

    $link = trim($menuById[$menuId]['menu_link'] ?? '');
    if ($link !== '') {
        $linkScript = '/' . ltrim(basename($link), '/');
        if ($linkScript === $currentScript) return true;
    }

    $kids = $childrenByParent[$menuId] ?? [];
    foreach ($kids as $k) {
        $cid = (int)$k['id'];
        if (erp_menu_is_active_deep($cid, $currentScript, $menuById, $childrenByParent)) return true;
    }

    return false;
}

// detect active menu by current script
$currentPath   = $_SERVER['SCRIPT_NAME'] ?? '';
$currentScript = '/' . ltrim(basename($currentPath), '/');

// 1) Load ALL visible menu rows (show_in_menu=1 + status=1)
$menuById          = [];
$childrenByParent  = [];
$topParents        = [];

$sqlMenus = "
    SELECT id, menu_name, menu_link, icon, remarks, parent_id, orderby, status, show_in_menu
    FROM jos_admin_menus
    WHERE status = 1
      AND show_in_menu = 1
    ORDER BY parent_id ASC, orderby ASC, menu_name ASC
";
$res = $con->query($sqlMenus);
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $id = (int)$row['id'];
        $pid = (int)$row['parent_id'];
        $menuById[$id] = $row;
        if ($pid === 0) {
            $topParents[$id] = $row;
        } else {
            $childrenByParent[$pid][] = $row;
        }
    }
    $res->free();
}

// 2) ACL: allowed menu ids only for current user
$roleIds        = erp_get_user_role_ids($con, $currentUserId, $currentRoleId);
$allowedMenuIds = erp_get_allowed_menu_ids($con, $roleIds);

// 3) Expand allowed set with parent chain, so dropdown parents appear
$allowedMenuIds = erp_expand_allowed_with_parents($allowedMenuIds, $menuById);

// 4) Helper to test if menu id is visible for this user
function erp_can_show_menu(int $menuId, array $allowedMenuIds): bool {
    return !empty($allowedMenuIds) && !empty($allowedMenuIds[$menuId]);
}

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="stylesheet" href="/includes/ui.css">
</head>
<body>

<div id="global-preloader" class="page-preloader">
    <div class="page-preloader-spinner"></div>
</div>

<!-- ===== TOP BAR ===== -->
<header class="topbar">
    <div class="topbar-inner">
        <!-- Logo / System name -->
        <div class="topbar-logo">
            <div class="topbar-logo-circle">
                <?= htmlspecialchars(substr($systemCode, 0, 2), ENT_QUOTES, 'UTF-8'); ?>
            </div>
            <div class="topbar-logo-text">
                <span><?= htmlspecialchars($systemTitle, ENT_QUOTES, 'UTF-8'); ?></span>
                <span><?= htmlspecialchars($systemCode, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        </div>

        <div class="top-nav-wrap">
            <!-- Mobile hamburger -->
            <div class="nav-toggle" id="navToggle">☰</div>

            <!-- MAIN NAV -->
            <nav>
                <ul class="nav-main" id="navMain">

                    <?php foreach ($topParents as $pid => $p): ?>
                        <?php
                            // ✅ ACL: parent must be allowed OR allowed due to a child (already expanded)
                            if (!erp_can_show_menu((int)$pid, $allowedMenuIds)) continue;

                            // children visible for this user
                            $allChildren = $childrenByParent[$pid] ?? [];
                            $children = [];
                            foreach ($allChildren as $c) {
                                $cid = (int)$c['id'];
                                if (erp_can_show_menu($cid, $allowedMenuIds)) $children[] = $c;
                            }
                            $hasChild = !empty($children);

                            $isActive = erp_menu_is_active_deep((int)$pid, $currentScript, $menuById, $childrenByParent);
                        ?>
                        <li class="nav-item">
                            <a href="<?= htmlspecialchars($p['menu_link'] ?: '#', ENT_QUOTES, 'UTF-8'); ?>"
                               class="nav-link js-loader<?= $isActive ? ' active' : ''; ?>">
                                <span class="nav-link-icon">📂</span>
                                <span><?= htmlspecialchars($p['menu_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($hasChild): ?>
                                    <span class="nav-caret">▾</span>
                                <?php endif; ?>
                            </a>

                            <?php if ($hasChild): ?>
                                <div class="dropdown">
                                    <?php foreach ($children as $c): ?>
                                        <?php
                                            $cid = (int)$c['id'];

                                            // grandchildren visible for this user
                                            $allGrand = $childrenByParent[$cid] ?? [];
                                            $grandChildren = [];
                                            foreach ($allGrand as $gc) {
                                                $gcid = (int)$gc['id'];
                                                if (erp_can_show_menu($gcid, $allowedMenuIds)) $grandChildren[] = $gc;
                                            }
                                            $hasGrand = !empty($grandChildren);
                                        ?>
                                        <div class="dropdown-item<?= $hasGrand ? ' has-submenu' : '' ?>">
                                            <a class="dropdown-link js-loader"
                                               href="<?= htmlspecialchars($c['menu_link'] ?: '#', ENT_QUOTES, 'UTF-8'); ?>">

                                                <div class="dropdown-link-label">
                                                    <span class="lvl2-title">
                                                        <?= htmlspecialchars($c['menu_name'], ENT_QUOTES, 'UTF-8'); ?>
                                                    </span>

                                                    <?php if (!empty($c['remarks'])): ?>
                                                        <span class="lvl2-remark">
                                                            <?= htmlspecialchars($c['remarks'], ENT_QUOTES, 'UTF-8'); ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>

                                                <?php if ($hasGrand): ?>
                                                    <span class="dropdown-arrow">›</span>
                                                <?php endif; ?>
                                            </a>

                                            <?php if ($hasGrand): ?>
                                                <div class="dropdown-submenu">
                                                    <?php foreach ($grandChildren as $gc): ?>
                                                        <a class="dropdown-link js-loader"
                                                           href="<?= htmlspecialchars($gc['menu_link'] ?: '#', ENT_QUOTES, 'UTF-8'); ?>">
                                                            <div class="dropdown-link-label">
                                                                <span><?= htmlspecialchars($gc['menu_name'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                                <?php if (!empty($gc['remarks'])): ?>
                                                                    <span><?= htmlspecialchars($gc['remarks'], ENT_QUOTES, 'UTF-8'); ?></span>
                                                                <?php endif; ?>
                                                            </div>
                                                        </a>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>

                </ul>
            </nav>

            <!-- RIGHT PROFILE -->
            <div class="top-right">
                <div class="profile-wrap">
                    <div class="profile-pill">
                        <div class="profile-avatar">
                            <?= htmlspecialchars(substr($userName, 0, 1), ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                        <div class="profile-info">
                            <span><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span><?= htmlspecialchars($userLoginId, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <span class="profile-caret">▾</span>
                    </div>
                    <div class="profile-menu">
                        <a href="profile.php" class="js-loader">My Profile</a>
                        <a href="password.php" class="js-loader">Change Password</a>
                        <a href="../logout.php" class="danger js-loader">Sign out</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<!-- ===== MAIN CONTENT WRAP ===== -->
<main class="main-wrap">
    <?php if ($flash_ok): ?>
        <div class="flash flash-ok">
            <?= htmlspecialchars($flash_ok, ENT_QUOTES, 'UTF-8'); ?>
        </div>
    <?php endif; ?>

    <?= $CONTENT ?>
</main>

<script>
// Global preloader (unchanged)
(function () {
    const loader = document.getElementById('global-preloader');
    if (!loader) return;

    function showLoader() { loader.classList.add('active'); }
    function hideLoader() { loader.classList.remove('active'); }

    document.addEventListener('click', function (e) {
        const link = e.target.closest('a.js-loader') || e.target.closest('button.js-loader');
        if (link && link.getAttribute('href') !== '#') {
            showLoader();
        }
    });

    document.addEventListener('submit', function (e) {
        if (e.target.classList.contains('js-loader-form')) {
            showLoader();
        }
    });

    window.addEventListener('pageshow', function () {
        hideLoader();
    });
})();

// Mobile nav + mobile dropdown behaviour (from HTML template)
(function () {
    const navToggle = document.getElementById('navToggle');
    const navMain   = document.getElementById('navMain');

    if (!navToggle || !navMain) return;

    navToggle.addEventListener('click', function () {
        const isOpen = navMain.style.display === 'flex' || navMain.style.display === 'block';
        navMain.style.display = isOpen ? 'none' : 'flex';
    });

    function setupMobileMenus() {
        const isMobile      = window.innerWidth <= 960;
        const navItems      = document.querySelectorAll('.nav-item');
        const dropdownItems = document.querySelectorAll('.dropdown-item');

        // reset classes
        navItems.forEach(function (item) { item.classList.remove('open'); });
        dropdownItems.forEach(function (item) { item.classList.remove('open'); });

        if (isMobile) {
            // Top-level items with dropdown
            navItems.forEach(function (item) {
                const link     = item.querySelector('.nav-link');
                const dropdown = item.querySelector('.dropdown');
                if (link && dropdown) {
                    link.onclick = function (e) {
                        e.preventDefault();
                        item.classList.toggle('open');
                    };
                }
            });

            // Level-2 items with submenu
            dropdownItems.forEach(function (item) {
                const link    = item.querySelector('.dropdown-link');
                const submenu = item.querySelector('.dropdown-submenu');
                if (link && submenu) {
                    link.onclick = function (e) {
                        e.preventDefault();
                        e.stopPropagation();
                        item.classList.toggle('open');
                    };
                }
            });
        } else {
            // remove mobile click handlers in desktop
            navItems.forEach(function (item) {
                const link = item.querySelector('.nav-link');
                if (link) link.onclick = null;
            });
            dropdownItems.forEach(function (item) {
                const link = item.querySelector('.dropdown-link');
                if (link) link.onclick = null;
            });

            // ensure nav is visible in desktop
            navMain.style.display = '';
        }
    }

    window.addEventListener('resize', setupMobileMenus);
    setupMobileMenus();
})();
</script>

</body>
</html>
