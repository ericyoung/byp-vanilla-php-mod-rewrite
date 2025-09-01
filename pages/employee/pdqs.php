<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage PDQs';

$type = $_GET['type'] ?? null;
$pdq_id = isset($_GET['pdq_id']) ? (int)$_GET['pdq_id'] : null;

$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-2" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
            <?php if (current_user_can('view_pdqs')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/pdqs" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> PDQs</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">

        <!-- Add New PDQ Button -->
        <?php if (is_null($type) && is_null($pdq_id) && current_user_can('create_pdqs')): ?>
            <div>
                <a href="?type=add" class="btn btn-success"><i class="fas fa-plus"></i> Add New PDQ</a>
            </div><hr>
        <?php endif; ?>

        <?php if ($type === 'add'): ?>
            <?php if (!current_user_can('create_pdqs')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/pdqs" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Add New PDQ</h2>

            <!-- add pdq code here -->

        <?php elseif ($pdq_id && $type === 'edit'): ?>
            <?php if (!current_user_can('edit_pdqs')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/pdqs" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Edit PDQ</h2>

            <!-- edit pdq code here -->

        <?php elseif ($pdq_id && $type === 'delete'): ?>
            <?php if (!current_user_can('delete_pdqs')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/pdqs" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Delete PDQs</h2>

            <!-- delete pdq code here -->

        <?php elseif ($pdq_id && is_null($type)): ?>
            <?php if (!current_user_can('view_pdqs')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/pdqs" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">View PDQ</h2>

            <!-- view pdq code here -->

        <?php else: ?>
            <?php if (!current_user_can('view_pdqs')) require __DIR__ . '/../errors/no-access.php'; ?>
            <h2>PDQs List</h2>

            <!-- list pdqs code here -->

        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
