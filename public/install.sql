-- install.sql (обновлённая версия)
CREATE DATABASE IF NOT EXISTS events_calendar;
USE events_calendar;

-- Таблица мероприятий (расширенная)
CREATE TABLE events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    event_date DATE NOT NULL,
    event_time TIME,
    location VARCHAR(255),
    max_capacity INT NOT NULL DEFAULT 50,
    type VARCHAR(100),
    image_url VARCHAR(500),  -- ссылка на картинку мероприятия
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Таблица регистраций
CREATE TABLE registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL,
    phone VARCHAR(50),
    registered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    UNIQUE KEY unique_registration (event_id, email)
);

-- Таблица подписчиков
CREATE TABLE subscribers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL UNIQUE,
    name VARCHAR(255),
    subscribed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Администратор (простая таблица для будущего расширения)
CREATE TABLE admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Вставляем тестового админа (пароль: admin123)
INSERT INTO admins (username, password_hash) VALUES 
('admin', '1111qwer'); -- Замените на реальный хеш из PHP-скрипта ниже

-- Тестовые мероприятия
INSERT INTO events (title, description, event_date, event_time, location, max_capacity, type, image_url) VALUES
('Концерт рок-группы', 'Выступление известной группы с мировым туром', CURDATE() + INTERVAL 5 DAY, '19:00:00', 'ДК "Мир"', 100, 'концерт', 'https://via.placeholder.com/300x200?text=Concert'),
('Лекция по ИИ', 'Современные подходы к нейросетям и машинному обучению', CURDATE() + INTERVAL 10 DAY, '15:00:00', 'Библиотека им. Ленина', 30, 'лекция', 'https://via.placeholder.com/300x200?text=AI'),
('Мастер-класс по кулинарии', 'Приготовим настоящую итальянскую пиццу', CURDATE() + INTERVAL 2 DAY, '12:00:00', 'Кулинарная студия "Вкус"', 15, 'мастер-класс', 'https://via.placeholder.com/300x200?text=Cooking');

-- Таблица для A/B-тестирования title/description
CREATE TABLE ab_stats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    variant CHAR(1) NOT NULL,
    page VARCHAR(255),
    clicked TINYINT DEFAULT 0,
    shown_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);