<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$pageTitle = 'Agenda';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';
        $newDate = $_POST['fecha_limite'] ?? '';

        if ($newDate === '') {
            throw new RuntimeException('Selecciona una fecha límite.');
        }

        if ($action === 'update_project_deadline') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Proyecto no válido.');

            $stmt = $pdo->prepare('SELECT fecha_limite FROM proyectos WHERE id=:id LIMIT 1');
            $stmt->execute(['id' => $id]);
            $oldDate = $stmt->fetchColumn();
            if ($oldDate === false) throw new RuntimeException('El proyecto no existe.');

            $pdo->prepare('UPDATE proyectos SET fecha_limite=:fecha WHERE id=:id')
                ->execute(['fecha' => $newDate, 'id' => $id]);

            project_log(
                $pdo,
                $id,
                (int) $user['id'],
                'fecha',
                'Fecha límite actualizada: ' . format_date((string) $oldDate) . ' → ' . format_date($newDate) . '.'
            );
            set_flash('success', 'La fecha límite del proyecto se actualizó.');
            redirect('agenda.php');
        }

        if ($action === 'update_task_deadline') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Tarea no válida.');

            $stmt = $pdo->prepare('SELECT proyecto_id, titulo, fecha_limite FROM tareas WHERE id=:id LIMIT 1');
            $stmt->execute(['id' => $id]);
            $task = $stmt->fetch();
            if (!$task) throw new RuntimeException('La tarea no existe.');

            $pdo->prepare('UPDATE tareas SET fecha_limite=:fecha WHERE id=:id')
                ->execute(['fecha' => $newDate, 'id' => $id]);
            project_log(
                $pdo,
                (int) $task['proyecto_id'],
                (int) $user['id'],
                'fecha',
                'Fecha de la tarea "' . $task['titulo'] . '" actualizada a ' . format_date($newDate) . '.'
            );
            set_flash('success', 'La fecha límite de la tarea se actualizó.');
            redirect('agenda.php');
        }

        throw new RuntimeException('Acción no válida.');
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        redirect('agenda.php');
    } catch (PDOException $exception) {
        error_log('Agenda: ' . $exception->getMessage());
        set_flash('error', 'No fue posible actualizar la fecha.');
        redirect('agenda.php');
    }
}

$manager = filter_input(INPUT_GET, 'responsable', FILTER_VALIDATE_INT) ?: 0;
$dateFrom = $_GET['desde'] ?? date('Y-m-d', strtotime('-30 days'));
$dateTo = $_GET['hasta'] ?? date('Y-m-d', strtotime('+90 days'));

$params = ['desde' => $dateFrom, 'hasta' => $dateTo];
$managerProjectSql = '';
$managerTaskSql = '';
if ($manager) {
    $managerProjectSql = ' AND p.responsable_id=:manager_project';
    $managerTaskSql = ' AND t.responsable_id=:manager_task';
    $params['manager_project'] = $manager;
    $params['manager_task'] = $manager;
}

$projectStmt = $pdo->prepare(
    "SELECT p.id, p.nombre, p.fecha_limite, p.estado, p.prioridad,
            c.empresa, CONCAT(u.nombres,' ',u.apellidos) AS responsable
     FROM proyectos p
     INNER JOIN clientes c ON c.id=p.cliente_id
     LEFT JOIN users u ON u.id=p.responsable_id
     WHERE p.fecha_limite BETWEEN :desde AND :hasta
       AND p.estado NOT IN ('completado','cancelado')
       {$managerProjectSql}
     ORDER BY p.fecha_limite, p.prioridad DESC"
);
$projectParams = ['desde' => $dateFrom, 'hasta' => $dateTo];
if ($manager) $projectParams['manager_project'] = $manager;
$projectStmt->execute($projectParams);
$agendaProjects = $projectStmt->fetchAll();

$taskStmt = $pdo->prepare(
    "SELECT t.id, t.titulo, t.fecha_limite, t.estado, t.prioridad,
            p.id AS proyecto_id, p.nombre AS proyecto,
            CONCAT(u.nombres,' ',u.apellidos) AS responsable
     FROM tareas t
     INNER JOIN proyectos p ON p.id=t.proyecto_id
     LEFT JOIN users u ON u.id=t.responsable_id
     WHERE t.fecha_limite BETWEEN :desde AND :hasta
       AND t.estado IN ('pendiente','en_proceso')
       {$managerTaskSql}
     ORDER BY t.fecha_limite, t.prioridad DESC"
);
$taskParams = ['desde' => $dateFrom, 'hasta' => $dateTo];
if ($manager) $taskParams['manager_task'] = $manager;
$taskStmt->execute($taskParams);
$agendaTasks = $taskStmt->fetchAll();

