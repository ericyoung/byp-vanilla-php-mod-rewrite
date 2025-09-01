<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_users');

$page_title = 'View User';

$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$user_id || $user_id <= 0) {
    $_SESSION['flash_error'] = 'Missing or invalid user ID.';
    header("Location: " . BASE_URL . "/employee/users/list");
    exit;
}

$conn = db_connect();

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
// $full_name = $user['full_name'];
// $username = $user['username'];
// $email = $user['email'];
// $primary_phone = $user['primary_phone'];
// $notes = $user['notes'];
// $role = $user['role'];
// $enabled = $user['enabled'];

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

                <h2 class="mt-4 text-light">View User</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <div class="p-4">
                    <h3 class="mb-3"><?= htmlspecialchars($user['full_name'] ?? '') ?></h3><hr>
                    <p><strong>Username:</strong> <?= htmlspecialchars($user['username'] ?? '') ?></p>
                    <p><strong>Email:</strong> <?= htmlspecialchars($user['email'] ?? '') ?></p>
                    <p><strong>Primary Phone:</strong> <?= htmlspecialchars($user['primary_phone'] ?? '') ?></p>
                    <p><strong>Role:</strong> <?= htmlspecialchars($user['role'] ?? '') ?></p>
                    <?php if (!empty($user['notes'])): ?>
                        <p><strong>Notes:</strong><br><?= nl2br(htmlspecialchars($user['notes'] ?? '')) ?></p>
                    <?php endif; ?>
                    <p><strong>Enabled:</strong><br><?= (int)$user['enabled'] == 1 ? 'Yes' : 'No' ?></p>

                    <div class="mt-4">
                        <?php if (current_user_can('edit_users')): ?>
                            <a href="<?= BASE_URL ?>/employee/users/edit?id=<?= $user_id ?>" class="btn btn-primary me-2">Edit</a>
                        <?php endif; ?>
                        <?php if (current_user_can('delete_users') && $user['enabled'] == 1): ?>
                            <a href="<?= BASE_URL ?>/employee/users/delete?id=<?= $user_id ?>" class="btn btn-danger me-2">Delete</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
