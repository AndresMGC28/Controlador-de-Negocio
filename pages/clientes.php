<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
$pageTitle = 'Clientes';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'save_client') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT) ?: null;
            $empresa = trim($_POST['empresa'] ?? '');
            $contacto = trim($_POST['nombre_contacto'] ?? '');
            $puesto = trim($_POST['puesto_contacto'] ?? '');
            $correo = strtolower(trim($_POST['correo_contacto'] ?? ''));
            $telefono = trim($_POST['telefono_contacto'] ?? '');
            $rfc = strtoupper(trim($_POST['rfc'] ?? ''));
            $direccion = trim($_POST['direccion'] ?? '');
            $ciudad = trim($_POST['ciudad'] ?? '');
            $estadoProvincia = trim($_POST['estado_provincia'] ?? '');
            $codigoPostal = trim($_POST['codigo_postal'] ?? '');
            $origen = trim($_POST['origen_cliente'] ?? '');
            $notas = trim($_POST['notas'] ?? '');
            $estado = $_POST['estado'] ?? 'activo';

            if ($empresa === '' || $contacto === '') {
                throw new RuntimeException('La empresa y el nombre de contacto son obligatorios.');
            }
            if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('El correo de contacto no es válido.');
            }
            if (!valid_phone($telefono)) {
                throw new RuntimeException('El teléfono de contacto no es válido.');
            }
            if (!in_array($estado, ['activo', 'inactivo'], true)) {
                throw new RuntimeException('El estado seleccionado no es válido.');
            }

            $data = [
                'empresa' => $empresa,
                'nombre_contacto' => $contacto,
                'puesto_contacto' => $puesto !== '' ? $puesto : null,
                'correo_contacto' => $correo !== '' ? $correo : null,
                'telefono_contacto' => $telefono !== '' ? $telefono : null,
                'rfc' => $rfc !== '' ? $rfc : null,
                'direccion' => $direccion !== '' ? $direccion : null,
                'ciudad' => $ciudad !== '' ? $ciudad : null,
                'estado_provincia' => $estadoProvincia !== '' ? $estadoProvincia : null,
                'codigo_postal' => $codigoPostal !== '' ? $codigoPostal : null,
                'origen_cliente' => $origen !== '' ? $origen : null,
                'notas' => $notas !== '' ? $notas : null,
                'estado' => $estado,
            ];

            if ($id) {
                $data['id'] = $id;
                $stmt = $pdo->prepare(
                    'UPDATE clientes SET
                        empresa=:empresa, nombre_contacto=:nombre_contacto,
                        puesto_contacto=:puesto_contacto, correo_contacto=:correo_contacto,
                        telefono_contacto=:telefono_contacto, rfc=:rfc,
                        direccion=:direccion, ciudad=:ciudad,
                        estado_provincia=:estado_provincia, codigo_postal=:codigo_postal,
                        origen_cliente=:origen_cliente, notas=:notas, estado=:estado
                     WHERE id=:id'
                );
                $stmt->execute($data);
                set_flash('success', 'El cliente se actualizó correctamente.');
            } else {
                $data['usuario_creador_id'] = (int) $user['id'];
                $stmt = $pdo->prepare(
                    'INSERT INTO clientes
                        (usuario_creador_id, empresa, nombre_contacto, puesto_contacto,
                         correo_contacto, telefono_contacto, rfc, direccion, ciudad,
                         estado_provincia, codigo_postal, origen_cliente, notas, estado)
                     VALUES
                        (:usuario_creador_id, :empresa, :nombre_contacto, :puesto_contacto,
                         :correo_contacto, :telefono_contacto, :rfc, :direccion, :ciudad,
                         :estado_provincia, :codigo_postal, :origen_cliente, :notas, :estado)'
                );
                $stmt->execute($data);
                set_flash('success', 'El cliente se creó correctamente.');
            }
            redirect('clientes.php');
        }

        if ($action === 'toggle_client') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Cliente no válido.');
            $stmt = $pdo->prepare("UPDATE clientes SET estado = IF(estado='activo','inactivo','activo') WHERE id=:id");
            $stmt->execute(['id' => $id]);
            set_flash('success', 'El estado del cliente se actualizó.');
            redirect('clientes.php');
        }

        if ($action === 'delete_client') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Cliente no válido.');
            $count = $pdo->prepare('SELECT COUNT(*) FROM proyectos WHERE cliente_id=:id');
            $count->execute(['id' => $id]);
            if ((int) $count->fetchColumn() > 0) {
                throw new RuntimeException('El cliente tiene proyectos relacionados. Desactívalo en lugar de eliminarlo.');
            }
            $pdo->prepare('DELETE FROM clientes WHERE id=:id')->execute(['id' => $id]);
            set_flash('success', 'El cliente se eliminó correctamente.');
            redirect('clientes.php');
        }

        throw new RuntimeException('Acción no válida.');
    } catch (RuntimeException $exception) {
        set_flash('error', $exception->getMessage());
        redirect('clientes.php');
    } catch (PDOException $exception) {
        error_log('Clientes: ' . $exception->getMessage());
        set_flash('error', 'No fue posible completar la operación.');
        redirect('clientes.php');
    }
}

