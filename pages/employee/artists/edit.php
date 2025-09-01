<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('edit_artists');

$page_title = 'Edit Artist';

$artist_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$artist_id) {
    $_SESSION['flash_error'] = 'Missing or invalid artist ID.';
    header("Location: " . BASE_URL . "/employee/artists/list");
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// Fetch artist details
$stmt = $conn->prepare("SELECT * FROM artists WHERE id = :id");
$stmt->execute(['id' => $artist_id]);
$artist = $stmt->fetch();

// Do not continue if artist is null
if (!$artist) {
    $_SESSION['flash_error'] = 'Artist not found.';
    header("Location: " . BASE_URL . "/employee/artists/list");
    exit;
}

// Set variables for form pre-fill
$artist_name = $artist['artist_name'];
$notes = $artist['notes'];
$enabled = $artist['enabled'];

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

    $artist_name = trim($_POST['artist_name'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $enabled = isset($_POST['enabled']) ? 1 : 0;

    if (!$artist_name) $errors[] = "Artist Name is required.";

    // Uniqueness check for headliner + support
    $stmt = $conn->prepare("SELECT COUNT(*) FROM artists WHERE artist_name = :artist_name AND id != :id");
    $stmt->execute([
        'artist_name' => $artist_name,
        'id' => $artist_id
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Artist already exists.";
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("UPDATE artists SET artist_name = :artist_name, notes = :notes, enabled = :enabled WHERE id = :id");
            $stmt->execute([
                'artist_name' => $artist_name,
                'notes' => $notes,
                'enabled' => $enabled,
                'id' => $artist_id
            ]);
            $_SESSION['flash_success'] = "✅ Artist updated successfully.";
            header("Location: " . BASE_URL . "/employee/artists/show?id=" . $artist_id);
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = "Artist name must be unique.";
            } else {
                $errors[] = "An error occurred while saving.";
            }
        }
    }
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

                <h2 class="mt-4 text-light">Edit Artist</h2>

                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $e): ?>
                                <li><?= htmlspecialchars($e) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <form id="edit-artist-form" method="post" class="rounded needs-validation" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="row">

                        <div class="mb-3 col-12">
                            <label class="form-label">Artist Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="artist_name" value="<?= htmlspecialchars($artist_name ?? '') ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" rows="4" class="form-control"><?= htmlspecialchars($notes ?? '') ?></textarea>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label form-check form-switch" for="enabled">
                              <input type="checkbox" role="switch" class="form-check-input" name="enabled" id="enabled" value="1" <?= $enabled ? 'checked' : '' ?>>
                              Enabled
                            </label>
                            <em class="form-label text-light" for="enabled">Enabled artist can be added to tours</em>
                        </div>
                    </div>

                    <div class="mt-2w">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-save"></i> Update Artist
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>

<script>

// BOOTSTRAP JS VALIDATION
document.addEventListener('DOMContentLoaded', function () {
    const inputs = document.querySelectorAll('input, textarea, select');

    inputs.forEach(input => {
        if (input.type === 'checkbox' || input.type === 'radio') return;

        input.addEventListener('input', function () {
            const isEmpty = input.value.trim() === '';

            if (isEmpty) {
                input.classList.remove('is-valid', 'is-invalid');
                return;
            }

            if (input.checkValidity()) {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
            } else {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
            }
        });

        // On load
        const isEmpty = input.value.trim() === '';
        if (!isEmpty) {
            if (input.checkValidity()) {
                input.classList.add('is-valid');
            } else {
                input.classList.add('is-invalid');
            }
        }
    });
});
</script>
