<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$scheduleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($scheduleId === false || $scheduleId === null || $scheduleId <= 0) {
    http_response_code(400);
    exit('Некорректный идентификатор записи графика.');
}

// Получение записи графика
$stmt = $pdo->prepare(
    'SELECT
        ds.id,
        ds.employee_id,
        ds.day_of_week,
        ds.start_time,
        ds.end_time,
        e.first_name,
        e.surname,
        e.middle_name
     FROM doctor_schedule ds
     JOIN employees e ON e.id = ds.employee_id
     WHERE ds.id = :id'
);

$stmt->execute(['id' => $scheduleId]);

$item = $stmt->fetch();

if (!$item) {
    http_response_code(404);
    exit('Запись графика не найдена.');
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

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $stmt = $pdo->prepare(
            'DELETE FROM doctor_schedule
             WHERE id = :id'
        );

        $stmt->execute(['id' => $scheduleId]);

        set_flash('success', 'Запись графика успешно удалена.');

        redirect(
            'schedule.php?employee_id=' . (int) $item['employee_id']
        );
    } catch (PDOException $exception) {
        $errors[] = 'Не удалось удалить запись графика.';
    }
}

$pageTitle = 'Удаление записи графика';
$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">

    <div>
        <h1>Удаление записи графика</h1>

        <p class="subtitle">
            Подтвердите удаление рабочего времени.
        </p>
    </div>

</section>

<div class="form-card">

    <?php if ($errors): ?>

        <div class="alert error">

            <?php foreach ($errors as $error): ?>

                <p><?= e($error) ?></p>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <div class="card">

        <h2>Информация о записи</h2>

        <div class="detail-item">
            <strong>Врач:</strong>

            <?= e($item['surname']) ?>
            <?= e($item['first_name']) ?>
            <?= e($item['middle_name'] ?? '') ?>
        </div>

        <div class="detail-item">
            <strong>День недели:</strong>

            <?= e($weekdays[(int) $item['day_of_week']] ?? 'Неизвестный день') ?>
        </div>

        <div class="detail-item">
            <strong>Время работы:</strong>

            <?= e(substr($item['start_time'], 0, 5)) ?>
            –
            <?= e(substr($item['end_time'], 0, 5)) ?>
        </div>

    </div>

    <p>
        Вы действительно хотите удалить эту запись из графика?
    </p>

    <form method="post" action="schedule_delete.php?id=<?= (int) $scheduleId ?>">

        <input
            type="hidden"
            name="_csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <div class="form-actions">

            <button type="submit" class="btn btn-danger">
                Подтвердить удаление
            </button>

            <a
                href="schedule.php?employee_id=<?= (int) $item['employee_id'] ?>"
                class="btn btn-secondary"
            >
                Отмена
            </a>

        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>