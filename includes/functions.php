<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) || !hash_equals(csrf_token(), $token)) {
        throw new RuntimeException('La sesión del formulario venció. Recarga la página.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

    return is_array($flash) ? $flash : null;
}

function current_user(PDO $pdo): array|false
{
    if (empty($_SESSION['user_id'])) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT id, nombres, apellidos, correo, telefono, descripcion,
                profile_image, role, estado, ultimo_acceso, created_at
         FROM users
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => (int) $_SESSION['user_id']]);

    return $stmt->fetch();
}

function money(float|int|string|null $amount): string
{
    return '$' . number_format((float) $amount, 2, '.', ',');
}

function format_date(?string $date, string $fallback = 'Sin fecha'): string
{
    if (!$date) {
        return $fallback;
    }

    $timestamp = strtotime($date);
    return $timestamp ? date('d/m/Y', $timestamp) : $fallback;
}

function format_datetime(?string $date, string $fallback = 'Sin fecha'): string
{
    if (!$date) {
        return $fallback;
    }

    $timestamp = strtotime($date);
    return $timestamp ? date('d/m/Y H:i', $timestamp) : $fallback;
}

function project_status_label(string $status): string
{
    return [
        'recibido' => 'Recibido',
        'planificado' => 'Planificado',
        'en_proceso' => 'En proceso',
        'pausado' => 'Pausado',
        'completado' => 'Completado',
        'cancelado' => 'Cancelado',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function task_status_label(string $status): string
{
    return [
        'pendiente' => 'Pendiente',
        'en_proceso' => 'En proceso',
        'completada' => 'Completada',
        'cancelada' => 'Cancelada',
    ][$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function priority_label(string $priority): string
{
    return [
        'baja' => 'Baja',
        'media' => 'Media',
        'alta' => 'Alta',
        'urgente' => 'Urgente',
    ][$priority] ?? ucfirst($priority);
}

function payment_status(float $total, float $paid): string
{
    if ($paid <= 0) {
        return 'pendiente';
    }

    if ($paid + 0.009 < $total) {
        return 'parcial';
    }

    return 'pagado';
}

function payment_status_label(string $status): string
{
    return [
        'pendiente' => 'Pendiente',
        'parcial' => 'Pago parcial',
        'pagado' => 'Pagado',
    ][$status] ?? ucfirst($status);
}

function project_log(
    PDO $pdo,
    int $projectId,
    int $userId,
    string $type,
    string $description
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO historial_proyectos
            (proyecto_id, usuario_id, tipo, descripcion)
         VALUES
            (:proyecto_id, :usuario_id, :tipo, :descripcion)'
    );
    $stmt->execute([
        'proyecto_id' => $projectId,
        'usuario_id' => $userId,
        'tipo' => $type,
        'descripcion' => $description,
    ]);
}

function first_letters(string $firstName, string $lastName): string
{
    $first = trim($firstName);
    $last = trim($lastName);

    $a = $first !== ''
        ? (function_exists('mb_substr') ? mb_substr($first, 0, 1, 'UTF-8') : substr($first, 0, 1))
        : '';
    $b = $last !== ''
        ? (function_exists('mb_substr') ? mb_substr($last, 0, 1, 'UTF-8') : substr($last, 0, 1))
        : '';

    $result = $a . $b;
    return function_exists('mb_strtoupper')
        ? mb_strtoupper($result, 'UTF-8')
        : strtoupper($result);
}

function avatar_url(array $user): ?string
{
    $filename = basename((string) ($user['profile_image'] ?? ''));

    if ($filename === '') {
        return null;
    }

    $absolute = __DIR__ . '/../uploads/avatars/' . $filename;
    return is_file($absolute)
        ? '../uploads/avatars/' . rawurlencode($filename)
        : null;
}

function valid_phone(string $phone): bool
{
    return $phone === '' || (bool) preg_match('/^[0-9+\s().-]{7,25}$/', $phone);
}

function valid_name(string $name, int $max = 120): bool
{
    $length = function_exists('mb_strlen')
        ? mb_strlen($name, 'UTF-8')
        : strlen($name);

    return $length >= 2
        && $length <= $max
        && (bool) preg_match("/^[\p{L}\s'.-]+$/u", $name);
}

function text_length(string $value): int
{
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : strlen($value);
}

function excerpt(?string $value, int $limit = 80): string
{
    $value = trim((string) $value);

    if ($value === '') {
        return 'Sin información';
    }

    if (text_length($value) <= $limit) {
        return $value;
    }

    $short = function_exists('mb_substr')
        ? mb_substr($value, 0, $limit, 'UTF-8')
        : substr($value, 0, $limit);

    return rtrim($short) . '…';
}
