<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$pageTitle = 'Mi perfil';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'update_profile') {
            $telefono = trim($_POST['telefono'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');

            if (!valid_phone($telefono)) {
                throw new RuntimeException('El teléfono no tiene un formato válido.');
            }
            if (text_length($descripcion) > 500) {
                throw new RuntimeException('La descripción no puede superar los 500 caracteres.');
            }

            $stmt = $pdo->prepare(
                'UPDATE users SET telefono=:telefono, descripcion=:descripcion WHERE id=:id'
            );
            $stmt->execute([
                'telefono' => $telefono !== '' ? $telefono : null,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
                'id' => (int) $user['id'],
            ]);
            set_flash('success', 'Tu perfil se actualizó correctamente.');
            redirect('profile.php');
        }

        if ($action === 'update_avatar') {
            $file = $_FILES['profile_image'] ?? null;
            if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
                throw new RuntimeException('Selecciona una imagen válida.');
            }
            if ((int) $file['size'] > 5 * 1024 * 1024) {
                throw new RuntimeException('La imagen no puede superar los 5 MB.');
            }
            if (!is_uploaded_file($file['tmp_name'])) {
                throw new RuntimeException('El archivo recibido no es válido.');
            }

            $imageInfo = @getimagesize($file['tmp_name']);
            $mime = $imageInfo['mime'] ?? '';
            $allowed = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
            if (!$imageInfo || !isset($allowed[$mime])) {
                throw new RuntimeException('Usa una imagen JPG, PNG o WEBP.');
            }

            $directory = __DIR__ . '/../uploads/avatars';
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException('No fue posible crear la carpeta de imágenes.');
            }

            $filename = 'user_' . (int) $user['id'] . '_' . bin2hex(random_bytes(10)) . '.' . $allowed[$mime];
            $absolute = $directory . '/' . $filename;
            if (!move_uploaded_file($file['tmp_name'], $absolute)) {
                throw new RuntimeException('No fue posible guardar la imagen.');
            }

            $oldFilename = basename((string) ($user['profile_image'] ?? ''));
            try {
                $pdo->prepare('UPDATE users SET profile_image=:image WHERE id=:id')
                    ->execute(['image' => 'uploads/avatars/' . $filename, 'id' => (int) $user['id']]);
            } catch (Throwable $exception) {
                @unlink($absolute);
                throw $exception;
            }

            if ($oldFilename !== '') {
                $oldAbsolute = $directory . '/' . $oldFilename;
                if (is_file($oldAbsolute) && $oldAbsolute !== $absolute) @unlink($oldAbsolute);
            }
            set_flash('success', 'Tu imagen de perfil se actualizó.');
            redirect('profile.php');
        }

        throw new RuntimeException('Acción no válida.');
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        redirect('profile.php');
    } catch (Throwable $exception) {
        error_log('Perfil: ' . $exception->getMessage());
        set_flash('error', 'No fue posible actualizar el perfil.');
        redirect('profile.php');
    }
}

$user = current_user($pdo);
$avatar = avatar_url($user);
$fullName = trim($user['nombres'] . ' ' . $user['apellidos']);

$statsStmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM proyectos WHERE responsable_id=:id1 AND estado IN ('recibido','planificado','en_proceso','pausado')) AS proyectos_activos,
        (SELECT COUNT(*) FROM proyectos WHERE responsable_id=:id2 AND estado='completado') AS proyectos_completados,
        (SELECT COUNT(*) FROM tareas WHERE responsable_id=:id3 AND estado IN ('pendiente','en_proceso')) AS tareas_pendientes,
        (SELECT COUNT(*) FROM tareas WHERE responsable_id=:id4 AND fecha_limite BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND estado IN ('pendiente','en_proceso')) AS tareas_semana"
);
$statsStmt->execute([
    'id1' => (int) $user['id'],
    'id2' => (int) $user['id'],
    'id3' => (int) $user['id'],
    'id4' => (int) $user['id'],
]);
$profileStats = $statsStmt->fetch();

$taskStmt = $pdo->prepare(
    "SELECT t.titulo,t.fecha_limite,t.prioridad,p.id AS proyecto_id,p.nombre AS proyecto
     FROM tareas t INNER JOIN proyectos p ON p.id=t.proyecto_id
     WHERE t.responsable_id=:id AND t.estado IN ('pendiente','en_proceso')
     ORDER BY CASE WHEN t.fecha_limite IS NULL THEN 1 ELSE 0 END,t.fecha_limite
     LIMIT 6"
);
$taskStmt->execute(['id' => (int) $user['id']]);
$myTasks = $taskStmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><h1>Mi perfil</h1><p>Consulta tu actividad y actualiza la información de tu cuenta.</p></div>
    <div class="heading-actions"><a class="secondary-button" href="dashboard.php">Volver al resumen</a></div>
