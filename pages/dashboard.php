<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Resumen';

$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM clientes WHERE estado = 'activo') AS clientes_activos,
        (SELECT COUNT(*) FROM proyectos WHERE estado IN ('recibido','planificado','en_proceso','pausado')) AS proyectos_activos,
        (SELECT COUNT(*) FROM proyectos WHERE estado = 'completado') AS proyectos_completados,
        (SELECT COUNT(*) FROM proyectos
         WHERE fecha_limite < CURDATE()
           AND estado NOT IN ('completado','cancelado')) AS proyectos_vencidos,
        (SELECT COUNT(*) FROM tareas
         WHERE estado IN ('pendiente','en_proceso')) AS tareas_pendientes,
        (SELECT COALESCE(SUM(saldo_pendiente), 0) FROM vista_resumen_proyectos
         WHERE estado NOT IN ('cancelado')) AS saldo_pendiente"
)->fetch();

$upcomingProjects = $pdo->query(
    "SELECT
        p.id, p.nombre, p.fecha_limite, p.estado, p.prioridad,
        c.empresa,
        CONCAT(u.nombres, ' ', u.apellidos) AS responsable
     FROM proyectos p
     INNER JOIN clientes c ON c.id = p.cliente_id
     LEFT JOIN users u ON u.id = p.responsable_id
     WHERE p.fecha_limite IS NOT NULL
       AND p.estado NOT IN ('completado','cancelado')
     ORDER BY
        CASE WHEN p.fecha_limite < CURDATE() THEN 0 ELSE 1 END,
        p.fecha_limite ASC
     LIMIT 8"
)->fetchAll();

$recentProjects = $pdo->query(
    "SELECT
        v.id, v.nombre, v.fecha_limite, v.estado, v.prioridad,
        v.costo_total, v.monto_pagado, v.saldo_pendiente, v.estado_pago,
        c.empresa
     FROM vista_resumen_proyectos v
     INNER JOIN clientes c ON c.id = v.cliente_id
     ORDER BY v.id DESC
     LIMIT 7"
)->fetchAll();

$stmt = $pdo->prepare(
    "SELECT
        t.id, t.titulo, t.fecha_limite, t.estado, t.prioridad,
        p.id AS proyecto_id, p.nombre AS proyecto
     FROM tareas t
     INNER JOIN proyectos p ON p.id = t.proyecto_id
     WHERE t.responsable_id = :user_id
       AND t.estado IN ('pendiente','en_proceso')
     ORDER BY
        CASE WHEN t.fecha_limite IS NULL THEN 1 ELSE 0 END,
        t.fecha_limite ASC
     LIMIT 7"
);
$stmt->execute(['user_id' => (int) $user['id']]);
$myTasks = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div>
        <h1>Resumen del negocio</h1>
        <p>Consulta rápidamente clientes, proyectos, tareas, fechas límite y pagos.</p>
    </div>
    <div class="heading-actions">
        <a class="secondary-button" href="clientes.php">+ Cliente</a>
        <a class="primary-button" href="proyectos.php?new=1">+ Proyecto</a>
    </div>
</div>

<section class="stats-grid" aria-label="Indicadores principales">
    <article class="stat-card">
        <span>Clientes activos</span>
        <strong><?= (int) ($stats['clientes_activos'] ?? 0) ?></strong>
        <small>Empresas disponibles</small>
    </article>
    <article class="stat-card">
        <span>Proyectos activos</span>
        <strong><?= (int) ($stats['proyectos_activos'] ?? 0) ?></strong>
        <small>Recibidos, planeados o en proceso</small>
    </article>
    <article class="stat-card">
        <span>Proyectos vencidos</span>
        <strong><?= (int) ($stats['proyectos_vencidos'] ?? 0) ?></strong>
        <small>Requieren atención</small>
    </article>
    <article class="stat-card">
        <span>Saldo pendiente</span>
        <strong><?= money($stats['saldo_pendiente'] ?? 0) ?></strong>
        <small>Por cobrar en proyectos</small>
    </article>
