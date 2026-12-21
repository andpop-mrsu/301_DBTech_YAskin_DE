<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$doctorId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($doctorId === false || $doctorId === null || $doctorId <= 0) {
    http_response_code(400);
    exit('Некорректный идентификатор врача.');
}

// Получение информации о враче
$stmt = $pdo->prepare(
    'SELECT id, first_name, surname, middle_name
     FROM employees
     WHERE id = :id'
);

$stmt->execute(['id' => $doctorId]);

$doctor = $stmt->fetch();

if (!$doctor) {
    http_response_code(404);
    exit('Врач не найден.');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        // Проверка наличия записей на приём
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM appointments
             WHERE employee_id = :id'
        );

        $stmt->execute(['id' => $doctorId]);
        $appointmentsCount = (int) $stmt->fetchColumn();

        // Проверка наличия выполненных процедур
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM performed_procedures
             WHERE employee_id = :id'
        );

        $stmt->execute(['id' => $doctorId]);
        $proceduresCount = (int) $stmt->fetchColumn();

        if ($appointmentsCount > 0 || $proceduresCount > 0) {
            $errors[] =
                'Невозможно удалить врача: с ним связаны записи на приём '
                . 'или выполненные процедуры. Историю медицинских услуг '
                . 'нельзя удалять вместе с врачом.';
        } else {
            $pdo->beginTransaction();

            // Удаление связей со специализациями
            $stmt = $pdo->prepare(
                'DELETE FROM employee_specializations
                 WHERE employee_id = :id'
            );

            $stmt->execute(['id' => $doctorId]);

            // Удаление врача
            // График работы удалится автоматически через ON DELETE CASCADE
            $stmt = $pdo->prepare(
                'DELETE FROM employees
                 WHERE id = :id'
            );

            $stmt->execute(['id' => $doctorId]);

            $pdo->commit();

            set_flash('success', 'Врач успешно удалён.');

            redirect('index.php');
        }
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $errors[] = 'Не удалось удалить врача. Проверьте связанные записи.';
    }
}

$pageTitle = 'Удаление врача';
$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">
    <div>
        <h1>Удаление врача</h1>
        <p class="subtitle">
            Подтвердите удаление записи из базы данных.
        </p>
    </div>
</section>

<div class="form-card">

    <?php if ($errors): ?>

        <div class="alert error">

            <strong>Удаление невозможно:</strong>

            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= e($error) ?></li>
                <?php endforeach; ?>
            </ul>

        </div>

    <?php endif; ?>

    <div class="card">

        <h2>Информация о враче</h2>

        <div class="detail-item">
            <strong>ФИО:</strong>

            <?= e($doctor['surname']) ?>
            <?= e($doctor['first_name']) ?>
            <?= e($doctor['middle_name'] ?? '') ?>
        </div>

        <p class="info-text">
            После подтверждения врач будет удалён из базы данных.
            Связанные с ним записи на приём и выполненные процедуры
            сохраняются и не позволяют удалить врача.
        </p>

    </div>

    <form method="post" action="doctor_delete.php?id=<?= (int) $doctorId ?>">

        <input
            type="hidden"
            name="_csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <div class="form-actions">

            <button type="submit" class="btn btn-danger">
                Подтвердить удаление
            </button>

            <a href="index.php" class="btn btn-secondary">
                Отмена
            </a>

        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>