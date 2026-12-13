<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

$projectId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$projectId) {
    set_flash('error', 'Proyecto no válido.');
    redirect('proyectos.php');
}

function go_project(int $projectId, string $tab = 'resumen'): never
{
    redirect('proyecto_detalle.php?id=' . $projectId . '&tab=' . urlencode($tab));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'save_task') {
            $taskId = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT) ?: null;
            $titulo = trim($_POST['titulo'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $responsableId = filter_input(INPUT_POST, 'responsable_id', FILTER_VALIDATE_INT) ?: null;
            $prioridad = $_POST['prioridad'] ?? 'media';
            $estado = $_POST['estado'] ?? 'pendiente';
            $fechaInicio = $_POST['fecha_inicio'] ?? '';
            $fechaLimite = $_POST['fecha_limite'] ?? '';
            $horasEstimadas = $_POST['horas_estimadas'] !== '' ? (float) $_POST['horas_estimadas'] : null;
            $horasReales = $_POST['horas_reales'] !== '' ? (float) $_POST['horas_reales'] : null;

            if ($titulo === '') throw new RuntimeException('El título de la tarea es obligatorio.');
            if (!in_array($prioridad, ['baja','media','alta','urgente'], true)) throw new RuntimeException('Prioridad no válida.');
            if (!in_array($estado, ['pendiente','en_proceso','completada','cancelada'], true)) throw new RuntimeException('Estado no válido.');
            if ($fechaInicio !== '' && $fechaLimite !== '' && $fechaLimite < $fechaInicio) throw new RuntimeException('La fecha límite no puede ser anterior al inicio.');

            $completed = $estado === 'completada' ? date('Y-m-d H:i:s') : null;
            $data = [
                'proyecto_id' => $projectId,
                'responsable_id' => $responsableId,
                'titulo' => $titulo,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
                'prioridad' => $prioridad,
                'estado' => $estado,
                'fecha_inicio' => $fechaInicio !== '' ? $fechaInicio : null,
                'fecha_limite' => $fechaLimite !== '' ? $fechaLimite : null,
                'fecha_completada' => $completed,
                'horas_estimadas' => $horasEstimadas,
                'horas_reales' => $horasReales,
            ];

            if ($taskId) {
                $data['id'] = $taskId;
                $stmt = $pdo->prepare(
                    'UPDATE tareas SET responsable_id=:responsable_id, titulo=:titulo,
                     descripcion=:descripcion, prioridad=:prioridad, estado=:estado,
                     fecha_inicio=:fecha_inicio, fecha_limite=:fecha_limite,
                     fecha_completada=:fecha_completada,
                     horas_estimadas=:horas_estimadas, horas_reales=:horas_reales
                     WHERE id=:id AND proyecto_id=:proyecto_id'
                );
                $stmt->execute($data);
                project_log($pdo, $projectId, (int) $user['id'], 'tarea', 'Se actualizó la tarea: ' . $titulo . '.');
                set_flash('success', 'La tarea se actualizó correctamente.');
            } else {
                $data['creado_por_id'] = (int) $user['id'];
                $stmt = $pdo->prepare(
                    'INSERT INTO tareas
                        (proyecto_id,responsable_id,creado_por_id,titulo,descripcion,
                         prioridad,estado,fecha_inicio,fecha_limite,fecha_completada,
                         horas_estimadas,horas_reales)
                     VALUES
                        (:proyecto_id,:responsable_id,:creado_por_id,:titulo,:descripcion,
                         :prioridad,:estado,:fecha_inicio,:fecha_limite,:fecha_completada,
                         :horas_estimadas,:horas_reales)'
                );
                $stmt->execute($data);
                project_log($pdo, $projectId, (int) $user['id'], 'tarea', 'Se agregó la tarea: ' . $titulo . '.');
                set_flash('success', 'La tarea se agregó correctamente.');
            }
            go_project($projectId, 'tareas');
        }

        if ($action === 'toggle_task') {
            $taskId = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
            if (!$taskId) throw new RuntimeException('Tarea no válida.');
            $stmt = $pdo->prepare(
                "UPDATE tareas SET
                    estado=IF(estado='completada','pendiente','completada'),
                    fecha_completada=IF(estado='completada',NULL,NOW())
                 WHERE id=:id AND proyecto_id=:proyecto_id"
            );
            $stmt->execute(['id' => $taskId, 'proyecto_id' => $projectId]);
            project_log($pdo, $projectId, (int) $user['id'], 'tarea', 'Se cambió el estado de una tarea.');
            set_flash('success', 'El estado de la tarea se actualizó.');
            go_project($projectId, 'tareas');
        }

        if ($action === 'delete_task') {
            $taskId = filter_input(INPUT_POST, 'task_id', FILTER_VALIDATE_INT);
            if (!$taskId) throw new RuntimeException('Tarea no válida.');
            $pdo->prepare('DELETE FROM tareas WHERE id=:id AND proyecto_id=:proyecto_id')->execute(['id' => $taskId, 'proyecto_id' => $projectId]);
            project_log($pdo, $projectId, (int) $user['id'], 'tarea', 'Se eliminó una tarea.');
            set_flash('success', 'La tarea se eliminó.');
            go_project($projectId, 'tareas');
        }

        if ($action === 'add_payment') {
            $amount = (float) ($_POST['monto'] ?? 0);
            $date = $_POST['fecha_pago'] ?? '';
            $method = $_POST['metodo_pago'] ?? 'transferencia';
            $reference = trim($_POST['referencia'] ?? '');
            $comment = trim($_POST['comentario'] ?? '');
            if ($amount <= 0 || $date === '') throw new RuntimeException('Monto y fecha de pago son obligatorios.');
            if (!in_array($method, ['efectivo','transferencia','tarjeta','deposito','otro'], true)) throw new RuntimeException('Método de pago no válido.');
            $stmt = $pdo->prepare(
                'INSERT INTO pagos (proyecto_id,creado_por_id,monto,fecha_pago,metodo_pago,referencia,comentario)
                 VALUES (:proyecto_id,:creado_por_id,:monto,:fecha_pago,:metodo_pago,:referencia,:comentario)'
            );
            $stmt->execute([
                'proyecto_id' => $projectId,
                'creado_por_id' => (int) $user['id'],
                'monto' => $amount,
                'fecha_pago' => $date,
                'metodo_pago' => $method,
                'referencia' => $reference !== '' ? $reference : null,
                'comentario' => $comment !== '' ? $comment : null,
            ]);
            project_log($pdo, $projectId, (int) $user['id'], 'pago', 'Se registró un pago por ' . money($amount) . '.');
            set_flash('success', 'El pago se registró correctamente.');
            go_project($projectId, 'pagos');
        }

        if ($action === 'delete_payment') {
            $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
            if (!$paymentId) throw new RuntimeException('Pago no válido.');
            $pdo->prepare('DELETE FROM pagos WHERE id=:id AND proyecto_id=:proyecto_id')->execute(['id' => $paymentId, 'proyecto_id' => $projectId]);
            project_log($pdo, $projectId, (int) $user['id'], 'pago', 'Se eliminó un registro de pago.');
            set_flash('success', 'El pago se eliminó.');
            go_project($projectId, 'pagos');
        }

        if ($action === 'add_collaborator') {
            $accountId = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);
            $function = trim($_POST['funcion'] ?? '');
            if (!$accountId) throw new RuntimeException('Selecciona un usuario.');
            $stmt = $pdo->prepare(
                'INSERT INTO proyecto_colaboradores (proyecto_id,usuario_id,funcion)
                 VALUES (:proyecto_id,:usuario_id,:funcion)
                 ON DUPLICATE KEY UPDATE funcion=VALUES(funcion)'
            );
            $stmt->execute(['proyecto_id' => $projectId, 'usuario_id' => $accountId, 'funcion' => $function !== '' ? $function : null]);
            project_log($pdo, $projectId, (int) $user['id'], 'equipo', 'Se agregó o actualizó un colaborador.');
            set_flash('success', 'El equipo del proyecto se actualizó.');
            go_project($projectId, 'equipo');
        }

        if ($action === 'remove_collaborator') {
            $collaboratorId = filter_input(INPUT_POST, 'collaborator_id', FILTER_VALIDATE_INT);
            if (!$collaboratorId) throw new RuntimeException('Colaborador no válido.');
            $pdo->prepare('DELETE FROM proyecto_colaboradores WHERE id=:id AND proyecto_id=:proyecto_id')->execute(['id' => $collaboratorId, 'proyecto_id' => $projectId]);
            set_flash('success', 'El colaborador se retiró del proyecto.');
            go_project($projectId, 'equipo');
        }

        if ($action === 'upload_file') {
            $file = $_FILES['archivo'] ?? null;
            $comment = trim($_POST['comentario_archivo'] ?? '');
            if (!$file || $file['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Selecciona un archivo válido.');
            if ((int) $file['size'] > 10 * 1024 * 1024) throw new RuntimeException('El archivo no puede superar los 10 MB.');
            if (!is_uploaded_file($file['tmp_name'])) throw new RuntimeException('El archivo recibido no es válido.');

            $allowed = [
                'application/pdf' => 'pdf',
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                'application/zip' => 'zip',
                'application/x-zip-compressed' => 'zip',
                'application/msword' => 'doc',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
                'application/vnd.ms-excel' => 'xls',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            ];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file['tmp_name']);
            if (!isset($allowed[$mime])) throw new RuntimeException('Tipo de archivo no permitido.');

            $directory = __DIR__ . '/../uploads/projects';
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) throw new RuntimeException('No fue posible crear la carpeta de archivos.');
            $stored = 'project_' . $projectId . '_' . bin2hex(random_bytes(10)) . '.' . $allowed[$mime];
            $absolute = $directory . '/' . $stored;
            if (!move_uploaded_file($file['tmp_name'], $absolute)) throw new RuntimeException('No fue posible guardar el archivo.');

            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO archivos_proyecto
                        (proyecto_id,usuario_id,nombre_original,nombre_guardado,ruta,tipo_mime,tamano_bytes,comentario)
                     VALUES
                        (:proyecto_id,:usuario_id,:nombre_original,:nombre_guardado,:ruta,:tipo_mime,:tamano_bytes,:comentario)'
                );
                $stmt->execute([
                    'proyecto_id' => $projectId,
                    'usuario_id' => (int) $user['id'],
                    'nombre_original' => basename($file['name']),
                    'nombre_guardado' => $stored,
                    'ruta' => 'uploads/projects/' . $stored,
                    'tipo_mime' => $mime,
                    'tamano_bytes' => (int) $file['size'],
                    'comentario' => $comment !== '' ? $comment : null,
                ]);
            } catch (Throwable $exception) {
                @unlink($absolute);
                throw $exception;
            }
            project_log($pdo, $projectId, (int) $user['id'], 'archivo', 'Se agregó el archivo: ' . basename($file['name']) . '.');
            set_flash('success', 'El archivo se agregó correctamente.');
            go_project($projectId, 'archivos');
        }

        if ($action === 'delete_file') {
            $fileId = filter_input(INPUT_POST, 'file_id', FILTER_VALIDATE_INT);
            if (!$fileId) throw new RuntimeException('Archivo no válido.');
            $stmt = $pdo->prepare('SELECT nombre_guardado FROM archivos_proyecto WHERE id=:id AND proyecto_id=:proyecto_id');
            $stmt->execute(['id' => $fileId, 'proyecto_id' => $projectId]);
            $record = $stmt->fetch();
            if (!$record) throw new RuntimeException('El archivo no existe.');
            $pdo->prepare('DELETE FROM archivos_proyecto WHERE id=:id')->execute(['id' => $fileId]);
            $absolute = __DIR__ . '/../uploads/projects/' . basename($record['nombre_guardado']);
            if (is_file($absolute)) @unlink($absolute);
            set_flash('success', 'El archivo se eliminó.');
            go_project($projectId, 'archivos');
        }

        throw new RuntimeException('Acción no válida.');
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        go_project($projectId, $_GET['tab'] ?? 'resumen');
    } catch (Throwable $exception) {
        error_log('Detalle proyecto: ' . $exception->getMessage());
        set_flash('error', 'No fue posible completar la operación.');
        go_project($projectId, $_GET['tab'] ?? 'resumen');
    }
}

