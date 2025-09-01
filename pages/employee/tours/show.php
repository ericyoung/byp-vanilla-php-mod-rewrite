<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_tours');

$page_title = 'View Tour';

$tour_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$tour_id) {
    $_SESSION['flash_error'] = 'Missing or invalid tour ID.';
    header("Location: " . BASE_URL . "/employee/tours/list");
    exit;
}

$conn = db_connect();

// Fetch company details
$stmt = $conn->prepare("SELECT tours.*, users.full_name as account_rep FROM tours LEFT JOIN users on users.id=tours.account_rep_id WHERE tours.id = :id");
$stmt->execute(['id' => $tour_id]);
$tour = $stmt->fetch();

// Do not continue if company is null
if (!$tour) {
    $_SESSION['flash_error'] = 'Tour not found.';
    header("Location: " . BASE_URL . "/employee/tours/list");
    exit;
}

// Existing:
$stmt = $conn->prepare("SELECT tours.*, users.full_name as account_rep FROM tours LEFT JOIN users on users.id=tours.account_rep_id WHERE tours.id = :id");
$stmt->execute(['id' => $tour_id]);
$tour = $stmt->fetch();

// NEW: fetch linked artists (headliners first)
$st = $conn->prepare("
    SELECT a.id, a.artist_name, ta.headliner
    FROM tours_artists ta
    JOIN artists a ON a.id = ta.artist_id
    WHERE ta.tour_id = :id
    ORDER BY ta.headliner DESC, a.artist_name ASC
");
$st->execute(['id' => $tour_id]);
$tour_artists = $st->fetchAll(PDO::FETCH_ASSOC);


// Set variables for form pre-fill
$tour_name = $tour['tour_name'];
$intro_line = $tour['intro_line'];
$outro_line = $tour['outro_line'];
$produced_by = $tour['produced_by'];
$account_rep_id = $tour['account_rep_id'];
$account_rep = $tour['account_rep'];
$notes = $tour['notes'];
$enabled = $tour['enabled'];

// BEGIN HTML OUTPUT (safe to output now)
require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar (collapsible on small screens) -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_tours')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/tours/list" class="nav-link text-white"><i class="fas fa-route fa-fw"></i> Tours</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Tours Menu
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
                            <a href="<?= BASE_URL ?>/employee/tours/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">View Tour</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <div class="p-4">
                    <h3 class="mb-3"><?= htmlspecialchars($tour['tour_name'] ?? '') ?></h3><hr>

                    <?php if (!empty($tour_artists)): ?>
                        <style>
                            .artist-badge {
                                font-size: 0.9rem;
                                padding: 0.5em 0.75em;
                            }
                        </style>

                        <p class="mb-3">
                            <strong>Headliner:</strong><br>

                            <!-- Headliners -->
                            <?php foreach ($tour_artists as $ta): ?>
                                <?php if ((int)$ta['headliner'] === 1): ?>
                                    <span class="badge artist-badge bg-primary my-1 me-1">
                                        <?= htmlspecialchars($ta['artist_name']) ?>
                                    </span>
                                <?php endif; ?>
                            <?php endforeach; ?>

                            <div class="mt-1"></div>

                            <strong>Support:</strong><br>
                            <!-- Non-headliners -->
                            <?php foreach ($tour_artists as $ta): ?>
                                <?php if ((int)$ta['headliner'] !== 1): ?>
                                    <span class="badge artist-badge bg-secondary my-1 me-1">
                                        <?= htmlspecialchars($ta['artist_name']) ?>
                                    </span>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </p>
                    <?php endif; ?>




                    <?php if (!empty($tour['account_rep'])): ?>
                        <p><strong>Account Rep:</strong><br><span class="text-muted"><?= htmlspecialchars($tour['account_rep']) ?></span></p>
                    <?php endif; ?>
                    <?php if (!empty($tour['intro_line'])): ?>
                        <p><strong>Intro Line:</strong><br><span class="text-muted"><?= htmlspecialchars($tour['intro_line'] ?? '') ?: '' ?></span></p>
                    <?php endif; ?>
                    <?php if (!empty($tour['outro_line'])): ?>
                        <p><strong>Outro Line:</strong><br><span class="text-muted"><?= htmlspecialchars($tour['outro_line'] ?? '') ?: '' ?></span></p>
                    <?php endif; ?>
                    <?php if (!empty($tour['produced_by'])): ?>
                        <p><strong>Produced By:</strong><br><span class="text-muted"><?= htmlspecialchars($tour['produced_by']) ?></span></p>
                    <?php endif; ?>
                    <?php if (!empty($tour['notes'])): ?>
                        <p><strong>Notes:</strong><br><span class="text-muted"><?= htmlspecialchars($tour['notes']) ?></span></p>
                    <?php endif; ?>
                    <p><strong>Enabled:</strong><br><span class="text-muted"><?= (int)$tour['enabled'] == 1 ? 'Yes' : 'No' ?></span></p>

                    <div class="mt-4">
                        <?php if (current_user_can('edit_tours')): ?>
                            <a href="<?= BASE_URL ?>/employee/tours/edit?id=<?= $tour_id ?>" class="btn btn-primary me-2">Edit</a>
                        <?php endif; ?>
                        <?php if (current_user_can('delete_tours') && $tour['enabled'] == 1): ?>
                            <a href="<?= BASE_URL ?>/employee/tours/delete?id=<?= $tour_id ?>" class="btn btn-danger me-2">Delete</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