</section>

<div class="dashboard-grid">
    <section class="panel">
        <div class="panel-header">
            <div><h2>Próximas fechas límite</h2><p>Proyectos vencidos y por vencer.</p></div>
            <a class="secondary-button" href="agenda.php">Ver agenda</a>
        </div>
        <div class="panel-body">
            <?php if (!$upcomingProjects): ?>
                <div class="empty-state">Aún no hay fechas límite registradas.</div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($upcomingProjects as $project): ?>
                        <?php $overdue = $project['fecha_limite'] < date('Y-m-d'); ?>
                        <div class="list-item">
                            <div>
                                <h3><a href="proyecto_detalle.php?id=<?= (int) $project['id'] ?>"><?= e($project['nombre']) ?></a></h3>
                                <p><?= e($project['empresa']) ?> · Responsable: <?= e($project['responsable'] ?: 'Sin asignar') ?></p>
                            </div>
                            <div class="list-meta">
                                <strong><?= format_date($project['fecha_limite']) ?></strong>
                                <span class="badge <?= $overdue ? 'vencido' : e($project['prioridad']) ?>"><?= $overdue ? 'Vencido' : e(priority_label($project['prioridad'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <div class="stack">
        <section class="panel">
            <div class="panel-header">
                <div><h2>Mis tareas</h2><p>Tareas abiertas asignadas a ti.</p></div>
            </div>
            <div class="panel-body">
                <?php if (!$myTasks): ?>
                    <div class="empty-state">No tienes tareas pendientes.</div>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($myTasks as $task): ?>
                            <div class="list-item">
                                <div>
                                    <h3><a href="proyecto_detalle.php?id=<?= (int) $task['proyecto_id'] ?>&tab=tareas"><?= e($task['titulo']) ?></a></h3>
                                    <p><?= e($task['proyecto']) ?></p>
                                </div>
                                <div class="list-meta">
                                    <strong><?= format_date($task['fecha_limite']) ?></strong>
                                    <span class="badge <?= e($task['prioridad']) ?>"><?= e(priority_label($task['prioridad'])) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header"><div><h2>Actividad general</h2></div></div>
            <div class="panel-body detail-grid">
                <div class="detail-item"><span>Proyectos completados</span><strong><?= (int) ($stats['proyectos_completados'] ?? 0) ?></strong></div>
                <div class="detail-item"><span>Tareas abiertas</span><strong><?= (int) ($stats['tareas_pendientes'] ?? 0) ?></strong></div>
                <div class="detail-item"><span>Hoy</span><strong><?= date('d/m/Y') ?></strong></div>
            </div>
        </section>
    </div>
</div>

<section class="panel" style="margin-top:18px">
    <div class="panel-header">
        <div><h2>Proyectos recientes</h2><p>Estado operativo y financiero.</p></div>
        <a class="secondary-button" href="proyectos.php">Ver todos</a>
    </div>
    <div class="table-wrap">
        <?php if (!$recentProjects): ?>
            <div class="empty-state">Crea tu primer proyecto para comenzar.</div>
        <?php else: ?>
            <table>
                <thead><tr><th>Proyecto</th><th>Fecha límite</th><th>Estado</th><th>Costo</th><th>Pagado</th><th>Pendiente</th></tr></thead>
                <tbody>
                <?php foreach ($recentProjects as $project): ?>
                    <tr>
                        <td><a class="table-title" href="proyecto_detalle.php?id=<?= (int) $project['id'] ?>"><?= e($project['nombre']) ?></a><span class="table-subtitle"><?= e($project['empresa']) ?></span></td>
                        <td><?= format_date($project['fecha_limite']) ?></td>
                        <td><span class="badge <?= e($project['estado']) ?>"><?= e(project_status_label($project['estado'])) ?></span></td>
                        <td><?= money($project['costo_total']) ?></td>
                        <td><?= money($project['monto_pagado']) ?></td>
                        <td><span class="badge <?= e($project['estado_pago']) ?>"><?= money($project['saldo_pendiente']) ?></span></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
