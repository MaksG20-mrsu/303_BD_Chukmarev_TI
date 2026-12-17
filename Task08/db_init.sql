PRAGMA foreign_keys = ON;

-- 1. Таблица сотрудников (мастеров)
CREATE TABLE employees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL,
    position TEXT NOT NULL DEFAULT 'Мастер-приемщик/Механик',
    hire_date TEXT NOT NULL, -- Формат 'YYYY-MM-DD'
    dismissal_date TEXT DEFAULT NULL, -- Если NULL, сотрудник работает
    revenue_share_percent REAL NOT NULL CHECK (revenue_share_percent > 0 AND revenue_share_percent <= 100)
);

-- 2. Таблица клиентов
CREATE TABLE clients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    full_name TEXT NOT NULL,
    phone TEXT NOT NULL UNIQUE,
    car_model TEXT NOT NULL,
    car_plate TEXT NOT NULL
);

-- 3. Справочник услуг
CREATE TABLE services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    duration_minutes INTEGER NOT NULL CHECK (duration_minutes > 0),
    price REAL NOT NULL CHECK (price >= 0)
);

-- 4. Индивидуальный график мастеров
CREATE TABLE master_schedules (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    master_id INTEGER NOT NULL,
    work_date TEXT NOT NULL, -- Формат 'YYYY-MM-DD'
    start_time TEXT NOT NULL, -- Формат 'HH:MM'
    end_time TEXT NOT NULL, -- Формат 'HH:MM'
    FOREIGN KEY (master_id) REFERENCES employees(id) ON DELETE RESTRICT
);

-- 5. Предварительная запись и заказы-наряды
CREATE TABLE appointments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id INTEGER NOT NULL,
    master_id INTEGER NOT NULL,
    appointment_datetime TEXT NOT NULL, -- Формат 'YYYY-MM-DD HH:MM'
    status TEXT NOT NULL CHECK (status IN ('planned', 'in_progress', 'completed', 'cancelled')) DEFAULT 'planned',
    FOREIGN KEY (client_id) REFERENCES clients(id) ON DELETE RESTRICT,
    FOREIGN KEY (master_id) REFERENCES employees(id) ON DELETE RESTRICT
);

-- 6. Услуги, входящие в конкретный заказ-наряд
CREATE TABLE appointment_services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    appointment_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    actual_price REAL NOT NULL CHECK (actual_price >= 0),
    FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT
);

-- 7. Какие услуги умеет оказывать каждый мастер
CREATE TABLE master_services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    master_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    FOREIGN KEY (master_id) REFERENCES employees(id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE RESTRICT,
    UNIQUE (master_id, service_id)
);

--- ТЕСТОВЫЕ ДАННЫЕ ---

-- Заполнение сотрудников (Иван работает, Петр уволен, но его данные и заказы сохранены)
INSERT INTO employees (full_name, position, hire_date, dismissal_date, revenue_share_percent) VALUES
('Иванов Алексей Петрович', 'Старший механик', '2023-01-15', NULL, 35.0),
('Петров Сергей Сергеевич', 'Автоэлектрик', '2022-05-10', '2025-12-31', 30.0),
('Смирнов Дмитрий Андреевич', 'Мастер-универсал', '2024-03-01', NULL, 40.0);

-- Заполнение клиентов
INSERT INTO clients (full_name, phone, car_model, car_plate) VALUES
('Александров Павел', '+7 (999) 111-22-33', 'Toyota Camry', 'А123МР799'),
('Кузнецова Ольга', '+7 (999) 444-55-66', 'Kia Rio', 'В456ОР77'),
('Васильев Игорь', '+7 (999) 777-88-99', 'Skoda Octavia', 'Е789КХ50');

-- Заполнение справочника услуг
INSERT INTO services (name, duration_minutes, price) VALUES
('Диагностика подвески', 30, 1500.0),
('Замена моторного масла', 40, 1000.0),
('Замена тормозных колодок', 60, 2500.0),
('Регулировка сход-развала', 50, 2000.0);

-- График работы мастеров
INSERT INTO master_schedules (master_id, work_date, start_time, end_time) VALUES
(1, '2026-06-01', '09:00', '18:00'),
(2, '2025-10-10', '09:00', '18:00'),
(3, '2026-06-01', '10:00', '19:00');

-- Записи (заказы-наряды)
INSERT INTO appointments (client_id, master_id, appointment_datetime, status) VALUES
(1, 1, '2026-06-01 10:00', 'completed'),
(2, 2, '2025-10-10 11:30', 'completed'), -- Заказ уволенного мастера Петрова (сохранен в истории)
(3, 3, '2026-06-01 14:00', 'planned');

-- Связь заказов с услугами
INSERT INTO appointment_services (appointment_id, service_id, actual_price) VALUES
(1, 1, 1500.0),
(1, 2, 1000.0),
(2, 3, 2500.0),
(3, 4, 2000.0);

-- Тестовые данные
INSERT INTO master_services (master_id, service_id) VALUES
(1, 1), (1, 2), (1, 3),              -- Иванов: диагностика, масло, колодки
(2, 1), (2, 4),                       -- Петров: диагностика, сход-развал
(3, 1), (3, 2), (3, 3), (3, 4);       -- Смирнов: всё