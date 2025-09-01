<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage Reports';

$type = $_GET['type'] ?? null;
$report_id = isset($_GET['report_id']) ? (int)$_GET['report_id'] : null;

$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-2" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
            <?php if (current_user_can('view_reports')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/reports" class="nav-link text-white"><i class="fas fa-chart-line fa-fw"></i> Reports</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">

        <!-- Add New Report Button -->
        <?php if (is_null($type) && is_null($report_id) && current_user_can('create_reports')): ?>
            <div>
                <a href="?type=add" class="btn btn-primary"><i class="fas fa-plus"></i> Add New Report</a>
            </div><hr>
        <?php endif; ?>

    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
