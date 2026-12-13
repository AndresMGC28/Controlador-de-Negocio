<?php
declare(strict_types=1);

require_once __DIR__ . '/db_config.php';
require_once __DIR__ . '/includes/functions.php';

if (!empty($_SESSION['user_id'])) {
    redirect(($_SESSION['user_role'] ?? '') === 'admin' ? 'pages/admin.php' : 'pages/dashboard.php');
}

$error = '';
$success = '';
$activeForm = 'login';
$loginEmail = '';
$old = [
    'nombres' => '',
    'apellidos' => '',
    'correo' => '',
    'telefono' => '',
    'descripcion' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $action = $_POST['action'] ?? '';

        if ($action === 'login') {
            $loginEmail = strtolower(trim($_POST['correo'] ?? ''));
            $password = $_POST['password'] ?? '';

            if (!filter_var($loginEmail, FILTER_VALIDATE_EMAIL) || $password === '') {
                throw new RuntimeException('Ingresa un correo y una contraseña válidos.');
            }

            $stmt = $pdo->prepare(
                'SELECT id, nombres, apellidos, correo, password, role, estado
                 FROM users WHERE correo = :correo LIMIT 1'
            );
            $stmt->execute(['correo' => $loginEmail]);
            $account = $stmt->fetch();

            if (!$account || !password_verify($password, $account['password'])) {
                throw new RuntimeException('Correo o contraseña incorrectos.');
            }

            if ($account['estado'] !== 'activo') {
                throw new RuntimeException('Tu cuenta se encuentra inactiva.');
            }

            if ($account['role'] === 'admin') {
                throw new RuntimeException('Los administradores deben usar el portal administrativo.');
            }

            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['id'];
            $_SESSION['user_role'] = $account['role'];
            $_SESSION['user_nombres'] = $account['nombres'];
            $_SESSION['user_apellidos'] = $account['apellidos'];
            $_SESSION['user_correo'] = $account['correo'];

            $pdo->prepare('UPDATE users SET ultimo_acceso = NOW() WHERE id = :id')
                ->execute(['id' => (int) $account['id']]);

            redirect('pages/dashboard.php');
        }

        if ($action === 'register') {
            $activeForm = 'register';
            $old = [
                'nombres' => trim($_POST['nombres'] ?? ''),
                'apellidos' => trim($_POST['apellidos'] ?? ''),
                'correo' => strtolower(trim($_POST['correo_reg'] ?? '')),
                'telefono' => trim($_POST['telefono'] ?? ''),
                'descripcion' => trim($_POST['descripcion'] ?? ''),
            ];
            $password = $_POST['password_reg'] ?? '';
            $confirmation = $_POST['password_confirm'] ?? '';

            if (!valid_name($old['nombres'], 80) || !valid_name($old['apellidos'], 100)) {
                throw new RuntimeException('Revisa los nombres y apellidos ingresados.');
            }

            if (!filter_var($old['correo'], FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('El correo electrónico no es válido.');
            }

            if (strlen($password) < 6) {
                throw new RuntimeException('La contraseña debe tener al menos 6 caracteres.');
            }

            if ($password !== $confirmation) {
                throw new RuntimeException('Las contraseñas no coinciden.');
            }

            if (!valid_phone($old['telefono'])) {
                throw new RuntimeException('El teléfono no tiene un formato válido.');
            }

            if (text_length($old['descripcion']) > 500) {
                throw new RuntimeException('La descripción no puede superar los 500 caracteres.');
            }

            $check = $pdo->prepare('SELECT id FROM users WHERE correo = :correo LIMIT 1');
            $check->execute(['correo' => $old['correo']]);
            if ($check->fetch()) {
                throw new RuntimeException('Ese correo ya está registrado.');
            }

            $stmt = $pdo->prepare(
                "INSERT INTO users
                    (nombres, apellidos, correo, password, telefono, descripcion, role, estado)
                 VALUES
                    (:nombres, :apellidos, :correo, :password, :telefono, :descripcion, 'user', 'activo')"
            );
            $stmt->execute([
                'nombres' => $old['nombres'],
                'apellidos' => $old['apellidos'],
                'correo' => $old['correo'],
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'telefono' => $old['telefono'] !== '' ? $old['telefono'] : null,
                'descripcion' => $old['descripcion'] !== '' ? $old['descripcion'] : null,
            ]);

            $success = 'Cuenta creada correctamente. Ya puedes iniciar sesión.';
            $loginEmail = $old['correo'];
            $activeForm = 'login';
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('Error en acceso: ' . $exception->getMessage());
        $error = 'No fue posible completar la operación.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#957698">
    <title>Acceso | Controlador de Negocio</title>
    <link rel="icon" type="image/png" href="img/lg1.png">
    <style>
        :root{--p900:#725775;--p800:#957698;--p600:#aa8bad;--p100:#e6d6e7;--p050:#f5eff6;--white:#fff;--text:#332635;--soft:#756878;--border:rgba(149,118,152,.25);--danger:#9d3f56;--danger-bg:#fff0f3;--success:#2f7454;--success-bg:#e8f7ef}
        *{box-sizing:border-box;margin:0;padding:0}body{min-height:100vh;display:grid;place-items:center;padding:28px 20px;background:var(--p050);color:var(--text);font-family:Inter,"Segoe UI",Arial,sans-serif}button,input,textarea{font:inherit}.shell{width:min(1040px,100%);min-height:650px;display:grid;grid-template-columns:.88fr 1.12fr;overflow:hidden;border:1px solid var(--border);border-radius:24px;background:var(--white);box-shadow:0 20px 50px rgba(74,48,78,.14)}.brand-panel{padding:44px 40px;color:var(--white);background:linear-gradient(160deg,var(--p800),var(--p600));display:flex;flex-direction:column}.brand{display:flex;align-items:center;gap:13px}.brand img{width:58px;height:58px;object-fit:contain;padding:6px;border-radius:15px;background:var(--white)}.brand strong,.brand small{display:block}.brand strong{font-size:.92rem;letter-spacing:.06em}.brand small{margin-top:4px;color:rgba(255,255,255,.72);font-size:.72rem}.brand-copy{margin-top:105px}.brand-copy h1{font-size:clamp(2.3rem,4vw,3.8rem);line-height:1.02;letter-spacing:-.05em}.brand-copy p{margin-top:20px;max-width:420px;color:rgba(255,255,255,.82);font-size:.96rem;line-height:1.7}.features{display:grid;gap:10px;margin-top:28px;color:rgba(255,255,255,.9);font-size:.83rem}.form-panel{padding:48px clamp(28px,5vw,64px);display:flex;flex-direction:column;justify-content:center}.form-header h2{font-size:clamp(1.8rem,3vw,2.4rem);letter-spacing:-.04em}.form-header p{margin-top:8px;color:var(--soft);font-size:.9rem}.switcher{display:grid;grid-template-columns:1fr 1fr;gap:5px;margin:24px 0;padding:5px;border:1px solid var(--border);border-radius:14px;background:var(--p050)}.switcher button{min-height:42px;border:0;border-radius:10px;color:var(--soft);background:transparent;font-size:.82rem;font-weight:800;cursor:pointer}.switcher button.active{color:var(--white);background:var(--p800)}.alert{display:flex;gap:9px;margin-bottom:18px;padding:12px 14px;border:1px solid;border-radius:12px;font-size:.8rem}.alert.error{color:var(--danger);border-color:rgba(157,63,86,.2);background:var(--danger-bg)}.alert.success{color:var(--success);border-color:rgba(47,116,84,.2);background:var(--success-bg)}.form.hidden{display:none}.grid{display:grid;grid-template-columns:1fr 1fr;gap:13px}.field{margin-bottom:15px}.field.full{grid-column:1/-1}.field label{display:block;margin-bottom:7px;font-size:.78rem;font-weight:800}.input-wrap{position:relative}.field input,.field textarea{width:100%;border:1px solid var(--border);border-radius:12px;color:var(--text);background:var(--white);outline:none}.field input{height:48px;padding:0 43px 0 13px}.field textarea{min-height:85px;padding:12px;resize:vertical}.field input:focus,.field textarea:focus{border-color:var(--p600);box-shadow:0 0 0 3px rgba(160,128,163,.12)}.password-toggle{position:absolute;right:7px;top:50%;width:34px;height:34px;transform:translateY(-50%);border:0;border-radius:9px;color:var(--p900);background:transparent;cursor:pointer}.submit{width:100%;min-height:49px;border:0;border-radius:12px;color:var(--white);background:linear-gradient(135deg,var(--p800),var(--p600));font-weight:850;cursor:pointer;box-shadow:0 10px 22px rgba(149,118,152,.25)}.admin-link{display:block;margin-top:18px;color:var(--p900);text-align:center;text-decoration:none;font-size:.78rem;font-weight:800}.footer{margin-top:16px;color:var(--soft);text-align:center;font-size:.72rem}.footer a{color:var(--p900);font-weight:800;text-decoration:none}@media(max-width:790px){body{padding:0}.shell{min-height:100vh;grid-template-columns:1fr;border:0;border-radius:0}.brand-panel{min-height:260px;padding:28px 24px}.brand-copy{margin-top:35px}.features{display:none}.form-panel{padding:36px 24px 45px}.footer{display:none}}@media(max-width:520px){.grid{grid-template-columns:1fr}.field.full{grid-column:auto}}
    </style>
</head>
<body>
<div>
    <main class="shell">
        <section class="brand-panel">
            <div class="brand">
                <img src="img/lg3.png" alt="Logotipo" onerror="this.style.display='none'">
                <span><strong>CONTROLADOR DE NEGOCIO</strong><small>Administración inteligente</small></span>
            </div>
            <div class="brand-copy">
                <h1>Tu negocio, bajo control.</h1>
                <p>Administra clientes, proyectos, tareas, fechas, pagos y responsables desde un solo lugar.</p>
                <div class="features"><span>✓ Control completo de clientes</span><span>✓ Agenda de proyectos y tareas</span><span>✓ Seguimiento de costos y pagos</span></div>
            </div>
        </section>

        <section class="form-panel">
            <header class="form-header"><h2>Bienvenido</h2><p>Accede a tu cuenta o crea un usuario.</p></header>
            <div class="switcher">
                <button id="loginTab" class="<?= $activeForm === 'login' ? 'active' : '' ?>" type="button">Iniciar sesión</button>
                <button id="registerTab" class="<?= $activeForm === 'register' ? 'active' : '' ?>" type="button">Crear cuenta</button>
            </div>

            <?php if ($error): ?><div class="alert error"><strong>!</strong><span><?= e($error) ?></span></div><?php endif; ?>
            <?php if ($success): ?><div class="alert success"><strong>✓</strong><span><?= e($success) ?></span></div><?php endif; ?>

            <form id="loginForm" class="form <?= $activeForm !== 'login' ? 'hidden' : '' ?>" method="POST">
                <input type="hidden" name="action" value="login"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="field"><label for="correo">Correo electrónico</label><input id="correo" type="email" name="correo" value="<?= e($loginEmail) ?>" required></div>
                <div class="field"><label for="password">Contraseña</label><div class="input-wrap"><input id="password" type="password" name="password" required><button class="password-toggle" type="button" data-target="password">◉</button></div></div>
                <button class="submit" type="submit">Entrar al sistema</button>
                <a class="admin-link" href="pages/loginadmin.php">Ir al portal administrativo</a>
            </form>

            <form id="registerForm" class="form <?= $activeForm !== 'register' ? 'hidden' : '' ?>" method="POST">
                <input type="hidden" name="action" value="register"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <div class="grid">
                    <div class="field"><label>Nombres *</label><input type="text" name="nombres" value="<?= e($old['nombres']) ?>" maxlength="80" required></div>
                    <div class="field"><label>Apellidos *</label><input type="text" name="apellidos" value="<?= e($old['apellidos']) ?>" maxlength="100" required></div>
                    <div class="field full"><label>Correo *</label><input type="email" name="correo_reg" value="<?= e($old['correo']) ?>" maxlength="150" required></div>
                    <div class="field"><label>Contraseña *</label><div class="input-wrap"><input id="passwordReg" type="password" name="password_reg" minlength="6" required><button class="password-toggle" type="button" data-target="passwordReg">◉</button></div></div>
                    <div class="field"><label>Confirmar *</label><div class="input-wrap"><input id="passwordConfirm" type="password" name="password_confirm" minlength="6" required><button class="password-toggle" type="button" data-target="passwordConfirm">◉</button></div></div>
                    <div class="field full"><label>Teléfono</label><input type="tel" name="telefono" value="<?= e($old['telefono']) ?>" maxlength="25"></div>
                    <div class="field full"><label>Descripción</label><textarea name="descripcion" maxlength="500"><?= e($old['descripcion']) ?></textarea></div>
                </div>
                <button class="submit" type="submit">Crear mi cuenta</button>
            </form>
        </section>
    </main>
    <footer class="footer">Desarrollado por <a href="https://andresmgc28.github.io/wnt/index.html" target="_blank" rel="noopener noreferrer">The White Night Tech</a></footer>
</div>
<script>
const loginTab=document.getElementById('loginTab'),registerTab=document.getElementById('registerTab'),loginForm=document.getElementById('loginForm'),registerForm=document.getElementById('registerForm');
function show(type){const login=type==='login';loginTab.classList.toggle('active',login);registerTab.classList.toggle('active',!login);loginForm.classList.toggle('hidden',!login);registerForm.classList.toggle('hidden',login)}
loginTab.addEventListener('click',()=>show('login'));registerTab.addEventListener('click',()=>show('register'));
document.querySelectorAll('[data-target]').forEach(b=>b.addEventListener('click',()=>{const i=document.getElementById(b.dataset.target);i.type=i.type==='password'?'text':'password';b.textContent=i.type==='password'?'◉':'⊘'}));
</script>
</body>
</html>
