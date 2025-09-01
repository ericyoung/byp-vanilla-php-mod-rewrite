<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage Users';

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
            <?php if (current_user_can('view_users')): ?>
                <li class="nav-item"><a href="<?= BASE_URL ?>/employee/users" class="nav-link text-white"><i class="fas fa-users fa-fw"></i> Users</a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="flex-grow-1 p-4 bg-dark text-white">

        <!-- Add New User Button -->
        <?php if (is_null($type) && is_null($user_id) && current_user_can('create_users')): ?>
            <div>
                <a href="?type=add" class="btn btn-primary mt-3"><i class="fas fa-plus"></i> Add New User</a>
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
            <?php if (!current_user_can('create_users')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/users" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Add New User</h2>

            <?php
            $errors = [];
            $success = '';

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $full_name = trim($_POST['full_name'] ?? '');
                $username = trim($_POST['username'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $role = "guest";
                if(current_user_can('assign_roles')) {
                    $role = trim($_POST['role'] ?? '');
                }
                $primary_phone = trim($_POST['primary_phone'] ?? '');
                $password = trim($_POST['password'] ?? '');
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $verification_token = bin2hex(random_bytes(32));
                $notes = trim($_POST['notes'] ?? '');
                $csrf = $_POST['csrf_token'] ?? '';

                if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

                if (!$full_name) $errors[] = "Full name is required.";
                if (!$username) $errors[] = "Username is required.";
                if (!$email) $errors[] = "Email is required.";
                if (!$password) $errors[] = "Password is required.";

                // Uniqueness check for email
                $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE email = :email");
                $stmt->execute(['email' => $email]);
                if ($stmt->fetchColumn() > 0) {
                    $errors[] = "Email already exists.";
                }

                // Uniqueness check for username
                $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = :username");
                $stmt->execute(['username' => $username]);
                if ($stmt->fetchColumn() > 0) {
                    $errors[] = "Username already exists.";
                }

                if (empty($errors)) {
                    $stmt = $conn->prepare("INSERT INTO users (full_name, username, email, role, primary_phone, password_hash, verification_token, notes) VALUES
                        (:full_name, :username, :email, :role, :primary_phone, :password_hash, :verification_token, :notes)");
                    $stmt->execute([
                        'full_name' => $full_name,
                        'username' => $username,
                        'email' => $email,
                        'role' => $role,
                        'primary_phone' => $primary_phone,
                        'password_hash' => $password_hash,
                        'verification_token' => $verification_token,
                        'notes' => $notes
                    ]);

                    // for development to verify without emails
                    $verify_link = $base_url . "/auth/verify?token=" . $verification_token;
                    $_SESSION['flash_success'] = "✅ User added successfully. Verify this account: <a href='$verify_link'>$verify_link</a>";

                    header("Location: {$base_url}/employee/users");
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

                <form method="post" class="bg-dark p-4 rounded" style="max-width: 600px;">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Username</label>
                        <input type="text" name="username" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" style="width:250px">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <input type="text" name="email" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select name="role" class="form-control" required style="width:250px">
                            <option value="guest">-- Select User Role --</option>
                            <?php foreach ($roles as $r => $caps): ?>
                                <?php if ($r === 'superadmin' && ($_SESSION['user_role'] ?? '') !== 'superadmin') continue; ?>
                                <option value="<?= htmlspecialchars($r) ?>" <?= ($role ?? '') === $r ? 'selected' : '' ?>>
                                    <?= ucwords(str_replace('_', ' ', $r)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="text" name="password" class="form-control mb-2" autocomplete="off" value="<?= htmlspecialchars($_POST['password'] ?? '') ?>" style="width:250px">
                        <input type="checkbox" name="email_user" class="" value=""> Email user of new account
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Primary Phone</label>
                        <input type="text" name="primary_phone" class="form-control" autocomplete="off" value="<?= htmlspecialchars($_POST['primary_phone'] ?? '') ?>" style="width:250px">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" rows="5" class="form-control" autocomplete="off"><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
                    </div>

                    <button type="submit" class="btn btn-primary">Add User</button>
                </form>
            </div>

        <!-- EDIT USER -->
        <?php elseif ($user_id && $type === 'edit'): ?>
            <?php if (!current_user_can('edit_users')) require __DIR__ . '/../errors/no-access.php'; ?>
                <a href="<?= BASE_URL ?>/employee/users" class="btn btn-primary mt-3">
                    <i class="fas fa-arrow-left"></i> Back to List
                </a><hr>
                <h2 class="mt-3">Edit User</h2>

                <?php
                $errors = [];
                $success = '';

                // Fetch user details
                $stmt = $conn->prepare("SELECT * FROM users WHERE id = :id");
                $stmt->execute(['id' => $user_id]);
                $user = $stmt->fetch();

                if (!$user) {
                    echo '<div class="alert alert-danger">User not found.</div>';
                } else {
                    // Set variables for form pre-fill
                    $full_name = $user['full_name'];
                    $username = $user['username'];
                    $email = $user['email'];
                    $primary_phone = $user['primary_phone'];
                    $notes = $user['notes'];
                    $role = $user['role'];
                    $enabled = $user['enabled'];

                    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                        $full_name = trim($_POST['full_name'] ?? '');
                        $username = trim($_POST['username'] ?? '');
                        $email = trim($_POST['email'] ?? '');
                        $primary_phone = trim($_POST['primary_phone'] ?? '');
                        $notes = trim($_POST['notes'] ?? '');
                        if(current_user_can('assign_roles')) $role = trim($_POST['role'] ?? '');
                        $csrf = $_POST['csrf_token'] ?? '';
                        $enabled = isset($_POST['enabled']) ? 1 : 0;

                        if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

                        if (!$full_name) $errors[] = "Full name is required.";
                        if (!$username) $errors[] = "Username is required.";
                        if (!$email) $errors[] = "Email is required.";

                        // Uniqueness check for username
                        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = :username AND id != :id");
                        $stmt->execute([
                            'username' => $username,
                            'id' => $user_id
                        ]);
                        if ($stmt->fetchColumn() > 0) {
                            $errors[] = "Username already exists.";
                        }

                        // Uniqueness check for email
                        $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE email = :email AND id != :id");
                        $stmt->execute([
                            'email' => $email,
                            'id' => $user_id
                        ]);
                        if ($stmt->fetchColumn() > 0) {
                            $errors[] = "Email already exists.";
                        }

                        if (empty($errors)) {
                            $stmt = $conn->prepare("UPDATE users SET full_name = :full_name, username = :username, email = :email, primary_phone = :primary_phone, notes = :notes, role = :role, enabled = :enabled WHERE id = :id");
                            $stmt->execute([
                                'full_name' => $full_name,
                                'username' => $username,
                                'email' => $email,
                                'primary_phone' => $primary_phone,
                                'notes' => $notes,
                                'role' => $role,
                                'enabled' => $enabled,
                                'id' => $user_id
                            ]);
                            $_SESSION['flash_success'] = "✅ User updated successfully.";
                            header("Location: {$base_url}/employee/users");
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

                        <form method="post" class="bg-dark p-4 rounded" style="max-width: 600px;">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                            <div class="mb-3">
                                <label class="form-label">Full Name</label>
                                <input type="text" name="full_name" class="form-control" autocomplete="off" value="<?= htmlspecialchars($full_name ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" name="username" class="form-control" autocomplete="off" value="<?= htmlspecialchars($username ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Email</label>
                                <input type="text" name="email" class="form-control" autocomplete="off" value="<?= htmlspecialchars($email ?? '') ?>">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Role</label>
                                <select name="role" class="form-control" required style="width:250px">
                                    <option value="guest">-- Select User Role --</option>
                                    <?php foreach ($roles as $r => $caps): ?>
                                        <?php if ($r === 'superadmin' && ($_SESSION['user_role'] ?? '') !== 'superadmin') continue; ?>
                                        <option value="<?= htmlspecialchars($r) ?>" <?= ($role ?? '') === $r ? 'selected' : '' ?>>
                                            <?= ucwords(str_replace('_', ' ', $r)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Primary Phone</label>
                                <input type="text" name="primary_phone" class="form-control" autocomplete="off" value="<?= htmlspecialchars($primary_phone ?? '') ?>" style="width:250px">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" rows="5" class="form-control" autocomplete="off"><?= htmlspecialchars($notes ?? '') ?></textarea>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Enabled</label><br>
                                <input type="checkbox" class="form-check-input" name="enabled" value="1" <?= $enabled ? 'checked' : '' ?>>
                                <small class="form-text text-light px-2">Enabled users can login and place new orders</small>
                            </div>

                            <button type="submit" class="btn btn-primary">Update User</button>
                        </form>
                    </div>

                <?php } ?>

        <!-- DELETE USER -->
        <?php elseif ($user_id && $type === 'delete'): ?>
            <?php if (!current_user_can('delete_users')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/users" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">Delete User</h2>

            <?php
            $errors = [];

            // Fetch company (soft delete)
            $stmt = $conn->prepare("SELECT * FROM users WHERE id = :id AND enabled = 1");
            $stmt->execute(['id' => $user_id]);
            $user = $stmt->fetch();

            if (!$user): ?>
                <div class="alert alert-danger">❌ User not found or already soft deleted.</div>
            <?php else: ?>
                <?php
                if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                    $csrf = $_POST['csrf_token'] ?? '';
                    if (!validate_csrf_token($csrf)) {
                        $errors[] = "Invalid CSRF token.";
                    }

                    if (empty($errors)) {
                        $stmt = $conn->prepare("UPDATE users SET enabled = 0 WHERE id = :id");
                        $stmt->execute(['id' => $user_id]);
                        $_SESSION['flash_success'] = "✅ User deleted successfully.";
                        header("Location: {$base_url}/employee/users");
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

                <div class="alert alert-primary">Actually, all this does is set the user to Enabled=false, meaning s/he cannot login or place new orders.</div>

                <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">
                    <div class="p-4">
                        <h3 class="mb-3">Are you sure you want to delete the user <?= htmlspecialchars($user['full_name'] ?? '') ?> with email <strong><?= htmlspecialchars($user['email'] ?? '') ?></strong>?</h3>

                        <form method="post">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                            <button type="submit" class="btn btn-danger me-2">Yes, Delete</button>
                            <a href="<?= $base_url ?>/employee/users" class="btn btn-light">Cancel</a>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

        <!-- VIEW USER -->
        <?php elseif ($user_id && is_null($type)): ?>
            <?php if (!current_user_can('view_users')) require __DIR__ . '/../errors/no-access.php'; ?>
            <a href="<?= BASE_URL ?>/employee/users" class="btn btn-primary mt-3">
                <i class="fas fa-arrow-left"></i> Back to List
            </a><hr>
            <h2 class="mt-3">View User</h2>

            <?php
            $stmt = $conn->prepare("SELECT * FROM users WHERE id = :id");
            $stmt->execute(['id' => $user_id]);
            $user = $stmt->fetch();

            if (!$user): ?>
                <div class="alert alert-danger">❌ User not found.</div>
            <?php else: ?>
                <div class="card bg-dark border-light text-white mt-3 mb-4 p-4" style="max-width: 800px;">
                    <div class="p-4">
                        <h3 class="mb-3"><?= htmlspecialchars($user['full_name'] ?? '') ?></h3>
                        <p><strong>Username:</strong> <?= htmlspecialchars($user['username'] ?? '') ?: '' ?></p>
                        <p><strong>Primary Phone:</strong> <?= htmlspecialchars($user['primary_phone'] ?? '') ?: '' ?></p>
                        <p><strong>Email:</strong> <?= htmlspecialchars($user['email'] ?? '') ?: '' ?></p>
                        <p><strong>Role:</strong> <?= htmlspecialchars(ucwords(str_replace('_', ' ', $user['role'] ?? ''))) ?: '' ?></p>
                        <p><strong>Notes:</strong><br><?= nl2br(htmlspecialchars($user['notes'] ?? '')) ?: '' ?></p>
                        <p><strong>Verified:</strong><br><?= (int)$user['is_verified'] == 1 ? 'Yes' : 'No' ?></p>
                        <p><strong>Enabled:</strong><br><?= (int)$user['enabled'] == 1 ? 'Yes' : 'No' ?></p>

                        <div class="mt-4">
                            <?php if (current_user_can('edit_users')): ?>
                                <a href="?user_id=<?= $user['id'] ?>&type=edit" class="btn btn-primary me-2">Edit</a>
                            <?php endif; ?>
                            <?php if (current_user_can('delete_users') && $user['enabled'] == 1): ?>
                                <a href="?user_id=<?= $user['id'] ?>&type=delete" class="btn btn-danger">Delete</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        <!-- LIST COMPANIES -->
        <?php else: ?><!-- list view -->
            <?php if (!current_user_can('view_users')) require __DIR__ . '/../errors/no-access.php'; ?>
            <h2>Users List</h2>

            <?php
            $search = trim($_GET['search'] ?? '');
            $page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
            $limit = 10;
            $offset = ($page - 1) * $limit;

            $params = [];
            $search_sql = '';
            if ($search) {
                $search_sql = "WHERE full_name LIKE :search OR email like :search";
                $params['search'] = "%{$search}%";
            }

            $stmt = $conn->prepare("SELECT COUNT(*) FROM users $search_sql");
            $stmt->execute($params);
            $total = $stmt->fetchColumn();

            $allowed_sorts = ['full_name', 'username', 'email', 'role', 'enabled', 'is_verified'];
            $sort = $_GET['sort'] ?? 'full_name';
            $direction = strtoupper($_GET['direction'] ?? 'ASC');

            if (!in_array($sort, $allowed_sorts)) $sort = 'full_name';
            if (!in_array($direction, ['ASC', 'DESC'])) $direction = 'ASC';

            $order_sql = "ORDER BY {$sort} {$direction}";

            // Count
            $total = get_total_count($conn, 'users', $search_sql, $params);

            // Pagination Info
            $pagination = get_pagination_info($total, 10);
            $page = $pagination['page'];
            $total_pages = $pagination['total_pages'];
            $offset = $pagination['offset'];
            $limit = $pagination['limit'];

            $stmt = $conn->prepare("SELECT * FROM users $search_sql {$order_sql} LIMIT :offset, :limit");
            if ($search) $stmt->bindValue(':search', "%{$search}%");
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
            $users = $stmt->fetchAll();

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

                <?php if(empty($users)) { ?>
                    None
                <?php } else { ?>

                    <table class="table table-striped table-dark">
                        <thead>
                            <tr>
                                <th><?= sort_link('Full Name', 'full_name', $sort, $direction) ?></th>
                                <th><?= sort_link('Username', 'username', $sort, $direction) ?></th>
                                <th><?= sort_link('Email', 'email', $sort, $direction) ?></th>
                                <th><?= sort_link('Role', 'role', $sort, $direction) ?></th>
                                <th><?= sort_link('Enabled', 'enabled', $sort, $direction) ?></th>
                                <th><?= sort_link('Verified', 'is_verified', $sort, $direction) ?></th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>

                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td><?= htmlspecialchars($user['full_name'] ?? '') ?></td>
                                <td><?= htmlspecialchars($user['username'] ?? '') ?></td>
                                <td><?= htmlspecialchars($user['email'] ?? '') ?></td>
                                <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $user['role'] ?? ''))) ?></td>
                                <td>
                                    <?php if ($user['enabled']): ?>
                                        <span class="badge bg-success">Yes</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">No</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($user['is_verified']): ?>
                                        <span class="badge bg-success">Yes</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">No</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="?user_id=<?= $user['id'] ?>" class="btn btn-sm btn-info">View</a>
                                    <?php if (current_user_can('edit_users')): ?>
                                        <a href="?user_id=<?= $user['id'] ?>&type=edit" class="btn btn-sm btn-primary">Edit</a>
                                    <?php endif; ?>
                                    <?php if (current_user_can('delete_users') && $user['enabled'] == 1): ?>
                                        <a href="?user_id=<?= $user['id'] ?>&type=delete" class="btn btn-sm btn-danger">Delete</a>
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
