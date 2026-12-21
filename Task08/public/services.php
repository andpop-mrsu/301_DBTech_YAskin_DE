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

// Получение оказанных услуг
$stmt = $pdo->prepare(
    "SELECT
        pp.id,
        pp.performed_at,
        pp.actual_price,
        pp.salary_percent,
        pp.notes,
        s.name AS service_name,
        p.surname AS patient_surname,
        p.first_name AS patient_first_name,
        p.middle_name AS patient_middle_name
     FROM performed_procedures pp
     JOIN services s
        ON s.id = pp.service_id
     JOIN patients p
        ON p.id = pp.patient_id
     WHERE pp.employee_id = :employee_id
     ORDER BY pp.performed_at DESC, pp.id DESC"
);

$stmt->execute(['employee_id' => $employeeId]);

$procedures = $stmt->fetchAll();

$totalRevenue = 0;

foreach ($procedures as $procedure) {
    $totalRevenue += (float) $procedure['actual_price'];
}

$pageTitle = 'Оказанные услуги';
$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">

    <div>

        <h1>Оказанные услуги</h1>

        <p class="subtitle">

            Врач:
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

            <h2>История оказанных услуг</h2>

            <p class="subtitle">
                Список выполненных стоматологических процедур.
            </p>

        </div>

        <a
            href="service_form.php?employee_id=<?= (int) $employeeId ?>"
            class="btn btn-success"
        >
            + Добавить услугу
        </a>

    </div>

    <?php if ($procedures): ?>

        <div class="table-wrap">

            <table class="data-table">

                <thead>

                    <tr>
                        <th>Дата оказания</th>
                        <th>Услуга</th>
                        <th>Пациент</th>
                        <th>Стоимость</th>
                        <th>Комментарий</th>
                        <th>Действия</th>
                    </tr>

                </thead>

                <tbody>

                    <?php foreach ($procedures as $procedure): ?>

                        <tr>

                            <td>
                                <?= e(
                                    date(
                                        'd.m.Y H:i',
                                        strtotime($procedure['performed_at'])
                                    )
                                ) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e($procedure['service_name']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e($procedure['patient_surname']) ?>
                                <?= e($procedure['patient_first_name']) ?>
                                <?= e($procedure['patient_middle_name'] ?? '') ?>
                            </td>

                            <td>
                                <strong>
                                    <?= number_format(
                                        (float) $procedure['actual_price'],
                                        2,
                                        ',',
                                        ' '
                                    ) ?>
                                    ₽
                                </strong>
                            </td>

                            <td>
                                <?= e($procedure['notes'] ?? '') ?: '—' ?>
                            </td>

                            <td>

                                <div class="actions">

                                    <a
                                        href="service_form.php?id=<?= (int) $procedure['id'] ?>"
                                        class="btn"
                                    >
                                        Редактировать
                                    </a>

                                    <a
                                        href="service_delete.php?id=<?= (int) $procedure['id'] ?>"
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

        <div class="form-actions">

            <span class="badge badge-success">
                Всего процедур: <?= count($procedures) ?>
            </span>

            <span class="badge">
                Общая стоимость:
                <?= number_format($totalRevenue, 2, ',', ' ') ?> ₽
            </span>

        </div>

    <?php else: ?>

        <div class="empty-state">

            <h2>Оказанных услуг пока нет</h2>

            <p>
                Для этого врача ещё не зарегистрированы выполненные процедуры.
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