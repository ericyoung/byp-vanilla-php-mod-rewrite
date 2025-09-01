<?php
// mobile-friendly and test-backed

require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('create_tours');

$page_title = 'Add Tour';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

// Set variables for form pre-fill
$tour_name = '';
$produced_by = '';
$intro_line = '';
$outro_line = '';
$account_rep_id = '';
$notes = '';
$enabled = 0;

// Fetch account reps
$stmt = $conn->prepare("SELECT * FROM users WHERE enabled = 1 AND is_byp = 1 AND role = 'accounts' ORDER BY full_name DESC");
$stmt->execute();
$users = $stmt->fetchAll();

// Fetch artists
$stmt = $conn->prepare("SELECT id, artist_name FROM artists WHERE enabled = 1 ORDER BY artist_name ASC");
$stmt->execute();
$artists = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

    $tour_name = trim($_POST['tour_name'] ?? '');
    $produced_by = trim($_POST['produced_by'] ?? '');
    $intro_line = trim($_POST['intro_line'] ?? '');
    $outro_line = trim($_POST['outro_line'] ?? '');
    $account_rep_id = trim($_POST['account_rep_id'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $enabled = !empty($_POST['enabled']) ? 1 : 0;

    if (!$tour_name) $errors[] = "Tour Name is required.";

    // Uniqueness check for headliner + support
    // keep this here since db constraint only goes up to 255
    $stmt = $conn->prepare("SELECT COUNT(*) FROM tours WHERE tour_name = :tour_name AND enabled = :enabled");
    $stmt->execute([
        'tour_name' => $tour_name,
        'enabled' => $enabled
    ]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "Tour already exists.";
    }

    if (empty($errors)) {
        try {
            $conn->beginTransaction();

            $stmt = $conn->prepare(
                "INSERT INTO tours (tour_name, produced_by, intro_line, outro_line, account_rep_id, notes, enabled)
                 VALUES (:tour_name, :produced_by, :intro_line, :outro_line, :account_rep_id, :notes, :enabled)"
            );
            $stmt->execute([
                'tour_name'      => $tour_name,
                'produced_by'    => $produced_by,
                'intro_line'     => $intro_line,
                'outro_line'     => $outro_line,
                'account_rep_id' => $account_rep_id !== '' ? (int)$account_rep_id : null,
                'notes'          => $notes,
                'enabled'        => $enabled
            ]);
            $tour_id = (int)$conn->lastInsertId();

            // Insert selected artists into join table
            if (!empty($_POST['artists']) && is_array($_POST['artists'])) {
                $ins = $conn->prepare(
                    "INSERT IGNORE INTO tours_artists (tour_id, artist_id, headliner)
                     VALUES (:tour_id, :artist_id, :headliner)"
                );
                $seen = [];
                $count = 0;
                foreach ($_POST['artists'] as $row) {
                    if (!is_array($row)) continue;
                    $aid = isset($row['artist_id']) ? (int)$row['artist_id'] : 0;
                    if ($aid <= 0) continue;
                    if (isset($seen[$aid])) continue; // dedupe client duplicates
                    $seen[$aid] = true;

                    $hl = !empty($row['headliner']) && (string)$row['headliner'] === '1' ? 1 : 0;

                    $ins->execute([
                        'tour_id'   => $tour_id,
                        'artist_id' => $aid,
                        'headliner' => $hl
                    ]);

                    if (++$count > 200) break; // hard cap to avoid abuse
                }
            }

            $conn->commit();
            $_SESSION['flash_success'] = "✅ Tour added successfully.";
            header("Location: " . BASE_URL . "/employee/tours/show?id=" . $tour_id);
            exit;
        } catch (PDOException $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            if ($e->getCode() === '23000') {
                $errors[] = "A tour with this name already exists.";
            } else {
                throw $e;
            }
        }
    }

}

// BEGIN HTML OUTPUT (safe to output now)
require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar (collapsible on small screens) -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item"><a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white"><i class="fas fa-home fa-fw"></i> Dashboard</a></li>
                    <?php if (current_user_can('view_tours')): ?>
                        <li class="nav-item"><a href="<?= BASE_URL ?>/employee/tours/list" class="nav-link text-white"><i class="fas fa-route fa-fw"></i> Tours</a></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Tours Menu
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
                            <a href="<?= BASE_URL ?>/employee/tours/list" class="btn btn-primary mt-3 mb-4"><i class="fas fa-arrow-left"></i> Back to List</a>
                        </div>
                    </div>
                </div>

                <h2 class="mt-4 text-light">Add Tour</h2>

                <?php if ($errors): ?>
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
                <form id="add-tour-form" method="post" class="rounded needs-validation" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="row">
                        <div class="mb-3 col-12">
                            <label class="form-label">Tour Name <span class="text-danger">*</span></label>
                            <textarea class="form-control" name="tour_name" rows="3" cols="80" required autocomplete="off"><?= htmlspecialchars($tour_name ?? '') ?></textarea>
                        </div>

                        <!-- Artists picker (search + add) -->
                        <div class="mb-3 col-12">
                            <style>
                                /* Animation for pulsing text */
                                @keyframes pulse {
                                    0%   { opacity: 1; }
                                    50%  { opacity: 0.5; }
                                    100% { opacity: 1; }
                                }

                                #artist-loader {
                                    animation: pulse 1s infinite;
                                }
                            </style>

                            <div id="artist-loader" class="text-warning mt-3 mb-4">
                                Please wait. Loading artists….
                            </div>

                            <label class="form-label">Artists</label>

                            <div class="d-flex gap-2 align-items-center" style="max-width: 700px;">
                                <input type="text" id="artist-search" class="form-control" placeholder="Search artists by name..." autocomplete="off">
                            </div>
                            <small class="text-muted">
                                Type to search. Click “Add” to attach the artist to this tour.
                            </small>

                            <!-- live search results -->
                            <div id="artist-results" class="list-group mt-2" style="max-width:700px;"></div>

                            <!-- selected artists appear here -->
                            <div id="artists-list" class="mt-3">
                                <?php
                                // Re-populate on validation errors
                                if (!empty($_POST['artists']) && is_array($_POST['artists'])):
                                    $i = 0;
                                    foreach ($_POST['artists'] as $row):
                                        $aid = (int)($row['artist_id'] ?? 0);
                                        if (!$aid) continue;
                                        $is_headliner = !empty($row['headliner']) ? 1 : 0;

                                        // Optional: resolve label (fallback to "Artist #ID")
                                        $label = "Artist #{$aid}";
                                        // If you want to resolve names here, fetch by IDs before rendering.
                                ?>
                                <div class="card bg-dark border-light p-2 mb-2 artist-row" data-artist-id="<?= $aid ?>">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                        <div class="text-truncate">
                                            <strong class="artist-label"><?= htmlspecialchars($label) ?></strong>
                                        </div>
                                        <div class="d-flex align-items-center gap-3">
                                            <label class="form-check form-switch m-0">
                                                <input class="form-check-input headliner-switch" type="checkbox" <?= $is_headliner ? 'checked' : '' ?>>
                                                <span class="ms-2">Headliner</span>
                                            </label>
                                            <button type="button" class="btn btn-sm btn-outline-light remove-artist" aria-label="Remove">X</button>
                                        </div>
                                    </div>
                                    <input type="hidden" name="artists[<?= $i ?>][artist_id]" value="<?= $aid ?>" class="artist-id-input">
                                    <input type="hidden" name="artists[<?= $i ?>][headliner]" value="<?= $is_headliner ?>" class="headliner-input">
                                </div>
                                <?php
                                    $i++;
                                    endforeach;
                                endif;
                                ?>
                            </div>

                            <!-- Templates -->
                            <template id="artist-result-template">
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <span class="result-label text-truncate"></span>
                                    <button type="button" class="btn btn-sm btn-secondary add-artist-btn">Add</button>
                                </div>
                            </template>

                            <template id="artist-row-template">
                                <div class="card bg-dark border-light p-2 mb-2 artist-row" data-artist-id="">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                        <div class="text-truncate">
                                            <strong class="artist-label"></strong>
                                        </div>
                                        <div class="d-flex align-items-center gap-3">
                                            <label class="form-check form-switch m-0">
                                                <input class="form-check-input headliner-switch" type="checkbox">
                                                <span class="ms-2">Headliner</span>
                                            </label>
                                            <button type="button" class="btn btn-sm btn-outline-light remove-artist" aria-label="Remove">X</button>
                                        </div>
                                    </div>
                                    <input type="hidden" name="" class="artist-id-input" value="">
                                    <input type="hidden" name="" class="headliner-input" value="0">
                                </div>
                            </template>
                        </div>



                        <div class="mb-3 col-12">
                            <label class="form-label">Intro Line</label>
                            <textarea class="form-control" name="intro_line" rows="3" cols="80" autocomplete="off"><?= htmlspecialchars($intro_line ?? '') ?></textarea>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label">Outro Line</label>
                            <textarea class="form-control" name="outro_line" rows="3" cols="80" autocomplete="off"><?= htmlspecialchars($outro_line ?? '') ?></textarea>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label">Produced By</label>
                            <textarea class="form-control" name="produced_by" rows="3" cols="80" autocomplete="off"><?= htmlspecialchars($produced_by ?? '') ?></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Account Rep</label>
                            <select name="account_rep_id" class="form-control" style="max-width: 400px;">
                                <option value="">-- Select --</option>
                                <?php foreach ($users as $user): ?>
                                    <?php $uid = (int)$user['id']; ?>
                                    <option value="<?= htmlspecialchars($uid) ?>"<?= ((int)($_POST['account_rep_id'] ?? 0)) === $uid ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($user['full_name'] ?? '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" name="notes" rows="3" cols="80" autocomplete="off"><?= htmlspecialchars($notes ?? '') ?></textarea>
                        </div>

                        <div class="mb-3 col-12">
                            <label class="form-label form-check form-switch" for="enabled">
                              Enabled
                              <input type="checkbox" role="switch" class="form-check-input" name="enabled" id="enabled" value="1" <?= !empty($enabled) ? 'checked' : '' ?>>
                            </label>
                            <em class="form-label text-light" for="enabled">Enabled tours can be ordered by clients</em>
                        </div>
                    </div>

                    <div class="mt-2w">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-plus"></i> Add Tour
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/../../../includes/footer.php';

$stmt = $conn->query("SELECT id, artist_name FROM artists WHERE enabled=1 ORDER BY artist_name ASC");
$artists = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<script id="artists-data" type="application/json">
    <?= json_encode($artists, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>
</script>

<script>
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



// Load all artists from embedded JSON
const ALL_ARTISTS = (() => {
  try {
    const raw = document.getElementById('artists-data')?.textContent || '[]';
    const arr = JSON.parse(raw);
    return Array.isArray(arr) ? arr.map(a => ({ id: +a.id, artist_name: String(a.artist_name || '') })) : [];
  } catch { return []; }
})();

// Optional: quick lookup by id
const ARTIST_NAME_BY_ID = (() => {
  const m = new Map();
  for (const a of ALL_ARTISTS) m.set(a.id, a.artist_name);
  return m;
})();

// Wire search (debounced, top 20 contains match)
(function(){
  const searchInput = document.getElementById('artist-search');
  const resultsBox  = document.getElementById('artist-results');
  const list        = document.getElementById('artists-list');
  const resTpl      = document.getElementById('artist-result-template');
  const rowTpl      = document.getElementById('artist-row-template');
  let idx = list.querySelectorAll('.artist-row').length;
  let timer = null;

  function hasArtist(id){
    return !!list.querySelector('.artist-row[data-artist-id="'+id+'"]');
  }

  function renderResults(items) {
    resultsBox.innerHTML = '';
    if (!items || !items.length) return;

    items.slice(0, 20).forEach(it => {
        const node = resTpl.content.firstElementChild.cloneNode(true);
        node.dataset.id = it.id;
        node.querySelector('.result-label').textContent = it.artist_name || ('Artist #' + it.id);

        const addBtn = node.querySelector('.add-artist-btn');
        if (hasArtist(it.id)) addBtn.disabled = true;

        addBtn.addEventListener('click', () => {
            addArtist(it.id, it.artist_name);
            node.remove();
            searchInput.value = '';        // ← clear search box
            resultsBox.innerHTML = '';     // ← clear results list
        });

        resultsBox.appendChild(node);
    });
}


  function addArtist(id, name){
    if (hasArtist(id)) return;
    const row = rowTpl.content.firstElementChild.cloneNode(true);
    row.dataset.artistId = id;
    row.querySelector('.artist-label').textContent = name || ('Artist #'+id);

    const idInput  = row.querySelector('.artist-id-input');
    const hlInput  = row.querySelector('.headliner-input');
    idInput.name   = `artists[${idx}][artist_id]`;
    idInput.value  = id;
    hlInput.name   = `artists[${idx}][headliner]`;
    hlInput.value  = '0';

    const sw = row.querySelector('.headliner-switch');
    sw.addEventListener('change', () => { hlInput.value = sw.checked ? '1' : '0'; });

    row.querySelector('.remove-artist').addEventListener('click', () => row.remove());
    list.appendChild(row);
    idx++;
  }

  function doSearch(q){
    const term = (q || '').trim().toLowerCase();
    resultsBox.innerHTML = '';
    if (term.length < 2) return;
    const out = [];
    for (let i = 0; i < ALL_ARTISTS.length && out.length < 20; i++) {
      const a = ALL_ARTISTS[i];
      if ((a.artist_name || '').toLowerCase().includes(term)) out.push(a);
    }
    renderResults(out);
  }

  searchInput?.addEventListener('input', function(){
    clearTimeout(timer);
    timer = setTimeout(() => doSearch(searchInput.value), 200);
  });

  // Rewire posted-back rows
  list.querySelectorAll('.artist-row').forEach(row => {
    const sw = row.querySelector('.headliner-switch');
    const hidden = row.querySelector('.headliner-input');
    if (sw && hidden) {
      sw.checked = hidden.value === '1';
      sw.addEventListener('change', () => hidden.value = sw.checked ? '1' : '0');
    }
    row.querySelector('.remove-artist')?.addEventListener('click', () => row.remove());
  });
})();

// Simulate loading
document.addEventListener('DOMContentLoaded', function () {
    const loader = document.getElementById('artist-loader');
    const startTime = Date.now();
    const MIN_DELAY = 1000; // 1 second

    function finishLoading() {
        const elapsed = Date.now() - startTime;
        const remaining = Math.max(0, MIN_DELAY - elapsed);
        setTimeout(() => {
            loader.classList.remove('text-warning');
            loader.classList.add('text-success');
            loader.style.animation = 'none';
            loader.textContent = '✅ Finished. You can now search by Artist name.';
        }, remaining);
    }

    // Call finishLoading() when your data is ready:
    finishLoading(); // instant for embedded JSON, later for AJAX
});




</script>
