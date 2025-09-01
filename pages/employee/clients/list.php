<?php
// mobile-friendly and test-backed
// approved by gpt5

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_clients');

$page_title = 'Clients List';
$conn = db_connect();
$csrf_token = generate_csrf_token();

// add more client roles to this array as needed
$client_roles = ['client', 'client_admin'];

// search form handler
$search = trim($_GET['search'] ?? '');
$show_unassigned = isset($_GET['unassigned']) && $_GET['unassigned'] === '1';
$page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

$where_clauses = ["users.role IN (" . implode(',', array_map(fn($r) => $conn->quote($r), $client_roles)) . ")"];

$params = [];
if ($show_unassigned) {
    $where_clauses[] = "clients.id IS NULL";
} elseif ($search) {
    $where_clauses[] = "(users.full_name LIKE :search OR companies.company_name LIKE :search)";
    $params['search'] = "%{$search}%";
}
$where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
$sort_columns = [
    'company_name' => 'companies.company_name',
    'full_name'    => 'users.full_name',
    'enabled'      => 'clients.enabled',
    'role'         => 'users.role'
];
$sort = $_GET['sort'] ?? 'full_name';
if (!isset($sort_columns[$sort])) {
    $sort = 'full_name';
}
$sort_column = $sort_columns[$sort] ?? $sort_columns['full_name'];
$direction = strtoupper($_GET['direction'] ?? 'ASC');
$direction = $direction === 'DESC' ? 'DESC' : 'ASC';
$order_sql = "ORDER BY $sort_column $direction";
// total count query
$total = get_total_count(
    $conn,
    "users
        LEFT JOIN clients ON clients.user_id = users.id
        LEFT JOIN companies ON companies.id = clients.company_id",
    $where_sql,
    $params
);
$pagination = get_pagination_info($total, $limit);
$page = $pagination['page'];
$total_pages = $pagination['total_pages'];
$offset = $pagination['offset'];
$limit = $pagination['limit'];

// Main data query
$query = "SELECT users.id as user_id, users.full_name, users.email, clients.company_id,
    companies.company_name, clients.notes, clients.enabled,
    users.role, clients.id as client_id
    FROM users
    LEFT JOIN clients ON clients.user_id = users.id
    LEFT JOIN companies ON companies.id = clients.company_id
    $where_sql {$order_sql} LIMIT :offset, :limit";
$stmt = $conn->prepare($query);
if (!$show_unassigned && $search) {
    $stmt->bindValue(':search', "%{$search}%");
}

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
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/clients/list" class="nav-link text-white"><i class="fas fa-building fa-fw"></i> Clients</a></li>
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

                <h2 class="mt-4 text-light">Clients List</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-4">

                <!-- search form -->
                <form method="get" name="search-form" id="search-form" class="mb-3" style="max-width: 600px;">
                    <div class="input-group">
                        <input type="text" id="search" name="search" autocomplete="off" class="form-control" placeholder="Search clients..." value="<?= htmlspecialchars($search ?? '') ?>">
                        <button class="btn btn-primary" type="submit">Search</button>
                        <button type="button" name="clear-form" class="btn btn-secondary" id="clear-search">Clear</button>
                        <a href="?unassigned=1" class="btn btn-outline-primary">View Unassigned</a>
                    </div>
                </form>
                <script>
                    document.getElementById('clear-search').addEventListener('click', function() {
                        document.getElementById('search').value = '';
                        window.location = window.location.pathname;
                    });
                </script>

                <!-- list users -->
                <?php if(empty($users)) { ?>
                    None
                <?php } else { ?>

                    <div class="table-responsive">
                        <table class="table table-striped table-dark mb-0 text-nowrap">
                            <thead>
                                <tr>
                                    <th><?= sort_link('User Name', 'full_name', htmlspecialchars($sort), $direction) ?></th>
                                    <th><?= sort_link('Assigned to Company', 'company_name', htmlspecialchars($sort), $direction) ?></th>
                                    <th><?= sort_link('Role', 'role', htmlspecialchars($sort), $direction) ?></th>
                                    <th><?= sort_link('Status', 'enabled', htmlspecialchars($sort), $direction) ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>

                            <?php foreach ($users as $user): ?>
                                <tr>
                                    <td>
                                        <?= htmlspecialchars($user['full_name'] ?? '') ?>
                                    </td>
                                    <td>
                                        <?php if ($user['company_name'] === null): ?>
                                            <span class="text-danger">Unassigned</span>
                                        <?php else: ?>
                                            <?= htmlspecialchars($user['company_name']) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= isset($user['role']) ? htmlspecialchars(ucwords(str_replace('_', ' ', $user['role']))) : '' ?></td>
                                    <td>
                                        <?php if (is_null($user['enabled'])): ?>
                                            <!-- leave blank -->
                                        <?php elseif ($user['enabled']): ?>
                                            <span class="text-success"><!-- ✅ -->Enabled</span>
                                        <?php else: ?>
                                            <span class="text-danger"><!-- ❌ -->Disabled</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php if (current_user_can('view_clients') && $user['client_id'] !== null): ?>
                                                <a href="<?= BASE_URL ?>/employee/clients/show?id=<?= $user['client_id'] ?>&user_id=<?= $user['user_id'] ?>" class="btn btn-sm btn-info" title="View">
                                                    <i class="fas fa-eye"></i>
                                                    <span class="d-none d-md-inline">View</span>
                                                </a>
                                            <?php endif; ?>

                                            <?php if (current_user_can('edit_clients') && $user['client_id'] !== null): ?>
                                                <a href="<?= BASE_URL ?>/employee/clients/edit?id=<?= $user['client_id'] ?>&user_id=<?= $user['user_id'] ?>" class="btn btn-sm btn-secondary" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                    <span class="d-none d-md-inline">Edit</span>
                                                </a>
                                            <?php endif; ?>

                                            <?php if (current_user_can('delete_clients') && $user['enabled'] === 1): ?>
                                                <a href="<?= BASE_URL ?>/employee/clients/delete?id=<?= $user['client_id'] ?>&user_id=<?= $user['user_id'] ?>" class="btn btn-sm btn-danger" title="Delete">
                                                    <i class="fas fa-trash-alt"></i>
                                                    <span class="d-none d-md-inline">Disable</span>
                                                </a>
                                            <?php endif; ?>

                                            <?php if (current_user_can('create_clients') && $user['client_id'] === null): ?>
                                                <a href="<?= BASE_URL ?>/employee/clients/add?user_id=<?= $user['user_id'] ?>" class="btn btn-sm btn-primary" title="Assign">
                                                    <i class="fas fa-plus"></i>
                                                    <span class="d-none d-md-inline">Assign User</span>
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (function_exists('render_pagination') && $total_pages > 1): ?>
                        <?php echo render_pagination($total_pages, $page, ['search' => $search, 'sort' => $sort, 'direction' => $direction]); ?>
                    <?php endif; ?>

                <?php } ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