$stmt = $pdo->prepare(
    "SELECT v.*, p.descripcion, p.relacionado_por, p.fecha_inicio, p.comentarios,
            c.empresa, c.nombre_contacto, c.correo_contacto, c.telefono_contacto,
            CONCAT(r.nombres,' ',r.apellidos) AS responsable
     FROM vista_resumen_proyectos v
     INNER JOIN proyectos p ON p.id=v.id
     INNER JOIN clientes c ON c.id=v.cliente_id
     LEFT JOIN users r ON r.id=v.responsable_id
     WHERE v.id=:id LIMIT 1"
);
$stmt->execute(['id' => $projectId]);
$project = $stmt->fetch();
if (!$project) {
    set_flash('error', 'El proyecto no existe.');
    redirect('proyectos.php');
}

$tab = $_GET['tab'] ?? 'resumen';
$allowedTabs = ['resumen','tareas','pagos','equipo','archivos','historial'];
if (!in_array($tab, $allowedTabs, true)) $tab = 'resumen';

$tasksStmt = $pdo->prepare(
    "SELECT t.*, CONCAT(u.nombres,' ',u.apellidos) AS responsable
     FROM tareas t LEFT JOIN users u ON u.id=t.responsable_id
     WHERE t.proyecto_id=:id
     ORDER BY CASE WHEN t.estado='completada' THEN 1 ELSE 0 END,
              CASE WHEN t.fecha_limite IS NULL THEN 1 ELSE 0 END,
              t.fecha_limite, t.id DESC"
);
$tasksStmt->execute(['id' => $projectId]);
$tasks = $tasksStmt->fetchAll();

