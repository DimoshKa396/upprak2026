<?php
session_start();
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? null) == 443);
$siteBase = rtrim(($isHttps ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost'), '/');
$scriptPath = strtok($_SERVER['SCRIPT_NAME'] ?? '/index.php', '?');
$siteUrl = $siteBase . $scriptPath;
function seoText($value) {
    return trim(preg_replace('/\\s+/u', ' ', strip_tags((string)$value)));
}
function seoLower($value) {
    return function_exists('mb_strtolower') ? mb_strtolower((string)$value, 'UTF-8') : strtolower((string)$value);
}
function seoCut($value, $length) {
    return function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : substr($value, 0, $length);
}

// ---------- КОНФИГУРАЦИЯ ----------
define('DB_HOST', 'MySQL-8.4');
define('DB_NAME', 'events_calendar');
define('DB_USER', 'root');
define('DB_PASS', '');
define('ADMIN_EMAIL', 'dimoshkast@gmail.com');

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

// Обработка AJAX подписки
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    if ($name && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO subscribers (name, email) VALUES (?,?) ON DUPLICATE KEY UPDATE name=?");
            $stmt->execute([$name, $email, $name]);
            echo json_encode(['success'=>true, 'message'=>'Спасибо за подписку!']);
        } catch(Exception $e) { echo json_encode(['success'=>false, 'message'=>'Ошибка БД']); }
    } else { echo json_encode(['success'=>false, 'message'=>'Неверные данные']); }
    exit;
}

// Обработка регистрации
$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $event_id = (int)$_POST['event_id'];
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $captcha = $_POST['captcha'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';
    
    if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) $error = "Неверные имя или email.";
    elseif (!verifyCSRFToken($csrf)) $error = "Ошибка CSRF. Обновите страницу.";
    elseif (!verifyCaptcha($captcha)) $error = "Неверный ответ капчи.";
    else {
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT max_capacity FROM events WHERE id = ? FOR UPDATE");
            $stmt->execute([$event_id]);
            $max = $stmt->fetchColumn();
            if (!$max) throw new Exception("Мероприятие не найдено.");
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM registrations WHERE event_id=?");
            $stmt->execute([$event_id]);
            if ($stmt->fetchColumn() >= $max) throw new Exception("Места закончились.");
            $stmt = $pdo->prepare("SELECT id FROM registrations WHERE event_id=? AND email=?");
            $stmt->execute([$event_id, $email]);
            if ($stmt->fetch()) throw new Exception("Вы уже зарегистрированы.");
            $stmt = $pdo->prepare("INSERT INTO registrations (event_id, name, email, phone) VALUES (?,?,?,?)");
            $stmt->execute([$event_id, $name, $email, $phone]);
            $pdo->commit();
            
            $stmt = $pdo->prepare("SELECT title, event_date, event_time, location FROM events WHERE id=?");
            $stmt->execute([$event_id]);
            $ev = $stmt->fetch();
            $subj = "Подтверждение регистрации: {$ev['title']}";
            $msg = "<h2>Вы зарегистрировались!</h2><p>{$ev['title']}<br>Дата: {$ev['event_date']} {$ev['event_time']}<br>Место: {$ev['location']}</p>";
            sendEmail($email, $subj, $msg);
            $message = "Регистрация успешна! Письмо отправлено на $email.";
        } catch(Exception $e) {
            $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}

