<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage Recipients';

$type = $_GET['type'] ?? null;
$recipient_id = isset($_GET['recipient_id']) ? (int)$_GET['recipient_id'] : null;

$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-4" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
            <?php if (current_user_can('view_users')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/recipients" class="nav-link text-white"><i class="fas fa-users fa-fw"></i> Recipients</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">

        <!-- Add New Recipient Button -->
        <?php if (is_null($type) && is_null($recipient_id) && current_user_can('create_recipients')): ?>
            <div>
                <a href="?type=add" class="btn btn-primary mt-3"><i class="fas fa-plus"></i> Add New Recipient</a>
            </div><hr>
        <?php endif; ?>

        <?php if (isset($_SESSION['flash_success'])): ?>
            <div class="alert alert-success">
                <?= $_SESSION['flash_success'] ?>
            </div>
            <?php unset($_SESSION['flash_success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['flash_error'])): ?>
            <div class="alert alert-danger">
                <?= $_SESSION['flash_error'] ?>
            </div>
            <?php unset($_SESSION['flash_error']); ?>
        <?php endif; ?>

        <!-- ADD USER -->
        <?php if ($type === 'add'): ?>
            <?php if (!current_user_can('create_recipients')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/recipients" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Add New Recipient</h2>

            <?php
            $errors = [];
            $success = '';

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $recipient_name = trim($_POST['recipient_name'] ?? '');
                $company_id = (int)($_POST['company_id'] ?? 0);
                $address_line1 = trim($_POST['address_line1'] ?? '');
                $address_line2 = trim($_POST['address_line2'] ?? '');
                $city = trim($_POST['city'] ?? '');
                $state = trim($_POST['state'] ?? '');
                $postal_code = trim($_POST['postal_code'] ?? '');
                $country = trim($_POST['country'] ?? '');
                $contact_name = trim($_POST['contact_name'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $phone = trim($_POST['phone'] ?? '');
                $recipient_type = trim($_POST['recipient_type'] ?? '');
                $notes = trim($_POST['notes'] ?? '');
                $csrf = $_POST['csrf_token'] ?? '';

                if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

                if (!$recipient_name) $errors[] = "Recipient name is required.";
                if (!$company_id) $errors[] = "Company is required.";
                if (!$recipient_type) $errors[] = "Recipient type is required.";

                // Uniqueness check
                $stmt = $conn->prepare("SELECT COUNT(*) FROM recipients WHERE recipient_name = :recipient_name AND company_id = :company_id");
                $stmt->execute([
                    'recipient_name' => $recipient_name,
                    'company_id' => $company_id
                ]);
                if ($stmt->fetchColumn() > 0) {
                    $errors[] = "Recipient already exists.";
                }

                if (empty($errors)) {

                    $stmt = $conn->prepare("INSERT INTO recipients (recipient_type, recipient_name, company_id, address_line1, address_line2, city, state, postal_code, country, contact_name, phone, email, notes) VALUES
                        (:recipient_type, :recipient_name, :company_id, :address_line1, :address_line2, :city, :state, :postal_code, :country, :contact_name, :phone, :email, :notes)");
                    $stmt->execute([
                        'recipient_name' => $recipient_name,
                        'recipient_type' => $recipient_type,
                        'company_id' => $company_id,
                        'address_line1' => $address_line1,
                        'address_line2' => $address_line2,
                        'city' => $city,
                        'state' => $state,
                        'postal_code' => $postal_code,
                        'country' => $country,
                        'contact_name' => $contact_name,
                        'phone' => $phone,
                        'email' => $email,
                        'notes' => $notes
                    ]);

                    $_SESSION['flash_success'] = "✅ Recipient added successfully.";
                    header("Location: {$base_url}/employee/recipients");
                    exit;
                }
            }

            // get companies list
            $stmt = $conn->prepare("SELECT * FROM companies WHERE enabled=1 ORDER BY company_name ASC");
            $stmt->execute();
            $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);
            ?>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">

                <form method="post" class="bg-dark p-4 rounded" style="max-width: 600px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="mb-3">
                        <label class="form-label">Recipient Type</label>
                        <?php $recipient_type = htmlspecialchars($_POST['recipient_type'] ?? ''); ?>
                        <select name="recipient_type" class="form-control">
                            <option value="">-- Select Recipient Type --</option>
                            <option value="individual" <?= $recipient_type === 'individual' ? 'selected' : '' ?>>Individual</option>
                            <option value="station" <?= $recipient_type === 'station' ? 'selected' : '' ?>>Station</option>
                            <option value="other" <?= $recipient_type === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Recipient Name</label>
                        <input type="text" name="recipient_name" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['recipient_name'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Company</label>
                        <select name="company_id" class="form-control" style="max-width: 400px;">
                            <option value="">-- Select Company --</option>
                            <?php foreach ($companies as $company): ?>
                                <option value="<?= htmlspecialchars($company['id']) ?>">
                                    <?= htmlspecialchars($company['company_name'] ?? '') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address Line 1</label>
                        <input type="text" name="address_line1" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['address_line1'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Address Line 2</label>
                        <input type="text" name="address_line2" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['address_line2'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">City</label>
                        <input type="text" name="city" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['city'] ?? '') ?>" style="width:250px">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">State/Province</label>
                        <select name="state" class="form-control" style="width:250px">
                            <option value="">-- Select State/Province --</option>
                            <?php foreach (get_us_states_and_canadian_provinces() as $abbr => $name): ?>
                                <option value="<?= htmlspecialchars($abbr) ?>"><?= htmlspecialchars($name ?? '') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Zip/Postal Code</label>
                        <input type="text" name="postal_code" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['postal_code'] ?? '') ?>" style="width:250px">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Country</label>
                        <input type="text" name="country" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['country'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" style="width:250px">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" style="width:250px">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Contact Name</label>
                        <input type="text" name="contact_name" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['contact_name'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="5" class="form-control" autocomplete="off"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">Add Recipient</button>
                </form>
            </div>

        <!-- EDIT USER -->
        <?php elseif ($recipient_id && $type === 'edit'): ?>
            <?php if (!current_user_can('edit_recipients')) require __DIR__ . '/../errors/no-access.php'; ?>
                <a href="<?= BASE_URL ?>/employee/recipients" class="btn btn-primary mt-3">
                    <i class="fas fa-arrow-left"></i> Back to List
                </a><hr>
                <h2 class="mt-3">Edit Recipient</h2>

                <?php
                $errors = [];
                $success = '';

                // Fetch user details
                $stmt = $conn->prepare("SELECT * FROM recipients WHERE id = :id");
                $stmt->execute(['id' => $recipient_id]);
                $recipient = $stmt->fetch();

                if (!$recipient) {
                    echo '<div class="alert alert-danger">Recipient not found.</div>';
                } else {
                    // Set variables for form pre-fill
                    $recipient_name = trim($recipient['recipient_name']);
                    $company_id = (int)($recipient['company_id'] ?? 0);
                    $address_line1 = trim($recipient['address_line1'] ?? '');
                    $address_line2 = trim($recipient['address_line2'] ?? '');
                    $city = trim($recipient['city'] ?? '');
                    $state = trim($recipient['state'] ?? '');
                    $postal_code = trim($recipient['postal_code'] ?? '');
                    $country = trim($recipient['country'] ?? '');
                    $contact_name = trim($recipient['contact_name'] ?? '');
                    $email = trim($recipient['email'] ?? '');
                    $phone = trim($recipient['phone'] ?? '');
                    $recipient_type = trim($recipient['recipient_type'] ?? '');
                    $notes = trim($recipient['notes'] ?? '');
                    $csrf = $_POST['csrf_token'] ?? '';

                    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                        $recipient_name = trim($_POST['recipient_name'] ?? '');
                        $company_id = (int)($_POST['company_id'] ?? 0);
                        $address_line1 = trim($_POST['address_line1'] ?? '');
                        $address_line2 = trim($_POST['address_line2'] ?? '');
                        $city = trim($_POST['city'] ?? '');
                        $state = trim($_POST['state'] ?? '');
                        $postal_code = trim($_POST['postal_code'] ?? '');
                        $country = trim($_POST['country'] ?? '');
                        $contact_name = trim($_POST['contact_name'] ?? '');
                        $email = trim($_POST['email'] ?? '');
                        $phone = trim($_POST['phone'] ?? '');
                        $recipient_type = trim($_POST['recipient_type'] ?? '');
                        $notes = trim($_POST['notes'] ?? '');
                        $csrf = $_POST['csrf_token'] ?? '';

                        if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

                        if (!$recipient_name) $errors[] = "Recipient name is required.";
                        if (!$company_id) $errors[] = "Company is required.";
                        if (!$recipient_type) $errors[] = "Recipient type is required.";

                        // Uniqueness check
                        $stmt = $conn->prepare("SELECT COUNT(*) FROM recipients WHERE recipient_name = :recipient_name AND company_id = :company_id AND id != :id");
                        $stmt->execute([
                            'recipient_name' => $recipient_name,
                            'company_id' => $company_id,
                            'id' => $recipient_id
                        ]);
                        if ($stmt->fetchColumn() > 0) {
                            $errors[] = "Recipient already exists.";
                        }

                        if (empty($errors)) {
                            $stmt = $conn->prepare("UPDATE recipients SET company_id = :company_id, recipient_type = :recipient_type, recipient_name = :recipient_name, address_line1 = :address_line1, address_line2 = :address_line2, city = :city, state = :state, postal_code = :postal_code, country = :country, contact_name = :contact_name, phone = :phone, email = :email, notes = :notes  WHERE id = :id");
                            $stmt->execute([
                                'recipient_name' => $recipient_name,
                                'recipient_type' => $recipient_type,
                                'company_id' => $company_id,
                                'address_line1' => $address_line1,
                                'address_line2' => $address_line2,
                                'city' => $city,
                                'state' => $state,
                                'postal_code' => $postal_code,
                                'country' => $country,
                                'contact_name' => $contact_name,
                                'phone' => $phone,
                                'email' => $email,
                                'notes' => $notes,
                                'id' => $recipient_id
                            ]);
                            $_SESSION['flash_success'] = "✅ Recipient updated successfully.";
                            header("Location: {$base_url}/employee/recipients");
                            exit;
                        }
                    }

                    // get companies list
                    $stmt = $conn->prepare("SELECT * FROM companies WHERE enabled=1 ORDER BY company_name ASC");
                    $stmt->execute();
                    $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    ?>

                    <?php if ($errors): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">
                        <form method="post" class="bg-dark p-4 rounded" style="max-width: 600px;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                            <div class="mb-3">
                                <label class="form-label">Recipient Type</label>
                                <?php $recipient_type = htmlspecialchars($recipient['recipient_type'] ?? ''); ?>
                                <select name="recipient_type" class="form-control">
                                    <option value="">-- Select Recipient Type --</option>
                                    <option value="individual" <?= $recipient_type === 'individual' ? 'selected' : '' ?>>Individual</option>
                                    <option value="station" <?= $recipient_type === 'station' ? 'selected' : '' ?>>Station</option>
                                    <option value="other" <?= $recipient_type === 'other' ? 'selected' : '' ?>>Other</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Recipient Name</label>
                                <input type="text" name="recipient_name" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['recipient_name'] ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Company</label>
                                <select name="company_id" class="form-control" style="max-width: 400px;">
                                    <option value="">-- Select Company --</option>
                                    <?php foreach ($companies as $company): ?>
                                        <option value="<?= htmlspecialchars($company['id']) ?>" <?= $company_id === (int)$company['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($company['company_name'] ?? '') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Address Line 1</label>
                                <input type="text" name="address_line1" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['address_line1'] ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Address Line 2</label>
                                <input type="text" name="address_line2" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['address_line2'] ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">City</label>
                                <input type="text" name="city" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['city'] ?? '') ?>" style="width:250px">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">State/Province</label>
                                <select name="state" class="form-control" style="width:250px">
                                    <option value="">-- Select State/Province --</option>
                                    <?php foreach (get_us_states_and_canadian_provinces() as $abbr => $name): ?>
                                        <option value="<?= htmlspecialchars($abbr) ?>" <?= $abbr === $recipient['state'] ? 'selected' : '' ?>><?= htmlspecialchars($name ?? '') ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Zip/Postal Code</label>
                                <input type="text" name="postal_code" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['postal_code'] ?? '') ?>" style="width:250px">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Country</label>
                                <input type="text" name="country" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['country'] ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Phone</label>
                                <input type="text" name="phone" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['phone'] ?? '') ?>" style="width:250px">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['email'] ?? '') ?>" style="width:250px">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Contact Name</label>
                                <input type="text" name="contact_name" class="form-control" autocomplete="off" value="<?= htmlspecialchars($recipient['contact_name'] ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" rows="5" class="form-control" autocomplete="off"><?= htmlspecialchars($recipient['notes'] ?? '') ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">Update Recipient</button>
                        </form>
                    </div>

                <?php } ?>





        <!-- DELETE USER -->
        <?php elseif ($recipient_id && $type === 'delete'): ?>
            <?php if (!current_user_can('delete_recipients')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/recipients" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Delete Recipient</h2>

            <?php
            $errors = [];

            // Fetch company (soft delete)
            $stmt = $conn->prepare("SELECT * FROM recipients WHERE id = :id AND enabled = 1");
            $stmt->execute(['id' => $recipient_id]);
            $recipient = $stmt->fetch();

            if (!$recipient): ?>
                <div class="alert alert-danger">❌ Recipient not found or already soft deleted.</div>
            <?php else: ?>
                <?php
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    $csrf = $_POST['csrf_token'] ?? '';
                    if (!validate_csrf_token($csrf)) {
                        $errors[] = "Invalid CSRF token.";
                    }

                    if (empty($errors)) {
                        $stmt = $conn->prepare("DELETE FROM recipients WHERE id = :id");
                        $stmt->execute(['id' => $recipient_id]);
                        $_SESSION['flash_success'] = "✅ Recipient deleted successfully.";
                        header("Location: {$base_url}/employee/recipients");
                        exit;
                    }
                }
                ?>

                <?php if ($errors): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">
                    <div class="p-4">
                        <h3 class="mb-3">Are you sure you want to delete this recipient:<br></br><?= htmlspecialchars($recipient['recipient_name'] ?? '') ?></h3><br>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <button type="submit" class="btn btn-danger me-2">Yes, Delete</button>
                            <a href="<?= $base_url ?>/employee/recipients" class="btn btn-light">Cancel</a>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

        <!-- VIEW USER -->
        <?php elseif ($recipient_id && is_null($type)): ?>
            <?php if (!current_user_can('view_recipients')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/recipients" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">View Recipient</h2>

            <?php
            $stmt = $conn->prepare("SELECT recipients.*, companies.company_name FROM recipients INNER JOIN companies ON companies.id=recipients.company_id WHERE recipients.id = :id");
            $stmt->execute(['id' => $recipient_id]);
            $recipient = $stmt->fetch();

            if (!$recipient): ?>
                <div class="alert alert-danger">❌ Recipient not found.</div>
            <?php else: ?>
                <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">
                    <div class="p-4">
                        <p><strong>Recipient Name:</strong> <?= htmlspecialchars(ucwords($recipient['recipient_name'] ?? '')) ?: '' ?></p>
                        <p><strong>Recipient Type:</strong> <?= htmlspecialchars(ucwords($recipient['recipient_type'] ?? '')) ?: '' ?></p>
                        <p><strong>Company:</strong> <?= htmlspecialchars(ucwords($recipient['company_name'] ?? '')) ?: '' ?></p>
                        <p><strong>Address 1:</strong> <?= htmlspecialchars($recipient['address_line1'] ?? '') ?: '' ?></p>
                        <p><strong>Address 2:</strong> <?= htmlspecialchars($recipient['address_line2'] ?? '') ?: '' ?></p>
                        <p><strong>City:</strong> <?= htmlspecialchars($recipient['city'] ?? '') ?: '' ?></p>
                        <p><strong>State:</strong> <?= htmlspecialchars($recipient['state'] ?? '') ?: '' ?></p>
                        <p><strong>Zip/Postal Code:</strong> <?= htmlspecialchars($recipient['postal_code'] ?? '') ?: '' ?></p>
                        <p><strong>Phone:</strong> <?= htmlspecialchars($recipient['phone'] ?? '') ?: '' ?></p>
                        <p><strong>Email:</strong> <?= htmlspecialchars($recipient['email'] ?? '') ?: '' ?></p>
                        <p><strong>Contact Name:</strong> <?= htmlspecialchars($recipient['contact_name'] ?? '') ?: '' ?></p>
                        <p><strong>Notes:</strong><br><?= htmlspecialchars($recipient['notes'] ?? '') ?: '' ?></p>

                        <div class="mt-4">
                            <?php if (current_user_can('edit_recipients')): ?>
                                <a href="?recipient_id=<?= $recipient['id'] ?>&type=edit" class="btn btn-primary me-2">Edit</a>
                            <?php endif; ?>
                            <?php if (current_user_can('delete_recipients')): ?>
                                <a href="?recipient_id=<?= $recipient['id'] ?>&type=delete" class="btn btn-danger">Delete</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        <!-- LIST RECIPIENTS -->
        <?php else: ?><!-- list view -->
            <?php if (!current_user_can('view_recipients')) require __DIR__ . '/../errors/no-access.php'; ?>
            <h2>Recipients List</h2>

            <?php
            $search = trim($_GET['search'] ?? '');
            $page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
            $limit = 10;
            $offset = ($page - 1) * $limit;

            $params = [];
            $search_sql = '';
            if ($search) {
                $search_sql = "WHERE recipient_name LIKE :search";
                $params['search'] = "%{$search}%";
            }

            $stmt = $conn->prepare("SELECT COUNT(*) FROM recipients INNER JOIN companies ON companies.id=recipients.company_id $search_sql");
            $stmt->execute($params);
            $total = $stmt->fetchColumn();

            $allowed_sorts = ['recipient_name', 'company_name', 'recipient_type'];
            $sort = $_GET['sort'] ?? 'recipient_name';
            $direction = strtoupper($_GET['direction'] ?? 'ASC');

            if (!in_array($sort, $allowed_sorts)) $sort = 'recipient_name';
            if (!in_array($direction, ['ASC', 'DESC'])) $direction = 'ASC';

            $order_sql = "ORDER BY {$sort} {$direction}";

            // Count
            $total = get_total_count($conn, 'recipients', $search_sql, $params);

            // Pagination Info
            $pagination = get_pagination_info($total, 10);
            $page = $pagination['page'];
            $total_pages = $pagination['total_pages'];
            $offset = $pagination['offset'];
            $limit = $pagination['limit'];

            $stmt = $conn->prepare("SELECT recipients.*, companies.id as company_id, companies.company_name FROM recipients INNER JOIN companies ON companies.id=recipients.company_id $search_sql {$order_sql} LIMIT :offset, :limit");
            if ($search) $stmt->bindValue(':search', "%{$search}%");
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $recipients = $stmt->fetchAll();

            ?>
            <div class="card bg-dark border-light text-white mt-3 mb-4 p-4">
                <form method="get" name="search-form" id="search-form" class="mb-3" style="max-width: 400px;">
                    <div class="input-group">
                        <input type="text" id="search" name="search" autocomplete="off" class="form-control" placeholder="Search users..." value="<?= htmlspecialchars($search ?? '') ?>">
                        <button class="btn btn-primary" type="submit">Search</button>
                        <button type="button" name="clear-form" class="btn btn-outline-light" id="clear-search">Clear</button>
                    </div>
                </form>

                <script>
                    document.getElementById('clear-search').addEventListener('click', function() {
                        document.getElementById('search').value = '';
                        document.getElementById('search-form').submit();
                    });
                </script>

                <?php if(empty($recipients)) { ?>
                    None
                <?php } else { ?>

                    <table class="table table-striped table-dark">
                        <thead>
                            <tr>
                                <th><?= sort_link('Recipient Name', 'recipient_name', $sort, $direction) ?></th>
                                <th><?= sort_link('Company Name', 'company_name', $sort, $direction) ?></th>
                                <th><?= sort_link('Recipient Type', 'recipient_type', $sort, $direction) ?></th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>

                        <?php foreach ($recipients as $recipient): ?>
                            <tr>
                                <td><?= htmlspecialchars($recipient['recipient_name'] ?? '') ?></td>
                                <td><?= htmlspecialchars($recipient['company_name'] ?? '') ?></td>
                                <td><?= htmlspecialchars(ucwords($recipient['recipient_type'] ?? '')) ?></td>
                                <td>
                                    <a href="?recipient_id=<?= $recipient['id'] ?>" class="btn btn-sm btn-info">View</a>
                                    <?php if (current_user_can('edit_recipients')): ?>
                                        <a href="?recipient_id=<?= $recipient['id'] ?>&type=edit" class="btn btn-sm btn-primary">Edit</a>
                                    <?php endif; ?>
                                    <?php if (current_user_can('delete_recipients') && $recipient['enabled'] == 1): ?>
                                        <a href="?recipient_id=<?= $recipient['id'] ?>&type=delete" class="btn btn-sm btn-danger">Delete</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ($total_pages > 1): ?>
                        <?php echo render_pagination($total_pages, $page, ['search' => $search, 'sort' => $sort]); ?>
                    <?php endif; ?>

                <?php } ?>
            </div>

        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
