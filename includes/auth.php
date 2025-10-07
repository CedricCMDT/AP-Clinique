<?php
session_start();

function require_login() {
    if (empty($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
}

/**
 * Vérifie que l’utilisateur a bien un rôle donné.
 * $allowed peut être une chaîne ("ADMIN") ou un tableau (["ADMIN","SECRETAIRE"])
 */
function require_role($allowed) {
    if (empty($_SESSION['role_label'])) {
        http_response_code(403);
        die('Accès refusé.');
    }
    $allowed = is_array($allowed) ? $allowed : [$allowed];
    if (!in_array($_SESSION['role_label'], $allowed, true)) {
        http_response_code(403);
        die('Accès refusé.');
    }
}
