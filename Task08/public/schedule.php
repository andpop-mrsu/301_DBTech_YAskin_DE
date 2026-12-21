<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$employeeId = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);

if ($employeeId === false || $employeeId === null || $employeeId <= 0) {
    http_response_code(400);
    exit('Некорректный идентификатор врача.');
}

// Получение информации о враче
$stmt = $pdo->prepare(
    'SELECT id, first_name, surname, middle_name, status
     FROM employees
     WHERE id = :id'
);

$stmt->execute(['id' => $employeeId]);

$doctor = $stmt->fetch();

if (!$doctor) {
    http_response_code(404);
    exit('Врач не найден.');
}

// Получение графика работы
$stmt = $pdo->prepare(
    'SELECT id, day_of_week, start_time, end_time
     FROM doctor_schedule
     WHERE employee_id = :employee_id
     ORDER BY day_of_week, start_time'
);

$stmt->execute(['employee_id' => $employeeId]);

$schedule = $stmt->fetchAll();

$weekdays = [
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота',
    7 => 'Воскресенье'
];

$pageTitle = 'График работы врача';

$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">

    <div>
        <h1>График работы врача</h1>

        <p class="subtitle">
            <?= e($doctor['surname']) ?>
            <?= e($doctor['first_name']) ?>
            <?= e($doctor['middle_name'] ?? '') ?>
        </p>
    </div>

    <span class="badge <?= $doctor['status'] === 'working' ? 'badge-success' : 'badge-danger' ?>">
        <?= $doctor['status'] === 'working' ? 'Работает' : 'Уволен' ?>
    </span>

</section>

<section class="card">

    <div class="page-heading">

        <div>
            <h2>Рабочее расписание</h2>

            <p class="subtitle">
                Время работы врача по дням недели.
            </p>
        </div>

        <a
            href="schedule_form.php?employee_id=<?= (int) $employeeId ?>"
            class="btn btn-success"
        >
            + Добавить запись
        </a>

    </div>

    <?php if ($schedule): ?>

        <div class="table-wrap">

            <table class="data-table">

                <thead>
                    <tr>
                        <th>День недели</th>
                        <th>Начало работы</th>
                        <th>Окончание работы</th>
                        <th>Действия</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($schedule as $item): ?>

                        <tr>

                            <td>
                                <strong>
                                    <?= e($weekdays[(int) $item['day_of_week']] ?? 'Неизвестный день') ?>
                                </strong>
                            </td>

                            <td>
                                <?= e(substr($item['start_time'], 0, 5)) ?>
                            </td>

                            <td>
                                <?= e(substr($item['end_time'], 0, 5)) ?>
                            </td>

                            <td>

                                <div class="actions">

                                    <a
                                        href="schedule_form.php?id=<?= (int) $item['id'] ?>"
                                        class="btn"
                                    >
                                        Редактировать
                                    </a>

                                    <a
                                        href="schedule_delete.php?id=<?= (int) $item['id'] ?>"
                                        class="btn btn-danger"
                                    >
                                        Удалить
                                    </a>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        </div>

    <?php else: ?>

        <div class="empty-state">

            <h2>График пока не заполнен</h2>

            <p>
                Для этого врача ещё не добавлены рабочие дни.
            </p>

        </div>

    <?php endif; ?>

</section>

<div class="form-actions">

    <a href="index.php" class="btn btn-secondary">
        Вернуться к списку врачей
    </a>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>