$paymentsStmt = $pdo->prepare(
    "SELECT pg.*, CONCAT(u.nombres,' ',u.apellidos) AS creador
     FROM pagos pg INNER JOIN users u ON u.id=pg.creado_por_id
     WHERE pg.proyecto_id=:id ORDER BY pg.fecha_pago DESC, pg.id DESC"
);
$paymentsStmt->execute(['id' => $projectId]);
$payments = $paymentsStmt->fetchAll();

$teamStmt = $pdo->prepare(
    "SELECT pc.id, pc.funcion, pc.created_at, u.id AS usuario_id, u.nombres, u.apellidos, u.correo
     FROM proyecto_colaboradores pc INNER JOIN users u ON u.id=pc.usuario_id
     WHERE pc.proyecto_id=:id ORDER BY u.nombres,u.apellidos"
);
$teamStmt->execute(['id' => $projectId]);
$team = $teamStmt->fetchAll();

$fileStmt = $pdo->prepare(
    "SELECT a.*, CONCAT(u.nombres,' ',u.apellidos) AS usuario
     FROM archivos_proyecto a INNER JOIN users u ON u.id=a.usuario_id
     WHERE a.proyecto_id=:id ORDER BY a.id DESC"
);
$fileStmt->execute(['id' => $projectId]);
$files = $fileStmt->fetchAll();

