<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('create_orders');

$page_title = 'Edit Static/Motion Order';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

$order_id = (int)($_GET['id'] ?? 0);
if ($order_id <= 0) {
    http_response_code(404);
    exit('Order not found.');
}

// get clients for form
$stmt = $conn->query("SELECT clients.id as client_id, companies.id as company_id, users.full_name, users.email, users.primary_phone, companies.company_name
    FROM users INNER JOIN clients on clients.user_id=users.id INNER JOIN companies on companies.id=clients.company_id
    WHERE users.role = 'client' or users.role = 'client_admin' ORDER BY users.full_name ASC");
$clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// get settings for form
$stmt = $conn->query("SELECT setting_key, setting_value FROM settings
    WHERE setting_key IN ('invoice_cost_sm_order', 'rush_order', 'single_market_admat_set', 'single_market_production_template_set', 'single_market_localization_per_market', 'single_market_add_venue_logo_per_market')");
$settings = [
    'invoice_cost_sm_order' => '0.00',
    'rush_order' => '50.00',
    'single_market_admat_set' => '150.00',
    'single_market_production_template_set' => '150.00',
    'single_market_localization_per_market' => '50.00',
    'single_market_add_venue_logo_per_market' => '50.00',
];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// get form invoice costs
$rush_order = number_format((float)$settings['rush_order'], 2);

// get tours for form
$stmt = $conn->query("
  SELECT
    t.id  AS tour_id,
    t.tour_name AS tour_name,
    t.intro_line AS intro_line,
    t.outro_line AS outro_line,
    t.produced_by AS produced_by,
    COALESCE(
      GROUP_CONCAT(DISTINCT CASE WHEN ta.headliner = 1 THEN a.artist_name END
                   ORDER BY a.artist_name SEPARATOR ', '),
      ''
    ) AS headliner,
    COALESCE(
      GROUP_CONCAT(DISTINCT CASE WHEN ta.headliner = 0 THEN a.artist_name END
                   ORDER BY a.artist_name SEPARATOR ', '),
      ''
    ) AS support
  FROM tours AS t
  LEFT JOIN tours_artists AS ta
    ON ta.tour_id = t.id
  LEFT JOIN artists AS a
    ON a.id = ta.artist_id
  GROUP BY
    t.id, t.tour_name, t.intro_line, t.outro_line, t.produced_by
  ORDER BY t.tour_name;
");
$tours = $stmt->fetchAll(PDO::FETCH_ASSOC);

// get artists for form
$stmt = $conn->query("SELECT id, artist_name FROM artists WHERE enabled=1 ORDER BY artist_name ASC");
$artists = $stmt->fetchAll(PDO::FETCH_ASSOC);

// get venues for form
$stmt = $conn->query("SELECT DISTINCT * FROM venues WHERE enabled=1 ORDER BY venue_name ASC");
$venues = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Load existing order data
$stmt = $conn->prepare("
    SELECT o.*, sm.*
    FROM orders o
    JOIN orders_static_motion sm ON sm.order_id = o.id
    WHERE o.id = :id
");
$stmt->execute([':id' => $order_id]);
$current = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$current) {
    http_response_code(404);
    exit('Order not found.');
}

// Initialize form variables with existing data
$revision_of_order_id = $current['revision_of_order_id'] ?? null;
$company_id = $current['company_id'] ?? '';
$client_id = $current['client_id'] ?? '';
$account_rep_id = $current['account_rep_id'] ?? '';
$tour_id = $current['tour_id'] ?? '';
// Get client information if client_id exists
$promoter_name = '';
$promoter_company = '';
$promoter_email = '';
$promoter_phone = '';

if (!empty($client_id)) {
    $client_stmt = $conn->prepare("
        SELECT u.full_name, u.email, u.primary_phone, c.company_name
        FROM clients cl
        INNER JOIN users u ON cl.user_id = u.id
        INNER JOIN companies c ON cl.company_id = c.id
        WHERE cl.id = ?
    ");
    $client_stmt->execute([$client_id]);
    $client_data = $client_stmt->fetch(PDO::FETCH_ASSOC);

    if ($client_data) {
        $promoter_name = $client_data['full_name'] ?? '';
        $promoter_company = $client_data['company_name'] ?? '';
        $promoter_email = $client_data['email'] ?? '';
        $promoter_phone = $client_data['primary_phone'] ?? '';
    }
}

$needed_by = $current['needed_by'] ?? '';
$order_rush = (int)($current['order_rush'] ?? 0);
$delivery_email = $current['delivery_email'] ?? '';
$delivery_email_alt = $current['delivery_email_alt'] ?? '';
$po_number = $current['po_number'] ?? '';
$additional_delivery_instructions = $current['additional_delivery_instructions'] ?? '';
$headliner = $current['headliner'] ?? '';
$support = $current['support'] ?? '';
$markets_json = $current['markets_json'] ?? '';

$single_market_admat_set = (int)($current['single_market_admat_set'] ?? 0);
$single_market_production_template_set = (int)($current['single_market_production_template_set'] ?? 0);
$single_market_localization_add_market = (int)($current['single_market_localization_add_market'] ?? 0);
$single_market_localization_add_logo = (int)($current['single_market_localization_add_logo'] ?? 0);
$single_market_localization_additional_instructions = $current['single_market_localization_additional_instructions'] ?? '';
$single_market_custom_size_standard = (int)($current['single_market_custom_size_standard'] ?? 0);
$single_market_custom_size_standard_json = $current['single_market_custom_size_standard_json'] ?? '';
$single_market_custom_size_spec_sheet = (int)($current['single_market_custom_size_spec_sheet'] ?? 0);
$single_market_custom_size_spec_sheet_json = $current['single_market_custom_size_spec_sheet_json'] ?? '';
$single_market_custom_sizes_additional_instructions = $current['single_market_custom_sizes_additional_instructions'] ?? '';

// Animated asset package fields
$animated_asset_social_banner = (int)($current['animated_asset_social_banner'] ?? 0);
$animated_asset_social = (int)($current['animated_asset_social'] ?? 0);
$animated_asset_banner = (int)($current['animated_asset_banner'] ?? 0);
$animated_assets_localization_add_ticketing_link = (int)($current['animated_assets_localization_add_ticketing_link'] ?? 0);
$animated_assets_localization_add_logo = (int)($current['animated_assets_localization_add_logo'] ?? 0);
$animated_assets_localization_additional_instructions = $current['animated_assets_localization_additional_instructions'] ?? '';
$animated_assets_custom_size_standard = (int)($current['animated_assets_custom_size_standard'] ?? 0);
$animated_assets_custom_size_spec_sheet = (int)($current['animated_assets_custom_size_spec_sheet'] ?? 0);
$animated_assets_custom_sizes_localization_add_ticketing_link = (int)($current['animated_assets_custom_sizes_localization_add_ticketing_link'] ?? 0);
$animated_assets_custom_sizes_localization_add_logo = (int)($current['animated_assets_custom_sizes_localization_add_logo'] ?? 0);
$animated_assets_custom_sizes_additional_instructions = $current['animated_assets_custom_sizes_additional_instructions'] ?? '';
$animated_assets_custom_size_standard_json = $current['animated_assets_custom_size_standard_json'] ?? '';
$animated_assets_custom_size_spec_sheet_json = $current['animated_assets_custom_size_spec_sheet_json'] ?? '';

$notes = $current['notes'] ?? '';
$enabled = (int)($current['enabled'] ?? 1);

// Parse markets data for display
$parsed_markets = [];
if ($markets_json) {
    try {
        $parsed_markets = json_decode($markets_json, true) ?: [];
        // Debug: Let's see what we actually have
        error_log("DEBUG: markets_json raw: " . $markets_json);
        error_log("DEBUG: parsed_markets: " . print_r($parsed_markets, true));
    } catch (Exception $e) {
        error_log("DEBUG: JSON decode error: " . $e->getMessage());
        $parsed_markets = [];
    }
}
// Ensure at least one market for the form
if (empty($parsed_markets)) {
    $parsed_markets = [['market' => '', 'venue' => '', 'venue_id' => '', 'ticketing_link' => '', 'show_dates' => []]];
    error_log("DEBUG: Using empty default market");
} else {
    error_log("DEBUG: Using " . count($parsed_markets) . " markets from database");
}

// Parse custom sizes data for JavaScript
$parsed_single_market_custom_sizes = [];
$parsed_single_market_spec_sheet_sizes = [];
$parsed_animated_assets_custom_sizes = [];
$parsed_animated_assets_spec_sheet_sizes = [];

if (!empty($single_market_custom_size_standard_json)) {
    try {
        $parsed_single_market_custom_sizes = json_decode($single_market_custom_size_standard_json, true) ?: [];
    } catch (Exception $e) {
        $parsed_single_market_custom_sizes = [];
    }
}

if (!empty($single_market_custom_size_spec_sheet_json)) {
    try {
        $parsed_single_market_spec_sheet_sizes = json_decode($single_market_custom_size_spec_sheet_json, true) ?: [];
    } catch (Exception $e) {
        $parsed_single_market_spec_sheet_sizes = [];
    }
}

if (!empty($animated_assets_custom_size_standard_json)) {
    try {
        $parsed_animated_assets_custom_sizes = json_decode($animated_assets_custom_size_standard_json, true) ?: [];
    } catch (Exception $e) {
        $parsed_animated_assets_custom_sizes = [];
    }
}

if (!empty($animated_assets_custom_size_spec_sheet_json)) {
    try {
        $parsed_animated_assets_spec_sheet_sizes = json_decode($animated_assets_custom_size_spec_sheet_json, true) ?: [];
    } catch (Exception $e) {
        $parsed_animated_assets_spec_sheet_sizes = [];
    }
}

// Handle UPDATE
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = 'Invalid CSRF token.';

    // Parent (orders)
    $company_id = (int)($_POST['company_id'] ?? 0);
    $client_id = (int)($_POST['client_id'] ?? 0);
    $account_rep_id = (int)($_POST['account_rep_id'] ?? 0);
    $revision_id = isset($_POST['revision_of_order_id']) && $_POST['revision_of_order_id'] !== ''
                    ? (int)$_POST['revision_of_order_id'] : null;

    // Child (orders_static_motion) required
    $needed_by = trim($_POST['needed_by'] ?? '');
    $headliner = trim($_POST['headliner'] ?? '');
    $delivery_email = trim($_POST['delivery_email'] ?? '');

    // Optional child fields
    $promoter_name = trim($_POST['promoter_name'] ?? '');
    $promoter_company = trim($_POST['promoter_company'] ?? '');
    $promoter_email = trim($_POST['promoter_email'] ?? '');
    $promoter_phone = trim($_POST['promoter_phone'] ?? '');
    $delivery_email_alt = trim($_POST['delivery_email_alt'] ?? '');
    $po_number = trim($_POST['po_number'] ?? '');
    $additional_delivery_instructions = trim($_POST['additional_delivery_instructions'] ?? '');
    $support = trim($_POST['support'] ?? '');
    $localization_additional_instructions = trim($_POST['single_market_localization_additional_instructions'] ?? '');
    $single_market_custom_sizes_additional_instructions = trim($_POST['single_market_custom_sizes_additional_instructions'] ?? '');
    $animated_assets_localization_additional_instructions = trim($_POST['animated_assets_localization_additional_instructions'] ?? '');
    $animated_assets_custom_sizes_additional_instructions = trim($_POST['animated_assets_custom_sizes_additional_instructions'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $tour_id = (int)($_POST['tour_id'] ?? 0);

    // Process market data
    $markets_json = null;
    if (!empty($_POST['market']) && is_array($_POST['market'])) {
        error_log("DEBUG: Raw POST market data: " . print_r($_POST['market'], true));

        // Process and combine primary_date and additional show_dates for each market
        $processed_markets = [];
        foreach ($_POST['market'] as $market_data) {
            $primary_date = $market_data['primary_date'] ?? '';
            $additional_dates = $market_data['show_dates'] ?? '';

            // Combine primary date with additional dates
            $all_dates = [];
            if (!empty($primary_date)) {
                $all_dates[] = $primary_date;
            }
            if (!empty($additional_dates)) {
                $additional_array = explode(', ', $additional_dates);
                $additional_array = array_filter($additional_array, function($date) { return !empty(trim($date)); });
                $all_dates = array_merge($all_dates, $additional_array);
            }

            // Remove duplicates and sort
            $all_dates = array_unique($all_dates);
            sort($all_dates);

            $processed_markets[] = [
                'market' => $market_data['market'] ?? '',
                'venue' => $market_data['venue'] ?? '',
                'venue_id' => $market_data['venue_id'] ?? '',
                'ticketing_link' => $market_data['ticketing_link'] ?? '',
                'show_dates' => $all_dates
            ];
        }

        // Reindex the array to remove gaps and ensure proper JSON array structure
        $reindexed_markets = array_values($processed_markets);
        error_log("DEBUG: Processed and reindexed markets: " . print_r($reindexed_markets, true));

        $markets_json = json_encode($reindexed_markets);
        error_log("DEBUG: Markets JSON being saved: " . $markets_json);
    }

    // Process custom size data
    $single_market_custom_size_standard_json = null;
    if (!empty($_POST['single_market_custom_size_standard']) && is_array($_POST['single_market_custom_size_standard'])) {
        $single_market_custom_size_standard_json = json_encode($_POST['single_market_custom_size_standard']);
    }

    // Process custom spec sheet data
    $single_market_custom_size_spec_sheet_json = null;
    if (!empty($_POST['single_market_custom_sizes_spec_sheet']) && is_array($_POST['single_market_custom_sizes_spec_sheet'])) {
        $single_market_custom_size_spec_sheet_json = json_encode($_POST['single_market_custom_sizes_spec_sheet']);
    }

    // Process animated assets custom sizes
    $animated_assets_custom_size_standard_json = null;
    if (!empty($_POST['animated_assets_custom_size_standard']) && is_array($_POST['animated_assets_custom_size_standard'])) {
        $animated_assets_custom_size_standard_json = json_encode($_POST['animated_assets_custom_size_standard']);
    }

    // Process animated assets custom spec sheet
    $animated_assets_custom_size_spec_sheet_json = null;
    if (!empty($_POST['animated_assets_custom_sizes_spec_sheet']) && is_array($_POST['animated_assets_custom_sizes_spec_sheet'])) {
        $animated_assets_custom_size_spec_sheet_json = json_encode($_POST['animated_assets_custom_sizes_spec_sheet']);
    }

    if ($company_id <= 0) $errors[] = 'Company is required.';
    if ($client_id <= 0) $errors[] = 'Client is required.';
    if ($needed_by === '') $errors[] = 'Needed by date is required.';
    if ($headliner === '') $errors[] = 'Headliner is required.';
    if ($delivery_email === '') $errors[] = 'Delivery email is required.';

    if (!$errors) {
        try {
            $conn->beginTransaction();

            // 1) Update orders
            $stmt = $conn->prepare("
                UPDATE orders
                SET revision_of_order_id = :revision_of_order_id, company_id = :company_id,
                    client_id = :client_id, account_rep_id = :account_rep_id
                WHERE id = :id
            ");
            $stmt->execute([
                'revision_of_order_id' => $revision_id,
                'company_id' => $company_id,
                'client_id' => $client_id,
                'account_rep_id' => $account_rep_id,
                'id' => $order_id,
            ]);

            // 2) Update orders_static_motion
            $stmt = $conn->prepare("
                UPDATE orders_static_motion SET
                    needed_by = :needed_by, order_rush = :order_rush,
                    delivery_email = :delivery_email, delivery_email_alt = :delivery_email_alt,
                    po_number = :po_number, additional_delivery_instructions = :additional_delivery_instructions,
                    headliner = :headliner, support = :support,
                    markets_json = :markets_json,
                    single_market_admat_set = :single_market_admat_set,
                    single_market_production_template_set = :single_market_production_template_set,
                    single_market_localization_add_market = :single_market_localization_add_market,
                    single_market_localization_add_logo = :single_market_localization_add_logo,
                    single_market_localization_additional_instructions = :single_market_localization_additional_instructions,
                    single_market_custom_size_standard = :single_market_custom_size_standard,
                    single_market_custom_size_standard_json = :single_market_custom_size_standard_json,
                    single_market_custom_size_spec_sheet = :single_market_custom_size_spec_sheet,
                    single_market_custom_size_spec_sheet_json = :single_market_custom_size_spec_sheet_json,
                    single_market_custom_sizes_additional_instructions = :single_market_custom_sizes_additional_instructions,
                    animated_asset_social_banner = :animated_asset_social_banner,
                    animated_asset_social = :animated_asset_social,
                    animated_asset_banner = :animated_asset_banner,
                    animated_assets_localization_add_ticketing_link = :animated_assets_localization_add_ticketing_link,
                    animated_assets_localization_add_logo = :animated_assets_localization_add_logo,
                    animated_assets_localization_additional_instructions = :animated_assets_localization_additional_instructions,
                    animated_assets_custom_size_standard = :animated_assets_custom_size_standard,
                    animated_assets_custom_size_standard_json = :animated_assets_custom_size_standard_json,
                    animated_assets_custom_size_spec_sheet = :animated_assets_custom_size_spec_sheet,
                    animated_assets_custom_size_spec_sheet_json = :animated_assets_custom_size_spec_sheet_json,
                    animated_assets_custom_sizes_localization_add_ticketing_link = :animated_assets_custom_sizes_localization_add_ticketing_link,
                    animated_assets_custom_sizes_localization_add_logo = :animated_assets_custom_sizes_localization_add_logo,
                    animated_assets_custom_sizes_additional_instructions = :animated_assets_custom_sizes_additional_instructions,
                    tour_id = :tour_id, notes = :notes
                WHERE order_id = :order_id
            ");
            $stmt->execute([
                'needed_by' => !empty($needed_by) ? $needed_by : null,
                'order_rush' => isset($_POST['order_rush']) ? 1 : 0,
                'delivery_email' => $delivery_email,
                'delivery_email_alt' => $delivery_email_alt,
                'po_number' => $po_number,
                'additional_delivery_instructions' => $additional_delivery_instructions,
                'headliner' => $headliner,
                'support' => $support,
                'markets_json' => $markets_json,
                'single_market_admat_set' => isset($_POST['single_market_admat_set']) ? 1 : 0,
                'single_market_production_template_set' => isset($_POST['single_market_production_template_set']) ? 1 : 0,
                'single_market_localization_add_market' => isset($_POST['single_market_localization_add_market']) ? 1 : 0,
                'single_market_localization_add_logo' => isset($_POST['single_market_localization_add_logo']) ? 1 : 0,
                'single_market_localization_additional_instructions' => $localization_additional_instructions,
                'single_market_custom_size_standard' => isset($_POST['single_market_custom_size_standard']) ? 1 : 0,
                'single_market_custom_size_standard_json' => $single_market_custom_size_standard_json,
                'single_market_custom_size_spec_sheet' => isset($_POST['single_market_custom_size_spec_sheet']) ? 1 : 0,
                'single_market_custom_size_spec_sheet_json' => $single_market_custom_size_spec_sheet_json,
                'single_market_custom_sizes_additional_instructions' => $single_market_custom_sizes_additional_instructions,
                'animated_asset_social_banner' => isset($_POST['animated_asset_social_banner']) ? 1 : 0,
                'animated_asset_social' => isset($_POST['animated_asset_social']) ? 1 : 0,
                'animated_asset_banner' => isset($_POST['animated_asset_banner']) ? 1 : 0,
                'animated_assets_localization_add_ticketing_link' => isset($_POST['animated_assets_localization_add_ticketing_link']) ? 1 : 0,
                'animated_assets_localization_add_logo' => isset($_POST['animated_assets_localization_add_logo']) ? 1 : 0,
                'animated_assets_localization_additional_instructions' => $animated_assets_localization_additional_instructions,
                'animated_assets_custom_size_standard' => isset($_POST['animated_assets_custom_size_standard']) ? 1 : 0,
                'animated_assets_custom_size_standard_json' => $animated_assets_custom_size_standard_json,
                'animated_assets_custom_size_spec_sheet' => isset($_POST['animated_assets_custom_size_spec_sheet']) ? 1 : 0,
                'animated_assets_custom_size_spec_sheet_json' => $animated_assets_custom_size_spec_sheet_json,
                'animated_assets_custom_sizes_localization_add_ticketing_link' => isset($_POST['animated_assets_custom_sizes_localization_add_ticketing_link']) ? 1 : 0,
                'animated_assets_custom_sizes_localization_add_logo' => isset($_POST['animated_assets_custom_sizes_localization_add_logo']) ? 1 : 0,
                'animated_assets_custom_sizes_additional_instructions' => $animated_assets_custom_sizes_additional_instructions,
                'tour_id' => $tour_id ?: null,
                'notes' => $notes,
                'order_id' => $order_id,
            ]);

            $conn->commit();
            $_SESSION['flash_success'] = "Static/Motion order updated successfully.";
            header("Location: " . BASE_URL . "/employee/orders/sm/edit?id=" . $order_id);
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $errors[] = 'Failed to update order. Please try again.';
            // $errors[] = $e->getMessage(); // uncomment during dev if needed
        }
    }
}

// BEGIN HTML OUTPUT
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar (collapsible on small screens) -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item">
                        <a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white">
                            <i class="fas fa-home fa-fw"></i> Dashboard
                        </a>
                    </li>
                    <?php if (current_user_can('view_orders')): ?>
                        <li class="nav-item">
                            <a href="<?= BASE_URL ?>/employee/orders/list" class="nav-link text-white">
                                <i class="fas fa-route fa-fw"></i> Orders
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Orders Menu
            </button>

            <div class="mb-4">

                <?php if (!empty($_SESSION['flash_success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['flash_success'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>

                <?php if (!empty($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['flash_error'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>

                <?php if ($errors): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?php foreach ($errors as $error): ?>
                            <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                        <?php endforeach; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="d-grid d-md-inline">
                            <a href="<?= BASE_URL ?>/employee/orders/list" class="btn btn-primary mt-3 mb-4">
                                <i class="fas fa-arrow-left"></i> Back to Orders
                            </a>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                  <div>
                    <h1 class="text-white mb-1">Edit Static/Motion Order #<?= $order_id ?></h1>
                    <nav aria-label="breadcrumb">
                      <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/" class="text-light">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="text-light">Orders</a></li>
                        <li class="breadcrumb-item active text-secondary" aria-current="page">Edit SM Order #<?= $order_id ?></li>
                      </ol>
                    </nav>
                  </div>
                </div>

            </div>

            <!-- Order Form -->
            <form method="post" enctype="multipart/form-data">

                <!-- Order Information -->
                <div class="card bg-dark mb-4">
                    <div class="card-header bg-primary">
                        <h4 class="mb-0">Order Information</h4>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6 col-12">
                                <!-- Hidden IDs (used when you choose from the modal) -->
                                <input type="hidden" name="client_id"  value="<?= htmlspecialchars($client_id ?? '') ?>">
                                <input type="hidden" name="company_id" value="<?= htmlspecialchars($company_id ?? '') ?>">
                                <div class="mb-3">
                                    <label class="form-label">Promoter Name</label>
                                    <input type="text" name="promoter_name" class="form-control"
                                           value="<?= htmlspecialchars($promoter_name ?? '') ?>" autocomplete="off">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Promoter Company</label>
                                    <input type="text" name="promoter_company" class="form-control"
                                           value="<?= htmlspecialchars($promoter_company ?? '') ?>" autocomplete="off">
                                </div>
                            </div>
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label class="form-label">Promoter Email</label>
                                    <input type="email" name="promoter_email" class="form-control"
                                           value="<?= htmlspecialchars($promoter_email ?? '') ?>" autocomplete="off">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Promoter Phone</label>
                                    <input type="text" name="promoter_phone" class="form-control"
                                           value="<?= htmlspecialchars($promoter_phone ?? '') ?>"
                                           autocomplete="off">
                                </div>
                            </div>
                            <div class="col-md-12 col-12 d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#clientModal">
                                    <i class="fas fa-search"></i> Search for Client
                                </button>
                                <button type="button" id="clearClientLink" class="btn btn-outline-secondary mb-3 <?= !empty($client_id) ? '' : 'd-none' ?>">
                                    Unlink client
                                </button>
                                <span id="clientLinkBadge" class="badge bg-info mb-3 <?= !empty($client_id) ? '' : 'd-none' ?>">Linked to client</span>
                            </div>
                        </div>
                    </div>
                </div>

                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="revision_of_order_id" value="<?= htmlspecialchars($revision_of_order_id ?? '') ?>">
                <input type="hidden" name="tour_id" id="tour_id" value="<?= htmlspecialchars($tour_id ?? '') ?>">

                <!-- Due Date -->
                <div class="card mb-4 bg-dark">
                    <div class="card-header bg-primary">
                        <h4 class="mb-0">1. Due Date</h4>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label class="form-label">Needed By <span class="text-danger">*</span></label>
                                    <input type="date" name="needed_by" autocomplete="off" class="form-control" value="<?= htmlspecialchars($needed_by ?? '') ?>" required style="width: 250px">
                                </div>
                            </div>
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label class="form-check-label mx-2 text-danger" for="order_rush"><br>
                                        <input class="form-check-input" type="checkbox" value="1" id="order_rush" name="order_rush" data-invoice-cost="50.00" <?= $order_rush ? 'checked' : '' ?>>
                                        <span class="mx-1">MAKE THIS A RUSH ORDER ($50)</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <div class="alert alert-primary">
                                        1 hour turnaround for Internet Rush orders from 9am – 5pm CST
                                        <br>Standard orders begin processing at 1:30pm CST, with a 5pm cutoff. $50 service charge added for rush orders.
                                        <br>Orders received after 5pm will be marked as Rush when needed for the same day.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Delivery Info -->
                <div class="card mb-4 bg-dark">
                    <div class="card-header bg-primary">
                        <h4 class="mb-0">2. Delivery Info</h4>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label class="form-label">Delivery Email <span class="text-danger">*</span></label>
                                    <input type="email" name="delivery_email" class="form-control" required
                                           value="<?= htmlspecialchars($delivery_email ?? '') ?>" autocomplete="off">
                                </div>
                            </div>
                            <div class="col-md-6 col-12">
                                <div class="mb-3">
                                    <label class="form-label">Alternate Delivery Email</label>
                                    <input type="email" name="delivery_email_alt" class="form-control"
                                           value="<?= htmlspecialchars($delivery_email_alt ?? '') ?>" autocomplete="off">
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <label class="form-label">PO Number</label>
                                    <input type="text" name="po_number" class="form-control"
                                           value="<?= htmlspecialchars($po_number ?? '') ?>" autocomplete="off">
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <label class="form-label">Additional Delivery Instructions</label>
                                    <textarea name="additional_delivery_instructions" rows="3" class="form-control"><?= htmlspecialchars($additional_delivery_instructions ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Market Information with populated markets -->
                <div class="card mb-4 bg-dark">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">3. Market Information</h5>
                    </div>
                    <div class="card-body bg-dark text-white">
                        <div class="row g-3 mt-2">
                            <div class="col-md-12 col-12">
                                <div class="mb-12">
                                    <label class="form-label">
                                        Headliner <span class="text-danger">*</span>
                                        <button type="button" id="unlinkTourBtn" class="btn btn-sm btn-outline-warning ms-2 <?= empty($tour_id) ? 'd-none' : '' ?>">
                                            Unlink Tour
                                        </button>
                                    </label><br>
                                    <textarea name="headliner" id="headliner" rows="3" cols="50" required class="form-control"><?= htmlspecialchars($headliner ?? '') ?></textarea>
                                    <div class="invalid-feedback">
                                        Headliner is required
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3 mt-1">
                            <div class="col-md-12 col-12">
                                <div class="mb-12">
                                    <label class="form-label">Support</label><br>
                                    <textarea name="support" id="support" rows="3" cols="50" class="form-control"><?= htmlspecialchars($support ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3 mt-2">
                            <div class="col-md-12 col-12">
                                <div class="mb-12">
                                    <button type="button" class="btn btn-outline-primary mb-3 me-2" data-bs-toggle="modal" data-bs-target="#tourModal">
                                        <i class="fas fa-search"></i> Tour Lookup
                                    </button>
                                    <button type="button" class="btn btn-outline-primary mb-3 me-2" data-bs-toggle="modal" data-bs-target="#artistModal">
                                        <i class="fas fa-search"></i> Artist Lookup
                                    </button>
                                    <small class="text-muted d-block mt-2">
                                        <i class="fas fa-info-circle"></i>
                                        Use Tour Lookup to fill both headliner and support, or Artist Lookup to add individual artists. For venue lookups, use the "Venue" button next to each market below.
                                    </small>
                                </div>
                            </div>
                        </div>

                        <div id="markets-container">
                            <!-- DEBUG: Let's see what markets we have -->
                            <?php if (isset($_GET['debug'])): ?>
                                <div class="alert alert-info">
                                    <strong>DEBUG INFO:</strong><br>
                                    Raw markets_json: <?= htmlspecialchars($markets_json ?? 'NULL') ?><br>
                                    Parsed markets count: <?= count($parsed_markets) ?><br>
                                    Parsed markets: <pre><?= htmlspecialchars(print_r($parsed_markets, true)) ?></pre>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($parsed_markets as $index => $market): ?>
                            <div class="market-block market-multiplier mb-4">
                                <!-- Hidden venue_id for this market -->
                                <input type="hidden" name="market[<?= $index ?>][venue_id]" value="<?= htmlspecialchars($market['venue_id'] ?? '') ?>">
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12 market-label fw-bold"><?= $index === 0 ? 'PRIMARY MARKET' : 'MARKET ' . ($index + 1) ?></div><hr>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-4 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">City <span class="text-danger">*</span></label><br>
                                            <input type="text" name="market[<?= $index ?>][market]" rows="3" cols="50" class="form-control" value="<?= htmlspecialchars($market['market'] ?? '') ?>" required>
                                            <div class="invalid-feedback">City/Market is required</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">Venue <span class="text-danger">*</span></label><br>
                                            <input type="text" name="market[<?= $index ?>][venue]" rows="3" cols="50" class="form-control" value="<?= htmlspecialchars($market['venue'] ?? '') ?>" required>
                                            <div class="invalid-feedback">Venue is required</div>
                                        </div>
                                    </div>
                                    <div class="col-md-2">
                                        <div class="mb-12">
                                            <label class="form-label">&nbsp;</label><br>
                                            <button type="button" class="btn btn-outline-secondary btn-sm venue-lookup-btn" data-bs-toggle="modal" data-bs-target="#venueModal">
                                                <i class="fas fa-search"></i> Venue
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12">
                                        <div class="mb-12">
                                            <label class="form-label">Ticketing Link</label><br>
                                            <input type="text" name="market[<?= $index ?>][ticketing_link]" rows="3" cols="50" class="form-control" value="<?= htmlspecialchars($market['ticketing_link'] ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="row g-3 bg-dark border rounded">
                                        <div class="event-date-block col-md-12">
                                            <div class="row g-3">
                                                <div class="col-md-12">
                                                    <div class="mb-3">
                                                        <label class="form-label">Show Date(s) <span class="text-danger">*</span></label>
                                                        <div class="row g-2">
                                                            <div class="col-md-4">
                                                                <?php
                                                                $show_dates = $market['show_dates'] ?? [];
                                                                if (is_string($show_dates)) {
                                                                    $show_dates = explode(', ', $show_dates);
                                                                }
                                                                $first_date = !empty($show_dates) ? $show_dates[0] : '';
                                                                ?>
                                                                <input type="date" name="market[<?= $index ?>][primary_date]" class="form-control primary_date_picker" style="width: 100%;" value="<?= htmlspecialchars($first_date) ?>">
                                                                <small class="form-text text-muted">Primary show date</small>
                                                            </div>
                                                            <div class="col-md-8">
                                                                <?php
                                                                // Show only additional dates (excluding the first one in the date picker)
                                                                $additional_dates = array_slice($show_dates, 1);
                                                                $additional_dates_text = !empty($additional_dates) ? implode(', ', $additional_dates) : '';
                                                                ?>
                                                                <div class="additional-dates-container">
                                                                    <input type="text" name="market[<?= $index ?>][show_dates]" class="form-control additional_show_dates mb-2" placeholder="Additional dates will appear here" value="<?= htmlspecialchars($additional_dates_text) ?>">

                                                                    <div class="input-group">
                                                                        <input type="date" class="form-control additional_date_picker" placeholder="Select additional date">
                                                                        <button type="button" class="btn btn-outline-primary add-selected-date-btn" title="Add selected date">
                                                                            <i class="fas fa-plus"></i> Add Date
                                                                        </button>
                                                                    </div>
                                                                </div>
                                                                <small class="form-text text-muted">Click the calendar icon to add additional dates</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php if ($index > 0): ?>
                                <div class="row g-3">
                                    <div class="col-12">
                                        <button type="button" class="btn btn-outline-danger btn-sm mt-2 remove-market-btn">
                                            <i class="fas fa-trash"></i> Remove Market
                                        </button>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-3 col-12">
                                <div class="mb-3">
                                    <button type="button" id="add-market-btn" class="btn btn-outline-primary">Add Another Market</button>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Static/Motion Asset Orders -->
                <div class="card mb-4 bg-dark">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">4. Static/Motion Asset Orders</h5>
                    </div>

                    <!-- single market -->
                    <div class="card-body bg-dark text-white">
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <h3 class="text-light">SINGLE MARKET LICENSE PACKAGES</h3>
                                    <div class="alert alert-primary">
                                        North American Licensing Agreement: Single License art orders are approved for use in North America only within the market purchased from Bill Young Productions (BYP). By using this art, you agree not to distribute, modify or use this art in an unlicensed market. All materials are © Copyright 2025 BYP Bill Young Productions, Inc
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <input class="form-check-input" type="checkbox" value="1" id="single_market_admat_set" name="single_market_admat_set" data-invoice-cost="150.00" data-invoice-multiplier="market-multiplier" <?= $single_market_admat_set ? 'checked' : '' ?>>
                                    <label class="form-check-label mx-2" for="single_market_admat_set">
                                        <b class="text-secondary">Admat Set ($150 per Market)</b><br>
                                        <span class="mx-4 text-white">Vertical, Horizontal & Square Admats • Template Files • 300 DPI</span><br>
                                        <span class="mx-4 text-white">Artist Approved Style Guide</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="single_market_production_template_set" name="single_market_production_template_set" data-invoice-cost="300.00" data-invoice-multiplier="market-multiplier" <?= $single_market_production_template_set ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-2" for="single_market_production_template_set">
                                            <b class="text-secondary">Production Template Set ($300 per Market)</b><br>
                                            <span class="mx-4 text-white">3 Admats: Vertical, Horizontal & Square • Template Files • 300 DPI</span><br>
                                            <span class="mx-4 text-white">Artist Approved Style Guide</span><br>
                                            <span class="mx-4 text-white">5 Social Sizes: 1080x1080, 1080x1920, 1080x1350, 1200x628, 800x419 • Template Files • 300 DPI</span><br>
                                            <span class="mx-4 text-white">6 Banner Sizes: 160x600, 300x250, 300x600, 320x50, 728x90, 970x250 • Template Files • 300 DPI</span><br>
                                            <span class="mx-4 text-white">1 Print Size: 11x17 • Template File • 300 DPI</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="ms-3">
                                    <h5 class="mb-2 text-light">LOCALIZATION</h5>
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="single_market_localization_add_market" name="single_market_localization_add_market" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier" <?= $single_market_localization_add_market ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="single_market_localization_add_market">
                                            Add date, venue and ticketing localization. $50 per market. Additional changes after delivery will incur additional charges.
                                        </label>
                                    </div>
                                </div>
                                <div class="ms-3 mt-2">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="single_market_localization_add_logo" name="single_market_localization_add_logo" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier" <?= $single_market_localization_add_logo ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="single_market_localization_add_logo">
                                            Add venue or sponsor logo. $50 per market. Additional changes after delivery will incur additional charges. Upload logo(s) at bottom of order form. Logo inclusions dependent on artist management approval.
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="ms-3 mt-4">
                                    <label class="form-label text-white">Additional Instructions</label><br>
                                    <textarea name="single_market_localization_additional_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($single_market_localization_additional_instructions ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="ms-3"><br>
                                    <h5 class="mb-2 text-light">A LA CARTE / CUSTOM STATIC SIZES</h5>
                                    <div class="alert alert-primary">
                                        Custom sizes of approved designs can be ordered here including Billboards, Digital Billboards, Flyers, Posters and Web & Social sizes. Additional time and approval my be needed for custom sizes.
                                    </div>
                                </div>
                                <div class="ms-3 mt-2">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="single_market_custom_size_standard" name="single_market_custom_size_standard" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier" <?= $single_market_custom_size_standard ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="single_market_custom_size_standard">
                                            Standard Custom Assets
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div id="single-market-custom-asset-container" style="display: none;">
                            </div>
                        </div>
                        <div class="ms-3 mt-2" style="display: none;">
                            <button type="button" class="btn btn-outline-info btn-sm" id="single-market-add-custom-asset-btn" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">Add Custom Asset</button>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-md-12 col-12">
                                <div class="ms-3 mt-2">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="single_market_custom_size_spec_sheet" name="single_market_custom_size_spec_sheet" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier" <?= $single_market_custom_size_spec_sheet ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="single_market_custom_size_spec_sheet">
                                            Assets Utilizing Spec Sheet with Safety Areas
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div id="single-market-custom-size-spec-sheet-container" style="display: none;">
                            </div>
                        </div>
                        <div class="ms-3 mt-2" style="display: none;">
                            <button type="button" class="btn btn-outline-info btn-sm" id="single-market-custom-size-add-spec-sheet-btn" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier">Add Custom Asset</button>
                        </div>
                        <div class="row g-3 mt-1">
                            <div class="col-md-12">
                                <div class="mb-12">
                                    <label class="form-label">Additional Instructions</label><br>
                                    <textarea name="single_market_custom_sizes_additional_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($single_market_custom_sizes_additional_instructions ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                    </div><!-- end single market license -->

                    <hr>

                    <!-- animated asset packages -->
                    <div class="card-body bg-dark text-white">
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <h3 class="text-light">ANIMATED ASSET PACKAGES</h3>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <input class="form-check-input" type="checkbox" value="1" id="animated_asset_social_banner" name="animated_asset_social_banner" data-invoice-cost="250.00" data-invoice-multiplier="market-multiplier" <?= $animated_asset_social_banner ? 'checked' : '' ?>>
                                    <label class="form-check-label mx-2" for="animated_asset_social_banner">
                                        <b class="text-secondary">Animated Social &amp; Banner Assets ($250 per market)</b><br>
                                        <span class="mx-4 text-white">3 Social Sizes: 1080x1080, 1080x1920, 1080x1350 • MP4 Deliverables</span><br>
                                        <span class="mx-4 text-white">6 Banner Sizes: 160x600, 300x250, 300x600, 320x50, 728x90, 970x250 • GIF Deliverables</span><br>
                                        <span class="mx-4 text-white">Localized for Market</span>
                                        <br>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_asset_social" name="animated_asset_social" data-invoice-cost="150.00" data-invoice-multiplier="market-multiplier" <?= $animated_asset_social ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-2" for="animated_asset_social">
                                            <b class="text-secondary">Animated Social Assets ($150 per market)</b><br>
                                            <span class="mx-4 text-white">3 Social Sizes: 1080x1080, 1080x1920, 1080x1350 • MP4 Deliverables</span><br>
                                            <span class="mx-4 text-white">Localized for Market</span><br>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="mb-3">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_asset_banner" name="animated_asset_banner" data-invoice-cost="150.00" data-invoice-multiplier="market-multiplier" <?= $animated_asset_banner ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-2" for="animated_asset_banner">
                                            <b class="text-secondary">Animated Banner Assets ($150 per market)</b><br>
                                            <span class="mx-4 text-white">6 Banner Sizes: 160x600, 300x250, 300x600, 320x50, 728x90, 970x250 • GIF Deliverables</span><br>
                                            <span class="mx-4 text-white">Localized for Market</span>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="ms-3">
                                    <h5 class="mb-2 text-light">LOCALIZATION</h5>
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_assets_localization_add_ticketing_link" name="animated_assets_localization_add_ticketing_link" data-invoice-cost="0.00" data-invoice-multiplier="market-multiplier" <?= $animated_assets_localization_add_ticketing_link ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="animated_assets_localization_add_ticketing_link">
                                            Include ticketing link on animated assets. Assets come with date and venue only unless ticketing is requested. Additional changes after delivery will incur additional charges.
                                        </label>
                                    </div>
                                </div>
                                <div class="ms-3 mt-2">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_assets_localization_add_logo" name="animated_assets_localization_add_logo" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier" <?= $animated_assets_localization_add_logo ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="animated_assets_localization_add_logo">
                                            Add venue or sponsor logo. $100 per market. Additional changes after delivery will incur additional charges. Upload logo(s) at bottom of order form. Logo inclusions dependent on artist management approval.
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="ms-3 mt-4">
                                    <label class="form-label text-white">Additional Instructions</label><br>
                                    <textarea name="animated_assets_localization_additional_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($animated_assets_localization_additional_instructions ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="ms-3"><br>
                                    <h5 class="mb-2 text-light">A LA CARTE / CUSTOM STATIC SIZES</h5>
                                </div>
                                <div class="ms-3 mt-2">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_size_standard" name="animated_assets_custom_size_standard" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier" <?= $animated_assets_custom_size_standard ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="animated_assets_custom_size_standard">
                                            Standard Custom Assets
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div id="animated-assets-custom-asset-container" style="display: none;">
                            </div>
                        </div>

                        <div class="ms-3 mt-2" style="display: none;">
                            <button type="button" class="btn btn-outline-info btn-sm" id="animated-assets-add-custom-asset-btn" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">Add Custom Asset</button>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-md-12 col-12">
                                <div class="ms-3 mt-2">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_size_spec_sheet" name="animated_assets_custom_size_spec_sheet" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier" <?= $animated_assets_custom_size_spec_sheet ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="animated_assets_custom_size_spec_sheet">
                                            Assets Utilizing Spec Sheet with Safety Areas
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <div id="animated-assets-custom-size-spec-sheet-container" style="display: none;">
                            </div>
                        </div>
                        <div class="ms-3 mt-2" style="display: none;">
                            <button type="button" class="btn btn-outline-info btn-sm" id="animated-assets-custom-size-add-spec-sheet-btn" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier">Add Custom Asset</button>
                        </div>

                        <!-- add more localization here -->
                        <div class="row g-3">
                            <div class="col-md-12 col-12">
                                <div class="ms-3"><br>
                                    <h5 class="mb-2 text-light">LOCALIZATION</h5>
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_sizes_localization_add_ticketing_link" name="animated_assets_custom_sizes_localization_add_ticketing_link" data-invoice-cost="0.00" data-invoice-multiplier="market-multiplier" <?= $animated_assets_custom_sizes_localization_add_ticketing_link ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="animated_assets_custom_sizes_localization_add_ticketing_link">
                                            Include ticketing link on animated assets. Assets come with date and venue only unless ticketing is requested. Additional changes after delivery will incur additional charges.
                                        </label>
                                    </div>
                                </div>
                                <div class="ms-3 mt-2">
                                    <div class="form-check d-flex align-items-start">
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_sizes_localization_add_logo" name="animated_assets_custom_sizes_localization_add_logo" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier" <?= $animated_assets_custom_sizes_localization_add_logo ? 'checked' : '' ?>>
                                        <label class="form-check-label ms-3 text-white" for="animated_assets_custom_sizes_localization_add_logo">
                                            Add venue or sponsor logo. $25 per asset. Additional changes after delivery will incur additional charges. Upload logo(s) at bottom of order form. Logo inclusions dependent on artist management approval.
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-md-12">
                                <div class="mb-12">
                                    <label class="form-label">Additional Instructions</label><br>
                                    <textarea name="animated_assets_custom_sizes_additional_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($animated_assets_custom_sizes_additional_instructions ?? '') ?></textarea>
                                </div>
                            </div>
                        </div>

                    </div>

                </div>

                <!-- Upload Spec Sheets and Logos -->
                <div class="card mb-4 bg-dark">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">5. Upload Spec Sheets and Logos</h5>
                    </div>
                    <div class="card-body bg-dark text-white">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Spec Sheets</label>
                                    <div class="file-upload-container">
                                        <input type="file" id="specSheetsInput" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.gif">
                                        <small class="form-text text-muted">Select files one at a time. Accepted: PDF, JPG, PNG, GIF</small>
                                        <div id="specSheetsUploaded" class="uploaded-files-container mt-2"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Venue/Sponsor Logos</label>
                                    <div class="file-upload-container">
                                        <input type="file" id="logosInput" class="form-control" accept=".jpg,.jpeg,.png,.gif,.svg,.eps,.ai,.pdf">
                                        <small class="form-text text-muted">Select files one at a time. Accepted: JPG, PNG, GIF, SVG, EPS, AI, PDF</small>
                                        <div id="logosUploaded" class="uploaded-files-container mt-2"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="alert alert-info mt-3">
                            <i class="fas fa-info-circle"></i>
                            <strong>Note:</strong> Logo inclusions are dependent on artist management approval. High resolution files (300 DPI) are preferred for best quality output.
                        </div>
                    </div>
                </div>

                <!-- Submit Button -->
                <div class="card bg-dark border-light text-white mt-4 mb-4 p-3">
                    <button type="submit" class="btn btn-warning btn-lg">
                        <i class="fas fa-save"></i> Update Static/Motion Order
                    </button>
                </div>

            </form>

            <!-- Fixed footer -->
            <div id="invoice-total-footer" class="bg-dark text-secondary p-3 fixed-bottom fw-bold d-flex justify-content-between align-items-center border-top border-primary" style="border-top: 2px solid #30115E !important;">
                <div class="mx-auto">
                    Estimated Invoice Cost: $<span id="invoice-total">0.00</span>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- Client Modal -->
<div class="modal fade" id="clientModal" tabindex="-1" aria-labelledby="clientModalLabel">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="clientModalLabel">Select a Client</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div style="max-height: 350px; overflow-y: auto;">
                    <div class="mb-3">
                        <input type="text" id="clientSearchInput" class="form-control" placeholder="Search by client or company name...">
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered align-middle">
                            <thead class="table-secondary">
                                <tr>
                                    <th style="min-width: 150px;">Full Name</th>
                                    <th style="min-width: 150px;">Company</th>
                                    <th style="min-width: 200px;">Email</th>
                                    <th style="min-width: 120px;">Phone</th>
                                    <th style="min-width: 80px;">Select</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($clients as $client): ?>
                                    <tr>
                                        <td class="text-truncate" style="max-width: 200px;"><?= htmlspecialchars($client['full_name'] ?? '') ?></td>
                                        <td class="text-truncate" style="max-width: 200px;"><?= htmlspecialchars($client['company_name'] ?? '') ?></td>
                                        <td class="text-truncate" style="max-width: 250px;"><?= htmlspecialchars($client['email'] ?? '') ?></td>
                                        <td class="text-truncate" style="max-width: 150px;"><?= htmlspecialchars($client['primary_phone'] ?? '') ?></td>
                                        <td>
                                            <button type="button"
                                                class="btn btn-sm btn-outline-primary select-client-btn"
                                                data-client_id="<?= htmlspecialchars($client['client_id'] ?? '') ?>"
                                                data-company_id="<?= htmlspecialchars($client['company_id'] ?? '') ?>"
                                                data-full_name="<?= htmlspecialchars($client['full_name'] ?? '') ?>"
                                                data-email="<?= htmlspecialchars($client['email'] ?? '') ?>"
                                                data-primary_phone="<?= htmlspecialchars($client['primary_phone'] ?? '') ?>"
                                                data-company_name="<?= htmlspecialchars($client['company_name']) ?? '' ?>">
                                                Select
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p id="noClientsMsg" class="text-muted text-center mt-3" style="display: none;">Nothing found.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Tour Modal -->
<div class="modal fade" id="tourModal" tabindex="-1" aria-labelledby="tourModalLabel">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Select a Tour</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <input type="text" id="tourSearchInput" class="form-control" placeholder="Search by tour name...">
                </div>
                <div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
                    <table class="table table-hover table-bordered align-middle">
                        <thead class="table-secondary">
                            <tr>
                                <th>Tour Name</th>
                                <th>Select</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tours as $tour): ?>
                                <tr>
                                    <td><?= htmlspecialchars($tour['tour_name']) ?></td>
                                    <td>
                                        <button type="button"
                                          class="btn btn-sm btn-outline-primary select-tour-btn"
                                          data-tour-id="<?= (int)($tour['tour_id'] ?? 0) ?>"
                                          data-tour-name="<?= htmlspecialchars($tour['tour_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                          data-headliner="<?= htmlspecialchars($tour['headliner'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                          data-support="<?= htmlspecialchars($tour['support'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                          data-intro-line="<?= htmlspecialchars($tour['intro_line'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                          data-outro-line="<?= htmlspecialchars($tour['outro_line'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                          data-produced-by="<?= htmlspecialchars($tour['produced_by'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                          Select
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p id="noToursMsg" class="text-muted text-center mt-3" style="display: none;">Nothing found.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Artist Modal -->
<div class="modal fade" id="artistModal" tabindex="-1" aria-labelledby="artistModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="artistModalLabel">Select an Artist</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <input type="text" id="artistSearchInput" class="form-control" placeholder="Search by artist name...">
        </div>
        <div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
          <table class="table table-hover table-bordered align-middle">
            <thead class="table-secondary">
              <tr>
                <th>Artist Name</th>
                <th>Add As</th>
              </tr>
            </thead>
            <tbody id="artistTableBody">
              <?php foreach ($artists as $artist): ?>
                <tr>
                  <td><?= htmlspecialchars($artist['artist_name']) ?></td>
                  <td>
                    <button type="button" class="btn btn-sm btn-outline-primary add-as-headliner me-1"
                            data-artist-name="<?= htmlspecialchars($artist['artist_name']) ?>">
                      Headliner
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-secondary add-as-support"
                            data-artist-name="<?= htmlspecialchars($artist['artist_name']) ?>">
                      Support
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <p id="noArtistsMsg" class="text-muted text-center mt-3" style="display: none;">Nothing found.</p>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Venue Modal -->
<div class="modal fade" id="venueModal" tabindex="-1" aria-labelledby="venueModalLabel">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Select a Venue</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <input type="text" id="venueSearchInput" class="form-control" placeholder="Search by venue or market name...">
                </div>
                <div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
                    <table class="table table-hover table-bordered align-middle">
                        <thead class="table-secondary">
                            <tr>
                                <th>Venue Name</th>
                                <th>City</th>
                                <th>State</th>
                                <th>Select</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($venues as $venue): ?>
                                <tr>
                                    <td><?= htmlspecialchars($venue['venue_name']) ?></td>
                                    <td><?= htmlspecialchars($venue['city'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($venue['state'] ?? '') ?></td>
                                    <td>
                                        <button type="button"
                                          class="btn btn-sm btn-outline-primary select-venue-btn"
                                          data-venue-id="<?= (int)($venue['id'] ?? 0) ?>"
                                          data-venue="<?= htmlspecialchars($venue['venue_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                          data-city="<?= htmlspecialchars($venue['city'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                          data-state="<?= htmlspecialchars($venue['state'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                        >
                                          Select
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p id="noVenuesMsg" class="text-muted text-center mt-3" style="display: none;">Nothing found.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Client Modal Search and Selection Logic
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('clientSearchInput');
    const tableRows = document.querySelectorAll('#clientModal tbody tr');
    const noClientsMsg = document.getElementById('noClientsMsg');
    const clearBtn = document.getElementById('clearClientLink');
    const linkBadge = document.getElementById('clientLinkBadge');

    // Prevent form submission on Enter in search input
    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault();
    });

    const triggerValidation = (input) => {
        const ev = new Event('input', { bubbles: true });
        input.dispatchEvent(ev);
    };

    // Search functionality
    searchInput.addEventListener('input', function () {
        const query = searchInput.value.toLowerCase();
        let matches = 0;

        tableRows.forEach(row => {
            const name = row.querySelector('td:nth-child(1)').textContent.toLowerCase();
            const company = row.querySelector('td:nth-child(2)').textContent.toLowerCase();
            const match = name.includes(query) || company.includes(query);
            row.style.display = match ? '' : 'none';
            if (match) matches++;
        });

        noClientsMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    // Client selection logic
    document.querySelectorAll('.select-client-btn').forEach(button => {
        button.addEventListener('click', () => {
            const clientId = document.querySelector('input[name="client_id"]');
            const companyId = document.querySelector('input[name="company_id"]');
            const promoterName = document.querySelector('input[name="promoter_name"]');
            const promoterEmail = document.querySelector('input[name="promoter_email"]');
            const promoterPhone = document.querySelector('input[name="promoter_phone"]');
            const promoterCompany = document.querySelector('input[name="promoter_company"]');

            // Set hidden IDs for linking
            clientId.value = button.dataset.client_id || '';
            companyId.value = button.dataset.company_id || '';

            // Fill visible fields (overwrite whatever is there)
            promoterName.value = button.dataset.full_name || '';
            promoterEmail.value = button.dataset.email || '';
            promoterPhone.value = button.dataset.primary_phone || '';
            promoterCompany.value = button.dataset.company_name || '';

            // Trigger validation on updated fields
            [promoterName, promoterEmail, promoterPhone, promoterCompany].forEach(triggerValidation);

            // Show linked status
            if (linkBadge) linkBadge.classList.remove('d-none');
            if (clearBtn) clearBtn.classList.remove('d-none');

            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('clientModal'));
            if (modal) modal.hide();
        });
    });

    // Clear client link functionality
    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            const clientId = document.querySelector('input[name="client_id"]');
            const companyId = document.querySelector('input[name="company_id"]');

            // Clear hidden IDs
            clientId.value = '';
            companyId.value = '';

            // Hide link indicators
            if (linkBadge) linkBadge.classList.add('d-none');
            clearBtn.classList.add('d-none');
        });
    }
});

// Tour Modal Logic
document.addEventListener('DOMContentLoaded', function() {
    const tourSearch = document.getElementById('tourSearchInput');
    const tourRows = document.querySelectorAll('#tourModal tbody tr');
    const noToursMsg = document.getElementById('noToursMsg');
    const tourIdField = document.getElementById('tour_id');
    const headlinerTA = document.querySelector('[name="headliner"]');
    const supportTA = document.querySelector('[name="support"]');
    const unlinkTourBtn = document.getElementById('unlinkTourBtn');

    const isLinked = () => !!(tourIdField && String(tourIdField.value || '').trim().length);
    const showUnlink = (show) => unlinkTourBtn?.classList.toggle('d-none', !show);

    // Initial state
    showUnlink(isLinked());

    // Search functionality
    tourSearch?.addEventListener('input', function() {
        const q = tourSearch.value.toLowerCase();
        let matches = 0;

        tourRows.forEach(row => {
            const tourName = (row.querySelector('td:nth-child(1)')?.textContent || '').toLowerCase();
            const ok = tourName.includes(q);
            row.style.display = ok ? '' : 'none';
            if (ok) matches++;
        });

        if (noToursMsg) noToursMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    // Select tour functionality
    document.querySelectorAll('.select-tour-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.tourId || '';
            const tourName = btn.dataset.tourName || '';
            const headliner = btn.dataset.headliner || tourName;
            const support = btn.dataset.support || '';

            if (tourIdField) tourIdField.value = id;
            if (headlinerTA) headlinerTA.value = headliner;
            if (supportTA) supportTA.value = support;

            // Trigger validation
            [headlinerTA, supportTA].forEach(el => {
                el?.dispatchEvent(new Event('input', { bubbles: true }));
            });

            showUnlink(true);
            bootstrap.Modal.getInstance(document.getElementById('tourModal'))?.hide();
        });
    });

    // Unlink tour functionality
    unlinkTourBtn?.addEventListener('click', (e) => {
        e.preventDefault();
        if (confirm('This will remove the tour link and clear Headliner and Support fields. Continue?')) {
            if (tourIdField) tourIdField.value = '';
            if (headlinerTA) headlinerTA.value = '';
            if (supportTA) supportTA.value = '';
            showUnlink(false);
        }
    });
});

// Artist Modal Logic
document.addEventListener('DOMContentLoaded', function() {
    const modalEl = document.getElementById('artistModal');
    if (!modalEl) return;

    const searchInput = document.getElementById('artistSearchInput');
    const tableBody = document.getElementById('artistTableBody');
    const noMsg = document.getElementById('noArtistsMsg');
    const headTA = document.querySelector('[name="headliner"]');
    const supportTA = document.querySelector('[name="support"]');

    function normalizeList(s) {
        // Split by comma, trim, drop empties, lowercase map for dedupe checks
        return String(s || '').split(',').map(x => x.trim()).filter(Boolean).map(x => x.toLowerCase());
    }

    function updateField(field, artistName, asType) {
        if (!field) return;

        const current = String(field.value || '').trim();
        const currentList = current.split(',').map(x => x.trim()).filter(Boolean);
        const artistLower = artistName.toLowerCase();

        // Check if artist already exists (case insensitive)
        const alreadyExists = currentList.some(existing => existing.toLowerCase() === artistLower);
        if (alreadyExists) {
            alert(`"${artistName}" is already in the ${asType} list.`);
            return;
        }

        // Add to list
        const newList = current ? [...currentList, artistName] : [artistName];
        field.value = newList.join(', ');
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }

    // Search functionality
    searchInput?.addEventListener('input', function() {
        const query = searchInput.value.toLowerCase();
        const rows = tableBody?.querySelectorAll('tr') || [];
        let matches = 0;

        rows.forEach(row => {
            const artistName = (row.querySelector('td:nth-child(1)')?.textContent || '').toLowerCase();
            const match = artistName.includes(query);
            row.style.display = match ? '' : 'none';
            if (match) matches++;
        });

        if (noMsg) noMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    // Add as headliner buttons
    document.querySelectorAll('.add-as-headliner').forEach(btn => {
        btn.addEventListener('click', () => {
            const artistName = btn.dataset.artistName;
            updateField(headTA, artistName, 'headliner');
        });
    });

    // Add as support buttons
    document.querySelectorAll('.add-as-support').forEach(btn => {
        btn.addEventListener('click', () => {
            const artistName = btn.dataset.artistName;
            updateField(supportTA, artistName, 'support');
        });
    });
});

// Venue Modal Logic
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('venueSearchInput');
    const rows = document.querySelectorAll('#venueModal tbody tr');
    const noVenuesMsg = document.getElementById('noVenuesMsg');
    let currentMarketBlock = null; // Track which market block triggered the modal

    // Track which venue lookup button was clicked
    function attachVenueLookupListeners() {
        document.querySelectorAll('.venue-lookup-btn').forEach(btn => {
            btn.removeEventListener('click', handleVenueLookupClick); // Prevent duplicate listeners
            btn.addEventListener('click', handleVenueLookupClick);
        });
    }

    function handleVenueLookupClick(e) {
        // Find the market block that contains this button
        currentMarketBlock = e.target.closest('.market-block');
    }

    // Initial setup
    attachVenueLookupListeners();

    // Search functionality
    searchInput?.addEventListener('input', function() {
        const q = searchInput.value.toLowerCase();
        let matches = 0;

        rows.forEach(row => {
            const venue = (row.querySelector('td:nth-child(1)')?.textContent || '').toLowerCase();
            const city = (row.querySelector('td:nth-child(2)')?.textContent || '').toLowerCase();
            const state = (row.querySelector('td:nth-child(3)')?.textContent || '').toLowerCase();
            const match = venue.includes(q) || city.includes(q) || state.includes(q);
            row.style.display = match ? '' : 'none';
            if (match) matches++;
        });

        if (noVenuesMsg) noVenuesMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    // Select venue functionality
    document.querySelectorAll('.select-venue-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const venueId = btn.dataset.venueId || '';
            const venue = btn.dataset.venue || '';
            const city = btn.dataset.city || '';
            const state = btn.dataset.state || '';

            // Update the specific market block that triggered the modal
            if (currentMarketBlock) {
                const marketInput = currentMarketBlock.querySelector('input[name*="[market]"]');
                const venueInput = currentMarketBlock.querySelector('input[name*="[venue]"]');
                const venueIdInput = currentMarketBlock.querySelector('input[name*="[venue_id]"]');

                // Always update venue_id when a venue is selected
                if (venueIdInput) {
                    venueIdInput.value = venueId;
                }

                if (marketInput && !marketInput.value) {
                    const market = [city, state].filter(Boolean).join(', ');
                    marketInput.value = market;
                    marketInput.dispatchEvent(new Event('input', { bubbles: true }));
                }

                if (venueInput) {
                    venueInput.value = venue;
                    venueInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
            } else {
                // Fallback: Update the first empty market/venue fields
                const marketInputs = document.querySelectorAll('input[name*="[market]"]');
                const venueInputs = document.querySelectorAll('input[name*="[venue]"]:not([name*="venue_id"])');
                const venueIdInputs = document.querySelectorAll('input[name*="[venue_id]"]');

                for (let i = 0; i < marketInputs.length; i++) {
                    if (!marketInputs[i].value) {
                        const market = [city, state].filter(Boolean).join(', ');
                        marketInputs[i].value = market;
                        marketInputs[i].dispatchEvent(new Event('input', { bubbles: true }));

                        // Also update corresponding venue and venue_id
                        if (venueInputs[i]) {
                            venueInputs[i].value = venue;
                            venueInputs[i].dispatchEvent(new Event('input', { bubbles: true }));
                        }
                        if (venueIdInputs[i]) {
                            venueIdInputs[i].value = venueId;
                        }
                        break;
                    }
                }
            }

            bootstrap.Modal.getInstance(document.getElementById('venueModal'))?.hide();
        });
    });

    // Make sure new market blocks get venue lookup buttons when added
    window.attachVenueLookupListeners = attachVenueLookupListeners;
});

// Invoice calculation logic
function updateInvoiceTotal() {
    let total = 0.00;

    // Base costs for checkboxes with data-invoice-cost
    document.querySelectorAll('input[type="checkbox"][data-invoice-cost]:checked').forEach(function(checkbox) {
        let cost = parseFloat(checkbox.dataset.invoiceCost) || 0;

        // Handle market multipliers
        if (checkbox.dataset.invoiceMultiplier) {
            const multiplierElements = document.querySelectorAll('.' + checkbox.dataset.invoiceMultiplier);
            const multiplier = multiplierElements.length || 1;
            cost *= multiplier;
        }

        total += cost;
    });

    document.getElementById('invoice-total').textContent = total.toFixed(2);
}

// Update invoice total when checkboxes change
document.addEventListener('change', function(e) {
    if (e.target.type === 'checkbox' && e.target.dataset.invoiceCost) {
        updateInvoiceTotal();
    }
});

// Static/Motion specific JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // Add market functionality
    let marketCounter = <?= count($parsed_markets) ?>;
    document.getElementById('add-market-btn')?.addEventListener('click', function() {
        marketCounter++;
        const container = document.getElementById('markets-container');
        const newMarketBlock = document.querySelector('.market-block').cloneNode(true);

        // Update the market label
        newMarketBlock.querySelector('.market-label').textContent = `MARKET ${marketCounter}`;

        // Clear input values and update name attributes for the new market
        newMarketBlock.querySelectorAll('input').forEach(input => {
            input.value = '';
            // Update name attributes to use the new market index
            if (input.name.includes('[market]')) {
                input.name = `market[${marketCounter - 1}][market]`;
            } else if (input.name.includes('[venue_id]')) {
                input.name = `market[${marketCounter - 1}][venue_id]`;
            } else if (input.name.includes('[venue]')) {
                input.name = `market[${marketCounter - 1}][venue]`;
            } else if (input.name.includes('[ticketing_link]')) {
                input.name = `market[${marketCounter - 1}][ticketing_link]`;
            } else if (input.name.includes('[primary_date]')) {
                input.name = `market[${marketCounter - 1}][primary_date]`;
            } else if (input.name.includes('[show_dates]')) {
                input.name = `market[${marketCounter - 1}][show_dates]`;
            }
        });

        // Add remove button if it doesn't exist
        if (!newMarketBlock.querySelector('.remove-market-btn')) {
            const removeBtn = document.createElement('div');
            removeBtn.className = 'row g-3';
            removeBtn.innerHTML = '<div class="col-12"><button type="button" class="btn btn-outline-danger btn-sm mt-2 remove-market-btn"><i class="fas fa-trash"></i> Remove Market</button></div>';
            newMarketBlock.appendChild(removeBtn);
        }

        container.appendChild(newMarketBlock);

        // Re-attach venue lookup listeners to include the new market block
        if (window.attachVenueLookupListeners) {
            window.attachVenueLookupListeners();
        }

        updateInvoiceTotal();
    });

    // Function to reindex all market field names
    function reindexMarkets() {
        const marketBlocks = document.querySelectorAll('.market-block');
        marketBlocks.forEach((block, newIndex) => {
            // Update the market label
            const label = block.querySelector('.market-label');
            if (label) {
                label.textContent = newIndex === 0 ? 'PRIMARY MARKET' : `MARKET ${newIndex + 1}`;
            }

            // Update all input field names with the new index
            block.querySelectorAll('input').forEach(input => {
                if (input.name.includes('[market]')) {
                    input.name = `market[${newIndex}][market]`;
                } else if (input.name.includes('[venue_id]')) {
                    input.name = `market[${newIndex}][venue_id]`;
                } else if (input.name.includes('[venue]')) {
                    input.name = `market[${newIndex}][venue]`;
                } else if (input.name.includes('[ticketing_link]')) {
                    input.name = `market[${newIndex}][ticketing_link]`;
                } else if (input.name.includes('[primary_date]')) {
                    input.name = `market[${newIndex}][primary_date]`;
                } else if (input.name.includes('[show_dates]')) {
                    input.name = `market[${newIndex}][show_dates]`;
                }
            });
        });

        // Update the global market counter
        marketCounter = marketBlocks.length;
    }

    // Remove market functionality for dynamically added markets
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-market-btn') || e.target.parentNode.classList.contains('remove-market-btn')) {
            const marketBlock = e.target.closest('.market-block');
            if (marketBlock) {
                marketBlock.remove();
                reindexMarkets(); // Reindex remaining markets
                updateInvoiceTotal();
            }
        }
    });

    // Custom asset size toggles
    const customStandardCheckbox = document.getElementById('single_market_custom_size_standard');
    const customStandardContainer = document.getElementById('single-market-custom-asset-container');
    const customSpecSheetCheckbox = document.getElementById('single_market_custom_size_spec_sheet');
    const customSpecSheetContainer = document.getElementById('single-market-custom-size-spec-sheet-container');

    customStandardCheckbox?.addEventListener('change', function() {
        customStandardContainer.style.display = this.checked ? 'block' : 'none';
        const addBtn = document.querySelector('#single-market-add-custom-asset-btn');
        if (addBtn) addBtn.parentElement.style.display = this.checked ? 'block' : 'none';
    });

    customSpecSheetCheckbox?.addEventListener('change', function() {
        customSpecSheetContainer.style.display = this.checked ? 'block' : 'none';
        const addBtn = document.querySelector('#single-market-custom-size-add-spec-sheet-btn');
        if (addBtn) addBtn.parentElement.style.display = this.checked ? 'block' : 'none';
    });

    // Custom asset size toggles for Animated Assets
    const animatedStandardCheckbox = document.getElementById('animated_assets_custom_size_standard');
    const animatedStandardContainer = document.getElementById('animated-assets-custom-asset-container');
    const animatedSpecSheetCheckbox = document.getElementById('animated_assets_custom_size_spec_sheet');
    const animatedSpecSheetContainer = document.getElementById('animated-assets-custom-size-spec-sheet-container');

    animatedStandardCheckbox?.addEventListener('change', function() {
        animatedStandardContainer.style.display = this.checked ? 'block' : 'none';
        const addBtn = document.querySelector('#animated-assets-add-custom-asset-btn');
        if (addBtn) addBtn.parentElement.style.display = this.checked ? 'block' : 'none';
    });

    animatedSpecSheetCheckbox?.addEventListener('change', function() {
        animatedSpecSheetContainer.style.display = this.checked ? 'block' : 'none';
        const addBtn = document.querySelector('#animated-assets-custom-size-add-spec-sheet-btn');
        if (addBtn) addBtn.parentElement.style.display = this.checked ? 'block' : 'none';
    });

    // Add Custom Asset Button Functionality
    function createCustomAssetRow(namePrefix, container) {
        // Get the next available index by counting existing rows
        const existingRows = container.querySelectorAll('.single-market-custom-asset-block').length;
        const index = existingRows;

        const newRow = document.createElement('div');
        newRow.className = 'col-md-12 col-12 single-market-custom-asset-block';
        newRow.innerHTML = `
            <div class="ms-3 mb-2">
                <div class="mb-12">
                    <div class="row">
                        <div class="col-md-2 text-center">
                            <input type="text" name="${namePrefix}[${index}][width]" class="form-control" value="">
                        </div>
                        <div class="col-md-1 text-light text-center mt-2">
                            X
                        </div>
                        <div class="col-md-2 text-center">
                            <input type="text" name="${namePrefix}[${index}][height]" class="form-control" value="">
                        </div>
                        <div class="col-md-2">
                            <select name="${namePrefix}[${index}][unit]" class="form-select">
                                <option value="">Select Unit</option>
                                <option value="Pixels">Pixels</option>
                                <option value="mm">mm</option>
                                <option value="cm">cm</option>
                                <option value="Inches">Inches</option>
                                <option value="Feet">Feet</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="button" class="btn btn-sm btn-outline-danger remove-custom-asset-btn">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;

        // Add remove functionality
        newRow.querySelector('.remove-custom-asset-btn').addEventListener('click', function() {
            newRow.remove();
            reindexCustomAssetRows(container, namePrefix);
            updateInvoiceTotal();
        });

        container.appendChild(newRow);
        updateInvoiceTotal();
    }

    // Function to reindex custom asset rows after removal
    function reindexCustomAssetRows(container, namePrefix) {
        const rows = container.querySelectorAll('.single-market-custom-asset-block');
        rows.forEach((row, index) => {
            row.querySelectorAll('input, select').forEach(input => {
                const name = input.getAttribute('name');
                if (name && name.includes(namePrefix)) {
                    if (name.includes('[width]')) {
                        input.setAttribute('name', `${namePrefix}[${index}][width]`);
                    } else if (name.includes('[height]')) {
                        input.setAttribute('name', `${namePrefix}[${index}][height]`);
                    } else if (name.includes('[unit]')) {
                        input.setAttribute('name', `${namePrefix}[${index}][unit]`);
                    }
                }
            });
        });
    }

    // Single Market Add Custom Asset buttons
    document.getElementById('single-market-add-custom-asset-btn')?.addEventListener('click', function() {
        createCustomAssetRow('single_market_custom_size_standard', customStandardContainer);
    });

    document.getElementById('single-market-custom-size-add-spec-sheet-btn')?.addEventListener('click', function() {
        createCustomAssetRow('single_market_custom_sizes_spec_sheet', customSpecSheetContainer);
    });

    // Animated Assets Add Custom Asset buttons
    document.getElementById('animated-assets-add-custom-asset-btn')?.addEventListener('click', function() {
        createCustomAssetRow('animated_assets_custom_size_standard', animatedStandardContainer);
    });

    document.getElementById('animated-assets-custom-size-add-spec-sheet-btn')?.addEventListener('click', function() {
        createCustomAssetRow('animated_assets_custom_sizes_spec_sheet', animatedSpecSheetContainer);
    });

    // Additional date picker functionality for markets
    document.addEventListener('click', function(e) {
        if (e.target.closest('.add-selected-date-btn')) {
            const button = e.target.closest('.add-selected-date-btn');
            const inputGroup = button.closest('.input-group');
            const datePicker = inputGroup.querySelector('.additional_date_picker');
            const container = button.closest('.additional-dates-container');
            const additionalDatesInput = container.querySelector('.additional_show_dates');

            if (datePicker.value) {
                const currentDates = additionalDatesInput.value ? additionalDatesInput.value.split(', ').filter(d => d.trim()) : [];

                // Check if date is already in the list
                if (!currentDates.includes(datePicker.value)) {
                    currentDates.push(datePicker.value);
                    currentDates.sort(); // Keep dates in chronological order
                    additionalDatesInput.value = currentDates.join(', ');

                    // Clear the picker for next selection
                    datePicker.value = '';
                } else {
                    alert('This date is already in the list.');
                }
            } else {
                alert('Please select a date first.');
            }
        }
    });

    // Initialize custom size containers based on current state for Single Market
    if (customStandardCheckbox && customStandardCheckbox.checked) {
        customStandardContainer.style.display = 'block';
        const addBtn = document.querySelector('#single-market-add-custom-asset-btn');
        if (addBtn) addBtn.parentElement.style.display = 'block';
    }

    if (customSpecSheetCheckbox && customSpecSheetCheckbox.checked) {
        customSpecSheetContainer.style.display = 'block';
        const addBtn = document.querySelector('#single-market-custom-size-add-spec-sheet-btn');
        if (addBtn) addBtn.parentElement.style.display = 'block';
    }

    // Initialize custom size containers based on current state for Animated Assets
    if (animatedStandardCheckbox && animatedStandardCheckbox.checked) {
        animatedStandardContainer.style.display = 'block';
        const addBtn = document.querySelector('#animated-assets-add-custom-asset-btn');
        if (addBtn) addBtn.parentElement.style.display = 'block';
    }

    if (animatedSpecSheetCheckbox && animatedSpecSheetCheckbox.checked) {
        animatedSpecSheetContainer.style.display = 'block';
        const addBtn = document.querySelector('#animated-assets-custom-size-add-spec-sheet-btn');
        if (addBtn) addBtn.parentElement.style.display = 'block';
    }

    // Load existing custom sizes data
    const singleMarketCustomSizes = <?= json_encode($parsed_single_market_custom_sizes) ?>;
    const singleMarketSpecSheetSizes = <?= json_encode($parsed_single_market_spec_sheet_sizes) ?>;
    const animatedAssetsCustomSizes = <?= json_encode($parsed_animated_assets_custom_sizes) ?>;
    const animatedAssetsSpecSheetSizes = <?= json_encode($parsed_animated_assets_spec_sheet_sizes) ?>;

    // Function to load custom sizes into containers
    function loadCustomSizes(sizesData, namePrefix, container) {
        if (sizesData && Array.isArray(sizesData) && sizesData.length > 0) {
            sizesData.forEach(function(size, index) {
                const newRow = document.createElement('div');
                newRow.className = 'col-md-12 col-12 single-market-custom-asset-block';
                newRow.innerHTML = `
                    <div class="ms-3 mb-2">
                        <div class="mb-12">
                            <div class="row">
                                <div class="col-md-2 text-center">
                                    <input type="text" name="${namePrefix}[${index}][width]" class="form-control" value="${size.width || ''}">
                                </div>
                                <div class="col-md-1 text-light text-center mt-2">
                                    X
                                </div>
                                <div class="col-md-2 text-center">
                                    <input type="text" name="${namePrefix}[${index}][height]" class="form-control" value="${size.height || ''}">
                                </div>
                                <div class="col-md-2">
                                    <select name="${namePrefix}[${index}][unit]" class="form-select">
                                        <option value="">Select Unit</option>
                                        <option value="Pixels" ${size.unit === 'Pixels' ? 'selected' : ''}>Pixels</option>
                                        <option value="mm" ${size.unit === 'mm' ? 'selected' : ''}>mm</option>
                                        <option value="cm" ${size.unit === 'cm' ? 'selected' : ''}>cm</option>
                                        <option value="Inches" ${size.unit === 'Inches' ? 'selected' : ''}>Inches</option>
                                        <option value="Feet" ${size.unit === 'Feet' ? 'selected' : ''}>Feet</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <button type="button" class="btn btn-sm btn-outline-danger remove-custom-asset-btn">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                `;

                // Add remove functionality
                newRow.querySelector('.remove-custom-asset-btn').addEventListener('click', function() {
                    newRow.remove();
                    reindexCustomAssetRows(container, namePrefix);
                    updateInvoiceTotal();
                });

                container.appendChild(newRow);
            });
        }
    }

    // Load existing data into the containers
    if (customStandardContainer) {
        loadCustomSizes(singleMarketCustomSizes, 'single_market_custom_size_standard', customStandardContainer);
    }
    if (customSpecSheetContainer) {
        loadCustomSizes(singleMarketSpecSheetSizes, 'single_market_custom_sizes_spec_sheet', customSpecSheetContainer);
    }
    if (animatedStandardContainer) {
        loadCustomSizes(animatedAssetsCustomSizes, 'animated_assets_custom_size_standard', animatedStandardContainer);
    }
    if (animatedSpecSheetContainer) {
        loadCustomSizes(animatedAssetsSpecSheetSizes, 'animated_assets_custom_sizes_spec_sheet', animatedSpecSheetContainer);
    }

    // Initialize invoice total
    updateInvoiceTotal();
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
