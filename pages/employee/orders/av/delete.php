<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('delete_orders');

$page_title = 'Disable Audio/Video Order';

$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$order_id) {
    $_SESSION['flash_error'] = 'Missing or invalid order ID.';
    header("Location: " . BASE_URL . "/employee/orders/list");
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();

// Fetch order details with related data
$stmt = $conn->prepare("
    SELECT o.*, oav.headliner, oav.promoter_name, oav.promoter_company, oav.venue, oav.market
    FROM orders o
    INNER JOIN orders_audio_video oav ON oav.order_id = o.id
    WHERE o.id = :id AND o.order_type = 'audio_video'
");
$stmt->execute(['id' => $order_id]);
$order = $stmt->fetch();

// Do not continue if order is null
if (!$order) {
    $_SESSION['flash_error'] = 'Audio/Video order not found.';
    header("Location: " . BASE_URL . "/employee/orders/list");
    exit;
}

// Check if order is already disabled
if ($order['enabled'] == 0) {
    $_SESSION['flash_error'] = 'This order is already disabled.';
    header("Location: " . BASE_URL . "/employee/orders/list");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) {
        $_SESSION['flash_error'] = "Invalid CSRF token.";
        header("Location: " . BASE_URL . "/employee/orders/av/delete?id=" . $order_id);
        exit;
    }

    // Soft delete: Update orders table only
    try {
        $conn->beginTransaction();

        // Disable the order (centralized enabled field)
        $stmt = $conn->prepare("UPDATE orders SET enabled = 0 WHERE id = :id");
        $stmt->execute(['id' => $order_id]);

        $conn->commit();
        $_SESSION['flash_success'] = " Audio/Video order disabled successfully.";
        header("Location: " . BASE_URL . "/employee/orders/list");
        exit;

    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['flash_error'] = 'Failed to disable order. Please try again.';
        header("Location: " . BASE_URL . "/employee/orders/av/delete?id=" . $order_id);
        exit;
    }
}

// Get company name for display
$company_name = '';
if ($order['company_id']) {
    $stmt = $conn->prepare("SELECT company_name FROM companies WHERE id = ?");
    $stmt->execute([$order['company_id']]);
    $company_name = $stmt->fetchColumn() ?: '';
}

// BEGIN HTML OUTPUT (safe to output now)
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
                    <h1 class="text-white mb-1">Disable Audio/Video Order #<?= (int)$order_id ?></h1>
                    <nav aria-label="breadcrumb">
                      <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>" class="text-light">Dashboard</a></li>
                        <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="text-light">Orders</a></li>
                        <li class="breadcrumb-item active text-secondary" aria-current="page">Disable Order #<?= $order_id ?></li>
                      </ol>
                    </nav>
                  </div>
                </div>

            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">

                <!-- Order Information -->
                <div class="alert alert-primary mb-4" role="alert">
                    <div class="row">
                        <div class="col-md-6">
                            <strong>Order ID:</strong> #<?= $order_id ?><br>
                            <strong>Order Type:</strong> Audio/Video Order
                        </div>
                        <div class="col-md-6">
                            <strong>Company:</strong> <?= htmlspecialchars($company_name) ?><br>
                            <strong>Status:</strong> <span class="badge bg-success">Active</span>
                        </div>
                    </div>
                </div>

                <!-- Order Details -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="mb-2">
                            <strong>Headliner:</strong><br>
                            <span class="text-info"><?= htmlspecialchars($order['headliner'] ?? '') ?></span>
                        </div>
                        <div class="mb-2">
                            <strong>Venue:</strong><br>
                            <span class="text-info"><?= htmlspecialchars($order['venue'] ?? '') ?></span>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-2">
                            <strong>Promoter:</strong><br>
                            <span class="text-info"><?= htmlspecialchars($order['promoter_name'] ?? '') ?></span>
                        </div>
                        <div class="mb-2">
                            <strong>Company:</strong><br>
                            <span class="text-info"><?= htmlspecialchars($order['promoter_company'] ?? '') ?></span>
                        </div>
                    </div>
                </div>

                <hr class="border-secondary">

                <h3 class="mb-3 text-warning">
                    <i class="fas fa-exclamation-triangle"></i>
                    Are you sure you want to disable this order?
                </h3>

                <div class="alert alert-danger mb-4" role="alert">
                    <h5 class="alert-heading">Warning!</h5>
                    <p class="mb-2">This action will:</p>
                    <ul class="mb-0">
                        <li>Mark this order as disabled in the system</li>
                        <li>Hide it from active order lists</li>
                    </ul>
                </div>

                <form id="delete-order-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <button type="submit" class="btn btn-danger me-2">
                        <i class="fas fa-ban"></i> Yes, Disable Order
                    </button>
                    <a href="<?= BASE_URL ?>/employee/orders/list" class="btn btn-primary">
                        <i class="fas fa-times"></i> Cancel
                    </a>

                </form>

                <div class="p-2"></div>
                <small class="text-muted">
                    <i class="fas fa-info-circle"></i>
                    Disabling orders marks them as inactive but preserves all data for record-keeping purposes.
                </small>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
