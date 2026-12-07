<?php
/**
 * Shared utility helpers: escaping, formatting, sessions, CSRF, flash messages, validation.
 */

function ensure_session(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_currency($amount): string
{
    $symbol = app_config()['currency_symbol'] ?? '₹';
    return $symbol . number_format((float) $amount, 2, '.', ',');
}

function format_date(?string $date): string
{
    if (empty($date)) {
        return '—';
    }
    $ts = strtotime($date);
    return $ts !== false ? date('d M Y', $ts) : e($date);
}

function csrf_token(): string
{
    ensure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    ensure_session();
    $submitted = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return is_string($submitted) && $sessionToken !== '' && hash_equals($sessionToken, $submitted);
}

function set_flash(string $type, string $message): void
{
    ensure_session();
    $_SESSION['flash_messages'][] = [
        'type' => $type, // success | error | warning | info
        'message' => $message,
    ];
}

function consume_flashes(): array
{
    ensure_session();
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($messages) ? $messages : [];
}

function redirect_to(string $location): void
{
    header('Location: ' . $location);
    exit;
}

function is_valid_date(?string $date): bool
{
    if ($date === null || $date === '') {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

function sanitize_csv_cell($value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
}

function normalize_nullable_string($value): ?string
{
    $trimmed = trim((string) ($value ?? ''));
    return $trimmed === '' ? null : $trimmed;
}