$historyStmt = $pdo->prepare(
    "SELECT h.*, CONCAT(u.nombres,' ',u.apellidos) AS usuario
     FROM historial_proyectos h INNER JOIN users u ON u.id=h.usuario_id
     WHERE h.proyecto_id=:id ORDER BY h.id DESC LIMIT 100"
);
$historyStmt->execute(['id' => $projectId]);
$history = $historyStmt->fetchAll();

$users = $pdo->query("SELECT id,nombres,apellidos FROM users WHERE estado='activo' ORDER BY nombres,apellidos")->fetchAll();
$totalTasks = count($tasks);
$completedTasks = count(array_filter($tasks, fn($task) => $task['estado'] === 'completada'));
$progress = $totalTasks > 0 ? (int) round(($completedTasks / $totalTasks) * 100) : 0;
$pageTitle = $project['nombre'];

require __DIR__ . '/../includes/header.php';
?>
<section class="project-hero">
    <div>
        <span class="badge <?= e($project['estado']) ?>"><?= e(project_status_label($project['estado'])) ?></span>
        <span class="badge <?= e($project['prioridad']) ?>"><?= e(priority_label($project['prioridad'])) ?></span>
        <h1><?= e($project['nombre']) ?></h1>
        <p><?= e($project['descripcion'] ?: 'Sin descripción registrada.') ?></p>
    </div>
    <div class="project-hero-actions"><a class="secondary-button" href="proyectos.php?edit=<?= (int) $projectId ?>">Editar proyecto</a><a class="primary-button" href="agenda.php">Abrir agenda</a></div>
