<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

$page_url = $_GET['page'] ?? '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user_name = trim($_POST['user_name'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if ($message) {
        $stmt = db_connect()->prepare("INSERT INTO feedback (user_name, message, page_url) VALUES (?, ?, ?)");
        $stmt->execute([$user_name, $message, $page_url]);
        $success = true;
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Leave Feedback</title>
    <link href="https://cdn.jsdelivr.net/npm/bootswatch@5.3.3/dist/<?= htmlspecialchars($_SESSION['user_skin'] ?? 'vapor') ?>/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-dark text-light p-4">

<?php if ($success): ?>
    <div class="alert alert-success mt-5">Thank you for your feedback!</div>
    <script>
        setTimeout(() => {
            window.close();
        }, 2000);
    </script>
<?php else: ?>
    <div class="container">

        <h3>Leave Feedback</h3>
        <form method="post">
            <div class="mb-3 mt-5">
                <label class="form-label">Page requiring feedback:</label><br>
                <span class="text-secondary"><?= htmlspecialchars($page_url) ?></span>
            </div>
            <div class="mb-3">
                <label class="form-label">Your Name <span class="text-danger">*</span></label>
                <input type="text" name="user_name" class="form-control" required autocomplete="off" value="<?= htmlspecialchars($_SESSION['user_full_name']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label">Your Feedback <span class="text-danger">*</span></label>
                <textarea name="message" class="form-control" rows="4" required autocomplete="off"></textarea>
            </div>
            <input type="hidden" name="page_url" value="<?= htmlspecialchars($page) ?>">
            <button type="submit" class="btn btn-primary"><i class="fas fa-paper-plane me-1"></i> Submit</button>
        </form>

    </div>
<?php endif; ?>

</body>
</html>
