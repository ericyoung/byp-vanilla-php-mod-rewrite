<?php
require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('view_orders');

$conn = db_connect();
$page_title = 'View Audio/Video Order';

$order_id = (int)($_GET['id'] ?? 0);
if ($order_id <= 0) {
  http_response_code(404);
  exit('Order not found.');
}

/** Load order data */
$stmt = $conn->prepare("
  SELECT o.*, oav.*
  FROM orders o
  INNER JOIN orders_audio_video oav ON oav.order_id = o.id
  WHERE o.id = :id
");
$stmt->execute([':id' => $order_id]);
$current = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$current) { http_response_code(404); exit('Order not found.'); }

/** Hydrate variables from database */
$revision_of_order_id = $current['revision_of_order_id'] ?? null;
$company_id           = $current['company_id'] ?? '';
$client_id            = $current['client_id'] ?? '';
$account_rep_id       = $current['account_rep_id'] ?? '';
$purchase_order       = $current['purchase_order'] ?? '';

$promoter_name        = $current['promoter_name'] ?? '';
$promoter_company     = $current['promoter_company'] ?? '';
$promoter_email       = $current['promoter_email'] ?? '';
$promoter_phone       = $current['promoter_phone'] ?? '';

$headliner            = $current['headliner'] ?? '';
$support              = $current['support'] ?? '';
$venue                = $current['venue'] ?? '';
$venue_id             = $current['venue_id'] ?? '';
$venue_mention_the    = (int)($current['venue_mention_the'] ?? 0);
$market               = $current['market'] ?? '';

$event_dates          = json_decode($current['event_dates'] ?? '[]', true);
$event_times          = json_decode($current['event_times'] ?? '[]', true);
$custom_string_dates  = $current['custom_string_dates'] ?? '';

$intro_line           = $current['intro_line'] ?? '';
$outro_line           = $current['outro_line'] ?? '';
$produced_by          = $current['produced_by'] ?? '';
$audio_ids            = $current['audio_ids'] ?? '';
$video_ids            = $current['video_ids'] ?? '';
$required_logos       = $current['required_logos'] ?? '';

$on_sale_day_time     = $current['on_sale_day_time'] ?? '';
$mention_reserve_seats = $current['mention_reserve_seats'] ?? 'no';
$ticket_info_locations = $current['ticket_info_locations'] ?? '';

$custom_isci          = $current['custom_isci'] ?? '';
$special_instructions = $current['special_instructions'] ?? '';

// Audio/Video order fields
$audio_order           = (int)($current['audio_order'] ?? 0);
$audio_order_rush      = (int)($current['audio_order_rush'] ?? 0);
$audio_deadline_date   = $current['audio_deadline_date'] ?? '';
$audio_require_approval = (int)($current['audio_require_approval'] ?? 0);

$video_order           = (int)($current['video_order'] ?? 0);
$video_order_rush      = (int)($current['video_order_rush'] ?? 0);
$video_deadline_date   = $current['video_deadline_date'] ?? '';
$video_require_approval = (int)($current['video_require_approval'] ?? 0);

// Delivery options
$comcast_delivery            = (int)($current['comcast_delivery'] ?? 0);
$comcast_hd_delivery         = (int)($current['comcast_hd_delivery'] ?? 0);
$comcast_hd_station          = $current['comcast_hd_station'] ?? '';
$comcast_hd_standard_overnight = (int)($current['comcast_hd_standard_overnight'] ?? 0);
$comcast_hd_one_hour         = (int)($current['comcast_hd_one_hour'] ?? 0);
$comcast_hd_closed_caption   = (int)($current['comcast_hd_closed_caption'] ?? 0);

$comcast_sd_delivery         = (int)($current['comcast_sd_delivery'] ?? 0);
$comcast_sd_station          = $current['comcast_sd_station'] ?? '';
$comcast_sd_standard_overnight = (int)($current['comcast_sd_standard_overnight'] ?? 0);
$comcast_sd_one_hour         = (int)($current['comcast_sd_one_hour'] ?? 0);
$comcast_sd_closed_caption   = (int)($current['comcast_sd_closed_caption'] ?? 0);