</div>

<div class="profile-layout">
    <aside class="panel profile-card">
        <div class="profile-avatar" id="avatarPreviewBox">
            <?php if ($avatar): ?><img id="avatarPreview" src="<?= e($avatar) ?>" alt="Imagen de perfil"><?php else: ?><?= e(first_letters($user['nombres'], $user['apellidos'])) ?><?php endif; ?>
        </div>
        <h2><?= e($fullName) ?></h2>
        <p><?= e($user['correo']) ?></p>
        <span class="badge <?= e($user['role']) ?>" style="margin-top:12px"><?= $user['role']==='admin'?'Administrador':'Usuario' ?></span>

        <div class="profile-stat-list">
            <div class="profile-stat-row"><span>Proyectos activos</span><strong><?= (int) ($profileStats['proyectos_activos'] ?? 0) ?></strong></div>
            <div class="profile-stat-row"><span>Completados</span><strong><?= (int) ($profileStats['proyectos_completados'] ?? 0) ?></strong></div>
            <div class="profile-stat-row"><span>Tareas pendientes</span><strong><?= (int) ($profileStats['tareas_pendientes'] ?? 0) ?></strong></div>
            <div class="profile-stat-row"><span>Próximos 7 días</span><strong><?= (int) ($profileStats['tareas_semana'] ?? 0) ?></strong></div>
            <div class="profile-stat-row"><span>Registro</span><strong><?= format_date($user['created_at']) ?></strong></div>
        </div>

        <form method="POST" enctype="multipart/form-data" style="margin-top:20px">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="update_avatar">
            <div class="field"><label for="profileImage">Cambiar imagen</label><input id="profileImage" type="file" name="profile_image" accept=".jpg,.jpeg,.png,.webp" required><span class="field-hint">JPG, PNG o WEBP. Máximo 5 MB.</span></div>
            <button class="primary-button" type="submit" style="width:100%">Guardar imagen</button>
        </form>
    </aside>

    <div class="stack">
        <section class="panel">
            <div class="panel-header"><div><h2>Información personal</h2><p>El nombre y correo se administran desde el panel de usuarios.</p></div></div>
            <form class="panel-body" method="POST">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_profile">
                <div class="form-grid">
                    <div class="field"><label>Nombres</label><input value="<?= e($user['nombres']) ?>" readonly></div>
                    <div class="field"><label>Apellidos</label><input value="<?= e($user['apellidos']) ?>" readonly></div>
                    <div class="field full"><label>Correo electrónico</label><input value="<?= e($user['correo']) ?>" readonly></div>
                    <div class="field full"><label for="telefono">Teléfono</label><input id="telefono" type="tel" name="telefono" value="<?= e($user['telefono']) ?>" maxlength="25"></div>
                    <div class="field full"><label for="descripcion">Descripción</label><textarea id="descripcion" name="descripcion" maxlength="500"><?= e($user['descripcion']) ?></textarea><span class="field-hint" id="descriptionCounter">0/500</span></div>
                </div>
                <div class="form-actions"><button class="primary-button" type="submit">Guardar cambios</button></div>
            </form>
        </section>

        <section class="panel">
            <div class="panel-header"><div><h2>Mis próximas tareas</h2><p>Trabajo pendiente asignado a tu cuenta.</p></div></div>
            <div class="panel-body">
                <?php if (!$myTasks): ?><div class="empty-state">No tienes tareas pendientes.</div><?php else: ?><div class="list"><?php foreach($myTasks as $task):?><div class="list-item"><div><h3><a href="proyecto_detalle.php?id=<?=(int)$task['proyecto_id']?>&tab=tareas"><?=e($task['titulo'])?></a></h3><p><?=e($task['proyecto'])?></p></div><div class="list-meta"><strong><?=format_date($task['fecha_limite'])?></strong><span class="badge <?=e($task['prioridad'])?>"><?=e(priority_label($task['prioridad']))?></span></div></div><?php endforeach;?></div><?php endif; ?>
            </div>
        </section>
    </div>
</div>

<?php
$pageScript = <<<'JS'
const description=document.getElementById('descripcion'),counter=document.getElementById('descriptionCounter');function count(){counter.textContent=`${description.value.length}/500`;}description.addEventListener('input',count);count();const input=document.getElementById('profileImage'),box=document.getElementById('avatarPreviewBox');input.addEventListener('change',()=>{const file=input.files[0];if(!file||!file.type.startsWith('image/'))return;const reader=new FileReader();reader.onload=e=>{box.innerHTML=`<img id="avatarPreview" src="${e.target.result}" alt="Vista previa">`;};reader.readAsDataURL(file);});
JS;
require __DIR__ . '/../includes/footer.php';
?>
