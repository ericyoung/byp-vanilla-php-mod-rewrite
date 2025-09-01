<?php
require_once __DIR__ . '/../../../../includes/db.php';
require_once __DIR__ . '/../../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('create_orders'); // or 'edit_orders' if you have it

$conn       = db_connect();
$csrf_token = generate_csrf_token();
$errors     = [];
$page_title = 'Edit Audio/Video Order';

$order_id = (int)($_GET['id'] ?? 0);
if ($order_id <= 0) {
  http_response_code(404);
  exit('Order not found.');
}

/** Lookup lists (same as add page) */
$clients = $conn->query("
  SELECT clients.id as client_id, companies.id as company_id, users.full_name, users.email, users.primary_phone, companies.company_name
  FROM users
  INNER JOIN clients  ON clients.user_id = users.id
  INNER JOIN companies ON companies.id   = clients.company_id
  WHERE users.role IN ('client','client_admin')
  ORDER BY users.full_name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$settings = ['invoice_cost_av_order'=>null, 'av_rush_audio_order'=>null, 'av_rush_video_order'=>null];
$stmt = $conn->query("SELECT setting_key, setting_value FROM settings
  WHERE setting_key IN ('invoice_cost_av_order','av_rush_audio_order','av_rush_video_order')");
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) $settings[$row['setting_key']] = $row['setting_value'];

$rush_audio_order = number_format((float)$settings['av_rush_audio_order'], 2);
$rush_video_order = number_format((float)$settings['av_rush_video_order'], 2);

$tours = $conn->query("
  SELECT
    t.id AS tour_id, t.tour_name, t.intro_line, t.outro_line, t.produced_by,
    COALESCE(GROUP_CONCAT(DISTINCT CASE WHEN ta.headliner = 1 THEN a.artist_name END ORDER BY a.artist_name SEPARATOR ', '),'') AS headliner,
    COALESCE(GROUP_CONCAT(DISTINCT CASE WHEN ta.headliner = 0 THEN a.artist_name END ORDER BY a.artist_name SEPARATOR ', '),'') AS support
  FROM tours t
  LEFT JOIN tours_artists ta ON ta.tour_id = t.id
  LEFT JOIN artists a        ON a.id = ta.artist_id
  GROUP BY t.id, t.tour_name, t.intro_line, t.outro_line, t.produced_by
  ORDER BY t.tour_name
")->fetchAll(PDO::FETCH_ASSOC);

$artists = $conn->query("SELECT id, artist_name FROM artists WHERE enabled=1 ORDER BY artist_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$venues  = $conn->query("SELECT DISTINCT * FROM venues WHERE enabled=1 ORDER BY venue_name ASC")->fetchAll(PDO::FETCH_ASSOC);

/** Load existing order */
$stmt = $conn->prepare("
  SELECT o.*, av.*
  FROM orders o
  JOIN orders_audio_video av ON av.order_id = o.id
  WHERE o.id = :id
");
$stmt->execute([':id' => $order_id]);
$current = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$current) { http_response_code(404); exit('Order not found.'); }

/** Hydrate variables used by the form (same names as add page where possible) */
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
$venue_id             = $current['venue_id'] ?? ''; // now hydrated from DB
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
$mention_reserve_seats= $current['mention_reserve_seats'] ?? 'no';
$ticket_info_locations= $current['ticket_info_locations'] ?? '';

$custom_isci          = $current['custom_isci'] ?? '';
$special_instructions = $current['special_instructions'] ?? '';

$comcast_delivery     = (int)($current['comcast_delivery'] ?? 0);
$comcast_hd_delivery  = (int)($current['comcast_hd_delivery'] ?? 0);
$comcast_hd_station   = $current['comcast_hd_station'] ?? '';
$comcast_hd_standard_overnight = (int)($current['comcast_hd_standard_overnight'] ?? 0);
$comcast_hd_one_hour          = (int)($current['comcast_hd_one_hour'] ?? 0);
$comcast_hd_closed_caption    = (int)($current['comcast_hd_closed_caption'] ?? 0);

$comcast_sd_delivery  = (int)($current['comcast_sd_delivery'] ?? 0);
$comcast_sd_station   = $current['comcast_sd_station'] ?? '';
$comcast_sd_standard_overnight = (int)($current['comcast_sd_standard_overnight'] ?? 0);
$comcast_sd_one_hour          = (int)($current['comcast_sd_one_hour'] ?? 0);
$comcast_sd_closed_caption    = (int)($current['comcast_sd_closed_caption'] ?? 0);

$broadcast_link             = (int)($current['broadcast_link'] ?? 0);
$broadcast_link_emails      = $current['broadcast_link_emails'] ?? '';
$broadcast_custom_file_spec = $current['broadcast_custom_file_spec'] ?? '';

$web_dub                 = (int)($current['web_dub'] ?? 0);
$web_dub_emails          = $current['web_dub_emails'] ?? '';
$web_dub_custom_file_spec= $current['web_dub_custom_file_spec'] ?? '';

$venue_files                 = (int)($current['venue_files'] ?? 0);
$venue_files_emails          = $current['venue_files_emails'] ?? '';
$venue_files_custom_file_spec= $current['venue_files_custom_file_spec'] ?? '';

$audio_spots_json        = $current['audio_spots_json'] ?? null;
$video_spots_json        = $current['video_spots_json'] ?? null;

$notes    = $current['notes'] ?? '';
$enabled  = (int)($current['enabled'] ?? 1);

/** Linked IDs for tour/venue */
$tour_id  = $current['tour_id']  ?? '';
$venue_id = $current['venue_id'] ?? '';

/** Optional fields used by form UI but maybe not persisted yet */
$audio_deadline_date    = $current['audio_deadline_date']    ?? '';
$video_deadline_date    = $current['video_deadline_date']    ?? '';
$audio_require_approval = (int)($current['audio_require_approval'] ?? 0);
$video_require_approval = (int)($current['video_require_approval'] ?? 0);
$audio_delivery_emails  = $current['audio_delivery_emails']  ?? '[]';

/** Handle UPDATE */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $csrf = $_POST['csrf_token'] ?? '';
  if (!validate_csrf_token($csrf)) $errors[] = 'Invalid CSRF token.';

  // collect/validate (mirror your add page)
  $company_id     = (int)($_POST['company_id']     ?? 0);
  $client_id      = (int)($_POST['client_id']      ?? 0);
  $account_rep_id = (int)($_POST['account_rep_id'] ?? 0);
  $purchase_order = trim($_POST['purchase_order'] ?? '');

  $promoter_name    = trim($_POST['promoter_name']    ?? '');
  $promoter_company = trim($_POST['promoter_company'] ?? '');
  $promoter_email   = trim($_POST['promoter_email']   ?? '');
  $promoter_phone   = trim($_POST['promoter_phone']   ?? '');

  $headliner           = trim($_POST['headliner']           ?? '');
  $support             = trim($_POST['support']             ?? '');
  $venue               = trim($_POST['venue']               ?? '');
  $venue_mention_the   = isset($_POST['venue_mention_the']) ? 1 : 0;
  $market              = trim($_POST['market']              ?? '');
  $event_dates_in      = $_POST['event_dates']              ?? '';
  $event_times_in      = $_POST['event_times']              ?? '';
  $custom_string_dates = trim($_POST['custom_string_dates'] ?? '');
  $tour_id             = (int)($_POST['tour_id']            ?? 0);
  $venue_id            = (int)($_POST['venue_id']           ?? 0);

  $intro_line  = trim($_POST['intro_line']  ?? '');
  $outro_line  = trim($_POST['outro_line']  ?? '');
  $produced_by = trim($_POST['produced_by'] ?? '');
  $audio_ids   = trim($_POST['audio_ids']   ?? '');
  $video_ids   = trim($_POST['video_ids']   ?? '');
  $required_logos = trim($_POST['required_logos'] ?? '');

  $on_sale_day_time      = trim($_POST['on_sale_day_time'] ?? '');
  $mention_reserve_seats = in_array(($_POST['mention_reserve_seats'] ?? 'no'), ['yes','no'], true) ? $_POST['mention_reserve_seats'] : 'no';
  $ticket_info_locations = trim($_POST['ticket_info_locations'] ?? '');

  $custom_isci          = trim($_POST['custom_isci']          ?? '');
  $special_instructions = trim($_POST['special_instructions'] ?? '');

  $audio_order          = isset($_POST['audio_order']) ? 1 : 0;
  $audio_order_rush     = isset($_POST['audio_order_rush']) ? 1 : 0;
  $audio_deadline_date  = !empty($_POST['audio_deadline_date']) ? $_POST['audio_deadline_date'] : null;
  $audio_require_approval = isset($_POST['audio_require_approval']) ? 1 : 0;

  $video_order          = isset($_POST['video_order']) ? 1 : 0;
  $video_order_rush     = isset($_POST['video_order_rush']) ? 1 : 0;
  $video_deadline_date  = !empty($_POST['video_deadline_date']) ? $_POST['video_deadline_date'] : null;
  $video_require_approval = isset($_POST['video_require_approval']) ? 1 : 0;

  $comcast_delivery            = isset($_POST['comcast_delivery']) ? 1 : 0;
  $comcast_hd_delivery         = isset($_POST['comcast_hd_delivery']) ? 1 : 0;
  $comcast_hd_station          = trim($_POST['comcast_hd_station'] ?? '');
  $comcast_hd_standard_overnight = isset($_POST['comcast_hd_standard_overnight']) ? 1 : 0;
  $comcast_hd_one_hour         = isset($_POST['comcast_hd_one_hour']) ? 1 : 0;
  $comcast_hd_closed_caption   = isset($_POST['comcast_hd_closed_caption']) ? 1 : 0;

  $comcast_sd_delivery         = isset($_POST['comcast_sd_delivery']) ? 1 : 0;
  $comcast_sd_station          = trim($_POST['comcast_sd_station'] ?? '');
  $comcast_sd_standard_overnight = isset($_POST['comcast_sd_standard_overnight']) ? 1 : 0;
  $comcast_sd_one_hour         = isset($_POST['comcast_sd_one_hour']) ? 1 : 0;
  $comcast_sd_closed_caption   = isset($_POST['comcast_sd_closed_caption']) ? 1 : 0;

  $broadcast_link              = isset($_POST['broadcast_link']) ? 1 : 0;
  $broadcast_link_emails       = trim($_POST['broadcast_link_emails'] ?? '');
  $broadcast_custom_file_spec  = trim($_POST['broadcast_custom_file_spec'] ?? '');

  $web_dub                     = isset($_POST['web_dub']) ? 1 : 0;
  $web_dub_emails              = trim($_POST['web_dub_emails'] ?? '');
  $web_dub_custom_file_spec    = trim($_POST['web_dub_custom_file_spec'] ?? '');

  $venue_files                 = isset($_POST['venue_files']) ? 1 : 0;
  $venue_files_emails          = trim($_POST['venue_files_emails'] ?? '');
  $venue_files_custom_file_spec= trim($_POST['venue_files_custom_file_spec'] ?? '');

  // optional UI-only fields
  $audio_deadline_date    = trim($_POST['audio_deadline_date'] ?? '');
  $video_deadline_date    = trim($_POST['video_deadline_date'] ?? '');
  $audio_require_approval = isset($_POST['audio_require_approval']) ? 1 : 0;
  $video_require_approval = isset($_POST['video_require_approval']) ? 1 : 0;

  $event_dates = is_array($event_dates_in) ? json_encode(array_values($event_dates_in)) : (string)$event_dates_in;
  $event_times = is_array($event_times_in) ? json_encode(array_values($event_times_in)) : (string)$event_times_in;

  if ($company_id <= 0)     $errors[] = 'Company is required.';
  if ($client_id <= 0)      $errors[] = 'Client is required.';
  if ($headliner === '')    $errors[] = 'Headliner is required.';
  if ($venue === '')        $errors[] = 'Venue is required.';
  if ($market === '')       $errors[] = 'Market is required.';
  if ($event_dates === '')  $errors[] = 'Event dates are required.';
  if ($custom_string_dates === '') $errors[] = 'Custom string dates are required.';

  if (!$errors) {
    try {
      $conn->beginTransaction();

      // Update parent
      $stmt = $conn->prepare("
        UPDATE orders
           SET company_id = :company_id,
               client_id  = :client_id,
               account_rep_id = :account_rep_id,
               purchase_order = :purchase_order
         WHERE id = :id
      ");
      $stmt->execute([
        ':company_id'     => $company_id,
        ':client_id'      => $client_id,
        ':account_rep_id' => $account_rep_id,
        ':purchase_order' => $purchase_order,
        ':id'             => $order_id,
      ]);

      // Update child (includes tour_id, venue_id)
      $stmt = $conn->prepare("
        UPDATE orders_audio_video SET
          promoter_name = :promoter_name,
          promoter_company = :promoter_company,
          promoter_email = :promoter_email,
          promoter_phone = :promoter_phone,
          headliner = :headliner,
          support = :support,
          venue = :venue,
          venue_mention_the = :venue_mention_the,
          market = :market,
          event_dates = :event_dates,
          event_times = :event_times,
          custom_string_dates = :custom_string_dates,
          intro_line = :intro_line,
          outro_line = :outro_line,
          produced_by = :produced_by,
          audio_ids = :audio_ids,
          video_ids = :video_ids,
          required_logos = :required_logos,
          on_sale_day_time = :on_sale_day_time,
          mention_reserve_seats = :mention_reserve_seats,
          ticket_info_locations = :ticket_info_locations,
          custom_isci = :custom_isci,
          special_instructions = :special_instructions,

          audio_order = :audio_order,
          audio_order_rush = :audio_order_rush,
          audio_deadline_date = :audio_deadline_date,
          audio_require_approval = :audio_require_approval,

          video_order = :video_order,
          video_order_rush = :video_order_rush,
          video_deadline_date = :video_deadline_date,
          video_require_approval = :video_require_approval,

          comcast_delivery = :comcast_delivery,
          comcast_hd_delivery = :comcast_hd_delivery,
          comcast_hd_station = :comcast_hd_station,
          comcast_hd_standard_overnight = :comcast_hd_standard_overnight,
          comcast_hd_one_hour = :comcast_hd_one_hour,
          comcast_hd_closed_caption = :comcast_hd_closed_caption,

          comcast_sd_delivery = :comcast_sd_delivery,
          comcast_sd_station = :comcast_sd_station,
          comcast_sd_standard_overnight = :comcast_sd_standard_overnight,
          comcast_sd_one_hour = :comcast_sd_one_hour,
          comcast_sd_closed_caption = :comcast_sd_closed_caption,

          broadcast_link = :broadcast_link,
          broadcast_link_emails = :broadcast_link_emails,
          broadcast_custom_file_spec = :broadcast_custom_file_spec,

          web_dub = :web_dub,
          web_dub_emails = :web_dub_emails,
          web_dub_custom_file_spec = :web_dub_custom_file_spec,

          venue_files = :venue_files,
          venue_files_emails = :venue_files_emails,
          venue_files_custom_file_spec = :venue_files_custom_file_spec,

          audio_spots_json = :audio_spots_json,
          video_spots_json = :video_spots_json,

          notes = :notes,
          tour_id = :tour_id,
          venue_id = :venue_id
        WHERE order_id = :order_id
      ");
      $stmt->execute([
        'promoter_name'    => $promoter_name,
        'promoter_company' => $promoter_company,
        'promoter_email'   => $promoter_email,
        'promoter_phone'   => $promoter_phone,

        'headliner'        => $headliner,
        'support'          => $support,
        'venue'            => $venue,
        'venue_mention_the'=> $venue_mention_the,
        'market'           => $market,

        'event_dates'         => $event_dates,
        'event_times'         => $event_times,
        'custom_string_dates' => $custom_string_dates,

        'intro_line'  => $intro_line,
        'outro_line'  => $outro_line,
        'produced_by' => $produced_by,
        'audio_ids'   => $audio_ids,
        'video_ids'   => $video_ids,
        'required_logos' => $required_logos,

        'on_sale_day_time'      => $on_sale_day_time,
        'mention_reserve_seats' => $mention_reserve_seats,
        'ticket_info_locations' => $ticket_info_locations,

        'custom_isci'          => $custom_isci,
        'special_instructions' => $special_instructions,

        'audio_order'          => $audio_order,
        'audio_order_rush'     => $audio_order_rush,
        'audio_deadline_date'  => $audio_deadline_date,
        'audio_require_approval' => $audio_require_approval,

        'video_order'          => $video_order,
        'video_order_rush'     => $video_order_rush,
        'video_deadline_date'  => $video_deadline_date,
        'video_require_approval' => $video_require_approval,

        'comcast_delivery'            => $comcast_delivery,
        'comcast_hd_delivery'         => $comcast_hd_delivery,
        'comcast_hd_station'          => $comcast_hd_station,
        'comcast_hd_standard_overnight'=> $comcast_hd_standard_overnight,
        'comcast_hd_one_hour'         => $comcast_hd_one_hour,
        'comcast_hd_closed_caption'   => $comcast_hd_closed_caption,

        'comcast_sd_delivery'         => $comcast_sd_delivery,
        'comcast_sd_station'          => $comcast_sd_station,
        'comcast_sd_standard_overnight'=> $comcast_sd_standard_overnight,
        'comcast_sd_one_hour'         => $comcast_sd_one_hour,
        'comcast_sd_closed_caption'   => $comcast_sd_closed_caption,

        'broadcast_link'              => $broadcast_link,
        'broadcast_link_emails'       => $broadcast_link_emails,
        'broadcast_custom_file_spec'  => $broadcast_custom_file_spec,

        'web_dub'                     => $web_dub,
        'web_dub_emails'              => $web_dub_emails,
        'web_dub_custom_file_spec'    => $web_dub_custom_file_spec,

        'venue_files'                 => $venue_files,
        'venue_files_emails'          => $venue_files_emails,
        'venue_files_custom_file_spec'=> $venue_files_custom_file_spec,

        // Keep existing if not posted
        'audio_spots_json' => isset($_POST['audio_spots_json']) ? (string)$_POST['audio_spots_json'] : $audio_spots_json,
        'video_spots_json' => isset($_POST['video_spots_json']) ? (string)$_POST['video_spots_json'] : $video_spots_json,

        'notes'   => $notes,

        'tour_id'  => $tour_id,
        'venue_id' => $venue_id,
        'order_id' => $order_id,
      ]);

      $conn->commit();
      $_SESSION['flash_success'] = "✅ Order updated.";
      header("Location: " . BASE_URL . "/employee/orders/av/edit?id=" . $order_id);
      exit;
    } catch (Throwable $e) {
      if ($conn->inTransaction()) $conn->rollBack();
      $errors[] = 'Failed to update order.';
      // $errors[] = $e->getMessage(); // enable during dev
    }
  }
}

/** Heuristic for audio/video order master toggles */
$audio_order_checked = !empty($audio_spots_json) || !empty($audio_deadline_date) || $audio_require_approval;
$video_order_checked = !empty($video_spots_json) || !empty($video_deadline_date) || $video_require_approval;

/** View */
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

      <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
          <h1 class="text-white mb-1">Edit Audio/Video Order #<?= (int)$order_id ?></h1>
          <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
              <li class="breadcrumb-item"><a href="<?= BASE_URL ?>" class="text-light">Dashboard</a></li>
              <li class="breadcrumb-item"><a href="<?= BASE_URL ?>/employee/orders/list" class="text-light">Orders</a></li>
              <li class="breadcrumb-item active text-secondary" aria-current="page">Edit Order #<?= $order_id ?></li>
            </ol>
          </nav>
        </div>
      </div>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
          <ul class="mb-0">
            <?php foreach ($errors as $e): ?>
              <li><?= htmlspecialchars($e) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <div class="card bg-dark border-light text-white mt-3 mb-4 p-3 p-md-4">
        <form id="audio-video-order-form" method="post" class="rounded needs-validation" novalidate>
            <input type="hidden" name="revision_of_order_id" value="<?= htmlspecialchars($revision_of_order_id ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="audio_spots_json" id="audio_spots_json" value="<?= htmlspecialchars($audio_spots_json ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="video_spots_json" id="video_spots_json" value="<?= htmlspecialchars($video_spots_json ?? '', ENT_QUOTES, 'UTF-8') ?>">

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
                          <input type="hidden" name="client_id"  value="<?= htmlspecialchars($client_id ?? '', ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="company_id" value="<?= htmlspecialchars($company_id ?? '', ENT_QUOTES, 'UTF-8') ?>">

                          <div class="mb-3">
                              <label class="form-label">Promoter Name</label>
                              <input type="text" name="promoter_name" class="form-control"
                                     value="<?= htmlspecialchars($promoter_name ?? '', ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
                          </div>
                          <div class="mb-3">
                              <label class="form-label">Promoter Company</label>
                              <input type="text" name="promoter_company" class="form-control"
                                     value="<?= htmlspecialchars($promoter_company ?? '', ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
                          </div>
                      </div>
                      <div class="col-md-6 col-12">
                          <div class="mb-3">
                              <label class="form-label">Promoter Email</label>
                              <input type="email" name="promoter_email" class="form-control"
                                     value="<?= htmlspecialchars($promoter_email ?? '', ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
                          </div>
                          <div class="mb-3">
                              <label class="form-label">Promoter Phone</label>
                              <input type="text" name="promoter_phone" class="form-control"
                                     value="<?= htmlspecialchars($promoter_phone ?? '', ENT_QUOTES, 'UTF-8') ?>"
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
                                  <input type="text" name="purchase_order" autocomplete="off" class="form-control" value="<?= htmlspecialchars($purchase_order ?? '', ENT_QUOTES, 'UTF-8') ?>" pattern="^[A-Za-z0-9\s\-_]+$">
                              </div>
                          </div>
                          <div class="col-md-6 col-12"><div class="mb-3"></div></div>

                          <!-- Left Column -->
                          <div class="col-md-6 col-12">
                              <!-- Audio Order + RUSH -->
                              <div class="mb-3 d-flex flex-column flex-sm-row align-items-start">
                                  <div class="form-check form-switch me-sm-4">
                                      <input class="form-check-input" type="checkbox" value="1" id="audio_order" name="audio_order" <?= $audio_order_checked ? 'checked' : '' ?>>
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
                                      value="<?= htmlspecialchars($audio_deadline_date ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                  >
                              </div>

                              <!-- Approval Switch -->
                              <div class="form-check form-switch mb-3">
                                  <input class="form-check-input" type="checkbox" value="1" id="audio_require_approval" name="audio_require_approval" <?= $audio_require_approval ? 'checked' : '' ?>>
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
                                      <input class="form-check-input" type="checkbox" value="1" id="video_order" name="video_order" <?= $video_order_checked ? 'checked' : '' ?>>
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
                                      value="<?= htmlspecialchars($video_deadline_date ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                  >
                              </div>

                              <!-- Approval Switch -->
                              <div class="form-check form-switch mb-3">
                                  <input class="form-check-input" type="checkbox" value="1" id="video_require_approval" name="video_require_approval" <?= $video_require_approval ? 'checked' : '' ?>>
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
                  <input type="hidden" name="tour_id" id="tour_id" value="<?= htmlspecialchars($tour_id ?? '', ENT_QUOTES, 'UTF-8') ?>">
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
                                <textarea autocomplete="off" name="headliner" id="headliner" rows="3" cols="50" required class="form-control"><?= htmlspecialchars($headliner ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                                  <div class="invalid-feedback">Headliner is required</div>
                              </div>
                          </div>
                      </div>
                      <div class="row g-3 mt-1">
                          <div class="col-md-12 col-12">
                              <div class="mb-12">
                                  <label class="form-label">Support</label><br>
                                  <textarea autocomplete="off" name="support" id="support" rows="3" cols="50" class="form-control"><?= htmlspecialchars($support ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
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

                              <input type="hidden" name="venue_id" id="venue_id" value="<?= htmlspecialchars($venue_id ?? '', ENT_QUOTES, 'UTF-8') ?>">

                              <input
                                type="text"
                                id="venue_input"
                                autocomplete="off"
                                name="venue"
                                class="form-control"
                                value="<?= htmlspecialchars($venue ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                required
                              >
                              <div class="invalid-feedback">Venue is required</div>
                            </div>
                          </div>


                          <div class="col-md-4 col-12">
                              <div class="mb-12 mt-3"><br>
                                  <div class="form-check form-switch">
                                      <input class="form-check-input" role="switch" type="checkbox" value="1" id="venue_mention_the" name="venue_mention_the" <?= $venue_mention_the ? 'checked' : '' ?>>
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
                                      <input type="text" autocomplete="off" name="market" class="form-control" value="<?= htmlspecialchars($market ?? '', ENT_QUOTES, 'UTF-8') ?>" required>
                                      <div class="invalid-feedback">City/Market is required</div>
                                  </div>
                              </div>
                          </div>

                          <?php
                          // Use POST values if coming back from a validation error; else use DB values
                          $ed = isset($_POST['event_dates']) ? (array)$_POST['event_dates'] : (is_array($event_dates) ? $event_dates : []);
                          $et = isset($_POST['event_times']) ? (array)$_POST['event_times'] : (is_array($event_times) ? $event_times : []);
                          $max = max(count($ed), count($et), 1);
                          ?>

                          <div id="event-dates-container" class="row g-3 bg-dark rounded">
                              <?php for ($i = 0; $i < $max; $i++): ?>
                                  <div class="event-date-block col-md-8">
                                      <div class="row g-3 align-items-end">
                                          <div class="col-md-4 col-12">
                                              <label class="form-label">Event Date <span class="text-danger">*</span></label>
                                              <input type="date" name="event_dates[]"
                                                     class="form-control"
                                                     value="<?= htmlspecialchars($ed[$i] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                     required>
                                          </div>
                                          <div class="col-md-6 col-12">
                                              <label class="form-label">Event Time/s</label>
                                              <input type="text"
                                                     name="event_times[]"
                                                     class="form-control"
                                                     value="<?= htmlspecialchars($et[$i] ?? '', ENT_QUOTES, 'UTF-8') ?>"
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
                                  <textarea name="custom_string_dates" rows="3" cols="50" class="form-control mt-2" placeholder="Example: Two shows every Friday in July, at 5pm and 8pm"><?= htmlspecialchars($custom_string_dates ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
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
                                  <textarea name="intro_line" rows="3" cols="50" class="form-control"><?= htmlspecialchars($intro_line ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                              </div>
                          </div>
                      </div>
                      <div class="row g-3 mt-1">
                          <div class="col-md-12 col-12">
                              <div class="mb-12">
                                  <label class="form-label">Outro Line</label><br>
                                  <textarea name="outro_line" rows="3" cols="50" class="form-control"><?= htmlspecialchars($outro_line ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                              </div>
                          </div>
                      </div>
                      <div class="row g-3 mt-1">
                          <div class="col-md-12 col-12">
                              <div class="mb-12">
                                  <label class="form-label">Produced By</label><br>
                                  <textarea name="produced_by" rows="3" cols="50" class="form-control"><?= htmlspecialchars($produced_by ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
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
                                              <textarea name="audio_ids" rows="3" cols="50" class="form-control"><?= htmlspecialchars($audio_ids ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                                          </div>
                                      </div>
                                      <div class="col-md-6 col-12">
                                          <div class="mb-12">
                                              <label class="form-label">Video IDs</label><br>
                                              <textarea name="video_ids" rows="3" cols="50" class="form-control"><?= htmlspecialchars($video_ids ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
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
                                  <input type="text" name="required_logos" class="form-control" value="<?= htmlspecialchars($required_logos ?? '', ENT_QUOTES, 'UTF-8') ?>">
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
                                  <input type="text" name="on_sale_day_time" autocomplete="off" class="form-control" value="<?= htmlspecialchars($on_sale_day_time ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                  <div id="inputHelp" class="form-text">Only list date if required. Otherwise, only day and time will be mentioned in pre-sale spot.</div>
                              </div>
                          </div>
                          <div class="col-md-6 col-12">
                              <div class="mb-3 mx-4">
                                  <label class="form-label">Mention Reserve Seats</label><br>
                                  <?php $mention_reserve_seats = $mention_reserve_seats ?? 'no'; ?>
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
                                      <textarea name="ticket_info_locations" rows="3" cols="50" class="form-control"><?= htmlspecialchars($ticket_info_locations ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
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
                                      $audio_spots = json_decode($audio_spots_json ?? '[]', true);
                                      $audio_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                                      $timings = [60, 30, 15, 10];
                                    ?>

                                    <p class="card-text">
                                        <?php foreach ($audio_rows as $index => $label): ?>
                                            <div class="mb-3">
                                                <label class="form-label d-block mb-2"><?= htmlspecialchars($label) ?></label>
                                                <?php foreach ($timings as $time): ?>
                                                    <?php $isChecked = !empty($audio_spots[$index]) && in_array($time, $audio_spots[$index]); ?>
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
                                    $video_spots = json_decode($video_spots_json ?? '[]', true);
                                    $video_rows = ['Presale', 'On Sale Now', 'Week Of', 'Day Prior', 'Day Of', 'Now Through'];
                                    $timings = [30, 15, 10];
                                    ?>

                                    <p class="card-text">
                                        <?php foreach ($video_rows as $index => $label): ?>
                                            <div class="mb-3">
                                                <label class="form-label d-block mb-2"><?= htmlspecialchars($label) ?></label>
                                                <?php foreach ($timings as $time): ?>
                                                    <?php $isChecked = !empty($video_spots[$index]) && in_array($time, $video_spots[$index]); ?>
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
                                  <input type="text" name="custom_isci" autocomplete="off" class="form-control" value="<?= htmlspecialchars($custom_isci ?? '', ENT_QUOTES, 'UTF-8') ?>">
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
                                  <textarea name="special_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($special_instructions ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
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
                                  <input type="hidden" name="audio_delivery_emails" id="audio_delivery_emails" value='<?= htmlspecialchars($audio_delivery_emails ?? "[]", ENT_QUOTES, "UTF-8") ?>'>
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
                                  <input class="form-check-input btn-check" type="checkbox" id="comcast_delivery" name="comcast_delivery" <?= $comcast_delivery ? 'checked' : '' ?>>
                                  <label class="btn btn-outline-primary w-100 text-start" for="comcast_delivery">Comcast Ad Delivery</label>
                              </div>

                              <!-- Nested HD/SD options -->
                              <div id="comcast_hd_sd_options" class="ms-4 <?= $comcast_delivery ? '' : 'd-none' ?> mt-2">
                                  <div class="form-check mb-2">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_delivery" name="comcast_hd_delivery" <?= $comcast_hd_delivery ? 'checked' : '' ?>>
                                      <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_delivery">HD Delivery</label>
                                  </div>
                                  <div class="form-check mb-3">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_delivery" name="comcast_sd_delivery" <?= $comcast_sd_delivery ? 'checked' : '' ?>>
                                      <label class="btn btn-outline-primary w-100 text-start" for="comcast_sd_delivery">SD Delivery</label>
                                  </div>
                              </div>
                          </div>

                          <!-- Right Column -->
                          <div class="col-md-6 col-12">
                              <div id="comcast_hd_delivery_options" class="<?= $comcast_hd_delivery ? '' : 'd-none' ?>">
                                  <div class="mb-3">
                                      <label class="form-label">Station (HD Delivery)</label>
                                      <input type="text" class="form-control" name="comcast_hd_station" placeholder="Enter call letters or SYS code" value="<?= htmlspecialchars($comcast_hd_station ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                      <small class="form-text text-muted">Please enter call letters for broadcast stations and SYS Code for cable stations.</small>
                                  </div>
                                  <div class="form-check mb-2">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_standard_overnight" name="comcast_hd_standard_overnight" <?= $comcast_hd_standard_overnight ? 'checked' : '' ?>>
                                      <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_standard_overnight">Standard overnight : $85 per cut per station</label>
                                  </div>
                                  <div class="form-check mb-2">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_one_hour" name="comcast_hd_one_hour" <?= $comcast_hd_one_hour ? 'checked' : '' ?>>
                                      <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_one_hour">1 hour $150 per cut per station</label>
                                  </div>
                                  <div class="form-check mb-2">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_hd_closed_caption" name="comcast_hd_closed_caption" <?= $comcast_hd_closed_caption ? 'checked' : '' ?>>
                                      <label class="btn btn-outline-primary w-100 text-start" for="comcast_hd_closed_caption">Closed Caption $150 per cut</label><br><br>
                                  </div>
                              </div>

                              <div id="comcast_sd_delivery_options" class="<?= $comcast_sd_delivery ? '' : 'd-none' ?> mt-4">
                                  <div class="mb-3">
                                      <label class="form-label">Station (SD Delivery)</label>
                                      <input type="text" class="form-control" name="comcast_sd_station" placeholder="Enter call letters or SYS code" value="<?= htmlspecialchars($comcast_sd_station ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                      <small class="form-text text-muted">Please enter call letters for broadcast stations and SYS Code for cable stations.</small>
                                  </div>
                                  <div class="form-check mb-2">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_standard_overnight" name="comcast_sd_standard_overnight" <?= $comcast_sd_standard_overnight ? 'checked' : '' ?>>
                                      <label class="btn btn-outline-primary w-100 text-start" for="comcast_sd_standard_overnight">Standard: First 2 Cuts $85 / Additional cut $20 per cut per station</label>
                                  </div>
                                  <div class="form-check mb-2">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_one_hour" name="comcast_sd_one_hour" <?= $comcast_sd_one_hour ? 'checked' : '' ?>>
                                      <label class="btn btn-outline-primary w-100 text-start" for="comcast_sd_one_hour">1 Hour $150 1st cut $85 / Additional per cut per station</label>
                                  </div>
                                  <div class="form-check mb-2">
                                      <input class="form-check-input btn-check" type="checkbox" id="comcast_sd_closed_caption" name="comcast_sd_closed_caption" <?= $comcast_sd_closed_caption ? 'checked' : '' ?>>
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
                                  <input class="form-check-input btn-check" type="checkbox" id="broadcast_link" name="broadcast_link" <?= $broadcast_link ? 'checked' : '' ?>>
                                  <label class="btn btn-outline-primary w-100 text-start" for="broadcast_link">Broadcast Link</label>
                              </div>
                          </div>

                          <!-- Right Column -->
                          <div class="col-md-6 col-12">
                              <div id="broadcast_link_options" class="<?= $broadcast_link ? '' : 'd-none' ?>">
                                  <!-- Email Input -->
                                  <div class="mb-3">
                                      <label class="form-label text-danger">Cost $250 for first 2 cuts / $75 per cut after</label><br>
                                      <label class="form-label">Email address to receive link</label>
                                      <input type="email" class="form-control" name="broadcast_link_emails" value="<?= htmlspecialchars($broadcast_link_emails ?? '', ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="tooltip" title="Add client email if s/he is to receive link">
                                      <small class="form-text text-muted">
                                          BYP Broadcast link file specs .mov 1920 x 1080 H.264. If another file type is needed other than above please enter below.
                                      </small>
                                  </div>

                                  <!-- Custom File Specification Input -->
                                  <div class="mb-3">
                                      <label class="form-label">Custom File Specification</label>
                                      <input type="text" class="form-control" name="broadcast_custom_file_spec" value="<?= htmlspecialchars($broadcast_custom_file_spec ?? '', ENT_QUOTES, 'UTF-8') ?>"><br><br><br>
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
                                  <input class="form-check-input btn-check" type="checkbox" id="web_dub" name="web_dub" <?= $web_dub ? 'checked' : '' ?>>
                                  <label class="btn btn-outline-primary w-100 text-start" for="web_dub">Web Dub</label>
                              </div>
                          </div>

                          <!-- Right Column -->
                          <div class="col-md-6 col-12">
                              <div id="web_dub_options" class="<?= $web_dub ? '' : 'd-none' ?>">
                                  <!-- Email Input -->
                                  <div class="mb-3">
                                      <label class="form-label text-danger">Cost $125 for first cut / $75 per cut after</label><br>
                                      <label class="form-label">Email address to receive link</label>
                                      <input type="email" name="web_dub_emails" class="form-control" value="<?= htmlspecialchars($web_dub_emails ?? '', ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="tooltip" title="Add client email if s/he is to receive link">
                                      <small class="form-text text-muted">
                                          BYP web dub file specs .mp4 1080 h.264 rate 4–5mbps. If another file type is needed other than above please enter below
                                      </small>
                                  </div>

                                  <!-- Custom File Specification Input -->
                                  <div class="mb-3">
                                      <label class="form-label">Custom File Specification</label>
                                      <input type="text" class="form-control" name="web_dub_custom_file_spec" value="<?= htmlspecialchars($web_dub_custom_file_spec ?? '', ENT_QUOTES, 'UTF-8') ?>"><br><br><br>
                                  </div>
                              </div>
                          </div>
                      </div>

                      <!-- Venue Files -->
                      <div class="row g-4">
                          <!-- Left Column -->
                          <div class="col-md-6 col-12">
                              <!-- Venue Files Checkbox -->
                              <div class="form-check mb-3">
                                  <input class="form-check-input btn-check" type="checkbox" id="venue_files" name="venue_files" <?= $venue_files ? 'checked' : '' ?>>
                                  <label class="btn btn-outline-primary w-100 text-start" for="venue_files">Venue Files</label>
                              </div>
                          </div>

                          <!-- Right Column -->
                          <div class="col-md-6 col-12">
                              <div id="venue_files_options" class="<?= $venue_files ? '' : 'd-none' ?>">
                                  <!-- Email Input -->
                                  <div class="mb-3">
                                      <label class="form-label text-danger">Cost $150 for first cut / $75 per cut after</label><br>
                                      <label class="form-label">Email address to receive link for venue distribution</label>
                                      <input type="email" name="venue_files_emails" class="form-control" value="<?= htmlspecialchars($venue_files_emails ?? '', ENT_QUOTES, 'UTF-8') ?>" data-bs-toggle="tooltip" title="Add your email if you want to receive the link">
                                      <small class="form-text text-muted">
                                          BYP venue file specs .mov 1920 x 1080 H.264. If another file type is needed other than above please enter below
                                      </small>
                                  </div>

                                  <!-- Custom File Specification Input -->
                                  <div class="mb-3">
                                      <label class="form-label">Custom File Specification</label>
                                      <input type="text" class="form-control" name="venue_files_custom_file_spec" value="<?= htmlspecialchars($venue_files_custom_file_spec ?? '', ENT_QUOTES, 'UTF-8') ?>"><br><br><br>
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

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>

<script>
// Ensure shipping sections reflect initial checked state and recalc invoice on load
window.addEventListener('DOMContentLoaded', function () {
  // show/hide blocks based on current checked values
  const show = (el, on) => { if (!el) return; el.classList.toggle('d-none', !on); };

  const comcast = document.getElementById('comcast_delivery');
  const hd = document.getElementById('comcast_hd_delivery');
  const sd = document.getElementById('comcast_sd_delivery');
  show(document.getElementById('comcast_hd_sd_options'), comcast && comcast.checked);
  show(document.getElementById('comcast_hd_delivery_options'), hd && hd.checked);
  show(document.getElementById('comcast_sd_delivery_options'), sd && sd.checked);

  const bl = document.getElementById('broadcast_link');
  show(document.getElementById('broadcast_link_options'), bl && bl.checked);

  const wd = document.getElementById('web_dub');
  show(document.getElementById('web_dub_options'), wd && wd.checked);

  const vf = document.getElementById('venue_files');
  show(document.getElementById('venue_files_options'), vf && vf.checked);

  if (typeof updateInvoiceTotal === 'function') updateInvoiceTotal();
});

// Invoice helpers copied locally (if shared file missing)
const initialInvoiceCost = <?= json_encode((float)($settings['invoice_cost_av_order'] ?? 0)) ?>;
function updateInvoiceTotal() {
  let total = initialInvoiceCost || 0;
  document.querySelectorAll('input[data-invoice-cost]:checked').forEach(input => {
    const cost = parseFloat(input.dataset.invoiceCost || 0);
    const multiplierClass = input.dataset.invoiceMultiplier;
    let multiplier = 1;
    if (multiplierClass) multiplier = document.querySelectorAll(`.${multiplierClass}`).length || 1;
    total += cost * multiplier;
  });
  const el = document.getElementById('invoice-total');
  if (el) el.textContent = total.toFixed(2);
}

// Minimal listeners (if your shared JS isn't present)
(function () {
  const byId = (id) => document.getElementById(id);
  const toggle = (srcId, targetId) => {
    const src = byId(srcId), tgt = byId(targetId);
    if (!src || !tgt) return;
    src.addEventListener('change', () => tgt.classList.toggle('d-none', !src.checked));
  };
  toggle('comcast_delivery', 'comcast_hd_sd_options');
  toggle('comcast_hd_delivery', 'comcast_hd_delivery_options');
  toggle('comcast_sd_delivery', 'comcast_sd_delivery_options');
  toggle('broadcast_link', 'broadcast_link_options');
  toggle('web_dub', 'web_dub_options');
  toggle('venue_files', 'venue_files_options');

  // Add-more-dates cloning
  const addBtn = document.getElementById('add-more-dates');
  const container = document.getElementById('event-dates-container');
  addBtn?.addEventListener('click', function() {
    const first = container.querySelector('.event-date-block');
    const clone = first.cloneNode(true);
    clone.querySelectorAll('input').forEach(i => i.value = '');
    container.appendChild(clone);
  });
})();
</script>

<script>
// BOOTSTRAP JS VALIDATION LIGHT
document.addEventListener('DOMContentLoaded', function () {
  const inputs = document.querySelectorAll('input, textarea, select');
  inputs.forEach(input => {
    if (input.type === 'checkbox' || input.type === 'radio') return;
    input.addEventListener('input', function () {
      const isEmpty = input.value.trim() === '';
      if (isEmpty) { input.classList.remove('is-valid', 'is-invalid'); return; }
      if (input.checkValidity()) { input.classList.add('is-valid'); input.classList.remove('is-invalid'); }
      else { input.classList.add('is-invalid'); input.classList.remove('is-valid'); }
    });
    const isEmpty = input.value.trim() === '';
    if (!isEmpty) input.classList.add(input.checkValidity() ? 'is-valid' : 'is-invalid');
  });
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

  const triggerValidation = (input) => input?.dispatchEvent(new Event('input', { bubbles: true }));

  searchInput?.addEventListener('input', function () {
      const query = (searchInput.value || '').toLowerCase();
      let matches = 0;
      tableRows.forEach(row => {
          const name = (row.querySelector('td:nth-child(1)')?.textContent || '').toLowerCase();
          const company = (row.querySelector('td:nth-child(2)')?.textContent || '').toLowerCase();
          const match = name.includes(query) || company.includes(query);
          row.style.display = match ? '' : 'none';
          if (match) matches++;
      });
      if (noClientsMsg) noClientsMsg.style.display = matches === 0 ? 'block' : 'none';
  });

  document.querySelectorAll('.select-client-btn').forEach(button => {
      button.addEventListener('click', () => {
          const clientId        = document.querySelector('input[name="client_id"]');
          const companyId       = document.querySelector('input[name="company_id"]');
          const promoterName    = document.querySelector('input[name="promoter_name"]');
          const promoterEmail   = document.querySelector('input[name="promoter_email"]');
          const promoterPhone   = document.querySelector('input[name="promoter_phone"]');
          const promoterCompany = document.querySelector('input[name="promoter_company"]');

          clientId.value  = button.dataset.client_id || '';
          companyId.value = button.dataset.company_id || '';

          promoterName.value    = button.dataset.full_name || '';
          promoterEmail.value   = button.dataset.email || '';
          promoterPhone.value   = button.dataset.primary_phone || '';
          promoterCompany.value = button.dataset.company_name || '';

          [promoterName, promoterEmail, promoterPhone, promoterCompany].forEach(triggerValidation);

          clearBtn?.classList.remove('d-none');
          linkBadge?.classList.remove('d-none');

          document.activeElement.blur();
          bootstrap.Modal.getInstance(document.getElementById('clientModal'))?.hide();
      });
  });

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

  showUnlink(isLinked());

  tourSearch?.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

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

  document.querySelectorAll('.select-tour-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const id        = btn.dataset.tourId || '';
      const tourName  = btn.dataset.tourName || '';
      const headliner = btn.dataset.headliner || tourName;
      const support   = btn.dataset.support   || '';

      if (tourIdField) tourIdField.value = id;
      if (headTA)      headTA.value      = headliner;
      if (supportTA)   supportTA.value   = support;

      if (introTA && (btn.dataset.introLine ?? '') !== '')  introTA.value  = btn.dataset.introLine;
      if (outroTA && (btn.dataset.outroLine ?? '') !== '')  outroTA.value  = btn.dataset.outroLine;
      if (producedByTA && (btn.dataset.producedBy ?? '') !== '') producedByTA.value = btn.dataset.producedBy;

      [headTA, supportTA, introTA, outroTA, producedByTA].forEach(el => {
        el?.dispatchEvent(new Event('input', { bubbles: true }));
      });

      showUnlink(true);
      bootstrap.Modal.getInstance(document.getElementById('tourModal'))?.hide();
    });
  });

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

  // manual edits unlink — only for user typing, not programmatic fills
  [headTA, supportTA].forEach(el => {
    el?.addEventListener('input', (ev) => {
      if (!ev.isTrusted) return;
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

  showUnlink(isLinked());

  searchInput?.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });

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

  document.querySelectorAll('.select-venue-btn').forEach(button => {
    button.addEventListener('click', () => {
      const id = button.dataset.venueId || '';
      const v  = button.dataset.venue   || '';
      const c  = button.dataset.city    || '';
      const s  = button.dataset.state   || '';

      if (venueIdField) venueIdField.value = id;
      if (venueField)   venueField.value   = v;
      if (marketField)  marketField.value  = [c, s].filter(Boolean).join(', ');

      venueField?.dispatchEvent(new Event('input', { bubbles: true }));
      marketField?.dispatchEvent(new Event('input', { bubbles: true }));

      showUnlink(true);
      bootstrap.Modal.getInstance(document.getElementById('venueModal'))?.hide();
    });
  });

  unlinkVenueBtn?.addEventListener('click', (e) => {
    e.preventDefault();
    window.showConfirmUnlink?.({
      title: 'Unlink Venue?',
      body: 'This removes the venue link and clears the Venue and City/Market fields.',
      confirmText: 'Unlink venue',
      onConfirm: () => {
        if (venueIdField) venueIdField.value = '';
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

  // manual edits unlink — only for user typing, not programmatic fills
  [venueField, marketField].forEach(el => {
    el?.addEventListener('input', (ev) => {
      if (!ev.isTrusted) return;
      if (isLinked()) {
        venueIdField.value = '';
        showUnlink(false);
      }
    });
  });
});

// SHIPPING email list
document.addEventListener('DOMContentLoaded', function () {
  const emailInput = document.getElementById('emailInput');
  const addEmailBtn = document.getElementById('addEmailBtn');
  const emailList = document.getElementById('emailList');
  const emailJsonInput = document.getElementById('audio_delivery_emails');

  let emails = [];
  try {
    const existing = JSON.parse(emailJsonInput.value || '[]');
    if (Array.isArray(existing)) { emails = existing; renderEmailList(); }
  } catch(e){}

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
    emailJsonInput.value = JSON.stringify(emails);
  }
  addEmailBtn?.addEventListener('click', () => {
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
  emailList?.addEventListener('click', (e) => {
    if (e.target.tagName === 'BUTTON') {
      const index = parseInt(e.target.dataset.index);
      if (!isNaN(index)) {
        emails.splice(index, 1);
        renderEmailList();
      }
    }
  });
});

// SHIPPING toggles (clear when off)
function clearInputs(section) {
  section.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = false);
  section.querySelectorAll('input[type="text"]').forEach(input => input.value = '');
}
document.getElementById('comcast_delivery')?.addEventListener('change', function() {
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
document.getElementById('comcast_hd_delivery')?.addEventListener('change', function() {
  const hdSection = document.getElementById('comcast_hd_delivery_options');
  hdSection.classList.toggle('d-none', !this.checked);
  if (!this.checked) clearInputs(hdSection);
});
document.getElementById('comcast_sd_delivery')?.addEventListener('change', function() {
  const sdSection = document.getElementById('comcast_sd_delivery_options');
  sdSection.classList.toggle('d-none', !this.checked);
  if (!this.checked) clearInputs(sdSection);
});
document.getElementById('broadcast_link')?.addEventListener('change', function() {
  const section = document.getElementById('broadcast_link_options');
  section.classList.toggle('d-none', !this.checked);
  if (!this.checked) section.querySelectorAll('input').forEach(input => input.value = '');
});
document.getElementById('web_dub')?.addEventListener('change', function() {
  const section = document.getElementById('web_dub_options');
  section.classList.toggle('d-none', !this.checked);
  if (!this.checked) section.querySelectorAll('input').forEach(input => input.value = '');
});
document.getElementById('venue_files')?.addEventListener('change', function() {
  const section = document.getElementById('venue_files_options');
  section.classList.toggle('d-none', !this.checked);
  if (!this.checked) section.querySelectorAll('input').forEach(input => input.value = '');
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

<!-- Unlink confirmation modal -->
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

<script>
/** Unlink confirmation modal helper */
(function () {
  let pendingAction = null;

  const modalEl = document.getElementById('confirmUnlinkModal');
  const titleEl = modalEl?.querySelector('.modal-title');
  const bodyEl  = modalEl?.querySelector('.modal-body');
  const doBtn   = document.getElementById('confirmUnlinkDoBtn');
  const modal   = modalEl ? new bootstrap.Modal(modalEl) : null;

  function showConfirmUnlink({ title, body, confirmText, onConfirm }) {
    if (!modal) { onConfirm?.(); return; }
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

  window.showConfirmUnlink = showConfirmUnlink;
})();
document.addEventListener('hide.bs.modal', (e) => {
  if (e.target.contains(document.activeElement)) document.activeElement.blur();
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
  .was-validated .form-check-input:valid ~ .form-check-label { color: inherit; }
  .was-validated .form-check-input:valid { border-color: #dee2e6; background-color: #fff; }
  .was-validated .form-control:valid, .was-validated .form-check-input:valid { border-color: inherit; background-image: none; }
  .was-validated .form-control:valid:focus, .was-validated .form-check-input:valid:focus { box-shadow: none; }
  .btn-outline-danger.text-danger:hover { color: #fff !important; background-color: #dc3545; border-color: #dc3545; }
  @media (max-width: 768px) {
      #invoice-total-footer { font-size: 0.9rem; flex-direction: column; gap: 0.5rem; text-align: center; }
  }
</style>
