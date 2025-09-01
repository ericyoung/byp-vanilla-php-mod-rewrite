<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive']);

$page_title = 'Manage Settings';

$type = $_GET['type'] ?? null;
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-2" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
            <?php if (current_user_can('manage_settings')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/settings" class="nav-link text-white"><i class="fas fa-cogs fa-fw"></i> Settings</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">
        <?php if (!current_user_can('manage_settings')) require __DIR__ . '/../errors/no-access.php'; ?>
        <h2>Settings</h2><hr>

        <!-- add settings code here -->
        <form method="post">

            <div class="row">
                <div class="col-12">
                    <h5>ORDER FORMS</h5>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="invoice_cost_av_order" value="0.00" placeholder="0.00">
                        <label for="invoice_cost_av_order">Initial $ cost for a new order (Audio/Video)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="invoice_cost_sm_order" value="0.00" placeholder="0.00">
                        <label for="invoice_cost_sm_order">Initial $ cost for a new order (Static/Motion)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="av_rush_audio_order" value="125.00" placeholder="125.00">
                        <label for="av_rush_audio_order">$ Cost for a Rush on an Audio order (Audio/Video)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="av_rush_video_order" value="150.00" placeholder="150.00">
                        <label for="av_rush_video_order">$ Cost for a Rush on an Video order (Audio/Video)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="sm_rush_order" value="50.00" placeholder="50.00">
                        <label for="sm_rush_order">$ Cost for a Rush on a Static/Motion order (Static/Motion)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="sm_single_market_admat_set" value="150.00" placeholder="150.00">
                        <label for="sm_single_market_admat_set">$ Cost for Single Market Admat Set (Static/Motion)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="sm_single_market_production_template_set" value="150.00" placeholder="300.00">
                        <label for="sm_single_market_production_template_set">$ Cost for Single Market Production Template Set (Static/Motion)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="sm_single_market_localization_per_market" value="50.00" placeholder="50.00">
                        <label for="sm_single_market_localization_per_market">$ Cost for Single Market Localization Per Market (Static/Motion)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 col-md-6 mt-2">
                    <div class="form-floating">
                        <input type="text" class="form-control" name="sm_single_market_add_venue_logo_per_market" value="50.00" placeholder="50.00">
                        <label for="sm_single_market_add_venue_logo_per_market">$ Cost for Single Market Venue/Sponsor Logo (Static/Motion)</label>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-12 mt-3">
                    <button type="submit" name="button" class="btn btn-primary">Save Settings</button>
                </div>
            </div>






        </form>

    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