$broadcast_link              = (int)($current['broadcast_link'] ?? 0);
$broadcast_link_emails       = $current['broadcast_link_emails'] ?? '';
$broadcast_custom_file_spec  = $current['broadcast_custom_file_spec'] ?? '';

$web_dub                     = (int)($current['web_dub'] ?? 0);
$web_dub_emails              = $current['web_dub_emails'] ?? '';
$web_dub_custom_file_spec    = $current['web_dub_custom_file_spec'] ?? '';

$venue_files                 = (int)($current['venue_files'] ?? 0);
$venue_files_emails          = $current['venue_files_emails'] ?? '';
$venue_files_custom_file_spec= $current['venue_files_custom_file_spec'] ?? '';

$audio_spots_json        = $current['audio_spots_json'] ?? null;
$video_spots_json        = $current['video_spots_json'] ?? null;

$notes    = $current['notes'] ?? '';
$enabled  = (int)($current['enabled'] ?? 1);
$tour_id  = $current['tour_id'] ?? '';

// Get related data for display
$company_name = '';
$client_name = '';
$account_rep_name = '';

if ($company_id) {
    $stmt = $conn->prepare("SELECT company_name FROM companies WHERE id = ?");
    $stmt->execute([$company_id]);
    $company_name = $stmt->fetchColumn() ?: '';
}

if ($client_id) {
    $stmt = $conn->prepare("SELECT u.full_name FROM users u INNER JOIN clients c ON c.user_id = u.id WHERE c.id = ?");
    $stmt->execute([$client_id]);
    $client_name = $stmt->fetchColumn() ?: '';
}

if ($account_rep_id) {
    $stmt = $conn->prepare("SELECT full_name FROM users WHERE id = ?");
    $stmt->execute([$account_rep_id]);
    $account_rep_name = $stmt->fetchColumn() ?: '';
}

$tour_name = '';
if ($tour_id) {
    $stmt = $conn->prepare("SELECT tour_name FROM tours WHERE id = ?");
    $stmt->execute([$tour_id]);
    $tour_name = $stmt->fetchColumn() ?: '';
}

$venue_name = '';
if ($venue_id) {
    $stmt = $conn->prepare("SELECT venue_name FROM venues WHERE id = ?");
    $stmt->execute([$venue_id]);
    $venue_name = $stmt->fetchColumn() ?: '';
}

