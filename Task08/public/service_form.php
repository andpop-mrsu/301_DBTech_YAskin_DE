<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$procedureId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$procedureId = $procedureId !== false && $procedureId !== null && $procedureId > 0
    ? $procedureId
    : null;

$employeeId = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);
$employeeId = $employeeId !== false && $employeeId !== null && $employeeId > 0
    ? $employeeId
    : null;

$isEditing = $procedureId !== null;
$errors = [];

$procedure = [
    'performed_at' => date('Y-m-d\TH:i'),
    'actual_price' => '',
    'salary_percent' => '',
    'notes' => ''
];

$appointmentId = null;
$appointmentInfo = null;

// При редактировании получаем существующую процедуру
if ($isEditing) {
    $stmt = $pdo->prepare(
        'SELECT
            pp.*,
            e.first_name,
            e.surname,
            s.name AS service_name,
            p.first_name AS patient_first_name,
            p.surname AS patient_surname
         FROM performed_procedures pp
         JOIN employees e ON e.id = pp.employee_id
         JOIN services s ON s.id = pp.service_id
         JOIN patients p ON p.id = pp.patient_id
         WHERE pp.id = :id'
    );

    $stmt->execute(['id' => $procedureId]);

    $existingProcedure = $stmt->fetch();

    if (!$existingProcedure) {
        http_response_code(404);
        exit('Оказанная услуга не найдена.');
    }

    $employeeId = (int) $existingProcedure['employee_id'];

    $procedure = [
        'performed_at' => date(
            'Y-m-d\TH:i',
            strtotime($existingProcedure['performed_at'])
        ),
        'actual_price' => (string) $existingProcedure['actual_price'],
        'salary_percent' => (string) $existingProcedure['salary_percent'],
        'notes' => $existingProcedure['notes'] ?? ''
    ];

    $appointmentInfo = $existingProcedure;
    $appointmentId = (int) $existingProcedure['appointment_id'];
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

// Получаем доступные записи на приём
if (!$isEditing) {
    $stmt = $pdo->prepare(
        "SELECT
            a.id,
            a.start_at,
            p.surname AS patient_surname,
            p.first_name AS patient_first_name,
            s.name AS service_name
         FROM appointments a
         JOIN patients p ON p.id = a.patient_id
         JOIN services s ON s.id = a.service_id
         WHERE a.employee_id = :employee_id
           AND a.status = 'scheduled'
           AND NOT EXISTS (
               SELECT 1
               FROM performed_procedures pp
               WHERE pp.appointment_id = a.id
           )
         ORDER BY a.start_at"
    );

    $stmt->execute(['employee_id' => $employeeId]);

    $availableAppointments = $stmt->fetchAll();
} else {
    $availableAppointments = [];
}

// Обработка формы
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $procedure['performed_at'] = trim($_POST['performed_at'] ?? '');
    $procedure['actual_price'] = trim($_POST['actual_price'] ?? '');
    $procedure['salary_percent'] = trim($_POST['salary_percent'] ?? '');
    $procedure['notes'] = trim($_POST['notes'] ?? '');

    if (!$isEditing) {
        $appointmentId = filter_input(
            INPUT_POST,
            'appointment_id',
            FILTER_VALIDATE_INT
        );

        if (
            $appointmentId === false
            || $appointmentId === null
            || $appointmentId <= 0
        ) {
            $errors[] = 'Выберите запись на приём.';
        }
    }

    // Проверка даты и времени
    $performedDate = DateTime::createFromFormat(
        '!Y-m-d\TH:i',
        $procedure['performed_at']
    );

    if (
        !$performedDate
        || $performedDate->format('Y-m-d\TH:i') !== $procedure['performed_at']
    ) {
        $errors[] = 'Укажите корректные дату и время оказания услуги.';
    }

    // Проверка стоимости
    if (
        !is_numeric($procedure['actual_price'])
        || (float) $procedure['actual_price'] < 0
    ) {
        $errors[] = 'Стоимость услуги должна быть неотрицательным числом.';
    }

    // Проверка процента зарплаты
    if (
        !is_numeric($procedure['salary_percent'])
        || (float) $procedure['salary_percent'] < 0
        || (float) $procedure['salary_percent'] > 100
    ) {
        $errors[] = 'Процент зарплаты должен быть от 0 до 100.';
    }

    // Проверяем запись на приём перед добавлением процедуры
    if (!$isEditing && !$errors) {
        $stmt = $pdo->prepare(
            "SELECT
                a.id,
                a.employee_id,
                a.patient_id,
                a.service_id
             FROM appointments a
             WHERE a.id = :id
               AND a.employee_id = :employee_id
               AND a.status = 'scheduled'
               AND NOT EXISTS (
                   SELECT 1
                   FROM performed_procedures pp
                   WHERE pp.appointment_id = a.id
               )"
        );

        $stmt->execute([
            'id' => $appointmentId,
            'employee_id' => $employeeId
        ]);

        $appointmentInfo = $stmt->fetch();

        if (!$appointmentInfo) {
            $errors[] =
                'Выбранная запись недоступна для регистрации процедуры. '
                . 'Возможно, она уже выполнена или принадлежит другому врачу.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            if ($isEditing) {
                // При редактировании изменяются только данные процедуры.
                // Врач, пациент, услуга и запись на приём сохраняются.
                $stmt = $pdo->prepare(
                    'UPDATE performed_procedures SET
                        performed_at = :performed_at,
                        actual_price = :actual_price,
                        salary_percent = :salary_percent,
                        notes = :notes
                     WHERE id = :id
                       AND employee_id = :employee_id'
                );

                $stmt->execute([
                    'performed_at' => $performedDate->format('Y-m-d H:i:s'),
                    'actual_price' => (float) $procedure['actual_price'],
                    'salary_percent' => (float) $procedure['salary_percent'],
                    'notes' => $procedure['notes'] ?: null,
                    'id' => $procedureId,
                    'employee_id' => $employeeId
                ]);
            } else {
                // Данные врача, пациента и услуги берём из записи на приём
                $stmt = $pdo->prepare(
                    'INSERT INTO performed_procedures (
                        appointment_id,
                        employee_id,
                        patient_id,
                        service_id,
                        performed_at,
                        actual_price,
                        salary_percent,
                        notes
                    ) VALUES (
                        :appointment_id,
                        :employee_id,
                        :patient_id,
                        :service_id,
                        :performed_at,
                        :actual_price,
                        :salary_percent,
                        :notes
                    )'
                );

                $stmt->execute([
                    'appointment_id' => $appointmentInfo['id'],
                    'employee_id' => $appointmentInfo['employee_id'],
                    'patient_id' => $appointmentInfo['patient_id'],
                    'service_id' => $appointmentInfo['service_id'],
                    'performed_at' => $performedDate->format('Y-m-d H:i:s'),
                    'actual_price' => (float) $procedure['actual_price'],
                    'salary_percent' => (float) $procedure['salary_percent'],
                    'notes' => $procedure['notes'] ?: null
                ]);
            }

            $pdo->commit();

            set_flash(
                'success',
                $isEditing
                    ? 'Данные оказанной услуги успешно обновлены.'
                    : 'Оказанная услуга успешно добавлена.'
            );

            redirect('services.php?employee_id=' . $employeeId);
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] =
                'Не удалось сохранить услугу. Проверьте данные записи на приём.';
        }
    }
}

