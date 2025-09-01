<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('create_users');

$page_title = 'Add User';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// Set variables for form pre-fill
// $full_name = trim($_POST['full_name'] ?? '');
// $username = trim($_POST['username'] ?? '');
// $email = trim($_POST['email'] ?? '');
// $role = "guest";
// if (current_user_can('assign_roles')) {
//     $role = trim($_POST['role'] ?? '');
//     if (!array_key_exists($role, $roles)) {
//         $errors[] = "Invalid role selected.";
//     }
// }
// $primary_phone = trim($_POST['primary_phone'] ?? '');
// $password = bin2hex(random_bytes(32));
// $password_hash = password_hash($password, PASSWORD_DEFAULT);
// $verification_token = bin2hex(random_bytes(32));
// $notes = trim($_POST['notes'] ?? '');
// $csrf = $_POST['csrf_token'] ?? '';
// $enabled = 1;

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf_token($_POST['csrf_token'] ?? '')) $errors[] = "Invalid CSRF token.";

    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $role = "guest";
    if (current_user_can('assign_roles')) {
        $role = trim($_POST['role'] ?? '');
        if (!array_key_exists($role, $roles)) {
            $errors[] = "Invalid role selected.";
        } elseif ($role === 'superadmin' && ($_SESSION['user_role'] ?? '') !== 'superadmin') {
            $errors[] = "You are not allowed to assign the superadmin role.";
        }
    }
    $primary_phone = trim($_POST['primary_phone'] ?? '');
    $password = bin2hex(random_bytes(32));
    $password_hash = password_hash($password, PASSWORD_DEFAULT);
    $is_verified = isset($_POST['is_verified']) ? 1 : 0;
    $verification_token = $is_verified ? null : bin2hex(random_bytes(32));
    $notes = trim($_POST['notes'] ?? '');
    $enabled = isset($_POST['enabled']) ? 1 : 0;

    if (!$full_name) $errors[] = "Full name is required.";
    if (!$username) $errors[] = "Username is required.";
    if (!$email) $errors[] = "Email is required.";

    // Uniqueness check for email
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
    $stmt->execute(['email' => $email]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Email already exists.";
    }

    // Uniqueness check for username
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = :username");
    $stmt->execute(['username' => $username]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Username already exists.";
    }

    if (!preg_match('/^\(\d{3}\) \d{3}-\d{4}$/', $primary_phone)) {
        $errors[] = "Primary phone must be in format (123) 456-7890.";
    }

    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Email is not valid.";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("INSERT INTO users (full_name, username, email, role, primary_phone, password_hash, verification_token, is_verified, notes, enabled) VALUES
            (:full_name, :username, :email, :role, :primary_phone, :password_hash, :verification_token, :is_verified, :notes, :enabled)");
        $stmt->execute([
            'full_name' => $full_name,
            'username' => $username,
            'email' => $email,
            'role' => $role,
            'primary_phone' => $primary_phone,
            'password_hash' => $password_hash,
            'verification_token' => $verification_token,
            'is_verified' => $is_verified,
            'notes' => $notes,
            'enabled' => $enabled
        ]);
        $user_id = $conn->lastInsertId();
        $_SESSION['flash_success'] = "✅ User added successfully.";
        header("Location: " . BASE_URL . "/employee/users/show?id=" . $user_id);
        exit;
    } else {
        $_SESSION['flash_error'] = "There were errors with your submission.";
    }
}

$old = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [];
$password = $password ?? bin2hex(random_bytes(32));

