<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('edit_users');

$page_title = 'Edit User';

$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$user_id) {
    $_SESSION['flash_error'] = 'Missing or invalid user ID.';
    header("Location: " . BASE_URL . "/employee/users/list");
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// Fetch user details
$stmt = $conn->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute(['id' => $user_id]);
$user = $stmt->fetch();

// Do not continue if user is null
if (!$user) {
    $_SESSION['flash_error'] = 'User not found.';
    header("Location: " . BASE_URL . "/employee/users/list");
    exit;
}

// Set variables for form pre-fill
$full_name = $user['full_name'];
$username = $user['username'];
$email = $user['email'];
$role = $user['role'];
$primary_phone = $user['primary_phone'];
$notes = $user['notes'];
$enabled = $user['enabled'];


// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

    if ((int)($_POST['id'] ?? 0) !== $user_id) {
        $errors[] = "Invalid user ID.";
    }

    $full_name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    if (current_user_can('assign_roles')) {
        $role = trim($_POST['role'] ?? '');
    } else {
        $role = $user['role']; // preserve original
    }

    $primary_phone = trim($_POST['primary_phone'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $enabled = isset($_POST['enabled']) ? 1 : 0;

    if (!$full_name) $errors[] = "Full Name is required.";
    if (!$username) $errors[] = "Username is required.";
    if (!$email) $errors[] = "Email is required.";
    if (!$primary_phone) $errors[] = "Primary Phone is required.";

    // Uniqueness check for username
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = :username AND id != :id");
    $stmt->execute([
        'username' => $username,
        'id' => $user_id
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Username already exists.";
    }

    // Uniqueness check for email
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE email = :email AND id != :id");
    $stmt->execute([
        'email' => $email,
        'id' => $user_id
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Email already exists.";
    }

    if (!preg_match('/^\(\d{3}\) \d{3}-\d{4}$/', $primary_phone)) {
        $errors[] = "Primary phone must be in format (123) 456-7890.";
    }

    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Email is not valid.";
    }

    if ($user_id === ($_SESSION['user_id'] ?? null) && isset($_POST['enabled']) && !$enabled) {
        $errors[] = "You cannot disable your own account.";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("UPDATE users SET full_name = :full_name, username = :username, email = :email, primary_phone = :primary_phone, notes = :notes, enabled = :enabled, role = :role WHERE id = :id");
        $stmt->execute([
            'full_name' => $full_name,
            'username' => $username,
            'email' => $email,
            'primary_phone' => $primary_phone,
            'notes' => $notes,
            'enabled' => $enabled,
            'role' => $role,
            'id' => $user_id
        ]);
        $_SESSION['flash_success'] = "✅ User updated successfully.";
        header("Location: " . BASE_URL . "/employee/users/show?id=" . $user_id);
        exit;
    }
}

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
                        <?= htmlspecialchars($_SESSION['flash_success']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>

                <?php if (!empty($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['flash_error']) ?>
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

                <h2 class="mt-4 text-light">Edit User</h2>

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
                <form id="edit-user-form" method="post" class="rounded needs-validation" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="id" value="<?= htmlspecialchars($user_id) ?>">


                    <div class="row">

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($full_name ?? '') ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Username</label>
                            <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($username ?? '') ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($email ?? '') ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Primary Phone</label>
                            <input type="text" id="primary_phone" name="primary_phone" class="form-control" value="<?= htmlspecialchars($primary_phone ?? '') ?>" required autocomplete="off">
                        </div>

                        <?php if (current_user_can('assign_roles')): ?>
                        <div class="mb-3 col-12">
                          <label class="form-label">Role <span class="text-danger">*</span></label>
                          <select name="role" class="form-control" required style="width:250px">
                              <option value="guest">-- Select User Role --</option>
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
                            <label class="form-label">Notes</label>
                            <textarea name="notes" rows="4" class="form-control"><?= htmlspecialchars($notes ?? '') ?></textarea>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label form-check form-switch" for="enabled">
                              <input type="checkbox" class="form-check-input" role="switch" name="enabled" id="enabled" value="1" <?= $enabled ? 'checked' : '' ?>>
                              Enabled
                            </label>
                            <em class="form-label text-light" for="enabled">Enabled users can place new orders</em>
                        </div>
                    </div>

                    <div class="mt-2w">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-save"></i> Update User
                        </button>
                    </div>
                </form>
            </div>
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
