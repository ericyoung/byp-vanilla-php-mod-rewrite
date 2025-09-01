<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('create_orders');

$page_title = 'Add Audio/Video Order';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// get clients for form
$stmt = $conn->query("SELECT clients.id as client_id, companies.id as company_id, users.full_name, users.email, users.primary_phone, companies.company_name
    FROM users INNER JOIN clients on clients.user_id=users.id INNER JOIN companies on companies.id=clients.company_id
    WHERE users.role = 'client' or users.role = 'client_admin' ORDER BY users.full_name ASC");
$clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// get settings for form
$stmt = $conn->query("SELECT setting_key, setting_value FROM settings
    WHERE setting_key IN ('invoice_cost_av_order', 'av_rush_audio_order', 'av_rush_video_order')");
$settings = [
    'invoice_cost_av_order' => null,
    'av_rush_audio_order' => null,
    'av_rush_video_order' => null,
];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// get form invoice costs
$rush_audio_order = number_format((float)$settings['av_rush_audio_order'], 2);
$rush_video_order = number_format((float)$settings['av_rush_video_order'], 2);

// get tours for form
$stmt = $conn->query("
  SELECT
    t.id  AS tour_id,
    t.tour_name AS tour_name,
    t.intro_line AS intro_line,
    t.outro_line AS outro_line,
    t.produced_by AS produced_by,
    COALESCE(
      GROUP_CONCAT(DISTINCT CASE WHEN ta.headliner = 1 THEN a.artist_name END
                   ORDER BY a.artist_name SEPARATOR ', '),
      ''
    ) AS headliner,
    COALESCE(
      GROUP_CONCAT(DISTINCT CASE WHEN ta.headliner = 0 THEN a.artist_name END
                   ORDER BY a.artist_name SEPARATOR ', '),
      ''
    ) AS support
  FROM tours AS t
  LEFT JOIN tours_artists AS ta
    ON ta.tour_id = t.id
  LEFT JOIN artists AS a
    ON a.id = ta.artist_id
  GROUP BY
    t.id, t.tour_name, t.intro_line, t.outro_line, t.produced_by
  ORDER BY t.tour_name;
");
$tours = $stmt->fetchAll(PDO::FETCH_ASSOC);


// get artists for form
$stmt = $conn->query("SELECT id, artist_name FROM artists WHERE enabled=1 ORDER BY artist_name ASC");
$artists = $stmt->fetchAll(PDO::FETCH_ASSOC);


// get venues for form
$stmt = $conn->query("SELECT DISTINCT * FROM venues WHERE enabled=1 ORDER BY venue_name ASC");
$venues = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Initialize spots JSON for new orders
$audio_spots_json = null;
$video_spots_json = null;

/**
 * Handle POST for normalized schema: orders + orders_audio_video
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = 'Invalid CSRF token.';

    // Parent (orders)
    $order_type     = 'audio_video';
    $company_id     = (int)($_POST['company_id']     ?? 0);
    $client_id      = (int)($_POST['client_id']      ?? 0);
    $account_rep_id = (int)($_POST['account_rep_id'] ?? 0);
    $revision_id    = isset($_POST['revision_of_order_id']) && $_POST['revision_of_order_id'] !== ''
                        ? (int)$_POST['revision_of_order_id'] : null;

    // Child (orders_audio_video) required
    $headliner           = trim($_POST['headliner']           ?? '');
    $venue               = trim($_POST['venue']               ?? '');
    $market              = trim($_POST['market']              ?? '');
    $event_dates_in      = $_POST['event_dates']              ?? '';
    $custom_string_dates = trim($_POST['custom_string_dates'] ?? '');
    $tour_id             = (int)($_POST['tour_id']      ?? 0);
    $venue_id            = (int)($_POST['venue_id']      ?? 0);

    // Optional child
    $promoter_name    = trim($_POST['promoter_name']    ?? '');
    $promoter_company = trim($_POST['promoter_company'] ?? '');
    $promoter_email   = trim($_POST['promoter_email']   ?? '');
    $promoter_phone   = trim($_POST['promoter_phone']   ?? '');
    $event_times_in   = $_POST['event_times']           ?? '';
    $notes            = trim($_POST['notes']            ?? '');
    $enabled          = isset($_POST['enabled']) ? 1 : 1;

    // Coerce arrays → JSON (safe if strings too)
    $event_dates = is_array($event_dates_in) ? json_encode(array_values($event_dates_in)) : (string)$event_dates_in;
    $event_times = is_array($event_times_in) ? json_encode(array_values($event_times_in)) : (string)$event_times_in;

    if ($company_id <= 0)     $errors[] = 'Company is required.';
    if ($client_id <= 0)      $errors[] = 'Client is required.';
    // if ($account_rep_id <= 0) $errors[] = 'Account rep is required.';
    if ($headliner === '')    $errors[] = 'Headliner is required.';
    if ($venue === '')        $errors[] = 'Venue is required.';
    if ($market === '')       $errors[] = 'Market is required.';
    if ($event_dates === '')  $errors[] = 'Event dates are required.';
    if ($custom_string_dates === '') $errors[] = 'Custom string dates are required.';

    if (!$errors) {
        try {
            $conn->beginTransaction();

            // 1) orders
            $stmt = $conn->prepare("
                INSERT INTO orders (order_type, revision_of_order_id, company_id, client_id, account_rep_id, enabled)
                VALUES (:order_type, :revision_of_order_id, :company_id, :client_id, :account_rep_id, :enabled)
            ");
            $stmt->execute([
                'order_type'           => $order_type,
                'revision_of_order_id' => $revision_id,
                'company_id'           => $company_id,
                'client_id'            => $client_id,
                'account_rep_id'       => $account_rep_id,
                'enabled'              => 1, // New orders are enabled by default
            ]);
            $order_id = (int)$conn->lastInsertId();

            // 2) orders_audio_video
            $stmt = $conn->prepare("
                INSERT INTO orders_audio_video (
                    order_id,
                    promoter_name, promoter_company, promoter_email, promoter_phone,
                    headliner, support, venue, venue_mention_the, market,
                    event_dates, event_times, custom_string_dates,
                    intro_line, outro_line, produced_by, audio_ids, video_ids, required_logos,
                    on_sale_day_time, mention_reserve_seats, ticket_info_locations,
                    custom_isci, special_instructions,
                    audio_order, audio_order_rush, audio_deadline_date, audio_require_approval,
                    video_order, video_order_rush, video_deadline_date, video_require_approval,
                    comcast_delivery, comcast_hd_delivery, comcast_hd_station, comcast_hd_standard_overnight, comcast_hd_one_hour, comcast_hd_closed_caption,
                    comcast_sd_delivery, comcast_sd_station, comcast_sd_standard_overnight, comcast_sd_one_hour, comcast_sd_closed_caption,
                    broadcast_link, broadcast_link_emails, broadcast_custom_file_spec,
                    web_dub, web_dub_emails, web_dub_custom_file_spec,
                    venue_files, venue_files_emails, venue_files_custom_file_spec,
                    audio_spots_json, video_spots_json,
                    notes, tour_id, venue_id
                ) VALUES (
                    :order_id,
                    :promoter_name, :promoter_company, :promoter_email, :promoter_phone,
                    :headliner, :support, :venue, :venue_mention_the, :market,
                    :event_dates, :event_times, :custom_string_dates,
                    :intro_line, :outro_line, :produced_by, :audio_ids, :video_ids, :required_logos,
                    :on_sale_day_time, :mention_reserve_seats, :ticket_info_locations,
                    :custom_isci, :special_instructions,
                    :audio_order, :audio_order_rush, :audio_deadline_date, :audio_require_approval,
                    :video_order, :video_order_rush, :video_deadline_date, :video_require_approval,
                    :comcast_delivery, :comcast_hd_delivery, :comcast_hd_station, :comcast_hd_standard_overnight, :comcast_hd_one_hour, :comcast_hd_closed_caption,
                    :comcast_sd_delivery, :comcast_sd_station, :comcast_sd_standard_overnight, :comcast_sd_one_hour, :comcast_sd_closed_caption,
                    :broadcast_link, :broadcast_link_emails, :broadcast_custom_file_spec,
                    :web_dub, :web_dub_emails, :web_dub_custom_file_spec,
                    :venue_files, :venue_files_emails, :venue_files_custom_file_spec,
                    :audio_spots_json, :video_spots_json,
                    :notes, :tour_id, :venue_id
                )
            ");
            $stmt->execute([
                'order_id' => $order_id,

                'promoter_name'    => $promoter_name,
                'promoter_company' => $promoter_company,
                'promoter_email'   => $promoter_email,
                'promoter_phone'   => $promoter_phone,

                'headliner'        => $headliner,
                'support'          => trim($_POST['support'] ?? ''),
                'venue'            => $venue,
                'venue_mention_the'=> isset($_POST['venue_mention_the']) ? 1 : 0,
                'market'           => $market,

                'event_dates'         => $event_dates,
                'event_times'         => $event_times,
                'custom_string_dates' => $custom_string_dates,

                'intro_line'  => trim($_POST['intro_line']  ?? ''),
                'outro_line'  => trim($_POST['outro_line']  ?? ''),
                'produced_by' => trim($_POST['produced_by'] ?? ''),
                'audio_ids'   => trim($_POST['audio_ids']   ?? ''),
                'video_ids'   => trim($_POST['video_ids']   ?? ''),
                'required_logos' => trim($_POST['required_logos'] ?? ''),

                'on_sale_day_time'      => trim($_POST['on_sale_day_time'] ?? ''),
                'mention_reserve_seats' => in_array(($_POST['mention_reserve_seats'] ?? 'no'), ['yes','no'], true) ? $_POST['mention_reserve_seats'] : 'no',
                'ticket_info_locations' => trim($_POST['ticket_info_locations'] ?? ''),

                'custom_isci'          => trim($_POST['custom_isci']          ?? ''),
                'special_instructions' => trim($_POST['special_instructions'] ?? ''),

                'audio_order'          => isset($_POST['audio_order']) ? 1 : 0,
                'audio_order_rush'     => isset($_POST['audio_order_rush']) ? 1 : 0,
                'audio_deadline_date'  => !empty($_POST['audio_deadline_date']) ? $_POST['audio_deadline_date'] : null,
                'audio_require_approval' => isset($_POST['audio_require_approval']) ? 1 : 0,
                
                'video_order'          => isset($_POST['video_order']) ? 1 : 0,
                'video_order_rush'     => isset($_POST['video_order_rush']) ? 1 : 0,
                'video_deadline_date'  => !empty($_POST['video_deadline_date']) ? $_POST['video_deadline_date'] : null,
                'video_require_approval' => isset($_POST['video_require_approval']) ? 1 : 0,

                'comcast_delivery'            => isset($_POST['comcast_delivery']) ? 1 : 0,
                'comcast_hd_delivery'         => isset($_POST['comcast_hd_delivery']) ? 1 : 0,
                'comcast_hd_station'          => trim($_POST['comcast_hd_station'] ?? ''),
                'comcast_hd_standard_overnight'=> isset($_POST['comcast_hd_standard_overnight']) ? 1 : 0,
                'comcast_hd_one_hour'         => isset($_POST['comcast_hd_one_hour']) ? 1 : 0,
                'comcast_hd_closed_caption'   => isset($_POST['comcast_hd_closed_caption']) ? 1 : 0,

                'comcast_sd_delivery'         => isset($_POST['comcast_sd_delivery']) ? 1 : 0,
                'comcast_sd_station'          => trim($_POST['comcast_sd_station'] ?? ''),
                'comcast_sd_standard_overnight'=> isset($_POST['comcast_sd_standard_overnight']) ? 1 : 0,
                'comcast_sd_one_hour'         => isset($_POST['comcast_sd_one_hour']) ? 1 : 0,
                'comcast_sd_closed_caption'   => isset($_POST['comcast_sd_closed_caption']) ? 1 : 0,

                'broadcast_link'              => isset($_POST['broadcast_link']) ? 1 : 0,
                'broadcast_link_emails'       => trim($_POST['broadcast_link_emails'] ?? ''),
                'broadcast_custom_file_spec'  => trim($_POST['broadcast_custom_file_spec'] ?? ''),

                'web_dub'                     => isset($_POST['web_dub']) ? 1 : 0,
                'web_dub_emails'              => trim($_POST['web_dub_emails'] ?? ''),
                'web_dub_custom_file_spec'    => trim($_POST['web_dub_custom_file_spec'] ?? ''),

                'venue_files'                 => isset($_POST['venue_files']) ? 1 : 0,
                'venue_files_emails'          => trim($_POST['venue_files_emails'] ?? ''),
                'venue_files_custom_file_spec'=> trim($_POST['venue_files_custom_file_spec'] ?? ''),

                'audio_spots_json' => isset($_POST['audio_spots_json']) ? (string)$_POST['audio_spots_json'] : null,
                'video_spots_json' => isset($_POST['video_spots_json']) ? (string)$_POST['video_spots_json'] : null,

                'notes'   => $notes,

                'tour_id' => $tour_id,
                'venue_id' => $venue_id
            ]);

            $conn->commit();
            $_SESSION['flash_success'] = "✅ Audio/Video order created.";
            header("Location: " . BASE_URL . "/employee/orders/av/edit?id=" . $order_id);
            exit;
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            $errors[] = 'Failed to create order. Please try again.';
            // $errors[] = $e->getMessage(); // uncomment during dev if needed
        }
    }
    
    // If there were validation errors, preserve the submitted spots JSON data
    if (!empty($errors) && isset($_POST['audio_spots_json'])) {
        $audio_spots_json = $_POST['audio_spots_json'];
    }
    if (!empty($errors) && isset($_POST['video_spots_json'])) {
        $video_spots_json = $_POST['video_spots_json'];
    }
}

// BEGIN HTML OUTPUT
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar (collapsible on small screens) -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item">
                        <a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white">
                            <i class="fas fa-home fa-fw"></i> Dashboard
                        </a>
                    </li>
                    <?php if (current_user_can('view_orders')): ?>
                        <li class="nav-item">
                            <a href="<?= BASE_URL ?>/employee/orders/list" class="nav-link text-white">
                                <i class="fas fa-route fa-fw"></i> Orders
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <!-- Main -->
        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Orders Menu
            </button>

            <div class="mb-4">

                <?php if (!empty($_SESSION['flash_success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['flash_success'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_success']); ?>
                <?php endif; ?>

                <?php if (!empty($_SESSION['flash_error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <?= htmlspecialchars($_SESSION['flash_error'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                    <?php unset($_SESSION['flash_error']); ?>
                <?php endif; ?>

                <div class="row">
                    <div class="col-12">
                        <div class="d-grid d-md-inline">
                            <a href="<?= BASE_URL ?>/employee/orders/list" class="btn btn-primary mt-3 mb-4">
                                <i class="fas fa-arrow-left"></i> Back to List
                            </a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">Add Audio/Video Order</h2>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            <?php foreach ($errors as $e): ?>
                                <li><?= htmlspecialchars($e) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

            </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
                <!-- Form shell (add fields later) -->
                <form  id="audio-video-order-form" method="post" class="rounded needs-validation" novalidate>
                    <input type="hidden" name="revision_of_order_id" value="<?= htmlspecialchars($revision_of_order_id ?? '') ?>">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                    <input type="hidden" name="audio_spots_json" id="audio_spots_json" value="">
                    <input type="hidden" name="video_spots_json" id="video_spots_json" value="">


                    <div class="order-section">

                      <!-- 1. Promoter Information -->
                      <div class="card mb-4 bg-dark text-white">
                        <div class="card-header bg-primary">
                            <h4 class="mb-0">1. Promoter Information</h4>
                        </div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6 col-12">
                                    <!-- Hidden IDs (used when you choose from the modal) -->
                                    <input type="hidden" name="client_id"  value="<?= htmlspecialchars($client_id ?? '') ?>">
                                    <input type="hidden" name="company_id" value="<?= htmlspecialchars($company_id ?? '') ?>">

                                    <div class="mb-3">
                                        <label class="form-label">Promoter Name</label>
                                        <input type="text" name="promoter_name" class="form-control"
                                               value="<?= htmlspecialchars($promoter_name ?? '') ?>" autocomplete="off">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Promoter Company</label>
                                        <input type="text" name="promoter_company" class="form-control"
                                               value="<?= htmlspecialchars($promoter_company ?? '') ?>" autocomplete="off">
                                    </div>
                                </div>
                                <div class="col-md-6 col-12">
                                    <div class="mb-3">
                                        <label class="form-label">Promoter Email</label>
                                        <input type="email" name="promoter_email" class="form-control"
                                               value="<?= htmlspecialchars($promoter_email ?? '') ?>" autocomplete="off">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Promoter Phone</label>
                                        <input type="text" name="promoter_phone" class="form-control"
                                               value="<?= htmlspecialchars($promoter_phone ?? '') ?>"
                                               autocomplete="off"
                                               pattern="^[\+]?[1-9][\d]{0,15}$|^[\(]?[\d]{3}[\)]?[\s\-\.]?[\d]{3}[\s\-\.]?[\d]{4}$">
                                    </div>
                                </div>

                                <div class="col-md-12 col-12 d-flex align-items-center gap-2">
                                    <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#clientModal">
                                        <i class="fas fa-search"></i> Search for Client
                                    </button>
                                    <button type="button" id="clearClientLink" class="btn btn-outline-secondary mb-3 d-none">
                                        Unlink client
                                    </button>
                                    <span id="clientLinkBadge" class="badge bg-info mb-3 d-none">Linked to client</span>
                                </div>
                            </div>
                        </div>
                      </div>


                        <!-- Order Details -->
                        <div class="card mb-4 bg-dark text-white">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">2. Order Details</h5>
                            </div>
                            <div class="card-body bg-dark text-white">
                                <div class="row g-3">
                                    <div class="col-md-6 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Purchase Order #</label>
                                            <input type="text" name="purchase_order" autocomplete="off" class="form-control" value="<?= htmlspecialchars($purchase_order ?? '') ?>" pattern="^[A-Za-z0-9\s\-_]+$">
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-12"><div class="mb-3"></div></div>

                                    <!-- Left Column -->
                                    <div class="col-md-6 col-12">
                                        <!-- Audio Order + RUSH -->
                                        <div class="mb-3 d-flex flex-column flex-sm-row align-items-start">
                                            <div class="form-check form-switch me-sm-4">
                                                <input class="form-check-input" type="checkbox" value="1" id="audio_order" name="audio_order">
                                                <label class="form-check-label ms-2" for="audio_order">
                                                    Audio Order
                                                </label>
                                            </div>
                                            <div class="form-check form-switch mt-2 mt-sm-0">
                                                <input class="form-check-input" type="checkbox" value="1" id="audio_order_rush" name="audio_order_rush" data-invoice-cost="<?= $rush_audio_order ?>">
                                                <label class="form-check-label ms-2 text-danger" for="audio_order_rush">
                                                    RUSH Order ($<?= $rush_audio_order ?>)
                                                </label>
                                            </div>
                                        </div>

                                        <!-- Deadline Date -->
                                        <div class="mb-3">
                                            <label class="form-label" id="audio_order_received_by_label">Audio must be received by</label>
                                            <input
                                                type="date"
                                                name="audio_deadline_date"
                                                class="form-control"
                                                style="max-width: 16rem;"
                                                value="<?= htmlspecialchars($audio_deadline_date ?? '') ?>"
                                            >
                                        </div>

                                        <!-- Approval Switch -->
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" value="1" id="audio_require_approval" name="audio_require_approval">
                                            <label class="form-check-label ms-2" for="audio_require_approval">
                                                Do not ship audio without approval
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Right Column -->
                                    <div class="col-md-6 col-12">
                                        <!-- Video Order + RUSH -->
                                        <div class="mb-3 d-flex flex-column flex-sm-row align-items-start">
                                            <div class="form-check form-switch me-sm-4">
                                                <input class="form-check-input" type="checkbox" value="1" id="video_order" name="video_order">
                                                <label class="form-check-label ms-2" for="video_order">
                                                    Video Order
                                                </label>
                                            </div>
                                            <div class="form-check form-switch mt-2 mt-sm-0">
                                                <input class="form-check-input" type="checkbox" value="1" id="video_order_rush" name="video_order_rush" data-invoice-cost="<?= $rush_video_order ?>">
                                                <label class="form-check-label ms-2 text-danger" for="video_order_rush">
                                                    RUSH Order ($<?= $rush_video_order ?>)
                                                </label>
                                            </div>
                                        </div>

                                        <!-- Deadline Date -->
                                        <div class="mb-3">
                                            <label class="form-label" id="video_order_received_by_label">Video must be received by</label>
                                            <input
                                                type="date"
                                                name="video_deadline_date"
                                                class="form-control"
                                                style="max-width: 16rem;"
                                                value="<?= htmlspecialchars($video_deadline_date ?? '') ?>"
                                            >
                                        </div>

                                        <!-- Approval Switch -->
                                        <div class="form-check form-switch mb-3">
                                            <input class="form-check-input" type="checkbox" value="1" id="video_require_approval" name="video_require_approval">
                                            <label class="form-check-label ms-2" for="video_require_approval">
                                                Do not ship video without approval
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>




                        <!-- Event Info -->
                        <div class="card mb-4 bg-dark text-white">
                            <input type="hidden" name="tour_id" id="tour_id" value="<?= htmlspecialchars($tour_id ?? '') ?>">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">3. Event Information</h5>
                            </div>
                            <div class="card-body bg-dark text-white">
                                <div class="row g-3 mt-2">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">
                                            <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#tourModal">
                                                <i class="fas fa-search"></i> Tour Lookup
                                            </button>

                                            <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#artistModal">
                                                <i class="fas fa-search"></i> Artist Lookup
                                            </button>

                                            <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#venueModal">
                                                <i class="fas fa-search"></i> Venue Lookup
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-2">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">

                                          <label class="form-label">
                                            Tour/Event/Headliner <span class="text-danger">*</span>
                                            <button
                                                type="button"
                                                id="unlinkTourBtn"
                                                class="btn btn-sm btn-outline-warning ms-2 <?= empty($tour_id) ? 'd-none' : '' ?>">
                                                Unlink Tour
                                            </button>
                                          </label>
                                          <textarea autocomplete="off" name="headliner" id="headliner" rows="3" cols="50" required class="form-control">
                                            <?= htmlspecialchars($headliner ?? '') ?>
                                          </textarea>

                                            <div class="invalid-feedback">
                                                Headliner is required
                                             </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">Support</label><br>
                                            <textarea autocomplete="off" name="support" id="support" rows="3" cols="50" class="form-control"><?= htmlspecialchars($support ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <!-- Venue -->
                                    <div class="col-md-8 col-12">
                                      <div class="mb-12">
                                        <div class="d-flex align-items-center gap-2 mb-2">
                                          <label class="form-label mb-0" for="venue_input">
                                            Venue <span class="text-danger">*</span>
                                          </label>
                                          <button
                                            type="button"
                                            id="unlinkVenueBtn"
                                            class="btn btn-sm btn-outline-warning <?= empty($venue_id) ? 'd-none' : '' ?>">
                                            Unlink Venue
                                          </button>
                                        </div>

                                        <input type="hidden" name="venue_id" id="venue_id" value="<?= htmlspecialchars($venue_id ?? '') ?>">

                                        <input
                                          type="text"
                                          id="venue_input"
                                          autocomplete="off"
                                          name="venue"
                                          class="form-control"
                                          value="<?= htmlspecialchars($venue ?? '') ?>"
                                          required
                                        >
                                        <div class="invalid-feedback">Venue is required</div>
                                      </div>
                                    </div>


                                    <div class="col-md-4 col-12">
                                        <div class="mb-12 mt-3"><br>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" role="switch" type="checkbox" value="1" id="venue_mention_the" name="venue_mention_the">
                                                <label class="form-check-label mx-2" for="venue_mention_the">
                                                    Mention <span class="text-secondary">"THE"</span> in Venue Name
                                                </label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-md-8 col-12">
                                            <div class="mb-12">
                                                <label class="form-label">City/Market <span class="text-danger">*</span></label><br>
                                                <input type="text" autocomplete="off" name="market" class="form-control" value="<?= htmlspecialchars($market ?? '') ?>" required>
                                                <div class="invalid-feedback">
                                                    City/Market is required
                                                 </div>
                                            </div>
                                        </div>
                                    </div>



                                    <?php
                                    $event_dates = $_POST['event_dates'] ?? [''];
                                    $event_times = $_POST['event_times'] ?? [''];

                                    if (!is_array($event_dates)) $event_dates = [''];
                                    if (!is_array($event_times)) $event_times = [''];

                                    $max = max(count($event_dates), count($event_times));
                                    ?>

                                    <div id="event-dates-container" class="row g-3 bg-dark rounded">
                                        <?php for ($i = 0; $i < $max; $i++): ?>
                                            <div class="event-date-block col-md-8">
                                                <div class="row g-3 align-items-end">
                                                    <div class="col-md-4 col-12">
                                                        <label class="form-label">Event Date <span class="text-danger">*</span></label>
                                                        <input type="date" name="event_dates[]"
                                                               class="form-control"
                                                               value="<?= htmlspecialchars($event_dates[$i] ?? '') ?>"
                                                               required>
                                                    </div>
                                                    <div class="col-md-6 col-12">
                                                        <label class="form-label">Event Time/s</label>
                                                        <input type="text"
                                                               name="event_times[]"
                                                               class="form-control"
                                                               value="<?= htmlspecialchars($event_times[$i] ?? '') ?>"
                                                               data-bs-toggle="tooltip"
                                                               title="Times can be separated by commas">
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endfor; ?>
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-md-2 col-12">
                                            <div class="mb-12">
                                                <button type="button" id="add-more-dates" class="btn btn-outline-primary mb-3">Add more dates</button>
                                            </div>
                                        </div>
                                        <div class="col-md-12 col-12">
                                            <div class="mb-12"><hr></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-2">
                                    <div class="col-md-8 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">Custom string of dates</label><br><small class="text-primary">Type residency or other custom dates</small>
                                            <textarea name="custom_string_dates" rows="3" cols="50" class="form-control mt-2" placeholder="Example: Two shows every Friday in July, at 5pm and 8pm"><?= htmlspecialchars($custom_string_dates ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Local Copy -->
                        <div class="card mb-4 bg-dark text-white">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">4. Local Copy</h5>
                            </div>
                            <div class="card-body bg-dark text-white">
                                <div class="row g-3 mt-2">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">Intro Line</label><br>
                                            <textarea name="intro_line" rows="3" cols="50" class="form-control"><?= htmlspecialchars($intro_line ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">Outro Line</label><br>
                                            <textarea name="outro_line" rows="3" cols="50" class="form-control"><?= htmlspecialchars($outro_line ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">Produced By</label><br>
                                            <textarea name="produced_by" rows="3" cols="50" class="form-control"><?= htmlspecialchars($produced_by ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12 mt-3">
                                            <div class="alert alert-primary">
                                                Please type out exactly how you want your station mentioned. If you include a "." (point) in the station ID "point" will be said.
                                            </div>
                                        </div>
                                        <div class="mb-12">
                                            <div class="row g-3">
                                                <div class="col-md-6 col-12">
                                                    <div class="mb-12">
                                                        <label class="form-label">Audio IDs</label><br>
                                                        <textarea name="audio_ids" rows="3" cols="50" class="form-control"><?= htmlspecialchars($audio_ids ?? '') ?></textarea>
                                                    </div>
                                                </div>
                                                <div class="col-md-6 col-12">
                                                    <div class="mb-12">
                                                        <label class="form-label">Video IDs</label><br>
                                                        <textarea name="video_ids" rows="3" cols="50" class="form-control"><?= htmlspecialchars($video_ids ?? '') ?></textarea>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">List all logos required (send to AE)</label><br>
                                            <input type="text" name="required_logos" class="form-control" value="<?= htmlspecialchars($required_logos ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Ticket Info -->
                        <div class="card mb-4 bg-dark text-white">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">5. Ticket Information</h5>
                            </div>
                            <div class="card-body bg-dark text-white">
                                <div class="row g-3">
                                    <div class="col-md-6 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">On Sale Day/Time</label>
                                            <input type="text" name="on_sale_day_time" autocomplete="off" class="form-control" value="<?= htmlspecialchars($on_sale_day_time ?? '') ?>">
                                            <div id="inputHelp" class="form-text">Only list date if required. Otherwise, only day and time will be mentioned in pre-sale spot.</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-12">
                                        <div class="mb-3 mx-4">
                                            <label class="form-label">Mention Reserve Seats</label><br>
                                            <?php // Default to "no" if not set
                                            $mention_reserve_seats = $mention_reserve_seats ?? 'no';
                                            ?>
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="mention_reserve_seats" id="mention_yes" value="yes" required <?= $mention_reserve_seats === 'yes' ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="mention_yes">Yes</label>
                                            </div>

                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="radio" name="mention_reserve_seats" id="mention_no" value="no" <?= $mention_reserve_seats === 'no' ? 'checked' : '' ?>>
                                                <label class="form-check-label" for="mention_no">No</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-12 mt-3">
                                        <div class="alert alert-primary">
                                            NOTE:  :30, :15, :10 spots have limited time for ticket information
                                        </div>
                                    </div>
                                    <div class="row g-3 mt-1">
                                        <div class="col-md-12 col-12">
                                            <div class="mb-12">
                                                <label class="form-label">Ticket Information/Locations</label><br>
                                                <textarea name="ticket_info_locations" rows="3" cols="50" class="form-control"><?= htmlspecialchars($ticket_info_locations ?? '') ?></textarea>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Spot Info -->
                        <div class="card mb-4 bg-dark text-white">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">6. Spot Information</h5>
                            </div>
                            <div class="card-body bg-dark text-white">
                                <div class="row g-3">
                                    <div class="col-md-12 col-12 mb-12 mt-3">
                                        <div class="alert alert-primary">
                                            :10's and :15's spots may not be available for all tours. At least one spot must be selected.
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3">

                                    <div class="col-md-6 text-center col-12">
                                        <div class="card border-primary mb-3" >
                                          <div class="card-header">AUDIO</div>
                                          <div class="card-body">

                                              <?php
                                                // Decode JSON into PHP array
                                                $audio_spots = json_decode($audio_spots_json ?? '[]', true);

                                                // Define your rows and timings
                                                $audio_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                                                $timings = [60, 30, 15, 10];
                                                ?>

                                                <p class="card-text">
                                                    <?php foreach ($audio_rows as $index => $label): ?>
                                                        <div class="mb-3">
                                                            <label class="form-label d-block mb-2"><?= htmlspecialchars($label) ?></label>
                                                            <?php foreach ($timings as $time): ?>
                                                                <?php
                                                                $isChecked = !empty($audio_spots[$index]) && in_array($time, $audio_spots[$index]);
                                                                ?>
                                                                <input type="checkbox"
                                                                       class="btn-check audio-check"
                                                                       name="audio_<?= $index ?>[]"
                                                                       id="audio_<?= $index ?>_<?= $time ?>"
                                                                       value="<?= $time ?>"
                                                                       <?= $isChecked ? 'checked' : '' ?>>
                                                                <label class="btn btn-outline-primary mb-1" for="audio_<?= $index ?>_<?= $time ?>"><?= $time ?></label>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </p>

                                          </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6 col-12 text-center">
                                        <div class="card border-secondary mb-3">
                                          <div class="card-header">VIDEO</div>
                                          <div class="card-body">
                                              <?php
                                              // Decode JSON into PHP array
                                              $video_spots = json_decode($video_spots_json ?? '[]', true);

                                              // Define your rows and timings
                                              $video_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                                              $timings = [30, 15, 10];
                                              ?>

                                              <p class="card-text">
                                                  <?php foreach ($video_rows as $index => $label): ?>
                                                      <div class="mb-3">
                                                          <label class="form-label d-block mb-2"><?= htmlspecialchars($label) ?></label>
                                                          <?php foreach ($timings as $time): ?>
                                                              <?php
                                                              $isChecked = !empty($video_spots[$index]) && in_array($time, $video_spots[$index]);
                                                              ?>
                                                              <input type="checkbox"
                                                                     class="btn-check video-check"
                                                                     name="video_<?= $index ?>[]"
                                                                     id="video_<?= $index ?>_<?= $time ?>"
                                                                     value="<?= $time ?>"
                                                                     <?= $isChecked ? 'checked' : '' ?>>
                                                              <label class="btn btn-outline-primary mb-1" for="video_<?= $index ?>_<?= $time ?>"><?= $time ?></label>
                                                          <?php endforeach; ?>
                                                      </div>
                                                  <?php endforeach; ?>
                                              </p>
                                          </div>
                                        </div>

                                    </div>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Custom ISCI code if required (must be limited to 13 characters)</label>
                                            <input type="text" name="custom_isci" autocomplete="off" class="form-control" value="<?= htmlspecialchars($custom_isci ?? '') ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Special Instructions -->
                        <div class="card mb-4 bg-dark text-white">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">7. Special Instructions</h5>
                            </div>
                            <div class="card-body bg-dark text-white">
                                <div class="row g-3">
                                    <div class="col-md-12 col-12 mb-12 mt-3">
                                        <div class="alert alert-primary">
                                            NOTE: Pronunciations are your responsibility! If there is a doubt please provide guidance!
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3 mt-1">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">Special Instructions</label><br>
                                            <textarea name="special_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($special_instructions ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Shipping -->
                        <div class="card mb-4 bg-dark text-white">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">8. Shipping</h5>
                            </div>
                            <div class="card-body bg-dark text-white">
                                <div class="row g-3 mt-1">
                                    <div class="col-md-4 col-12">
                                        <div class="mb-12">
                                            <label class="form-label">AUDIO DELIVERY</label><br>
                                            <label class="form-label text-info">All Audio sent PDQ for client to distribution</label><br>
                                        </div>
                                    </div>
                                    <div class="col-md-8 col-12">
                                        <div class="mb-3">
                                            <label class="form-label">Promoter Emails</label>

                                            <!-- Single email input -->
                                            <div class="input-group mb-2">
                                                <input type="email" id="emailInput" class="form-control" placeholder="Enter an email">
                                                <button type="button" class="btn btn-outline-secondary" id="addEmailBtn">Add</button>
                                            </div>
                                            <div id="inputHelp" class="form-text">Add one or more email addresses for delivery</div>

                                            <!-- Display email list -->
                                            <ul id="emailList" class="list-group mb-2"></ul>

                                            <!-- Hidden field to hold JSON string -->
                                            <input type="hidden" name="audio_delivery_emails" id="audio_delivery_emails" value="<?= htmlspecialchars($audio_delivery_emails ?? '[]') ?>">


                                        </div>
                                    </div>

                                </div>
                                <div class="row g-3">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12 mt-3">
                                            <div class="alert alert-primary">
                                                All cuts ordered will be delivered via your chosen delivery method unless otherwise stated in special instructions.
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-12 col-12">
                                        <div class="mb-12 mb-2">
                                            <label class="form-label">VIDEO DELIVERY</label>
                                        </div>
                                    </div>
                                </div>

                                <!-- Comcast Delivery -->
                                <div class="row g-4">

                                    <!-- Left Column -->
                                    <div class="col-md-6 col-12">
                                        <div class="form-check mb-3">
                                            <input class="form-check-input btn-check" type="checkbox" id="comcast_delivery" name="comcast_delivery">
                                            <label class="btn btn-outline-primary w-100 text-start" for="comcast_delivery">Comcast Ad Delivery</label>
                                        </div>

                                        <!-- Nested HD/SD options -->
                                        <div id="comcast_hd_sd_options" class="ms-4 d-none mt-2">
                                            <div class="form-check mb-2">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_delivery" name="comcast_hd_delivery">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_delivery">HD Delivery</label>
                                            </div>
                                            <div class="form-check mb-3">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_delivery" name="comcast_sd_delivery">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_sd_delivery">SD Delivery</label>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Right Column -->
                                    <div class="col-md-6 col-12">
                                        <div id="comcast_hd_delivery_options" class="d-none">
                                            <div class="mb-3">
                                                <label class="form-label">Station (HD Delivery)</label>
                                                <input type="text" class="form-control" name="comcast_hd_station" placeholder="Enter call letters or SYS code">
                                                <small class="form-text text-muted">Please enter call letters for broadcast stations and SYS Code for cable stations.</small>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_standard_overnight" name="comcast_hd_standard_overnight">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_standard_overnight">Standard overnight : $85 per cut per station</label>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_one_hour" name="comcast_hd_one_hour">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_one_hour">1 hour $150 per cut per station</label>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_closed_caption" name="comcast_hd_closed_caption">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_closed_caption">Closed Caption $150 per cut</label><br><br>
                                            </div>
                                        </div>

                                        <div id="comcast_sd_delivery_options" class="d-none mt-4">
                                            <div class="mb-3">
                                                <label class="form-label">Station (SD Delivery)</label>
                                                <input type="text" class="form-control" name="comcast_sd_station" placeholder="Enter call letters or SYS code">
                                                <small class="form-text text-muted">Please enter call letters for broadcast stations and SYS Code for cable stations.</small>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_standard_overnight" name="comcast_sd_standard_overnight">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_sd_standard_overnight">Standard: First 2 Cuts $85 / Additional cut $20 per cut per station</label>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_one_hour" name="comcast_sd_one_hour">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_sd_one_hour">1 Hour $150 1st cut $85 / Additional per cut per station</label>
                                            </div>
                                            <div class="form-check mb-2">
                                                <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_closed_caption" name="comcast_sd_closed_caption">
                                                <label class="btn btn-outline-primary w-100 text-start" for="comcast_sd_closed_caption">Closed Caption $150 per cut</label><br><br><br><br>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Broadcast Link -->
                                <div class="row g-4">

                                    <!-- Left Column -->
                                    <div class="col-md-6">
                                        <!-- Broadcast Link Checkbox -->
                                        <div class="form-check mb-3">
                                            <input class="form-check-input btn-check" type="checkbox" id="broadcast_link" name="broadcast_link">
                                            <label class="btn btn-outline-primary w-100 text-start" for="broadcast_link">Broadcast Link</label>
                                        </div>
                                    </div>

                                    <!-- Right Column -->
                                    <div class="col-md-6 col-12">
                                        <div id="broadcast_link_options" class="d-none">
                                            <!-- Email Input -->
                                            <div class="mb-3">
                                                <label class="form-label text-danger">Cost $250 for first 2 cuts / $75 per cut after</label><br>
                                                <label class="form-label">Email address to receive link</label>
                                                <input type="email" class="form-control" name="broadcast_link_emails" value="<?php echo $broadcast_link_emails ?? '' ?>" data-bs-toggle="tooltip" title="Add client email if s/he is to receive link">
                                                <small class="form-text text-muted">
                                                    BYP Broadcast link file specs .mov 1920 x 1080 H.264. If another file type is needed other than above please enter below.
                                                </small>
                                            </div>

                                            <!-- Custom File Specification Input -->
                                            <div class="mb-3">
                                                <label class="form-label">Custom File Specification</label>
                                                <input type="text" class="form-control" name="broadcast_custom_file_spec" value="<?php echo $broadcast_custom_file_spec ?? '' ?>"><br><br><br>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Web Dub -->
                                <div class="row g-4">
                                    <!-- Left Column -->
                                    <div class="col-md-6 col-12">
                                        <!-- Web Dub Checkbox -->
                                        <div class="form-check mb-3">
                                            <input class="form-check-input btn-check" type="checkbox" id="web_dub" name="web_dub">
                                            <label class="btn btn-outline-primary w-100 text-start" for="web_dub">Web Dub</label>
                                        </div>
                                    </div>

                                    <!-- Right Column -->
                                    <div class="col-md-6 col-12">
                                        <div id="web_dub_options" class="d-none">
                                            <!-- Email Input -->
                                            <div class="mb-3">
                                                <label class="form-label text-danger">Cost $125 for first cut / $75 per cut after</label><br>
                                                <label class="form-label">Email address to receive link</label>
                                                <input type="email" name="web_dub_emails" class="form-control" value="<?php echo $web_dub_emails ?? '' ?>" data-bs-toggle="tooltip" title="Add client email if s/he is to receive link">
                                                <small class="form-text text-muted">
                                                    BYP web dub file specs .mp4 1080 h.264 rate 4–5mbps. If another file type is needed other than above please enter below
                                                </small>
                                            </div>

                                            <!-- Custom File Specification Input -->
                                            <div class="mb-3">
                                                <label class="form-label">Custom File Specification</label>
                                                <input type="text" class="form-control" name="web_dub_custom_file_spec" value="<?php echo $web_dub_custom_file_spec ?? '' ?>"><br><br><br>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Venue Files -->
                                <div class="row g-4">
                                    <!-- Left Column -->
                                    <div class="col-md-6 col-12">
                                        <!-- Venu Files Checkbox -->
                                        <div class="form-check mb-3">
                                            <input class="form-check-input btn-check" type="checkbox" id="venue_files" name="venue_files">
                                            <label class="btn btn-outline-primary w-100 text-start" for="venue_files">Venue Files</label>
                                        </div>
                                    </div>

                                    <!-- Right Column -->
                                    <div class="col-md-6 col-12">
                                        <div id="venue_files_options" class="d-none">
                                            <!-- Email Input -->
                                            <div class="mb-3">
                                                <label class="form-label text-danger">Cost $150 for first cut / $75 per cut after</label><br>
                                                <label class="form-label">Email address to receive link for venue distribution</label>
                                                <input type="email" name="venue_files_emails" class="form-control" value="<?php echo $venue_files_emails ?? '' ?>" data-bs-toggle="tooltip" title="Add your email if you want to receive the link">
                                                <small class="form-text text-muted">
                                                    BYP venue file specs .mov 1920 x 1080 H.264. If another file type is needed other than above please enter below
                                                </small>
                                            </div>

                                            <!-- Custom File Specification Input -->
                                            <div class="mb-3">
                                                <label class="form-label">Custom File Specification</label>
                                                <input type="text" class="form-control" name="venue_files_custom_file_spec" value="<?php echo $venue_files_custom_file_spec ?? '' ?>"><br><br><br>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                            </div>
                        </div>
                    </div>

                    <!-- Fixed footer -->
                    <div id="invoice-total-footer" class="bg-dark text-primary p-3 fixed-bottom fw-bold d-flex justify-content-between align-items-center border-top border-primary">
                        <div class="mx-auto">
                            <?php $formatted_invoice_initial_cost = '$' . number_format((float)$settings['invoice_cost_av_order'], 2); ?>
                            Estimated Invoice Cost: $<span id="invoice-total"></span> + shipping options
                        </div>
                    </div>

                    <!-- client modal -->
                    <div class="modal fade" id="clientModal" tabindex="-1" aria-labelledby="clientModalLabel">
                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title" id="clientModalLabel">Select a Client</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div style="max-height: 350px; overflow-y: auto;">
                                        <div class="mb-3">
                                            <input type="text" id="clientSearchInput" class="form-control" placeholder="Search by client or company name...">
                                        </div>
                                        <div class="table-responsive">
                                            <table class="table table-hover table-bordered align-middle">
                                                <thead class="table-secondary">
                                                    <tr>
                                                        <th style="min-width: 150px;">Full Name</th>
                                                        <th style="min-width: 150px;">Company</th>
                                                        <th style="min-width: 200px;">Email</th>
                                                        <th style="min-width: 120px;">Phone</th>
                                                        <th style="min-width: 80px;">Select</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($clients as $client): ?>
                                                        <tr>
                                                            <td class="text-truncate" style="max-width: 200px;"><?= htmlspecialchars($client['full_name'] ?? '') ?></td>
                                                            <td class="text-truncate" style="max-width: 200px;"><?= htmlspecialchars($client['company_name'] ?? '') ?></td>
                                                            <td class="text-truncate" style="max-width: 250px;"><?= htmlspecialchars($client['email'] ?? '') ?></td>
                                                            <td class="text-truncate" style="max-width: 150px;"><?= htmlspecialchars($client['primary_phone'] ?? '') ?></td>
                                                            <td>
                                                                <button type="button"
                                                                    class="btn btn-sm btn-outline-primary select-client-btn"
                                                                    data-client_id="<?= htmlspecialchars($client['client_id'] ?? '') ?>"
                                                                    data-company_id="<?= htmlspecialchars($client['company_id'] ?? '') ?>"
                                                                    data-full_name="<?= htmlspecialchars($client['full_name'] ?? '') ?>"
                                                                    data-email="<?= htmlspecialchars($client['email'] ?? '') ?>"
                                                                    data-primary_phone="<?= htmlspecialchars($client['primary_phone'] ?? '') ?>"
                                                                    data-company_name="<?= htmlspecialchars($client['company_name']) ?? '' ?>">
                                                                    Select
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                            <p id="noClientsMsg" class="text-muted text-center mt-3" style="display: none;">Nothing found.</p>
                                        </div> <!-- /.table-responsive -->
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- tour modal -->
                    <div class="modal fade" id="tourModal" tabindex="-1" aria-labelledby="tourModalLabel">
                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Select a Tour</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <input type="text" id="tourSearchInput" class="form-control" placeholder="Search by tour name...">
                                    </div>
                                    <div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
                                        <table class="table table-hover table-bordered align-middle">
                                            <thead class="table-secondary">
                                                <tr>
                                                    <th>Tour Name</th>
                                                    <th>Select</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($tours as $tour): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($tour['tour_name']) ?></td>
                                                        <td>
                                                            <button type="button"
                                                              class="btn btn-sm btn-outline-primary select-tour-btn"
                                                              data-tour-id="<?= (int)($tour['tour_id'] ?? 0) ?>"
                                                              data-tour-name="<?= htmlspecialchars($tour['tour_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                              data-headliner="<?= htmlspecialchars($tour['headliner'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                              data-support="<?= htmlspecialchars($tour['support'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                              data-intro-line="<?= htmlspecialchars($tour['intro_line'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                              data-outro-line="<?= htmlspecialchars($tour['outro_line'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                              data-produced-by="<?= htmlspecialchars($tour['produced_by'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            >
                                                              Select
                                                            </button>

                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <p id="noToursMsg" class="text-muted text-center mt-3" style="display: none;">Nothing found.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- artist modal -->
                    <div class="modal fade" id="artistModal" tabindex="-1" aria-labelledby="artistModalLabel" aria-hidden="true">
                      <div class="modal-dialog modal-lg modal-dialog-scrollable">
                        <div class="modal-content">
                          <div class="modal-header">
                            <h5 class="modal-title" id="artistModalLabel">Select an Artist</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                          </div>
                          <div class="modal-body">
                            <div class="mb-3">
                              <input type="text" id="artistSearchInput" class="form-control" placeholder="Search by artist name...">
                            </div>

                            <div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
                              <table class="table table-hover table-bordered align-middle">
                                <thead class="table-secondary">
                                  <tr>
                                    <th>Artist Name</th>
                                    <th style="min-width: 220px;">Actions</th>
                                  </tr>
                                </thead>
                                <tbody id="artistTableBody">
                                  <?php foreach ($artists as $artist): ?>
                                    <?php $aname = (string)($artist['artist_name'] ?? ''); ?>
                                    <tr>
                                      <td class="artist-name"><?= htmlspecialchars($aname) ?></td>
                                      <td>
                                        <button type="button"
                                          class="btn btn-sm btn-outline-primary select-artist-headliner-btn"
                                          data-artist-name="<?= htmlspecialchars($aname) ?>">
                                          Add to Headliner
                                        </button>
                                        <button type="button"
                                          class="btn btn-sm btn-outline-secondary ms-2 select-artist-support-btn"
                                          data-artist-name="<?= htmlspecialchars($aname) ?>">
                                          Add to Support
                                        </button>
                                      </td>
                                    </tr>
                                  <?php endforeach; ?>
                                </tbody>
                              </table>
                              <p id="noArtistsMsg" class="text-muted text-center mt-3" style="display:none;">Nothing found.</p>
                            </div>
                          </div>
                        </div>
                      </div>
                    </div>



                    <!-- venue modal -->
                    <div class="modal fade" id="venueModal" tabindex="-1" aria-labelledby="venueModalLabel">
                        <div class="modal-dialog modal-lg modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Select a Venue</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <input type="text" id="venueSearchInput" class="form-control" placeholder="Search by venue or market name...">
                                    </div>
                                    <div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
                                        <table class="table table-hover table-bordered align-middle">
                                            <thead class="table-secondary">
                                                <tr>
                                                    <th>Venue</th>
                                                    <th>City</th>
                                                    <th>State</th>
                                                    <th>Select</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($venues as $venue): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($venue['venue_name']) ?></td>
                                                        <td><?= htmlspecialchars($venue['city']) ?></td>
                                                        <td><?= htmlspecialchars($venue['state']) ?></td>
                                                        <td>
                                                            <button type="button"
                                                                class="btn btn-sm btn-outline-primary select-venue-btn"
                                                                data-venue-id="<?= (int)$venue['id'] ?>"
                                                                data-venue="<?= htmlspecialchars((string)($venue['venue_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                                data-city="<?= htmlspecialchars((string)($venue['city'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                                data-state="<?= htmlspecialchars((string)($venue['state'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                                                                Select
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <p id="noVenuesMsg" class="text-muted text-center mt-3" style="display: none;">Nothing found.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary w-100 mt-3">
                        <i class="fas fa-save me-2"></i> Save
                    </button>
                </form>
            </div>

        </div>
    </div>
</div>

<!-- Unlink tour/client/venue confirmation modal -->
<!-- Shared confirm modal for all unlink actions -->
<div class="modal fade" id="confirmUnlinkModal" tabindex="-1" aria-labelledby="confirmUnlinkLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="confirmUnlinkLabel">Unlink?</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">Are you sure you want to unlink?</div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="confirmUnlinkDoBtn">Unlink</button>
      </div>
    </div>
  </div>
</div>


<?php
require_once __DIR__ . '/../../../../includes/footer.php';
?>




<script>

// Initial load
window.addEventListener('DOMContentLoaded', function() {
    updateInvoiceTotal();
});

// BOOTSTRAP JS VALIDATION
document.addEventListener('DOMContentLoaded', function () {
    const inputs = document.querySelectorAll('input, textarea, select');

    inputs.forEach(input => {
        if (input.type === 'checkbox' || input.type === 'radio') return;

        input.addEventListener('input', function () {
            const isEmpty = input.value.trim() === '';

            if (isEmpty) {
                input.classList.remove('is-valid', 'is-invalid');
                return;
            }

            if (input.checkValidity()) {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
            } else {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
            }
        });

        // On load
        const isEmpty = input.value.trim() === '';
        if (!isEmpty) {
            if (input.checkValidity()) {
                input.classList.add('is-valid');
            } else {
                input.classList.add('is-invalid');
            }
        }
    });
});

// INVOICE CALCULATIONS
const initialInvoiceCost = <?= json_encode((float)($settings['invoice_cost_av_order'] ?? 0)) ?>;


function money(v) {
    return parseFloat(String(v || '0').replace(/[^\d.-]/g, '')) || 0;
}

document.addEventListener('change', (e) => {
    if (e.target.matches('input[data-invoice-cost], select[data-invoice-cost]')) {
        updateInvoiceTotal();
    }
});

function updateInvoiceTotal() {
    let total = initialInvoiceCost || 0;

    // Get the active form selector's invoice cost
    const selectedOrderType = document.querySelector('input[name="order_type"]:checked');
    if (selectedOrderType && selectedOrderType.dataset.invoiceCost) {
        total += parseFloat(selectedOrderType.dataset.invoiceCost || 0);
    }

    // Add up checked inputs WITHIN the visible form
    document.querySelectorAll('.order-section:not(.d-none) input[data-invoice-cost]:checked').forEach(function(input) {
        let cost = parseFloat(input.dataset.invoiceCost || 0);
        let multiplierSelector = input.dataset.invoiceMultiplier;

        if (multiplierSelector) {
            let count = document.querySelectorAll(`.${multiplierSelector}`).length;
            total += cost * count;
        } else {
            total += cost;
        }
    });

    // Include dynamically added custom asset blocks
    document.querySelectorAll('.custom-asset-metadata').forEach(function (block) {
        const cost = parseFloat(block.dataset.invoiceCost || 0);
        const multiplierClass = block.dataset.invoiceMultiplier;
        let multiplier = 1;

        if (multiplierClass) {
            multiplier = document.querySelectorAll(`.${multiplierClass}`).length;
        }

        total += cost * multiplier;
    });

    document.getElementById('invoice-total').innerText = total.toFixed(2);
}

// Event listeners for all cost-related checkboxes
document.querySelectorAll('input[data-invoice-cost]').forEach(input => {
    input.addEventListener('change', updateInvoiceTotal);
});



// TOOLTIPS
document.addEventListener('DOMContentLoaded', function () {
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.forEach(function (tooltipTriggerEl) {
        new bootstrap.Tooltip(tooltipTriggerEl);
    });
});

// REPEATER: event dates
document.getElementById('add-more-dates').addEventListener('click', function() {
    const container = document.getElementById('event-dates-container');
    const firstBlock = container.querySelector('.event-date-block');

    const clone = firstBlock.cloneNode(true);

    // Clear input values
    clone.querySelectorAll('input').forEach(input => input.value = '');

    // ✅ Remove previous validation classes and reattach validation listeners
    clone.querySelectorAll('input, textarea').forEach(input => {
        input.classList.remove('is-valid', 'is-invalid');

        input.addEventListener('input', function() {
            if (input.checkValidity()) {
                input.classList.remove('is-invalid');
                input.classList.add('is-valid');
            } else {
                input.classList.remove('is-valid');
                input.classList.add('is-invalid');
            }
        });
    });

    // Add/remove button only if not already there
    const row = clone.querySelector('.row');
    const hasRemoveButton = row.querySelector('.remove-btn');
    if (!hasRemoveButton) {
        const removeCol = document.createElement('span');
        removeCol.className = 'col-md-2 d-flex align-items-end';
        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-outline-danger remove-btn';
        removeBtn.innerText = 'Remove';
        removeCol.appendChild(removeBtn);
        row.appendChild(removeCol);

        removeBtn.addEventListener('click', function() {
            clone.remove();
        });
    }

    container.appendChild(clone);
});

// enforce validation for event dates
// document.getElementById('order-form').addEventListener('submit', function (e) {
//     const dateInputs = document.querySelectorAll('input[name="event_dates[]"]');
//     let allFilled = true;
//
//     dateInputs.forEach(input => {
//         if (!input.value.trim()) {
//             allFilled = false;
//             input.classList.add('is-invalid');
//         } else {
//             input.classList.remove('is-invalid');
//         }
//     });
//
//     if (!allFilled) {
//         e.preventDefault();
//         alert('Please fill out all Event Date fields.');
//     }
// });

// REPEATER: reloading event dates
window.addEventListener('DOMContentLoaded', function() {
    const eventDates = <?= json_encode($event_dates ?? []) ?>;
    if (eventDates.length > 1) {
        const container = document.getElementById('event-dates-container');
        const firstBlock = container.querySelector('.event-date-block');
        for (let i = 1; i < eventDates.length; i++) {
            const clone = firstBlock.cloneNode(true);
            clone.querySelector('input[name="event_dates[]"]').value = eventDates[i].date;
            clone.querySelector('input[name="event_times[]"]').value = eventDates[i].time;
            container.appendChild(clone);
        }
    }
});

// SHIPPING: repeatable email addresses
document.addEventListener('DOMContentLoaded', function () {
    const emailInput = document.getElementById('emailInput');
    const addEmailBtn = document.getElementById('addEmailBtn');
    const emailList = document.getElementById('emailList');
    const emailJsonInput = document.getElementById('audio_delivery_emails');

    let emails = [];

    // Load existing emails from value
    try {
        const existing = JSON.parse(emailJsonInput.value);
        if (Array.isArray(existing)) {
            emails = existing;
            renderEmailList();
        }
    } catch (e) {}

    function isValidEmail(email) {
        return /^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/.test(email);
    }

    function renderEmailList() {
        emailList.innerHTML = '';
        emails.forEach((email, index) => {
            const li = document.createElement('li');
            li.className = 'list-group-item d-flex justify-content-between align-items-center mt-1';
            li.innerHTML = `
                <span>${email}</span>
                <button type="button" class="btn btn-sm text-danger btn-outline-danger" data-index="${index}">&nbsp;&times;&nbsp;</button>
            `;
            emailList.appendChild(li);
        });

        // Save to hidden input as JSON
        emailJsonInput.value = JSON.stringify(emails);
    }

    addEmailBtn.addEventListener('click', () => {
        const email = emailInput.value.trim();
        if (email && isValidEmail(email) && !emails.includes(email)) {
            emails.push(email);
            emailInput.value = '';
            renderEmailList();
        } else {
            emailInput.classList.add('is-invalid');
            setTimeout(() => emailInput.classList.remove('is-invalid'), 1500);
        }
    });

    emailList.addEventListener('click', (e) => {
        if (e.target.tagName === 'BUTTON') {
            const index = parseInt(e.target.dataset.index);
            if (!isNaN(index)) {
                emails.splice(index, 1);
                renderEmailList();
            }
        }
    });
});

// SHIPPING: video delivery options
// commented out because duplicate change event handlers
// document.getElementById('comcast_delivery').addEventListener('change', function() {
//     document.getElementById('comcast_hd_sd_options').classList.toggle('d-none', !this.checked);
//     if (!this.checked) {
//         document.getElementById('comcast_hd_delivery').checked = false;
//         document.getElementById('comcast_sd_delivery').checked = false;
//         document.getElementById('comcast_hd_delivery_options').classList.add('d-none');
//         document.getElementById('comcast_sd_delivery_options').classList.add('d-none');
//     }
// });
//
// document.getElementById('comcast_hd_delivery').addEventListener('change', function() {
//     document.getElementById('comcast_hd_delivery_options').classList.toggle('d-none', !this.checked);
// });
// document.getElementById('comcast_sd_delivery').addEventListener('change', function() {
//     document.getElementById('comcast_sd_delivery_options').classList.toggle('d-none', !this.checked);
// });

function clearInputs(section) {
    section.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = false);
    section.querySelectorAll('input[type="text"]').forEach(input => input.value = '');
}

// SHIPPING: comcast toggle
document.getElementById('comcast_delivery').addEventListener('change', function() {
    const hdSdOptions = document.getElementById('comcast_hd_sd_options');
    const hdSection = document.getElementById('comcast_hd_delivery_options');
    const sdSection = document.getElementById('comcast_sd_delivery_options');

    hdSdOptions.classList.toggle('d-none', !this.checked);
    if (!this.checked) {
        clearInputs(hdSdOptions);
        clearInputs(hdSection);
        clearInputs(sdSection);
        hdSection.classList.add('d-none');
        sdSection.classList.add('d-none');
    }
});

// SHIPPING: comcast HD toggle
document.getElementById('comcast_hd_delivery').addEventListener('change', function() {
    const hdSection = document.getElementById('comcast_hd_delivery_options');
    hdSection.classList.toggle('d-none', !this.checked);
    if (!this.checked) clearInputs(hdSection);
});

// SHIPPING: comcast SD toggle
document.getElementById('comcast_sd_delivery').addEventListener('change', function() {
    const sdSection = document.getElementById('comcast_sd_delivery_options');
    sdSection.classList.toggle('d-none', !this.checked);
    if (!this.checked) clearInputs(sdSection);
});

// SHIPPING: broadcast link
document.getElementById('broadcast_link').addEventListener('change', function() {
    const section = document.getElementById('broadcast_link_options');
    if (this.checked) {
        section.classList.remove('d-none');
    } else {
        section.classList.add('d-none');
        // Clear inputs when unchecked
        section.querySelectorAll('input').forEach(input => input.value = '');
    }
});

// SHIPPING: web dub
document.getElementById('web_dub').addEventListener('change', function() {
    const section = document.getElementById('web_dub_options');
    if (this.checked) {
        section.classList.remove('d-none');
    } else {
        section.classList.add('d-none');
        // Clear inputs when unchecked
        section.querySelectorAll('input').forEach(input => input.value = '');
    }
});

// SHIPPING: venue files
document.getElementById('venue_files').addEventListener('change', function() {
    const section = document.getElementById('venue_files_options');
    if (this.checked) {
        section.classList.remove('d-none');
    } else {
        section.classList.add('d-none');
        // Clear inputs when unchecked
        section.querySelectorAll('input').forEach(input => input.value = '');
    }
});





// TOGGLE Video fields when Video checkbox is checked
document.addEventListener('DOMContentLoaded', function() {
    const videoOrderCheckbox = document.getElementById('video_order');
    const videoDependentFields = [
        document.getElementById('video_order_rush'),
        document.querySelector('input[name="video_deadline_date"]'),
        document.getElementById('video_require_approval'),
        document.getElementById('video_order_received_by_label')
    ];

    function toggleVideoFields() {
        const isEnabled = videoOrderCheckbox.checked;
        videoDependentFields.forEach(field => {
            if(!field) return;
            if (field.tagName === 'LABEL') {
                // Toggle visibility or style
                field.style.opacity = isEnabled ? '1' : '0.5';
            } else {
                field.disabled = !isEnabled;
                if (!isEnabled) {
                    if (field.type === 'checkbox') {
                        field.checked = false;
                    } else {
                        field.value = '';
                    }
                }
            }
        });
        updateInvoiceTotal();
    }

    toggleVideoFields();
    videoOrderCheckbox.addEventListener('change', toggleVideoFields);
});

// TOGGLE Audio fields when Audio checkbox is checked
document.addEventListener('DOMContentLoaded', function() {
    const audioOrderCheckbox = document.getElementById('audio_order');
    const audioDependentFields = [
        document.getElementById('audio_order_rush'),
        document.querySelector('input[name="audio_deadline_date"]'),
        document.getElementById('audio_require_approval'),
        document.getElementById('audio_order_received_by_label')
    ];

    function toggleAudioFields() {
        const isEnabled = audioOrderCheckbox.checked;
        audioDependentFields.forEach(field => {
            if(!field) return;
            if (field.tagName === 'LABEL') {
                // Toggle visibility or style
                field.style.opacity = isEnabled ? '1' : '0.5';
            } else {
                field.disabled = !isEnabled;
                if (!isEnabled) {
                    if (field.type === 'checkbox') {
                        field.checked = false;
                    } else {
                        field.value = '';
                    }
                }
            }
        });
        updateInvoiceTotal();
    }

    toggleAudioFields();
    audioOrderCheckbox.addEventListener('change', toggleAudioFields);
});


// BOOTSTRAP MODAL: Clients
document.addEventListener('DOMContentLoaded', function () {
    const searchInput   = document.getElementById('clientSearchInput');
    const tableRows     = document.querySelectorAll('#clientModal tbody tr');
    const noClientsMsg  = document.getElementById('noClientsMsg');
    const clearBtn      = document.getElementById('clearClientLink');
    const linkBadge     = document.getElementById('clientLinkBadge');

    document.getElementById('clientSearchInput').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') e.preventDefault();
    });

    const triggerValidation = (input) => {
        const ev = new Event('input', { bubbles: true });
        input.dispatchEvent(ev);
    };

    searchInput.addEventListener('input', function () {
        const query = searchInput.value.toLowerCase();
        let matches = 0;
        tableRows.forEach(row => {
            const name = row.querySelector('td:nth-child(1)').textContent.toLowerCase();
            const company = row.querySelector('td:nth-child(2)').textContent.toLowerCase();
            const match = name.includes(query) || company.includes(query);
            row.style.display = match ? '' : 'none';
            if (match) matches++;
        });
        noClientsMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    // Selection logic — overwrite visible inputs AND set hidden IDs
    document.querySelectorAll('.select-client-btn').forEach(button => {
        button.addEventListener('click', () => {
            const clientId        = document.querySelector('input[name="client_id"]');
            const companyId       = document.querySelector('input[name="company_id"]');
            const promoterName    = document.querySelector('input[name="promoter_name"]');
            const promoterEmail   = document.querySelector('input[name="promoter_email"]');
            const promoterPhone   = document.querySelector('input[name="promoter_phone"]');
            const promoterCompany = document.querySelector('input[name="promoter_company"]');

            // hidden IDs (link)
            clientId.value  = button.dataset.client_id || '';
            companyId.value = button.dataset.company_id || '';

            // visible fields (overwrite whatever is there)
            promoterName.value    = button.dataset.full_name || '';
            promoterEmail.value   = button.dataset.email || '';
            promoterPhone.value   = button.dataset.primary_phone || '';
            promoterCompany.value = button.dataset.company_name || '';

            // validation highlights
            [promoterName, promoterEmail, promoterPhone, promoterCompany].forEach(triggerValidation);

            // show "linked" UI
            clearBtn?.classList.remove('d-none');
            linkBadge?.classList.remove('d-none');

            // close modal
            document.activeElement.blur();
            bootstrap.Modal.getInstance(document.getElementById('clientModal'))?.hide();
        });
    });

    // Unlink client — clear IDs AND visible promoter fields
    clearBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      showConfirmUnlink({
        title: 'Unlink client?',
        body: 'This will clear the linked client and ALL promoter contact fields.',
        confirmText: 'Unlink client',
        onConfirm: () => {
          const clientId        = document.querySelector('input[name="client_id"]');
          const companyId       = document.querySelector('input[name="company_id"]');
          const promoterName    = document.querySelector('input[name="promoter_name"]');
          const promoterEmail   = document.querySelector('input[name="promoter_email"]');
          const promoterPhone   = document.querySelector('input[name="promoter_phone"]');
          const promoterCompany = document.querySelector('input[name="promoter_company"]');

          clientId.value  = '';
          companyId.value = '';
          [promoterName, promoterEmail, promoterPhone, promoterCompany].forEach(el => {
            if (!el) return;
            el.value = '';
            el.dispatchEvent(new Event('input', { bubbles: true }));
          });

          clearBtn.classList.add('d-none');
          document.getElementById('clientLinkBadge')?.classList.add('d-none');
        }
      });
    });


});


// BOOTSTRAP MODAL: Tours
document.addEventListener('DOMContentLoaded', function () {
  const tourSearch  = document.getElementById('tourSearchInput');
  const tourRows    = document.querySelectorAll('#tourModal tbody tr');
  const noToursMsg  = document.getElementById('noToursMsg');

  const tourIdField   = document.getElementById('tour_id');
  const headTA        = document.getElementById('headliner')     || document.querySelector('[name="headliner"]');
  const supportTA     = document.getElementById('support')       || document.querySelector('[name="support"]');
  const introTA       = document.querySelector('[name="intro_line"]');
  const outroTA       = document.querySelector('[name="outro_line"]');
  const producedByTA  = document.querySelector('[name="produced_by"]');
  const unlinkBtn     = document.getElementById('unlinkTourBtn');

  const isLinked  = () => !!(tourIdField && String(tourIdField.value || '').trim().length);
  const showUnlink = (show) => unlinkBtn?.classList.toggle('d-none', !show);

  // initial state (covers edit pages)
  showUnlink(isLinked());

  // prevent Enter from submitting while searching
  tourSearch?.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

  // filter table rows by tour name
  tourSearch?.addEventListener('input', function () {
    const q = (tourSearch.value || '').toLowerCase();
    let matches = 0;
    tourRows.forEach(row => {
      const tourName = (row.querySelector('td:nth-child(1)')?.textContent || '').toLowerCase();
      const ok = tourName.includes(q);
      row.style.display = ok ? '' : 'none';
      if (ok) matches++;
    });
    if (noToursMsg) noToursMsg.style.display = matches === 0 ? 'block' : 'none';
  });

  // select a tour -> set hidden id + populate fields + show unlink
  document.querySelectorAll('.select-tour-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const id        = btn.dataset.tourId || '';
      const tourName  = btn.dataset.tourName || '';
      const headliner = btn.dataset.headliner || tourName;
      const support   = btn.dataset.support   || '';

      if (tourIdField) tourIdField.value = id;
      if (headTA)      headTA.value      = headliner;
      if (supportTA)   supportTA.value   = support;

      // Also populate local copy fields if provided on the button
      if (introTA && (btn.dataset.introLine ?? '') !== '') {
        introTA.value = btn.dataset.introLine;
      }
      if (outroTA && (btn.dataset.outroLine ?? '') !== '') {
        outroTA.value = btn.dataset.outroLine;
      }
      if (producedByTA && (btn.dataset.producedBy ?? '') !== '') {
        producedByTA.value = btn.dataset.producedBy;
      }

      [headTA, supportTA, introTA, outroTA, producedByTA].forEach(el => {
        el?.dispatchEvent(new Event('input', { bubbles: true }));
      });

      showUnlink(true);
      bootstrap.Modal.getInstance(document.getElementById('tourModal'))?.hide();
    });
  });

  // unlink -> confirm, then clear id AND all tour-related fields
  unlinkBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    (window.showConfirmUnlink ?? function (opts) { opts?.onConfirm?.(); })({
      title: 'Unlink Tour?',
      body: 'This will remove the tour link and clear Headliner, Support, Intro, Outro, and Produced By.',
      confirmText: 'Unlink tour',
      onConfirm: () => {
        if (tourIdField) tourIdField.value = '';
        [headTA, supportTA, introTA, outroTA, producedByTA].forEach(el => {
          if (!el) return;
          el.value = '';
          el.dispatchEvent(new Event('input', { bubbles: true }));
        });
        showUnlink(false);
      }
    });
  });

  // manual edits unlink (avoid stale linkage) but do NOT clear the text
  // [headTA, supportTA].forEach(el => {
  //   el?.addEventListener('input', () => {
  //     if (isLinked()) {
  //       tourIdField.value = '';
  //       showUnlink(false);
  //     }
  //   });
  // });
  // manual edits unlink (avoid stale linkage) — only when user types
    [headTA, supportTA].forEach(el => {
      el?.addEventListener('input', (ev) => {
        if (!ev.isTrusted) return; // ignore programmatic changes (prefill, selects)
        if (isLinked()) {
          tourIdField.value = '';
          showUnlink(false);
        }
      });
    });
});


// BOOTSTRAP MODAL: Venues
document.addEventListener('DOMContentLoaded', function () {
  const searchInput    = document.getElementById('venueSearchInput');
  const rows           = document.querySelectorAll('#venueModal tbody tr');
  const noVenuesMsg    = document.getElementById('noVenuesMsg');

  const venueIdField   = document.getElementById('venue_id');
  const venueField     = document.querySelector('[name="venue"]');
  const marketField    = document.querySelector('[name="market"]');
  const unlinkVenueBtn = document.getElementById('unlinkVenueBtn');

  const isLinked  = () => !!(venueIdField && String(venueIdField.value || '').trim().length);
  const showUnlink = (show) => unlinkVenueBtn?.classList.toggle('d-none', !show);

  // initial state (edit form case)
  showUnlink(isLinked());

  // prevent Enter from submitting while searching
  searchInput?.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

  // filter
  searchInput?.addEventListener('input', function () {
    const q = (searchInput.value || '').toLowerCase();
    let matches = 0;
    rows.forEach(row => {
      const venue = (row.querySelector('td:nth-child(1)')?.textContent || '').toLowerCase();
      const city  = (row.querySelector('td:nth-child(2)')?.textContent || '').toLowerCase();
      const state = (row.querySelector('td:nth-child(3)')?.textContent || '').toLowerCase();
      const ok = venue.includes(q) || city.includes(q) || state.includes(q) || (`${city}, ${state}`).includes(q);
      row.style.display = ok ? '' : 'none';
      if (ok) matches++;
    });
    if (noVenuesMsg) noVenuesMsg.style.display = matches === 0 ? 'block' : 'none';
  });

  // select venue
  document.querySelectorAll('.select-venue-btn').forEach(button => {
    button.addEventListener('click', () => {
      const id = button.dataset.venueId || '';
      const v  = button.dataset.venue   || '';
      const c  = button.dataset.city    || '';
      const s  = button.dataset.state   || '';

      if (venueIdField) venueIdField.value = id;
      if (venueField)   venueField.value   = v;
      if (marketField)  marketField.value  = [c, s].filter(Boolean).join(', ');

      // force validation highlights
      venueField?.dispatchEvent(new Event('input', { bubbles: true }));
      marketField?.dispatchEvent(new Event('input', { bubbles: true }));

      showUnlink(true);
      bootstrap.Modal.getInstance(document.getElementById('venueModal'))?.hide();
    });
  });

  // unlink venue (with confirm)
  unlinkVenueBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    window.showConfirmUnlink?.({
      title: 'Unlink Venue?',
      // Adjust this message to match your chosen behavior below
      body: 'This removes the venue link and clears the Venue and City/Market fields.',
      confirmText: 'Unlink venue',
      onConfirm: () => {
        if (venueIdField) venueIdField.value = '';
        // Current behavior: clear text fields too.
        if (venueField) {
          venueField.value = '';
          venueField.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (marketField) {
          marketField.value = '';
          marketField.dispatchEvent(new Event('input', { bubbles: true }));
        }
        showUnlink(false);
      }
    });
  });

  // manual edits unlink the venue id (avoid stale linkage)

  // manual edits unlink the venue id — only when user types
    [venueField, marketField].forEach(el => {
      el?.addEventListener('input', (ev) => {
        if (!ev.isTrusted) return; // ignore programmatic changes (prefill, selects)
        if (isLinked()) {
          venueIdField.value = '';
          showUnlink(false);
        }
      });
    });
});



// BOOTSRAP MODAL: Artists
document.addEventListener('DOMContentLoaded', function () {
  const modalEl = document.getElementById('artistModal');
  if (!modalEl) return;

  const searchInput = document.getElementById('artistSearchInput');
  const tableBody   = document.getElementById('artistTableBody');
  const noMsg       = document.getElementById('noArtistsMsg');
  const headTA      = document.getElementById('headliner') || document.querySelector('[name="headliner"]');
  const supportTA   = document.getElementById('support')   || document.querySelector('[name="support"]');

  function normalizeList(s) {
    // split by comma, trim, drop empties, lowercase map for dedupe checks
    const items = (s || '')
      .split(',')
      .map(x => x.trim())
      .filter(x => x.length > 0);
    return items;
  }

  function appendUnique(textarea, name) {
    if (!textarea || !name) return;
    const current = textarea.value || '';
    const list    = normalizeList(current);
    const lower   = new Set(list.map(x => x.toLowerCase()));
    if (!lower.has(name.toLowerCase())) {
      list.push(name);
      textarea.value = list.join(', ');
      // fire input event so any validation listeners react
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }
    // focus management: keep user context
    textarea.focus();
    textarea.setSelectionRange(textarea.value.length, textarea.value.length);
  }

  // Filter rows by artist name
  function filterArtists() {
    const q = (searchInput.value || '').toLowerCase();
    let matches = 0;
    tableBody.querySelectorAll('tr').forEach(tr => {
      const nameCell = tr.querySelector('.artist-name');
      const name = (nameCell?.textContent || '').toLowerCase();
      const ok = name.includes(q);
      tr.style.display = ok ? '' : 'none';
      if (ok) matches++;
    });
    if (noMsg) noMsg.style.display = matches === 0 ? 'block' : 'none';
  }

  if (searchInput) {
    // prevent enter from submitting form
    searchInput.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
    searchInput.addEventListener('input', filterArtists);
  }

  // Delegate button clicks
  tableBody?.addEventListener('click', function (e) {
    const t = e.target;
    if (!(t instanceof HTMLElement)) return;
    if (t.classList.contains('select-artist-headliner-btn')) {
      const name = t.getAttribute('data-artist-name') || '';
      appendUnique(headTA, name);
      // don’t auto-close; user might add several names
    } else if (t.classList.contains('select-artist-support-btn')) {
      const name = t.getAttribute('data-artist-name') || '';
      appendUnique(supportTA, name);
    }
  });
});


/** Unlink confirmation modal */
(function () {
  let pendingAction = null;

  const modalEl = document.getElementById('confirmUnlinkModal');
  const titleEl = modalEl?.querySelector('.modal-title');
  const bodyEl  = modalEl?.querySelector('.modal-body');
  const doBtn   = document.getElementById('confirmUnlinkDoBtn');
  const modal   = modalEl ? new bootstrap.Modal(modalEl) : null;

  function showConfirmUnlink({ title, body, confirmText, onConfirm }) {
    if (!modal) { onConfirm?.(); return; } // fallback if modal missing
    if (titleEl) titleEl.textContent = title || 'Unlink?';
    if (bodyEl)  bodyEl.textContent  = body  || 'This will remove the link. Your typed text will remain.';
    if (doBtn)   doBtn.textContent   = confirmText || 'Unlink';
    pendingAction = () => {
      try { onConfirm?.(); } finally { pendingAction = null; }
    };
    modal.show();
  }

  doBtn?.addEventListener('click', () => {
    pendingAction?.();
    modal.hide();
  });

  // expose globally
  window.showConfirmUnlink = showConfirmUnlink;
})();

document.addEventListener('hide.bs.modal', (e) => {
  if (e.target.contains(document.activeElement)) document.activeElement.blur();
});

// Collect audio/video spots data before form submission
document.getElementById('audio-video-order-form').addEventListener('submit', function(e) {
    // Collect audio spots data
    const audioSpots = {};
    const audioCheckboxes = document.querySelectorAll('input[type="checkbox"][name^="audio_"]:checked');
    audioCheckboxes.forEach(checkbox => {
        const match = checkbox.name.match(/audio_(\d+)\[\]/);
        if (match) {
            const rowIndex = match[1];
            if (!audioSpots[rowIndex]) audioSpots[rowIndex] = [];
            audioSpots[rowIndex].push(checkbox.value);
        }
    });
    document.getElementById('audio_spots_json').value = JSON.stringify(audioSpots);
    
    // Collect video spots data
    const videoSpots = {};
    const videoCheckboxes = document.querySelectorAll('input[type="checkbox"][name^="video_"]:checked');
    videoCheckboxes.forEach(checkbox => {
        const match = checkbox.name.match(/video_(\d+)\[\]/);
        if (match) {
            const rowIndex = match[1];
            if (!videoSpots[rowIndex]) videoSpots[rowIndex] = [];
            videoSpots[rowIndex].push(checkbox.value);
        }
    });
    document.getElementById('video_spots_json').value = JSON.stringify(videoSpots);
});


</script>









<style>
    .form-check-input:checked + .btn::after {
        content: '';
        display: inline-block;
        background-image: url('<?php echo BASE_URL ?>/assets/img/purple-check.png');
        background-size: contain;
        background-repeat: no-repeat;
        width: 20px;
        height: 20px;
        margin-left: 8px;
        vertical-align: middle;
    }
    /* Remove valid (green) styles from checkboxes and radio buttons */
    .was-validated .form-check-input:valid ~ .form-check-label {
        color: inherit;
    }
    .was-validated .form-check-input:valid {
        border-color: #dee2e6;
        background-color: #fff;
    }
    .was-validated .form-control:valid,
    .was-validated .form-check-input:valid {
        border-color: inherit;
        background-image: none;
    }

    .was-validated .form-control:valid:focus,
    .was-validated .form-check-input:valid:focus {
        box-shadow: none;
    }
    .btn-outline-danger.text-danger:hover {
        color: #fff !important; /* Make the icon/text white on hover */
        background-color: #dc3545; /* Optional: match Bootstrap .btn-danger hover background */
        border-color: #dc3545;
    }
    @media (max-width: 768px) {
        #invoice-total-footer {
            font-size: 0.9rem;
            flex-direction: column;
            gap: 0.5rem;
            text-align: center;
        }
    }
</style>


<script>
/** DEV PREFILL: IDs, future dates, ALL checkboxes, YES radios */
window.addEventListener('load', function () {
  // ---------- helpers ----------
  const fire = (el, type) => el && el.dispatchEvent(new Event(type, { bubbles: true }));
  const $  = (sel, root) => (root || document).querySelector(sel);
  const $$ = (sel, root) => Array.from((root || document).querySelectorAll(sel));
  const setVal = (el, v) => { if (!el) return; el.value = v; fire(el, 'input'); fire(el, 'change'); };
  const setChecked = (el, on = true) => { if (!el) return; el.checked = !!on; fire(el, 'change'); };
  const ymd = (d) => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;
  const addDays = (d, n) => { const x = new Date(d); x.setDate(x.getDate() + n); return x; };
  const parseYMD = (s) => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s||''); if (!m) return null; return new Date(+m[1], +m[2]-1, +m[3]); };

  // Try clicking an existing "Select" (client/tour/venue); if none, inject from its data-*
  function selectOrInject(selector, injectFn) {
    const btn = $(selector);
    if (btn) { btn.click(); return true; }
    injectFn && injectFn();
    return false;
  }

  // ---------- 1) Turn on master toggles (so dependents enable), INCLUDING RUSH ----------
  [
    '#audio_order','#video_order',
    '#audio_order_rush','#video_order_rush',       // <-- ensure rush are on
    '#audio_require_approval','#video_require_approval',
    '#comcast_delivery','#comcast_hd_delivery','#comcast_sd_delivery',
    '#broadcast_link','#web_dub','#venue_files',
    '#venue_mention_the'
  ].forEach(sel => setChecked($(sel), true));

  // ---------- 2) Link a CLIENT (sets hidden IDs + visible) ----------
  selectOrInject('.select-client-btn', function () {
    const btn = $('.select-client-btn'); if (!btn) return;
    setVal($('input[name="client_id"]'),  btn.dataset.client_id || '');
    setVal($('input[name="company_id"]'), btn.dataset.company_id || '');
    if ($('input[name="promoter_name"]')?.value === '')  setVal($('input[name="promoter_name"]'),  btn.dataset.full_name || '');
    if ($('input[name="promoter_email"]')?.value === '') setVal($('input[name="promoter_email"]'), btn.dataset.email || '');
    if ($('input[name="promoter_phone"]')?.value === '') setVal($('input[name="promoter_phone"]'), btn.dataset.primary_phone || '');
    if ($('input[name="promoter_company"]')?.value === '') setVal($('input[name="promoter_company"]'), btn.dataset.company_name || '');
    $('#clientLinkBadge')?.classList.remove('d-none');
    $('#clearClientLink')?.classList.remove('d-none');
  });

  // ---------- 3) Link a TOUR ----------
  selectOrInject('.select-tour-btn', function () {
    const btn = $('.select-tour-btn'); if (!btn) return;
    setVal($('#tour_id'), btn.dataset.tourId || btn.dataset.tourid || '');
    if (!($('#headliner')?.value?.trim())) setVal($('#headliner'), btn.dataset.headliner || btn.dataset.tourName || '');
    if (!($('#support')?.value?.trim()))   setVal($('#support'),   btn.dataset.support   || '');
    if (!($('textarea[name="intro_line"]')?.value?.trim()))  setVal($('textarea[name="intro_line"]'),  btn.dataset.introLine || btn.dataset.introline || '');
    if (!($('textarea[name="outro_line"]')?.value?.trim()))  setVal($('textarea[name="outro_line"]'),  btn.dataset.outroLine || btn.dataset.outroline || '');
    if (!($('textarea[name="produced_by"]')?.value?.trim())) setVal($('textarea[name="produced_by"]'), btn.dataset.producedBy || btn.dataset.producedby || '');
    $('#unlinkTourBtn')?.classList.remove('d-none');
  });

  // ---------- 4) Link a VENUE ----------
  selectOrInject('.select-venue-btn', function () {
    const btn = $('.select-venue-btn'); if (!btn) return;
    setVal($('#venue_id'), btn.dataset.venueId || btn.dataset.venueid || '');
    setVal($('#venue_input'), btn.dataset.venue || '');
    const market = [btn.dataset.city || '', btn.dataset.state || ''].filter(Boolean).join(', ');
    if (!($('input[name="market"]')?.value?.trim())) setVal($('input[name="market"]'), market);
    $('#unlinkVenueBtn')?.classList.remove('d-none');
  });

  // ---------- 5) Artists (optional) ----------
  $('.select-artist-headliner-btn')?.click();
  $('.select-artist-support-btn')?.click();

  // ---------- 6) DATEPICKERS: FUTURE ----------
  (function fillFutureDates() {
    const today = new Date();

    // Ensure at least 3 event date rows; fill weekly from +14d
    const addBtn = $('#add-more-dates');
    const needRows = 3;
    while ($$('input[name="event_dates[]"]').length < needRows && addBtn) addBtn.click();

    const eventDateInputs = $$('input[name="event_dates[]"]');
    const eventTimeInputs = $$('input[name="event_times[]"]');

    eventDateInputs.forEach((inp, i) => {
      if (!inp.value) setVal(inp, ymd(addDays(today, 14 + 7*i)));
      if (eventTimeInputs[i] && !eventTimeInputs[i].value) setVal(eventTimeInputs[i], i % 2 === 0 ? '7:00 PM' : '9:00 PM');
    });

    // Any other <input type="date"> => +14d (respect min if present)
    $$('input[type="date"]').forEach((inp) => {
      if (inp.name === 'event_dates[]') return;
      const minAttr = inp.getAttribute('min');
      const minDate = parseYMD(minAttr);
      let target = addDays(today, 14);
      if (minDate && target < minDate) target = minDate;
      if (!inp.value || parseYMD(inp.value) < today) setVal(inp, ymd(target));
    });
  })();

  // ---------- 7) Fill remaining empty text/phone/email ----------
  const demoPhone = '555-555-1234';
  let i = 1;
  const rand = (len) => Math.random().toString(36).slice(2, 2 + (len || 8));
  $$('input[type="text"]:not([disabled]):not([readonly]), input[type="email"]:not([disabled]):not([readonly]), input[type="tel"]:not([disabled]):not([readonly]), textarea:not([disabled]):not([readonly])')
    .forEach((el) => {
      if (el.matches('input[type="date"]')) return;
      if (el.value?.trim()) return;
      const nm = (el.name || '').toLowerCase();
      if (el.type === 'email') setVal(el, 'test+' + (i++) + '@example.com');
      else if (el.type === 'tel' || nm.includes('phone')) setVal(el, demoPhone);
      else setVal(el, 'Demo ' + rand(6));
    });

  // ---------- 8) YES on all yes/no radios ----------
  $$('input[type="radio"][value="yes"]').forEach(r => { r.checked = true; fire(r, 'change'); });

  // ---------- 9) CHECK ABSOLUTELY EVERY CHECKBOX (incl. rush, audio/video spot buttons) ----------
  $$('input[type="checkbox"]').forEach(cb => {
    if (!cb.checked) { cb.checked = true; fire(cb, 'change'); }
  });

  // ---------- 10) Seed audio delivery emails if empty ----------
  (function seedAudioDeliveryEmails() {
    const hidden = $('#audio_delivery_emails'); if (!hidden) return;
    let current; try { current = JSON.parse(hidden.value || '[]'); } catch { current = []; }
    if (current.length === 0) {
      const demo = ['demo.promoter@example.com','demo.assistant@example.com'];
      hidden.value = JSON.stringify(demo); fire(hidden, 'change');
      const ul = $('#emailList');
      if (ul) {
        ul.innerHTML = demo.map(e =>
          `<li class="list-group-item d-flex justify-content-between align-items-center">
             <span>${e}</span><span class="badge bg-secondary">demo</span>
           </li>`
        ).join('');
      }
    }
  })();

  // ---------- 11) Recalculate invoice if available ----------
  if (typeof updateInvoiceTotal === 'function') updateInvoiceTotal();
});
</script>
