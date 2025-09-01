<?php
require_once __DIR__ . '/roles.php';

function generate_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validate_csrf_token($token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function current_user_can(string $capability): bool {
    global $roles;

    if (empty($_SESSION['user_role'])) return false;

    $role = $_SESSION['user_role'];
    return in_array($capability, $roles[$role] ?? []);
}

function require_role($role) {
    require_roles([$role]);
}

function require_roles(array $roles) {
    $current_role = $_SESSION['user_role'] ?? '';

    if (!in_array($current_role, $roles)) {
        require __DIR__ . '/../pages/errors/no-access.php';
        exit;
    }
}

function is_client(): bool {
    return !empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'client';
}

// Usage: redirect_if_no_access('create_companies', $base_url . '/errors/no-access');
function redirect_if_no_access(string $capability, string $redirect_to = null): void {
    global $base_url;

    if (!current_user_can($capability)) {
        $redirect_to = $redirect_to ?: "{$base_url}/auth/login";
        header("Location: {$redirect_to}");
        exit;
    }
}
