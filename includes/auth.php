<?php
declare(strict_types=1);

require_once __DIR__ . '/../db_config.php';
require_once __DIR__ . '/functions.php';

$user = current_user($pdo);

if (!$user || $user['estado'] !== 'activo') {
    $_SESSION = [];
    session_destroy();
    redirect('../index.php');
}

$_SESSION['user_role'] = $user['role'];

function require_admin_role(array $user): void
{
    if (($user['role'] ?? '') !== 'admin') {
        set_flash('error', 'No tienes permiso para entrar a esa sección.');
        redirect('dashboard.php');
    }
}
