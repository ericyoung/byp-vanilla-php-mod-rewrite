<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('create_recipients');

$page_title = 'Add Recipient';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// Pre-fill vars
$recipient_name = '';
$company_id = '';
$address_line1 = '';
$address_line2 = '';
$city = '';
$state = '';
$postal_code = '';
$country = '';
$contact_name = '';
$phone = '';
$email = '';
$recipient_type = '';
$notes = '';
$enabled = 1;

// Fetch companies for dropdown
$stmt = $conn->query("SELECT id, company_name FROM companies WHERE enabled = 1 ORDER BY company_name ASC");
$companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

    $recipient_name = trim($_POST['recipient_name'] ?? '');
    $company_id = (int)($_POST['company_id'] ?? 0);
    $address_line1 = trim($_POST['address_line1'] ?? '');
    $address_line2 = trim($_POST['address_line2'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $state = trim($_POST['state'] ?? '');
    $postal_code = trim($_POST['postal_code'] ?? '');
    $country = trim($_POST['country'] ?? '');
    $contact_name = trim($_POST['contact_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $recipient_type = trim($_POST['recipient_type'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $enabled = !empty($_POST['enabled']) ? 1 : 0;

    if ($recipient_name === '') $errors[] = "Recipient Name is required.";
    if ($company_id <= 0) $errors[] = "Company is required.";
    if ($recipient_type === '') $errors[] = "Recipient Type is required.";

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("
                INSERT INTO recipients (
                    company_id, recipient_name, address_line1, address_line2, city, state, postal_code, country,
                    contact_name, phone, email, recipient_type, notes, enabled
                )
                VALUES (
                    :company_id, :recipient_name, :address_line1, :address_line2, :city, :state, :postal_code, :country,
                    :contact_name, :phone, :email, :recipient_type, :notes, :enabled
                )
            ");
            $stmt->execute([
                'company_id'     => $company_id,
                'recipient_name' => $recipient_name,
                'address_line1'  => $address_line1 ?: null,
                'address_line2'  => $address_line2 ?: null,
                'city'           => $city ?: null,
                'state'          => $state ?: null,
                'postal_code'    => $postal_code ?: null,
                'country'        => $country ?: null,
                'contact_name'   => $contact_name ?: null,
                'phone'          => $phone ?: null,
                'email'          => $email ?: null,
                'recipient_type' => $recipient_type,
                'notes'          => $notes ?: null,
                'enabled'        => $enabled
            ]);

            $_SESSION['flash_success'] = "✅ Recipient added successfully.";
            header("Location: " . BASE_URL . "/employee/recipients/show?id=" . $conn->lastInsertId());
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = "A recipient with this name already exists for this company.";
            } else {
                throw $e;
            }
        }
    }
}

require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_recipients')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/recipients/list" class="nav-link text-white"><i class="fas fa-envelope fa-fw"></i> Recipients</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
        <div class="col p-4">
            <a href="<?= BASE_URL ?>/employee/recipients/list" class="btn btn-primary mb-4">
                <i class="fas fa-arrow-left"></i> Back to List
            </a>
            <h2 class="text-light">Add Recipient</h2>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $e): ?>
                            <li><?= htmlspecialchars($e) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card bg-dark border-light text-white mt-3 p-4">
                <form method="post" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Recipient Name/Station Call Letters <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="recipient_name" maxlength="255"
                                   value="<?= htmlspecialchars($recipient_name) ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-md-6">
                            <label class="form-label">Company <span class="text-danger">*</span></label>
                            <select name="company_id" class="form-control" required>
                                <option value="">-- Select Company --</option>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $company_id == $c['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c['company_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Contact Name</label>
                            <input type="text" class="form-control" name="contact_name" maxlength="100"
                                   value="<?= htmlspecialchars($contact_name) ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone" id="phone" maxlength="50"
                                   value="<?= htmlspecialchars($phone) ?>" style="max-width:50%" autocomplete="off">
                        </div>
                    </div>

                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" maxlength="100"
                                   value="<?= htmlspecialchars($email) ?>" autocomplete="off">
                        </div>

                        <div class="mb-3 col-md-6">
                            <label class="form-label">Recipient Type <span class="text-danger">*</span></label>
                            <select name="recipient_type" class="form-control" required style="max-width:50%">
                                <option value="">-- Select Type --</option>
                                <option value="individual" <?= $recipient_type == 'individual' ? 'selected' : '' ?>>Individual</option>
                                <option value="station" <?= $recipient_type == 'station' ? 'selected' : '' ?>>Station</option>
                                <option value="other" <?= $recipient_type == 'other' ? 'selected' : '' ?>>Other</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <!-- Address Lines + Country -->
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Address Line 1</label>
                            <input type="text" class="form-control mb-2" name="address_line1" maxlength="255"
                                   value="<?= htmlspecialchars($address_line1) ?>" autocomplete="off">
                            <label class="form-label">Address Line 2</label>
                            <input type="text" class="form-control mb-2" name="address_line2" maxlength="255"
                                   value="<?= htmlspecialchars($address_line2) ?>" autocomplete="off">
                            <label class="form-label">Country</label>
                            <input type="text" class="form-control" name="country" maxlength="100"
                                   value="<?= htmlspecialchars($country) ?>" autocomplete="off">
                        </div>

                        <!-- City/State/Postal -->
                        <div class="mb-3 col-md-6">
                            <label class="form-label">City</label>
                            <input type="text" class="form-control mb-2" name="city" maxlength="100"
                                   value="<?= htmlspecialchars($city) ?>" autocomplete="off">


                            <label class="form-label">State / Province</label>
                            <select name="state" class="form-control mb-2" style="max-width:50%">
                                <option value=""></option>
                                <optgroup label="United States">
                                   <?php foreach (get_us_states() as $abbr => $name): ?>
                                       <option value="<?= htmlspecialchars($abbr) ?>" <?= $state === $abbr ? 'selected' : '' ?>>
                                           <?= htmlspecialchars($name) ?>
                                       </option>
                                   <?php endforeach; ?>
                                </optgroup>
                                <optgroup label="Canada">
                                   <?php foreach (get_canadian_provinces() as $abbr => $name): ?>
                                       <option value="<?= htmlspecialchars($abbr) ?>" <?= $state === $abbr ? 'selected' : '' ?>>
                                           <?= htmlspecialchars($name) ?>
                                       </option>
                                   <?php endforeach; ?>
                                </optgroup>
                            </select>



                            <label class="form-label">Postal Code</label>
                            <input type="text" class="form-control" name="postal_code" maxlength="20"
                                   value="<?= htmlspecialchars($postal_code) ?>" style="max-width:50%" autocomplete="off">
                        </div>
                    </div>



                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="3"><?= htmlspecialchars($notes) ?></textarea>
                    </div>

                    <div class="mb-3 form-check form-switch">
                        <input type="checkbox" class="form-check-input" name="enabled" id="enabled" value="1"
                               <?= $enabled ? 'checked' : '' ?>>
                        <label class="form-check-label" for="enabled">Enabled</label>
                    </div>

                    <div class="mt-2">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-plus"></i> Add Recipient
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('phone').addEventListener('input', function (e) {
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

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
