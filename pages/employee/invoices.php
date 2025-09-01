<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage Invoices';

$type = $_GET['type'] ?? null;
$invoice_id = isset($_GET['invoice_id']) ? (int)$_GET['invoice_id'] : null;

$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-2" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
            <?php if (current_user_can('view_invoices')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/invoices" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Invoices</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">

        <!-- Add New Invoice Button -->
        <?php if (is_null($type) && is_null($invoice_id) && current_user_can('create_invoices')): ?>
            <div>
                <a href="?type=add" class="btn btn-success"><i class="fas fa-plus"></i> Add New Invoice</a>
            </div><hr>
        <?php endif; ?>

        <?php if ($type === 'add'): ?>
            <?php if (!current_user_can('create_invoices')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/invoices" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Add New Invoice</h2>

            <!-- add invoice code here -->

        <?php elseif ($invoice_id && $type === 'edit'): ?>
            <?php if (!current_user_can('edit_invoices')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/invoices" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Edit Invoice</h2>

            <!-- edit invoice code here -->

        <?php elseif ($invoice_id && $type === 'delete'): ?>
            <?php if (!current_user_can('delete_invoices')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/invoices" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Delete Invoices</h2>

            <!-- delete invoice code here -->

        <?php elseif ($invoice_id && is_null($type)): ?>
            <?php if (!current_user_can('view_invoices')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/invoices" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">View Invoice</h2>

            <!-- view invoice code here -->

        <?php else: ?>
            <?php if (!current_user_can('view_invoices')) require __DIR__ . '/../errors/no-access.php'; ?>
            <h2>Invoices List</h2>

            <!-- list invoices code here -->

        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
