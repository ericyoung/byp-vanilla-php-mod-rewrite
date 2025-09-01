<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_venues');

$page_title = 'View Venue';

$venue_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$venue_id) {
    $_SESSION['flash_error'] = 'Missing or invalid venue ID.';
    header("Location: " . BASE_URL . "/employee/venues/list");
    exit;
}

$conn = db_connect();

// Fetch venue + company
$stmt = $conn->prepare("
    SELECT v.*, c.company_name
    FROM venues v
    JOIN companies c ON c.id = v.company_id
    WHERE v.id = :id
");
$stmt->execute(['id' => $venue_id]);
$venue = $stmt->fetch();

if (!$venue) {
    $_SESSION['flash_error'] = 'Venue not found.';
    header("Location: " . BASE_URL . "/employee/venues/list");
    exit;
}

require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_venues')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/venues/list" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Venues</a></li>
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
                    <div class="alert alert-success alert-dismissible fade show">
                        <?= htmlspecialchars($_SESSION['flash_success']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>
                <?php if (!empty($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <?= htmlspecialchars($_SESSION['flash_error']) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>

                <a href="<?= BASE_URL ?>/employee/venues/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>

                <h2 class="mt-4 text-light">View Venue</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <h3 class="mb-3"><?= htmlspecialchars($venue['venue_name']) ?></h3>
                <hr>
                <p><strong>Company:</strong> <span class="text-muted"><?= htmlspecialchars($venue['company_name']) ?></span></p>
                <p><strong>City:</strong> <span class="text-muted"><?= htmlspecialchars($venue['city']) ?></span></p>
                <p><strong>State:</strong> <span class="text-muted"><?= htmlspecialchars($venue['state']) ?></span></p>
                <?php if (!empty($venue['notes'])): ?>
                    <p><strong>Notes:</strong><br><span class="text-muted"><?= nl2br(htmlspecialchars($venue['notes'])) ?></span></p>
                <?php endif; ?>
                <p><strong>Enabled:</strong> <span class="text-muted"><?= $venue['enabled'] ? 'Yes' : 'No' ?></span></p>

                <div class="mt-4">
                    <?php if (current_user_can('edit_venues')): ?>
                        <a href="<?= BASE_URL ?>/employee/venues/edit?id=<?= $venue_id ?>" class="btn btn-primary me-2">Edit</a>
                    <?php endif; ?>
                    <?php if (current_user_can('delete_venues') && $venue['enabled'] == 1): ?>
                        <a href="<?= BASE_URL ?>/employee/venues/delete?id=<?= $venue_id ?>" class="btn btn-danger">Delete</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
