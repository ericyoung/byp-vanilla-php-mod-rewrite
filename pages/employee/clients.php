<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage Clients';

$type = $_GET['type'] ?? null;
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;


$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
<div class="d-flex" style="min-height: 100vh;">

    <!-- Sidebar -->
    <nav class="flex-shrink-0 p-3 mt-4" style="width: 250px;">
        <ul class="nav nav-pills flex-column mb-auto">
            <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
            <?php if (current_user_can('view_clients')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/clients" class="nav-link text-white"><i class="fas fa-users fa-fw"></i> Clients</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">

            <!-- add client code here -->
        <?php if ($user_id && $type === 'edit'): ?>
            <?php if (!current_user_can('edit_users')) require __DIR__ . '/../errors/no-access.php'; ?>
                <a href="<?= BASE_URL ?>/employee/clients" class="btn btn-primary mt-3">
                    <i class="fas fa-arrow-left"></i> Back to List
                </a><hr>
                <h2 class="mt-3">Edit Client</h2>

                <?php
                $errors = [];
                $success = '';

                // Fetch user details
                $stmt = $conn->prepare("SELECT users.id, users.full_name, users.email, clients.company_id, companies.company_name, clients.notes
                    FROM users
                    LEFT JOIN clients ON clients.user_id = users.id
                    LEFT JOIN companies ON companies.id = clients.company_id
                    WHERE users.id = :id");
                $stmt->execute(['id' => $user_id]);
                $user = $stmt->fetch();

                // fetch all companies
                $stmt = $conn->prepare("SELECT * FROM companies WHERE enabled=1 ORDER BY company_name ASC");
                $stmt->execute();
                $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!$user) {
                    echo '<div class="alert alert-danger">User not found.</div>';
                } else {
                    // Set variables for form pre-fill
                    $full_name = $user['full_name'];
                    $email = $user['email'];
                    $company_id = $user['company_id'];
                    $company_name = $user['company_name'];
                    $notes = $user['notes'];

                    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                        $company_id = trim($_POST['company_id'] ?? '');
                        $csrf = $_POST['csrf_token'] ?? '';
                        $enabled = isset($_POST['enabled']) ? 1 : 0;
                        $notes = trim($_POST['notes'] ?? '');

                        if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

                        // 1. get user id from querystring and make sure the user role is client or client_admin
                        // protects against a user putting another user id in the querystring and trying to
                        // assign to a company
                        $is_client_role = false;
                        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE id = :user_id and role IN ('client', 'client_admin')");
                        $stmt->execute([
                            'user_id' => (int)$user['id']
                        ]);
                        if ($stmt->fetchColumn() > 0) {
                            $is_client_role = true;
                        } else {
                            $errors[] = "This user does not have a Client or Client Admin role.";
                        }

                        // 2. then find out of the client record exists for updating or must be inserted
                        $client_exists = false;
                        $stmt = $conn->prepare("SELECT COUNT(*) FROM clients WHERE user_id = :user_id");
                        $stmt->execute([
                            'user_id' => (int)$user['id']
                        ]);
                        if ($stmt->fetchColumn() > 0) {
                            $client_exists = true;
                        }

                        if ($is_client_role) {
                            if ($client_exists) {
                                // update client
                                $stmt = $conn->prepare("UPDATE clients SET company_id = :company_id, notes = :notes WHERE user_id = :user_id");
                                $stmt->execute([
                                    'company_id' => (int)$company_id,
                                    'user_id' => (int)$user['id'],
                                    'notes' => $notes
                                ]);
                                $_SESSION['flash_success'] = "✅ Client updated successfully.";
                                header("Location: {$base_url}/employee/clients");
                                exit;
                            } else {
                                // insert client
                                $stmt = $conn->prepare("INSERT INTO clients (user_id, company_id, notes) VALUES (:user_id, :company_id, :notes)");
                                $stmt->execute([
                                    'company_id' => (int)$company_id,
                                    'user_id' => (int)$user['id'],
                                    'notes' => $notes
                                ]);
                                $_SESSION['flash_success'] = "✅ Client was successfully created.";
                                header("Location: {$base_url}/employee/clients");
                                exit;
                            }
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

                        <form method="post" class="p-4 rounded">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                            <div class="mb-3">
                                <?= htmlspecialchars($user['full_name'] ?? '') ?><br>
                                <?= htmlspecialchars($user['email'] ?? '') ?>
                            </div><hr>

                            <div class="mb-3">
                                <label class="form-label">Assigned Company</label>
                                <select name="company_id" class="form-control" style="max-width: 400px;">
                                    <option value="">-- Select Company --</option>
                                    <?php foreach ($companies as $company): ?>
                                        <option value="<?= htmlspecialchars($company['id']) ?>"
                                            <?= (isset($user['company_id']) && $user['company_id'] == $company['id']) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($company['company_name'] ?? '') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Additional notes</label>
                                <textarea rows="5" name="notes" class="form-control" autocomplete="off"><?= htmlspecialchars($notes ?? '') ?></textarea>
                            </div>


                            <button type="submit" class="btn btn-primary">Update Client</button>
                        </form>
                    </div>

                <?php } ?>




        <!-- DELETE USER -->
        <?php elseif ($user_id && $type === 'delete'): ?>
            <?php if (!current_user_can('delete_clients')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/clients" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Delete Client</h2>

            <?php
            $errors = [];

            // Fetch company (soft delete)
            $stmt = $conn->prepare("SELECT clients.*, users.full_name, users.email FROM clients INNER JOIN users ON users.id=clients.user_id WHERE user_id = :id");
            $stmt->execute(['id' => $user_id]);
            $user = $stmt->fetch();

            if (!$user): ?>
                <div class="alert alert-danger">❌ Client not found.</div>
            <?php else: ?>
                <?php
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    $csrf = $_POST['csrf_token'] ?? '';
                    if (!validate_csrf_token($csrf)) {
                        $errors[] = "Invalid CSRF token.";
                    }

                    if (empty($errors)) {
                        $stmt = $conn->prepare("DELETE FROM clients WHERE user_id = :id");
                        $stmt->execute(['id' => $user_id]);
                        $_SESSION['flash_success'] = "✅ Client deleted successfully.";
                        header("Location: {$base_url}/employee/clients");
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

                <div class="alert alert-danger">❌ This is a hard delete. Only do this if you know what you are doing.</div>

                <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">
                    <div class="p-4">

                        <h3 class="mb-3">Are you sure you want to delete the following client:<br><br><?= htmlspecialchars($user['full_name'] ?? '') ?><br><strong><?= htmlspecialchars($user['email'] ?? '') ?></strong>?</h3>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <button type="submit" class="btn btn-danger me-2">Yes, Delete</button>
                            <a href="<?= $base_url ?>/employee/clients" class="btn btn-light">Cancel</a>
                        </form>
                    </div>
                </div>
            <?php endif; ?>






        <!-- VIEW CLIENT -->
        <?php elseif ($user_id && is_null($type)): ?>
            <?php if (!current_user_can('view_clients')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/clients" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">View Client</h2>

            <?php
            $stmt = $conn->prepare("SELECT users.*, companies.id as company_id, companies.company_name, clients.notes
                FROM users
                LEFT JOIN clients on users.id = clients.user_id
                LEFT JOIN companies on companies.id = clients.company_id
                WHERE users.id = :id");
            $stmt->execute(['id' => $user_id]);
            $user = $stmt->fetch();

            if (!$user): ?>
                <div class="alert alert-danger">❌ Client not found.</div>
            <?php else: ?>
                <?php if (empty($user['company_id'])): ?>
                    <div class="alert alert-danger">
                        This user is not assigned to a company yet and is therefore not an actual client. In order for this user to begin placing orders, s/he needs to be assigned a company by clicking the Edit button below.
                    </div>
                <?php endif; ?>
                <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">
                    <div class="p-4">
                        <h3 class="mb-3"><?= htmlspecialchars($user['full_name'] ?? '') ?></h3>
                        <p>
                            <strong>Company name:</strong>
                            <?php if (!empty($user['company_name'])): ?>
                                <?= htmlspecialchars($user['company_name'] ?? '') ?>
                            <?php else: ?>
                                <span class="badge bg-danger">Unassigned</span>
                            <?php endif; ?>
                        </p>
                        <p><strong>Email:</strong> <?= htmlspecialchars($user['email'] ?? '') ?: '' ?></p>
                        <p><strong>Role:</strong> <?= htmlspecialchars(ucwords(str_replace('_', ' ', $user['role'] ?? ''))) ?: '' ?></p>
                        <p><strong>Notes:</strong><br><?= nl2br(htmlspecialchars($user['notes'] ?? '')) ?: '' ?></p>
                        <p><strong>Enabled:</strong> <?= (int)$user['enabled'] == 1 ? 'Yes' : 'No' ?></p>

                        <div class="mt-4">
                            <?php if (current_user_can('edit_clients')): ?>
                                <a href="?user_id=<?= $user['id'] ?>&type=edit" class="btn btn-primary me-2">Edit</a>
                            <?php endif; ?>
                            <?php if (current_user_can('delete_clients') && !empty($client['company_id'])): ?>
                                <a href="?user_id=<?= $user['id'] ?>&type=delete" class="btn btn-danger">Delete</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        <!-- CLIENTS LIST -->
        <?php else: ?>
            <?php if (!current_user_can('view_clients')) require __DIR__ . '/../errors/no-access.php'; ?>
            <div class="alert alert-primary mt-3">This is where you link a User to a Company.</div>

            <h2>Clients List</h2>

            <?php
            $search = trim($_GET['search'] ?? '');
            $page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
            $limit = 10;
            $offset = ($page - 1) * $limit;

            $params = [];
            $where_sql = "WHERE users.role IN ('client', 'client_admin')";

            if ($search) {
                $where_sql .= " AND (users.full_name LIKE :search OR users.email LIKE :search OR companies.company_name LIKE :search)";
                $params['search'] = "%{$search}%";
            }

            // Count total matching rows
            $count_stmt = $conn->prepare("SELECT COUNT(*)
                FROM users
                LEFT JOIN clients ON clients.user_id = users.id
                LEFT JOIN companies ON companies.id = clients.company_id
                $where_sql");
            $count_stmt->execute($params);
            $total = $count_stmt->fetchColumn();

            // Sorting setup
            $allowed_sorts = ['full_name', 'email', 'role', 'company_name', 'enabled'];
            $sort = $_GET['sort'] ?? 'full_name';
            $direction = strtoupper($_GET['direction'] ?? 'ASC');

            if (!in_array($sort, $allowed_sorts)) $sort = 'full_name';
            if (!in_array($direction, ['ASC', 'DESC'])) $direction = 'ASC';
            $order_sql = "ORDER BY {$sort} {$direction}";

            // Pagination Info
            $pagination = get_pagination_info($total, $limit);
            $page = $pagination['page'];
            $total_pages = $pagination['total_pages'];
            $offset = $pagination['offset'];
            $limit = $pagination['limit'];

            // Fetch paginated clients
            $stmt = $conn->prepare("SELECT users.id, users.full_name, users.email, users.role, users.enabled, clients.company_id, companies.company_name
                FROM users
                LEFT JOIN clients ON clients.user_id = users.id
                LEFT JOIN companies ON companies.id = clients.company_id
                $where_sql
                $order_sql
                LIMIT :offset, :limit");

            if ($search) $stmt->bindValue(':search', "%{$search}%");
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $users = $stmt->fetchAll();
            ?>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-4">
                <form method="get" name="search-form" id="search-form" class="mb-3" style="max-width: 400px;">
                    <div class="input-group">
                        <input type="text" id="search" name="search" autocomplete="off" class="form-control"
                               placeholder="Search users..." value="<?= htmlspecialchars($search ?? '') ?>">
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

                <?php if (empty($users)): ?>
                    <p>No users found.</p>
                <?php else: ?>
                    <table class="table table-striped table-dark">
                        <thead>
                            <tr>
                                <th><?= sort_link('Full Name', 'full_name', $sort, $direction) ?></th>
                                <th><?= sort_link('Email', 'email', $sort, $direction) ?></th>
                                <th><?= sort_link('Role', 'role', $sort, $direction) ?></th>
                                <th><?= sort_link('Company', 'company_name', $sort, $direction) ?></th>
                                <th><?= sort_link('Enabled', 'enabled', $sort, $direction) ?></th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?= htmlspecialchars($user['full_name'] ?? '') ?></td>
                                <td><?= htmlspecialchars($user['email'] ?? '') ?></td>
                                <td><?= ucwords(str_replace('_', ' ', $user['role'])) ?></td>
                                <td>
                                    <?php if (!empty($user['company_name'])): ?>
                                        <?= htmlspecialchars($user['company_name']) ?>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Unassigned</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= $user['enabled']
                                        ? '<span class="badge bg-success">Yes</span>'
                                        : '<span class="badge bg-danger">No</span>' ?>
                                </td>
                                <td>
                                    <a href="?user_id=<?= $user['id'] ?>" class="btn btn-sm btn-info">View</a>
                                    <?php if (current_user_can('edit_clients')): ?>
                                        <a href="?user_id=<?= $user['id'] ?>&type=edit" class="btn btn-sm btn-primary">Edit</a>
                                    <?php endif; ?>
                                    <?php if (current_user_can('delete_clients')): ?>
                                        <a href="?user_id=<?= $user['id'] ?>&type=delete" class="btn btn-sm btn-danger">Delete</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ($total_pages > 1): ?>
                        <?= render_pagination($total_pages, $page, ['search' => $search, 'sort' => $sort]); ?>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
