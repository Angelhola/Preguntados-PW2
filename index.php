<?php
use app\Configuration;

session_start();
ini_set('display_errors', 1);
error_reporting(E_ALL & ~E_DEPRECATED);
define('BASE_URL', rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/');
// No cachear páginas y proteger rutas privadas
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$ctrlActual   = strtolower($_GET['controller'] ?? 'login');
$metodoActual = strtolower($_GET['method'] ?? 'inicio');
$rutasPublicas = [
    'login' => ['inicio', 'show', 'login', 'register', 'registrar',
        'verificar', 'verificardisponibilidad', 'logout']
];
$esPublica = isset($rutasPublicas[$ctrlActual])
    && in_array($metodoActual, $rutasPublicas[$ctrlActual], true);

if (!$esPublica && empty($_SESSION['usuario_id'])) {
    header('Location: ' . BASE_URL . 'login/show');
    exit;
}
require_once("app/Configuration.php");

$configuration = new Configuration();
$router = $configuration->getRouter();

$router->dispatch(
    Request::get("controller", "login"),
    Request::get("method", "inicio")
);