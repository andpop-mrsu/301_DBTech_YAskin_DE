<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/app/db.php';
require_once dirname(__DIR__) . '/app/helpers.php';

$doctorId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$doctorId = $doctorId !== false && $doctorId !== null && $doctorId > 0
    ? $doctorId
    : null;

$errors = [];
$isEditing = $doctorId !== null;

$doctor = [
    'first_name' => '',
    'surname' => '',
    'middle_name' => '',
    'phone' => '',
    'email' => '',
    'hire_date' => date('Y-m-d'),
    'dismissal_date' => '',
    'status' => 'working',
    'salary_percent' => '30'
];

$selectedSpecializations = [];

$specializations = $pdo->query(
    'SELECT id, name FROM specializations ORDER BY name'
)->fetchAll();

if ($isEditing) {
    $stmt = $pdo->prepare(
        'SELECT * FROM employees WHERE id = :id'
    );
    $stmt->execute(['id' => $doctorId]);

    $existingDoctor = $stmt->fetch();

    if (!$existingDoctor) {
        http_response_code(404);
        exit('Врач не найден.');
    }

    $doctor = $existingDoctor;

    $stmt = $pdo->prepare(
        'SELECT specialization_id
         FROM employee_specializations
         WHERE employee_id = :employee_id'
    );

    $stmt->execute(['employee_id' => $doctorId]);

    $selectedSpecializations = array_map(
        'intval',
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $doctor['first_name'] = trim($_POST['first_name'] ?? '');
    $doctor['surname'] = trim($_POST['surname'] ?? '');
    $doctor['middle_name'] = trim($_POST['middle_name'] ?? '');
    $doctor['phone'] = trim($_POST['phone'] ?? '');
    $doctor['email'] = trim($_POST['email'] ?? '');
    $doctor['hire_date'] = trim($_POST['hire_date'] ?? '');
    $doctor['dismissal_date'] = trim($_POST['dismissal_date'] ?? '');
    $doctor['status'] = trim($_POST['status'] ?? '');
    $doctor['salary_percent'] = trim($_POST['salary_percent'] ?? '');

    $postedSpecializations = $_POST['specializations'] ?? [];

    if (!is_array($postedSpecializations)) {
        $postedSpecializations = [];
    }

    $selectedSpecializations = array_values(
        array_unique(
            array_filter(
                array_map('intval', $postedSpecializations),
                static fn(int $id): bool => $id > 0
            )
        )
    );

    // Проверка персональных данных
    if ($doctor['first_name'] === '') {
        $errors[] = 'Введите имя врача.';
    }

    if ($doctor['surname'] === '') {
        $errors[] = 'Введите фамилию врача.';
    }

    if ($doctor['phone'] === '') {
        $errors[] = 'Введите номер телефона.';
    }

    if (strlen($doctor['phone']) > 30) {
        $errors[] = 'Номер телефона слишком длинный.';
    }

    if (
        $doctor['email'] !== ''
        && filter_var($doctor['email'], FILTER_VALIDATE_EMAIL) === false
    ) {
        $errors[] = 'Введите корректный адрес электронной почты.';
    }

    // Проверка даты приёма на работу
    $hireDate = DateTime::createFromFormat(
        '!Y-m-d',
        $doctor['hire_date']
    );

    if (
        !$hireDate
        || $hireDate->format('Y-m-d') !== $doctor['hire_date']
    ) {
        $errors[] = 'Укажите корректную дату приёма на работу.';
    }

    // Проверка статуса сотрудника
    if (!in_array($doctor['status'], ['working', 'dismissed'], true)) {
        $errors[] = 'Выбран недопустимый статус врача.';
    }

    $dismissalDate = null;

    if ($doctor['status'] === 'dismissed') {
        $dismissalDate = DateTime::createFromFormat(
            '!Y-m-d',
            $doctor['dismissal_date']
        );

        if (
            !$dismissalDate
            || $dismissalDate->format('Y-m-d') !== $doctor['dismissal_date']
        ) {
            $errors[] = 'Укажите корректную дату увольнения.';
        } elseif ($hireDate && $dismissalDate < $hireDate) {
            $errors[] = 'Дата увольнения не может быть раньше даты приёма.';
        }
    }

    // Проверка процента зарплаты
    if (
        !is_numeric($doctor['salary_percent'])
        || (float) $doctor['salary_percent'] < 0
        || (float) $doctor['salary_percent'] > 100
    ) {
        $errors[] = 'Процент зарплаты должен быть от 0 до 100.';
    }

    // Проверка специализаций
    if (count($selectedSpecializations) === 0) {
        $errors[] = 'Выберите хотя бы одну специализацию.';
    } else {
        $placeholders = implode(
            ',',
            array_fill(0, count($selectedSpecializations), '?')
        );

        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM specializations
             WHERE id IN ($placeholders)"
        );

        $stmt->execute($selectedSpecializations);

        if ((int) $stmt->fetchColumn() !== count($selectedSpecializations)) {
            $errors[] = 'Выбрана недопустимая специализация.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $data = [
                'first_name' => $doctor['first_name'],
                'surname' => $doctor['surname'],
                'middle_name' => $doctor['middle_name'] ?: null,
                'phone' => $doctor['phone'],
                'email' => $doctor['email'] ?: null,
                'hire_date' => $doctor['hire_date'],
                'dismissal_date' => $dismissalDate
                    ? $dismissalDate->format('Y-m-d')
                    : null,
                'status' => $doctor['status'],
                'salary_percent' => (float) $doctor['salary_percent']
            ];

            if ($isEditing) {
                $data['id'] = $doctorId;

                $stmt = $pdo->prepare(
                    "UPDATE employees SET
                        first_name = :first_name,
                        surname = :surname,
                        middle_name = :middle_name,
                        phone = :phone,
                        email = :email,
                        hire_date = :hire_date,
                        dismissal_date = :dismissal_date,
                        status = :status,
                        salary_percent = :salary_percent
                     WHERE id = :id"
                );

                $stmt->execute($data);

                $currentDoctorId = $doctorId;

                $stmt = $pdo->prepare(
                    'DELETE FROM employee_specializations
                     WHERE employee_id = :employee_id'
                );

                $stmt->execute([
                    'employee_id' => $currentDoctorId
                ]);
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO employees (
                        first_name,
                        surname,
                        middle_name,
                        phone,
                        email,
                        hire_date,
                        dismissal_date,
                        status,
                        salary_percent
                    ) VALUES (
                        :first_name,
                        :surname,
                        :middle_name,
                        :phone,
                        :email,
                        :hire_date,
                        :dismissal_date,
                        :status,
                        :salary_percent
                    )"
                );

                $stmt->execute($data);

                $currentDoctorId = (int) $pdo->lastInsertId();
            }

            $stmt = $pdo->prepare(
                'INSERT INTO employee_specializations
                 (employee_id, specialization_id)
                 VALUES (:employee_id, :specialization_id)'
            );

            foreach ($selectedSpecializations as $specializationId) {
                $stmt->execute([
                    'employee_id' => $currentDoctorId,
                    'specialization_id' => $specializationId
                ]);
            }

            $pdo->commit();

            set_flash(
                'success',
                $isEditing
                    ? 'Данные врача успешно обновлены.'
                    : 'Новый врач успешно добавлен.'
            );

            redirect('index.php');
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $errors[] = 'Не удалось сохранить врача. '
                . 'Возможно, такой телефон или email уже используется.';
        }
    }
}

