
PRAGMA foreign_keys = ON;

BEGIN TRANSACTION;

-- Удаление старых объектов
DROP TRIGGER IF EXISTS prevent_employee_overlap;
DROP TRIGGER IF EXISTS prevent_employee_overlap_update;
DROP TRIGGER IF EXISTS prevent_dismissed_employee_appointment;
DROP TRIGGER IF EXISTS prevent_dismissed_employee_appointment_update;
DROP TRIGGER IF EXISTS check_performed_procedure;
DROP TRIGGER IF EXISTS set_procedure_completed;

DROP TABLE IF EXISTS performed_procedures;
DROP TABLE IF EXISTS appointments;
DROP TABLE IF EXISTS doctor_schedule;
DROP TABLE IF EXISTS employee_specializations;
DROP TABLE IF EXISTS services;
DROP TABLE IF EXISTS service_categories;
DROP TABLE IF EXISTS patients;
DROP TABLE IF EXISTS specializations;
DROP TABLE IF EXISTS employees;

-- 1. Сотрудники
CREATE TABLE employees (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name TEXT NOT NULL,
    surname TEXT NOT NULL,
    middle_name TEXT,
    phone TEXT NOT NULL UNIQUE,
    email TEXT UNIQUE,
    hire_date TEXT NOT NULL DEFAULT (date('now')),
    dismissal_date TEXT,
    status TEXT NOT NULL DEFAULT 'working'
        CHECK (status IN ('working', 'dismissed')),
    salary_percent REAL NOT NULL
        CHECK (salary_percent >= 0 AND salary_percent <= 100),

    CHECK (
        (status = 'working' AND dismissal_date IS NULL)
        OR
        (status = 'dismissed' AND dismissal_date IS NOT NULL)
    ),

    CHECK (
        dismissal_date IS NULL
        OR dismissal_date >= hire_date
    )
);

-- 2. Специализации
CREATE TABLE specializations (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE
);

-- 3. Специализации сотрудников
CREATE TABLE employee_specializations (
    employee_id INTEGER NOT NULL,
    specialization_id INTEGER NOT NULL,

    PRIMARY KEY (employee_id, specialization_id),

    FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (specialization_id)
        REFERENCES specializations(id)
        ON DELETE RESTRICT
);

-- 4. Пациенты
CREATE TABLE patients (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name TEXT NOT NULL,
    surname TEXT NOT NULL,
    middle_name TEXT,
    phone TEXT NOT NULL UNIQUE,
    email TEXT UNIQUE,
    birth_date TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

-- 5. Категории услуг
CREATE TABLE service_categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    description TEXT
);

-- 6. Услуги
CREATE TABLE services (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,
    name TEXT NOT NULL,
    duration_minutes INTEGER NOT NULL
        CHECK (duration_minutes > 0),
    price REAL NOT NULL
        CHECK (price >= 0),
    is_active INTEGER NOT NULL DEFAULT 1
        CHECK (is_active IN (0, 1)),

    FOREIGN KEY (category_id)
        REFERENCES service_categories(id)
        ON DELETE RESTRICT,

    UNIQUE (category_id, name)
);

-- 7. Записи на приём
CREATE TABLE appointments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    patient_id INTEGER NOT NULL,
    employee_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    start_at TEXT NOT NULL,
    end_at TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'scheduled'
        CHECK (
            status IN (
                'scheduled',
                'completed',
                'cancelled',
                'no_show'
            )
        ),
    notes TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),

    CHECK (end_at > start_at),

    FOREIGN KEY (patient_id)
        REFERENCES patients(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (service_id)
        REFERENCES services(id)
        ON DELETE RESTRICT
);

