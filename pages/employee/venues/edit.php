<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/helpers.php';

require_login(BASE_URL . '/auth/login?next=' . urlencode($_SERVER['REQUEST_URI']));
require_capability('edit_venues');

$page_title = 'Edit Venue';
$conn = db_connect();
$csrf_token = generate_csrf_token();
$errors = [];

$venue_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$venue_id) {
    $_SESSION['flash_error'] = 'Missing or invalid venue ID.';
    header("Location: " . BASE_URL . "/employee/venues/list");
    exit;
}

// Fetch venue
$stmt = $conn->prepare("SELECT * FROM venues WHERE id = :id");
$stmt->execute(['id' => $venue_id]);
$venue = $stmt->fetch();
if (!$venue) {
    $_SESSION['flash_error'] = 'Venue not found.';
    header("Location: " . BASE_URL . "/employee/venues/list");
    exit;
}

// Fetch companies for dropdown
$stmt = $conn->query("SELECT id, company_name FROM companies WHERE enabled = 1 ORDER BY company_name ASC");
$companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch distinct cities/states for autocomplete
$stmt = $conn->query("SELECT DISTINCT city, state FROM venues WHERE city IS NOT NULL AND state IS NOT NULL ORDER BY city ASC");
$cities_states = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pre-fill
$venue_name = $venue['venue_name'];
$city       = $venue['city'];
$state      = $venue['state'];
$company_id = $venue['company_id'];
$notes      = $venue['notes'];
$enabled    = $venue['enabled'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($csrf)) $errors[] = "Invalid CSRF token.";

    $venue_name = trim($_POST['venue_name'] ?? '');
    $city       = trim($_POST['city'] ?? '');
    $state      = trim($_POST['state'] ?? '');
    $company_id = (int)($_POST['company_id'] ?? 0);
    $notes      = trim($_POST['notes'] ?? '');
    $enabled    = !empty($_POST['enabled']) ? 1 : 0;

    if ($venue_name === '') $errors[] = "Venue Name is required.";
    if ($city === '')       $errors[] = "City is required.";
    if ($state === '')      $errors[] = "State is required.";
    if ($company_id <= 0)   $errors[] = "Company is required.";

    // Check uniqueness for venue_name (excluding current)
    $stmt = $conn->prepare("SELECT COUNT(*) FROM venues WHERE venue_name = :venue_name AND id != :id");
    $stmt->execute(['venue_name' => $venue_name, 'id' => $venue_id]);
    if ($stmt->fetchColumn() > 0) {
        $errors[] = "A venue with this name already exists.";
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare("
                UPDATE venues
                SET venue_name = :venue_name,
                    city = :city,
                    state = :state,
                    company_id = :company_id,
                    notes = :notes,
                    enabled = :enabled
                WHERE id = :id
            ");
            $stmt->execute([
                'venue_name' => $venue_name,
                'city'       => $city,
                'state'      => $state,
                'company_id' => $company_id,
                'notes'      => $notes ?: null,
                'enabled'    => $enabled,
                'id'         => $venue_id
            ]);

            $_SESSION['flash_success'] = "✅ Venue updated successfully.";
            header("Location: " . BASE_URL . "/employee/venues/show?id=" . $venue_id);
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $errors[] = "A venue with this name already exists.";
            } else {
                throw $e;
            }
        }
    }
}

