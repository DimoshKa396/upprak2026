#!/usr/bin/env php
<?php
require_once 'index.php'; // подключаем конфиг и функции
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$events = $pdo->prepare("SELECT id, title, event_date, event_time, location FROM events WHERE event_date=?");
$events->execute([$tomorrow]);
foreach($events as $event) {
    $regs = $pdo->prepare("SELECT name, email FROM registrations WHERE event_id=?");
    $regs->execute([$event['id']]);
    foreach($regs as $reg) {
        $subj = "Напоминание: мероприятие завтра!";
        $msg = "<h2>Уважаемый(ая) {$reg['name']}!</h2><p>Завтра состоится: {$event['title']}<br>Дата: {$event['event_date']} {$event['event_time']}<br>Место: {$event['location']}</p>";
        sendEmail($reg['email'], $subj, $msg);
    }
}
echo "Напоминания отправлены.\n";