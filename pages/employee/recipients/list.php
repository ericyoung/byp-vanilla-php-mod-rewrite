<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_recipients');

$page_title = 'Recipients List';
$conn = db_connect();

// search params
$search = trim($_GET['search'] ?? '');
$page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
$limit = 10;
$params = [];
$search_sql = '';
if ($search) {
    $search_sql = "WHERE r.recipient_name LIKE :search
                   OR c.company_name LIKE :search
                   OR r.email LIKE :search
                   OR r.recipient_type LIKE :search";
    $params['search'] = "%{$search}%";
}

$allowed_sorts = ['recipient_name', 'company_name', 'email', 'recipient_type', 'enabled'];
$sort = $_GET['sort'] ?? 'recipient_name';
$direction = strtoupper($_GET['direction'] ?? 'ASC');
if (!in_array($sort, $allowed_sorts)) $sort = 'recipient_name';
if (!in_array($direction, ['ASC', 'DESC'])) $direction = 'ASC';
$order_sql = "ORDER BY {$sort} {$direction}";

$total = get_total_count($conn, 'recipients r JOIN companies c ON r.company_id = c.id', $search_sql, $params);
$pagination = get_pagination_info($total, $limit);
$page = $pagination['page'];
$total_pages = $pagination['total_pages'];
$offset = $pagination['offset'];
$limit = $pagination['limit'];

// query
$sql = "SELECT r.*, c.company_name
        FROM recipients r
        JOIN companies c ON r.company_id = c.id
        $search_sql
        {$order_sql}
        LIMIT :offset, :limit";
$stmt = $conn->prepare($sql);
if (strpos($search_sql, ':search') !== false) {
    $stmt->bindValue(':search', "%{$search}%");
}
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
$stmt->execute();
$recipients = $stmt->fetchAll();

// BEGIN HTML OUTPUT
require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_recipients')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/recipients/list" class="nav-link text-white"><i class="fas fa-address-book fa-fw"></i> Recipients</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Recipients Menu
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

                <?php if (current_user_can('create_recipients')): ?>
                    <div class="row">
                        <div class="col-12">
                            <div class="d-grid d-md-inline">
                                <a href="<?= BASE_URL ?>/employee/recipients/add" class="btn btn-primary mt-3 mb-4"><i class="fas fa-plus"></i> Add New Recipient</a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <h2 class="mt-4 text-light">Recipients List</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-4">

                <!-- search form -->
                <form method="get" name="search-form" id="search-form" class="mb-3" style="max-width: 500px;">
                    <div class="input-group">
                        <input type="text" id="search" name="search" autocomplete="off" class="form-control" placeholder="Search recipient, company, email, or type..." value="<?= htmlspecialchars($search ?? '') ?>">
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

                <!-- list recipients -->
                <?php if(empty($recipients)) { ?>
                    <div class="alert alert-danger">No recipients found.</div>
                <?php } else { ?>

                    <div class="table-responsive">
                        <table class="table table-striped table-dark mb-0 text-nowrap">
                            <thead>
                                <tr>
                                    <th><?= sort_link('Recipient Name', 'recipient_name', $sort, $direction) ?></th>
                                    <th><?= sort_link('Company Name', 'company_name', $sort, $direction) ?></th>
                                    <th><?= sort_link('Email', 'email', $sort, $direction) ?></th>
                                    <th><?= sort_link('Type', 'recipient_type', $sort, $direction) ?></th>
                                    <th><?= sort_link('Enabled', 'enabled', $sort, $direction) ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>

                            <?php foreach ($recipients as $recipient): ?>
                                <tr>
                                    <td><?= htmlspecialchars($recipient['recipient_name'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($recipient['company_name'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($recipient['email'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($recipient['recipient_type'] ?? '') ?></td>
                                    <td>
                                        <?php if ($recipient['enabled']): ?>
                                            <span class="badge bg-success">Yes</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">No</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <a href="<?= BASE_URL ?>/employee/recipients/show?id=<?= $recipient['id'] ?>" class="btn btn-sm btn-info" title="View">
                                                <i class="fas fa-eye"></i>
                                                <span class="d-none d-md-inline">View</span>
                                            </a>
                                            <?php if (current_user_can('edit_recipients')): ?>
                                                <a href="<?= BASE_URL ?>/employee/recipients/edit?id=<?= $recipient['id'] ?>" class="btn btn-sm btn-primary" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                    <span class="d-none d-md-inline">Edit</span>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (current_user_can('delete_recipients') && $recipient['enabled'] == 1): ?>
                                                <a href="<?= BASE_URL ?>/employee/recipients/delete?id=<?= $recipient['id'] ?>" class="btn btn-sm btn-danger" title="Delete">
                                                    <i class="fas fa-trash-alt"></i>
                                                    <span class="d-none d-md-inline">Delete</span>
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
                        <?= render_pagination($total_pages, $page, [
                            'search' => $search,
                            'sort' => $sort,
                            'direction' => $direction
                        ]); ?>
                    <?php endif; ?>

                <?php } ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