-- 8. Выполненные процедуры
CREATE TABLE performed_procedures (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    appointment_id INTEGER NOT NULL UNIQUE,
    employee_id INTEGER NOT NULL,
    patient_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,
    performed_at TEXT NOT NULL DEFAULT (datetime('now')),
    actual_price REAL NOT NULL
        CHECK (actual_price >= 0),
    salary_percent REAL NOT NULL
        CHECK (salary_percent >= 0 AND salary_percent <= 100),
    notes TEXT,

    FOREIGN KEY (appointment_id)
        REFERENCES appointments(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (patient_id)
        REFERENCES patients(id)
        ON DELETE RESTRICT,

    FOREIGN KEY (service_id)
        REFERENCES services(id)
        ON DELETE RESTRICT
);

-- Индексы
CREATE INDEX idx_employees_surname
ON employees(surname);

CREATE INDEX idx_appointments_employee_time
ON appointments(employee_id, start_at, end_at);

CREATE INDEX idx_appointments_patient
ON appointments(patient_id);

CREATE INDEX idx_appointments_service
ON appointments(service_id);

CREATE INDEX idx_procedures_employee_date
ON performed_procedures(employee_id, performed_at);

CREATE INDEX idx_procedures_patient
ON performed_procedures(patient_id);

-- Запрет пересечения записей одного врача
CREATE TRIGGER prevent_employee_overlap
BEFORE INSERT ON appointments
WHEN NEW.status = 'scheduled'
BEGIN
    SELECT CASE
        WHEN EXISTS (
            SELECT 1
            FROM appointments a
            WHERE a.employee_id = NEW.employee_id
              AND a.status = 'scheduled'
              AND NEW.start_at < a.end_at
              AND NEW.end_at > a.start_at
        )
        THEN RAISE(
            ABORT,
            'Employee already has an appointment at this time'
        )
    END;
END;

-- Проверка пересечения при изменении записи
CREATE TRIGGER prevent_employee_overlap_update
BEFORE UPDATE OF employee_id, start_at, end_at, status
ON appointments
WHEN NEW.status = 'scheduled'
BEGIN
    SELECT CASE
        WHEN EXISTS (
            SELECT 1
            FROM appointments a
            WHERE a.employee_id = NEW.employee_id
              AND a.id <> NEW.id
              AND a.status = 'scheduled'
              AND NEW.start_at < a.end_at
              AND NEW.end_at > a.start_at
        )
        THEN RAISE(
            ABORT,
            'Employee already has an appointment at this time'
        )
    END;
END;

-- Запрет записи к уволенному врачу
CREATE TRIGGER prevent_dismissed_employee_appointment
BEFORE INSERT ON appointments
WHEN NEW.status = 'scheduled'
BEGIN
    SELECT CASE
        WHEN (
            SELECT status
            FROM employees
            WHERE id = NEW.employee_id
        ) <> 'working'
        THEN RAISE(
            ABORT,
            'Cannot book a dismissed employee'
        )
    END;
END;

-- Проверка статуса врача при изменении записи
CREATE TRIGGER prevent_dismissed_employee_appointment_update
BEFORE UPDATE OF employee_id, status ON appointments
WHEN NEW.status = 'scheduled'
BEGIN
    SELECT CASE
        WHEN (
            SELECT status
            FROM employees
            WHERE id = NEW.employee_id
        ) <> 'working'
        THEN RAISE(
            ABORT,
            'Cannot book a dismissed employee'
        )
    END;
END;

-- Проверка соответствия выполненной процедуры записи
CREATE TRIGGER check_performed_procedure
BEFORE INSERT ON performed_procedures
BEGIN
    SELECT CASE
        WHEN NOT EXISTS (
            SELECT 1
            FROM appointments a
            WHERE a.id = NEW.appointment_id
              AND a.employee_id = NEW.employee_id
              AND a.patient_id = NEW.patient_id
              AND a.service_id = NEW.service_id
              AND a.status = 'scheduled'
        )
        THEN RAISE(
            ABORT,
            'Procedure does not match a scheduled appointment'
        )
    END;
END;

-- Автоматическое изменение статуса после выполнения процедуры
CREATE TRIGGER set_procedure_completed
AFTER INSERT ON performed_procedures
BEGIN
    UPDATE appointments
    SET status = 'completed'
    WHERE id = NEW.appointment_id;
END;

-- Тестовые специализации
INSERT INTO specializations (name) VALUES
('Терапевт'),
('Хирург'),
('Ортодонт'),
('Ортопед'),
('Имплантолог');

-- Тестовые сотрудники
INSERT INTO employees (
    first_name, surname, middle_name,
    phone, email, hire_date, salary_percent
)
VALUES
('Дмитрий', 'Яськин', 'Евгеньевич',
 '+79990000001', 'yaskin@example.com', '2024-01-15', 30),

('Александр', 'Смирнов', 'Иванович',
 '+79990000002', 'smirnov@example.com', '2023-06-01', 35),

('Максим', 'Иванов', 'Сергеевич',
 '+79990000003', 'ivanov@example.com', '2022-03-10', 40),

('Андрей', 'Петров', 'Алексеевич',
 '+79990000004', 'petrov@example.com', '2021-09-20', 32);

-- Уволенный сотрудник
UPDATE employees
SET status = 'dismissed',
    dismissal_date = '2025-12-31'
WHERE id = 4;

-- Связь сотрудников со специализациями
INSERT INTO employee_specializations
(employee_id, specialization_id)
VALUES
(1, 1),
(1, 5),
(2, 2),
(3, 3),
(4, 4);

-- Тестовые пациенты
INSERT INTO patients (
    first_name, surname, middle_name,
    phone, email, birth_date
)
VALUES
('Иван', 'Сидоров', 'Петрович',
 '+79991110001', 'sidorov@example.com', '1990-05-12'),

('Мария', 'Кузнецова', 'Ивановна',
 '+79991110002', 'kuznetsova@example.com', '1985-11-23'),

('Елена', 'Васильева', 'Сергеевна',
 '+79991110003', 'vasilieva@example.com', '2000-02-14'),

('Павел', 'Морозов', 'Андреевич',
 '+79991110004', 'morozov@example.com', '1978-07-30'),

('Анна', 'Попова', 'Дмитриевна',
 '+79991110005', 'popova@example.com', '1995-09-08');

-- Категории услуг
INSERT INTO service_categories (name, description) VALUES
('Имплантация', 'Установка и обслуживание зубных имплантов'),
('Терапевтическая стоматология', 'Лечение зубов и профилактика'),
('Хирургическая стоматология', 'Хирургические стоматологические процедуры');

-- Стоматологические услуги
INSERT INTO services (
    category_id, name, duration_minutes, price
)
VALUES
(1, 'Установка импланта', 120, 45000),
(1, 'Костная пластика', 90, 25000),
(2, 'Лечение кариеса', 60, 5000),
(2, 'Профессиональная чистка', 45, 4000),
(2, 'Лечение пульпита', 90, 9000),
(3, 'Удаление зуба', 45, 6000),
(3, 'Удаление зуба мудрости', 60, 10000);

-- Записи на приём
INSERT INTO appointments (
    patient_id, employee_id, service_id,
    start_at, end_at, status, notes
)
VALUES
(1, 1, 3,
 '2026-01-10 09:00:00',
 '2026-01-10 10:00:00',
 'scheduled', 'Лечение кариеса'),

(2, 2, 6,
 '2026-01-10 10:00:00',
 '2026-01-10 10:45:00',
 'scheduled', 'Плановое удаление'),

(3, 3, 4,
 '2026-01-10 11:00:00',
 '2026-01-10 11:45:00',
 'scheduled', 'Профессиональная чистка'),

(4, 1, 1,
 '2026-01-11 09:00:00',
 '2026-01-11 11:00:00',
 'scheduled', 'Установка импланта'),

(5, 2, 7,
 '2026-01-11 12:00:00',
 '2026-01-11 13:00:00',
 'scheduled', 'Удаление зуба мудрости');

-- Выполненные процедуры
INSERT INTO performed_procedures (
    appointment_id, employee_id, patient_id,
    service_id, performed_at, actual_price,
    salary_percent, notes
)
VALUES
(1, 1, 1, 3,
 '2026-01-10 10:00:00',
 5000, 30, 'Процедура выполнена успешно'),

(2, 2, 2, 6,
 '2026-01-10 10:45:00',
 6000, 35, 'Процедура выполнена успешно'),

(3, 3, 3, 4,
 '2026-01-10 11:45:00',
 4000, 40, 'Процедура выполнена успешно');

COMMIT;
-- 9. График работы врачей
BEGIN TRANSACTION;

DROP TABLE IF EXISTS doctor_schedule;

CREATE TABLE doctor_schedule (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    employee_id INTEGER NOT NULL,
    day_of_week INTEGER NOT NULL
        CHECK (day_of_week BETWEEN 1 AND 7),
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,

    CHECK (start_time < end_time),

    FOREIGN KEY (employee_id)
        REFERENCES employees(id)
        ON DELETE CASCADE,

    UNIQUE (employee_id, day_of_week, start_time)
);

CREATE INDEX idx_doctor_schedule_employee
ON doctor_schedule(employee_id, day_of_week);

INSERT INTO doctor_schedule
(employee_id, day_of_week, start_time, end_time)
VALUES
(1, 1, '09:00', '17:00'),
(1, 2, '09:00', '17:00'),
(1, 3, '09:00', '17:00'),
(2, 1, '10:00', '18:00'),
(2, 3, '10:00', '18:00'),
(2, 5, '10:00', '18:00'),
(3, 2, '09:00', '16:00'),
(3, 4, '09:00', '16:00'),
(4, 1, '09:00', '15:00');

COMMIT;