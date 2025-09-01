<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_users');

$page_title = 'Users List';
$conn = db_connect();
$csrf_token = generate_csrf_token();

// search form handler
$search = trim($_GET['search'] ?? '');
$page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
$limit = 10;
$params = [];
$search_sql = '';
if ($search) {
    $search_sql = "WHERE full_name LIKE :search OR username LIKE :search OR email LIKE :search OR role LIKE :search";
    $params['search'] = "%{$search}%";
}
$allowed_sorts = ['full_name', 'username', 'email', 'role', 'enabled', 'is_verified'];
$sort = $_GET['sort'] ?? 'full_name';
$direction = strtoupper($_GET['direction'] ?? 'ASC');
if (!in_array($sort, $allowed_sorts)) $sort = 'full_name';
if (!in_array($direction, ['ASC', 'DESC'])) $direction = 'ASC';

$sort_columns = [
    'full_name' => 'full_name',
    'username' => 'username',
    'email' => 'email',
    'role' => 'role',
    'enabled' => 'enabled',
    'is_verified' => 'is_verified',
];
$order_sql = "ORDER BY {$sort_columns[$sort]} $direction";


$total = get_total_count($conn, 'users', $search_sql, $params);
$pagination = get_pagination_info($total, $limit);
$page = $pagination['page'];
$total_pages = $pagination['total_pages'];
$offset = $pagination['offset'];
$stmt = $conn->prepare("SELECT * FROM users $search_sql {$order_sql} LIMIT :offset, :limit");
if ($search) $stmt->bindValue(':search', "%{$search}%");
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();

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
                    <?php if (current_user_can('view_users')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/users/list" class="nav-link text-white"><i class="fas fa-users fa-fw"></i> Users</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Users Menu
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

                <?php if (current_user_can('create_users')): ?>
                    <div class="row">
                        <div class="col-12">
                            <div class="d-grid d-md-inline">
                                <a href="<?= BASE_URL ?>/employee/users/add" class="btn btn-primary mt-3 mb-4"><i class="fas fa-plus"></i> Add New User</a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <h2 class="mt-4 text-light">Users List</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-4">

                <!-- search form -->
                <form method="get" name="search-form" id="search-form" class="mb-3" style="max-width: 400px;">
                    <div class="input-group">
                        <input type="text" id="search" name="search" autocomplete="off" class="form-control" placeholder="Search users..." value="<?= htmlspecialchars($search ?? '') ?>">
                        <button class="btn btn-primary" type="submit">Search</button>
                        <button type="button" name="clear-form" class="btn btn-secondary" id="clear-search">Clear</button>
                    </div>
                </form>
                <script>
                    document.getElementById('clear-search').addEventListener('click', function() {
                        document.getElementById('search').value = '';
                        document.getElementById('search-form').submit();
                    });
                </script>

                <!-- list users -->
                <?php if(empty($users)) { ?>
                    <div class="alert alert-info">No users found.</div>
                <?php } else { ?>

                    <div class="table-responsive">
                        <table class="table table-striped table-dark mb-0 text-nowrap">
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
                                          <a href="<?= BASE_URL ?>/employee/users/show?id=<?= $user['id'] ?>" class="btn btn-sm btn-info">View</a>
                                          <?php if (current_user_can('edit_users')): ?>
                                              <a href="<?= BASE_URL ?>/employee/users/edit?id=<?= $user['id'] ?>&type=edit" class="btn btn-sm btn-primary">Edit</a>
                                          <?php endif; ?>
                                          <?php if (current_user_can('delete_users') && $user['enabled'] == 1): ?>
                                              <a href="<?= BASE_URL ?>/employee/users/delete?id=<?= $user['id'] ?>&type=delete" class="btn btn-sm btn-danger">Delete</a>
                                          <?php endif; ?>
                                      </td>
                                  </tr>
                              <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (function_exists('render_pagination') && $total_pages > 1): ?>
                        <?php echo render_pagination($total_pages, $page, [
                            'search' => htmlspecialchars($search),
                            'sort' => htmlspecialchars($sort),
                            'direction' => htmlspecialchars($direction)
                        ]); ?>
                    <?php endif; ?>

                <?php } ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
