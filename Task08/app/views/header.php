<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?= e($pageTitle ?? 'Стоматологическая клиника') ?></title>

    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<div class="page-container">

    <header class="site-header">
        <a href="index.php" class="brand">
            <span class="brand-icon">+</span>
            <span>Стоматологическая клиника</span>
        </a>

        <nav class="navigation">
            <a href="index.php">Врачи</a>
        </nav>
    </header>

    <main class="main-content">

        <?php if (!empty($flash)): ?>
            <div class="alert <?= e($flash['type']) ?>">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>