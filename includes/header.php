<?php
$pageTitle = $pageTitle ?? APP_NAME;
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');
$fullName = trim((string) $user['nombres'] . ' ' . (string) $user['apellidos']);
$avatar = avatar_url($user);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#957698">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="../img/lg1.png">
    <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="dashboard.php">
            <img src="../img/lg3.png" alt="Logotipo" onerror="this.style.display='none'">
            <span>
                <strong>CONTROLADOR DE NEGOCIO</strong>
                <small>Administración inteligente</small>
            </span>
        </a>

        <button class="mobile-menu-button" type="button" data-menu-toggle aria-label="Abrir menú">☰</button>

        <nav class="main-nav" data-main-menu aria-label="Navegación principal">
            <a class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php">Resumen</a>
            <a class="<?= $currentPage === 'clientes.php' ? 'active' : '' ?>" href="clientes.php">Clientes</a>
            <a class="<?= in_array($currentPage, ['proyectos.php', 'proyecto_detalle.php'], true) ? 'active' : '' ?>" href="proyectos.php">Proyectos</a>
            <a class="<?= $currentPage === 'agenda.php' ? 'active' : '' ?>" href="agenda.php">Agenda</a>
            <?php if ($user['role'] === 'admin'): ?>
                <a class="<?= $currentPage === 'admin.php' ? 'active' : '' ?>" href="admin.php">Usuarios</a>
            <?php endif; ?>
            <a class="<?= $currentPage === 'profile.php' ? 'active' : '' ?>" href="profile.php">Perfil</a>
            <a href="logout.php">Salir</a>
        </nav>

        <div class="user-menu">
            <a class="user-link" href="profile.php">
                <span class="mini-avatar">
                    <?php if ($avatar): ?>
                        <img src="<?= e($avatar) ?>" alt="">
                    <?php else: ?>
                        <?= e(first_letters((string) $user['nombres'], (string) $user['apellidos'])) ?>
                    <?php endif; ?>
                </span>
                <span class="user-copy">
                    <strong><?= e($fullName) ?></strong>
                    <small><?= $user['role'] === 'admin' ? 'Administrador' : 'Usuario' ?></small>
                </span>
            </a>
            <a class="logout-link" href="logout.php" title="Cerrar sesión">↗</a>
        </div>
    </div>
</header>

<main class="page-shell">
    <?php $flash = get_flash(); ?>
    <?php if ($flash): ?>
        <div class="alert <?= e($flash['type']) ?>" role="alert">
            <strong><?= $flash['type'] === 'success' ? '✓' : '!' ?></strong>
            <span><?= e($flash['message']) ?></span>
        </div>
    <?php endif; ?>
