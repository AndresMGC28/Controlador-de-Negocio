<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_admin_role($user);
$pageTitle = 'Administración de usuarios';

function admin_count(PDO $pdo): int
{
    return (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin' AND estado='activo'")->fetchColumn();
}

function admin_user(PDO $pdo, int $id): array|false
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id=:id LIMIT 1');
    $stmt->execute(['id' => $id]);
    return $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if (in_array($action, ['create_user','edit_user'], true)) {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $nombres = trim($_POST['nombres'] ?? '');
            $apellidos = trim($_POST['apellidos'] ?? '');
            $correo = strtolower(trim($_POST['correo'] ?? ''));
            $telefono = trim($_POST['telefono'] ?? '');
            $descripcion = trim($_POST['descripcion'] ?? '');
            $role = $_POST['role'] ?? 'user';
            $estado = $_POST['estado'] ?? 'activo';
            $password = $_POST['password'] ?? '';

            if (!valid_name($nombres, 80) || !valid_name($apellidos, 100)) {
                throw new RuntimeException('Revisa los nombres y apellidos.');
            }
            if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('El correo electrónico no es válido.');
            }
            if (!valid_phone($telefono)) {
                throw new RuntimeException('El teléfono no es válido.');
            }
            if (text_length($descripcion) > 500) {
                throw new RuntimeException('La descripción no puede superar los 500 caracteres.');
            }
            if (!in_array($role, ['admin','user'], true) || !in_array($estado, ['activo','inactivo'], true)) {
                throw new RuntimeException('Rol o estado no válido.');
            }
            if ($action === 'create_user' && strlen($password) < 6) {
                throw new RuntimeException('La contraseña debe tener al menos 6 caracteres.');
            }
            if ($action === 'edit_user' && $password !== '' && strlen($password) < 6) {
                throw new RuntimeException('La nueva contraseña debe tener al menos 6 caracteres.');
            }

            if ($id) {
                $check = $pdo->prepare(
                    'SELECT id FROM users WHERE correo=:correo AND id<>:id LIMIT 1'
                );
                $check->execute(['correo' => $correo, 'id' => $id]);
            } else {
                $check = $pdo->prepare(
                    'SELECT id FROM users WHERE correo=:correo LIMIT 1'
                );
                $check->execute(['correo' => $correo]);
            }

            if ($check->fetch()) {
                throw new RuntimeException('El correo ya está registrado.');
            }

            if ($action === 'create_user') {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (nombres,apellidos,correo,password,telefono,descripcion,role,estado)
                     VALUES (:nombres,:apellidos,:correo,:password,:telefono,:descripcion,:role,:estado)'
                );
                $stmt->execute([
                    'nombres' => $nombres,
                    'apellidos' => $apellidos,
                    'correo' => $correo,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'telefono' => $telefono !== '' ? $telefono : null,
                    'descripcion' => $descripcion !== '' ? $descripcion : null,
                    'role' => $role,
                    'estado' => $estado,
                ]);
                set_flash('success', 'El usuario se creó correctamente.');
                redirect('admin.php');
            }

            if (!$id) throw new RuntimeException('Usuario no válido.');
            $target = admin_user($pdo, $id);
            if (!$target) throw new RuntimeException('El usuario no existe.');

            if ($id === (int) $user['id'] && ($role !== 'admin' || $estado !== 'activo')) {
                throw new RuntimeException('No puedes retirar tu propio rol ni desactivar tu cuenta.');
            }
            if ($target['role'] === 'admin' && $target['estado'] === 'activo' && ($role !== 'admin' || $estado !== 'activo') && admin_count($pdo) <= 1) {
                throw new RuntimeException('Debe permanecer al menos un administrador activo.');
            }

            $sql = 'UPDATE users SET nombres=:nombres,apellidos=:apellidos,correo=:correo,telefono=:telefono,descripcion=:descripcion,role=:role,estado=:estado';
            $data = [
                'nombres' => $nombres,
                'apellidos' => $apellidos,
                'correo' => $correo,
                'telefono' => $telefono !== '' ? $telefono : null,
                'descripcion' => $descripcion !== '' ? $descripcion : null,
                'role' => $role,
                'estado' => $estado,
                'id' => $id,
            ];
            if ($password !== '') {
                $sql .= ',password=:password';
                $data['password'] = password_hash($password, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id=:id';
            $pdo->prepare($sql)->execute($data);

            if ($id === (int) $user['id']) {
                $_SESSION['user_nombres'] = $nombres;
                $_SESSION['user_apellidos'] = $apellidos;
                $_SESSION['user_correo'] = $correo;
            }
            set_flash('success', 'El usuario se actualizó correctamente.');
            redirect('admin.php');
        }

        if ($action === 'toggle_user') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id || $id === (int) $user['id']) throw new RuntimeException('No puedes cambiar el estado de tu propia cuenta.');
            $target = admin_user($pdo, $id);
            if (!$target) throw new RuntimeException('El usuario no existe.');
            if ($target['role'] === 'admin' && $target['estado'] === 'activo' && admin_count($pdo) <= 1) {
                throw new RuntimeException('Debe permanecer al menos un administrador activo.');
            }
            $pdo->prepare("UPDATE users SET estado=IF(estado='activo','inactivo','activo') WHERE id=:id")->execute(['id' => $id]);
            set_flash('success', 'El estado del usuario se actualizó.');
            redirect('admin.php');
        }

        if ($action === 'delete_user') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id || $id === (int) $user['id']) throw new RuntimeException('No puedes eliminar tu propia cuenta.');
            $target = admin_user($pdo, $id);
            if (!$target) throw new RuntimeException('El usuario no existe.');
            if ($target['role'] === 'admin' && admin_count($pdo) <= 1) throw new RuntimeException('No puedes eliminar al único administrador activo.');

            $related = 0;
            foreach ([
                ['clientes','usuario_creador_id'],
                ['proyectos','responsable_id'],
                ['proyectos','creado_por_id'],
                ['tareas','responsable_id'],
                ['tareas','creado_por_id'],
                ['proyecto_colaboradores','usuario_id'],
                ['pagos','creado_por_id'],
                ['archivos_proyecto','usuario_id'],
                ['historial_proyectos','usuario_id'],
            ] as [$table,$column]) {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column}=:id");
                $stmt->execute(['id' => $id]);
                $related += (int) $stmt->fetchColumn();
            }
            if ($related > 0) throw new RuntimeException('El usuario tiene información relacionada. Desactívalo en lugar de eliminarlo.');

            $avatar = basename((string) ($target['profile_image'] ?? ''));
            $pdo->prepare('DELETE FROM users WHERE id=:id')->execute(['id' => $id]);
            if ($avatar !== '') {
                $path = __DIR__ . '/../uploads/avatars/' . $avatar;
                if (is_file($path)) @unlink($path);
            }
            set_flash('success', 'El usuario se eliminó correctamente.');
            redirect('admin.php');
        }

        throw new RuntimeException('Acción no válida.');
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        redirect('admin.php');
    } catch (PDOException $exception) {
        error_log('Admin: ' . $exception->getMessage());
        set_flash('error', 'No fue posible completar la operación.');
        redirect('admin.php');
    }
}

