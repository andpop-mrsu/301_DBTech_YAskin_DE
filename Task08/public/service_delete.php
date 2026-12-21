<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$procedureId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($procedureId === false || $procedureId === null || $procedureId <= 0) {
    http_response_code(400);
    exit('Некорректный идентификатор оказанной услуги.');
}

// Получение информации о процедуре
$stmt = $pdo->prepare(
    'SELECT
        pp.id,
        pp.appointment_id,
        pp.employee_id,
        pp.performed_at,
        pp.actual_price,
        s.name AS service_name,
        p.surname AS patient_surname,
        p.first_name AS patient_first_name,
        e.surname AS doctor_surname,
        e.first_name AS doctor_first_name
     FROM performed_procedures pp
     JOIN services s ON s.id = pp.service_id
     JOIN patients p ON p.id = pp.patient_id
     JOIN employees e ON e.id = pp.employee_id
     WHERE pp.id = :id'
);

$stmt->execute(['id' => $procedureId]);

$procedure = $stmt->fetch();

if (!$procedure) {
    http_response_code(404);
    exit('Оказанная услуга не найдена.');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    try {
        $pdo->beginTransaction();

        // Удаление записи об оказанной услуге
        $stmt = $pdo->prepare(
            'DELETE FROM performed_procedures
             WHERE id = :id'
        );

        $stmt->execute(['id' => $procedureId]);

        // Возвращение записи на приём в статус ожидающей
        $stmt = $pdo->prepare(
            "UPDATE appointments
             SET status = 'scheduled'
             WHERE id = :appointment_id
               AND status = 'completed'"
        );

        $stmt->execute([
            'appointment_id' => $procedure['appointment_id']
        ]);

        $pdo->commit();

        set_flash(
            'success',
            'Оказанная услуга удалена. Запись на приём возвращена в ожидающий статус.'
        );

        redirect(
            'services.php?employee_id=' . (int) $procedure['employee_id']
        );
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $errors[] =
            'Не удалось удалить оказанную услугу. '
            . 'Возможно, операция нарушает ограничения базы данных.';
    }
}

$pageTitle = 'Удаление оказанной услуги';
$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">

    <div>

        <h1>Удаление оказанной услуги</h1>

        <p class="subtitle">
            Подтвердите удаление записи из истории услуг.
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

    <div class="card">

        <h2>Информация об услуге</h2>

        <div class="detail-item">

            <strong>Врач:</strong>

            <?= e($procedure['doctor_surname']) ?>
            <?= e($procedure['doctor_first_name']) ?>

        </div>

        <div class="detail-item">

            <strong>Пациент:</strong>

            <?= e($procedure['patient_surname']) ?>
            <?= e($procedure['patient_first_name']) ?>

        </div>

        <div class="detail-item">

            <strong>Название услуги:</strong>

            <?= e($procedure['service_name']) ?>

        </div>

        <div class="detail-item">

            <strong>Дата оказания:</strong>

            <?= e(
                date(
                    'd.m.Y H:i',
                    strtotime($procedure['performed_at'])
                )
            ) ?>

        </div>

        <div class="detail-item">

            <strong>Стоимость:</strong>

            <?= number_format(
                (float) $procedure['actual_price'],
                2,
                ',',
                ' '
            ) ?> ₽

        </div>

    </div>

    <div class="alert warning">

        Внимание! После удаления процедура исчезнет из истории
        оказанных услуг. Связанная запись на приём вернётся
        в статус «Запланирована».

    </div>

    <form
        method="post"
        action="service_delete.php?id=<?= (int) $procedureId ?>"
    >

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
                href="services.php?employee_id=<?= (int) $procedure['employee_id'] ?>"
                class="btn btn-secondary"
            >
                Отмена
            </a>

        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>