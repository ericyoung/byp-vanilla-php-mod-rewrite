<?php
if (!defined('ORDERS')) {
    http_response_code(403);
    exit('Direct access not permitted');
}

// get clients
$stmt = $conn->query("SELECT clients.id as client_id, companies.id as company_id, users.full_name, users.email, users.primary_phone, companies.company_name
    FROM users INNER JOIN clients on clients.user_id=users.id INNER JOIN companies on companies.id=clients.company_id
    WHERE users.role = 'client' or users.role = 'client_admin' ORDER BY users.full_name ASC");
$clients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// get settings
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

// all form invoice costs
$av_rush_audio_order = number_format((float)$settings['av_rush_audio_order'], 2);
$av_rush_video_order = number_format((float)$settings['av_rush_video_order'], 2);

// are there costs for additional dates? audio ids? video ids?
// cost per audio spot? per video spot?

// search for tours and venues (use a dummy array for now)
$stmt = $conn->query("SELECT DISTINCT headliner, support, intro_line, outro_line, produced_by FROM tours WHERE enabled = 1 ORDER BY headliner ASC");
$tours = $stmt->fetchAll(PDO::FETCH_ASSOC);

// venues and markets
$stmt = $conn->query("SELECT DISTINCT av_venue as venue, av_market as market FROM orders ORDER BY venue ASC");
$venues = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
<input type="hidden" name="revision_of_order_id" value="<?= htmlspecialchars($revision_of_order_id ?? '') ?>">

<?php if (!empty($_SESSION['flash_success'])): ?>
    <div class="alert alert-success fade show" role="alert">
        <?= htmlspecialchars($_SESSION['flash_success']) ?>
    </div>
    <?php unset($_SESSION['flash_success']); ?>
<?php endif; ?>
<?php if (!empty($_SESSION['flash_error'])): ?>
    <div class="alert alert-danger fade show" role="alert">
        <?= htmlspecialchars($_SESSION['flash_error']) ?>
    </div>
    <?php unset($_SESSION['flash_error']); ?>
<?php endif; ?>

<!-- Promoter Info Section -->
<div class="card mb-4 bg-dark text-white">
    <div class="card-header bg-primary">
        <h4 class="mb-0">1. Promoter Information</h4>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6 col-12">
                <input type="hidden" name="client_id" value="<?= htmlspecialchars($client_id ?? '') ?>">
                <input type="hidden" name="company_id" value="<?= htmlspecialchars($company_id ?? '') ?>">
                <div class="mb-3">
                    <label class="form-label">Promoter Name</label>
                    <input type="text" name="promoter_name" autocomplete="off" class="form-control" value="<?= htmlspecialchars($promoter_name ?? '') ?>" autocomplete="off" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label">Promoter Company</label>
                    <input type="text" name="promoter_company" autocomplete="off" class="form-control" value="<?= htmlspecialchars($promoter_company ?? '') ?>" autocomplete="off" readonly>
                </div>
            </div>
            <div class="col-md-6 col-12">
                <div class="mb-3">
                    <label class="form-label">Promoter Email</label>
                    <input type="email" name="promoter_email" autocomplete="off" class="form-control" value="<?= htmlspecialchars($promoter_email ?? '') ?>" autocomplete="off" readonly>
                </div>
                <div class="mb-3">
                    <label class="form-label">Promoter Phone</label>
                    <input type="text" name="promoter_phone" autocomplete="off" class="form-control" value="<?= htmlspecialchars($promoter_phone ?? '') ?>" autocomplete="off" pattern="^[\+]?[1-9][\d]{0,15}$|^[\(]?[\d]{3}[\)]?[\s\-\.]?[\d]{3}[\s\-\.]?[\d]{4}$" readonly>
                </div>
            </div>
            <div class="col-md-12 col-12">
                <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#clientModal">
                    <i class="fas fa-search"></i> Search for Client
                </button>
            </div>
        </div>
    </div>
</div>




<!-- Audio/Video Sections -->
<div id="audio-video-section" class="order-section">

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
                        <input type="text" name="av_purchase_order" autocomplete="off" class="form-control" value="<?= htmlspecialchars($av_purchase_order ?? '') ?>" pattern="^[A-Za-z0-9\s\-_]+$">
                    </div>
                </div>
                <div class="col-md-6 col-12"><div class="mb-3"></div></div>

                <!-- Left Column -->
                <div class="col-md-6 col-12">
                    <!-- Audio Order + RUSH -->
                    <div class="mb-3 d-flex flex-column flex-sm-row align-items-start">
                        <div class="form-check me-sm-4">
                            <input class="form-check-input" type="checkbox" value="1" id="av_audio_order" name="av_audio_order">
                            <label class="form-check-label ms-2" for="av_audio_order">
                                Audio Order
                            </label>
                        </div>
                        <div class="form-check mt-2 mt-sm-0">
                            <input class="form-check-input" type="checkbox" value="1" id="av_audio_order_rush" name="av_audio_order_rush" data-invoice-cost="<?= $av_rush_audio_order ?>">
                            <label class="form-check-label ms-2 text-danger" for="av_audio_order_rush">
                                RUSH Order ($<?= $av_rush_audio_order ?>)
                            </label>
                        </div>
                    </div>

                    <!-- Deadline Date -->
                    <div class="mb-3">
                        <label class="form-label" id="av_audio_order_received_by_label">Audio must be received by</label>
                        <input type="date" name="av_audio_deadline_date" class="form-control" value="<?= htmlspecialchars($av_audio_deadline_date ?? '') ?>">
                    </div>

                    <!-- Approval Checkbox -->
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="av_audio_require_approval" name="av_audio_require_approval">
                        <label class="form-check-label ms-2" for="av_audio_require_approval">
                            Do not ship audio without approval
                        </label>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="col-md-6 col-12">
                    <!-- Video Order + RUSH -->
                    <div class="mb-3 d-flex flex-column flex-sm-row align-items-start">
                        <div class="form-check me-sm-4">
                            <input class="form-check-input" type="checkbox" value="1" id="av_video_order" name="av_video_order">
                            <label class="form-check-label ms-2" for="av_video_order">
                                Video Order
                            </label>
                        </div>
                        <div class="form-check mt-2 mt-sm-0">
                            <input class="form-check-input" type="checkbox" value="1" id="av_video_order_rush" name="av_video_order_rush" data-invoice-cost="<?= $av_rush_video_order ?>">
                            <label class="form-check-label ms-2 text-danger" for="av_video_order_rush">
                                RUSH Order ($<?= $av_rush_video_order ?>)
                            </label>
                        </div>
                    </div>

                    <!-- Deadline Date -->
                    <div class="mb-3">
                        <label class="form-label" id="av_video_order_received_by_label">Video must be received by</label>
                        <input type="date" name="av_video_deadline_date" class="form-control" value="<?= htmlspecialchars($av_video_deadline_date ?? '') ?>">
                    </div>

                    <!-- Approval Checkbox -->
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" value="1" id="av_video_require_approval" name="av_video_require_approval">
                        <label class="form-check-label ms-2" for="av_video_require_approval">
                            Do not ship video without approval
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Event Info -->
    <div class="card mb-4 bg-dark text-white">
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

                        <button type="button" class="btn btn-outline-primary mb-3" data-bs-toggle="modal" data-bs-target="#venueModal">
                            <i class="fas fa-search"></i> Venue Lookup
                        </button>
                    </div>
                </div>
            </div>
            <div class="row g-3 mt-2">
                <div class="col-md-12 col-12">
                    <div class="mb-12">
                        <label class="form-label">Tour/Event/Headliner <span class="text-danger">*</span></label><br>
                        <textarea autocomplete="off" name="av_headliner" id="av_headliner" rows="3" cols="50" required class="form-control"><?= htmlspecialchars($av_headliner ?? '') ?></textarea>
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
                        <textarea autocomplete="off" name="av_support" id="av_support" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_support ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-8 col-12">
                    <div class="mb-12">
                        <label class="form-label">Venue <span class="text-danger">*</span></label><br>
                        <input type="text" autocomplete="off" name="av_venue" class="form-control" value="<?= htmlspecialchars($av_venue ?? '') ?>" required>
                        <div class="invalid-feedback">
                            Venue is required
                         </div>
                    </div>
                </div>
                <div class="col-md-4 col-12">
                    <div class="mb-12 mt-3"><br>
                        <input class="form-check-input" type="checkbox" value="1" id="av_venue_mention_the" name="av_venue_mention_the">
                        <label class="form-check-label mx-2" for="av_venue_mention_the">
                            Mention <span class="text-secondary">"THE"</span> in Venue Name
                        </label>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-8 col-12">
                        <div class="mb-12">
                            <label class="form-label">City/Market <span class="text-danger">*</span></label><br>
                            <input type="text" autocomplete="off" name="av_market" class="form-control" value="<?= htmlspecialchars($av_market ?? '') ?>" required>
                            <div class="invalid-feedback">
                                City/Market is required
                             </div>
                        </div>
                    </div>
                </div>



                <?php
                $av_event_dates = $_POST['av_event_dates'] ?? [''];
                $av_event_times = $_POST['av_event_times'] ?? [''];

                if (!is_array($av_event_dates)) $av_event_dates = [''];
                if (!is_array($av_event_times)) $av_event_times = [''];

                $max = max(count($av_event_dates), count($av_event_times));
                ?>

                <div id="event-dates-container" class="row g-3 bg-dark rounded">
                    <?php for ($i = 0; $i < $max; $i++): ?>
                        <div class="event-date-block col-md-8">
                            <div class="row g-3 align-items-end">
                                <div class="col-md-4 col-12">
                                    <label class="form-label">Event Date <span class="text-danger">*</span></label>
                                    <input type="date" name="av_event_dates[]"
                                           class="form-control"
                                           value="<?= htmlspecialchars($av_event_dates[$i] ?? '') ?>"
                                           required>
                                </div>
                                <div class="col-md-6 col-12">
                                    <label class="form-label">Event Time/s</label>
                                    <input type="text"
                                           name="av_event_times[]"
                                           class="form-control"
                                           value="<?= htmlspecialchars($av_event_times[$i] ?? '') ?>"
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
                        <textarea name="av_custom_string_dates" rows="3" cols="50" class="form-control mt-2" placeholder="Example: Two shows every Friday in July, at 5pm and 8pm"><?= htmlspecialchars($av_custom_string_dates ?? '') ?></textarea>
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
                        <textarea name="av_intro_line" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_intro_line ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-12 col-12">
                    <div class="mb-12">
                        <label class="form-label">Outro Line</label><br>
                        <textarea name="av_outro_line" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_outro_line ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="row g-3 mt-1">
                <div class="col-md-12 col-12">
                    <div class="mb-12">
                        <label class="form-label">Produced By</label><br>
                        <textarea name="av_produced_by" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_produced_by ?? '') ?></textarea>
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
                                    <textarea name="av_audio_ids" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_audio_ids ?? '') ?></textarea>
                                </div>
                            </div>
                            <div class="col-md-6 col-12">
                                <div class="mb-12">
                                    <label class="form-label">Video IDs</label><br>
                                    <textarea name="av_video_ids" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_video_ids ?? '') ?></textarea>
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
                        <input type="text" name="av_required_logos" class="form-control" value="<?= htmlspecialchars($av_required_logos ?? '') ?>">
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
                        <input type="text" name="av_on_sale_day_time" autocomplete="off" class="form-control" value="<?= htmlspecialchars($av_on_sale_day_time ?? '') ?>">
                        <div id="inputHelp" class="form-text">Only list date if required. Otherwise, only day and time will be mentioned in pre-sale spot.</div>
                    </div>
                </div>
                <div class="col-md-6 col-12">
                    <div class="mb-3 mx-4">
                        <label class="form-label">Mention Reserve Seats</label><br>
                        <?php // Default to "no" if not set
                        $av_mention_reserve_seats = $av_mention_reserve_seats ?? 'no';
                        ?>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="av_mention_reserve_seats" id="mention_yes" value="yes" required <?= $av_mention_reserve_seats === 'yes' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="mention_yes">Yes</label>
                        </div>

                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="radio" name="av_mention_reserve_seats" id="mention_no" value="no" <?= $av_mention_reserve_seats === 'no' ? 'checked' : '' ?>>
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
                            <textarea name="av_ticket_info_locations" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_ticket_info_locations ?? '') ?></textarea>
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
                        <input type="text" name="av_custom_isci" autocomplete="off" class="form-control" value="<?= htmlspecialchars($av_custom_isci ?? '') ?>">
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
                        <textarea name="av_special_instructions" rows="3" cols="50" class="form-control"><?= htmlspecialchars($av_special_instructions ?? '') ?></textarea>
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
                        <input type="hidden" name="av_audio_delivery_emails" id="av_audio_delivery_emails" value="<?= htmlspecialchars($av_audio_delivery_emails ?? '[]') ?>">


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
                        <input class="form-check-input btn-check" type="checkbox" id="av_comcast_delivery" name="av_comcast_delivery">
                        <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_delivery">Comcast Ad Delivery</label>
                    </div>

                    <!-- Nested HD/SD options -->
                    <div id="av_comcast_hd_sd_options" class="ms-4 d-none mt-2">
                        <div class="form-check mb-2">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_hd_delivery" name="av_comcast_hd_delivery">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_hd_delivery">HD Delivery</label>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_sd_delivery" name="av_comcast_sd_delivery">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_sd_delivery">SD Delivery</label>
                        </div>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="col-md-6 col-12">
                    <div id="av_comcast_hd_delivery_options" class="d-none">
                        <div class="mb-3">
                            <label class="form-label">Station (HD Delivery)</label>
                            <input type="text" class="form-control" name="av_comcast_hd_station" placeholder="Enter call letters or SYS code">
                            <small class="form-text text-muted">Please enter call letters for broadcast stations and SYS Code for cable stations.</small>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_hd_standard_overnight" name="av_comcast_hd_standard_overnight">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_hd_standard_overnight">Standard overnight : $85 per cut per station</label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_hd_one_hour" name="av_comcast_hd_one_hour">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_hd_one_hour">1 hour $150 per cut per station</label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_hd_closed_caption" name="av_comcast_hd_closed_caption">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_hd_closed_caption">Closed Caption $150 per cut</label><br><br>
                        </div>
                    </div>

                    <div id="av_comcast_sd_delivery_options" class="d-none mt-4">
                        <div class="mb-3">
                            <label class="form-label">Station (SD Delivery)</label>
                            <input type="text" class="form-control" name="av_comcast_sd_station" placeholder="Enter call letters or SYS code">
                            <small class="form-text text-muted">Please enter call letters for broadcast stations and SYS Code for cable stations.</small>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_sd_standard_overnight" name="av_comcast_sd_standard_overnight">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_sd_standard_overnight">Standard: First 2 Cuts $85 / Additional cut $20 per cut per station</label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_sd_one_hour" name="av_comcast_sd_one_hour">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_sd_one_hour">1 Hour $150 1st cut $85 / Additional per cut per station</label>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input btn-check" type="checkbox" id="av_comcast_sd_closed_caption" name="av_comcast_sd_closed_caption">
                            <label class="btn btn-outline-primary w-100 text-start" for="av_comcast_sd_closed_caption">Closed Caption $150 per cut</label><br><br><br><br>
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
                        <input class="form-check-input btn-check" type="checkbox" id="av_broadcast_link" name="av_broadcast_link">
                        <label class="btn btn-outline-primary w-100 text-start" for="av_broadcast_link">Broadcast Link</label>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="col-md-6 col-12">
                    <div id="av_broadcast_link_options" class="d-none">
                        <!-- Email Input -->
                        <div class="mb-3">
                            <label class="form-label text-danger">Cost $250 for first 2 cuts / $75 per cut after</label><br>
                            <label class="form-label">Email address to receive link</label>
                            <input type="email" class="form-control" name="av_broadcast_link_emails" value="<?php echo $av_broadcast_link_emails ?? '' ?>" data-bs-toggle="tooltip" title="Add client email if s/he is to receive link">
                            <small class="form-text text-muted">
                                BYP Broadcast link file specs .mov 1920 x 1080 H.264. If another file type is needed other than above please enter below.
                            </small>
                        </div>

                        <!-- Custom File Specification Input -->
                        <div class="mb-3">
                            <label class="form-label">Custom File Specification</label>
                            <input type="text" class="form-control" name="av_broadcast_custom_file_spec" value="<?php echo $av_broadcast_custom_file_spec ?? '' ?>"><br><br><br>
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
                        <input class="form-check-input btn-check" type="checkbox" id="av_web_dub" name="av_web_dub">
                        <label class="btn btn-outline-primary w-100 text-start" for="av_web_dub">Web Dub</label>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="col-md-6 col-12">
                    <div id="av_web_dub_options" class="d-none">
                        <!-- Email Input -->
                        <div class="mb-3">
                            <label class="form-label text-danger">Cost $125 for first cut / $75 per cut after</label><br>
                            <label class="form-label">Email address to receive link</label>
                            <input type="email" name="av_web_dub_emails" class="form-control" value="<?php echo $av_web_dub_emails ?? '' ?>" data-bs-toggle="tooltip" title="Add client email if s/he is to receive link">
                            <small class="form-text text-muted">
                                BYP web dub file specs .mp4 1080 h.264 rate 4–5mbps. If another file type is needed other than above please enter below
                            </small>
                        </div>

                        <!-- Custom File Specification Input -->
                        <div class="mb-3">
                            <label class="form-label">Custom File Specification</label>
                            <input type="text" class="form-control" name="av_web_dub_custom_file_spec" value="<?php echo $av_web_dub_custom_file_spec ?? '' ?>"><br><br><br>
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
                        <input class="form-check-input btn-check" type="checkbox" id="av_venue_files" name="av_venue_files">
                        <label class="btn btn-outline-primary w-100 text-start" for="av_venue_files">Venue Files</label>
                    </div>
                </div>

                <!-- Right Column -->
                <div class="col-md-6 col-12">
                    <div id="av_venue_files_options" class="d-none">
                        <!-- Email Input -->
                        <div class="mb-3">
                            <label class="form-label text-danger">Cost $150 for first cut / $75 per cut after</label><br>
                            <label class="form-label">Email address to receive link for venue distribution</label>
                            <input type="email" name="av_venue_files_emails" class="form-control" value="<?php echo $av_venue_files_emails ?? '' ?>" data-bs-toggle="tooltip" title="Add your email if you want to receive the link">
                            <small class="form-text text-muted">
                                BYP venue file specs .mov 1920 x 1080 H.264. If another file type is needed other than above please enter below
                            </small>
                        </div>

                        <!-- Custom File Specification Input -->
                        <div class="mb-3">
                            <label class="form-label">Custom File Specification</label>
                            <input type="text" class="form-control" name="av_venue_files_custom_file_spec" value="<?php echo $av_venue_files_custom_file_spec ?? '' ?>"><br><br><br>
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
        Estimated Invoice Cost: $<span id="invoice-total"></span>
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
                    <input type="text" id="tourSearchInput" class="form-control" placeholder="Search by headliner or support name...">
                </div>
                <div class="table-responsive" style="max-height: 350px; overflow-y: auto;">
                    <table class="table table-hover table-bordered align-middle">
                        <thead class="table-secondary">
                            <tr>
                                <th>Headliner</th>
                                <th>Support</th>
                                <th>Select</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tours as $tour): ?>
                                <tr>
                                    <td><?= htmlspecialchars($tour['headliner']) ?></td>
                                    <td><?= htmlspecialchars($tour['support']) ?></td>
                                    <td>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary select-tour-btn"
                                                data-headliner="<?= htmlspecialchars($tour['headliner'] ?? '') ?>"
                                                data-intro-line="<?= htmlspecialchars($tour['intro_line'] ?? '') ?>"
                                                data-outro-line="<?= htmlspecialchars($tour['outro_line'] ?? '') ?>"
                                                data-produced-by="<?= htmlspecialchars($tour['produced_by'] ?? '') ?>"
                                                data-support="<?= htmlspecialchars($tour['support'] ?? '') ?>" autofocus>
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
                                <th>Market</th>
                                <th>Select</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($venues as $venue): ?>
                                <tr>
                                    <td><?= htmlspecialchars($venue['venue']) ?></td>
                                    <td><?= htmlspecialchars($venue['market']) ?></td>
                                    <td>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary select-venue-btn"
                                                data-venue="<?= htmlspecialchars($venue['venue'] ?? '') ?>"
                                                data-market="<?= htmlspecialchars($venue['market'] ?? '') ?>">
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
const initialInvoiceCost = <?= (float)$settings['invoice_cost_av_order'] ?>;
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
//     const dateInputs = document.querySelectorAll('input[name="av_event_dates[]"]');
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
    const eventDates = <?= json_encode($av_event_dates ?? []) ?>;
    if (eventDates.length > 1) {
        const container = document.getElementById('event-dates-container');
        const firstBlock = container.querySelector('.event-date-block');
        for (let i = 1; i < eventDates.length; i++) {
            const clone = firstBlock.cloneNode(true);
            clone.querySelector('input[name="av_event_dates[]"]').value = eventDates[i].date;
            clone.querySelector('input[name="av_event_times[]"]').value = eventDates[i].time;
            container.appendChild(clone);
        }
    }
});

