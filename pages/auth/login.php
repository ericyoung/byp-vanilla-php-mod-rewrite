<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/db.php';

$errors = [];
$username = '';
$csrf_token = generate_csrf_token();
$next = $_GET['next'] ?? ($_POST['next'] ?? '');

$page_title = "BYP | Login";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (!validate_csrf_token($csrf)) {
        $errors[] = "Invalid CSRF token.";
    }

    if (empty($username)) $errors[] = "Username is required.";
    if (empty($password)) $errors[] = "Password is required.";

    if (empty($errors)) {
        $conn = db_connect();

        $stmt = $conn->prepare("SELECT id, password_hash, role, email, full_name, skin FROM users WHERE username = :username AND enabled = 1 AND is_verified = 1");
        $stmt->execute(['username' => $username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $username;
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_full_name'] = $user['full_name'];
            $_SESSION['user_skin'] = $user['skin'];

            // Safety check for redirect
            if (preg_match('#^/byp/#', $next)) {
              header("Location: $next"); // Already starts with /byp, no need to prepend
            } else {
              if(current_user_can('byp_role')) {
                header("Location: {$base_url}/employee/dashboard");
              } else if(current_user_can('client_role')) {
                header("Location: {$base_url}/client/dashboard");
              } else {
                header("Location: {$base_url}");
              }
            }
            exit;
        } else {
            $errors[] = "Invalid username or password. If you have not yet verified your account, please check your email.";
        }
    }
}
?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>

<div class="container mt-5" style="max-width: 500px;">
    <h2>Login</h2><hr>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post" action="">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
        <input type="hidden" name="next" value="<?= htmlspecialchars($next) ?>">

        <div class="mb-3">
            <label for="username" class="form-label">Username</label>
            <input type="text" name="username" id="username" class="form-control"
                   value="<?= htmlspecialchars($username) ?>" autocomplete="off" required>
        </div>

        <div class="mb-3">
            <label for="password" class="form-label">Password</label>
            <input type="password" name="password" id="password" autocomplete="off" class="form-control" required value="password">
        </div>

        <div class="mb-3 text-end">
            <a href="<?= $base_url ?>/auth/forgot">Forgot Password?</a>
        </div>

        <button type="submit" class="btn btn-primary w-100">Login</button>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
