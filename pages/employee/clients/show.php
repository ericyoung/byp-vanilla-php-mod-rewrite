<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_clients');

$page_title = 'View Client';

$client_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$client_id) {
    $_SESSION['flash_error'] = 'Missing or invalid client ID.';
    header("Location: " . BASE_URL . "/employee/clients/list");
    exit;
}

$conn = db_connect();
$errors = [];

// Fetch client details
$stmt = $conn->prepare("
    SELECT
        clients.*,
        companies.id   AS company_id,
        companies.company_name,
        users.full_name,
        users.email
    FROM clients
    LEFT JOIN companies ON companies.id = clients.company_id
    LEFT JOIN users     ON users.id     = clients.user_id
    WHERE clients.id = :id
");
$stmt->execute(['id' => $client_id]);
$client = $stmt->fetch();


// Do not continue if client is null
if (!$client) {
    $_SESSION['flash_error'] = 'Client not found.';
    header("Location: " . BASE_URL . "/employee/clients/list");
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
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_companies')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/companies/list" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Companies</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Clients Menu
            </button>

            <div class="mb-4">

                <?php if (!empty($_SESSION['flash_success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['flash_success'], ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>

                <?php if (!empty($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['flash_error'], ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>


                <div class="row">
                    <div class="col-12">
                        <div class="d-grid d-md-inline">
                            <a href="<?= BASE_URL ?>/employee/clients/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">View Client</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <div class="p-4">
                    <h3 class="mb-3"><?= htmlspecialchars($client['full_name'] ?? '') ?></h3><hr>
                    <p><strong>Company Name:</strong><br><?= htmlspecialchars($client['company_name'] ?? '') ?></p>
                    <p><strong>Notes:</strong><br><?= nl2br(htmlspecialchars($client['notes'] ?? '')) ?></p>
                    <p><strong>Status:</strong><br><?= ((int)($client['enabled'] ?? 0) === 1) ? 'Enabled' : 'Disabled' ?></p>


                    <div class="mt-4">
                        <?php if (current_user_can('edit_clients')): ?>
                            <a href="<?= BASE_URL ?>/employee/clients/edit?id=<?= (int)$client_id ?>" class="btn btn-primary me-2"><i class="fas fa-edit"></i> Edit</a>
                        <?php endif; ?>
                        <?php if (current_user_can('delete_clients') && (int)($client['enabled'] ?? 0) === 1): ?>
                            <a href="<?= BASE_URL ?>/employee/clients/delete?id=<?= (int)$client_id ?>" class="btn btn-danger me-2"><i class="fas fa-trash-alt"></i> Disable</a>
                        <?php endif; ?>

                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
