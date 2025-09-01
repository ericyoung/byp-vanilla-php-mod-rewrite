<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/db.php';

$errors = [];
$success = false; // Initialize success as a boolean
$username = $email = $full_name = '';
$csrf_token = generate_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) {
        $errors[] = "Invalid CSRF token.";
    }

    // Simple throttle: one submission every 3 seconds per session
    $now = time();
    $nextAllowed = (int)($_SESSION['register_next_allowed'] ?? 0);
    if ($now < $nextAllowed) {
        $errors[] = "Please wait a moment and try again.";
    } else {
        $_SESSION['register_next_allowed'] = $now + 3;
    }

    $full_name = trim((string)($_POST['full_name'] ?? ''));
    $username  = preg_replace('/\s+/', '', trim((string)($_POST['username'] ?? ''))); // no spaces
    $email     = strtolower(trim((string)($_POST['email'] ?? ''))); // normalize case

    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    // Basic presence and format validation
    if (empty($full_name)) $errors[] = "Full name is required.";
    if (empty($username)) $errors[] = "Username is required.";
    if (empty($email)) $errors[] = "Email is required.";

    // Length guards (cheap & defensive)
    if ($full_name !== '' && mb_strlen($full_name) > 255) $errors[] = "Full name is too long.";
    if ($username  !== '' && mb_strlen($username)  > 50)  $errors[] = "Username is too long.";
    if ($email     !== '' && mb_strlen($email)     > 255) $errors[] = "Email is too long.";

    // Username allowlist (letters, numbers, dot, underscore, hyphen; 3–32 chars)
    if ($username !== '' && !preg_match('/^[A-Za-z0-9._-]{3,32}$/', $username)) {
        $errors[] = "Username must be 3–32 characters: letters, numbers, dot, underscore, or hyphen.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = "Invalid email format.";
    if (empty($password)) $errors[] = "Password is required.";
    if ($password !== $confirm) $errors[] = "Passwords do not match.";

    // Proceed only if initial validations pass
    if (empty($errors)) {
        $conn = db_connect();

        // We will rely ONLY on the try-catch block for uniqueness to prevent race conditions.
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $token = bin2hex(random_bytes(32));

            $insert = $conn->prepare(
                "INSERT INTO users (full_name, username, email, password_hash, verification_token, is_verified)
                 VALUES (:full_name, :username, :email, :hash, :token, :is_verified)"
            );

            // Provide default values for the new columns
            $insert->execute([
                'full_name' => $full_name,
                'username' => $username,
                'email' => $email,
                'hash' => $hash,
                'token' => $token,
                'is_verified' => 0 // New users are not verified yet
            ]);

            // Build verification link safely
            $verify_link = BASE_URL . "/auth/verify?token=" . urlencode($token);
            $_SESSION['flash_success'] =
                '✅ Registration successful. Verification link: ' .
                '<a href="' . htmlspecialchars($verify_link, ENT_QUOTES, 'UTF-8') . '">' .
                htmlspecialchars($verify_link, ENT_QUOTES, 'UTF-8') .
                '</a>';
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); // reset csrf

        } catch (PDOException $e) {
            if ($e->getCode() == '23000') {
                // Determine which field(s) collide, without relying on vendor error text
                $check = $conn->prepare("SELECT username, email FROM users WHERE username = :username OR email = :email LIMIT 1");
                $check->execute(['username' => $username, 'email' => $email]);
                $row = $check->fetch();

                if ($row) {
                    if (strcasecmp($row['username'] ?? '', $username) === 0) {
                        $errors[] = "That username is already taken.";
                    }
                    if (strcasecmp($row['email'] ?? '', $email) === 0) {
                        $errors[] = "That email address is already in use.";
                    }
                    if (empty($errors)) {
                        // Fallback—unique index hit but couldn’t map; still give a friendly message
                        $errors[] = "A user with that username or email already exists.";
                    }
                } else {
                    // Very rare: unique error but no row found (race). Keep generic.
                    $errors[] = "A user with that username or email already exists.";
                }
            } else {
                error_log($e->getMessage());
                $errors[] = "An error occurred during registration. Please try again later.";
            }
        }
    }
}
?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="container mt-5" style="max-width: 500px;">
    <h2>Register</h2><hr>

    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div class="alert alert-success"><?= $_SESSION['flash_success'] ?></div>
        <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

        <div class="mb-3">
            <label for="full_name" class="form-label">Full Name</label>
            <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($full_name ?? '') ?>" autocomplete="off" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Username</label>
            <input type="text" name="username" class="form-control" required autocomplete="off" value="<?= htmlspecialchars($username) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" required autocomplete="off" value="<?= htmlspecialchars($email) ?>">
        </div>

        <div class="mb-3">
            <label class="form-label">Password</label>
            <input type="password" name="password" class="form-control" autocomplete="new-password" required>
        </div>

        <div class="mb-3">
            <label class="form-label">Confirm Password</label>
            <input type="password" name="confirm_password" class="form-control" autocomplete="new-password" required>
        </div>

        <button type="submit" class="btn btn-primary w-100">Register</button>
    </form>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
