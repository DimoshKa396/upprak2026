<?php
require_once 'config.php';

$variant = $_COOKIE['ab_variant'] ?? (rand(0,1) ? 'A' : 'B');
setcookie('ab_variant', $variant, time()+60*60*24*30, '/');

$titles = [
    'A' => 'Календарь мероприятий — расписание событий',
    'B' => 'Календарь мероприятий 2025 — афиша и регистрация онлайн',
];
$descriptions = [
    'A' => 'Календарь мероприятий: просматривайте предстоящие события и регистрируйтесь онлайн.',
    'B' => 'Афиша концертов, лекций и мастер-классов. Смотрите даты и свободные места — регистрируйтесь за 1 минуту!',
];

$pdo->prepare("INSERT INTO ab_stats (variant, page, shown_at) VALUES (?,?,NOW())")
    ->execute([$variant, $_SERVER['REQUEST_URI']]);

return [
    'variant' => $variant,
    'title' => $titles[$variant],
    'description' => $descriptions[$variant],
];