require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="container-fluid bg-dark">
    <div class="d-flex" style="min-height: 100vh;">

        <!-- Sidebar -->
        <div class="col-12 col-md-3 col-lg-2 p-0 bg-dark collapse d-md-block mt-3" id="sidebarCollapse">
            <nav class="p-3">
                <ul class="nav nav-pills flex-column mb-auto">
                    <li class="nav-item">
                        <a href="<?= BASE_URL ?>/employee/dashboard" class="nav-link text-white">
                            <i class="fas fa-home fa-fw"></i> Dashboard
                        </a>
                    </li>
                    <?php if (current_user_can('view_venues')): ?>
                        <li class="nav-item">
                            <a href="<?= BASE_URL ?>/employee/venues/list" class="nav-link text-white">
                                <i class="fas fa-map-marker-alt fa-fw"></i> Venues
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>

        <div class="col p-4">
            <button class="btn btn-primary d-md-none w-100 mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarCollapse">
                <i class="fas fa-bars"></i> Venues Menu
            </button>

            <a href="<?= BASE_URL ?>/employee/venues/list" class="btn btn-primary mb-4">
                <i class="fas fa-arrow-left"></i> Back to List
            </a>
            <h2 class="text-light">Edit Venue</h2>

            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0">
                        <?php foreach ($errors as $e): ?>
                            <li><?= htmlspecialchars($e) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card bg-dark border-light text-white mt-3 p-4">
                <form method="post" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

                    <div class="row">
                        <div class="mb-3 col-md-6">
                            <label class="form-label">Venue Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="venue_name" maxlength="50"
                                   value="<?= htmlspecialchars($venue_name) ?>" required>
                        </div>

                        <div class="mb-3 col-md-6">
                            <label class="form-label">Company <span class="text-danger">*</span></label>
                            <select name="company_id" class="form-control" required>
                                <option value="">-- Select Company --</option>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?= $c['id'] ?>" <?= $company_id == $c['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($c['company_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="mb-3 col-md-6" style="position:relative;">
                            <label class="form-label">City <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="city" maxlength="100"
                                   value="<?= htmlspecialchars($city) ?>" required autocomplete="off">
                        </div>

                        <div class="mb-3 col-md-6">
                            <label class="form-label">State <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="state" maxlength="100"
                                   value="<?= htmlspecialchars($state) ?>" required autocomplete="off">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea class="form-control" name="notes" rows="3"><?= htmlspecialchars($notes) ?></textarea>
                    </div>

                    <div class="mb-3 form-check form-switch">
                        <input type="checkbox" class="form-check-input" name="enabled" id="enabled" value="1"
                               <?= $enabled ? 'checked' : '' ?>>
                        <label class="form-check-label" for="enabled">Enabled</label>
                    </div>

                    <div class="mt-2w">
                        <button type="submit" class="btn btn-primary w-100 w-md-auto btn-lg">
                            <i class="fas fa-save"></i> Update Venue
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script id="cities-states-data" type="application/json"><?= json_encode($cities_states, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const CITY_INPUT  = document.querySelector('input[name="city"]');
    const STATE_INPUT = document.querySelector('input[name="state"]');

    const CITIES_STATES = (() => {
        try {
            return JSON.parse(document.getElementById('cities-states-data').textContent) || [];
        } catch { return []; }
    })();

    const resultsDiv = document.createElement('div');
    resultsDiv.className = 'autocomplete-results list-group border border-secondary rounded';
    resultsDiv.style.display = 'none';
    CITY_INPUT.parentNode.appendChild(resultsDiv);

    let activeIndex = -1;

    function showResults(matches) {
        resultsDiv.innerHTML = '';
        activeIndex = -1;
        if (!matches.length) {
            resultsDiv.style.display = 'none';
            return;
        }
        matches.forEach((item) => {
            const div = document.createElement('div');
            div.className = 'autocomplete-item list-group-item list-group-item-action bg-dark text-light';
            div.textContent = `${item.city}, ${item.state}`;
            div.addEventListener('click', () => selectItem(item));
            resultsDiv.appendChild(div);
        });
        resultsDiv.style.display = 'block';
    }

    function selectItem(item) {
        CITY_INPUT.value = item.city;
        STATE_INPUT.value = item.state;
        resultsDiv.style.display = 'none';
    }

    CITY_INPUT.addEventListener('input', function () {
        const term = CITY_INPUT.value.trim().toLowerCase();
        if (!term) {
            resultsDiv.style.display = 'none';
            return;
        }
        const matches = CITIES_STATES.filter(cs => cs.city.toLowerCase().includes(term));
        showResults(matches);
    });

    CITY_INPUT.addEventListener('keydown', function (e) {
        const items = resultsDiv.querySelectorAll('.autocomplete-item');
        if (e.key === 'ArrowDown') {
            activeIndex = (activeIndex + 1) % items.length;
            updateActive(items);
            e.preventDefault();
        } else if (e.key === 'ArrowUp') {
            activeIndex = (activeIndex - 1 + items.length) % items.length;
            updateActive(items);
            e.preventDefault();
        } else if (e.key === 'Enter') {
            if (activeIndex >= 0 && activeIndex < items.length) {
                items[activeIndex].click();
                e.preventDefault();
            }
        }
    });

    function updateActive(items) {
        items.forEach(el => {
            el.classList.remove('bg-secondary', 'text-white');
            el.classList.add('bg-dark', 'text-light');
        });
        if (activeIndex >= 0 && activeIndex < items.length) {
            items[activeIndex].classList.remove('bg-dark', 'text-light');
            items[activeIndex].classList.add('bg-secondary', 'text-white');
        }
    }

    document.addEventListener('click', function (e) {
        if (!resultsDiv.contains(e.target) && e.target !== CITY_INPUT) {
            resultsDiv.style.display = 'none';
        }
    });
});
</script>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