$pageTitle = $isEditing
    ? 'Редактирование врача'
    : 'Добавление врача';

$flash = get_flash();

require dirname(__DIR__) . '/app/views/header.php';

?>

<section class="page-heading">
    <div>
        <h1>
            <?= $isEditing ? 'Редактирование врача' : 'Добавление врача' ?>
        </h1>

        <p class="subtitle">
            Заполните персональные данные и выберите специализации.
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

    <form method="post" action="doctor_form.php<?= $isEditing ? '?id=' . $doctorId : '' ?>">

        <input
            type="hidden"
            name="_csrf_token"
            value="<?= e(csrf_token()) ?>"
        >

        <div class="form-grid">

            <div class="form-group">
                <label for="surname">Фамилия *</label>

                <input
                    type="text"
                    id="surname"
                    name="surname"
                    value="<?= e($doctor['surname']) ?>"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label for="first_name">Имя *</label>

                <input
                    type="text"
                    id="first_name"
                    name="first_name"
                    value="<?= e($doctor['first_name']) ?>"
                    maxlength="100"
                    required
                >
            </div>

            <div class="form-group">
                <label for="middle_name">Отчество</label>

                <input
                    type="text"
                    id="middle_name"
                    name="middle_name"
                    value="<?= e($doctor['middle_name']) ?>"
                    maxlength="100"
                >
            </div>

            <div class="form-group">
                <label for="phone">Телефон *</label>

                <input
                    type="tel"
                    id="phone"
                    name="phone"
                    value="<?= e($doctor['phone']) ?>"
                    maxlength="30"
                    required
                >
            </div>

            <div class="form-group">
                <label for="email">Электронная почта</label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($doctor['email']) ?>"
                    maxlength="255"
                >
            </div>

            <div class="form-group">
                <label for="hire_date">Дата приёма на работу *</label>

                <input
                    type="date"
                    id="hire_date"
                    name="hire_date"
                    value="<?= e($doctor['hire_date']) ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="status">Статус *</label>

                <select id="status" name="status" required>

                    <option
                        value="working"
                        <?= $doctor['status'] === 'working' ? 'selected' : '' ?>
                    >
                        Работает
                    </option>

                    <option
                        value="dismissed"
                        <?= $doctor['status'] === 'dismissed' ? 'selected' : '' ?>
                    >
                        Уволен
                    </option>

                </select>
            </div>

            <div class="form-group">
                <label for="dismissal_date">
                    Дата увольнения
                </label>

                <input
                    type="date"
                    id="dismissal_date"
                    name="dismissal_date"
                    value="<?= e($doctor['dismissal_date'] ?? '') ?>"
                >

                <span class="info-text">
                    Обязательна для уволенного сотрудника.
                </span>
            </div>

            <div class="form-group">
                <label for="salary_percent">
                    Процент зарплаты *
                </label>

                <input
                    type="number"
                    id="salary_percent"
                    name="salary_percent"
                    min="0"
                    max="100"
                    step="0.01"
                    value="<?= e($doctor['salary_percent']) ?>"
                    required
                >
            </div>

        </div>

        <h2>Специализации</h2>

        <p class="info-text">
            Можно выбрать несколько специализаций.
        </p>

        <?php foreach ($specializations as $specialization): ?>

            <div class="form-group">

                <label>
                    <input
                        type="checkbox"
                        name="specializations[]"
                        value="<?= (int) $specialization['id'] ?>"
                        <?= in_array(
                            (int) $specialization['id'],
                            $selectedSpecializations,
                            true
                        ) ? 'checked' : '' ?>
                    >

                    <?= e($specialization['name']) ?>
                </label>

            </div>

        <?php endforeach; ?>

        <div class="form-actions">

            <button type="submit" class="btn btn-success">
                <?= $isEditing ? 'Сохранить изменения' : 'Добавить врача' ?>
            </button>

            <a href="index.php" class="btn btn-secondary">
                Отмена
            </a>

        </div>

    </form>

</div>

<?php require dirname(__DIR__) . '/app/views/footer.php'; ?>