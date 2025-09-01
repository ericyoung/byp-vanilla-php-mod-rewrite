<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('create_orders');

$page_title = 'Add Static/Motion Order';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// get clients for form
$stmt = $conn->query("SELECT clients.id as client_id, companies.id as company_id, users.full_name, users.email, users.primary_phone, companies.company_name
    FROM users INNER JOIN clients on clients.user_id=users.id INNER JOIN companies on companies.id=clients.company_id
    WHERE users.role = 'client' or users.role = 'client_admin' ORDER BY users.full_name ASC");
$clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// get settings for form
$stmt = $conn->query("SELECT setting_key, setting_value FROM settings
    WHERE setting_key IN ('invoice_cost_sm_order', 'sm_rush_order', 'sm_single_market_admat_set', 'sm_single_market_production_template_set', 'sm_single_market_localization_per_market', 'sm_single_market_add_venue_logo_per_market')");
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

/**
 * Handle POST for normalized schema: orders + orders_static_motion
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = 'Invalid CSRF token.';

    // Parent (orders)
    $order_type     = 'static_motion';
    $company_id     = (int)($_POST['company_id']     ?? 0);
    $client_id      = (int)($_POST['client_id']      ?? 0);
    $account_rep_id = (int)($_POST['account_rep_id'] ?? 0);
    $revision_id    = isset($_POST['revision_of_order_id']) && $_POST['revision_of_order_id'] !== ''
                        ? (int)$_POST['revision_of_order_id'] : null;

    // Child (orders_static_motion) required
    $needed_by      = trim($_POST['needed_by'] ?? '');
    $headliner      = trim($_POST['headliner'] ?? '');
    $delivery_email = trim($_POST['delivery_email'] ?? '');

    // Optional child fields
    $delivery_email_alt = trim($_POST['delivery_email_alt'] ?? '');
    $po_number = trim($_POST['po_number'] ?? '');
    $additional_delivery_instructions = trim($_POST['additional_delivery_instructions'] ?? '');
    $support = trim($_POST['support'] ?? '');
    $localization_additional_instructions = trim($_POST['single_market_localization_additional_instructions'] ?? '');
    $single_market_custom_sizes_additional_instructions = trim($_POST['single_market_custom_sizes_additional_instructions'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    // Tour and venue data
    $tour_id = (int)($_POST['tour_id'] ?? 0);
    $venue_id = (int)($_POST['venue_id'] ?? 0);

    // Process market data
    $markets_json = null;
    if (!empty($_POST['market']) && is_array($_POST['market'])) {
        $markets_json = json_encode($_POST['market']);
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

    if ($company_id <= 0)       $errors[] = 'Company is required.';
    if ($client_id <= 0)        $errors[] = 'Client is required.';
    if ($needed_by === '')   $errors[] = 'Needed by date is required.';
    if ($headliner === '')   $errors[] = 'Headliner is required.';
    if ($delivery_email === '') $errors[] = 'Delivery email is required.';

    if (!$errors) {
        try {
            $conn->beginTransaction();

            // 1) orders
            $stmt = $conn->prepare("
                INSERT INTO orders (order_type, revision_of_order_id, company_id, client_id, account_rep_id, enabled)
                VALUES (:order_type, :revision_of_order_id, :company_id, :client_id, :account_rep_id, :enabled)
            ");
            $stmt->execute([
                'order_type'           => $order_type,
                'revision_of_order_id' => $revision_id,
                'company_id'           => $company_id,
                'client_id'            => $client_id,
                'account_rep_id'       => $account_rep_id,
                'enabled'              => 1, // New orders are enabled by default
            ]);
            $order_id = (int)$conn->lastInsertId();

            // 2) orders_static_motion
            $stmt = $conn->prepare("
                INSERT INTO orders_static_motion (
                    order_id,
                    needed_by, order_rush,
                    delivery_email, delivery_email_alt, po_number, additional_delivery_instructions,
                    headliner, support,
                    markets_json,
                    single_market_admat_set, single_market_production_template_set,
                    single_market_localization_add_market, single_market_localization_add_logo,
                    single_market_localization_additional_instructions,
                    single_market_custom_size_standard, single_market_custom_size_standard_json,
                    single_market_custom_size_spec_sheet, single_market_custom_size_spec_sheet_json,
                    single_market_custom_sizes_additional_instructions,
                    tour_id, venue_id, notes
                ) VALUES (
                    :order_id,
                    :needed_by, :order_rush,
                    :delivery_email, :delivery_email_alt, :po_number, :additional_delivery_instructions,
                    :headliner, :support,
                    :markets_json,
                    :single_market_admat_set, :single_market_production_template_set,
                    :single_market_localization_add_market, :single_market_localization_add_logo,
                    :single_market_localization_additional_instructions,
                    :single_market_custom_size_standard, :single_market_custom_size_standard_json,
                    :single_market_custom_size_spec_sheet, :single_market_custom_size_spec_sheet_json,
                    :single_market_custom_sizes_additional_instructions,
                    :tour_id, :venue_id, :notes
                )
            ");
            $stmt->execute([
                'order_id' => $order_id,

                'needed_by'    => !empty($needed_by) ? $needed_by : null,
                'order_rush'   => isset($_POST['order_rush']) ? 1 : 0,

                'delivery_email'     => $delivery_email,
                'delivery_email_alt' => $delivery_email_alt,
                'po_number'          => $po_number,
                'additional_delivery_instructions' => $additional_delivery_instructions,

                'headliner' => $headliner,
                'support'   => $support,

                'markets_json' => $markets_json,

                'single_market_admat_set'              => isset($_POST['single_market_admat_set']) ? 1 : 0,
                'single_market_production_template_set' => isset($_POST['single_market_production_template_set']) ? 1 : 0,

                'single_market_localization_add_market' => isset($_POST['single_market_localization_add_market']) ? 1 : 0,
                'single_market_localization_add_logo'   => isset($_POST['single_market_localization_add_logo']) ? 1 : 0,
                'single_market_localization_additional_instructions' => $localization_additional_instructions,

                'single_market_custom_size_standard'    => isset($_POST['single_market_custom_size_standard']) ? 1 : 0,
                'single_market_custom_size_standard_json' => $single_market_custom_size_standard_json,

                'single_market_custom_size_spec_sheet'  => isset($_POST['single_market_custom_size_spec_sheet']) ? 1 : 0,
                'single_market_custom_size_spec_sheet_json' => $single_market_custom_size_spec_sheet_json,

                'single_market_custom_sizes_additional_instructions' => $single_market_custom_sizes_additional_instructions,

                'tour_id' => $tour_id ?: null,
                'venue_id' => $venue_id ?: null,
                'notes' => $notes,
            ]);

            $conn->commit();
            $_SESSION['flash_success'] = "✅ Static/Motion order created.";
            header("Location: " . BASE_URL . "/employee/orders/sm/edit?id=" . $order_id);
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $errors[] = 'Failed to create order. Please try again.';
            // $errors[] = $e->getMessage(); // uncomment during dev if needed
        }
    }
}

// Initialize variables for form (when not submitted or on validation error)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $promoter_name = '';
    $promoter_company = '';
    $promoter_email = '';
    $promoter_phone = '';
    $client_id = '';
    $company_id = '';
    $tour_id = '';
    $venue_id = '';
}

// Define ORDERS constant for the form partial
define('ORDERS', true);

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
                    <h1 class="text-white mb-1">Add Static/Motion Order</h1>
                    <nav aria-label="breadcrumb">
                      <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/" class="text-light">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="text-light">Orders</a></li>
                        <li class="breadcrumb-item active text-secondary" aria-current="page">Add Static/Motion Order</li>
                      </ol>
                    </nav>
                  </div>
                </div>

            </div>

            <!-- Order Form -->
            <form method="post" class="needs-validation" enctype="multipart/form-data" novalidate>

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
                                           autocomplete="off"
                                           pattern="^[\+]?[1-9][\d]{0,15}$|^[\(]?[\d]{3}[\)]?[\s\-\.]?[\d]{3}[\s\-\.]?[\d]{4}$">
                                </div>
                            </div>

                            <div class="col-md-12 col-12 d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#clientModal">
                                    <i class="fas fa-search"></i> Search for Client
                                </button>
                                <button type="button" id="clearClientLink" class="btn btn-outline-secondary mb-3 d-none">
                                    Unlink client
                                </button>
                                <span id="clientLinkBadge" class="badge bg-info mb-3 d-none">Linked to client</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Include the SM Order Form HTML directly -->
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                <input type="hidden" name="revision_of_order_id" value="<?= htmlspecialchars($revision_of_order_id ?? '') ?>">
                <input type="hidden" name="tour_id" id="tour_id" value="<?= htmlspecialchars($tour_id ?? '') ?>">
                <input type="hidden" name="venue_id" id="venue_id" value="<?= htmlspecialchars($venue_id ?? '') ?>">

                <!-- Audio/Video Sections -->
                <div id="static-motion-section" class="order-section">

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
                                            <input class="form-check-input" type="checkbox" value="1" id="order_rush" name="order_rush" data-invoice-cost="50.00">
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

                    <!-- Delivery -->
                    <div class="card mb-4 bg-dark">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">2. Delivery</h5>
                        </div>
                        <div class="card-body bg-dark text-white">
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-4 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Email <span class="text-danger">*</span></label>
                                            <input type="text" name="delivery_email" autocomplete="off" class="form-control" value="<?= htmlspecialchars($delivery_email ?? '') ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-4 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Alt Email</label>
                                            <input type="text" name="delivery_email_alt" autocomplete="off" class="form-control" value="<?= htmlspecialchars($delivery_email_alt ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="col-md-4 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Purchase Order Number</label>
                                            <input type="text" name="po_number" autocomplete="off" class="form-control" value="<?= htmlspecialchars($po_number ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Additional Instructions</label><br>
                                            <textarea name="additional_delivery_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($additional_delivery_instructions ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Market Information -->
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
                                <div class="market-block market-multiplier mb-4">
                                    <div class="row g-3 mt-1">
                                        <div class="col-md-12 col-12">
                                            <div class="mb-12 market-label fw-bold">PRIMARY MARKET</div><hr>
                                        </div>
                                    </div>
                                    <div class="row g-3 mt-1">
                                        <div class="col-md-4 col-12">
                                            <div class="mb-12">
                                                <label class="form-label">City <span class="text-danger">*</span></label><br>
                                                <input type="text" name="market[][market]" rows="3" cols="50" class="form-control" value="" required>
                                                <div class="invalid-feedback">City/Market is required</div>
                                            </div>
                                        </div>
                                        <div class="col-md-4 col-12">
                                            <div class="mb-12">
                                                <label class="form-label">Venue <span class="text-danger">*</span></label><br>
                                                <input type="text" name="market[][venue]" rows="3" cols="50" class="form-control" value="" required>
                                                <div class="invalid-feedback">Venue is required</div>
                                            </div>
                                        </div>
                                        <div class="col-md-2">
                                            <div class="mb-12">
                                                <label class="form-label">Ticketing Link</label><br>
                                                <input type="text" name="market[][ticketing_link]" rows="3" cols="50" class="form-control" value="">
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
                                        <div class="row g-3 bg-dark border rounded">
                                            <div class="event-date-block col-md-12">
                                                <div class="row g-3">
                                                    <div class="col-md-12">
                                                        <div class="mb-3">
                                                            <label class="form-label">Show Date(s) <span class="text-danger">*</span></label>
                                                            <div class="row g-2">
                                                                <div class="col-md-4">
                                                                    <input type="date" name="" class="form-control date_picker" style="width: 100%;">
                                                                    <small class="form-text text-muted">Select one or more dates</small>
                                                                </div>
                                                                <div class="col-md-8">
                                                                    <input type="text" name="markets[][show_dates][]" class="form-control show_dates" placeholder="Selected dates will appear here">
                                                                    <small class="form-text text-muted">Dates will be added separated by commas</small>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div> <!-- end market-block -->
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
                                        <input class="form-check-input" type="checkbox" value="1" id="single_market_admat_set" name="single_market_admat_set" data-invoice-cost="150.00" data-invoice-multiplier="market-multiplier">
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
                                            <input class="form-check-input" type="checkbox" value="1" id="single_market_production_template_set" name="single_market_production_template_set" data-invoice-cost="300.00" data-invoice-multiplier="market-multiplier">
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
                                            <input class="form-check-input" type="checkbox" value="1" id="single_market_localization_add_market" name="single_market_localization_add_market" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">
                                            <label class="form-check-label ms-3 text-white" for="single_market_localization_add_market">
                                                Add date, venue and ticketing localization. $50 per market. Additional changes after delivery will incur additional charges.
                                            </label>
                                        </div>
                                    </div>
                                    <div class="ms-3 mt-2">
                                        <div class="form-check d-flex align-items-start">
                                            <input class="form-check-input" type="checkbox" value="1" id="single_market_localization_add_logo" name="single_market_localization_add_logo" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">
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
                                        <textarea name="single_market_localization_additional_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($localization_additional_instructions ?? '') ?></textarea>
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
                                            <input class="form-check-input" type="checkbox" value="1" id="single_market_custom_size_standard" name="single_market_custom_size_standard" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">
                                            <label class="form-check-label ms-3 text-white" for="single_market_custom_size_standard">
                                                Standard Custom Assets
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div id="single-market-custom-asset-container" style="display: none;">
                                    <div class="col-md-12 col-12 single-market-custom-asset-block">
                                        <div class="ms-3 mb-2">
                                            <div class="mb-12">
                                                <div class="row">
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="single_market_custom_size_standard[0][width]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-1 text-light text-center mt-2">
                                                        X
                                                    </div>
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="single_market_custom_size_standard[0][height]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <select name="single_market_custom_size_standard[0][unit]" class="form-select">
                                                            <option value="">Select Unit</option>
                                                            <option value="Pixels">Pixels</option>
                                                            <option value="mm">mm</option>
                                                            <option value="cm">cm</option>
                                                            <option value="Inches">Inches</option>
                                                            <option value="Feet">Feet</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-2">
                                                        <!-- Placeholder for remove button (dynamically inserted) -->
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="ms-3 mt-2" style="display: none;">
                                <button type="button" class="btn btn-outline-info btn-sm" id="single-market-add-custom-asset-btn" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">Add Custom Asset</button>
                            </div>

                            <div class="row g-3 mt-1">
                                <div class="col-md-12 col-12">
                                    <div class="ms-3 mt-2">
                                        <div class="form-check d-flex align-items-start">
                                            <input class="form-check-input" type="checkbox" value="1" id="single_market_custom_size_spec_sheet" name="single_market_custom_size_spec_sheet" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier">
                                            <label class="form-check-label ms-3 text-white" for="single_market_custom_size_spec_sheet">
                                                Assets Utilizing Spec Sheet with Safety Areas
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div id="single-market-custom-size-spec-sheet-container" style="display: none;">
                                    <div class="col-md-12 col-12 single-market-custom-size-spec-sheet-block">
                                        <div class="ms-3 mb-2">
                                            <div class="mb-12">
                                                <div class="row">
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="single_market_custom_sizes_spec_sheet[0][width]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-1 text-light text-center mt-2">
                                                        X
                                                    </div>
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="single_market_custom_sizes_spec_sheet[0][height]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <select name="single_market_custom_sizes_spec_sheet[0][unit]" class="form-select">
                                                            <option value="">Select Unit</option>
                                                            <option value="Pixels">Pixels</option>
                                                            <option value="mm">mm</option>
                                                            <option value="cm">cm</option>
                                                            <option value="Inches">Inches</option>
                                                            <option value="Feet">Feet</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-2">
                                                        <!-- Placeholder for remove button (dynamically inserted) -->
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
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
                                        <input class="form-check-input" type="checkbox" value="1" id="animated_asset_social_banner" name="animated_asset_social_banner" data-invoice-cost="250.00" data-invoice-multiplier="market-multiplier">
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
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_asset_social" name="animated_asset_social" data-invoice-cost="150.00" data-invoice-multiplier="market-multiplier">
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
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_asset_banner" name="animated_asset_banner" data-invoice-cost="150.00" data-invoice-multiplier="market-multiplier">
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
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_assets_localization_add_ticketing_link" name="animated_assets_localization_add_ticketing_link" data-invoice-cost="0.00" data-invoice-multiplier="market-multiplier">
                                            <label class="form-check-label ms-3 text-white" for="animated_assets_localization_add_ticketing_link">
                                                Include ticketing link on animated assets. Assets come with date and venue only unless ticketing is requested. Additional changes after delivery will incur additional charges.
                                            </label>
                                        </div>
                                    </div>
                                    <div class="ms-3 mt-2">
                                        <div class="form-check d-flex align-items-start">
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_assets_localization_add_logo" name="animated_assets_localization_add_logo" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier">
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
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_size_standard" name="animated_assets_custom_size_standard" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">
                                            <label class="form-check-label ms-3 text-white" for="animated_assets_custom_size_standard">
                                                Standard Custom Assets
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div id="animated-assets-custom-asset-container" style="display: none;">
                                    <div class="col-md-12 col-12 animated-assets-custom-asset-block">
                                        <div class="ms-3 mb-2">
                                            <div class="mb-12">
                                                <div class="row">
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="animated_assets_custom_size_standard[0][width]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-1 text-light text-center mt-2">
                                                        X
                                                    </div>
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="animated_assets_custom_size_standard[0][height]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <select name="animated_assets_custom_size_standard[0][unit]" class="form-select">
                                                            <option value="">Select Unit</option>
                                                            <option value="Pixels">Pixels</option>
                                                            <option value="mm">mm</option>
                                                            <option value="cm">cm</option>
                                                            <option value="Inches">Inches</option>
                                                            <option value="Feet">Feet</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-2">
                                                        <!-- Placeholder for remove button (dynamically inserted) -->
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="ms-3 mt-2" style="display: none;">
                                <button type="button" class="btn btn-outline-info btn-sm" id="animated-assets-add-custom-asset-btn" data-invoice-cost="50.00" data-invoice-multiplier="market-multiplier">Add Custom Asset</button>
                            </div>

                            <div class="row g-3 mt-1">
                                <div class="col-md-12 col-12">
                                    <div class="ms-3 mt-2">
                                        <div class="form-check d-flex align-items-start">
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_size_spec_sheet" name="animated_assets_custom_size_spec_sheet" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier">
                                            <label class="form-check-label ms-3 text-white" for="animated_assets_custom_size_spec_sheet">
                                                Assets Utilizing Spec Sheet with Safety Areas
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                <div id="animated-assets-custom-size-spec-sheet-container" style="display: none;">
                                    <div class="col-md-12 col-12 animated-assets-custom-size-spec-sheet-block">
                                        <div class="ms-3 mb-2">
                                            <div class="mb-12">
                                                <div class="row">
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="animated_assets_custom_sizes_spec_sheet[0][width]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-1 text-light text-center mt-2">
                                                        X
                                                    </div>
                                                    <div class="col-md-2 text-center">
                                                        <input type="text" name="animated_assets_custom_sizes_spec_sheet[0][height]" class="form-control" value="">
                                                    </div>
                                                    <div class="col-md-2">
                                                        <select name="animated_assets_custom_sizes_spec_sheet[0][unit]" class="form-select">
                                                            <option value="">Select Unit</option>
                                                            <option value="Pixels">Pixels</option>
                                                            <option value="mm">mm</option>
                                                            <option value="cm">cm</option>
                                                            <option value="Inches">Inches</option>
                                                            <option value="Feet">Feet</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-2">
                                                        <!-- Placeholder for remove button (dynamically inserted) -->
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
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
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_sizes_localization_add_ticketing_link" name="animated_assets_custom_sizes_localization_add_ticketing_link" data-invoice-cost="0.00" data-invoice-multiplier="market-multiplier">
                                            <label class="form-check-label ms-3 text-white" for="animated_assets_custom_sizes_localization_add_ticketing_link">
                                                Include ticketing link on animated assets. Assets come with date and venue only unless ticketing is requested. Additional changes after delivery will incur additional charges.
                                            </label>
                                        </div>
                                    </div>
                                    <div class="ms-3 mt-2">
                                        <div class="form-check d-flex align-items-start">
                                            <input class="form-check-input" type="checkbox" value="1" id="animated_assets_custom_sizes_localization_add_logo" name="animated_assets_custom_sizes_localization_add_logo" data-invoice-cost="100.00" data-invoice-multiplier="market-multiplier">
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

                </div>

                <!-- Fixed footer -->
                <div id="invoice-total-footer" class="bg-dark text-secondary p-3 fixed-bottom fw-bold d-flex justify-content-between align-items-center border-top border-primary" style="border-top: 2px solid #30115E !important;">
                    <div class="mx-auto">
                        Estimated Invoice Cost: $<span id="invoice-total">0.00</span>
                    </div>
                </div>

                <div class="card bg-dark border-light text-white mt-4 mb-4 p-3">
                    <button type="submit" class="btn btn-success btn-lg">
                        <i class="fas fa-plus"></i> Create Static/Motion Order
                    </button>
                </div>

            </form>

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
            linkBadge.classList.remove('d-none');
            clearBtn.classList.remove('d-none');

            // Close modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('clientModal'));
            if (modal) modal.hide();
        });
    });

    // Clear client link functionality
    clearBtn.addEventListener('click', () => {
        const clientId = document.querySelector('input[name="client_id"]');
        const companyId = document.querySelector('input[name="company_id"]');

        // Clear hidden IDs
        clientId.value = '';
        companyId.value = '';

        // Hide link indicators
        linkBadge.classList.add('d-none');
        clearBtn.classList.add('d-none');
    });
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
    const venueIdField = document.getElementById('venue_id');
    const unlinkVenueBtn = document.getElementById('unlinkVenueBtn');
    let currentMarketBlock = null; // Track which market block triggered the modal

    const isLinked = () => !!(venueIdField && String(venueIdField.value || '').trim().length);
    const showUnlink = (show) => unlinkVenueBtn?.classList.toggle('d-none', !show);

    // Initial state
    showUnlink(isLinked());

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

            if (venueIdField) venueIdField.value = venueId;

            // Update the specific market block that triggered the modal
            if (currentMarketBlock) {
                const marketInput = currentMarketBlock.querySelector('input[name="market[][market]"]');
                const venueInput = currentMarketBlock.querySelector('input[name="market[][venue]"]');

                if (marketInput && !marketInput.value) {
                    const market = [city, state].filter(Boolean).join(', ');
                    marketInput.value = market;
                    marketInput.dispatchEvent(new Event('input', { bubbles: true }));
                }

                if (venueInput && !venueInput.value) {
                    venueInput.value = venue;
                    venueInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
            } else {
                // Fallback: Update the first empty market/venue fields
                const marketInputs = document.querySelectorAll('input[name="market[][market]"]');
                const venueInputs = document.querySelectorAll('input[name="market[][venue]"]');

                for (let i = 0; i < marketInputs.length; i++) {
                    if (!marketInputs[i].value) {
                        const market = [city, state].filter(Boolean).join(', ');
                        marketInputs[i].value = market;
                        marketInputs[i].dispatchEvent(new Event('input', { bubbles: true }));
                        break;
                    }
                }

                for (let i = 0; i < venueInputs.length; i++) {
                    if (!venueInputs[i].value) {
                        venueInputs[i].value = venue;
                        venueInputs[i].dispatchEvent(new Event('input', { bubbles: true }));
                        break;
                    }
                }
            }

            showUnlink(true);
            bootstrap.Modal.getInstance(document.getElementById('venueModal'))?.hide();
        });
    });

    // Note: Global venue unlink functionality is maintained for backward compatibility
    // In the new multi-market system, venues are selected per-market using the venue lookup buttons
    // The global venue_id is mainly used for the unlink button display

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
    let marketCounter = 1;

    document.getElementById('add-market-btn')?.addEventListener('click', function() {
        marketCounter++;
        const container = document.getElementById('markets-container');
        const newMarketBlock = document.querySelector('.market-block').cloneNode(true);

        // Update the market label
        newMarketBlock.querySelector('.market-label').textContent = `MARKET ${marketCounter}`;

        // Clear input values
        newMarketBlock.querySelectorAll('input').forEach(input => input.value = '');

        // Add remove button
        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-outline-danger btn-sm mt-2';
        removeBtn.innerHTML = '<i class="fas fa-trash"></i> Remove Market';
        removeBtn.addEventListener('click', function() {
            newMarketBlock.remove();
            updateInvoiceTotal();
        });

        newMarketBlock.appendChild(removeBtn);
        container.appendChild(newMarketBlock);

        // Re-attach venue lookup listeners to include the new market block
        if (window.attachVenueLookupListeners) {
            window.attachVenueLookupListeners();
        }

        updateInvoiceTotal();
    });

    // Custom asset size toggles
    const customStandardCheckbox = document.getElementById('single_market_custom_size_standard');
    const customStandardContainer = document.getElementById('single-market-custom-asset-container');
    const customSpecSheetCheckbox = document.getElementById('single_market_custom_size_spec_sheet');
    const customSpecSheetContainer = document.getElementById('single-market-custom-size-spec-sheet-container');

    customStandardCheckbox?.addEventListener('change', function() {
        customStandardContainer.style.display = this.checked ? 'block' : 'none';
        document.querySelector('#single-market-add-custom-asset-btn').parentElement.style.display = this.checked ? 'block' : 'none';
    });

    customSpecSheetCheckbox?.addEventListener('change', function() {
        customSpecSheetContainer.style.display = this.checked ? 'block' : 'none';
        document.querySelector('#single-market-custom-size-add-spec-sheet-btn').parentElement.style.display = this.checked ? 'block' : 'none';
    });

    // Custom asset size toggles for Animated Assets
    const animatedStandardCheckbox = document.getElementById('animated_assets_custom_size_standard');
    const animatedStandardContainer = document.getElementById('animated-assets-custom-asset-container');
    const animatedSpecSheetCheckbox = document.getElementById('animated_assets_custom_size_spec_sheet');
    const animatedSpecSheetContainer = document.getElementById('animated-assets-custom-size-spec-sheet-container');

    animatedStandardCheckbox?.addEventListener('change', function() {
        animatedStandardContainer.style.display = this.checked ? 'block' : 'none';
        document.querySelector('#animated-assets-add-custom-asset-btn').parentElement.style.display = this.checked ? 'block' : 'none';
    });

    animatedSpecSheetCheckbox?.addEventListener('change', function() {
        animatedSpecSheetContainer.style.display = this.checked ? 'block' : 'none';
        document.querySelector('#animated-assets-custom-size-add-spec-sheet-btn').parentElement.style.display = this.checked ? 'block' : 'none';
    });

    // Add Custom Asset Button Functionality
    function createCustomAssetRow(namePrefix, container) {
        const newRow = document.createElement('div');
        newRow.className = 'col-md-12 col-12 single-market-custom-asset-block';
        newRow.innerHTML = `
            <div class="ms-3 mb-2">
                <div class="mb-12">
                    <div class="row">
                        <div class="col-md-2 text-center">
                            <input type="text" name="${namePrefix}[][width]" class="form-control" value="">
                        </div>
                        <div class="col-md-1 text-light text-center mt-2">
                            X
                        </div>
                        <div class="col-md-2 text-center">
                            <input type="text" name="${namePrefix}[][height]" class="form-control" value="">
                        </div>
                        <div class="col-md-2">
                            <select name="${namePrefix}[][unit]" class="form-select">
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
            updateInvoiceTotal();
        });

        container.appendChild(newRow);
        updateInvoiceTotal();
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

    // Date picker functionality for markets
    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('date_picker')) {
            const dateInput = e.target;
            const showDatesInput = dateInput.closest('.event-date-block').querySelector('.show_dates');

            if (dateInput.value) {
                const currentDates = showDatesInput.value ? showDatesInput.value.split(', ') : [];
                if (!currentDates.includes(dateInput.value)) {
                    currentDates.push(dateInput.value);
                    showDatesInput.value = currentDates.join(', ');
                }
            }
        }
    });

    // Initialize custom size containers based on current state for Single Market
    if (customStandardCheckbox && customStandardCheckbox.checked) {
        customStandardContainer.style.display = 'block';
        document.querySelector('#single-market-add-custom-asset-btn').parentElement.style.display = 'block';
    }

    if (customSpecSheetCheckbox && customSpecSheetCheckbox.checked) {
        customSpecSheetContainer.style.display = 'block';
        document.querySelector('#single-market-custom-size-add-spec-sheet-btn').parentElement.style.display = 'block';
    }

    // Initialize custom size containers based on current state for Animated Assets
    if (animatedStandardCheckbox && animatedStandardCheckbox.checked) {
        animatedStandardContainer.style.display = 'block';
        document.querySelector('#animated-assets-add-custom-asset-btn').parentElement.style.display = 'block';
    }

    if (animatedSpecSheetCheckbox && animatedSpecSheetCheckbox.checked) {
        animatedSpecSheetContainer.style.display = 'block';
        document.querySelector('#animated-assets-custom-size-add-spec-sheet-btn').parentElement.style.display = 'block';
    }

    // Initialize invoice calculation
    updateInvoiceTotal();
});

// File Upload Styles
const style = document.createElement('style');
style.textContent = `
    .uploaded-files-container {
        max-height: 200px;
        overflow-y: auto;
    }
    .uploaded-file-item {
        border: 1px solid #495057;
    }
    .uploaded-file-item:hover {
        background-color: #495057 !important;
    }
    .file-upload-container .form-control:focus {
        border-color: #0d6efd;
        box-shadow: 0 0 0 0.2rem rgba(13, 110, 253, 0.25);
    }
`;
document.head.appendChild(style);

// File Upload Functionality
document.addEventListener('DOMContentLoaded', function() {
    const specSheetsInput = document.getElementById('specSheetsInput');
    const logosInput = document.getElementById('logosInput');
    const specSheetsContainer = document.getElementById('specSheetsUploaded');
    const logosContainer = document.getElementById('logosUploaded');

    let uploadedSpecSheets = [];
    let uploadedLogos = [];

    function createFileDisplay(file, fileId, container, fileArray, inputElement) {
        const fileDiv = document.createElement('div');
        fileDiv.className = 'uploaded-file-item d-flex align-items-center justify-content-between bg-secondary p-2 mb-2 rounded';
        fileDiv.dataset.fileId = fileId;

        const isImage = file.type.startsWith('image/');

        const fileName = document.createElement(isImage ? 'a' : 'span');
        fileName.className = isImage ? 'file-name text-primary text-decoration-underline' : 'file-name text-white';
        fileName.textContent = file.name;
        if (isImage) {
            fileName.href = '#';
            fileName.style.cursor = 'pointer';
            fileName.addEventListener('click', (e) => {
                e.preventDefault();
                showImagePreview(file, file.name);
            });
        }

        const fileSize = document.createElement('small');
        fileSize.className = 'file-size text-muted ms-2';
        fileSize.textContent = `(${(file.size / 1024).toFixed(1)} KB)`;

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-sm btn-outline-danger';
        removeBtn.innerHTML = '<i class="fas fa-trash"></i>';
        removeBtn.addEventListener('click', () => {
            // Remove from array
            const index = fileArray.findIndex(f => f.id === fileId);
            if (index > -1) fileArray.splice(index, 1);

            // Remove from display
            fileDiv.remove();

            // Update hidden inputs
            updateHiddenInputs(container, fileArray);
        });

        const leftDiv = document.createElement('div');
        leftDiv.appendChild(fileName);
        leftDiv.appendChild(fileSize);

        fileDiv.appendChild(leftDiv);
        fileDiv.appendChild(removeBtn);
        container.appendChild(fileDiv);

        // Create hidden input for form submission
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = inputElement.id === 'specSheetsInput' ? 'spec_sheet_files[]' : 'logo_files[]';
        hiddenInput.value = fileId;
        fileDiv.appendChild(hiddenInput);
    }

    function showImagePreview(file, filename) {
        // Create or get existing modal
        let previewModal = document.getElementById('imagePreviewModal');
        if (!previewModal) {
            previewModal = document.createElement('div');
            previewModal.id = 'imagePreviewModal';
            previewModal.className = 'modal fade';
            previewModal.tabIndex = -1;
            previewModal.innerHTML = `
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="imagePreviewTitle">Image Preview</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body text-center">
                            <img id="imagePreviewImg" src="" alt="Preview" class="img-fluid" style="max-height: 500px;">
                        </div>
                    </div>
                </div>
            `;
            document.body.appendChild(previewModal);
        }

        // Update modal content
        document.getElementById('imagePreviewTitle').textContent = filename;
        const imgElement = document.getElementById('imagePreviewImg');

        // Create object URL for the file
        const reader = new FileReader();
        reader.onload = function(e) {
            imgElement.src = e.target.result;
        };
        reader.readAsDataURL(file);

        // Show modal
        new bootstrap.Modal(previewModal).show();
    }

    function updateHiddenInputs(container, fileArray) {
        // Remove existing hidden inputs
        container.querySelectorAll('input[type="hidden"]').forEach(input => input.remove());

        // Add current hidden inputs
        fileArray.forEach(fileObj => {
            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = container.id === 'specSheetsUploaded' ? 'spec_sheet_files[]' : 'logo_files[]';
            hiddenInput.value = fileObj.id;
            container.appendChild(hiddenInput);
        });
    }

    function handleFileUpload(input, container, fileArray) {
        input.addEventListener('change', function() {
            const file = this.files[0];
            if (!file) return;

            // Generate unique ID for this file
            const fileId = Date.now() + '_' + Math.random().toString(36).substr(2, 9);

            // Add to array
            fileArray.push({ id: fileId, file: file });

            // Display the file
            createFileDisplay(file, fileId, container, fileArray, input);

            // Clear the input so the same file can be selected again
            input.value = '';
        });
    }

    // Initialize file upload handlers
    handleFileUpload(specSheetsInput, specSheetsContainer, uploadedSpecSheets);
    handleFileUpload(logosInput, logosContainer, uploadedLogos);

    // Auto-fill function for testing - populates ALL fields
    window.autoFillForm = function() {
        console.log('Auto-filling ALL form fields...');
        
        // Generate random text
        function randomText(length = 10) {
            const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789 ';
            let result = '';
            for (let i = 0; i < length; i++) {
                result += chars.charAt(Math.floor(Math.random() * chars.length));
            }
            return result.trim();
        }
        
        // Generate random date (future)
        function randomDate() {
            const start = new Date();
            const end = new Date(start.getFullYear() + 1, start.getMonth(), start.getDate());
            return new Date(start.getTime() + Math.random() * (end.getTime() - start.getTime()))
                .toISOString().split('T')[0];
        }

        // Fill specific named fields first
        const specificFields = {
            'promoter_name': 'John Smith',
            'promoter_company': 'Test Promoter LLC',
            'promoter_email': 'john@testpromoter.com',
            'promoter_phone': '555-123-4567',
            'needed_by': randomDate(),
            'delivery_email': 'delivery@test.com',
            'delivery_email_alt': 'alt@test.com',
            'po_number': 'PO-' + randomText(8),
            'additional_delivery_instructions': 'Test delivery instructions: ' + randomText(20),
            'headliner': 'Test Headliner Artist\nSecond Line Headliner',
            'support': 'Test Support Act\nOpening Band',
            'single_market_localization_additional_instructions': 'Test localization instructions: ' + randomText(15),
            'single_market_custom_sizes_additional_instructions': 'Test custom sizes instructions: ' + randomText(15),
            'animated_assets_localization_additional_instructions': 'Test animated localization instructions: ' + randomText(15),
            'animated_assets_custom_sizes_additional_instructions': 'Test animated custom sizes instructions: ' + randomText(15)
        };

        // Fill specific fields
        Object.keys(specificFields).forEach(fieldName => {
            const field = document.querySelector(`[name="${fieldName}"]`);
            if (field) {
                field.value = specificFields[fieldName];
                console.log(`Filled ${fieldName}: ${specificFields[fieldName]}`);
            }
        });

        // Fill market fields (first market block)
        const firstMarketInput = document.querySelector('input[name="market[][market]"]');
        if (firstMarketInput) {
            firstMarketInput.value = 'Test Market City, ST';
            console.log('Filled first market');
        }
        
        const firstVenueInput = document.querySelector('input[name="market[][venue]"]');
        if (firstVenueInput) {
            firstVenueInput.value = 'Test Venue Name';
            console.log('Filled first venue');
        }

        const firstTicketingInput = document.querySelector('input[name="market[][ticketing_link]"]');
        if (firstTicketingInput) {
            firstTicketingInput.value = 'https://tickets.example.com/test-event';
            console.log('Filled first ticketing link');
        }

        // Fill date picker inputs first (they populate the show_dates)
        const datePickerInputs = document.querySelectorAll('input.date_picker[type="date"]');
        datePickerInputs.forEach((input, index) => {
            if (input) {
                const date1 = randomDate();
                const date2 = randomDate();
                // Set the date picker value and trigger change event
                input.value = date1;
                input.dispatchEvent(new Event('change', { bubbles: true }));
                // Add a second date after a brief delay
                setTimeout(() => {
                    input.value = date2;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }, 50 * (index + 1));
                console.log(`Filled date picker ${index + 1} with ${date1}, ${date2}`);
            }
        });

        // Also directly fill show dates inputs as backup
        setTimeout(() => {
            const showDatesInputs = document.querySelectorAll('input[name="markets[][show_dates][]"]');
            showDatesInputs.forEach((input, index) => {
                if (input && !input.value) {
                    input.value = randomDate() + ', ' + randomDate();
                    console.log(`Filled show dates ${index + 1} directly`);
                }
            });
        }, 500);

        // Fill ALL custom size width/height fields
        const customSizeInputs = document.querySelectorAll('input[name*="width"], input[name*="height"]');
        customSizeInputs.forEach(input => {
            if (input.name.includes('width')) {
                input.value = Math.floor(Math.random() * 1000) + 100;
            } else if (input.name.includes('height')) {
                input.value = Math.floor(Math.random() * 1000) + 100;
            }
        });

        // Fill ALL remaining text inputs, emails, textareas
        document.querySelectorAll('input[type="text"], input[type="email"], input[type="url"], textarea').forEach(input => {
            if (input.name && input.value === '' && !input.readOnly && input.style.display !== 'none' && input.offsetParent !== null) {
                if (input.name.includes('email')) {
                    input.value = randomText(5) + '@example.com';
                } else if (input.name.includes('url') || input.name.includes('link')) {
                    input.value = 'https://example.com/' + randomText(5);
                } else if (input.name.includes('date')) {
                    input.value = randomDate();
                } else {
                    input.value = randomText(12);
                }
                console.log(`Filled ${input.name}: ${input.value}`);
            }
        });
        
        // Fill ALL number inputs
        document.querySelectorAll('input[type="number"]').forEach(input => {
            if (input.name && !input.readOnly) {
                const min = parseInt(input.min) || 1;
                const max = parseInt(input.max) || 100;
                input.value = Math.floor(Math.random() * (max - min + 1)) + min;
                console.log(`Filled number ${input.name}: ${input.value}`);
            }
        });
        
        // Fill ALL date and datetime inputs
        document.querySelectorAll('input[type="date"], input[type="datetime-local"], input[type="datetime"]').forEach(input => {
            if (input.name && !input.readOnly && !input.value) {
                input.value = randomDate();
                input.dispatchEvent(new Event('change', { bubbles: true }));
                input.dispatchEvent(new Event('input', { bubbles: true }));
                console.log(`Filled date input ${input.name}: ${input.value}`);
            }
        });

        // Fill date pickers without names (like .date_picker class)
        document.querySelectorAll('input[type="date"]:not([name]), input.date_picker').forEach((input, index) => {
            if (!input.readOnly && !input.value) {
                input.value = randomDate();
                input.dispatchEvent(new Event('change', { bubbles: true }));
                input.dispatchEvent(new Event('input', { bubbles: true }));
                console.log(`Filled date picker ${index}: ${input.value}`);
            }
        });
        
        // Select from ALL dropdowns
        document.querySelectorAll('select').forEach(select => {
            if (select.name && select.options.length > 1) {
                const randomIndex = Math.floor(Math.random() * (select.options.length - 1)) + 1;
                select.selectedIndex = randomIndex;
                select.dispatchEvent(new Event('change'));
                console.log(`Selected option in ${select.name}: ${select.options[randomIndex].text}`);
            }
        });
        
        // Add additional markets first (before filling fields)
        const addMarketBtn = document.getElementById('add-market-btn');
        if (addMarketBtn) {
            console.log('Adding additional market...');
            addMarketBtn.click();
            // Wait a moment for market to be added
            setTimeout(() => {
                // Fill the newly added market fields
                const allMarketInputs = document.querySelectorAll('input[name="market[][market]"]');
                const allVenueInputs = document.querySelectorAll('input[name="market[][venue]"]');
                const allTicketingInputs = document.querySelectorAll('input[name="market[][ticketing_link]"]');
                
                allMarketInputs.forEach((input, index) => {
                    if (index > 0 && !input.value) { // Skip first market, already filled
                        input.value = `Test Market ${index + 1}, ST`;
                        console.log(`Filled market ${index + 1}`);
                    }
                });
                
                allVenueInputs.forEach((input, index) => {
                    if (index > 0 && !input.value) {
                        input.value = `Test Venue ${index + 1}`;
                        console.log(`Filled venue ${index + 1}`);
                    }
                });
                
                allTicketingInputs.forEach((input, index) => {
                    if (index > 0 && !input.value) {
                        input.value = `https://tickets.example.com/test-event-${index + 1}`;
                        console.log(`Filled ticketing link ${index + 1}`);
                    }
                });
                
                // Fill date pickers in newly added markets
                const newDatePickers = document.querySelectorAll('input.date_picker[type="date"]');
                newDatePickers.forEach((input, index) => {
                    if (input && !input.value) {
                        const date1 = randomDate();
                        const date2 = randomDate();
                        input.value = date1;
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                        setTimeout(() => {
                            input.value = date2;
                            input.dispatchEvent(new Event('change', { bubbles: true }));
                        }, 100);
                        console.log(`Filled new market date picker with ${date1}, ${date2}`);
                    }
                });
            }, 100);
        }


        // Check ALL checkboxes (100% check rate for testing) - Do this early so custom asset buttons become visible
        setTimeout(() => {
            document.querySelectorAll('input[type="checkbox"]').forEach(checkbox => {
                if (checkbox.name) {
                    checkbox.checked = true;
                    checkbox.dispatchEvent(new Event('change'));
                    console.log(`Checked ${checkbox.name}`);
                }
            });
            
            // Force invoice total update after all checkboxes are checked
            setTimeout(() => {
                if (window.updateInvoiceTotal) {
                    window.updateInvoiceTotal();
                    console.log('🧮 Invoice total updated');
                }
                
                // Now that checkboxes are checked, custom asset buttons should be visible
                // Add custom assets by clicking the buttons and populate them
                setTimeout(() => {
                    const customAssetButtons = [
                        'single-market-add-custom-asset-btn',
                        'single-market-custom-size-add-spec-sheet-btn', 
                        'animated-assets-add-custom-asset-btn',
                        'animated-assets-custom-size-add-spec-sheet-btn'
                    ];
                    
                    customAssetButtons.forEach((btnId, index) => {
                        setTimeout(() => {
                            const btn = document.getElementById(btnId);
                            if (btn && btn.offsetParent !== null) { // Check if visible
                                console.log(`Clicking custom asset button: ${btnId}`);
                                btn.click();
                                
                                // Wait for the new row to be added, then populate it
                                setTimeout(() => {
                                    console.log(`Populating new custom asset row for ${btnId}`);
                                    
                                    // Fill ALL width/height inputs that don't have values
                                    const allWidthInputs = document.querySelectorAll('input[name*="width"]');
                                    const allHeightInputs = document.querySelectorAll('input[name*="height"]');
                                    
                                    allWidthInputs.forEach((input, widthIndex) => {
                                        if (!input.value) {
                                            input.value = Math.floor(Math.random() * 1000) + 100;
                                            console.log(`Filled width input ${widthIndex}: ${input.value}`);
                                        }
                                    });
                                    
                                    allHeightInputs.forEach((input, heightIndex) => {
                                        if (!input.value) {
                                            input.value = Math.floor(Math.random() * 1000) + 100;
                                            console.log(`Filled height input ${heightIndex}: ${input.value}`);
                                        }
                                    });
                                    
                                    // Fill ALL unit select dropdowns
                                    const allUnitSelects = document.querySelectorAll('select[name*="unit"]');
                                    allUnitSelects.forEach((select, selectIndex) => {
                                        if (select.selectedIndex <= 0 && select.options.length > 1) {
                                            const randomIndex = Math.floor(Math.random() * (select.options.length - 1)) + 1;
                                            select.selectedIndex = randomIndex;
                                            select.dispatchEvent(new Event('change'));
                                            console.log(`Selected unit option ${selectIndex}: ${select.options[randomIndex].text}`);
                                        }
                                    });
                                    
                                }, 200); // Give time for the row to be created
                            } else {
                                console.log(`Custom asset button ${btnId} not visible, skipping`);
                            }
                        }, index * 300); // Stagger button clicks
                    });
                }, 300); // Wait for checkboxes to enable the buttons
                
            }, 100);
        }, 300);

        // Fill file upload fields (simulate file selection names)
        const specSheetInput = document.querySelector('input[name="spec_sheet_files[]"]');
        if (specSheetInput) {
            console.log('Note: File uploads require manual selection');
        }
        
        // Use lookups after everything is set up (longer delays to account for market/asset additions)
        // Use tour lookup - fix modal selector
        setTimeout(() => {
            const tourBtn = document.querySelector('button[data-bs-target="#tourModal"]');
            if (tourBtn) {
                console.log('Opening tour modal...');
                tourBtn.click();
                setTimeout(() => {
                    const firstTourBtn = document.querySelector('#tourModal .select-tour-btn');
                    if (firstTourBtn) {
                        firstTourBtn.click();
                        console.log('✅ Selected first tour');
                    }
                }, 500);
            }
        }, 1000);
        
        // Use artist lookup - fix modal selector  
        setTimeout(() => {
            const artistBtn = document.querySelector('button[data-bs-target="#artistModal"]');
            if (artistBtn) {
                console.log('Opening artist modal...');
                artistBtn.click();
                setTimeout(() => {
                    const firstHeadlinerBtn = document.querySelector('#artistModal .add-as-headliner');
                    if (firstHeadlinerBtn) {
                        firstHeadlinerBtn.click();
                        console.log('✅ Selected first artist as headliner');
                    }
                }, 500);
            }
        }, 1200);
        
        // Use venue lookups for ALL markets - fix modal selector
        setTimeout(() => {
            const venueBtns = document.querySelectorAll('button[data-bs-target="#venueModal"]');
            console.log(`Found ${venueBtns.length} venue buttons (should be 2+ if market was added)`);
            venueBtns.forEach((btn, index) => {
                setTimeout(() => {
                    console.log(`Opening venue modal ${index + 1}...`);
                    btn.click();
                    setTimeout(() => {
                        const firstVenueBtn = document.querySelector('#venueModal .select-venue-btn');
                        if (firstVenueBtn) {
                            firstVenueBtn.click();
                            console.log(`✅ Selected venue ${index + 1}`);
                        }
                    }, 500);
                }, index * 400);
            });
        }, 1400);
        
        // Use client lookup - clients are pre-loaded so no polling needed
        setTimeout(() => {
            const clientBtn = document.querySelector('button[data-bs-target="#clientModal"]');
            if (clientBtn) {
                console.log('Opening client modal...');
                clientBtn.click();
                
                setTimeout(() => {
                    const firstSelectClientBtn = document.querySelector('#clientModal .select-client-btn');
                    if (firstSelectClientBtn) {
                        console.log('Found client select button!');
                        console.log('Client data:', {
                            client_id: firstSelectClientBtn.dataset.client_id,
                            company_id: firstSelectClientBtn.dataset.company_id,
                            full_name: firstSelectClientBtn.dataset.full_name
                        });
                        firstSelectClientBtn.click();
                        console.log('✅ Clicked client select button');
                        
                        // Close the modal
                        setTimeout(() => {
                            const modal = document.querySelector('#clientModal');
                            if (modal) {
                                const bootstrapModal = bootstrap.Modal.getInstance(modal);
                                if (bootstrapModal) {
                                    bootstrapModal.hide();
                                }
                            }
                        }, 100);
                        
                    } else {
                        console.log('❌ No client select button found');
                        const allButtons = document.querySelectorAll('#clientModal button');
                        console.log(`Found ${allButtons.length} buttons in client modal`);
                        const modalTable = document.querySelector('#clientModal tbody');
                        console.log('Modal table content:', modalTable ? modalTable.innerHTML.substring(0, 300) : 'No table found');
                    }
                }, 500);
            }
        }, 2000);
        
        setTimeout(() => {
            console.log('🎯 COMPREHENSIVE AUTO-FILL COMPLETE!');
            console.log('📝 All fields populated with test data');
            console.log('📊 Multiple markets added');
            console.log('🔧 Custom assets added');
            console.log('☑️  All checkboxes checked');
            console.log('🧮 Invoice total should be updated');
            console.log('🔗 All lookups should populate IDs');
            
            // Verify critical hidden fields are populated
            const clientId = document.querySelector('input[name="client_id"]').value;
            const companyId = document.querySelector('input[name="company_id"]').value;
            const tourId = document.querySelector('input[name="tour_id"]').value;
            const venueId = document.querySelector('input[name="venue_id"]').value;
            
            console.log('🔍 VERIFICATION:');
            console.log(`   Client ID: ${clientId || 'NOT SET ❌'}`);
            console.log(`   Company ID: ${companyId || 'NOT SET ❌'}`);
            console.log(`   Tour ID: ${tourId || 'NOT SET ❌'}`);
            console.log(`   Venue ID: ${venueId || 'NOT SET ❌'}`);
            
            if (clientId && companyId) {
                console.log('✅ Form is ready to submit and save to database');
            } else {
                console.log('❌ Form missing required client/company IDs - check client lookup');
            }
            
            // Final invoice update to make sure it's calculated
            if (window.updateInvoiceTotal) {
                window.updateInvoiceTotal();
                console.log('💰 Final invoice calculation complete');
            }
        }, 4000);
    };
    
    // Add auto-fill button to page
    const autoFillBtn = document.createElement('button');
    autoFillBtn.type = 'button';
    autoFillBtn.className = 'btn btn-warning btn-sm mb-3';
    autoFillBtn.innerHTML = '🧪 Auto-Fill Form for Testing';
    autoFillBtn.onclick = autoFillForm;
    autoFillBtn.style.position = 'fixed';
    autoFillBtn.style.top = '10px';
    autoFillBtn.style.right = '10px';
    autoFillBtn.style.zIndex = '9999';
    document.body.appendChild(autoFillBtn);
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
