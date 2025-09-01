<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('delete_venues');

$page_title = 'Disable Venue';

$venue_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$venue_id) {
    $_SESSION['flash_error'] = 'Missing or invalid venue ID.';
    header("Location: " . BASE_URL . "/employee/venues/list");
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();

// Fetch venue details
$stmt = $conn->prepare("SELECT * FROM venues WHERE id = :id");
$stmt->execute(['id' => $venue_id]);
$venue = $stmt->fetch();

// Do not continue if venue is null
if (!$venue) {
    $_SESSION['flash_error'] = 'Venue not found.';
    header("Location: " . BASE_URL . "/employee/venues/list");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) {
        $_SESSION['flash_error'] = "Invalid CSRF token.";
        header("Location: " . BASE_URL . "/employee/venues/delete?id=" . $venue_id);
        exit;
    }

    $stmt = $conn->prepare("UPDATE venues SET enabled = 0 WHERE id = :id");
    $stmt->execute(['id' => $venue_id]);
    $_SESSION['flash_success'] = "✅ Venue disabled successfully.";
    header("Location: " . BASE_URL . "/employee/venues/list");
    exit;
}

// BEGIN HTML OUTPUT (safe to output now)
require_once __DIR__ . '/../../../includes/header.php';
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
                    <?php if (current_user_can('view_venues')): ?>
                        <li class="nav-item">
                            <a href="<?= BASE_URL ?>/employee/venues/list" class="nav-link text-white">
                                <i class="fas fa-map-marker-alt fa-fw"></i> Venues
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Venues Menu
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
                            <a href="<?= BASE_URL ?>/employee/venues/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">Disable Venue</h2>

            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <h3 class="mb-3">
                    Are you sure you want to disable the venue: <strong>
                        <?= htmlspecialchars($venue['venue_name'] ?? '') ?>
                    </strong>?<br><br>
                </h3>

                <form id="delete-venue-form" method="post">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <button type="submit" class="btn btn-danger me-2">Yes, Disable</button>
                    <a href="<?= BASE_URL ?>/employee/venues/list" class="btn btn-light">Cancel</a>
                </form>
                <div class="p-2"></div>
                <small class="text-light">Disabling venues means they will not be available for new events or bookings.</small>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