// SHIPPING: repeatable email addresses
document.addEventListener('DOMContentLoaded', function () {
    const emailInput = document.getElementById('emailInput');
    const addEmailBtn = document.getElementById('addEmailBtn');
    const emailList = document.getElementById('emailList');
    const emailJsonInput = document.getElementById('av_audio_delivery_emails');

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
document.getElementById('av_comcast_delivery').addEventListener('change', function() {
    document.getElementById('av_comcast_hd_sd_options').classList.toggle('d-none', !this.checked);
    if (!this.checked) {
        document.getElementById('av_comcast_hd_delivery').checked = false;
        document.getElementById('av_comcast_sd_delivery').checked = false;
        document.getElementById('av_comcast_hd_delivery_options').classList.add('d-none');
        document.getElementById('av_comcast_sd_delivery_options').classList.add('d-none');
    }
});

document.getElementById('av_comcast_hd_delivery').addEventListener('change', function() {
    document.getElementById('av_comcast_hd_delivery_options').classList.toggle('d-none', !this.checked);
});
document.getElementById('av_comcast_sd_delivery').addEventListener('change', function() {
    document.getElementById('av_comcast_sd_delivery_options').classList.toggle('d-none', !this.checked);
});

function clearInputs(section) {
    section.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = false);
    section.querySelectorAll('input[type="text"]').forEach(input => input.value = '');
}

// SHIPPING: comcast toggle
document.getElementById('av_comcast_delivery').addEventListener('change', function() {
    const hdSdOptions = document.getElementById('av_comcast_hd_sd_options');
    const hdSection = document.getElementById('av_comcast_hd_delivery_options');
    const sdSection = document.getElementById('av_comcast_sd_delivery_options');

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
document.getElementById('av_comcast_hd_delivery').addEventListener('change', function() {
    const hdSection = document.getElementById('av_comcast_hd_delivery_options');
    hdSection.classList.toggle('d-none', !this.checked);
    if (!this.checked) clearInputs(hdSection);
});

// SHIPPING: comcast SD toggle
document.getElementById('av_comcast_sd_delivery').addEventListener('change', function() {
    const sdSection = document.getElementById('av_comcast_sd_delivery_options');
    sdSection.classList.toggle('d-none', !this.checked);
    if (!this.checked) clearInputs(sdSection);
});

// SHIPPING: broadcast link
document.getElementById('av_broadcast_link').addEventListener('change', function() {
    const section = document.getElementById('av_broadcast_link_options');
    if (this.checked) {
        section.classList.remove('d-none');
    } else {
        section.classList.add('d-none');
        // Clear inputs when unchecked
        section.querySelectorAll('input').forEach(input => input.value = '');
    }
});

// SHIPPING: web dub
document.getElementById('av_web_dub').addEventListener('change', function() {
    const section = document.getElementById('av_web_dub_options');
    if (this.checked) {
        section.classList.remove('d-none');
    } else {
        section.classList.add('d-none');
        // Clear inputs when unchecked
        section.querySelectorAll('input').forEach(input => input.value = '');
    }
});

// SHIPPING: venue files
document.getElementById('av_venue_files').addEventListener('change', function() {
    const section = document.getElementById('av_venue_files_options');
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
    const videoOrderCheckbox = document.getElementById('av_video_order');
    const videoDependentFields = [
        document.getElementById('av_video_order_rush'),
        document.querySelector('input[name="av_video_deadline_date"]'),
        document.getElementById('av_video_require_approval'),
        document.getElementById('av_video_order_received_by_label')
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
    }

    toggleVideoFields();
    videoOrderCheckbox.addEventListener('change', toggleVideoFields);
});

// TOGGLE Audio fields when Audio checkbox is checked
document.addEventListener('DOMContentLoaded', function() {
    const audioOrderCheckbox = document.getElementById('av_audio_order');
    const audioDependentFields = [
        document.getElementById('av_audio_order_rush'),
        document.querySelector('input[name="av_audio_deadline_date"]'),
        document.getElementById('av_audio_require_approval'),
        document.getElementById('av_audio_order_received_by_label')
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
    }

    toggleAudioFields();
    audioOrderCheckbox.addEventListener('change', toggleAudioFields);
});


// BOOTSTRAP MODAL: Clients
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('clientSearchInput');
    const tableRows = document.querySelectorAll('#clientModal tbody tr');
    const noClientsMsg = document.getElementById('noClientsMsg');

    document.getElementById('clientSearchInput').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault(); // Stop form submission
        }
    });

    const triggerValidation = (input) => {
        const event = new Event('input', { bubbles: true });
        input.dispatchEvent(event);
    };

    searchInput.addEventListener('input', function () {
        const query = searchInput.value.toLowerCase();
        let matches = 0;

        tableRows.forEach(row => {
            const nameCell = row.querySelector('td:nth-child(1)');
            const companyCell = row.querySelector('td:nth-child(2)');
            const name = nameCell.textContent.toLowerCase();
            const company = companyCell.textContent.toLowerCase();

            const match = name.includes(query) || company.includes(query);
            row.style.display = match ? '' : 'none';
            if (match) matches++;
        });

        noClientsMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    // Selection logic
    document.querySelectorAll('.select-client-btn').forEach(button => {
        button.addEventListener('click', () => {
            const clientId = document.querySelector('input[name="client_id"]');
            const companyId = document.querySelector('input[name="company_id"]');
            const promoterName = document.querySelector('input[name="promoter_name"]');
            const promoterEmail = document.querySelector('input[name="promoter_email"]');
            const promoterPhone = document.querySelector('input[name="promoter_phone"]');
            const promoterCompany = document.querySelector('input[name="promoter_company"]');

            clientId.value = button.dataset.client_id;
            companyId.value = button.dataset.company_id;
            promoterName.value = button.dataset.full_name;
            promoterEmail.value = button.dataset.email;
            promoterPhone.value = button.dataset.primary_phone;
            promoterCompany.value = button.dataset.company_name;

            triggerValidation(promoterName);
            triggerValidation(promoterEmail);
            triggerValidation(promoterPhone);
            triggerValidation(promoterCompany);

            document.activeElement.blur();
            const modal = bootstrap.Modal.getInstance(document.getElementById('clientModal'));
            modal.hide();
        });
    });
});