$q = trim($_GET['q'] ?? '');
$role = $_GET['role'] ?? '';
$status = $_GET['estado'] ?? '';
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(nombres LIKE :q OR apellidos LIKE :q OR correo LIKE :q OR telefono LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if (in_array($role, ['admin','user'], true)) {
    $where[] = 'role=:role'; $params['role'] = $role;
} else $role = '';
if (in_array($status, ['activo','inactivo'], true)) {
    $where[] = 'estado=:estado'; $params['estado'] = $status;
} else $status = '';
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = $pdo->prepare("SELECT id,nombres,apellidos,correo,telefono,descripcion,profile_image,role,estado,ultimo_acceso,created_at FROM users {$whereSql} ORDER BY id DESC LIMIT 300");
$stmt->execute($params);
$users = $stmt->fetchAll();
$stats = $pdo->query("SELECT COUNT(*) total,SUM(estado='activo') activos,SUM(role='admin') administradores,SUM(role='user') usuarios FROM users")->fetch();

require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><h1>Administración de usuarios</h1><p>Crea cuentas, asigna permisos y controla el acceso al sistema.</p></div>
    <button class="primary-button" id="newUserButton" type="button">+ Crear usuario</button>
</div>

<section class="stats-grid">
    <article class="stat-card"><span>Total de cuentas</span><strong><?= (int)($stats['total']??0) ?></strong></article>
    <article class="stat-card"><span>Cuentas activas</span><strong><?= (int)($stats['activos']??0) ?></strong></article>
    <article class="stat-card"><span>Administradores</span><strong><?= (int)($stats['administradores']??0) ?></strong></article>
    <article class="stat-card"><span>Usuarios normales</span><strong><?= (int)($stats['usuarios']??0) ?></strong></article>
</section>

<section class="panel">
    <div class="toolbar"><form class="filter-form" method="GET"><input type="search" name="q" value="<?=e($q)?>" placeholder="Buscar nombre, correo o teléfono"><select name="role"><option value="">Todos los roles</option><option value="admin" <?=$role==='admin'?'selected':''?>>Administradores</option><option value="user" <?=$role==='user'?'selected':''?>>Usuarios</option></select><select name="estado"><option value="">Todos los estados</option><option value="activo" <?=$status==='activo'?'selected':''?>>Activos</option><option value="inactivo" <?=$status==='inactivo'?'selected':''?>>Inactivos</option></select><button class="primary-button" type="submit">Buscar</button></form></div>
    <div class="table-wrap"><?php if(!$users):?><div class="empty-state">No se encontraron usuarios.</div><?php else:?><table><thead><tr><th>Usuario</th><th>Teléfono</th><th>Rol</th><th>Estado</th><th>Último acceso</th><th>Acciones</th></tr></thead><tbody>
    <?php foreach($users as $account):?><?php $json=json_encode($account,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);?><tr><td><span class="table-title"><?=e($account['nombres'].' '.$account['apellidos'])?></span><span class="table-subtitle"><?=e($account['correo'])?></span></td><td><?=e($account['telefono']?:'Sin teléfono')?></td><td><span class="badge <?=e($account['role'])?>"><?=$account['role']==='admin'?'Administrador':'Usuario'?></span></td><td><span class="badge <?=e($account['estado'])?>"><?=$account['estado']==='activo'?'Activo':'Inactivo'?></span></td><td><?=format_datetime($account['ultimo_acceso'])?></td><td><div class="actions"><button class="icon-button edit-user" type="button" data-user="<?=e($json)?>">✎</button><?php if((int)$account['id']!==(int)$user['id']):?><form class="inline-form" method="POST"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="toggle_user"><input type="hidden" name="id" value="<?=(int)$account['id']?>"><button class="icon-button" type="submit"><?=$account['estado']==='activo'?'○':'●'?></button></form><form class="inline-form" method="POST" data-confirm="¿Eliminar permanentemente este usuario?"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="delete_user"><input type="hidden" name="id" value="<?=(int)$account['id']?>"><button class="icon-button danger" type="submit">×</button></form><?php endif;?></div></td></tr><?php endforeach;?>
    </tbody></table><?php endif;?></div>
</section>

<dialog id="userDialog" class="wide"><div class="modal-header"><h2 id="userDialogTitle">Crear usuario</h2><button class="close-button" type="button" data-close-dialog>×</button></div><form class="modal-body" method="POST" id="userForm"><input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>"><input type="hidden" name="action" id="userAction" value="create_user"><input type="hidden" name="id" id="userId"><div class="form-grid"><div class="field"><label>Nombres *</label><input id="userNames" name="nombres" maxlength="80" required></div><div class="field"><label>Apellidos *</label><input id="userLastNames" name="apellidos" maxlength="100" required></div><div class="field full"><label>Correo *</label><input id="userEmail" type="email" name="correo" maxlength="150" required></div><div class="field"><label>Teléfono</label><input id="userPhone" type="tel" name="telefono" maxlength="25"></div><div class="field"><label id="passwordLabel">Contraseña *</label><input id="userPassword" type="password" name="password" minlength="6"><span class="field-hint" id="passwordHint">Mínimo 6 caracteres.</span></div><div class="field full"><label>Descripción</label><textarea id="userDescription" name="descripcion" maxlength="500"></textarea></div><div class="field"><label>Rol</label><select id="userRole" name="role"><option value="user">Usuario</option><option value="admin">Administrador</option></select></div><div class="field"><label>Estado</label><select id="userStatus" name="estado"><option value="activo">Activo</option><option value="inactivo">Inactivo</option></select></div></div><div class="form-actions"><button class="secondary-button" type="button" data-close-dialog>Cancelar</button><button class="primary-button" type="submit">Guardar usuario</button></div></form></dialog>

<?php
$pageScript = <<<'JS'
const userDialog=document.getElementById('userDialog'),userForm=document.getElementById('userForm'),title=document.getElementById('userDialogTitle');document.getElementById('newUserButton').addEventListener('click',()=>{userForm.reset();document.getElementById('userAction').value='create_user';document.getElementById('userId').value='';document.getElementById('userPassword').required=true;document.getElementById('passwordLabel').textContent='Contraseña *';document.getElementById('passwordHint').textContent='Mínimo 6 caracteres.';title.textContent='Crear usuario';userDialog.showModal();});const map={id:'userId',nombres:'userNames',apellidos:'userLastNames',correo:'userEmail',telefono:'userPhone',descripcion:'userDescription',role:'userRole',estado:'userStatus'};document.querySelectorAll('.edit-user').forEach(button=>button.addEventListener('click',()=>{const account=JSON.parse(button.dataset.user);Object.entries(map).forEach(([key,id])=>document.getElementById(id).value=account[key]??'');document.getElementById('userAction').value='edit_user';document.getElementById('userPassword').value='';document.getElementById('userPassword').required=false;document.getElementById('passwordLabel').textContent='Nueva contraseña';document.getElementById('passwordHint').textContent='Déjala vacía para conservar la actual.';title.textContent='Editar usuario';userDialog.showModal();}));
JS;
require __DIR__ . '/../includes/footer.php';
?>
