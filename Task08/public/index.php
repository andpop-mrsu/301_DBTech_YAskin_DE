<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$pageTitle = 'Врачи клиники';
$flash = get_flash();

// Получение списка врачей и их специализаций
$stmt = $pdo->prepare(
    "SELECT
        e.id,
        e.first_name,
        e.surname,
        e.middle_name,
        e.phone,
        e.email,
        e.status,
        GROUP_CONCAT(s.name, ', ') AS specializations
    FROM employees e
    LEFT JOIN employee_specializations es
        ON es.employee_id = e.id
    LEFT JOIN specializations s
        ON s.id = es.specialization_id
    GROUP BY e.id
    ORDER BY e.surname COLLATE NOCASE, e.first_name COLLATE NOCASE"
);

$stmt->execute();
$doctors = $stmt->fetchAll();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">
    <div>
        <h1>Врачи клиники</h1>
        <p class="subtitle">
            Управление персональными данными, графиком работы
            и оказанными услугами
        </p>
    </div>

    <span class="badge">
        Всего врачей: <?= count($doctors) ?>
    </span>
</section>

<section class="card">

    <?php if (count($doctors) > 0): ?>

        <div class="table-wrap">
            <table class="data-table">

                <thead>
                    <tr>
                        <th>№</th>
                        <th>ФИО врача</th>
                        <th>Специализация</th>
                        <th>Телефон</th>
                        <th>Статус</th>
                        <th>Действия</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($doctors as $index => $doctor): ?>

                        <tr>
                            <td><?= $index + 1 ?></td>

                            <td>
                                <strong>
                                    <?= e($doctor['surname']) ?>
                                    <?= e($doctor['first_name']) ?>
                                    <?= e($doctor['middle_name']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e($doctor['specializations'] ?? 'Не указана') ?>
                            </td>

                            <td>
                                <?= e($doctor['phone']) ?>
                            </td>

                            <td>
                                <?php if ($doctor['status'] === 'working'): ?>

                                    <span class="badge badge-success">
                                        Работает
                                    </span>

                                <?php else: ?>

                                    <span class="badge badge-danger">
                                        Уволен
                                    </span>

                                <?php endif; ?>
                            </td>

                            <td>
                                <div class="actions">

                                    <a
                                        class="btn"
                                        href="doctor_form.php?id=<?= (int) $doctor['id'] ?>"
                                    >
                                        Редактировать
                                    </a>

                                    <a
                                        class="btn btn-danger"
                                        href="doctor_delete.php?id=<?= (int) $doctor['id'] ?>"
                                    >
                                        Удалить
                                    </a>

                                    <a
                                        class="btn btn-secondary"
                                        href="schedule.php?employee_id=<?= (int) $doctor['id'] ?>"
                                    >
                                        График
                                    </a>

                                    <a
                                        class="btn btn-success"
                                        href="services.php?employee_id=<?= (int) $doctor['id'] ?>"
                                    >
                                        Оказанные услуги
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
            <h2>Врачи пока не добавлены</h2>
            <p>Добавьте первого врача в базу данных.</p>
        </div>

    <?php endif; ?>

</section>

<div class="form-actions">

    <a href="doctor_form.php" class="btn btn-success">
        + Добавить врача
    </a>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>