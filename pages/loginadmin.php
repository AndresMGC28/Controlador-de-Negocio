<?php
declare(strict_types=1);

require_once __DIR__ . '/../db_config.php';
require_once __DIR__ . '/../includes/functions.php';

if (!empty($_SESSION['user_id']) && ($_SESSION['user_role'] ?? '') === 'admin') {
    redirect('admin.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verify_csrf();
        $email = strtolower(trim($_POST['correo'] ?? ''));
        $password = $_POST['password'] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            throw new RuntimeException('Ingresa un correo y una contraseña válidos.');
        }

        $stmt = $pdo->prepare(
            "SELECT id, nombres, apellidos, correo, password, role, estado
             FROM users WHERE correo = :correo LIMIT 1"
        );
        $stmt->execute(['correo' => $email]);
        $admin = $stmt->fetch();

        if (!$admin || $admin['role'] !== 'admin' || $admin['estado'] !== 'activo' || !password_verify($password, $admin['password'])) {
            throw new RuntimeException('Las credenciales administrativas son incorrectas.');
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $admin['id'];
        $_SESSION['user_role'] = 'admin';
        $_SESSION['user_nombres'] = $admin['nombres'];
        $_SESSION['user_apellidos'] = $admin['apellidos'];
        $_SESSION['user_correo'] = $admin['correo'];
        $_SESSION['admin_logged'] = true;
        $_SESSION['admin_user'] = $admin['correo'];

        $pdo->prepare('UPDATE users SET ultimo_acceso = NOW() WHERE id = :id')
            ->execute(['id' => (int) $admin['id']]);

        redirect('admin.php');
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        error_log('Login admin: ' . $exception->getMessage());
        $error = 'No fue posible iniciar sesión.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="theme-color" content="#957698">
    <title>Portal administrativo | Controlador de Negocio</title><link rel="icon" href="../img/lg1.png">
    <style>
        :root{--p900:#725775;--p800:#957698;--p600:#aa8bad;--p100:#e6d6e7;--p050:#f5eff6;--white:#fff;--text:#332635;--soft:#756878;--border:rgba(149,118,152,.25);--danger:#9d3f56;--danger-bg:#fff0f3}*{box-sizing:border-box;margin:0;padding:0}body{min-height:100vh;display:grid;place-items:center;padding:25px;background:var(--p050);color:var(--text);font-family:Inter,"Segoe UI",Arial,sans-serif}.card{width:min(880px,100%);min-height:540px;display:grid;grid-template-columns:.86fr 1.14fr;overflow:hidden;border:1px solid var(--border);border-radius:24px;background:var(--white);box-shadow:0 20px 50px rgba(74,48,78,.14)}.left{padding:42px 38px;color:var(--white);background:linear-gradient(160deg,var(--p800),var(--p600));display:flex;flex-direction:column}.brand{display:flex;align-items:center;gap:12px}.brand img{width:56px;height:56px;object-fit:contain;padding:6px;border-radius:15px;background:var(--white)}.brand strong,.brand small{display:block}.brand strong{font-size:.88rem;letter-spacing:.05em}.brand small{margin-top:4px;color:rgba(255,255,255,.72);font-size:.7rem}.copy{margin-top:95px}.copy h1{font-size:clamp(2rem,4vw,3.2rem);line-height:1.03;letter-spacing:-.05em}.copy p{margin-top:18px;color:rgba(255,255,255,.8);font-size:.92rem;line-height:1.65}.right{padding:50px clamp(28px,6vw,68px);display:flex;flex-direction:column;justify-content:center}.right h2{font-size:2rem;letter-spacing:-.04em}.right>p{margin-top:8px;color:var(--soft);font-size:.88rem}.alert{display:flex;gap:9px;margin-top:20px;padding:12px 14px;border:1px solid rgba(157,63,86,.2);border-radius:12px;color:var(--danger);background:var(--danger-bg);font-size:.8rem}.form{margin-top:25px}.field{margin-bottom:16px}.field label{display:block;margin-bottom:7px;font-size:.78rem;font-weight:800}.wrap{position:relative}.field input{width:100%;height:48px;padding:0 43px 0 13px;border:1px solid var(--border);border-radius:12px;outline:none}.field input:focus{border-color:var(--p600);box-shadow:0 0 0 3px rgba(160,128,163,.12)}.toggle{position:absolute;right:7px;top:50%;width:34px;height:34px;transform:translateY(-50%);border:0;border-radius:9px;color:var(--p900);background:transparent;cursor:pointer}.submit{width:100%;height:49px;border:0;border-radius:12px;color:var(--white);background:linear-gradient(135deg,var(--p800),var(--p600));font-weight:850;cursor:pointer}.back{display:block;margin-top:19px;color:var(--p900);text-align:center;text-decoration:none;font-size:.78rem;font-weight:800}@media(max-width:720px){body{padding:0}.card{min-height:100vh;grid-template-columns:1fr;border:0;border-radius:0}.left{min-height:230px;padding:28px 24px}.copy{margin-top:32px}.right{padding:38px 24px}}
    </style>
</head>
<body>
<main class="card">
    <section class="left"><div class="brand"><img src="../img/lg3.png" alt="Logo" onerror="this.style.display='none'"><span><strong>CONTROLADOR DE NEGOCIO</strong><small>Administración inteligente</small></span></div><div class="copy"><h1>Portal administrativo</h1><p>Gestiona usuarios, permisos y el acceso general al sistema.</p></div></section>
    <section class="right"><h2>Iniciar sesión</h2><p>Ingresa las credenciales de una cuenta administradora.</p><?php if ($error): ?><div class="alert"><strong>!</strong><span><?= e($error) ?></span></div><?php endif; ?><form class="form" method="POST"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><div class="field"><label for="correo">Correo administrativo</label><input id="correo" type="email" name="correo" value="<?= e($email) ?>" required autofocus></div><div class="field"><label for="password">Contraseña</label><div class="wrap"><input id="password" type="password" name="password" required><button class="toggle" type="button">◉</button></div></div><button class="submit" type="submit">Entrar al panel</button></form><a class="back" href="../index.php">← Volver al acceso de usuarios</a></section>
</main>
<script>const i=document.getElementById('password'),b=document.querySelector('.toggle');b.addEventListener('click',()=>{i.type=i.type==='password'?'text':'password';b.textContent=i.type==='password'?'◉':'⊘'});</script>
</body>
</html>
