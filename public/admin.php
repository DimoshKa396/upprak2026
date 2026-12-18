<?php
require_once 'config.php';

// Проверка авторизации
$admin_logged = false;
if (isset($_SESSION['admin_logged']) && $_SESSION['admin_logged'] === true) {
    $admin_logged = true;
}

// Обработка входа
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login']) && verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    $password = $_POST['password'] ?? '';
    if ($password === 'admin123') {
        session_regenerate_id(true);
        $_SESSION['admin_logged'] = true;
        $admin_logged = true;
        header("Location: admin.php");
        exit;
    } else {
        $error = "Неверный пароль!";
    }
}

// Выход
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: admin.php");
    exit;
}

// Обработка действий с мероприятиями (только для авторизованных)
$action = $_GET['action'] ?? 'list';
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verifyCSRFToken($_POST['csrf_token'] ?? '')) {
    $error = 'Срок действия формы истёк. Обновите страницу и повторите действие.';
}
if ($admin_logged && !($error && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    // Добавление мероприятия
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_event'])) {
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $event_date = $_POST['event_date'];
        $event_time = $_POST['event_time'];
        $location = trim($_POST['location']);
        $max_capacity = (int)$_POST['max_capacity'];
        $type = trim($_POST['type']);
        $image_url = trim($_POST['image_url']);
        
        if (empty($title) || empty($event_date)) {
            $error = "Заполните обязательные поля (название и дата)";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO events (title, description, event_date, event_time, location, max_capacity, type, image_url) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$title, $description, $event_date, $event_time, $location, $max_capacity, $type, $image_url]);
                $message = "Мероприятие успешно добавлено!";
            } catch(Exception $e) {
                $error = "Ошибка добавления: " . $e->getMessage();
            }
        }
    }
    
    // Редактирование мероприятия
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_event'])) {
        $id = (int)$_POST['id'];
        $title = trim($_POST['title']);
        $description = trim($_POST['description']);
        $event_date = $_POST['event_date'];
        $event_time = $_POST['event_time'];
        $location = trim($_POST['location']);
        $max_capacity = (int)$_POST['max_capacity'];
        $type = trim($_POST['type']);
        $image_url = trim($_POST['image_url']);
        
        if (empty($title) || empty($event_date)) {
            $error = "Заполните обязательные поля";
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE events SET title=?, description=?, event_date=?, event_time=?, location=?, max_capacity=?, type=?, image_url=? WHERE id=?");
                $stmt->execute([$title, $description, $event_date, $event_time, $location, $max_capacity, $type, $image_url, $id]);
                $message = "Мероприятие обновлено!";
            } catch(Exception $e) {
                $error = "Ошибка обновления: " . $e->getMessage();
            }
        }
    }
    
    // Удаление мероприятия
    if (isset($_GET['delete_id'])) {
        $id = (int)$_GET['delete_id'];
        if (isset($_GET['confirm']) && $_GET['confirm'] === 'yes') {
            try {
                $stmt = $pdo->prepare("DELETE FROM events WHERE id=?");
                $stmt->execute([$id]);
                $message = "Мероприятие удалено!";
                header("Location: admin.php?message=deleted");
                exit;
            } catch(Exception $e) {
                $error = "Ошибка удаления: " . $e->getMessage();
            }
        } else {
            echo "<script>if(confirm('Вы уверены, что хотите удалить это мероприятие? Все регистрации будут потеряны!')) window.location.href='?delete_id=$id&confirm=yes'; else window.location.href='?action=list';</script>";
            exit;
        }
    }
    
    // Получение мероприятия для редактирования
    $edit_event = null;
    if (isset($_GET['edit_id'])) {
        $id = (int)$_GET['edit_id'];
        $stmt = $pdo->prepare("SELECT * FROM events WHERE id=?");
        $stmt->execute([$id]);
        $edit_event = $stmt->fetch();
        if (!$edit_event) {
            $error = "Мероприятие не найдено";
        }
    }
    
    // Получение списка мероприятий
    $page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
    $limit = 10;
    $offset = ($page - 1) * $limit;
    
    $total = $pdo->query("SELECT COUNT(*) FROM events")->fetchColumn();
    $total_pages = ceil($total / $limit);
    
    $stmt = $pdo->prepare("SELECT *, (SELECT COUNT(*) FROM registrations WHERE event_id=events.id) as reg_count FROM events ORDER BY event_date ASC, event_time ASC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $events = $stmt->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Админ-панель управления мероприятиями</title>
    <link rel="stylesheet" href="style.min.css">
</head>
<body>
    <div class="container">
        <?php if (!$admin_logged): ?>
            <!-- Форма входа - ПОЛЬЗОВАТЕЛЬ НЕ АВТОРИЗОВАН -->
            <div class="login-container">
                <h2> Вход в административную панель</h2>
                <?php if (isset($error)): ?>
                    <div class="error"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form method="POST">
 <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="login" value="1">
                    <div class="form-group">
                        <label>Пароль администратора:</label>
                        <input type="password" name="password" placeholder="Введите пароль" required>
                    </div>
                    <button type="submit" class="btn">Войти</button>
                </form>
                <a href="index.php" class="btn back-to-site" style="display: inline-block; text-align: center; margin-top: 15px;"> Вернуться на главную страницу</a>
            </div>
        <?php else: ?>
            <!-- Админ-панель - ПОЛЬЗОВАТЕЛЬ АВТОРИЗОВАН -->
            <div class="admin-nav">
                <a href="?action=list" class="<?= $action === 'list' ? 'active' : '' ?>"> Список мероприятий</a>
                <a href="?action=add" class="<?= $action === 'add' ? 'active' : '' ?>"> Добавить мероприятие</a>
                <a href="admin_stats.php"> Статистика</a>
                <a href="index.php" style="background: #27ae60;"> На главную (на сайт)</a>
                <a href="?logout=1" style="background: #c0392b; margin-left: auto;"> Выйти</a>
            </div>

            <?php if ($message): ?>
                <div class="success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <?php if ($action === 'add' || $edit_event): ?>
                <!-- Форма добавления/редактирования -->
                <h2><?= $edit_event ? ' Редактирование мероприятия' : ' Новое мероприятие' ?></h2>
                <form method="POST" class="admin-form" style="max-width: 600px; margin-top: 20px;">
 <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generateCSRFToken(), ENT_QUOTES, 'UTF-8') ?>">
                    <?php if ($edit_event): ?>
                        <input type="hidden" name="edit_event" value="1">
                        <input type="hidden" name="id" value="<?= $edit_event['id'] ?>">
                    <?php else: ?>
                        <input type="hidden" name="add_event" value="1">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label>Название мероприятия *</label>
                        <input type="text" name="title" required value="<?= htmlspecialchars($edit_event['title'] ?? '') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Описание</label>
                        <textarea name="description"><?= htmlspecialchars($edit_event['description'] ?? '') ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Дата *</label>
                        <input type="date" name="event_date" required value="<?= $edit_event['event_date'] ?? '' ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Время</label>
                        <input type="time" name="event_time" value="<?= $edit_event['event_time'] ?? '' ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Место проведения</label>
                        <input type="text" name="location" value="<?= htmlspecialchars($edit_event['location'] ?? '') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label>Максимальное количество мест</label>
                        <input type="number" name="max_capacity" value="<?= $edit_event['max_capacity'] ?? 50 ?>" min="1">
                    </div>
                    
                    <div class="form-group">
                        <label>Тип мероприятия</label>
                        <select name="type">
                            <option value="концерт" <?= (($edit_event['type'] ?? '') == 'концерт') ? 'selected' : '' ?>>Концерт</option>
                            <option value="лекция" <?= (($edit_event['type'] ?? '') == 'лекция') ? 'selected' : '' ?>>Лекция</option>
                            <option value="мастер-класс" <?= (($edit_event['type'] ?? '') == 'мастер-класс') ? 'selected' : '' ?>>Мастер-класс</option>
                            <option value="выставка" <?= (($edit_event['type'] ?? '') == 'выставка') ? 'selected' : '' ?>>Выставка</option>
                            <option value="вебинар" <?= (($edit_event['type'] ?? '') == 'вебинар') ? 'selected' : '' ?>>Вебинар</option>
                            <option value="другое" <?= (($edit_event['type'] ?? '') == 'другое') ? 'selected' : '' ?>>Другое</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>URL изображения (опционально)</label>
                        <input type="url" name="image_url" value="<?= htmlspecialchars($edit_event['image_url'] ?? '') ?>" placeholder="https://...">
                    </div>
                    
                    <button type="submit" class="btn"><?= $edit_event ? 'Сохранить изменения' : 'Добавить мероприятие' ?></button>
                    <a href="?action=list" class="btn" style="background: #95a5a6;">Отмена</a>
                </form>
            <?php else: ?>
                <!-- Список мероприятий -->
                <h2> Управление мероприятиями</h2>
                <div style="margin: 15px 0;">
                    <strong>Всего мероприятий: <?= $total ?></strong>
                </div>
                
                <table class="event-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Название</th>
                            <th>Дата и время</th>
                            <th>Место</th>
                            <th>Макс. мест</th>
                            <th>Регистраций</th>
                            <th>Свободно</th>
                            <th>Действия</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($events as $event): 
                            $available = $event['max_capacity'] - $event['reg_count'];
                        ?>
                        <tr>
                            <td><?= $event['id'] ?></td>
                            <td>
                                <strong><?= htmlspecialchars($event['title']) ?></strong><br>
                                <small><?= htmlspecialchars($event['type']) ?></small>
                            </td>
                            <td><?= date('d.m.Y', strtotime($event['event_date'])) ?><br><?= substr($event['event_time'], 0, 5) ?></td>
                            <td><?= htmlspecialchars($event['location']) ?></td>
                            <td><?= $event['max_capacity'] ?></td>
                            <td><span class="stats-badge"><?= $event['reg_count'] ?></span></td>
                            <td><?= $available ?></td>
                            <td>
                                <a href="?action=edit&edit_id=<?= $event['id'] ?>" class="btn-small btn-edit"> Ред.</a>
                                <a href="?delete_id=<?= $event['id'] ?>" class="btn-small btn-delete" onclick="return confirm('Удалить мероприятие? Все регистрации будут удалены!')"> Удалить</a>
                                <a href="index.php?id=<?= $event['id'] ?>" target="_blank" class="btn-small" style="background: #3498db;"> Смотреть</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($events)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center;">Нет мероприятий. Создайте первое!</td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
                
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?= $i ?>" class="<?= $i == $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>