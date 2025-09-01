<?php
// mobile-friendly

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('delete_clients');

$page_title = 'Disable Client';
$client_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$client_id) {
    $_SESSION['flash_error'] = 'Missing or invalid client ID.';
    header("Location: " . BASE_URL . "/employee/clients/list");
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// Fetch company details
$stmt = $conn->prepare("SELECT clients.*, users.full_name as full_name, companies.company_name as company_name
    FROM clients INNER JOIN users ON users.id=clients.user_id INNER JOIN companies ON companies.id=clients.company_id
    WHERE clients.id = :id");
$stmt->execute(['id' => $client_id]);
$client = $stmt->fetch();

// Do not continue if client is null
if (!$client) {
    $_SESSION['flash_error'] = 'Client not found.';
    header("Location: " . BASE_URL . "/employee/clients/list");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) {
        $errors[] = "Invalid CSRF token.";
    }

    $posted_id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($posted_id !== $client_id) {
        $errors[] = "Invalid request context.";
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("UPDATE clients SET enabled = 0 WHERE id = :id AND enabled = 1");
            $stmt->bindValue('id', $client_id, PDO::PARAM_INT);
            $stmt->execute();

            $_SESSION['flash_success'] = ($stmt->rowCount() === 0)
                ? "ℹ️ Client was already disabled."
                : "✅ Client disabled successfully.";

            header("Location: " . BASE_URL . "/employee/clients/list");
            exit;
        } catch (PDOException $e) {
            $errors[] = "Failed to disable client. Please try again.";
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
                    <?php if (current_user_can('view_clients')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/clients/list" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Clients</a></li>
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

                <h2 class="mt-4 text-light">Disable Client</h2>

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
                <h3 class="mb-3">Are you sure you want to disable <strong><?= htmlspecialchars($client['full_name'] ?? '') ?></strong>?</h3>

                <form id="delete-client-form" method="post">
                    <input type="hidden" name="csrf_token" required value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="id" value="<?= (int)$client_id ?>">
                    <button type="submit" class="btn btn-danger me-2" onclick="this.disabled=true;this.form.submit();">Yes, Disable</button>
                    <a href="<?= BASE_URL ?>/employee/clients/list" class="btn btn-light">Cancel</a>
                </form>
                <div class="p-2"></div>
                <small class="text-light">Disabling client means s/he cannot place new orders.</small>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
