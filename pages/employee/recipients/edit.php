<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('edit_recipients');

$page_title = 'Edit Recipient';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

$recipient_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$recipient_id) {
    $_SESSION['flash_error'] = 'Missing or invalid recipient ID.';
    header("Location: " . BASE_URL . "/employee/recipients/list");
    exit;
}

$stmt = $conn->prepare("SELECT * FROM recipients WHERE id = :id");
$stmt->execute(['id' => $recipient_id]);
$recipient = $stmt->fetch();
if (!$recipient) {
    $_SESSION['flash_error'] = 'Recipient not found.';
    header("Location: " . BASE_URL . "/employee/recipients/list");
    exit;
}

$stmt = $conn->query("SELECT id, company_name FROM companies WHERE enabled = 1 ORDER BY company_name ASC");
$companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

$recipient_name = $recipient['recipient_name'];
$company_id     = $recipient['company_id'];
$email          = $recipient['email'];
$recipient_type = $recipient['recipient_type'];
$address_line1  = $recipient['address_line1'];
$address_line2  = $recipient['address_line2'];
$country        = $recipient['country'];
$city           = $recipient['city'];
$state          = $recipient['state'];
$postal_code    = $recipient['postal_code'];
$contact_name   = $recipient['contact_name'];
$phone          = $recipient['phone'];
$notes          = $recipient['notes'];
$enabled        = $recipient['enabled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

    $recipient_name = trim($_POST['recipient_name'] ?? '');
    $company_id     = (int)($_POST['company_id'] ?? 0);
    $email          = trim($_POST['email'] ?? '');
    $recipient_type = trim($_POST['recipient_type'] ?? '');
    $address_line1  = trim($_POST['address_line1'] ?? '');
    $address_line2  = trim($_POST['address_line2'] ?? '');
    $country        = trim($_POST['country'] ?? '');
    $city           = trim($_POST['city'] ?? '');
    $state          = trim($_POST['state'] ?? '');
    $postal_code    = trim($_POST['postal_code'] ?? '');
    $contact_name   = trim($_POST['contact_name'] ?? '');
    $phone          = trim($_POST['phone'] ?? '');
    $notes          = trim($_POST['notes'] ?? '');
    $enabled        = !empty($_POST['enabled']) ? 1 : 0;

    if ($recipient_name === '') $errors[] = "Recipient Name is required.";
    if ($company_id <= 0)       $errors[] = "Company is required.";
    if ($recipient_type === '') $errors[] = "Recipient Type is required.";

    $stmt = $conn->prepare("
        SELECT COUNT(*) FROM recipients
        WHERE company_id = :company_id
          AND recipient_name = :recipient_name
          AND id != :id
    ");
    $stmt->execute([
        'company_id'     => $company_id,
        'recipient_name' => $recipient_name,
        'id'             => $recipient_id
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "A recipient with this name already exists for the selected company.";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("
            UPDATE recipients
            SET recipient_name = :recipient_name,
                company_id     = :company_id,
                email          = :email,
                recipient_type = :recipient_type,
                address_line1  = :address_line1,
                address_line2  = :address_line2,
                country        = :country,
                city           = :city,
                state          = :state,
                postal_code    = :postal_code,
                contact_name   = :contact_name,
                phone          = :phone,
                notes          = :notes,
                enabled        = :enabled
            WHERE id = :id
        ");
        $stmt->execute([
            'recipient_name' => $recipient_name,
            'company_id'     => $company_id,
            'email'          => $email ?: null,
            'recipient_type' => $recipient_type,
            'address_line1'  => $address_line1 ?: null,
            'address_line2'  => $address_line2 ?: null,
            'country'        => $country ?: null,
            'city'           => $city ?: null,
            'state'          => $state ?: null,
            'postal_code'    => $postal_code ?: null,
            'contact_name'   => $contact_name ?: null,
            'phone'          => $phone ?: null,
            'notes'          => $notes ?: null,
            'enabled'        => $enabled,
            'id'             => $recipient_id
        ]);

        $_SESSION['flash_success'] = "✅ Recipient updated successfully.";
        header("Location: " . BASE_URL . "/employee/recipients/show?id=" . $recipient_id);
        exit;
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
            <h2 class="text-light">Edit Recipient</h2>

            <?php if ($errors): ?>
                <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>

            <div class="card bg-dark border-light text-white mt-3 p-4">
                <form method="post" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Recipient Name/Station Call Letters <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="recipient_name" maxlength="255" value="<?= htmlspecialchars($recipient_name) ?>" required>
                        </div>
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Company <span class="text-danger">*</span></label>
                            <select name="company_id" class="form-control" required>
                                <option value="">-- Select Company --</option>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $company_id == $c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['company_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Contact Name</label>
                            <input type="text" class="form-control" name="contact_name" maxlength="100" value="<?= htmlspecialchars($contact_name) ?>">
                        </div>
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" class="form-control" name="phone" id="phone" maxlength="50" value="<?= htmlspecialchars($phone) ?>" style="max-width:50%">
                        </div>
                    </div>

                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" maxlength="100" value="<?= htmlspecialchars($email) ?>">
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
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Address Line 1</label>
                            <input type="text" class="form-control mb-2" name="address_line1" maxlength="255" value="<?= htmlspecialchars($address_line1) ?>">
                            <label class="form-label">Address Line 2</label>
                            <input type="text" class="form-control mb-2" name="address_line2" maxlength="255" value="<?= htmlspecialchars($address_line2) ?>">
                            <label class="form-label">Country</label>
                            <input type="text" class="form-control" name="country" maxlength="100" value="<?= htmlspecialchars($country) ?>">
                        </div>
                        <div class="mb-3 col-md-6">
                            <label class="form-label">City</label>
                            <input type="text" class="form-control mb-2" name="city" maxlength="100" value="<?= htmlspecialchars($city) ?>">
                            <label class="form-label">State / Province</label>
                            <select name="state" class="form-control mb-2" style="max-width:50%">
                                <option value=""></option>
                                <optgroup label="United States">
                                   <?php foreach (get_us_states() as $abbr => $name): ?>
                                       <option value="<?= htmlspecialchars($abbr) ?>" <?= $state === $abbr ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                                   <?php endforeach; ?>
                                </optgroup>
                                <optgroup label="Canada">
                                   <?php foreach (get_canadian_provinces() as $abbr => $name): ?>
                                       <option value="<?= htmlspecialchars($abbr) ?>" <?= $state === $abbr ? 'selected' : '' ?>><?= htmlspecialchars($name) ?></option>
                                   <?php endforeach; ?>
                                </optgroup>
                            </select>
                            <label class="form-label">Postal Code</label>
                            <input type="text" class="form-control" name="postal_code" maxlength="20" value="<?= htmlspecialchars($postal_code) ?>" style="max-width:50%">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="3"><?= htmlspecialchars($notes) ?></textarea>
                    </div>

                    <div class="mb-3 form-check form-switch">
                        <input type="checkbox" class="form-check-input" name="enabled" id="enabled" value="1" <?= $enabled ? 'checked' : '' ?>>
                        <label class="form-check-label" for="enabled">Enabled</label>
                    </div>

                    <div class="mt-2">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-save"></i> Update Recipient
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
