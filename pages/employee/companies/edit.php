<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('edit_companies');

$page_title = 'Edit Company';

$company_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$company_id) {
    $_SESSION['flash_error'] = 'Missing or invalid company ID.';
    header("Location: " . BASE_URL . "/employee/companies/list");
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];
// $state = $_POST['state'] ?? '';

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

// Fetch highest company number
$stmt = $conn->query("SELECT company_number FROM companies WHERE company_number IS NOT NULL AND company_number != '' ORDER BY company_number DESC LIMIT 1");
$highest_company_number = $stmt->fetchColumn();

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $company_name = trim($_POST['company_name'] ?? '');
    $company_number = trim($_POST['company_number'] ?? '');
    $address_line1 = trim($_POST['address_line1'] ?? '');
    $address_line2 = trim($_POST['address_line2'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $postal_code = trim($_POST['postal_code'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $contact_name = trim($_POST['contact_name'] ?? '');
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $contact_email = trim($_POST['contact_email'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $enabled = isset($_POST['enabled']) ? 1 : 0;
    $csrf = $_POST['csrf_token'] ?? '';

    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";
    if (!$company_name) $errors[] = "Company name is required.";
    if (!$company_number) $errors[] = "Company number is required.";
    if (!$contact_phone) $errors[] = "Contact phone is required.";

    // Uniqueness check for company_name
    $stmt = $conn->prepare("SELECT COUNT(*) FROM companies WHERE company_name = :company_name AND id != :id");
    $stmt->execute([
        'company_name' => $company_name,
        'id' => $company_id
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Company name already exists.";
    }

    // Uniqueness check for company_number
    $stmt = $conn->prepare("SELECT COUNT(*) FROM companies WHERE company_number = :company_number AND id != :id");
    $stmt->execute([
        'company_number' => $company_number,
        'id' => $company_id
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Company number already exists.";
    }

    if (!preg_match('/^\(\d{3}\) \d{3}-\d{4}$/', $contact_phone)) {
        $errors[] = "Contact phone must be in format (123) 456-7890.";
    }

    if ($contact_email && !filter_var($contact_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Contact email is not valid.";
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("UPDATE companies SET company_name = :company_name, company_number = :company_number, address_line1 = :address_line1, address_line2 = :address_line2, city = :city, state = :state, postal_code = :postal_code, country = :country, contact_name = :contact_name, contact_phone = :contact_phone, contact_email = :contact_email, notes = :notes, enabled = :enabled WHERE id = :id");
            $stmt->execute([
                'company_name' => $company_name,
                'company_number' => $company_number,
                'address_line1' => $address_line1,
                'address_line2' => $address_line2,
                'city' => $city,
                'state' => $state,
                'postal_code' => $postal_code,
                'country' => $country,
                'contact_name' => $contact_name,
                'contact_phone' => $contact_phone,
                'contact_email' => $contact_email,
                'notes' => $notes,
                'enabled' => $enabled,
                'id' => $company_id
            ]);
            $_SESSION['flash_success'] = "✅ Company updated successfully.";
            header("Location: " . BASE_URL . "/employee/companies/show?id=" . $company_id);
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = "Company name or number must be unique.";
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

                <h2 class="mt-4 text-light">Edit Company</h2>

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
                <form id="edit-company-form" method="post" class="rounded needs-validation" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="row">

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Company Name <span class="text-danger">*</span></label>
                            <input type="text" name="company_name" class="form-control" value="<?= htmlspecialchars($company_name ?? '') ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Company Number <span class="text-danger">*</span></label>
                            <input type="text" name="company_number" class="form-control" value="<?= htmlspecialchars($company_number ?? '') ?>" autocomplete="off">
                            <?php if ($highest_company_number): ?>
                                <em class="text-light">Highest used company number: <strong><?= htmlspecialchars($highest_company_number ?? '') ?></strong></em>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label">Address 1</label>
                            <input type="text" name="address_line1" class="form-control" value="<?= htmlspecialchars($address_line1 ?? '') ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label">Address 2</label>
                            <input type="text" name="address_line2" class="form-control" value="<?= htmlspecialchars($address_line2 ?? '') ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">City</label>
                            <input type="text" name="city" class="form-control" value="<?= htmlspecialchars($city ?? '') ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">State/Province</label>
                            <select name="state" class="form-control">
                                <option value="">-- Select State/Province --</option>
                                <?php foreach (get_us_states_and_canadian_provinces() as $abbr => $name): ?>
                                    <option value="<?= htmlspecialchars($abbr) ?>" <?= $state === $abbr ? 'selected' : '' ?>><?= htmlspecialchars($name ?? '') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Zip/Postal Code</label>
                            <input type="text" name="postal_code" class="form-control" value="<?= htmlspecialchars($postal_code ?? '') ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Country</label>
                            <input type="text" name="country" class="form-control" value="<?= htmlspecialchars($country ?? '') ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Contact Name</label>
                            <input type="text" name="contact_name" class="form-control" value="<?= htmlspecialchars($contact_name ?? '') ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Contact Phone <span class="text-danger">*</span></label>
                            <input type="text" name="contact_phone" id="contact_phone" class="form-control" value="<?= htmlspecialchars($contact_phone ?? '') ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-12 col-md-6">
                            <label class="form-label">Contact Email</label>
                            <input type="email" name="contact_email" class="form-control" value="<?= htmlspecialchars($contact_email ?? '') ?>" autocomplete="off">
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
                            <em class="form-label text-light" for="enabled">Enabled companies can place new orders</em>
                        </div>
                    </div>

                    <div class="mt-2w">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-save"></i> Update Company
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>

<script>
document.getElementById('contact_phone').addEventListener('input', function (e) {
    let x = e.target.value.replace(/\D/g, '').slice(0,10);
    let formatted = x;

    if (x.length >= 7) {
        formatted = `(${x.slice(0,3)}) ${x.slice(3,6)}-${x.slice(6,10)}`;
    } else if (x.length >= 4) {
        formatted = `(${x.slice(0,3)}) ${x.slice(3)}`;
    } else if (x.length >= 1) {
        formatted = `(${x}`;
    }

    e.target.value = formatted;
});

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
