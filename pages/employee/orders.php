<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: {$base_url}/auth/login");
    exit;
}

define('ORDERS', true);

require_roles(['superadmin', 'admin', 'executive', 'accounts', 'audio', 'video', 'graphics', 'delivery', 'accounting']);

$page_title = 'Manage Orders';

$type = $_GET['type'] ?? null;
$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : null;

$conn = db_connect();
$csrf_token = generate_csrf_token();
?>

<div class="container-fluid bg-dark">
    <div class="row flex-nowrap min-vh-100">

        <!-- Sidebar (collapsible on small screens) -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_orders')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/orders" class="nav-link text-white"><i class="fas fa-shopping-cart fa-fw"></i> Orders</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <!-- Main content -->
        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Orders Menu
            </button>


        <!-- ADD ORDER -->
        <?php if ($type === 'add-audio-video' || $type === 'add-static-motion'):
            if (!current_user_can('create_orders')) require __DIR__ . '/../errors/no-access.php';
            $errors = [];
            $success = '';

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $csrf = $_POST['csrf_token'] ?? '';
                if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

                if($type == 'add-audio-video') {
                    $order_type = 'audio_video';
                    $started_by_user_id = $_SESSION['user_id'] ?? '';
                    $client_id = (int)($_POST['client_id'] ?? 0);
                    $company_id = (int)($_POST['company_id'] ?? 0);
                    $promoter_name = $_POST['promoter_name'] ?? '';
                    $promoter_company = $_POST['promoter_company'] ?? '';
                    $promoter_email = $_POST['promoter_email'] ?? '';
                    $promoter_phone = $_POST['promoter_phone'] ?? '';
                    $av_purchase_order = $_POST['av_purchase_order'] ?? '';
                    $av_audio_order = isset($_POST['av_audio_order']) ? 1 : 0;
                    $av_audio_order_rush = isset($_POST['av_audio_order_rush']) ? 1 : 0;
                    $av_audio_deadline_date = trim($_POST['av_audio_deadline_date'] ?? '');
                    $av_audio_deadline_date = $av_audio_deadline_date !== '' ? $av_audio_deadline_date : null;
                    $av_audio_require_approval = isset($_POST['av_audio_require_approval']) ? 1 : 0;
                    $av_video_order = isset($_POST['av_video_order']) ? 1 : 0;
                    $av_video_order_rush = isset($_POST['av_video_order_rush']) ? 1 : 0;
                    $av_video_deadline_date = trim($_POST['av_video_deadline_date'] ?? '');
                    $av_video_deadline_date = $av_video_deadline_date !== '' ? $av_video_deadline_date : null;
                    $av_video_require_approval = isset($_POST['av_video_require_approval']) ? 1 : 0;
                    $av_headliner = $_POST['av_headliner'] ?? '';
                    $av_support = $_POST['av_support'] ?? '';
                    $av_venue = $_POST['av_venue'] ?? '';
                    $av_venue_mention_the = isset($_POST['av_venue_mention_the']) ? 1 : 0;
                    $av_market = $_POST['av_market'] ?? '';
                    $av_event_dates = $_POST['av_event_dates'] ?? []; // array
                    $av_event_times = $_POST['av_event_times'] ?? []; // array
                    $av_custom_string_dates = $_POST['av_custom_string_dates'] ?? '';
                    $av_intro_line = $_POST['av_intro_line'] ?? '';
                    $av_outro_line = $_POST['av_outro_line'] ?? '';
                    $av_produced_by = $_POST['av_produced_by'] ?? '';
                    $av_audio_ids = $_POST['av_audio_ids'] ?? '';
                    $av_video_ids = $_POST['av_video_ids'] ?? '';
                    $av_required_logos = $_POST['av_required_logos'] ?? '';
                    $av_on_sale_day_time = $_POST['av_on_sale_day_time'] ?? '';
                    $av_mention_reserve_seats = $_POST['av_mention_reserve_seats'] ?? '';
                    $av_ticket_info_locations = $_POST['av_ticket_info_locations'] ?? '';
                    $av_custom_isci = $_POST['av_custom_isci'] ?? '';
                    $av_special_instructions = $_POST['av_special_instructions'] ?? '';
                    $av_comcast_delivery = isset($_POST['av_comcast_delivery']) ? 1 : 0;
                    $av_comcast_hd_delivery = isset($_POST['av_comcast_hd_delivery']) ? 1 : 0;
                    $av_comcast_sd_delivery = isset($_POST['av_comcast_sd_delivery']) ? 1 : 0;
                    $av_comcast_hd_station = $_POST['av_comcast_hd_station'] ?? '';
                    $av_comcast_hd_standard_overnight = isset($_POST['av_comcast_hd_standard_overnight']) ? 1 : 0;
                    $av_comcast_hd_one_hour = isset($_POST['av_comcast_hd_one_hour']) ? 1 : 0;
                    $av_comcast_hd_closed_caption = isset($_POST['av_comcast_hd_closed_caption']) ? 1 : 0;
                    $av_comcast_sd_station = $_POST['av_comcast_sd_station'] ?? '';
                    $av_comcast_sd_standard_overnight = isset($_POST['av_comcast_sd_standard_overnight']) ? 1 : 0;
                    $av_comcast_sd_one_hour = isset($_POST['av_comcast_sd_one_hour']) ? 1 : 0;
                    $av_comcast_sd_closed_caption = isset($_POST['av_comcast_sd_closed_caption']) ? 1 : 0;
                    $av_broadcast_link = isset($_POST['av_broadcast_link']) ? 1 : 0;
                    $av_broadcast_link_emails = $_POST['av_broadcast_link_emails'] ?? '';
                    $av_broadcast_custom_file_spec = $_POST['av_broadcast_custom_file_spec'] ?? '';
                    $av_web_dub = isset($_POST['av_web_dub']) ? 1 : 0;
                    $av_web_dub_emails = $_POST['av_web_dub_emails'] ?? '';
                    $av_web_dub_custom_file_spec = $_POST['av_web_dub_custom_file_spec'] ?? '';
                    $av_venue_files = isset($_POST['av_venue_files']) ? 1 : 0;
                    $av_venue_files_emails = $_POST['av_venue_files_emails'] ?? '';
                    $av_venue_files_custom_file_spec = $_POST['av_venue_files_custom_file_spec'] ?? '';
                    $audio_spots = [];
                    $audio_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                    foreach ($audio_rows as $index => $label) {
                        $field_name = 'audio_' . $index;
                        $audio_spots[$index] = isset($_POST[$field_name]) ? array_map('intval', $_POST[$field_name]) : [];
                    }
                    $audio_spots_json = json_encode($audio_spots);
                    $video_spots = [];
                    $video_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                    foreach ($video_rows as $index => $label) {
                        $field_name = 'video_' . $index;
                        $video_spots[$index] = isset($_POST[$field_name]) ? array_map('intval', $_POST[$field_name]) : [];
                    }
                    $video_spots_json = json_encode($video_spots);
                    $csrf = $_POST['csrf_token'] ?? '';

                    if ($client_id == 0 || $company_id == 0) $errors[] = "You must select a client.";
                    if (!$av_headliner) $errors[] = "Headliner is required.";
                    if (!$av_market) $errors[] = "Market is required.";
                    if (!$av_venue) $errors[] = "Venue is required.";
                    if (!$av_event_dates) $errors[] = "Event date is required.";

                    $av_event_dates = $_POST['av_event_dates'] ?? [];

                    $empty_dates = array_filter($av_event_dates, fn($d) => trim($d) === '');

                    if (count($av_event_dates) === 0 || count($empty_dates) > 0) {
                        $errors[] = "Event date is required.";
                    }

                    // Check for duplicates
                    $stmt = $conn->prepare("SELECT COUNT(*) FROM orders
                        WHERE order_type = 'audio_video'
                        AND av_headliner = :av_headliner
                        AND av_venue = :av_venue
                        AND av_market = :av_market
                        AND av_event_dates = :av_event_dates
                        AND revision_of_order_id IS NULL
                    ");
                    $stmt->execute([
                        'av_headliner' => $av_headliner,
                        'av_venue' => $av_venue,
                        'av_market' => $av_market,
                        'av_event_dates' => is_array($av_event_dates) ? json_encode($av_event_dates) : $av_event_dates
                    ]);
                    if ($stmt->fetchColumn() > 0) {
                        $errors[] = "An order already exists for this headliner, venue, market, and event dates.";
                    }

                    if (empty($errors)) {
                        $stmt = $conn->prepare("INSERT INTO orders (
                            order_type, client_id, company_id,
                            promoter_name, promoter_email, promoter_company, promoter_phone,
                            av_purchase_order,
                            av_audio_order, av_audio_order_rush, av_audio_deadline_date, av_audio_require_approval,
                            av_video_order, av_video_order_rush, av_video_deadline_date, av_video_require_approval,
                            av_headliner, av_support, av_venue, av_venue_mention_the, av_market, av_event_dates, av_event_times, av_custom_string_dates,
                            av_intro_line, av_outro_line, av_produced_by, av_audio_ids, av_video_ids, av_required_logos,
                            av_on_sale_day_time, av_mention_reserve_seats, av_ticket_info_locations,
                            av_custom_isci, av_special_instructions,
                            av_comcast_delivery, av_comcast_hd_delivery,
                            av_comcast_hd_station, av_comcast_hd_standard_overnight,
                            av_comcast_hd_one_hour, av_comcast_hd_closed_caption,
                            av_comcast_sd_delivery, av_comcast_sd_station,
                            av_comcast_sd_standard_overnight, av_comcast_sd_one_hour,
                            av_comcast_sd_closed_caption,
                            av_broadcast_link_emails, av_broadcast_custom_file_spec,
                            av_web_dub_emails, av_web_dub_custom_file_spec,
                            av_venue_files_emails, av_venue_files_custom_file_spec,
                            started_by_user_id, av_broadcast_link, av_web_dub, av_venue_files,
                            audio_spots_json, video_spots_json
                        ) VALUES (
                            :order_type, :client_id, :company_id,
                            :promoter_name, :promoter_email, :promoter_company, :promoter_phone,
                            :av_purchase_order,
                            :av_audio_order, :av_audio_order_rush, :av_audio_deadline_date, :av_audio_require_approval,
                            :av_video_order, :av_video_order_rush, :av_video_deadline_date, :av_video_require_approval,
                            :av_headliner, :av_support, :av_venue, :av_venue_mention_the, :av_market, :av_event_dates, :av_event_times, :av_custom_string_dates,
                            :av_intro_line, :av_outro_line, :av_produced_by, :av_audio_ids, :av_video_ids, :av_required_logos,
                            :av_on_sale_day_time, :av_mention_reserve_seats, :av_ticket_info_locations,
                            :av_custom_isci, :av_special_instructions,
                            :av_comcast_delivery, :av_comcast_hd_delivery,
                            :av_comcast_hd_station, :av_comcast_hd_standard_overnight,
                            :av_comcast_hd_one_hour, :av_comcast_hd_closed_caption,
                            :av_comcast_sd_delivery, :av_comcast_sd_station,
                            :av_comcast_sd_standard_overnight, :av_comcast_sd_one_hour,
                            :av_comcast_sd_closed_caption,
                            :av_broadcast_link_emails, :av_broadcast_custom_file_spec,
                            :av_web_dub_emails, :av_web_dub_custom_file_spec,
                            :av_venue_files_emails, :av_venue_files_custom_file_spec,
                            :started_by_user_id, :av_broadcast_link, :av_web_dub, :av_venue_files,
                            :audio_spots_json, :video_spots_json
                        )");


                        $stmt->execute([
                            'order_type' => $order_type,
                            'client_id' => $client_id,
                            'company_id' => $company_id,
                            'promoter_name' => $promoter_name,
                            'promoter_email' => $promoter_email,
                            'promoter_company' => $promoter_company,
                            'promoter_phone' => $promoter_phone,
                            'av_purchase_order' => $av_purchase_order,
                            'av_audio_order' => $av_audio_order,
                            'av_audio_order_rush' => $av_audio_order_rush,
                            'av_audio_deadline_date' => $av_audio_deadline_date,
                            'av_audio_require_approval' => $av_audio_require_approval,
                            'av_video_order' => $av_video_order,
                            'av_video_order_rush' => $av_video_order_rush,
                            'av_video_deadline_date' => $av_video_deadline_date,
                            'av_video_require_approval' => $av_video_require_approval,
                            'av_headliner' => $av_headliner,
                            'av_support' => $av_support,
                            'av_venue' => $av_venue,
                            'av_venue_mention_the' => $av_venue_mention_the,
                            'av_market' => $av_market,
                            'av_event_dates' => is_array($av_event_dates) ? json_encode($av_event_dates) : $av_event_dates,
                            'av_event_times' => is_array($av_event_times) ? json_encode($av_event_times) : $av_event_times,
                            'av_custom_string_dates' => $av_custom_string_dates,
                            'av_intro_line' => $av_intro_line,
                            'av_outro_line' => $av_outro_line,
                            'av_produced_by' => $av_produced_by,
                            'av_audio_ids' => $av_audio_ids,
                            'av_video_ids' => $av_video_ids,
                            'av_required_logos' => $av_required_logos,
                            'av_on_sale_day_time' => $av_on_sale_day_time,
                            'av_mention_reserve_seats' => $av_mention_reserve_seats,
                            'av_ticket_info_locations' => $av_ticket_info_locations,
                            'av_custom_isci' => $av_custom_isci,
                            'av_comcast_delivery' => $av_comcast_delivery,
                            'av_comcast_hd_delivery' => $av_comcast_hd_delivery,
                            'av_comcast_hd_station' => $av_comcast_hd_station,
                            'av_comcast_hd_standard_overnight' => $av_comcast_hd_standard_overnight,
                            'av_comcast_hd_one_hour' => $av_comcast_hd_one_hour,
                            'av_comcast_hd_closed_caption' => $av_comcast_hd_closed_caption,
                            'av_comcast_sd_delivery' => $av_comcast_sd_delivery,
                            'av_comcast_sd_station' => $av_comcast_sd_station,
                            'av_comcast_sd_standard_overnight' => $av_comcast_sd_standard_overnight,
                            'av_comcast_sd_one_hour' => $av_comcast_sd_one_hour,
                            'av_comcast_sd_closed_caption' => $av_comcast_sd_closed_caption,
                            'av_special_instructions' => $av_special_instructions,
                            'av_broadcast_link' => $av_broadcast_link,
                            'av_broadcast_link_emails' => $av_broadcast_link_emails,
                            'av_broadcast_custom_file_spec' => $av_broadcast_custom_file_spec,
                            'av_web_dub' => $av_web_dub,
                            'av_web_dub_emails' => $av_web_dub_emails,
                            'av_web_dub_custom_file_spec' => $av_web_dub_custom_file_spec,
                            'av_venue_files' => $av_venue_files,
                            'av_venue_files_emails' => $av_venue_files_emails,
                            'av_venue_files_custom_file_spec' => $av_venue_files_custom_file_spec,
                            'started_by_user_id' => $started_by_user_id,
                            'audio_spots_json' => $audio_spots_json,
                            'video_spots_json' => $video_spots_json
                        ]);
                        $new_order_id = $conn->lastInsertId();
                        $_SESSION['flash_success'] = "Audio/Video order added successfully.";
                        header("Location: {$base_url}/employee/orders?order_id={$new_order_id}&type=edit");
                        exit;
                    } else {
                        // static motion order
                    }
                }
            }
            ?><div class="row">
                <div class="col-12">
                    <div class="d-grid d-md-inline">
                        <a href="<?= BASE_URL ?>/employee/orders" class="btn btn-primary mb-2">
                            <i class="fas fa-arrow-left"></i> Back to List
                        </a>
                    </div>
                    <hr class="mt-2 mb-3">
                    <?php if($type == 'add-audio-video') { ?>
                        <h2 class="mt-3 text-light">New Audio/Video Order</h2>
                    <?php } else if($type == 'add-static-motion') { ?>
                        <h2 class="mt-3 text-light">New Static/Motion Order</h2>
                    <?php } ?>
                </div>
            </div>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form class="needs-validation p-4" method="post" novalidate>
                <?php
                if($type == 'add-audio-video') {
                    require __DIR__ . '/forms/_order_form_av.php';
                } else if($type == 'add-static-motion') {
                    require __DIR__ . '/forms/_order_form_sm.php';
                }
                ?>
                <button type="submit" class="btn btn-secondary btn-lg w-100 w-md-auto mb-5"><i class="fas fa-save me-2"></i> Start Order</button>
            </form>





        <?php elseif ($order_id && $type === 'edit'): ?>
            <?php
            if (!current_user_can('edit_orders')) require __DIR__ . '/../errors/no-access.php';
            $order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

            if ($order_id === 0) {
                echo '<div class="alert alert-danger">Missing or invalid order ID.</div>';
                exit;
            }

            $conn = db_connect();
            $stmt = $conn->prepare("SELECT orders.*, companies.company_name, users.full_name FROM orders
                INNER JOIN companies ON orders.company_id=companies.id
                INNER JOIN clients on clients.id=orders.client_id
                INNER JOIN users on users.id=clients.user_id
                WHERE orders.id = ?");
            $stmt->execute([$order_id]);
            $order = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$order) {
                echo '<div class="alert alert-danger">Order not found.</div>';
                exit;
            }

            // Extract fields to variables for the form
            extract($order);
            ?>
            <div class="row">
                <div class="col-12">
                    <div class="d-grid d-md-inline">
                        <a href="<?= BASE_URL ?>/employee/orders" class="btn btn-primary mb-2">
                            <i class="fas fa-arrow-left"></i> Back to List
                        </a>
                    </div>
                    <hr class="mt-2 mb-3">
                    <h2 class="mt-3">Editing Order for <?= htmlspecialchars($av_headliner ?? '') ?></h2>
                    <p>
                        <?= htmlspecialchars($av_venue ?? '') ?> - <?= htmlspecialchars($av_market ?? '') ?> - <?= htmlspecialchars($av_event_date ?? 'No date set') ?><br>
                        <?= htmlspecialchars($company_name ?? '') ?> - <?= htmlspecialchars($full_name ?? '') ?>
                    </p>

                </div>
            </div>



            <?php require __DIR__ . '/forms/_order_form_av.php'; ?>

            <!-- edit order code here -->





        <?php elseif ($order_id && $type === 'delete'): ?>
            <?php if (!current_user_can('delete_orders')) require __DIR__ . '/../errors/no-access.php'; ?>
            <div class="row">
                <div class="col-12">
                    <div class="d-grid d-md-inline">
                        <a href="<?= BASE_URL ?>/employee/orders" class="btn btn-primary mb-2">
                            <i class="fas fa-arrow-left"></i> Back to List
                        </a>
                    </div>
                    <hr class="mt-2 mb-3">
                    <h2 class="mt-3">Delete Order</h2>
                </div>
            </div>

            <!-- delete order code here -->




        <?php elseif ($order_id && is_null($type)): ?>
            <?php if (!current_user_can('view_orders')) require __DIR__ . '/../errors/no-access.php'; ?>
            <div class="row">
                <div class="col-12">
                    <div class="d-grid d-md-inline">
                        <a href="<?= BASE_URL ?>/employee/orders" class="btn btn-primary mb-2">
                            <i class="fas fa-arrow-left"></i> Back to List
                        </a>
                    </div>
                    <hr class="mt-2 mb-3">
                    <h2 class="mt-3">View Order</h2>
                </div>
            </div>

            <!-- view order code here -->




        <?php else: ?>
            <?php if (!current_user_can('view_orders')) require __DIR__ . '/../errors/no-access.php'; ?>
            <!-- Add New Order Button -->
            <?php if (is_null($type) && is_null($order_id) && current_user_can('create_orders')): ?>
                <div class="row">
                    <div class="col">
                        <a href="?type=add-audio-video" class="btn btn-primary mb-2 d-block d-md-inline-block mt-2">
                            <i class="fas fa-plus"></i> New Audio/Video Order
                        </a>
                        <a href="?type=add-static-motion" class="btn btn-info mb-2 d-block d-md-inline-block ms-0 ms-md-2 mt-2">
                            <i class="fas fa-plus"></i> New Static/Motion Order
                        </a>
                        <hr>
                    </div>
                </div>
            <?php endif; ?>
            <h2>Orders List</h2>

            <!-- list orders code here -->

        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/../../includes/footer.php';
