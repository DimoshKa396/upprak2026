<?php
// config.php - единый файл конфигурации
session_start();

// Проверяем, определены ли уже константы, чтобы избежать ошибок
if (!defined('DB_HOST')) define('DB_HOST', 'MySQL-8.4');
if (!defined('DB_NAME')) define('DB_NAME', 'events_calendar');
if (!defined('DB_USER')) define('DB_USER', 'root');
if (!defined('DB_PASS')) define('DB_PASS', '');
if (!defined('ADMIN_EMAIL')) define('ADMIN_EMAIL', 'dimoshkast@gmail.com');

try {
    $pdo = new PDO("mysql:host=".DB_HOST.";dbname=".DB_NAME.";charset=utf8", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Ошибка БД: ".$e->getMessage());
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
    $a = rand(1,9); $b = rand(1,9);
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