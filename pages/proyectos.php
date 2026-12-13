<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$pageTitle = 'Proyectos';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'save_project') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $clienteId = filter_input(INPUT_POST, 'cliente_id', FILTER_VALIDATE_INT);
            $responsableId = filter_input(INPUT_POST, 'responsable_id', FILTER_VALIDATE_INT) ?: null;
            $nombre = trim($_POST['nombre'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $relacionadoPor = trim($_POST['relacionado_por'] ?? '');
            $fechaRecepcion = $_POST['fecha_recepcion'] ?? '';
            $fechaInicio = $_POST['fecha_inicio'] ?? '';
            $fechaLimite = $_POST['fecha_limite'] ?? '';
            $fechaEntregaReal = $_POST['fecha_entrega_real'] ?? '';
            $costoTotal = (float) ($_POST['costo_total'] ?? 0);
            $prioridad = $_POST['prioridad'] ?? 'media';
            $estado = $_POST['estado'] ?? 'recibido';
            $comentarios = trim($_POST['comentarios'] ?? '');

            if (!$clienteId || $nombre === '' || $fechaRecepcion === '') {
                throw new RuntimeException('Cliente, nombre y fecha de recepción son obligatorios.');
            }
            if ($costoTotal < 0) {
                throw new RuntimeException('El costo no puede ser negativo.');
            }
            if (!in_array($prioridad, ['baja','media','alta','urgente'], true)) {
                throw new RuntimeException('La prioridad no es válida.');
            }
            if (!in_array($estado, ['recibido','planificado','en_proceso','pausado','completado','cancelado'], true)) {
                throw new RuntimeException('El estado no es válido.');
            }
            if ($fechaInicio !== '' && $fechaInicio < $fechaRecepcion) {
                throw new RuntimeException('La fecha de inicio no puede ser anterior a la recepción.');
            }
            if ($fechaLimite !== '' && $fechaLimite < $fechaRecepcion) {
                throw new RuntimeException('La fecha límite no puede ser anterior a la recepción.');
            }
            if ($fechaEntregaReal !== '' && $estado !== 'completado') {
                $estado = 'completado';
            }
            if ($estado === 'completado' && $fechaEntregaReal === '') {
                $fechaEntregaReal = date('Y-m-d');
            }

            $data = [
                'cliente_id' => $clienteId,
                'responsable_id' => $responsableId,
                'nombre' => $nombre,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
                'relacionado_por' => $relacionadoPor !== '' ? $relacionadoPor : null,
                'fecha_recepcion' => $fechaRecepcion,
                'fecha_inicio' => $fechaInicio !== '' ? $fechaInicio : null,
                'fecha_limite' => $fechaLimite !== '' ? $fechaLimite : null,
                'fecha_entrega_real' => $fechaEntregaReal !== '' ? $fechaEntregaReal : null,
                'costo_total' => $costoTotal,
                'prioridad' => $prioridad,
                'estado' => $estado,
                'comentarios' => $comentarios !== '' ? $comentarios : null,
            ];

            if ($id) {
                $oldStmt = $pdo->prepare('SELECT * FROM proyectos WHERE id=:id LIMIT 1');
                $oldStmt->execute(['id' => $id]);
                $old = $oldStmt->fetch();
                if (!$old) throw new RuntimeException('El proyecto no existe.');

                $data['id'] = $id;
                $stmt = $pdo->prepare(
                    'UPDATE proyectos SET
                        cliente_id=:cliente_id, responsable_id=:responsable_id,
                        nombre=:nombre, descripcion=:descripcion,
                        relacionado_por=:relacionado_por, fecha_recepcion=:fecha_recepcion,
                        fecha_inicio=:fecha_inicio, fecha_limite=:fecha_limite,
                        fecha_entrega_real=:fecha_entrega_real, costo_total=:costo_total,
                        prioridad=:prioridad, estado=:estado, comentarios=:comentarios
                     WHERE id=:id'
                );
                $stmt->execute($data);

                $changes = [];
                if ((string) $old['fecha_limite'] !== (string) $data['fecha_limite']) $changes[] = 'fecha límite: ' . format_date($old['fecha_limite']) . ' → ' . format_date($data['fecha_limite']);
                if ((string) $old['estado'] !== $estado) $changes[] = 'estado: ' . project_status_label($old['estado']) . ' → ' . project_status_label($estado);
                if ((float) $old['costo_total'] !== $costoTotal) $changes[] = 'costo: ' . money($old['costo_total']) . ' → ' . money($costoTotal);
                if ((string) $old['responsable_id'] !== (string) $responsableId) $changes[] = 'responsable actualizado';
                project_log($pdo, $id, (int) $user['id'], 'actualizacion', $changes ? implode('; ', $changes) : 'Se actualizaron los datos generales del proyecto.');

                if ($responsableId) {
                    $pdo->prepare(
                        "INSERT INTO proyecto_colaboradores (proyecto_id, usuario_id, funcion)
                         VALUES (:proyecto_id,:usuario_id,'Responsable principal')
                         ON DUPLICATE KEY UPDATE funcion='Responsable principal'"
                    )->execute(['proyecto_id' => $id, 'usuario_id' => $responsableId]);
                }
                set_flash('success', 'El proyecto se actualizó correctamente.');
            } else {
                $data['creado_por_id'] = (int) $user['id'];
                $stmt = $pdo->prepare(
                    'INSERT INTO proyectos
                        (cliente_id, responsable_id, creado_por_id, nombre, descripcion,
                         relacionado_por, fecha_recepcion, fecha_inicio, fecha_limite,
                         fecha_entrega_real, costo_total, prioridad, estado, comentarios)
                     VALUES
                        (:cliente_id, :responsable_id, :creado_por_id, :nombre, :descripcion,
                         :relacionado_por, :fecha_recepcion, :fecha_inicio, :fecha_limite,
                         :fecha_entrega_real, :costo_total, :prioridad, :estado, :comentarios)'
                );
                $stmt->execute($data);
                $projectId = (int) $pdo->lastInsertId();
                if ($responsableId) {
                    $pdo->prepare(
                        'INSERT INTO proyecto_colaboradores (proyecto_id, usuario_id, funcion)
                         VALUES (:proyecto_id,:usuario_id,:funcion)'
                    )->execute(['proyecto_id' => $projectId, 'usuario_id' => $responsableId, 'funcion' => 'Responsable principal']);
                }
                project_log($pdo, $projectId, (int) $user['id'], 'creacion', 'Se creó el proyecto.');
                set_flash('success', 'El proyecto se creó correctamente.');
                redirect('proyecto_detalle.php?id=' . $projectId);
            }
            redirect('proyectos.php');
        }

        if ($action === 'quick_status') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $estado = $_POST['estado'] ?? '';
            if (!$id || !in_array($estado, ['recibido','planificado','en_proceso','pausado','completado','cancelado'], true)) {
                throw new RuntimeException('Datos no válidos.');
            }
            $deliveryDate = $estado === 'completado' ? date('Y-m-d') : null;
            $pdo->prepare(
                "UPDATE proyectos
                 SET estado=:estado,
                     fecha_entrega_real=CASE
                         WHEN :delivery_date IS NOT NULL AND fecha_entrega_real IS NULL
                         THEN :delivery_date_value
                         ELSE fecha_entrega_real
                     END
                 WHERE id=:id"
            )->execute([
                'estado' => $estado,
                'delivery_date' => $deliveryDate,
                'delivery_date_value' => $deliveryDate,
                'id' => $id,
            ]);
            project_log($pdo, $id, (int) $user['id'], 'estado', 'Estado cambiado a ' . project_status_label($estado) . '.');
            set_flash('success', 'El estado del proyecto se actualizó.');
            redirect('proyectos.php');
        }

        throw new RuntimeException('Acción no válida.');
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        redirect('proyectos.php');
    } catch (PDOException $exception) {
        error_log('Proyectos: ' . $exception->getMessage());
        set_flash('error', 'No fue posible completar la operación.');
        redirect('proyectos.php');
    }
}

