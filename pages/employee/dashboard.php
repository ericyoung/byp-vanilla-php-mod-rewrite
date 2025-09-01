<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/header.php';

if (!isset($_SESSION['user_id'])) {
    // Not logged in → show landing page or redirect to login
    header("Location: {$base_url}/auth/login");
    exit;
}

require_capability('byp_role');

$page_title = 'Employee Dashboard';

?>

<div class="container-fluid bg-dark">


<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-4" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>

            <?php if (current_user_can('view_orders')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="nav-link text-white"><i class="fas fa-shopping-cart fa-fw"></i> Orders</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_deliveries')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/deliveries" class="nav-link text-white"><i class="fas fa-shipping-fast fa-fw"></i> Deliveries</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_invoices')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/invoices" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Invoices</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_recipients')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/recipients/list" class="nav-link text-white"><i class="fas fa-address-book fa-fw"></i> Recipients ✅</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_companies')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/companies/list" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Companies ✅</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_clients')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/clients/list" class="nav-link text-white"><i class="fas fa-users fa-fw"></i> Clients ✅</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_users')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/users/list" class="nav-link text-white"><i class="fas fa-users fa-fw"></i> Users ✅</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_artists')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/artists/list" class="nav-link text-white"><i class="fas fa-guitar fa-fw"></i> Artists ✅</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_tours')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/tours/list" class="nav-link text-white"><i class="fas fa-route fa-fw"></i> Tours ✅</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_venues')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/venues/list" class="nav-link text-white"><i class="fas fa-route fa-fw"></i> Venues ✅</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_assets')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/assets" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Assets</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_reports')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/reports" class="nav-link text-white"><i class="fas fa-chart-line fa-fw"></i> Reports</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_revisions')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/revisions" class="nav-link text-white"><i class="fas fa-chart-line fa-fw"></i> Revisions</a></li>
            <?php endif; ?>

            <?php if (current_user_can('view_audits')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/audits" class="nav-link text-white"><i class="fas fa-chart-line fa-fw"></i> Audits</a></li>
            <?php endif; ?>

            <?php if (current_user_can('manage_settings')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/settings" class="nav-link text-white"><i class="fas fa-cogs fa-fw"></i> Settings</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white mt-4">
        <h2 class="mb-4"><i class="fas fa-home"></i> <?php echo $page_title ?></h2>

        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <i class="fas fa-table"></i> Recent Users
            </div>
            <div class="card-body p-0">
                <table class="table table-striped mb-0">
                    <thead class="table-dark">
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Role</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- ✅ Dummy rows -->
                        <tr><td>1</td><td>eric</td><td>youngeric@gmail.com</td><td>admin</td></tr>
                        <tr><td>2</td><td>jane</td><td>jane@example.com</td><td>executive</td></tr>
                        <tr><td>3</td><td>john</td><td>john@example.com</td><td>accounts</td></tr>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>


<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
