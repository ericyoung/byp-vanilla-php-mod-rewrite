<?php
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';

$token = $_GET['token'] ?? '';
$message = '';

if ($token === '' || !ctype_xdigit($token) || strlen($token) !== 64) {
    $message = "❌ Invalid verification request.";
} else {
    $conn = db_connect();

    // Atomic update — sets verified + clears token in one step
    $update = $conn->prepare("
        UPDATE users
        SET is_verified = 1, verification_token = NULL
        WHERE verification_token = :token AND is_verified = 0
        LIMIT 1
    ");
    $update->execute(['token' => $token]);

    if ($update->rowCount() === 1) {
        $message = "✅ Email verified. You can now <a href='" . BASE_URL . "/auth/login'>login</a>.";
    } else {
        $message = "❌ Invalid or already used token.";
    }
}
?>

<?php require_once __DIR__ . '/../../includes/header.php'; ?>
<div class="container mt-5" style="max-width:500px;">
    <h2>Email Verification</h2>
    <div class="alert alert-info"><?= $message ?></div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
