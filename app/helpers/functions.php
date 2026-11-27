<?php
// Small helper functions used across the whole site.

// Escape text before printing it in HTML (stops XSS). Use it on EVERY output.
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Build a full URL from a path inside the site, e.g. url('login.php')
function url(string $path = ''): string
{
    return rtrim(APP_URL, '/') . '/' . ltrim($path, '/');
}

// Redirect to a page INSIDE the site only (prevents open-redirect attacks)
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

// The visitor's IP address, taken only from the server (cannot be faked by a header)
function client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

// Read a clean text value from $_POST / $_GET: trimmed, no control characters, length-limited
function input_string(array $source, string $key, int $maxLength = 255): string
{
    $value = $source[$key] ?? '';

    if (!is_string($value)) {
        return '';
    }

    $value = trim($value);
    $value = preg_replace('/[^\P{C}\n\t]/u', '', $value) ?? '';

    return mb_substr($value, 0, $maxLength, 'UTF-8');
}

// Format a money amount for display, e.g. ₦1,500.00
function format_money($amount): string
{
    return "\u{20A6}" . number_format((float) $amount, 2);
}

// One-time messages that survive a redirect (success / error / info)
function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

// Returns all pending messages and clears them
function flash_get_all(): array
{
    $messages = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $messages;
}