</section>

<nav class="tabs">
    <?php foreach (['resumen'=>'Resumen','tareas'=>'Tareas','pagos'=>'Pagos','equipo'=>'Equipo','archivos'=>'Archivos','historial'=>'Historial'] as $key=>$label): ?>
        <a class="<?= $tab===$key?'active':'' ?>" href="proyecto_detalle.php?id=<?= (int) $projectId ?>&tab=<?= e($key) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'resumen'): ?>
    <div class="stats-grid">
        <article class="stat-card"><span>Costo total</span><strong><?= money($project['costo_total']) ?></strong><small>Presupuesto del proyecto</small></article>
        <article class="stat-card"><span>Pagado</span><strong><?= money($project['monto_pagado']) ?></strong><small><?= e(payment_status_label($project['estado_pago'])) ?></small></article>
        <article class="stat-card"><span>Saldo pendiente</span><strong><?= money($project['saldo_pendiente']) ?></strong><small>Por cobrar</small></article>
        <article class="stat-card"><span>Avance de tareas</span><strong><?= $progress ?>%</strong><div class="progress"><span style="width:<?= $progress ?>%"></span></div></article>
    </div>
    <div class="two-columns">
        <section class="panel"><div class="panel-header"><div><h2>Información general</h2></div></div><div class="panel-body detail-grid">
            <div class="detail-item"><span>Cliente</span><strong><?= e($project['empresa']) ?></strong></div>
            <div class="detail-item"><span>Contacto</span><strong><?= e($project['nombre_contacto']) ?></strong></div>
            <div class="detail-item"><span>Responsable</span><strong><?= e($project['responsable'] ?: 'Sin asignar') ?></strong></div>
            <div class="detail-item"><span>Recibido</span><strong><?= format_date($project['fecha_recepcion']) ?></strong></div>
            <div class="detail-item"><span>Inicio</span><strong><?= format_date($project['fecha_inicio']) ?></strong></div>
            <div class="detail-item"><span>Fecha límite</span><strong><?= format_date($project['fecha_limite']) ?></strong></div>
            <div class="detail-item"><span>Entrega real</span><strong><?= format_date($project['fecha_entrega_real']) ?></strong></div>
            <div class="detail-item"><span>Relacionado por</span><strong><?= e($project['relacionado_por'] ?: 'Sin registrar') ?></strong></div>
            <div class="detail-item"><span>Tareas</span><strong><?= $completedTasks ?>/<?= $totalTasks ?> completadas</strong></div>
        </div></section>
        <section class="panel"><div class="panel-header"><div><h2>Contacto y comentarios</h2></div></div><div class="panel-body"><div class="list"><div class="list-item"><div><h3>Correo</h3><p><?= e($project['correo_contacto'] ?: 'Sin correo') ?></p></div></div><div class="list-item"><div><h3>Teléfono</h3><p><?= e($project['telefono_contacto'] ?: 'Sin teléfono') ?></p></div></div><div class="list-item"><div><h3>Comentarios internos</h3><p><?= nl2br(e($project['comentarios'] ?: 'Sin comentarios')) ?></p></div></div></div></div></section>
    </div>
