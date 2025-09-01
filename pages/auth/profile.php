<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/db.php';

if (session_status() === PHP_SESSION_NONE) session_start();

$page_title = 'BYP | Profile';
$user_id = $_SESSION['user_id'] ?? null;

if (!$user_id) {
    header("Location: {$base_url}/auth/login");
    exit;
}

$conn = db_connect();
$errors = [];
$success = '';

// Get current user info
$stmt = $conn->prepare("SELECT full_name, username, email, skin FROM users WHERE id = :id");
$stmt->execute(['id' => $user_id]);
$user = $stmt->fetch();

if (!$user) {
    http_response_code(404);
    require __DIR__ . '/../errors/404.php';
    exit;
}

$username = $user['username'] ?? '';
$full_name = $user['full_name'] ?? '';
$email = $user['email'] ?? '';

$csrf_token = generate_csrf_token();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";


    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';
    $skin = $_POST['skin'] ?? '';

    // whitelist skin
    $skin = $_POST['skin'] ?? '';
    $allowed_skins = ['vapor','superhero','cosmo','zephyr','slate','cerulean','simplex','darkly','litera','journal','solar','united','brite'];
    if (!in_array($skin, $allowed_skins, true)) {
        $errors[] = "Invalid theme selection.";
    }

    if (!$full_name) $errors[] = "Full name is required.";
    if (!$username) $errors[] = "Username is required.";
    if (!$email) $errors[] = "Email is required.";

    // gpt recommended additional validations
    if ($full_name !== '' && mb_strlen($full_name) > 255) $errors[] = "Full name too long.";
    if ($username !== '' && mb_strlen($username) > 50) $errors[] = "Username too long.";
    if ($username !== '' && !preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)) $errors[] = "Invalid username format.";
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email address.";

    if ($password !== '') {
        if ($password !== $password_confirm) $errors[] = "Passwords do not match.";
        if (mb_strlen($password) < 8) $errors[] = "Password must be at least 8 characters.";
    }

    if (empty($errors)) {
        try {
            $conn->beginTransaction();

            $has_password = ($password !== '');
            $hash = $has_password ? password_hash($password, PASSWORD_DEFAULT) : null;

            $stmt = $conn->prepare("
                UPDATE users
                SET full_name = :full_name,
                    username   = :username,
                    email      = :email,
                    skin       = :skin,
                    password_hash = CASE WHEN :has_password = 1 THEN :hash ELSE password_hash END
                WHERE id = :id
            ");
            $stmt->execute([
                'full_name'    => $full_name,
                'username'     => $username,
                'email'        => $email,
                'skin'         => $skin,
                'has_password' => $has_password ? 1 : 0,
                'hash'         => $hash,
                'id'           => $user_id,
            ]);

            $conn->commit();

            // ✅ Only set session + redirect here, inside no-error block
            $_SESSION['username']       = $username;
            $_SESSION['user_skin']      = $skin;
            $_SESSION['user_email']     = $email;
            $_SESSION['user_full_name'] = $full_name;

            $_SESSION['flash_success'] = '✅ Profile updated successfully.';
            header("Location: " . strtok($_SERVER['REQUEST_URI'], '?#'));
            exit;

        } catch (PDOException $e) {
            $conn->rollBack();
            if ($e->getCode() === '23000') {
                $errors[] = 'Username or email already exists.';
            } else {
                $errors[] = 'Unexpected error. Please try again.';
            }
        }
    }

}
?>

<div class="container mt-5" style="max-width: 500px;">
    <h2>Profile</h2><hr>

    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="alert alert-success"><?= htmlspecialchars($_SESSION['flash_success']) ?></div>
        <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

        <div class="mb-3">
            <label class="form-label">Full Name</label>
            <input type="text" name="full_name" value="<?= htmlspecialchars($full_name) ?>" class="form-control" autocomplete="off" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Username</label>
            <input type="text" name="username" value="<?= htmlspecialchars($username) ?>" class="form-control" autocomplete="off" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" value="<?= htmlspecialchars($email) ?>" class="form-control" autocomplete="off" required>
        </div>

        <div class="mb-3">
            <label class="form-label">New Password</label>
            <input type="password" name="password" class="form-control" autocomplete="off">
            <small class="form-text text-muted">Leave blank to keep current password.</small>
        </div>

        <div class="mb-3">
            <label class="form-label">Confirm Password</label>
            <input type="password" name="password_confirm" class="form-control" autocomplete="off">
        </div>

        <div class="mb-3">
            <label for="user_skin" class="form-label">Site Theme</label>
            <select name="skin" id="skin" class="form-select" style="width: 250px;">
                <option value="vapor" <?= ($user['skin'] ?? '') === 'vapor' ? 'selected' : '' ?>>Vapor</option>
                <option value="superhero" <?= ($user['skin'] ?? '') === 'superhero' ? 'selected' : '' ?>>Superhero</option>
                <option value="cosmo" <?= ($user['skin'] ?? '') === 'cosmo' ? 'selected' : '' ?>>Cosmo</option>
                <option value="zephyr" <?= ($user['skin'] ?? '') === 'zephyr' ? 'selected' : '' ?>>Zephyr</option>
                <option value="slate" <?= ($user['skin'] ?? '') === 'slate' ? 'selected' : '' ?>>Slate</option>
                <option value="cerulean" <?= ($user['skin'] ?? '') === 'cerulean' ? 'selected' : '' ?>>Cerulean</option>
                <option value="simplex" <?= ($user['skin'] ?? '') === 'simplex' ? 'selected' : '' ?>>Simplex</option>
                <option value="darkly" <?= ($user['skin'] ?? '') === 'darkly' ? 'selected' : '' ?>>Darkly</option>
                <option value="litera" <?= ($user['skin'] ?? '') === 'litera' ? 'selected' : '' ?>>Litera</option>
                <option value="journal" <?= ($user['skin'] ?? '') === 'journal' ? 'selected' : '' ?>>Journal</option>
                <option value="solar" <?= ($user['skin'] ?? '') === 'solar' ? 'selected' : '' ?>>Solar</option>
                <option value="united" <?= ($user['skin'] ?? '') === 'united' ? 'selected' : '' ?>>United</option>
                <option value="brite" <?= ($user['skin'] ?? '') === 'brite' ? 'selected' : '' ?>>Brite</option>
                <!-- https://bootswatch.com/_vendor/bootstrap/dist/css/bootstrap.min.css -->
                <!-- add more skins -->
            </select>
        </div>

        <button type="submit" class="btn btn-primary w-100">Update Profile</button>
    </form>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
