<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$scheduleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$scheduleId = $scheduleId !== false && $scheduleId !== null && $scheduleId > 0
    ? $scheduleId
    : null;

$employeeId = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);
$employeeId = $employeeId !== false && $employeeId !== null && $employeeId > 0
    ? $employeeId
    : null;

$isEditing = $scheduleId !== null;
$errors = [];

$item = [
    'day_of_week' => '1',
    'start_time' => '09:00',
    'end_time' => '17:00'
];

// При редактировании получаем существующую запись
if ($isEditing) {
    $stmt = $pdo->prepare(
        'SELECT id, employee_id, day_of_week, start_time, end_time
         FROM doctor_schedule
         WHERE id = :id'
    );

    $stmt->execute(['id' => $scheduleId]);

    $existingItem = $stmt->fetch();

    if (!$existingItem) {
        http_response_code(404);
        exit('Запись графика не найдена.');
    }

    $employeeId = (int) $existingItem['employee_id'];
    $item = $existingItem;
}

// Проверяем существование врача
if ($employeeId === null) {
    http_response_code(400);
    exit('Не указан врач.');
}

$stmt = $pdo->prepare(
    'SELECT id, first_name, surname, middle_name
     FROM employees
     WHERE id = :id'
);

$stmt->execute(['id' => $employeeId]);

$doctor = $stmt->fetch();

if (!$doctor) {
    http_response_code(404);
    exit('Врач не найден.');
}

$weekdays = [
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота',
    7 => 'Воскресенье'
];

// Обработка формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $item['day_of_week'] = trim($_POST['day_of_week'] ?? '');
    $item['start_time'] = trim($_POST['start_time'] ?? '');
    $item['end_time'] = trim($_POST['end_time'] ?? '');

    // Проверка дня недели
    if (
        !ctype_digit($item['day_of_week'])
        || (int) $item['day_of_week'] < 1
        || (int) $item['day_of_week'] > 7
    ) {
        $errors[] = 'Выберите корректный день недели.';
    }

    // Проверка времени
    $timePattern = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/';

    if (!preg_match($timePattern, $item['start_time'])) {
        $errors[] = 'Укажите корректное время начала работы.';
    }

    if (!preg_match($timePattern, $item['end_time'])) {
        $errors[] = 'Укажите корректное время окончания работы.';
    }

    if (
        preg_match($timePattern, $item['start_time'])
        && preg_match($timePattern, $item['end_time'])
        && $item['start_time'] >= $item['end_time']
    ) {
        $errors[] = 'Время окончания должно быть позже времени начала.';
    }

    // Проверка пересечения рабочих интервалов
    if (!$errors) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM doctor_schedule
             WHERE employee_id = :employee_id
               AND day_of_week = :day_of_week
               AND start_time < :end_time
               AND end_time > :start_time
               AND (:schedule_id IS NULL OR id <> :schedule_id)'
        );

        $stmt->execute([
            'employee_id' => $employeeId,
            'day_of_week' => (int) $item['day_of_week'],
            'start_time' => $item['start_time'],
            'end_time' => $item['end_time'],
            'schedule_id' => $scheduleId
        ]);

        if ((int) $stmt->fetchColumn() > 0) {
            $errors[] =
                'Этот рабочий интервал пересекается с другой записью '
                . 'в выбранный день.';
        }
    }

    // Сохранение записи
    if (!$errors) {
        try {
            $pdo->beginTransaction();

            if ($isEditing) {
                $stmt = $pdo->prepare(
                    'UPDATE doctor_schedule
                     SET day_of_week = :day_of_week,
                         start_time = :start_time,
                         end_time = :end_time
                     WHERE id = :id
                       AND employee_id = :employee_id'
                );

                $stmt->execute([
                    'day_of_week' => (int) $item['day_of_week'],
                    'start_time' => $item['start_time'],
                    'end_time' => $item['end_time'],
                    'id' => $scheduleId,
                    'employee_id' => $employeeId
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO doctor_schedule (
                        employee_id,
                        day_of_week,
                        start_time,
                        end_time
                     ) VALUES (
                        :employee_id,
                        :day_of_week,
                        :start_time,
                        :end_time
                     )'
                );

                $stmt->execute([
                    'employee_id' => $employeeId,
                    'day_of_week' => (int) $item['day_of_week'],
                    'start_time' => $item['start_time'],
                    'end_time' => $item['end_time']
                ]);
            }

            $pdo->commit();

            set_flash(
                'success',
                $isEditing
                    ? 'График работы успешно обновлён.'
                    : 'Рабочее время успешно добавлено.'
            );

            redirect('schedule.php?employee_id=' . $employeeId);
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Не удалось сохранить график. Проверьте введённые данные.';
        }
    }
}

$pageTitle = $isEditing
    ? 'Редактирование графика'
    : 'Добавление рабочего времени';

$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">

    <div>

        <h1>
            <?= $isEditing ? 'Редактирование графика' : 'Добавление рабочего времени' ?>
        </h1>

        <p class="subtitle">

            Врач:
            <?= e($doctor['surname']) ?>
            <?= e($doctor['first_name']) ?>
            <?= e($doctor['middle_name'] ?? '') ?>

        </p>

    </div>

</section>

<div class="form-card">

    <?php if ($errors): ?>

        <div class="alert error">

            <strong>Обнаружены ошибки:</strong>

            <ul>

                <?php foreach ($errors as $error): ?>

                    <li><?= e($error) ?></li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <form
        method="post"
        action="schedule_form.php<?= $isEditing
            ? '?id=' . $scheduleId
            : '?employee_id=' . $employeeId ?>"
    >

        <input
            type="hidden"
            name="_csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <div class="form-group">

            <label for="day_of_week">День недели *</label>

            <select id="day_of_week" name="day_of_week" required>

                <?php foreach ($weekdays as $number => $day): ?>

                    <option
                        value="<?= $number ?>"
                        <?= (int) $item['day_of_week'] === $number
                            ? 'selected'
                            : '' ?>
                    >
                        <?= e($day) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="form-group">

            <label for="start_time">Начало работы *</label>

            <input
                type="time"
                id="start_time"
                name="start_time"
                value="<?= e(substr($item['start_time'], 0, 5)) ?>"
                required
            >

        </div>

        <div class="form-group">

            <label for="end_time">Окончание работы *</label>

            <input
                type="time"
                id="end_time"
                name="end_time"
                value="<?= e(substr($item['end_time'], 0, 5)) ?>"
                required
            >

        </div>

        <p class="info-text">
            Время окончания должно быть позже времени начала.
            Пересекающиеся рабочие интервалы одного врача запрещены.
        </p>

        <div class="form-actions">

            <button type="submit" class="btn btn-success">

                <?= $isEditing
                    ? 'Сохранить изменения'
                    : 'Добавить рабочее время' ?>

            </button>

            <a
                href="schedule.php?employee_id=<?= $employeeId ?>"
                class="btn btn-secondary"
            >
                Отмена
            </a>

        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>