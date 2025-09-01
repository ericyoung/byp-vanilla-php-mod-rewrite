<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_recipients');

$page_title = 'View Recipient';
$conn = db_connect();

$recipient_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$recipient_id) {
    $_SESSION['flash_error'] = 'Missing or invalid recipient ID.';
    header("Location: " . BASE_URL . "/employee/recipients/list");
    exit;
}

$stmt = $conn->prepare("
    SELECT r.*, c.company_name
    FROM recipients r
    JOIN companies c ON r.company_id = c.id
    WHERE r.id = :id
");
$stmt->execute(['id' => $recipient_id]);
$recipient = $stmt->fetch();

if (!$recipient) {
    $_SESSION['flash_error'] = 'Recipient not found.';
    header("Location: " . BASE_URL . "/employee/recipients/list");
    exit;
}

require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">
        <!-- Sidebar -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item">
                        <a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white">
                            <i class="fas fa-home fa-fw"></i> Dashboard
                        </a>
                    </li>
                    <?php if (current_user_can('view_recipients')): ?>
                        <li class="nav-item">
                            <a href="<?= BASE_URL ?>/employee/recipients/list" class="nav-link text-white">
                                <i class="fas fa-envelope fa-fw"></i> Recipients
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button"
                    data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Recipients Menu
            </button>

            <a href="<?= BASE_URL ?>/employee/recipients/list" class="btn btn-primary mb-4">
                <i class="fas fa-arrow-left"></i> Back to List
            </a>
            <h2 class="text-light">Recipient Details</h2>

            <div class="card bg-dark border-light text-white mt-3 p-4">
                <dl class="row mb-0">
                    <dt class="col-sm-3">Recipient Name / Station Call Letters</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['recipient_name']) ?></dd>

                    <dt class="col-sm-3">Company</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['company_name']) ?></dd>

                    <dt class="col-sm-3">Email</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['email'] ?: '-') ?></dd>

                    <dt class="col-sm-3">Recipient Type</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars(ucfirst($recipient['recipient_type'])) ?></dd>

                    <dt class="col-sm-3">Contact Name</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['contact_name'] ?: '-') ?></dd>

                    <dt class="col-sm-3">Phone</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['phone'] ?: '-') ?></dd>

                    <dt class="col-sm-3">Address</dt>
                    <dd class="col-sm-9 text-muted">
                        <?= htmlspecialchars($recipient['address_line1'] ?: '') ?><br>
                        <?= htmlspecialchars($recipient['address_line2'] ?: '') ?>
                    </dd>

                    <dt class="col-sm-3">Country</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['country'] ?: '-') ?></dd>

                    <dt class="col-sm-3">City</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['city'] ?: '-') ?></dd>

                    <dt class="col-sm-3">State / Province</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['state'] ?: '-') ?></dd>

                    <dt class="col-sm-3">Postal Code</dt>
                    <dd class="col-sm-9 text-muted"><?= htmlspecialchars($recipient['postal_code'] ?: '-') ?></dd>

                    <dt class="col-sm-3">Notes</dt>
                    <dd class="col-sm-9 text-muted"><?= nl2br(htmlspecialchars($recipient['notes'] ?: '-')) ?></dd>

                    <dt class="col-sm-3">Enabled</dt>
                    <dd class="col-sm-9">
                        <?php if ($recipient['enabled']): ?>
                            <span class="badge bg-success">Yes</span>
                        <?php else: ?>
                            <span class="badge bg-danger">No</span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>

            <div class="mt-3">
                <?php if (current_user_can('edit_recipients')): ?>
                    <a href="<?= BASE_URL ?>/employee/recipients/edit?id=<?= $recipient['id'] ?>" class="btn btn-primary">
                        <i class="fas fa-edit"></i> Edit
                    </a>
                <?php endif; ?>
                <?php if (current_user_can('delete_recipients') && $recipient['enabled']): ?>
                    <a href="<?= BASE_URL ?>/employee/recipients/delete?id=<?= $recipient['id'] ?>" class="btn btn-danger">
                        <i class="fas fa-trash-alt"></i> Disable
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
