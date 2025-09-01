<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/roles.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php'; // for generate_csrf_token/validate_csrf_token

// Allow access if currently impersonating OR user has 'impersonate' capability
if (empty($_SESSION['original_user_id']) && !current_user_can('impersonate')) {
    require __DIR__ . '/../errors/no-access.php';
    exit;
}

$conn = db_connect();
$csrf_token = generate_csrf_token();

// ===== STOP IMPERSONATION =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['stop'])) {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) {
        die('Invalid CSRF token.');
    }

    if (!empty($_SESSION['original_user_id'])) {
        $_SESSION['user_id'] = $_SESSION['original_user_id'];
        unset($_SESSION['original_user_id']);
        unset($_SESSION['impersonated_user_full_name']); // ✅ clear the display name
        unset($_SESSION['impersonated_user_id']);

        // Reload admin session details
        $stmt = $conn->prepare("SELECT username, role FROM users WHERE id = :id");
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $admin = $stmt->fetch();

        $_SESSION['username']  = $admin['username'];
        $_SESSION['user_role'] = $admin['role'];
    }

    header("Location: {$base_url}/");
    exit;
}

// ===== START IMPERSONATION =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['user_id'])) {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) {
        die('Invalid CSRF token.');
    }

    $user_id = (int)$_POST['user_id'];

    // Prevent impersonating yourself
    if ($user_id === $_SESSION['user_id']) {
        die('❌ You cannot impersonate yourself.');
    }

    $stmt = $conn->prepare("SELECT id, username, role, full_name FROM users WHERE id = :id");
    $stmt->execute(['id' => $user_id]);
    $user = $stmt->fetch();

    if ($user) {
        if (empty($_SESSION['original_user_id'])) {
            $_SESSION['original_user_id'] = $_SESSION['user_id'];
        }

        $_SESSION['user_id']   = $user['id'];
        $_SESSION['username']  = $user['username'];
        $_SESSION['user_role'] = $user['role'];

        // ✅ store impersonated user display name for the button
        $_SESSION['impersonated_user_full_name'] = $user['full_name'];
        $_SESSION['impersonated_user_id'] = $user['id'];

        header("Location: {$base_url}/");
        exit;
    } else {
        die('❌ User not found.');
    }
}


// ===== USER LISTING =====
$page     = max((int)($_GET['page'] ?? 1), 1);
$per_page = 10;
$offset   = ($page - 1) * $per_page;

$total = $conn->query("SELECT COUNT(*) FROM users")->fetchColumn();

$stmt = $conn->prepare("
    SELECT id, username, email, role
      FROM users
     ORDER BY id ASC
     LIMIT :offset, :per_page
");
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->bindValue(':per_page', $per_page, PDO::PARAM_INT);
$stmt->execute();
$users = $stmt->fetchAll();
?>

<div class="container mt-5">
    <h2>Impersonate a User</h2><hr>

    <table class="table table-dark table-bordered">
        <thead>
            <tr>
                <th>ID</th><th>Username</th><th>Email</th><th>Role</th><th>Action</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
            <tr>
                <td><?= htmlspecialchars($u['id']) ?></td>
                <td><?= htmlspecialchars($u['username']) ?></td>
                <td><?= htmlspecialchars($u['email']) ?></td>
                <td><?= htmlspecialchars($u['role']) ?></td>
                <td>
                    <form method="post" action="">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES) ?>">
                        <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                        <button type="submit" class="btn btn-sm btn-primary">Impersonate</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <nav>
        <ul class="pagination justify-content-center">
            <?php for ($i = 1; $i <= ceil($total / $per_page); $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $i ?>"><?= $i ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>

    <?php if (!empty($_SESSION['original_user_id'])): ?>
        <div class="mt-4">
            <form method="post" action="">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES) ?>">
                <input type="hidden" name="stop" value="1">
                <button type="submit" class="btn btn-danger">
                    Stop Impersonating 
                    <?php
                    if (!empty($_SESSION['impersonated_user_full_name']) && !empty($_SESSION['impersonated_user_id'])) {
                        echo htmlspecialchars($_SESSION['impersonated_user_full_name'], ENT_QUOTES)
                           . ' (ID: ' . (int)$_SESSION['impersonated_user_id'] . ')';
                    } elseif (!empty($_SESSION['impersonated_user_full_name'])) {
                        echo htmlspecialchars($_SESSION['impersonated_user_full_name'], ENT_QUOTES);
                    }
                    ?>
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