$pageTitle = $isEditing
    ? 'Редактирование оказанной услуги'
    : 'Добавление оказанной услуги';

$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">

    <div>

        <h1>
            <?= $isEditing
                ? 'Редактирование оказанной услуги'
                : 'Добавление оказанной услуги' ?>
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
        action="service_form.php<?= $isEditing
            ? '?id=' . $procedureId
            : '?employee_id=' . $employeeId ?>"
    >

        <input
            type="hidden"
            name="_csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <?php if ($isEditing): ?>

            <div class="card">

                <h2>Информация об услуге</h2>

                <div class="detail-item">
                    <strong>Название услуги:</strong>

                    <?= e($appointmentInfo['service_name']) ?>
                </div>

                <div class="detail-item">
                    <strong>Пациент:</strong>

                    <?= e($appointmentInfo['patient_surname']) ?>
                    <?= e($appointmentInfo['patient_first_name']) ?>
                </div>

                <p class="info-text">
                    Сведения о враче, пациенте и услуге нельзя изменить
                    при редактировании процедуры.
                </p>

            </div>

        <?php else: ?>

            <div class="form-group">

                <label for="appointment_id">
                    Запись на приём *
                </label>

                <select
                    id="appointment_id"
                    name="appointment_id"
                    required
                >

                    <option value="">Выберите запись</option>

                    <?php foreach ($availableAppointments as $appointment): ?>

                        <option
                            value="<?= (int) $appointment['id'] ?>"
                            <?= isset($appointmentId)
                                && (int) $appointmentId === (int) $appointment['id']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= e($appointment['start_at']) ?>
                            —
                            <?= e($appointment['service_name']) ?>
                            —
                            <?= e($appointment['patient_surname']) ?>
                            <?= e($appointment['patient_first_name']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <?php if (!$availableAppointments): ?>

                    <span class="info-text">
                        У этого врача нет доступных записей на приём,
                        для которых ещё не зарегистрирована выполненная процедура.
                    </span>

                <?php endif; ?>

            </div>

        <?php endif; ?>

        <div class="form-group">

            <label for="performed_at">
                Дата и время оказания услуги *
            </label>

            <input
                type="datetime-local"
                id="performed_at"
                name="performed_at"
                value="<?= e($procedure['performed_at']) ?>"
                required
            >

        </div>

        <div class="form-group">

            <label for="actual_price">
                Фактическая стоимость услуги (руб.) *
            </label>

            <input
                type="number"
                id="actual_price"
                name="actual_price"
                min="0"
                step="0.01"
                value="<?= e($procedure['actual_price']) ?>"
                required
            >

        </div>

        <div class="form-group">

            <label for="salary_percent">
                Процент зарплаты врача *
            </label>

            <input
                type="number"
                id="salary_percent"
                name="salary_percent"
                min="0"
                max="100"
                step="0.01"
                value="<?= e($procedure['salary_percent']) ?>"
                required
            >

        </div>

        <div class="form-group">

            <label for="notes">
                Комментарий
            </label>

            <textarea
                id="notes"
                name="notes"
            ><?= e($procedure['notes']) ?></textarea>

        </div>

        <div class="form-actions">

            <button type="submit" class="btn btn-success">

                <?= $isEditing
                    ? 'Сохранить изменения'
                    : 'Добавить услугу' ?>

            </button>

            <a
                href="services.php?employee_id=<?= $employeeId ?>"
                class="btn btn-secondary"
            >
                Отмена
            </a>

        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>