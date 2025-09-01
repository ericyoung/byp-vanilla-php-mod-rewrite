<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_orders');

$page_title = 'View Static/Motion Order';

$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$order_id) {
    $_SESSION['flash_error'] = 'Missing or invalid order ID.';
    header("Location: " . BASE_URL . "/employee/orders/list");
    exit;
}

$conn = db_connect();

// Fetch order details with related data
$stmt = $conn->prepare("
    SELECT o.*, sm.*, c.company_name, u.full_name as client_name, u.email as client_email
    FROM orders o
    INNER JOIN orders_static_motion sm ON sm.order_id = o.id
    LEFT JOIN companies c ON c.id = o.company_id
    LEFT JOIN clients cl ON cl.id = o.client_id
    LEFT JOIN users u ON u.id = cl.user_id
    WHERE o.id = :id AND o.order_type = 'static_motion'
");
$stmt->execute(['id' => $order_id]);
$order = $stmt->fetch();

// Do not continue if order is null
if (!$order) {
    $_SESSION['flash_error'] = 'Static/Motion order not found.';
    header("Location: " . BASE_URL . "/employee/orders/list");
    exit;
}

// Process JSON data
$markets_data = [];
if (!empty($order['sm_markets_json'])) {
    $markets_data = json_decode($order['sm_markets_json'], true) ?? [];
}

$custom_sizes_data = [];
if (!empty($order['sm_custom_sizes_json'])) {
    $custom_sizes_data = json_decode($order['sm_custom_sizes_json'], true) ?? [];
}

$custom_spec_sheet_data = [];
if (!empty($order['sm_custom_spec_sheet_json'])) {
    $custom_spec_sheet_data = json_decode($order['sm_custom_spec_sheet_json'], true) ?? [];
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
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_orders')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="nav-link text-white"><i class="fas fa-route fa-fw"></i> Orders</a></li>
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

                <div class="row">
                    <div class="col-12">
                        <div class="d-grid d-md-inline">
                            <a href="<?= BASE_URL ?>/employee/orders/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to Orders</a>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                  <div>
                    <h1 class="text-white mb-1">Static/Motion Order #<?= (int)$order_id ?></h1>
                    <nav aria-label="breadcrumb">
                      <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>" class="text-light">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="text-light">Orders</a></li>
                        <li class="breadcrumb-item active text-secondary" aria-current="page">SM Order #<?= $order_id ?></li>
                      </ol>
                    </nav>
                  </div>

                  <!-- Action buttons -->
                  <div class="d-flex gap-2">
                    <?php if (current_user_can('edit_orders')): ?>
                      <a href="<?= BASE_URL ?>/employee/orders/sm/edit?id=<?= $order_id ?>" class="btn btn-warning">
                        <i class="fas fa-edit"></i> Edit
                      </a>
                    <?php endif; ?>
                    <?php if (current_user_can('delete_orders')): ?>
                      <a href="<?= BASE_URL ?>/employee/orders/sm/delete?id=<?= $order_id ?>" class="btn btn-danger">
                        <i class="fas fa-ban"></i> Disable
                      </a>
                    <?php endif; ?>
                  </div>
                </div>

            </div>

            <!-- Order Overview -->
            <div class="card bg-dark border-light text-white mb-4">
                <div class="card-header bg-primary">
                    <h4 class="mb-0">Order Overview</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-2"><strong>Order ID:</strong> #<?= $order_id ?></div>
                            <div class="mb-2"><strong>Order Type:</strong> <span class="badge bg-info">Static/Motion</span></div>
                            <div class="mb-2"><strong>Company:</strong> <?= htmlspecialchars($order['company_name'] ?? 'N/A') ?></div>
                            <div class="mb-2"><strong>Client:</strong> <?= htmlspecialchars($order['client_name'] ?? 'N/A') ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-2"><strong>Status:</strong> 
                                <?php if ($order['enabled']): ?>
                                    <span class="badge bg-success">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Disabled</span>
                                <?php endif; ?>
                            </div>
                            <div class="mb-2"><strong>Created:</strong> <?= date('M j, Y g:i A', strtotime($order['created_at'])) ?></div>
                            <div class="mb-2"><strong>Updated:</strong> <?= date('M j, Y g:i A', strtotime($order['updated_at'])) ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Due Date Section -->
            <div class="card bg-dark border-light text-white mb-4">
                <div class="card-header bg-primary">
                    <h4 class="mb-0">1. Due Date</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-2"><strong>Needed By:</strong> 
                                <?= $order['sm_needed_by'] ? date('M j, Y', strtotime($order['sm_needed_by'])) : 'Not specified' ?>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-2"><strong>Rush Order:</strong> 
                                <?php if ($order['sm_order_rush']): ?>
                                    <span class="badge bg-warning text-dark">YES (+$50.00)</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">No</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Delivery Section -->
            <div class="card bg-dark border-light text-white mb-4">
                <div class="card-header bg-primary">
                    <h4 class="mb-0">2. Delivery</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="mb-2"><strong>Email:</strong> <?= htmlspecialchars($order['sm_delivery_email'] ?? 'N/A') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-2"><strong>Alt Email:</strong> <?= htmlspecialchars($order['sm_delivery_email_alt'] ?? 'N/A') ?></div>
                        </div>
                        <div class="col-md-4">
                            <div class="mb-2"><strong>PO Number:</strong> <?= htmlspecialchars($order['sm_po_number'] ?? 'N/A') ?></div>
                        </div>
                    </div>
                    <?php if (!empty($order['sm_additional_delivery_instructions'])): ?>
                        <div class="mt-3">
                            <strong>Additional Instructions:</strong>
                            <div class="bg-secondary p-2 rounded mt-1">
                                <?= nl2br(htmlspecialchars($order['sm_additional_delivery_instructions'])) ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Market Information Section -->
            <div class="card bg-dark border-light text-white mb-4">
                <div class="card-header bg-primary">
                    <h4 class="mb-0">3. Market Information</h4>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-12">
                            <div class="mb-3"><strong>Headliner:</strong></div>
                            <div class="bg-secondary p-2 rounded mb-3">
                                <?= nl2br(htmlspecialchars($order['sm_headliner'] ?? 'N/A')) ?>
                            </div>
                        </div>
                    </div>
                    <?php if (!empty($order['sm_support'])): ?>
                        <div class="row">
                            <div class="col-12">
                                <div class="mb-3"><strong>Support:</strong></div>
                                <div class="bg-secondary p-2 rounded mb-3">
                                    <?= nl2br(htmlspecialchars($order['sm_support'])) ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($markets_data)): ?>
                        <div class="mt-4">
                            <h5>Markets:</h5>
                            <?php foreach ($markets_data as $index => $market): ?>
                                <div class="bg-secondary p-3 rounded mb-3">
                                    <h6 class="text-warning"><?= $index === 0 ? 'PRIMARY MARKET' : 'MARKET ' . ($index + 1) ?></h6>
                                    <div class="row">
                                        <div class="col-md-4">
                                            <strong>City:</strong> <?= htmlspecialchars($market['market'] ?? 'N/A') ?>
                                        </div>
                                        <div class="col-md-4">
                                            <strong>Venue:</strong> <?= htmlspecialchars($market['venue'] ?? 'N/A') ?>
                                        </div>
                                        <div class="col-md-4">
                                            <strong>Ticketing Link:</strong> <?= htmlspecialchars($market['ticketing_link'] ?? 'N/A') ?>
                                        </div>
                                    </div>
                                    <?php if (!empty($market['show_dates'])): ?>
                                        <div class="mt-2">
                                            <strong>Show Dates:</strong>
                                            <?php if (is_array($market['show_dates'])): ?>
                                                <?= implode(', ', $market['show_dates']) ?>
                                            <?php else: ?>
                                                <?= htmlspecialchars($market['show_dates']) ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Static/Motion Asset Orders Section -->
            <div class="card bg-dark border-light text-white mb-4">
                <div class="card-header bg-primary">
                    <h4 class="mb-0">4. Static/Motion Asset Orders</h4>
                </div>
                <div class="card-body">
                    <h5 class="text-warning mb-3">Single Market License Packages</h5>
                    
                    <div class="row">
                        <div class="col-12">
                            <div class="mb-3">
                                <strong>Admat Set ($150 per Market):</strong>
                                <?php if ($order['sm_single_market_admat_set']): ?>
                                    <span class="badge bg-success ms-2">YES</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary ms-2">No</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="mb-3">
                                <strong>Production Template Set ($300 per Market):</strong>
                                <?php if ($order['sm_single_market_production_template_set']): ?>
                                    <span class="badge bg-success ms-2">YES</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary ms-2">No</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <h6 class="text-warning mt-4 mb-3">Localization</h6>
                    <div class="row">
                        <div class="col-12">
                            <div class="mb-3">
                                <strong>Add Localization ($50 per Market):</strong>
                                <?php if ($order['sm_single_market_localization_add_market']): ?>
                                    <span class="badge bg-success ms-2">YES</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary ms-2">No</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="mb-3">
                                <strong>Add Venue Logo ($50 per Market):</strong>
                                <?php if ($order['sm_single_market_localization_add_logo']): ?>
                                    <span class="badge bg-success ms-2">YES</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary ms-2">No</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($order['sm_single_market_localization_additional_instructions'])): ?>
                        <div class="mt-3">
                            <strong>Localization Instructions:</strong>
                            <div class="bg-secondary p-2 rounded mt-1">
                                <?= nl2br(htmlspecialchars($order['sm_single_market_localization_additional_instructions'])) ?>
                            </div>
                        </div>
                    <?php endif; ?>

                    <h6 class="text-warning mt-4 mb-3">A La Carte / Custom Static Sizes</h6>
                    <div class="row">
                        <div class="col-12">
                            <div class="mb-3">
                                <strong>Standard Custom Assets:</strong>
                                <?php if ($order['sm_single_market_custom_size_standard']): ?>
                                    <span class="badge bg-success ms-2">YES</span>
                                    <?php if (!empty($custom_sizes_data)): ?>
                                        <div class="mt-2">
                                            <?php foreach ($custom_sizes_data as $size): ?>
                                                <div class="badge bg-info me-2">
                                                    <?= htmlspecialchars($size['width']) ?> x <?= htmlspecialchars($size['height']) ?> <?= htmlspecialchars($size['unit']) ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-secondary ms-2">No</span>
                                <?php endif; ?>
                            </div>
                            
                            <div class="mb-3">
                                <strong>Assets with Spec Sheet:</strong>
                                <?php if ($order['sm_single_market_custom_size_spec_sheet']): ?>
                                    <span class="badge bg-success ms-2">YES</span>
                                    <?php if (!empty($custom_spec_sheet_data)): ?>
                                        <div class="mt-2">
                                            <?php foreach ($custom_spec_sheet_data as $size): ?>
                                                <div class="badge bg-info me-2">
                                                    <?= htmlspecialchars($size['width']) ?> x <?= htmlspecialchars($size['height']) ?> <?= htmlspecialchars($size['unit']) ?>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-secondary ms-2">No</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($order['sm_single_market_custom_sizes_additional_instructions'])): ?>
                        <div class="mt-3">
                            <strong>Custom Sizes Instructions:</strong>
                            <div class="bg-secondary p-2 rounded mt-1">
                                <?= nl2br(htmlspecialchars($order['sm_single_market_custom_sizes_additional_instructions'])) ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Notes Section -->
            <?php if (!empty($order['notes'])): ?>
                <div class="card bg-dark border-light text-white mb-4">
                    <div class="card-header bg-primary">
                        <h4 class="mb-0">Notes</h4>
                    </div>
                    <div class="card-body">
                        <div class="bg-secondary p-3 rounded">
                            <?= nl2br(htmlspecialchars($order['notes'])) ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>