<?php elseif ($tab === 'tareas'): ?>
    <div class="page-heading"><div><h1 style="font-size:1.55rem">Tareas del proyecto</h1><p>Asigna responsables, fechas, prioridad y horas de trabajo.</p></div><button class="primary-button" id="newTaskButton" type="button">+ Agregar tarea</button></div>
    <section class="panel"><div class="table-wrap"><?php if (!$tasks): ?><div class="empty-state">Aún no hay tareas.</div><?php else: ?><table><thead><tr><th>Tarea</th><th>Responsable</th><th>Fecha límite</th><th>Prioridad</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
    <?php foreach ($tasks as $task): ?><?php $taskJson=json_encode($task,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); ?><tr><td><span class="table-title"><?= e($task['titulo']) ?></span><span class="table-subtitle"><?= e(excerpt($task['descripcion'],70)) ?></span></td><td><?= e($task['responsable'] ?: 'Sin asignar') ?></td><td><?= format_date($task['fecha_limite']) ?></td><td><span class="badge <?= e($task['prioridad']) ?>"><?= e(priority_label($task['prioridad'])) ?></span></td><td><span class="badge <?= e($task['estado']) ?>"><?= e(task_status_label($task['estado'])) ?></span></td><td><div class="actions"><button class="icon-button edit-task" type="button" data-task="<?= e($taskJson) ?>">✎</button><form class="inline-form" method="POST"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="icon-button" type="submit">✓</button></form><form class="inline-form" method="POST" data-confirm="¿Eliminar esta tarea?"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_task"><input type="hidden" name="task_id" value="<?= (int)$task['id'] ?>"><button class="icon-button danger" type="submit">×</button></form></div></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?></div></section>
<?php elseif ($tab === 'pagos'): ?>
    <div class="page-heading"><div><h1 style="font-size:1.55rem">Pagos</h1><p>Registra abonos y consulta el saldo del proyecto.</p></div><button class="primary-button" type="button" data-open-dialog="paymentDialog">+ Registrar pago</button></div>
    <div class="stats-grid"><article class="stat-card"><span>Costo</span><strong><?= money($project['costo_total']) ?></strong></article><article class="stat-card"><span>Pagado</span><strong><?= money($project['monto_pagado']) ?></strong></article><article class="stat-card"><span>Pendiente</span><strong><?= money($project['saldo_pendiente']) ?></strong></article><article class="stat-card"><span>Estado</span><strong style="font-size:1.1rem"><?= e(payment_status_label($project['estado_pago'])) ?></strong></article></div>
    <section class="panel"><div class="table-wrap"><?php if(!$payments):?><div class="empty-state">No hay pagos registrados.</div><?php else:?><table><thead><tr><th>Fecha</th><th>Monto</th><th>Método</th><th>Referencia</th><th>Registró</th><th>Acción</th></tr></thead><tbody><?php foreach($payments as $payment):?><tr><td><?=format_date($payment['fecha_pago'])?></td><td><strong><?=money($payment['monto'])?></strong></td><td><?=e(ucfirst($payment['metodo_pago']))?></td><td><?=e($payment['referencia']?:'Sin referencia')?><span class="table-subtitle"><?=e($payment['comentario']?:'')?></span></td><td><?=e($payment['creador'])?></td><td><form method="POST" data-confirm="¿Eliminar este pago?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_payment"><input type="hidden" name="payment_id" value="<?=(int)$payment['id']?>"><button class="icon-button danger" type="submit">×</button></form></td></tr><?php endforeach;?></tbody></table><?php endif;?></div></section>