// BEGIN HTML OUTPUT (safe to output now)
require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar (collapsible on small screens) -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_users')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/users/list" class="nav-link text-white"><i class="fas fa-users fa-fw"></i> Users</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Users Menu
            </button>

            <div class="mb-4">

                <?php if (!empty($_SESSION['flash_success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= $_SESSION['flash_success'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>

                <?php if (!empty($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= $_SESSION['flash_error'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="d-grid d-md-inline">
                            <a href="<?= BASE_URL ?>/employee/users/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">Add User</h2>

                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $e): ?>
                                <li><?= htmlspecialchars($e) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <form id="add-user-form" method="post" class="rounded needs-validation" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="row">
                        <div class="mb-3 col-12 col-md-6">
                            <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($old['full_name'] ?? '') ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($old['username'] ?? '') ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control mb-2" value="<?= htmlspecialchars($old['email'] ?? '') ?>" required autocomplete="off">
                            <!-- <label class="form-label form-check form-switch mt-3">
                                <input type="checkbox" name="email_user" role="switch" class="form-check-input">&nbsp;&nbsp;
                                Email user of new account
                            </label> -->
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label for="primary_phone" class="form-label">Primary Phone <span class="text-danger">*</span></label>
                            <input type="text" id="primary_phone" name="primary_phone" class="form-control" value="<?= htmlspecialchars($old['primary_phone'] ?? '') ?>" autocomplete="off">
                        </div>

                        <?php if (current_user_can('assign_roles')): ?>
                        <div class="mb-3 col-12">
                          <label for="role" class="form-label">Role <span class="text-danger">*</span></label>
                          <select name="role" class="form-control" required style="width:250px">
                              <option value="">-- Select User Role --</option>
                              <?php foreach ($roles as $r => $caps): ?>
                                  <?php if ($r === 'superadmin' && ($_SESSION['user_role'] ?? '') !== 'superadmin') continue; ?>
                                  <option value="<?= htmlspecialchars($r) ?>" <?= ($role ?? '') === $r ? 'selected' : '' ?>>
                                      <?= ucwords(str_replace('_', ' ', $r)) ?>
                                  </option>
                              <?php endforeach; ?>
                          </select>
                        </div>
                        <?php endif; ?>

                        <div class="mb-3 col-12">
                            <label class="form-label">Password <span class="text-danger">*</span></label><br>
                            <input type="text" class="form-control" value="<?= htmlspecialchars($password) ?>" readonly>
                            <em class="text-light">User will need to utilize the Forgot Password feature to generate a new password.</em>
                        </div>

                        <div class="mb-3 col-12">
                            <label for="is_verified" class="form-label form-check form-switch">
                              <input type="checkbox" name="is_verified" id="is_verified" role="switch" class="form-check-input text-light" value="1" <?= isset($old['is_verified']) ? 'checked' : '' ?>>
                              &nbsp;&nbsp;Mark account as verified
                            </label>
                            <em class="text-light">If checked, User does not have to verify account via email</em>
                        </div>



                        <div class="mb-3 col-12">
                            <label for="notes" class="form-label">Notes</label>
                            <textarea name="notes" rows="5" class="form-control" autocomplete="off"><?= htmlspecialchars($old['notes'] ?? '') ?></textarea>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label form-check form-switch" for="enabled">
                              <input type="checkbox" role="switch" class="form-check-input" name="enabled" id="enabled" value="1" <?= isset($old['enabled']) ? 'checked' : '' ?>>
                              Enabled
                            </label>
                            <em class="form-label text-light px-2" for="enabled">Enabled users can place new orders</em>
                        </div>
                    </div>

                    <div class="mt-2w">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-plus"></i> Add User
                        </button>
                    </div>
                </form>
            </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>

<script>
document.getElementById('primary_phone').addEventListener('input', function (e) {
    let x = e.target.value.replace(/\D/g, '').slice(0,10);
    let formatted = x;

    if (x.length >= 7) {
        formatted = `(${x.slice(0,3)}) ${x.slice(3,6)}-${x.slice(6,10)}`;
    } else if (x.length >= 4) {
        formatted = `(${x.slice(0,3)}) ${x.slice(3)}`;
    } else if (x.length >= 1) {
        formatted = `(${x}`;
    }

    e.target.value = formatted;
});

// BOOTSTRAP JS VALIDATION
document.addEventListener('DOMContentLoaded', function () {
    const inputs = document.querySelectorAll('input, textarea, select');

    inputs.forEach(input => {
        if (input.type === 'checkbox' || input.type === 'radio') return;

        input.addEventListener('input', function () {
            const isEmpty = input.value.trim() === '';

            if (isEmpty) {
                input.classList.remove('is-valid', 'is-invalid');
                return;
            }

            if (input.checkValidity()) {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
            } else {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
            }
        });

        // On load
        const isEmpty = input.value.trim() === '';
        if (!isEmpty) {
            if (input.checkValidity()) {
                input.classList.add('is-valid');
            } else {
                input.classList.add('is-invalid');
            }
        }
    });
});
</script>
