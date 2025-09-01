<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';   // <-- for CSRF helpers used elsewhere
require_once __DIR__ . '/../../includes/functions.php';

$success = $error = '';
$email = '';
$csrf_token = generate_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) {
        $error = "Invalid CSRF token.";
    } else {
        $email = trim($_POST['email'] ?? '');

        // throttling
        $now = time();
        $next_allowed = $_SESSION['forgot_next_allowed'] ?? 0;
        if ($now < $next_allowed) {
            // Always use generic response to avoid timing leaks
            $success = "If that email exists, we've sent a password reset link (valid for 1 hour).";
        } else {
            $_SESSION['forgot_next_allowed'] = $now + 3;

            if ($email === '') {
                $error = "Email is required.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = "Email is not valid.";
            } else {
                $conn = db_connect();
                $stmt = $conn->prepare("SELECT id FROM users WHERE email = :email");
                $stmt->execute(['email' => $email]);
                $user = $stmt->fetch();

                // Always return the same success message to prevent email enumeration
                $success = "If that email exists, we've sent a password reset link (valid for 1 hour).";

                if ($user) {
                    $token   = bin2hex(random_bytes(32));
                    $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour

                    $update = $conn->prepare("
                        UPDATE users
                           SET password_reset_token   = :token,
                               password_reset_expires = :expires
                         WHERE id = :id
                    ");
                    $update->execute([
                        'token'   => $token,
                        'expires' => $expires,
                        'id'      => $user['id'],
                    ]);

                    // Optional DEV helper: build a reset link for on-screen display (safe output below)
                    $reset_link = BASE_URL . "/auth/reset?token=" . urlencode($token);
                }
            }
        }
    }
}

?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="container mt-5" style="max-width:500px;">
    <h2>Forgot Password</h2>
    <?php if ($success): ?>
        <div class="alert alert-success">
            <?php if (!empty($reset_link)): ?>
                <?php
                    $safe_link = htmlspecialchars($reset_link, ENT_QUOTES, 'UTF-8');
                ?>
                Password reset link:
                <a href="<?= $safe_link ?>"><?= $safe_link ?></a>
                (valid for 1 hour)
            <?php else: ?>
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
        </div>
    <?php elseif ($error): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
        <div class="mb-3">
            <label for="email" class="form-label">Your Email</label>
            <input type="email" name="email" id="email" class="form-control" value="<?= htmlspecialchars($email) ?>" required>
        </div>
        <button type="submit" class="btn btn-primary w-100">Send Reset Link</button>
    </form>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
