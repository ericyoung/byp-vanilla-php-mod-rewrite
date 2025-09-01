<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_artists');

$page_title = 'View Artist';

$artist_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$artist_id) {
    $_SESSION['flash_error'] = 'Missing or invalid artist ID.';
    header("Location: " . BASE_URL . "/employee/artists/list");
    exit;
}

$conn = db_connect();

// Fetch company details
$stmt = $conn->prepare("SELECT * FROM artists WHERE id = :id");
$stmt->execute(['id' => $artist_id]);
$artist = $stmt->fetch();

// Do not continue if company is null
if (!$artist) {
    $_SESSION['flash_error'] = 'artist not found.';
    header("Location: " . BASE_URL . "/employee/artists/list");
    exit;
}

// Set variables for form pre-fill
$name = $artist['artist_name'];
$notes = $artist['notes'];
$enabled = $artist['enabled'];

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
                    <?php if (current_user_can('view_artists')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/artists/list" class="nav-link text-white"><i class="fas fa-guitar fa-fw"></i> Artists</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Artists Menu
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
                            <a href="<?= BASE_URL ?>/employee/artists/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">View Artist</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <div class="p-4">
                    <h3 class="mb-3"><?= htmlspecialchars($artist['artist_name'] ?? '') ?></h3><hr>
                    <?php if (!empty($artist['notes'])): ?>
                        <p><strong>Notes:</strong><br><?= htmlspecialchars($artist['notes']) ?></p>
                    <?php endif; ?>
                    <p><strong>Enabled:</strong><br><?= (int)$artist['enabled'] == 1 ? 'Yes' : 'No' ?></p>

                    <div class="mt-4">
                        <?php if (current_user_can('edit_artists')): ?>
                            <a href="<?= BASE_URL ?>/employee/artists/edit?id=<?= $artist_id ?>" class="btn btn-primary me-2">Edit</a>
                        <?php endif; ?>
                        <?php if (current_user_can('delete_artists') && $artist['enabled'] == 1): ?>
                            <a href="<?= BASE_URL ?>/employee/artists/delete?id=<?= $artist_id ?>" class="btn btn-danger me-2">Delete</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
