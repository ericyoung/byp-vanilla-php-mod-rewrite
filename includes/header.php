<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    if (headers_sent($f, $l)) {
        error_log("Headers already sent in $f on line $l");
    } else {
        session_start();
    }
}
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

// Allow pages to override title
$title = $page_title ?? 'BYP';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($title) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <!-- Bootswatch -->
    <link href="https://cdn.jsdelivr.net/npm/bootswatch@5.3.7/dist/<?= htmlspecialchars($_SESSION['user_skin'] ?? 'vapor') ?>/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
    <!-- Custom Styles -->
    <link href="<?= BASE_URL ?>/assets/css/styles.css" rel="stylesheet">
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark text-white fixed-top bg-primary">
        <div class="container-fluid">
            <a class="navbar-brand" href="<?= BASE_URL ?>/"><?= htmlspecialchars($title) ?></a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-lg-center w-100 justify-content-lg-end">
                    <?php if (!empty($_SESSION['user_id'])): ?>
                        <li class="nav-item dropdown ms-lg-3">
                            <a class="nav-link dropdown-toggle" href="#" id="profileDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                                <?= htmlspecialchars($_SESSION['user_full_name'] ?? '') ?>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="profileDropdown">
                                <li><a class="dropdown-item" href="<?= BASE_URL ?>/auth/profile"><i class="fas fa-user me-2"></i> Profile</a></li>
                                <li><a class="dropdown-item" href="<?= BASE_URL ?>/misc/help"><i class="fas fa-user me-2"></i> Help</a></li>
                                <li><a class="dropdown-item" href="#" onclick="openPlayer()"><i class="fas fa-play me-2"></i> Play Music</a></li>
                                <li>
                                    <a href="#" class="dropdown-item" onclick="openFeedbackPopup()">
                                        <i class="fas fa-comment-dots me-2"></i> Leave Feedback
                                    </a>
                                </li>

                                <?php if (!empty($_SESSION['user_role']) && $_SESSION['user_role'] === 'superadmin'): ?>
                                    <li><a class="dropdown-item" href="<?= BASE_URL ?>/auth/impersonate"><i class="fas fa-triangle-exclamation me-2"></i> Impersonate</a></li>
                                <?php endif; ?>

                                <?php if (!empty($_SESSION['original_user_id'])): ?>
                                    <li><a class="dropdown-item text-warning" href="<?= BASE_URL ?>/auth/impersonate?stop=1">
                                        <i class="fa-solid fa-user-xmark"></i> Stop Impersonating
                                    </a></li>
                                <?php endif; ?>

                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center"
                                       href="#"
                                       onclick="event.preventDefault(); document.getElementById('logoutForm').submit();">
                                        <i class="fas fa-right-from-bracket me-2"></i> Logout
                                    </a>
                                    <form id="logoutForm" action="<?= BASE_URL ?>/auth/logout" method="post" style="display:none;">
                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(generate_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                    </form>
                                </li>
                            </ul>
                        </li>
                    <?php else: ?>
                        <li class="nav-item ms-lg-3">
                            <a class="nav-link" href="<?= BASE_URL ?>/auth/login">Login</a>
                        </li>
                        <li class="nav-item ms-lg-2">
                            <a class="nav-link" href="<?= BASE_URL ?>/auth/register">Register</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
        <audio id="navbar-player" preload="auto"></audio>
    </nav>