<?php elseif ($tab === 'equipo'): ?>
    <div class="two-columns"><section class="panel"><div class="panel-header"><div><h2>Equipo del proyecto</h2><p>Personas involucradas y su función.</p></div></div><div class="panel-body"><?php if(!$team):?><div class="empty-state">No hay colaboradores registrados.</div><?php else:?><div class="list"><?php foreach($team as $member):?><div class="list-item"><div><h3><?=e($member['nombres'].' '.$member['apellidos'])?></h3><p><?=e($member['funcion']?:'Colaborador')?> · <?=e($member['correo'])?></p></div><form method="POST" data-confirm="¿Retirar a esta persona del proyecto?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="remove_collaborator"><input type="hidden" name="collaborator_id" value="<?=(int)$member['id']?>"><button class="icon-button danger" type="submit">×</button></form></div><?php endforeach;?></div><?php endif;?></div></section><section class="panel"><div class="panel-header"><div><h2>Agregar colaborador</h2></div></div><form class="panel-body" method="POST"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add_collaborator"><div class="field"><label>Usuario</label><select name="usuario_id" required><option value="">Selecciona</option><?php foreach($users as $account):?><option value="<?=(int)$account['id']?>"><?=e($account['nombres'].' '.$account['apellidos'])?></option><?php endforeach;?></select></div><div class="field"><label>Función</label><input name="funcion" maxlength="120" placeholder="Diseño, desarrollo, seguimiento..."></div><button class="primary-button" type="submit">Agregar al equipo</button></form></section></div>
<?php elseif ($tab === 'archivos'): ?>
    <div class="two-columns"><section class="panel"><div class="panel-header"><div><h2>Archivos del proyecto</h2></div></div><div class="panel-body"><?php if(!$files):?><div class="empty-state">No hay archivos.</div><?php else:?><div class="list"><?php foreach($files as $file):?><div class="list-item"><div><h3><a href="../uploads/projects/<?=e(rawurlencode(basename($file['nombre_guardado'])))?>" target="_blank"><?=e($file['nombre_original'])?></a></h3><p><?=e($file['usuario'])?> · <?=number_format(((int)$file['tamano_bytes'])/1024,1)?> KB · <?=format_datetime($file['created_at'])?></p></div><form method="POST" data-confirm="¿Eliminar este archivo?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_file"><input type="hidden" name="file_id" value="<?=(int)$file['id']?>"><button class="icon-button danger" type="submit">×</button></form></div><?php endforeach;?></div><?php endif;?></div></section><section class="panel"><div class="panel-header"><div><h2>Subir archivo</h2><p>PDF, imágenes, Word, Excel o ZIP. Máximo 10 MB.</p></div></div><form class="panel-body" method="POST" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="upload_file"><div class="field"><label>Archivo</label><input type="file" name="archivo" required></div><div class="field"><label>Comentario</label><textarea name="comentario_archivo" maxlength="500"></textarea></div><button class="primary-button" type="submit">Subir archivo</button></form></section></div>
<?php elseif ($tab === 'historial'): ?>
    <section class="panel"><div class="panel-header"><div><h2>Historial del proyecto</h2><p>Cambios, tareas, pagos y archivos registrados.</p></div></div><div class="panel-body"><?php if(!$history):?><div class="empty-state">No hay actividad registrada.</div><?php else:?><div class="list"><?php foreach($history as $entry):?><div class="list-item"><div><h3><?=e(ucfirst($entry['tipo']))?></h3><p><?=e($entry['descripcion'])?></p></div><div class="list-meta"><strong><?=format_datetime($entry['created_at'])?></strong><span><?=e($entry['usuario'])?></span></div></div><?php endforeach;?></div><?php endif;?></div></section>
<?php endif; ?>