$users = $pdo->query("SELECT id,nombres,apellidos FROM users WHERE estado='activo' ORDER BY nombres,apellidos")->fetchAll();

$groups = [
    'vencidos' => ['title' => 'Vencidos', 'projects' => [], 'tasks' => []],
    'hoy' => ['title' => 'Para hoy', 'projects' => [], 'tasks' => []],
    'semana' => ['title' => 'Próximos 7 días', 'projects' => [], 'tasks' => []],
    'posteriores' => ['title' => 'Fechas posteriores', 'projects' => [], 'tasks' => []],
];

$today = date('Y-m-d');
$week = date('Y-m-d', strtotime('+7 days'));

$bucket = static function (string $date) use ($today, $week): string {
    if ($date < $today) return 'vencidos';
    if ($date === $today) return 'hoy';
    if ($date <= $week) return 'semana';
    return 'posteriores';
};

foreach ($agendaProjects as $project) {
    $groups[$bucket($project['fecha_limite'])]['projects'][] = $project;
}
foreach ($agendaTasks as $task) {
    $groups[$bucket($task['fecha_limite'])]['tasks'][] = $task;
}

require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><h1>Agenda</h1><p>Revisa vencimientos y modifica rápidamente las fechas de proyectos y tareas.</p></div>
    <div class="heading-actions"><a class="secondary-button" href="proyectos.php">Ver proyectos</a><a class="primary-button" href="proyectos.php?new=1">+ Proyecto</a></div>
</div>

<section class="panel" style="margin-bottom:18px">
    <div class="toolbar">
        <form class="filter-form" method="GET">
            <input type="date" name="desde" value="<?= e($dateFrom) ?>" aria-label="Desde">
            <input type="date" name="hasta" value="<?= e($dateTo) ?>" aria-label="Hasta">
            <select name="responsable"><option value="">Todos los responsables</option><?php foreach($users as $account):?><option value="<?=(int)$account['id']?>" <?=$manager===(int)$account['id']?'selected':''?>><?=e($account['nombres'].' '.$account['apellidos'])?></option><?php endforeach;?></select>
            <button class="primary-button" type="submit">Aplicar</button>
        </form>
    </div>
</section>

<?php foreach ($groups as $key => $group): ?>
    <?php if (!$group['projects'] && !$group['tasks']) continue; ?>
    <section class="panel agenda-group">
        <div class="panel-header"><div><h2><?= e($group['title']) ?></h2><p><?= count($group['projects']) ?> proyectos · <?= count($group['tasks']) ?> tareas</p></div></div>
        <div>
            <?php foreach ($group['projects'] as $project): ?>
                <div class="agenda-item">
                    <div class="agenda-date"><?= format_date($project['fecha_limite']) ?><small>Proyecto</small></div>
                    <div><a class="table-title" href="proyecto_detalle.php?id=<?=(int)$project['id']?>"><?=e($project['nombre'])?></a><span class="table-subtitle"><?=e($project['empresa'])?> · <?=e($project['responsable']?:'Sin asignar')?> · <span class="badge <?=e($project['prioridad'])?>"><?=e(priority_label($project['prioridad']))?></span></span></div>
                    <form class="quick-form" method="POST"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_project_deadline"><input type="hidden" name="id" value="<?=(int)$project['id']?>"><input type="date" name="fecha_limite" value="<?=e($project['fecha_limite'])?>" required><button class="secondary-button" type="submit">Cambiar</button></form>
                </div>
            <?php endforeach; ?>
            <?php foreach ($group['tasks'] as $task): ?>
                <div class="agenda-item">
                    <div class="agenda-date"><?= format_date($task['fecha_limite']) ?><small>Tarea</small></div>
                    <div><a class="table-title" href="proyecto_detalle.php?id=<?=(int)$task['proyecto_id']?>&tab=tareas"><?=e($task['titulo'])?></a><span class="table-subtitle"><?=e($task['proyecto'])?> · <?=e($task['responsable']?:'Sin asignar')?> · <span class="badge <?=e($task['prioridad'])?>"><?=e(priority_label($task['prioridad']))?></span></span></div>
                    <form class="quick-form" method="POST"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="update_task_deadline"><input type="hidden" name="id" value="<?=(int)$task['id']?>"><input type="date" name="fecha_limite" value="<?=e($task['fecha_limite'])?>" required><button class="secondary-button" type="submit">Cambiar</button></form>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<?php if (!$agendaProjects && !$agendaTasks): ?>
    <section class="panel"><div class="empty-state">No hay proyectos ni tareas dentro del periodo seleccionado.</div></section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
