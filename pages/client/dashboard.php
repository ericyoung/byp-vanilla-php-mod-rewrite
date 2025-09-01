<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/helpers.php';
require_once __DIR__ . '/../../includes/header.php';

if (!isset($_SESSION['user_id'])) {
    // Not logged in → show landing page or redirect to login
    header("Location: {$base_url}/auth/login");
    exit;
}

require_capability('client_role');

?>

<div class="container mt-5">
    <h1 class="mt-5"><i class="fas fa-home"></i> Client Dashboard</h1>
    <p class="lead">This is a starter template with Bootstrap, Font Awesome, and jQuery included.</p>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
