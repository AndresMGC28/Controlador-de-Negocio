<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Configuración principal
|--------------------------------------------------------------------------
| Proyecto: Controlador de Negocio
| XAMPP: D:\xampp\htdocs\ControladorDeNegocio
*/

const APP_NAME = 'Controlador de Negocio';
const APP_TIMEZONE = 'America/Mexico_City';

date_default_timezone_set(APP_TIMEZONE);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    session_start();
}

$host = 'localhost';
$port = '3306';
$dbname = 'controlador_negocio';
$username = 'root';
$password = '';
$charset = 'utf8mb4';

$dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];

try {
    $pdo = new PDO($dsn, $username, $password, $options);
} catch (PDOException $exception) {
    error_log('Error de conexión: ' . $exception->getMessage());
    http_response_code(500);
    exit('No fue posible conectar con la base de datos. Verifica MySQL y db_config.php.');
}