$clients = $pdo->query("SELECT id, empresa FROM clientes WHERE estado='activo' ORDER BY empresa")->fetchAll();
$users = $pdo->query("SELECT id, nombres, apellidos FROM users WHERE estado='activo' ORDER BY nombres, apellidos")->fetchAll();

$q = trim($_GET['q'] ?? '');
$status = $_GET['estado'] ?? '';
$priority = $_GET['prioridad'] ?? '';
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(v.nombre LIKE :q OR c.empresa LIKE :q OR CONCAT(u.nombres," ",u.apellidos) LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if (in_array($status, ['recibido','planificado','en_proceso','pausado','completado','cancelado'], true)) {
    $where[] = 'v.estado=:estado'; $params['estado'] = $status;
} else $status = '';
if (in_array($priority, ['baja','media','alta','urgente'], true)) {
    $where[] = 'v.prioridad=:prioridad'; $params['prioridad'] = $priority;
} else $priority = '';
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = $pdo->prepare(
    "SELECT v.*, c.empresa, CONCAT(u.nombres,' ',u.apellidos) AS responsable,
            p.descripcion, p.relacionado_por, p.fecha_inicio, p.fecha_entrega_real, p.comentarios
     FROM vista_resumen_proyectos v
     INNER JOIN proyectos p ON p.id=v.id
     INNER JOIN clientes c ON c.id=v.cliente_id
     LEFT JOIN users u ON u.id=v.responsable_id
     {$whereSql}
     ORDER BY CASE WHEN v.estado IN ('completado','cancelado') THEN 1 ELSE 0 END,
              CASE WHEN v.fecha_limite IS NULL THEN 1 ELSE 0 END,
              v.fecha_limite ASC, v.id DESC
     LIMIT 300"
);
$stmt->execute($params);
$projects = $stmt->fetchAll();

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT) ?: 0;
$newProject = isset($_GET['new']);

