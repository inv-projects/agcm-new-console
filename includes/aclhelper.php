<?php
// ... your existing initialize.php code ...

/**
 * Resolve menu title, remarks and ACL for current ERP page.
 *
 * Returns array:
 * [
 *   'title'      => string,
 *   'remark'     => string,
 *   'can_view'   => bool,
 *   'can_add'    => bool,
 *   'can_edit'   => bool,
 *   'can_delete' => bool,
 * ]
 */
function erp_get_menu_meta_and_acl(mysqli $con): array
{
    // ---------- 1) Build current menu_link variants ----------
    $path    = $_SERVER['PHP_SELF'] ?? '';
    $dirName = dirname($path);          // e.g. /masters
    $folder  = basename($dirName);      // masters
    $file    = basename($path);         // state.php

    $link1 = '/' . $folder . '/' . $file; // /masters/state.php
    $link2 = ltrim($link1, '/');          // masters/state.php

    $menuMetaTitle  = 'ERP Master'; // generic fallback
    $menuMetaRemark = '';

    $currentMenuId  = 0;

    // ---------- 2) Find menu row (title + remark + id) ----------
    $stmtMeta = $con->prepare("
        SELECT id, menu_name, remarks
        FROM jos_admin_menus
        WHERE menu_link = ? OR menu_link = ?
        LIMIT 1
    ");
    if ($stmtMeta) {
        $stmtMeta->bind_param('ss', $link1, $link2);
        $stmtMeta->execute();
        $row = $stmtMeta->get_result()->fetch_assoc();
        $stmtMeta->close();

        if ($row) {
            $currentMenuId = (int)$row['id'];
            if (!empty($row['menu_name'])) {
                $menuMetaTitle = $row['menu_name'];
            }
            if (!empty($row['remarks'])) {
                $menuMetaRemark = $row['remarks'];
            }
        }
    }

    // ---------- 3) Current user + roles ----------
    $userObj       = current_user() ?? [];
    $currentUserId = isset($userObj['id']) ? (int)$userObj['id'] : 0;

    $roleIds = [];

    // primary role from jos_admin_users
    if (!empty($userObj['role_id'])) {
        $roleIds[] = (int)$userObj['role_id'];
    }

    // extra roles from jos_admin_users_roles (user_id)
    if ($currentUserId > 0) {
        $stmtR = $con->prepare("
            SELECT role_id
            FROM jos_admin_users_roles
            WHERE user_id = ?
        ");
        if ($stmtR) {
            $stmtR->bind_param('i', $currentUserId);
            $stmtR->execute();
            $resR = $stmtR->get_result();
            while ($r = $resR->fetch_assoc()) {
                $rid = (int)$r['role_id'];
                if ($rid > 0 && !in_array($rid, $roleIds, true)) {
                    $roleIds[] = $rid;
                }
            }
            $stmtR->close();
        }
    }

    // Default ACL = all false
    $canView   = false;
    $canAdd    = false;
    $canEdit   = false;
    $canDelete = false;

    // ---------- 4) Merge ACL from jos_admin_rolemenus ----------
    if ($currentMenuId > 0 && !empty($roleIds)) {
        $stmtA = $con->prepare("
            SELECT role_id, can_view, can_add, can_edit, can_delete
            FROM jos_admin_rolemenus
            WHERE menu_id = ?
        ");
        if ($stmtA) {
            $stmtA->bind_param('i', $currentMenuId);
            $stmtA->execute();
            $resA = $stmtA->get_result();

            while ($rowA = $resA->fetch_assoc()) {
                $rid = (int)$rowA['role_id'];
                if (!in_array($rid, $roleIds, true)) {
                    continue;
                }
                if (!empty($rowA['can_view']))   $canView   = true;
                if (!empty($rowA['can_add']))    $canAdd    = true;
                if (!empty($rowA['can_edit']))   $canEdit   = true;
                if (!empty($rowA['can_delete'])) $canDelete = true;
            }
            $stmtA->close();
        }
    }

    return [
        'title'      => $menuMetaTitle,
        'remark'     => $menuMetaRemark,
        'can_view'   => $canView,
        'can_add'    => $canAdd,
        'can_edit'   => $canEdit,
        'can_delete' => $canDelete,
    ];
}
