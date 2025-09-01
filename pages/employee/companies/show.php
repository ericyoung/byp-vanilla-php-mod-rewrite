<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_companies');

$page_title = 'View Company';

$company_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$company_id) {
    $_SESSION['flash_error'] = 'Missing or invalid company ID.';
    header("Location: " . BASE_URL . "/employee/companies/list");
    exit;
}

$conn = db_connect();

// Fetch company details
$stmt = $conn->prepare("SELECT * FROM companies WHERE id = :id");
$stmt->execute(['id' => $company_id]);
$company = $stmt->fetch();

// Do not continue if company is null
if (!$company) {
    $_SESSION['flash_error'] = 'Company not found.';
    header("Location: " . BASE_URL . "/employee/companies/list");
    exit;
}

// Set variables for form pre-fill
$company_name = $company['company_name'];
$company_number = $company['company_number'];
$address_line1 = $company['address_line1'];
$address_line2 = $company['address_line2'];
$city = $company['city'];
$state = $company['state'];
$postal_code = $company['postal_code'];
$country = $company['country'];
$contact_name = $company['contact_name'];
$contact_phone = $company['contact_phone'];
$contact_email = $company['contact_email'];
$notes = $company['notes'];
$enabled = $company['enabled'];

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
                <i class="fas fa-bars"></i> Companies Menu
            </button>

            <div class="mb-4">

                <?php if (!empty($_SESSION['flash_success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= $_SESSION['flash_success'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>

                <?php if (!empty($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= $_SESSION['flash_error'] ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="d-grid d-md-inline">
                            <a href="<?= BASE_URL ?>/employee/companies/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">View Company</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <div class="p-4">
                    <h3 class="mb-3"><?= htmlspecialchars($company['company_name'] ?? '') ?></h3><hr>
                    <p><strong>Company Number:</strong> <?= htmlspecialchars($company['company_number'] ?? '') ?: '' ?></p>
                    <p><strong>Address 1:</strong> <?= htmlspecialchars($company['address_line1'] ?? '') ?: '' ?></p>
                    <?php if (!empty($company['address_line2'])): ?>
                        <p><strong>Address 2:</strong> <?= htmlspecialchars($company['address_line2']) ?></p>
                    <?php endif; ?>
                    <p><strong>City:</strong> <?= htmlspecialchars($company['city'] ?? '') ?: '' ?></p>
                    <p><strong>State:</strong> <?= htmlspecialchars($company['state'] ?? '') ?: '' ?></p>
                    <p><strong>Zip/Postal Code:</strong> <?= htmlspecialchars($company['postal_code'] ?? '') ?: '' ?></p>
                    <p><strong>Country:</strong> <?= htmlspecialchars($company['country'] ?? '') ?: 'n/a' ?></p>
                    <p><strong>Contact Person:</strong> <?= htmlspecialchars($company['contact_name'] ?? '') ?: '' ?></p>
                    <p><strong>Phone:</strong> <?= htmlspecialchars($company['contact_phone'] ?? '') ?: '' ?></p>
                    <p><strong>Email:</strong> <?= htmlspecialchars($company['contact_email'] ?? '') ?: '' ?></p>
                    <p><strong>Notes:</strong><br><?= nl2br(htmlspecialchars($company['notes'] ?? '')) ?: '' ?></p>
                    <p><strong>Enabled:</strong><br><?= (int)$company['enabled'] == 1 ? 'Yes' : 'No' ?></p>

                    <div class="mt-4">
                        <?php if (current_user_can('edit_companies')): ?>
                            <a href="<?= BASE_URL ?>/employee/companies/edit?id=<?= $company_id ?>" class="btn btn-primary me-2">Edit</a>
                        <?php endif; ?>
                        <?php if (current_user_can('delete_companies') && $company['enabled'] == 1): ?>
                            <a href="<?= BASE_URL ?>/employee/companies/delete?id=<?= $company_id ?>" class="btn btn-danger me-2">Delete</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