require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><h1>Proyectos</h1><p>Controla responsables, costos, pagos, prioridades, estados y fechas de entrega.</p></div>
    <div class="heading-actions"><button class="primary-button" id="newProjectButton" type="button">+ Nuevo proyecto</button></div>
</div>

<?php if (!$clients): ?><div class="alert warning"><strong>!</strong><span>Primero debes registrar al menos un cliente activo antes de crear un proyecto.</span></div><?php endif; ?>

<section class="panel">
    <div class="toolbar">
        <form class="filter-form" method="GET">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar proyecto, empresa o responsable">
            <select name="estado"><option value="">Todos los estados</option><?php foreach (['recibido','planificado','en_proceso','pausado','completado','cancelado'] as $value): ?><option value="<?= e($value) ?>" <?= $status===$value?'selected':'' ?>><?= e(project_status_label($value)) ?></option><?php endforeach; ?></select>
            <select name="prioridad"><option value="">Todas las prioridades</option><?php foreach (['baja','media','alta','urgente'] as $value): ?><option value="<?= e($value) ?>" <?= $priority===$value?'selected':'' ?>><?= e(priority_label($value)) ?></option><?php endforeach; ?></select>
            <button class="primary-button" type="submit">Buscar</button>
        </form>
    </div>
    <div class="table-wrap">
        <?php if (!$projects): ?><div class="empty-state">No se encontraron proyectos.</div><?php else: ?>
        <table>
            <thead><tr><th>Proyecto</th><th>Responsable</th><th>Fecha límite</th><th>Estado</th><th>Finanzas</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($projects as $project): ?>
                <?php
                $json = json_encode($project, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $overdue = $project['fecha_limite'] && $project['fecha_limite'] < date('Y-m-d') && !in_array($project['estado'], ['completado','cancelado'], true);
                ?>
                <tr>
                    <td><a class="table-title" href="proyecto_detalle.php?id=<?= (int) $project['id'] ?>"><?= e($project['nombre']) ?></a><span class="table-subtitle"><?= e($project['empresa']) ?> · <?= e(priority_label($project['prioridad'])) ?></span></td>
                    <td><?= e($project['responsable'] ?: 'Sin asignar') ?></td>
                    <td><?= format_date($project['fecha_limite']) ?><?php if ($overdue): ?><span class="table-subtitle" style="color:var(--danger)">Vencido</span><?php endif; ?></td>
                    <td><span class="badge <?= e($project['estado']) ?>"><?= e(project_status_label($project['estado'])) ?></span></td>
                    <td><strong><?= money($project['costo_total']) ?></strong><span class="table-subtitle"><span class="badge <?= e($project['estado_pago']) ?>"><?= e(payment_status_label($project['estado_pago'])) ?></span> · Pendiente <?= money($project['saldo_pendiente']) ?></span></td>
                    <td><div class="actions"><a class="icon-button" href="proyecto_detalle.php?id=<?= (int) $project['id'] ?>" title="Abrir">↗</a><button class="icon-button edit-project" type="button" title="Editar" data-project="<?= e($json) ?>">✎</button></div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</section>

<dialog id="projectDialog" class="wide">
    <div class="modal-header"><h2 id="projectDialogTitle">Nuevo proyecto</h2><button class="close-button" type="button" data-close-dialog>×</button></div>
    <form class="modal-body" method="POST" id="projectForm">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_project"><input type="hidden" name="id" id="projectId">
        <div class="form-grid">
            <div class="field"><label for="projectClient">Cliente *</label><select id="projectClient" name="cliente_id" required><option value="">Selecciona un cliente</option><?php foreach ($clients as $client): ?><option value="<?= (int) $client['id'] ?>"><?= e($client['empresa']) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="projectManager">Responsable principal</label><select id="projectManager" name="responsable_id"><option value="">Sin asignar</option><?php foreach ($users as $account): ?><option value="<?= (int) $account['id'] ?>"><?= e($account['nombres'].' '.$account['apellidos']) ?></option><?php endforeach; ?></select></div>
            <div class="field full"><label for="projectName">Nombre del proyecto *</label><input id="projectName" name="nombre" maxlength="180" required></div>
            <div class="field full"><label for="projectDescription">Descripción</label><textarea id="projectDescription" name="descripcion"></textarea></div>
            <div class="field full"><label for="relatedBy">¿Quién lo relacionó o recomendó?</label><input id="relatedBy" name="relacionado_por" maxlength="150" placeholder="Persona, empresa, red social o canal de origen"></div>
            <div class="field"><label for="receivedDate">Fecha de recepción *</label><input id="receivedDate" type="date" name="fecha_recepcion" value="<?= date('Y-m-d') ?>" required></div>
            <div class="field"><label for="startDate">Fecha de inicio</label><input id="startDate" type="date" name="fecha_inicio"></div>
            <div class="field"><label for="deadlineDate">Fecha límite</label><input id="deadlineDate" type="date" name="fecha_limite"></div>
            <div class="field"><label for="deliveryDate">Entrega real</label><input id="deliveryDate" type="date" name="fecha_entrega_real"></div>
            <div class="field"><label for="projectCost">Costo total</label><input id="projectCost" type="number" name="costo_total" min="0" step="0.01" value="0"></div>
            <div class="field"><label for="projectPriority">Prioridad</label><select id="projectPriority" name="prioridad"><?php foreach (['baja','media','alta','urgente'] as $value): ?><option value="<?= e($value) ?>" <?= $value==='media'?'selected':'' ?>><?= e(priority_label($value)) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label for="projectStatus">Estado</label><select id="projectStatus" name="estado"><?php foreach (['recibido','planificado','en_proceso','pausado','completado','cancelado'] as $value): ?><option value="<?= e($value) ?>"><?= e(project_status_label($value)) ?></option><?php endforeach; ?></select></div>
            <div class="field full"><label for="projectComments">Comentarios internos</label><textarea id="projectComments" name="comentarios"></textarea></div>
        </div>
        <div class="form-actions"><button class="secondary-button" type="button" data-close-dialog>Cancelar</button><button class="primary-button" type="submit">Guardar proyecto</button></div>
    </form>
</dialog>

<?php
$pageScript = 'const projectDialog=document.getElementById("projectDialog"),projectForm=document.getElementById("projectForm"),projectTitle=document.getElementById("projectDialogTitle");const map={id:"projectId",cliente_id:"projectClient",responsable_id:"projectManager",nombre:"projectName",descripcion:"projectDescription",relacionado_por:"relatedBy",fecha_recepcion:"receivedDate",fecha_inicio:"startDate",fecha_limite:"deadlineDate",fecha_entrega_real:"deliveryDate",costo_total:"projectCost",prioridad:"projectPriority",estado:"projectStatus",comentarios:"projectComments"};function openNewProject(){projectForm.reset();document.getElementById("projectId").value="";document.getElementById("receivedDate").value="' . date('Y-m-d') . '";document.getElementById("projectCost").value="0";document.getElementById("projectPriority").value="media";document.getElementById("projectStatus").value="recibido";projectTitle.textContent="Nuevo proyecto";projectDialog.showModal()}document.getElementById("newProjectButton").addEventListener("click",openNewProject);document.querySelectorAll(".edit-project").forEach(button=>button.addEventListener("click",()=>{const project=JSON.parse(button.dataset.project);Object.entries(map).forEach(([key,id])=>document.getElementById(id).value=project[key]??"");projectTitle.textContent="Editar proyecto";projectDialog.showModal()}));';
if ($newProject) $pageScript .= 'openNewProject();';
if ($editId) $pageScript .= 'const editTarget=[...document.querySelectorAll(".edit-project")].find(b=>JSON.parse(b.dataset.project).id==' . (int) $editId . ');if(editTarget)editTarget.click();';
require __DIR__ . '/../includes/footer.php';
?>
