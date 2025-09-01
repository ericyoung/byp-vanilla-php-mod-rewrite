<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/functions.php';

$token = $_GET['token'] ?? '';
$errors = [];
$success = '';
$csrf_token = generate_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Read inputs first
    $token    = $_POST['token'] ?? '';
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');
    $csrf     = $_POST['csrf_token'] ?? '';

    // CSRF
    if (!validate_csrf_token($csrf)) {
        $errors[] = "Invalid CSRF token.";
    }

    // Basic presence / match
    if ($password === '' || $confirm === '') {
        $errors[] = "Both password fields are required.";
    } elseif ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    // Length guards
    if ($password !== '' && strlen($password) > 1024) {
        $errors[] = "Password is too long.";
    }
    if ($password !== '' && strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters.";
    }

    // Token sanity (optional but prevents junk hitting DB)
    if ($token === '' || !ctype_xdigit($token) || strlen($token) !== 64) {
        $errors[] = "Invalid or expired token.";
    }

    // Proceed only if no errors
    if (empty($errors)) {
        $conn = db_connect();
        $stmt = $conn->prepare("
            SELECT id
            FROM users
            WHERE password_reset_token = :token
              AND password_reset_expires > NOW()
            LIMIT 1
        ");
        $stmt->execute(['token' => $token]);
        $user = $stmt->fetch();

        if ($user) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $update = $conn->prepare("
                UPDATE users
                SET password_hash = :hash,
                    password_reset_token = NULL,
                    password_reset_expires = NULL
                WHERE id = :id
            ");
            $update->execute([
                'hash' => $hash,
                'id'   => $user['id']
            ]);
            $success = "✅ Password reset successfully. You can now <a href='" . BASE_URL . "/auth/login'>login</a>.";
        } else {
            $errors[] = "Invalid or expired token.";
        }
    }
}

?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="container mt-5" style="max-width:500px;">
    <h2>Reset Password</h2>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= $success ?></div>
    <?php else: ?>
        <?php if ($errors): ?>
            <div class="alert alert-danger"><ul>
                <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
            </ul></div>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
            <div class="mb-3">
                <label class="form-label">New Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Confirm Password</label>
                <input type="password" name="confirm_password" class="form-control" required>
            </div>
            <button class="btn btn-primary w-100">Reset Password</button>
        </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
