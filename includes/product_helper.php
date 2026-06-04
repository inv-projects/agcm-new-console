<?php
/* ============================================================
 * includes/product_helper.php
 * Centralized product-related helpers
 * ============================================================ */

function product_columns(mysqli $con, string $table): array {
    return [
        'id'   => col_exists($con,$table,'id') ? 'id'
               : (col_exists($con,$table,'product_id') ? 'product_id' : ''),
        'name' => col_exists($con,$table,'name') ? 'name'
               : (col_exists($con,$table,'product_name') ? 'product_name' : ''),
        'code' => col_exists($con,$table,'product_code') ? 'product_code' : ''
    ];
}

/* ------------------------------------------------------------
 * Product search
 * ----------------------------------------------------------*/
function product_search(
    mysqli $con,
    string $TABLE_PRODUCTS,
    string $query,
    int $limit = 20
): array {
    $cols = product_columns($con, $TABLE_PRODUCTS);
    if ($cols['id']==='' || $cols['name']==='') return [];

    $like = "%".$query."%";
    $where = "`{$cols['name']}` LIKE ?";
    $types = "s";
    $params = [$like];

    if ($cols['code'] !== '') {
        $where = "(`{$cols['name']}` LIKE ? OR `{$cols['code']}` LIKE ?)";
        $types = "ss";
        $params[] = $like;
    }

    $sql = "SELECT
              `{$cols['id']}`   AS id,
              `{$cols['name']}` AS name,
              ".($cols['code'] ? "`{$cols['code']}` AS code" : "'' AS code")."
            FROM `$TABLE_PRODUCTS`
            WHERE $where
            ORDER BY `{$cols['name']}`
            LIMIT $limit";

    $st = $con->prepare($sql);
    $st->bind_param($types, ...$params);
    $st->execute();
    $rs = $st->get_result();

    $out = [];
    while ($r = $rs->fetch_assoc()) {
        $label = trim($r['name'] . ($r['code'] ? " ({$r['code']})" : ''));
        $out[] = [
            'id'    => (int)$r['id'],
            'name'  => $r['name'],
            'code'  => $r['code'],
            'label' => $label
        ];
    }
    $st->close();

    return $out;
}

/* ------------------------------------------------------------
 * Product details + unit names
 * ----------------------------------------------------------*/
function product_details(
    mysqli $con,
    string $TABLE_PRODUCTS,
    string $TABLE_MUNIT,
    int $pid
): ?array {
    if ($pid <= 0) return null;

    $cols = product_columns($con, $TABLE_PRODUCTS);
    if ($cols['id']==='') return null;

    $fields = [
        'unit','secondaryunit','thirdunit',
        'unitconversion','secondconversion',
        'sec_width','sec_height',
        'third_width','third_height'
    ];

    $select = "`{$cols['id']}` AS id";
    foreach ($fields as $f) {
        $select .= col_exists($con,$TABLE_PRODUCTS,$f)
            ? ", `$f`"
            : ", '' AS `$f`";
    }

    $sql = "SELECT $select FROM `$TABLE_PRODUCTS`
            WHERE `{$cols['id']}`=? LIMIT 1";

    $st = $con->prepare($sql);
    $st->bind_param("i",$pid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$row) return null;

    $uMap = unit_map($con, $TABLE_MUNIT);
    $row['_unit_name']      = $uMap[(string)$row['unit']] ?? '';
    $row['_secondary_name'] = $uMap[(string)$row['secondaryunit']] ?? '';
    $row['_third_name']     = $uMap[(string)$row['thirdunit']] ?? '';

    return $row;
}

/* ------------------------------------------------------------
 * Conversion calculation
 * ----------------------------------------------------------*/
function product_conversion(
    mysqli $con,
    string $TABLE_PRODUCTS,
    string $TABLE_MUNIT,
    int $pid,
    float $qty
): ?array {
    if ($pid<=0 || $qty<=0) return null;

    $cols = product_columns($con, $TABLE_PRODUCTS);
    if ($cols['id']==='') return null;

    $need = [
        'secondaryunit','thirdunit',
        'unitconversion','secondconversion',
        'sec_width','sec_height',
        'third_width','third_height'
    ];

    $sel = "`{$cols['id']}` AS id";
    foreach ($need as $c) {
        $sel .= col_exists($con,$TABLE_PRODUCTS,$c)
            ? ", `$c`"
            : ", 0 AS `$c`";
    }

    $sql = "SELECT $sel FROM `$TABLE_PRODUCTS`
            WHERE `{$cols['id']}`=? LIMIT 1";

    $st = $con->prepare($sql);
    $st->bind_param("i",$pid);
    $st->execute();
    $p = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$p) return null;

    $uMap = unit_map($con, $TABLE_MUNIT);

    return [
        'unitconversion'   => $p['unitconversion'] > 0 ? $qty * $p['unitconversion'] : '',
        'secondconversion' => $p['secondconversion'] > 0 ? $qty * $p['secondconversion'] : '',
        'sec_unit_label'   => $uMap[(string)$p['secondaryunit']] ?? '',
        'third_unit_label' => $uMap[(string)$p['thirdunit']] ?? '',
        'sec_base_width'   => $p['sec_width'],
        'sec_base_height'  => $p['sec_height'],
        'third_base_width' => $p['third_width'],
        'third_base_height'=> $p['third_height'],
        'sec_measurement'  => ($p['sec_width']>0 && $p['sec_height']>0)
            ? ($p['sec_width']*$qty).' x '.($p['sec_height']*$qty)
            : '',
        'third_measurement'=> ($p['third_width']>0 && $p['third_height']>0)
            ? ($p['third_width']*$qty).' x '.($p['third_height']*$qty)
            : '',
    ];
}
