<?php
session_start();
require_once 'index.php'; // используем ту же конфигурацию

define('ADMIN_PASS', 'admin123'); // пароль для входа
if (!isset($_SESSION['admin_logged']) || $_SESSION['admin_logged'] !== true) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['password'] === ADMIN_PASS) {
        $_SESSION['admin_logged'] = true;
    } else {
        echo '<form method="POST"><input type="password" name="password" placeholder="Пароль"><button>Войти</button></form>';
        exit;
    }
}

// Экспорт CSV
if (isset($_GET['export'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="events_stats.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID','Название','Тип','Дата','Макс.мест','Записано','Свободно']);
    $rows = $pdo->query("SELECT e.id, e.title, e.type, e.event_date, e.max_capacity, COUNT(r.id) as reg FROM events e LEFT JOIN registrations r ON e.id=r.event_id GROUP BY e.id ORDER BY e.event_date");
    foreach($rows as $row) {
        fputcsv($out, [$row['id'], $row['title'], $row['type'], $row['event_date'], $row['max_capacity'], $row['reg'], $row['max_capacity']-$row['reg']]);
    }
    fclose($out);
    exit;
}

// Популярные типы
$typeStats = $pdo->query("SELECT e.type, COUNT(DISTINCT e.id) as cnt_events, COUNT(r.id) as total_reg FROM events e LEFT JOIN registrations r ON e.id=r.event_id GROUP BY e.type ORDER BY total_reg DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><title>Статистика мероприятий</title><link rel="stylesheet" href="style.css"></head>
<body>
<div class="container">
    <h1>Статистика</h1>
    <p><a href="?export=1" class="btn">📥 CSV-отчёт</a> | <a href="index.php">На главную</a></p>
    <h2>Регистрации по мероприятиям</h2>
    <table border="1">
        <tr><th>Название</th><th>Тип</th><th>Дата</th><th>Макс.мест</th><th>Записано</th><th>Свободно</th></tr>
        <?php $rows = $pdo->query("SELECT e.title, e.type, e.event_date, e.max_capacity, COUNT(r.id) as reg FROM events e LEFT JOIN registrations r ON e.id=r.event_id GROUP BY e.id ORDER BY e.event_date"); ?>
        <?php foreach($rows as $row): $free = $row['max_capacity'] - $row['reg']; ?>
        <tr><td><?=htmlspecialchars($row['title'])?></td><td><?=$row['type']?></td><td><?=$row['event_date']?></td><td><?=$row['max_capacity']?></td><td><?=$row['reg']?></td><td><?=$free?></td></tr>
        <?php endforeach; ?>
    </table>
    <h2>Популярность по типам</h2>
    <table border="1"><tr><th>Тип</th><th>Кол-во мероприятий</th><th>Всего регистраций</th></tr>
    <?php foreach($typeStats as $ts): ?>
    <tr><td><?=htmlspecialchars($ts['type'])?></td><td><?=$ts['cnt_events']?></td><td><?=$ts['total_reg']?></td></tr>
    <?php endforeach; ?>
    </table>
</div>
</body>
</html>