// Если передан id мероприятия - показываем детальную страницу
if (isset($_GET['id'])) {
    $event_id = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT *, (SELECT COUNT(*) FROM registrations WHERE event_id=events.id) as registered FROM events WHERE id=?");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch();
    if (!$event) { $error = "Мероприятие не найдено"; $event = null; }
    else {
        $available = $event['max_capacity'] - $event['registered'];
        $isFull = $available <= 0;
        $expired = strtotime($event['event_date']) < time();
        $csrfToken = generateCSRFToken();
        $captchaQuestion = generateCaptcha();
    }
    ?>
    <!DOCTYPE html>
    <html lang="ru">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <?php
        $detailTitle = $event ? seoText($event['title']) . ' — календарь мероприятий' : 'Мероприятие не найдено';
        $detailDescription = $event ? seoCut(seoText($event['description'] ?: ($event['title'] . '. Дата: ' . $event['event_date'] . '. Место: ' . $event['location'])), 155) : 'Запрошенное мероприятие не найдено.';
        $detailCanonical = $siteBase . $scriptPath . '?id=' . (int)$event_id;
        ?>
        <title><?=htmlspecialchars($detailTitle, ENT_QUOTES, 'UTF-8')?></title>
        <meta name="description" content="<?=htmlspecialchars($detailDescription, ENT_QUOTES, 'UTF-8')?>">
        <meta name="robots" content="<?= $event ? 'index,follow' : 'noindex,follow' ?>">
        <link rel="canonical" href="<?=htmlspecialchars($detailCanonical, ENT_QUOTES, 'UTF-8')?>">
        <meta property="og:type" content="event">
        <meta property="og:title" content="<?=htmlspecialchars($detailTitle, ENT_QUOTES, 'UTF-8')?>">
        <meta property="og:description" content="<?=htmlspecialchars($detailDescription, ENT_QUOTES, 'UTF-8')?>">
        <meta property="og:url" content="<?=htmlspecialchars($detailCanonical, ENT_QUOTES, 'UTF-8')?>">
        <meta property="og:site_name" content="Календарь мероприятий">
        <?php if ($event): ?>
        <script type="application/ld+json"><?=json_encode([
            '@context'=>'https://schema.org','@type'=>'Event',
            'name'=>seoText($event['title']),
            'description'=>seoText($event['description']),
            'startDate'=>date('c', strtotime($event['event_date'].' '.($event['event_time'] ?: '00:00:00'))),
            'eventStatus'=>'https://schema.org/EventScheduled',
            'eventAttendanceMode'=>'https://schema.org/OfflineEventAttendanceMode',
            'location'=>['@type'=>'Place','name'=>seoText($event['location'])],
            'url'=>$detailCanonical
        ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
        <?php endif; ?>
        <link rel="stylesheet" href="style.css">
    </head>
    <body>
        <header>
    <div>
        <p class="site-brand">📅 Календарь мероприятий</p>
    </div>
    <div class="header-buttons">
        <a href="admin.php" class="admin-login-btn">🔐 Админ-панель</a>
    </div>
</header>
    <div class="container">
        <nav class="breadcrumbs" aria-label="Хлебные крошки"><a href="index.php">Главная</a><span aria-hidden="true">›</span><span><?=htmlspecialchars($event['title'] ?? 'Мероприятие', ENT_QUOTES, 'UTF-8')?></span></nav>
        <a href="admin.php" style="float: right; background: #667eea; color: white; padding: 8px 16px; border-radius: 8px; text-decoration: none;">🔐 Админ-панель</a>
        <div style="clear: both;"></div>
        <?php if($event): ?>
        <div class="event-detail">
            <h1><?=htmlspecialchars($event['title'])?></h1>
            <p><strong>Дата:</strong> <?=date('d.m.Y', strtotime($event['event_date']))?> в <?=substr($event['event_time'],0,5)?></p>
            <p><strong>Место:</strong> <?=htmlspecialchars($event['location'])?></p>
            <p><strong>Тип:</strong> <?=htmlspecialchars($event['type'])?></p>
            <p><strong>Свободно мест:</strong> <?=$available?> из <?=$event['max_capacity']?></p>
            <div><strong>Описание:</strong><br><?=nl2br(htmlspecialchars($event['description']))?></div>

            <?php if($expired): ?><p class="error">Мероприятие прошло, регистрация закрыта.</p>
            <?php elseif($isFull): ?><p class="error">Все места заняты.</p>
            <?php else: ?>
                <form method="POST" class="registration-form">
                    <input type="hidden" name="register" value="1">
                    <input type="hidden" name="event_id" value="<?=$event_id?>">
                    <input type="hidden" name="csrf_token" value="<?=$csrfToken?>">
                    <h3>Регистрация</h3>
                    <?php if($message): ?><p class="success"><?=htmlspecialchars($message)?></p><?php endif; ?>
                    <?php if($error): ?><p class="error"><?=htmlspecialchars($error)?></p><?php endif; ?>
                    <input type="text" name="name" placeholder="Имя" required>
                    <input type="email" name="email" placeholder="Email" required>
                    <input type="text" name="phone" placeholder="Телефон">
                    <div>Капча: <?=$captchaQuestion?></div>
                    <input type="text" name="captcha" placeholder="Ответ" required>
                    <button type="submit" class="btn">Записаться</button>
                </form>
            <?php endif; ?>
        </div>
        <?php else: ?><p class="error"><?=htmlspecialchars($error)?></p><?php endif; ?>
    </div>
    </body>
    </html>
    <?php
    exit;
}

// ---------- ГЛАВНАЯ СТРАНИЦА (КАЛЕНДАРЬ) ----------
$year = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : date('m');
if($month<1||$month>12) $month=date('m');
$firstDay = mktime(0,0,0,$month,1,$year);
$daysInMonth = date('t',$firstDay);
$startOffset = date('w',$firstDay);
if($startOffset==0) $startOffset=7;

$startDate = "$year-$month-01";
$endDate = "$year-$month-$daysInMonth";
$stmt = $pdo->prepare("SELECT id, title, event_date, event_time, location, type FROM events WHERE event_date BETWEEN ? AND ? ORDER BY event_date");
$stmt->execute([$startDate,$endDate]);
$eventsMonth = $stmt->fetchAll(PDO::FETCH_ASSOC);
$eventsByDay = [];
foreach($eventsMonth as $ev) { $day = (int)date('j',strtotime($ev['event_date'])); $eventsByDay[$day][] = $ev; }

$stmtNear = $pdo->prepare("SELECT id, title, event_date, location, type, max_capacity, (SELECT COUNT(*) FROM registrations WHERE events.id=registrations.event_id) as reg FROM events WHERE event_date >= CURDATE() ORDER BY event_date LIMIT 6");
$stmtNear->execute();
$upcoming = $stmtNear->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php
    $homeTitle = 'Календарь мероприятий — расписание событий';
    $homeDescription = 'Календарь мероприятий: просматривайте предстоящие события, узнавайте даты и места проведения и регистрируйтесь онлайн.';
    $homeCanonical = $siteBase . $scriptPath . '?year=' . (int)$year . '&month=' . (int)$month;
    ?>
    <title><?=htmlspecialchars($homeTitle, ENT_QUOTES, 'UTF-8')?></title>
    <meta name="description" content="<?=htmlspecialchars($homeDescription, ENT_QUOTES, 'UTF-8')?>">
    <meta name="robots" content="index,follow">
    <link rel="canonical" href="<?=htmlspecialchars($homeCanonical, ENT_QUOTES, 'UTF-8')?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?=htmlspecialchars($homeTitle, ENT_QUOTES, 'UTF-8')?>">
    <meta property="og:description" content="<?=htmlspecialchars($homeDescription, ENT_QUOTES, 'UTF-8')?>">
    <meta property="og:url" content="<?=htmlspecialchars($homeCanonical, ENT_QUOTES, 'UTF-8')?>">
    <meta property="og:site_name" content="Календарь мероприятий">
    <script type="application/ld+json"><?=json_encode([
        '@context'=>'https://schema.org','@type'=>'WebSite',
        'name'=>'Календарь мероприятий','url'=>$siteUrl,
        'description'=>$homeDescription,'inLanguage'=>'ru'
    ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
    <link rel="stylesheet" href="style.css">
    <style>
        .header-buttons {
            display: flex;
            gap: 15px;
            align-items: center;
        }
        .admin-login-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 24px;
            border-radius: 30px;
            text-decoration: none;
            font-weight: bold;
            transition: transform 0.2s;
            display: inline-block;
        }
        .admin-login-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(102,126,234,0.4);
        }
    </style>
</head>
<body>
<div class="container">
    <header>
        <div>
            <h1>📅 Календарь мероприятий</h1>
            <p style="color: #718096; margin-top: 5px;">Выбирайте события и регистрируйтесь!</p>
        </div>
        <div class="header-buttons">
            <!-- ВСЕГДА показываем кнопку входа в админку -->
            <a href="admin.php" class="admin-login-btn">🔐 Вход для администратора</a>
        </div>
    </header>

    <div class="month-nav">
        <?php
        $prevM = $month-1; $prevY = $year;
        if($prevM<1){ $prevM=12; $prevY--; }
        $nextM = $month+1; $nextY = $year;
        if($nextM>12){ $nextM=1; $nextY++; }
        ?>
        <a href="?year=<?=$prevY?>&month=<?=$prevM?>">← <?=date('F Y', mktime(0,0,0,$prevM,1,$prevY))?></a>
        <span class="current"><?=date('F Y', mktime(0,0,0,$month,1,$year))?></span>
        <a href="?year=<?=$nextY?>&month=<?=$nextM?>"><?=date('F Y', mktime(0,0,0,$nextM,1,$nextY))?> →</a>
    </div>

    <table class="calendar">
        <thead><tr><th>Пн</th><th>Вт</th><th>Ср</th><th>Чт</th><th>Пт</th><th>Сб</th><th>Вс</th></tr></thead>
        <tbody>
        <?php $day=1; for($i=0;$i<6;$i++): ?>
            <tr>
            <?php for($j=1;$j<=7;$j++): ?>
                <?php if($i==0 && $j<$startOffset): ?>
                    <td class="empty"></td>
                <?php elseif($day>$daysInMonth): ?>
                    <td class="empty"></td>
                <?php else: ?>
                    <td class="calendar-day <?= isset($eventsByDay[$day])?'has-event':'' ?>">
                        <div class="day-number"><?=$day?></div>
                        <?php if(isset($eventsByDay[$day])): ?>
                            <div class="day-events">
                            <?php foreach($eventsByDay[$day] as $ev): ?>
                                <a href="?id=<?=$ev['id']?>"><?=htmlspecialchars($ev['title'])?></a><br>
                            <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                <?php $day++; endif; ?>
            <?php endfor; ?>
            </tr>
            <?php if($day>$daysInMonth) break; ?>
        <?php endfor; ?>
        </tbody>
    </table>

    <section aria-labelledby="upcoming-title">
    <h2 id="upcoming-title">Ближайшие мероприятия</h2>
    <div class="event-filters" role="search" aria-label="Поиск мероприятий">
        <label class="visually-hidden" for="eventSearch">Поиск по названию или месту</label>
        <input type="search" id="eventSearch" placeholder="Поиск по названию или месту">
        <label class="visually-hidden" for="eventType">Тип мероприятия</label>
        <select id="eventType"><option value="">Все типы</option>
        <?php $types = array_values(array_unique(array_filter(array_column($upcoming, 'type')))); sort($types, SORT_STRING); foreach ($types as $type): ?>
            <option value="<?=htmlspecialchars(seoLower($type), ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($type, ENT_QUOTES, 'UTF-8')?></option>
        <?php endforeach; ?>
        </select>
    </div>
    <div class="cards-container">
        <?php foreach($upcoming as $ev): $free = $ev['max_capacity'] - $ev['reg']; ?>
        <article class="event-card" data-search="<?=htmlspecialchars(seoLower($ev['title'].' '.$ev['location']), ENT_QUOTES, 'UTF-8')?>" data-type="<?=htmlspecialchars(seoLower($ev['type']), ENT_QUOTES, 'UTF-8')?>">
            <h3><?=htmlspecialchars($ev['title'])?></h3>
            <p><strong>Дата:</strong> <?=date('d.m.Y', strtotime($ev['event_date']))?></p>
            <p><strong>Место:</strong> <?=htmlspecialchars($ev['location'])?></p>
            <p><strong>Тип:</strong> <?=htmlspecialchars($ev['type'])?></p>
            <p><strong>Свободно:</strong> <?=$free?> из <?=$ev['max_capacity']?></p>
            <a href="?id=<?=$ev['id']?>" class="btn">Подробнее →</a>
        </article>
        <?php endforeach; ?>
        <?php if (empty($upcoming)): ?><p class="empty-events">Пока нет предстоящих мероприятий.</p><?php endif; ?>
    </div>
    </section>

    <div class="subscribe-section">
        <h3>📧 Подписка на анонсы</h3>
        <form id="subscribeForm" style="display: flex; gap: 10px; flex-wrap: wrap; justify-content: center;">
            <input type="text" name="name" placeholder="Имя" required>
            <input type="email" name="email" placeholder="Email" required>
            <button type="submit" class="btn">Подписаться</button>
        </form>
        <div id="subMsg" style="margin-top: 10px;"></div>
    </div>
</div>

<script>
(() => {
    const search = document.getElementById('eventSearch');
    const type = document.getElementById('eventType');
    const cards = Array.from(document.querySelectorAll('.event-card'));
    const applyFilters = () => {
        const query = (search?.value || '').trim().toLocaleLowerCase('ru');
        const selectedType = type?.value || '';
        cards.forEach(card => {
            const matchesText = (card.dataset.search || '').includes(query);
            const matchesType = !selectedType || card.dataset.type === selectedType;
            card.hidden = !(matchesText && matchesType);
        });
    };
    search?.addEventListener('input', applyFilters);
    type?.addEventListener('change', applyFilters);
})();
</script>
<script>
document.getElementById('subscribeForm')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    let formData = new FormData(this);
    let response = await fetch('index.php', { method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'}, body: formData });
    let result = await response.json();
    let msgDiv = document.getElementById('subMsg');
    if(result.success) { 
        msgDiv.innerHTML = '<div style="color: #27ae60; background: white; padding: 10px; border-radius: 8px;">✓ '+result.message+'</div>'; 
        this.reset();
        setTimeout(() => msgDiv.innerHTML = '', 3000);
    } else { 
        msgDiv.innerHTML = '<div style="color: #e74c3c; background: white; padding: 10px; border-radius: 8px;">✗ '+result.message+'</div>';
    }
});
</script>
</body>
</html>