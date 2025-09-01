<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_orders');

$page_title = 'Orders List';
$conn = db_connect();

// search params
$search = trim($_GET['search'] ?? '');
$page = isset($_GET['page']) ? max((int)$_GET['page'], 1) : 1;
$limit = 10;
$params = [];

// Build WHERE for joined schema - only show enabled orders
$search_sql = 'WHERE o.enabled = 1';
if ($search !== '') {
    $search_sql .= " AND (oav.promoter_name LIKE :search OR oav.promoter_company LIKE :search OR oav.headliner LIKE :search)";
    $params['search'] = "%{$search}%";
}

// Map allowed sorts to qualified columns
$allowed_sorts = ['id', 'order_type', 'created_at', 'promoter_name', 'promoter_company', 'av_headliner'];
$sort_map = [
    'id'               => 'o.id',
    'order_type'       => 'o.order_type',
    'created_at'       => 'oav.created_at',
    'promoter_name'    => 'oav.promoter_name',
    'promoter_company' => 'oav.promoter_company',
    'av_headliner'     => 'oav.headliner',
];

$sort = $_GET['sort'] ?? 'id';
$direction = strtoupper($_GET['direction'] ?? 'DESC');
if (!in_array($sort, $allowed_sorts, true)) $sort = 'id';
if (!in_array($direction, ['ASC', 'DESC'], true)) $direction = 'DESC';
$order_by = $sort_map[$sort] ?? 'o.id';
$order_sql = "ORDER BY {$order_by} {$direction}";

// COUNT with same JOIN (so pagination matches)
$count_sql = "
    SELECT COUNT(*) AS c
    FROM orders o
    LEFT JOIN orders_audio_video oav
        ON oav.order_id = o.id AND o.order_type = 'audio_video'
    $search_sql
";
$stmt = $conn->prepare($count_sql);
if (isset($params['search'])) $stmt->bindValue(':search', $params['search']);
$stmt->execute();
$total = (int)$stmt->fetchColumn();

// pagination
$pagination = get_pagination_info($total, $limit);
$page = $pagination['page'];
$total_pages = $pagination['total_pages'];
$offset = $pagination['offset'];
$limit = $pagination['limit'];

// Main query with JOIN; select only the columns you show
$sql = "
    SELECT
        o.id,
        o.order_type,
        o.company_id,
        o.client_id,
        o.account_rep_id,
        oav.promoter_name,
        oav.promoter_company,
        oav.headliner,
        oav.created_at
    FROM orders o
    LEFT JOIN orders_audio_video oav
        ON oav.order_id = o.id AND o.order_type = 'audio_video'
    $search_sql
    $order_sql
    LIMIT :offset, :limit
";
$stmt = $conn->prepare($sql);
if (isset($params['search'])) $stmt->bindValue(':search', $params['search']);
$stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$stmt->bindValue(':limit', (int)$limit, PDO::PARAM_INT);
$stmt->execute();
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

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
                    <?php if (current_user_can('view_orders')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="nav-link text-white"><i class="fas fa-file-invoice fa-fw"></i> Orders</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Orders Menu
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

                <?php if (current_user_can('create_orders')): ?>
                    <div class="row">
                        <div class="col-12">
                            <div class="d-grid d-md-inline">
                                <a href="<?= BASE_URL ?>/employee/orders/av/add" class="btn btn-primary mt-3 mb-4"><i class="fas fa-headphones mx-2"></i> New Audio/Video Order</a>
                                <a href="<?= BASE_URL ?>/employee/orders/sm/add" class="btn btn-primary mt-3 mb-4 mx-2"><i class="fas fa-newspaper mx-2"></i> New Static/Motion Order</a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <h2 class="mt-4 text-light">Orders List</h2>
            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-4">

                <!-- search form -->
                <form method="get" name="search-form" id="search-form" class="mb-3" style="max-width: 400px;">
                    <div class="input-group">
                        <input type="text" id="search" name="search" autocomplete="off" class="form-control" placeholder="Search for order" value="<?= htmlspecialchars($search ?? '') ?>">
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

                <!-- list orders -->
                <?php if (empty($orders)) { ?>
                    <div class="alert alert-danger">No orders found.</div>
                <?php } else { ?>

                    <div class="table-responsive">
                        <table class="table table-striped table-dark mb-0 text-nowrap">
                            <thead>
                                <tr>
                                    <th><?= sort_link('Order Type', 'order_type', $sort, $direction) ?></th>
                                    <th><?= sort_link('Headliner', 'av_headliner', $sort, $direction) ?></th>
                                    <th><?= sort_link('Promoter', 'promoter_name', $sort, $direction) ?></th>
                                    <th><?= sort_link('Company', 'promoter_company', $sort, $direction) ?></th>
                                    <th><?= sort_link('Created', 'created_at', $sort, $direction) ?></th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td>
                                        <?php
                                        $type_labels = [
                                            'audio_video'   => 'Audio/Video',
                                            'static_motion' => 'Static/Motion',
                                            'other'         => 'Other',
                                        ];
                                        echo $type_labels[$order['order_type']] ?? htmlspecialchars($order['order_type']);
                                        ?>
                                    </td>
                                    <td><?= htmlspecialchars($order['headliner'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($order['promoter_name'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($order['promoter_company'] ?? '') ?></td>
                                    <td>
                                        <?php
                                        $dt = $order['created_at'] ?? null;
                                        echo $dt ? htmlspecialchars(date('m/d/Y', strtotime($dt))) : '';
                                        ?>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php
                                            // Map order_type to URL path
                                            $order_path = match($order['order_type']) {
                                                'audio_video' => 'av',
                                                'static_motion' => 'sm',
                                                default => 'av' // fallback
                                            };
                                            ?>
                                            <a href="<?= BASE_URL ?>/employee/orders/<?= $order_path ?>/show?id=<?= (int)$order['id'] ?>" class="btn btn-sm btn-info" title="View">
                                                <i class="fas fa-eye"></i>
                                                <span class="d-none d-md-inline">View</span>
                                            </a>
                                            <?php if (current_user_can('edit_orders')): ?>
                                                <a href="<?= BASE_URL ?>/employee/orders/<?= $order_path ?>/edit?id=<?= (int)$order['id'] ?>" class="btn btn-sm btn-primary" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                    <span class="d-none d-md-inline">Edit</span>
                                                </a>
                                            <?php endif; ?>
                                            <?php if (current_user_can('delete_orders')): ?>
                                                <a href="<?= BASE_URL ?>/employee/orders/<?= $order_path ?>/delete?id=<?= (int)$order['id'] ?>" class="btn btn-sm btn-danger" title="Delete">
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
                        <?php echo render_pagination($total_pages, $page, [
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