$q = trim($_GET['q'] ?? '');
$status = $_GET['estado'] ?? '';
$where = [];
$params = [];
if ($q !== '') {
    $where[] = '(c.empresa LIKE :q OR c.nombre_contacto LIKE :q OR c.correo_contacto LIKE :q OR c.telefono_contacto LIKE :q)';
    $params['q'] = '%' . $q . '%';
}
if (in_array($status, ['activo', 'inactivo'], true)) {
    $where[] = 'c.estado=:estado';
    $params['estado'] = $status;
} else {
    $status = '';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare(
    "SELECT c.*, COUNT(p.id) AS proyectos_total,
            SUM(CASE WHEN p.estado IN ('recibido','planificado','en_proceso','pausado') THEN 1 ELSE 0 END) AS proyectos_activos
     FROM clientes c
     LEFT JOIN proyectos p ON p.cliente_id=c.id
     {$whereSql}
     GROUP BY c.id
     ORDER BY c.id DESC
     LIMIT 300"
);
$stmt->execute($params);
$clients = $stmt->fetchAll();

require __DIR__ . '/../includes/header.php';
?>
<div class="page-heading">
    <div><h1>Clientes</h1><p>Controla empresas, contactos, información comercial y proyectos relacionados.</p></div>
    <div class="heading-actions"><button class="primary-button" type="button" data-open-dialog="clientDialog">+ Agregar cliente</button></div>
</div>

<section class="panel">
    <div class="toolbar">
        <form class="filter-form" method="GET">
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar empresa, contacto, correo o teléfono">
            <select name="estado"><option value="">Todos los estados</option><option value="activo" <?= $status==='activo'?'selected':'' ?>>Activos</option><option value="inactivo" <?= $status==='inactivo'?'selected':'' ?>>Inactivos</option></select>
            <button class="primary-button" type="submit">Buscar</button>
            <?php if ($q !== '' || $status !== ''): ?><a class="secondary-button" href="clientes.php">Limpiar</a><?php endif; ?>
        </form>
    </div>
    <div class="table-wrap">
        <?php if (!$clients): ?><div class="empty-state">No se encontraron clientes.</div><?php else: ?>
        <table>
            <thead><tr><th>Empresa y contacto</th><th>Teléfono</th><th>Ubicación</th><th>Proyectos</th><th>Estado</th><th>Acciones</th></tr></thead>
            <tbody>
            <?php foreach ($clients as $client): ?>
                <?php $json = json_encode($client, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>
                <tr>
                    <td><span class="table-title"><?= e($client['empresa']) ?></span><span class="table-subtitle"><?= e($client['nombre_contacto']) ?><?= $client['puesto_contacto'] ? ' · ' . e($client['puesto_contacto']) : '' ?><br><?= e($client['correo_contacto'] ?: 'Sin correo') ?></span></td>
                    <td><?= e($client['telefono_contacto'] ?: 'Sin teléfono') ?></td>
                    <td><?= e(trim(($client['ciudad'] ?: '') . ($client['estado_provincia'] ? ', ' . $client['estado_provincia'] : '')) ?: 'Sin ubicación') ?></td>
                    <td><strong><?= (int) $client['proyectos_total'] ?></strong><span class="table-subtitle"><?= (int) $client['proyectos_activos'] ?> activos</span></td>
                    <td><span class="badge <?= e($client['estado']) ?>"><?= $client['estado']==='activo'?'Activo':'Inactivo' ?></span></td>
                    <td><div class="actions">
                        <button class="icon-button edit-client" type="button" title="Editar" data-client="<?= e($json) ?>">✎</button>
                        <form class="inline-form" method="POST"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="toggle_client"><input type="hidden" name="id" value="<?= (int) $client['id'] ?>"><button class="icon-button" type="submit" title="Cambiar estado"><?= $client['estado']==='activo'?'○':'●' ?></button></form>
                        <?php if ((int) $client['proyectos_total'] === 0): ?><form class="inline-form" method="POST" data-confirm="¿Eliminar este cliente permanentemente?"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="delete_client"><input type="hidden" name="id" value="<?= (int) $client['id'] ?>"><button class="icon-button danger" type="submit" title="Eliminar">×</button></form><?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</section>

<dialog id="clientDialog" class="wide">
    <div class="modal-header"><h2 id="clientDialogTitle">Agregar cliente</h2><button class="close-button" type="button" data-close-dialog>×</button></div>
    <form class="modal-body" method="POST" id="clientForm">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="save_client"><input type="hidden" name="id" id="clientId">
        <div class="form-grid">
            <div class="field"><label for="empresa">Empresa *</label><input id="empresa" name="empresa" maxlength="160" required></div>
            <div class="field"><label for="nombreContacto">Contacto principal *</label><input id="nombreContacto" name="nombre_contacto" maxlength="140" required></div>
            <div class="field"><label for="puestoContacto">Puesto del contacto</label><input id="puestoContacto" name="puesto_contacto" maxlength="120"></div>
            <div class="field"><label for="correoContacto">Correo</label><input id="correoContacto" type="email" name="correo_contacto" maxlength="150"></div>
            <div class="field"><label for="telefonoContacto">Teléfono</label><input id="telefonoContacto" type="tel" name="telefono_contacto" maxlength="25"></div>
            <div class="field"><label for="rfc">RFC</label><input id="rfc" name="rfc" maxlength="20"></div>
            <div class="field full"><label for="direccion">Dirección</label><input id="direccion" name="direccion" maxlength="255"></div>
            <div class="field"><label for="ciudad">Ciudad</label><input id="ciudad" name="ciudad" maxlength="100"></div>
            <div class="field"><label for="estadoProvincia">Estado</label><input id="estadoProvincia" name="estado_provincia" maxlength="100"></div>
            <div class="field"><label for="codigoPostal">Código postal</label><input id="codigoPostal" name="codigo_postal" maxlength="12"></div>
            <div class="field"><label for="origenCliente">¿Cómo llegó el cliente?</label><input id="origenCliente" name="origen_cliente" maxlength="150" placeholder="Recomendación, redes, sitio web..."></div>
            <div class="field full"><label for="notas">Notas</label><textarea id="notas" name="notas"></textarea></div>
            <div class="field"><label for="estadoCliente">Estado</label><select id="estadoCliente" name="estado"><option value="activo">Activo</option><option value="inactivo">Inactivo</option></select></div>
        </div>
        <div class="form-actions"><button class="secondary-button" type="button" data-close-dialog>Cancelar</button><button class="primary-button" type="submit">Guardar cliente</button></div>
    </form>
</dialog>

<?php
$pageScript = <<<'JS'
const clientDialog=document.getElementById('clientDialog');
const title=document.getElementById('clientDialogTitle');
const fields={id:'clientId',empresa:'empresa',nombre_contacto:'nombreContacto',puesto_contacto:'puestoContacto',correo_contacto:'correoContacto',telefono_contacto:'telefonoContacto',rfc:'rfc',direccion:'direccion',ciudad:'ciudad',estado_provincia:'estadoProvincia',codigo_postal:'codigoPostal',origen_cliente:'origenCliente',notas:'notas',estado:'estadoCliente'};
document.querySelector('[data-open-dialog="clientDialog"]').addEventListener('click',()=>{document.getElementById('clientForm').reset();document.getElementById('clientId').value='';title.textContent='Agregar cliente';});
document.querySelectorAll('.edit-client').forEach(button=>button.addEventListener('click',()=>{const client=JSON.parse(button.dataset.client);Object.entries(fields).forEach(([key,id])=>{document.getElementById(id).value=client[key]??''});title.textContent='Editar cliente';clientDialog.showModal();}));
JS;
require __DIR__ . '/../includes/footer.php';
?>
