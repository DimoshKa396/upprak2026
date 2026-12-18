<?php
// config.php - единый файл конфигурации
if (session_status() !== PHP_SESSION_ACTIVE) {
    $secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// Проверяем, определены ли уже константы, чтобы избежать ошибок
// Параметры можно переопределить переменными окружения (Docker/GitHub).
if (!defined('DB_HOST')) define('DB_HOST', getenv('DB_HOST') ?: 'db');
if (!defined('DB_NAME')) define('DB_NAME', getenv('DB_NAME') ?: 'events_calendar');
if (!defined('DB_USER')) define('DB_USER', getenv('DB_USER') ?: 'events_user');
if (!defined('DB_PASS')) define('DB_PASS', getenv('DB_PASS') ?: 'change_me_before_deploying');
if (!defined('ADMIN_EMAIL')) define('ADMIN_EMAIL', 'dimoshkast@gmail.com');

try {
    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    die("Не удалось подключиться к базе данных. Попробуйте позже.");
}

// Функции
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function generateCaptcha() {
    $a = random_int(1,9); $b = random_int(1,9);
    $_SESSION['captcha_result'] = $a + $b;
    return "$a + $b = ?";
}

function verifyCaptcha($answer) {
    return isset($_SESSION['captcha_result']) && (int)$answer === $_SESSION['captcha_result'];
}

function sendEmail($to, $subject, $message) {
    $headers = "MIME-Version: 1.0\r\nContent-type:text/html;charset=UTF-8\r\nFrom: ".ADMIN_EMAIL."\r\n";
    return mail($to, $subject, $message, $headers);
}

function getAvailableSeats($pdo, $eventId) {
    $stmt = $pdo->prepare("SELECT max_capacity FROM events WHERE id=?");
    $stmt->execute([$eventId]);
    $max = $stmt->fetchColumn();
    if(!$max) return 0;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id=?");
    $stmt->execute([$eventId]);
    return $max - $stmt->fetchColumn();
}
?>