<dialog id="taskDialog" class="wide"><div class="modal-header"><h2 id="taskDialogTitle">Agregar tarea</h2><button class="close-button" type="button" data-close-dialog>×</button></div><form class="modal-body" method="POST" id="taskForm"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_task"><input type="hidden" name="task_id" id="taskId"><div class="form-grid"><div class="field full"><label>Título *</label><input id="taskTitle" name="titulo" maxlength="180" required></div><div class="field full"><label>Descripción</label><textarea id="taskDescription" name="descripcion"></textarea></div><div class="field"><label>Responsable</label><select id="taskManager" name="responsable_id"><option value="">Sin asignar</option><?php foreach($users as $account):?><option value="<?=(int)$account['id']?>"><?=e($account['nombres'].' '.$account['apellidos'])?></option><?php endforeach;?></select></div><div class="field"><label>Prioridad</label><select id="taskPriority" name="prioridad"><?php foreach(['baja','media','alta','urgente'] as $value):?><option value="<?=e($value)?>"><?=e(priority_label($value))?></option><?php endforeach;?></select></div><div class="field"><label>Estado</label><select id="taskStatus" name="estado"><?php foreach(['pendiente','en_proceso','completada','cancelada'] as $value):?><option value="<?=e($value)?>"><?=e(task_status_label($value))?></option><?php endforeach;?></select></div><div class="field"><label>Fecha de inicio</label><input id="taskStart" type="date" name="fecha_inicio"></div><div class="field"><label>Fecha límite</label><input id="taskDeadline" type="date" name="fecha_limite"></div><div class="field"><label>Horas estimadas</label><input id="taskEstimated" type="number" name="horas_estimadas" min="0" step="0.25"></div><div class="field"><label>Horas reales</label><input id="taskActual" type="number" name="horas_reales" min="0" step="0.25"></div></div><div class="form-actions"><button class="secondary-button" type="button" data-close-dialog>Cancelar</button><button class="primary-button" type="submit">Guardar tarea</button></div></form></dialog>

<dialog id="paymentDialog"><div class="modal-header"><h2>Registrar pago</h2><button class="close-button" type="button" data-close-dialog>×</button></div><form class="modal-body" method="POST"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="add_payment"><div class="form-grid"><div class="field"><label>Monto *</label><input type="number" name="monto" min="0.01" step="0.01" required></div><div class="field"><label>Fecha *</label><input type="date" name="fecha_pago" value="<?=date('Y-m-d')?>" required></div><div class="field"><label>Método</label><select name="metodo_pago"><option value="transferencia">Transferencia</option><option value="efectivo">Efectivo</option><option value="tarjeta">Tarjeta</option><option value="deposito">Depósito</option><option value="otro">Otro</option></select></div><div class="field"><label>Referencia</label><input name="referencia" maxlength="120"></div><div class="field full"><label>Comentario</label><textarea name="comentario" maxlength="500"></textarea></div></div><div class="form-actions"><button class="secondary-button" type="button" data-close-dialog>Cancelar</button><button class="primary-button" type="submit">Guardar pago</button></div></form></dialog>

<?php
$pageScript = <<<'JS'
const taskDialog=document.getElementById('taskDialog');
const newTask=document.getElementById('newTaskButton');
if(newTask){newTask.addEventListener('click',()=>{document.getElementById('taskForm').reset();document.getElementById('taskId').value='';document.getElementById('taskPriority').value='media';document.getElementById('taskStatus').value='pendiente';document.getElementById('taskDialogTitle').textContent='Agregar tarea';taskDialog.showModal();});}
const taskMap={id:'taskId',titulo:'taskTitle',descripcion:'taskDescription',responsable_id:'taskManager',prioridad:'taskPriority',estado:'taskStatus',fecha_inicio:'taskStart',fecha_limite:'taskDeadline',horas_estimadas:'taskEstimated',horas_reales:'taskActual'};
document.querySelectorAll('.edit-task').forEach(button=>button.addEventListener('click',()=>{const task=JSON.parse(button.dataset.task);Object.entries(taskMap).forEach(([key,id])=>document.getElementById(id).value=task[key]??'');document.getElementById('taskDialogTitle').textContent='Editar tarea';taskDialog.showModal();}));
JS;
require __DIR__ . '/../includes/footer.php';
?>