// BOOTSTRAP MODAL: Tours
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('tourSearchInput');
    const rows = document.querySelectorAll('#tourModal tbody tr');
    const noToursMsg = document.getElementById('noToursMsg');

    document.getElementById('tourSearchInput').addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault(); // Stop form submission
        }
    });

    searchInput.addEventListener('input', function () {
        const query = searchInput.value.toLowerCase();
        let matches = 0;

        rows.forEach(row => {
            const headliner = row.querySelector('td:nth-child(1)').textContent.toLowerCase();
            const support = row.querySelector('td:nth-child(2)').textContent.toLowerCase();
            const isMatch = headliner.includes(query) || support.includes(query);
            row.style.display = isMatch ? '' : 'none';
            if (isMatch) matches++;
        });

        noToursMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    document.querySelectorAll('.select-tour-btn').forEach(button => {
        button.addEventListener('click', () => {
            const headliner = document.querySelector('[name="av_headliner"]');
            const support = document.querySelector('[name="av_support"]');
            const intro_line = document.querySelector('[name="av_intro_line"]');
            const outro_line = document.querySelector('[name="av_outro_line"]');
            const produced_by = document.querySelector('[name="av_produced_by"]');

            if (headliner) headliner.value = button.dataset.headliner || '';
            if (support) support.value = button.dataset.support || '';
            if (intro_line) intro_line.value = button.dataset.introLine || '';
            if (outro_line) outro_line.value = button.dataset.outroLine || '';
            if (produced_by) produced_by.value = button.dataset.producedBy || '';

            document.activeElement.blur();
            bootstrap.Modal.getInstance(document.getElementById('tourModal')).hide();
        });
    });
});


// BOOTSTRAP MODAL: Venues
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('venueSearchInput');
    const rows = document.querySelectorAll('#venueModal tbody tr');
    const noVenuesMsg = document.getElementById('noVenuesMsg');

    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault(); // Prevent form submission
        }
    });

    searchInput.addEventListener('input', function () {
        const query = searchInput.value.toLowerCase();
        let matches = 0;

        rows.forEach(row => {
            const venue = row.querySelector('td:nth-child(1)').textContent.toLowerCase();
            const market = row.querySelector('td:nth-child(2)').textContent.toLowerCase();
            const isMatch = venue.includes(query) || market.includes(query);
            row.style.display = isMatch ? '' : 'none';
            if (isMatch) matches++;
        });

        noVenuesMsg.style.display = matches === 0 ? 'block' : 'none';
    });

    document.querySelectorAll('.select-venue-btn').forEach(button => {
        button.addEventListener('click', () => {
            const venue = document.querySelector('[name="av_venue"]');
            const market = document.querySelector('[name="av_market"]');

            if (venue) venue.value = button.dataset.venue || '';
            if (market) market.value = button.dataset.market || '';
            document.activeElement.blur();
            bootstrap.Modal.getInstance(document.getElementById('venueModal')).hide();
        });
    });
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
