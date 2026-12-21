<?php

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Безопасное отображение текста
function e(mixed $value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Создание CSRF-токена
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['_csrf_token'];
}

// Проверка CSRF-токена
function verify_csrf(): void
{
    $token = (string) ($_POST['_csrf_token'] ?? '');

    if (!hash_equals(csrf_token(), $token)) {
        http_response_code(419);
        exit('Ошибка проверки безопасности формы.');
    }
}

// Сохранение сообщения
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

// Получение и удаление сообщения
function get_flash(): ?array
{
    $message = $_SESSION['flash'] ?? null;

    unset($_SESSION['flash']);

    return $message;
}

// Перенаправление
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

// Проверка метода запроса
function require_post(): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        exit('Метод запроса не поддерживается.');
    }
}