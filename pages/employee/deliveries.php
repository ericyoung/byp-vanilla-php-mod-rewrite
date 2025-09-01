<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage Deliveries';

$type = $_GET['type'] ?? null;
$delivery_id = isset($_GET['delivery_id']) ? (int)$_GET['delivery_id'] : null;

$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-2" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
            <?php if (current_user_can('view_deliveries')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/deliveries" class="nav-link text-white"><i class="fas fa-shipping-fast fa-fw"></i> Deliveries</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">

        <!-- Add New Delivery Button -->
        <?php if (is_null($type) && is_null($delivery_id) && current_user_can('create_deliveries')): ?>
            <div>
                <a href="?type=add" class="btn btn-primary"><i class="fas fa-plus"></i> Add New Delivery</a>
            </div><hr>
        <?php endif; ?>

        <?php if ($type === 'add'): ?>
            <?php if (!current_user_can('create_deliveries')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/deliveries" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Add New Delivery</h2>

            <!-- add delivery code here -->

        <?php elseif ($delivery_id && $type === 'edit'): ?>
            <?php if (!current_user_can('edit_deliveries')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/deliveries" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Edit Delivery</h2>

            <!-- edit delivery code here -->

        <?php elseif ($delivery_id && $type === 'delete'): ?>
            <?php if (!current_user_can('delete_deliveries')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/deliveries" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Delete Deliveries</h2>

            <!-- delete delivery code here -->

        <?php elseif ($delivery_id && is_null($type)): ?>
            <?php if (!current_user_can('view_deliveries')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/deliveries" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">View Delivery</h2>

            <!-- view delivery code here -->

        <?php else: ?>
            <?php if (!current_user_can('view_deliveries')) require __DIR__ . '/../errors/no-access.php'; ?>
            <h2>Deliveries List</h2>

            <!-- list deliveries code here -->

        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
