<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('edit_clients');

$page_title = 'Edit Client';
$client_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$client_id) {
    $_SESSION['flash_error'] = 'Missing or invalid client ID.';
    header("Location: " . BASE_URL . "/employee/clients/list");
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// Fetch client details
$stmt = $conn->prepare("SELECT clients.*, companies.company_name, companies.id as company_id, users.full_name, users.email FROM clients
    INNER JOIN users on users.id = clients.user_id
    INNER JOIN companies on companies.id = clients.company_id
    WHERE clients.id = :id");
$stmt->execute(['id' => $client_id]);
$client = $stmt->fetch();

// Fetch all companies
$stmt = $conn->prepare("SELECT * FROM companies WHERE enabled=1");
$stmt->execute();
$companies = $stmt->fetchAll();

// Do not continue if client is null
if (!$client) {
    $_SESSION['flash_error'] = 'Client not found.';
    header("Location: " . BASE_URL . "/employee/clients/list");
    exit;
}

// Do not continue if no companies
if (!$companies) {
    $_SESSION['flash_error'] = 'No companies found.';
    header("Location: " . BASE_URL . "/employee/clients/list");
    exit;
}

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

    // validate context
    $posted_id  = filter_input(INPUT_POST, 'client_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($posted_id !== $client_id) {
        $errors[] = "Invalid request context.";
    }



    $company_id = trim($_POST['company_id'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $enabled = isset($_POST['enabled']) ? 1 : 0;

    // company_id must be a valid int and one of the enabled companies
    $company_id_int = filter_var($company_id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $allowed_ids    = array_map('intval', array_column($companies, 'id'));
    if (!$company_id_int || !in_array($company_id_int, $allowed_ids, true)) {
        $errors[] = "Invalid company selected.";
    }

    if (strlen($notes) > 1000) {
        $errors[] = "Notes must be 1000 characters or less.";
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("
                UPDATE clients
                   SET notes = :notes,
                       company_id = :company_id,
                       enabled = :enabled
                 WHERE id = :id
            ");
            $stmt->bindValue('notes',      $notes,           PDO::PARAM_STR);
            $stmt->bindValue('company_id', $company_id_int,  PDO::PARAM_INT);
            $stmt->bindValue('enabled',    (int)$enabled,    PDO::PARAM_INT);
            $stmt->bindValue('id',         $client_id,       PDO::PARAM_INT);
            $stmt->execute();

            $_SESSION['flash_success'] = "✅ Client updated successfully.";
            header("Location: " . BASE_URL . "/employee/clients/show?id=" . urlencode((string)$client_id));
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                // Likely a uniqueness/constraint issue (e.g., conflicting assignment)
                $errors[] = 'Update failed due to a duplicate or constraint conflict.';
            } else {
                $errors[] = 'Failed to update client. Please try again.';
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

                <h2 class="mt-4 text-light">Edit Client</h2>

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
                <form method="post" class="p-4 rounded">
                    <input type="hidden" required name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" required name="client_id" id="client_id" value="<?= (int)$client_id ?>">

                    <div class="mb-3">
                        <h3><?= htmlspecialchars($client['full_name'] ?? '') ?></h3>
                        <em><?= htmlspecialchars($client['email'] ?? '') ?></em>
                    </div><hr>

                    <div class="mb-3">
                        <label class="form-label">Assigned to Company</label>
                        <?php
                        $selected_company_id = ($_SERVER['REQUEST_METHOD'] === 'POST')
                            ? (int)($_POST['company_id'] ?? 0)
                            : (int)($client['company_id'] ?? 0);
                        ?>
                        <select name="company_id" class="form-control" style="max-width: 400px;">
                            <option value="">-- Select Company --</option>
                            <?php foreach ($companies as $company): ?>
                                <?php $cid = (int)$company['id']; ?>
                                <option value="<?= $cid ?>" <?= ($selected_company_id === $cid) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($company['company_name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>


                    <div class="mb-3">
                        <label class="form-label">Additional notes</label>
                        <textarea rows="5" name="notes" class="form-control" autocomplete="off"><?= htmlspecialchars($_POST['notes'] ?? $client['notes'] ?? '') ?></textarea>
                    </div>

                    <div class="mb-3 pb-2">
                        <label class="form-label form-check form-switch" for="enabled">
                            <?php
                            $checked = ($_SERVER['REQUEST_METHOD'] === 'POST')
                                ? isset($_POST['enabled'])
                                : ((int)($client['enabled'] ?? 0) === 1);
                            ?>
                            <input type="checkbox" role="switch" class="form-check-input" name="enabled" id="enabled" value="1" <?= $checked ? 'checked' : '' ?>>
                            Enabled
                        </label>
                        <em class="form-label text-light" for="enabled">Enabled clients can place new orders</em>
                    </div>


                    <button type="submit" class="btn btn-primary">Update Client</button>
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
