<?php
/**
 * logout.php — Déconnexion sécurisée
 */
session_start();

// Mémoriser le prénom avant destruction
$prenom = $_SESSION['user']['prenom'] ?? '';

// 1. Vider toutes les variables de session
$_SESSION = [];

// 2. Détruire le cookie de session côté navigateur
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// 3. Détruire la session côté serveur
session_destroy();

// 4. Redirection vers login avec message de confirmation
header('Location: login.php?msg=logged_out&user=' . urlencode($prenom));
exit;