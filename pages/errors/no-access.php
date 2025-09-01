<?php
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container mt-5 text-center">
    <h1 class="text-danger"><i class="fas fa-ban"></i> Access Denied</h1>
    <p class="lead">You do not have permission to view this page.</p>
    <a href="<?= BASE_URL ?>/" class="btn btn-primary mt-3">Return Home</a>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
?>
