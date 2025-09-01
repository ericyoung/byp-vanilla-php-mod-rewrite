<?php
require_once __DIR__ . '/../includes/header.php';

define('APP_INIT', true);

if (!isset($_SESSION['user_id'])) {
    // Not logged in → show landing page or redirect to login
    header("Location: {$base_url}/auth/login");
    exit;
}

// Redirect based on role
switch ($_SESSION['user_role'] ?? '') {
    case 'superadmin':
    case 'admin':
    case 'executive':
    case 'accounts':
    case 'audio':
    case 'video':
    case 'graphics':
    case 'delivery':
    case 'accounting':
        header("Location: {$base_url}/employee/dashboard");
        break;
    case 'client':
        header("Location: {$base_url}/client/dashboard");
        break;
}


?>

<div class="container mt-5">
    <h1 class="mt-5"><i class="fas fa-home"></i> Welcome</h1>
    <p class="lead">This is a starter template with Bootstrap, Font Awesome, and jQuery included.</p>
</div>

<?php
require_once __DIR__ . '/../includes/footer.php';
?>
