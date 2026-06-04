<?php
require_once __DIR__ . '/initialize.php';

function require_login(): void
{
    if (!is_logged_in()) {
        $next = urlencode($_SERVER['REQUEST_URI'] ?? '/index.php');
        redirect("/login.php?next={$next}");
    }
}