// Get settings for display
$settings = ['invoice_cost_av_order'=>null, 'av_rush_audio_order'=>null, 'av_rush_video_order'=>null];
$stmt = $conn->query("SELECT setting_key, setting_value FROM settings
  WHERE setting_key IN ('invoice_cost_av_order','av_rush_audio_order','av_rush_video_order')");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $settings[$row['setting_key']] = $row['setting_value'];

$rush_audio_order = number_format((float)$settings['av_rush_audio_order'], 2);
$rush_video_order = number_format((float)$settings['av_rush_video_order'], 2);

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
  <div class="d-flex" style="min-height: 100vh;">
    <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
      <nav class="p-3">
        <ul class="nav nav-pills flex-column mb-auto">
          <li class="nav-item">
            <a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a>
          </li>
          <li class="nav-item">
            <a href="<?= BASE_URL ?>/employee/orders/list" class="nav-link text-white"><i class="fas fa-route fa-fw"></i> Orders</a>
          </li>
        </ul>
      </nav>
    </div>

    <div class="col p-4">
      <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
        <i class="fas fa-bars"></i> Orders Menu
      </button>

      <div class="row">
        <div class="col-12">
          <div class="d-grid d-md-inline">
            <a href="<?= BASE_URL ?>/employee/orders/list" class="btn btn-primary mt-3 mb-4">
              <i class="fas fa-arrow-left"></i> Back to List
            </a>
          </div>
        </div>
      </div>

      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h1 class="text-white mb-1">View Audio/Video Order</h1>
          <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
              <li class="breadcrumb-item"><a href="<?= BASE_URL ?>" class="text-light">Dashboard</a></li>
              <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="text-light">Orders</a></li>
              <li class="breadcrumb-item active text-secondary" aria-current="page">View Order #<?= $order_id ?></li>
            </ol>
          </nav>
        </div>
        <div>
          <a href="<?= BASE_URL ?>/employee/orders/av/edit?id=<?= $order_id ?>" class="btn btn-outline-info">
            <i class="fas fa-edit"></i> Edit Order
          </a>
        </div>
      </div>

            <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">

                <!-- Order Status Banner -->
                <div class="alert alert-primary mb-4" role="alert">
                    <div class="row">
                        <div class="col-md-6">
                            <strong>Order ID:</strong> #<?= $order_id ?><br>
                            <strong>Status:</strong> <?= $enabled ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Disabled</span>' ?>
                        </div>
                        <div class="col-md-6">
                            <strong>Order Type:</strong> Audio/Video Order<br>
                            <?php if ($revision_of_order_id): ?>
                            <strong>Revision of:</strong> <a href="<?= BASE_URL ?>/employee/orders/av/show?id=<?= $revision_of_order_id ?>" class="text-light">Order #<?= $revision_of_order_id ?></a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- 1. Company & Client Information -->
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">1. Company & Client Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <strong>Company:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($company_name) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Client:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($client_name) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <strong>Account Representative:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($account_rep_name) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Purchase Order:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($purchase_order) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 2. Promoter Information -->
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">2. Promoter Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <strong>Promoter Name:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($promoter_name) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Company:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($promoter_company) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <strong>Email:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($promoter_email) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Phone:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($promoter_phone) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. Event Information -->
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">3. Event Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <strong>Headliner:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($headliner) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Support:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($support) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Venue:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($venue) ?></span>
                                    <?php if ($venue_mention_the): ?>
                                        <span class="badge bg-secondary ms-2">Include "THE"</span>
                                    <?php endif; ?>
                                </div>
                                <div class="mb-3">
                                    <strong>Market:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($market) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <?php if ($tour_name): ?>
                                <div class="mb-3">
                                    <strong>Tour:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($tour_name) ?></span>
                                </div>
                                <?php endif; ?>

                                <?php if (!empty($event_dates) && is_array($event_dates)): ?>
                                <div class="mb-3">
                                    <strong>Event Dates:</strong><br>
                                    <?php foreach ($event_dates as $index => $date): ?>
                                        <span class="text-info"><?= htmlspecialchars($date) ?></span>
                                        <?php if (isset($event_times[$index]) && $event_times[$index]): ?>
                                            <span class="text-secondary">@ <?= htmlspecialchars($event_times[$index]) ?></span>
                                        <?php endif; ?>
                                        <br>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>

                                <?php if ($custom_string_dates): ?>
                                <div class="mb-3">
                                    <strong>Custom Date String:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($custom_string_dates) ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 4. Order Type & Options -->
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">4. Order Type & Options</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <!-- Audio Order -->
                            <div class="col-md-6">
                                <h6 class="text-warning mb-3">Audio Order</h6>
                                <div class="mb-3">
                                    <strong>Audio Order:</strong>
                                    <?= $audio_order ? '<span class="badge bg-success ms-2">Yes</span>' : '<span class="badge bg-secondary ms-2">No</span>' ?>
                                    <?php if ($audio_order_rush): ?>
                                        <span class="badge bg-danger ms-2">RUSH (+$<?= $rush_audio_order ?>)</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($audio_deadline_date): ?>
                                <div class="mb-3">
                                    <strong>Audio Deadline:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($audio_deadline_date) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if ($audio_require_approval): ?>
                                <div class="mb-3">
                                    <span class="badge bg-warning text-dark">Requires Approval Before Shipping</span>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Video Order -->
                            <div class="col-md-6">
                                <h6 class="text-warning mb-3">Video Order</h6>
                                <div class="mb-3">
                                    <strong>Video Order:</strong>
                                    <?= $video_order ? '<span class="badge bg-success ms-2">Yes</span>' : '<span class="badge bg-secondary ms-2">No</span>' ?>
                                    <?php if ($video_order_rush): ?>
                                        <span class="badge bg-danger ms-2">RUSH (+$<?= $rush_video_order ?>)</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($video_deadline_date): ?>
                                <div class="mb-3">
                                    <strong>Video Deadline:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($video_deadline_date) ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if ($video_require_approval): ?>
                                <div class="mb-3">
                                    <span class="badge bg-warning text-dark">Requires Approval Before Shipping</span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 5. Content Details -->
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">5. Content Details</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <strong>Intro Line:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($intro_line) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Outro Line:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($outro_line) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Produced By:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($produced_by) ?></span>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <strong>Audio IDs:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($audio_ids) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Video IDs:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($video_ids) ?></span>
                                </div>
                                <div class="mb-3">
                                    <strong>Required Logos:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($required_logos) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 6. Ticketing Information -->
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">6. Ticketing Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <strong>On Sale Date/Time:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($on_sale_day_time) ?></span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <strong>Mention Reserved Seats:</strong><br>
                                    <span class="badge <?= $mention_reserve_seats === 'yes' ? 'bg-success' : 'bg-secondary' ?>">
                                        <?= ucfirst($mention_reserve_seats) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <strong>Ticket Info Locations:</strong><br>
                                    <span class="text-info"><?= htmlspecialchars($ticket_info_locations) ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 7. Audio/Video Spots -->
                <?php if (!empty($audio_spots_json) || !empty($video_spots_json)): ?>
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">7. Audio/Video Spots</h5>
                    </div>
                    <div class="card-body">
                        <div class="row g-3">
                            <?php if (!empty($audio_spots_json)): ?>
                            <div class="col-md-6 text-center">
                                <div class="card border-primary mb-3">
                                    <div class="card-header">AUDIO SPOTS</div>
                                    <div class="card-body">
                                        <?php
                                        $audio_spots = json_decode($audio_spots_json, true);
                                        $audio_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                                        $timings = [60, 30, 15, 10];

                                        foreach ($audio_rows as $index => $label):
                                            if (!empty($audio_spots[$index])): ?>
                                                <div class="mb-3">
                                                    <strong><?= htmlspecialchars($label) ?>:</strong><br>
                                                    <?php foreach ($audio_spots[$index] as $time): ?>
                                                        <span class="badge bg-primary me-1"><?= htmlspecialchars($time) ?>s</span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif;
                                        endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>

                            <?php if (!empty($video_spots_json)): ?>
                            <div class="col-md-6 text-center">
                                <div class="card border-secondary mb-3">
                                    <div class="card-header">VIDEO SPOTS</div>
                                    <div class="card-body">
                                        <?php
                                        $video_spots = json_decode($video_spots_json, true);
                                        $video_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                                        $timings = [30, 15, 10];

                                        foreach ($video_rows as $index => $label):
                                            if (!empty($video_spots[$index])): ?>
                                                <div class="mb-3">
                                                    <strong><?= htmlspecialchars($label) ?>:</strong><br>
                                                    <?php foreach ($video_spots[$index] as $time): ?>
                                                        <span class="badge bg-secondary me-1"><?= htmlspecialchars($time) ?>s</span>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php endif;
                                        endforeach; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- 8. Delivery Options -->
                <div class="card mb-4 bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">8. Delivery Options</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($comcast_delivery): ?>
                        <div class="mb-4">
                            <h6 class="text-warning mb-3"><i class="fas fa-broadcast-tower"></i> Comcast Ad Delivery</h6>

                            <?php if ($comcast_hd_delivery): ?>
                            <div class="mb-3">
                                <strong class="text-success">HD Delivery:</strong>
                                <?php if ($comcast_hd_station): ?>
                                    <br><strong>Station:</strong> <span class="text-info"><?= htmlspecialchars($comcast_hd_station) ?></span>
                                <?php endif; ?>
                                <br>
                                <?php if ($comcast_hd_standard_overnight): ?>
                                    <span class="badge bg-primary me-2">Standard Overnight</span>
                                <?php endif; ?>
                                <?php if ($comcast_hd_one_hour): ?>
                                    <span class="badge bg-warning text-dark me-2">1 Hour Rush</span>
                                <?php endif; ?>
                                <?php if ($comcast_hd_closed_caption): ?>
                                    <span class="badge bg-info me-2">Closed Caption</span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>

                            <?php if ($comcast_sd_delivery): ?>
                            <div class="mb-3">
                                <strong class="text-success">SD Delivery:</strong>
                                <?php if ($comcast_sd_station): ?>
                                    <br><strong>Station:</strong> <span class="text-info"><?= htmlspecialchars($comcast_sd_station) ?></span>
                                <?php endif; ?>
                                <br>
                                <?php if ($comcast_sd_standard_overnight): ?>
                                    <span class="badge bg-primary me-2">Standard</span>
                                <?php endif; ?>
                                <?php if ($comcast_sd_one_hour): ?>
                                    <span class="badge bg-warning text-dark me-2">1 Hour Rush</span>
                                <?php endif; ?>
                                <?php if ($comcast_sd_closed_caption): ?>
                                    <span class="badge bg-info me-2">Closed Caption</span>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($broadcast_link): ?>
                        <div class="mb-4">
                            <h6 class="text-warning mb-3"><i class="fas fa-link"></i> Broadcast Link</h6>
                            <?php if ($broadcast_link_emails): ?>
                                <strong>Emails:</strong> <span class="text-info"><?= htmlspecialchars($broadcast_link_emails) ?></span><br>
                            <?php endif; ?>
                            <?php if ($broadcast_custom_file_spec): ?>
                                <strong>File Spec:</strong> <span class="text-info"><?= htmlspecialchars($broadcast_custom_file_spec) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($web_dub): ?>
                        <div class="mb-4">
                            <h6 class="text-warning mb-3"><i class="fas fa-globe"></i> Web Dub</h6>
                            <?php if ($web_dub_emails): ?>
                                <strong>Emails:</strong> <span class="text-info"><?= htmlspecialchars($web_dub_emails) ?></span><br>
                            <?php endif; ?>
                            <?php if ($web_dub_custom_file_spec): ?>
                                <strong>File Spec:</strong> <span class="text-info"><?= htmlspecialchars($web_dub_custom_file_spec) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if ($venue_files): ?>
                        <div class="mb-4">
                            <h6 class="text-warning mb-3"><i class="fas fa-building"></i> Venue Files</h6>
                            <?php if ($venue_files_emails): ?>
                                <strong>Emails:</strong> <span class="text-info"><?= htmlspecialchars($venue_files_emails) ?></span><br>
                            <?php endif; ?>
                            <?php if ($venue_files_custom_file_spec): ?>
                                <strong>File Spec:</strong> <span class="text-info"><?= htmlspecialchars($venue_files_custom_file_spec) ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <?php if (!$comcast_delivery && !$broadcast_link && !$web_dub && !$venue_files): ?>
                            <p class="text-muted">No delivery options selected.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- 9. Additional Information -->
                <?php if ($custom_isci || $special_instructions || $notes): ?>
                <div class="card bg-dark text-white border-secondary">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">9. Additional Information</h5>
                    </div>
                    <div class="card-body">
                        <?php if ($custom_isci): ?>
                        <div class="mb-3">
                            <strong>Custom ISCI:</strong><br>
                            <span class="text-info"><?= htmlspecialchars($custom_isci) ?></span>
                        </div>
                        <?php endif; ?>

                        <?php if ($special_instructions): ?>
                        <div class="mb-3">
                            <strong>Special Instructions:</strong><br>
                            <span class="text-info"><?= nl2br(htmlspecialchars($special_instructions)) ?></span>
                        </div>
                        <?php endif; ?>

                        <?php if ($notes): ?>
                        <div class="mb-3">
                            <strong>Notes:</strong><br>
                            <span class="text-info"><?= nl2br(htmlspecialchars($notes)) ?></span>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
