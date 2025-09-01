<?php
// run all tests via: php tests/test_runner.php
// or specifically via: php tests/test_runner.php AddCompanyTest

$filter = $argv[1] ?? null;

$test_files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__));
foreach ($iterator as $file) {
    // if ($file->isFile() && preg_match('/Test\.php$/', $file->getFilename())) {
    if (
        $file->isFile() &&
        preg_match('/Test\.php$/', $file->getFilename()) &&
        (!$filter || stripos($file->getFilename(), $filter) !== false)
    ) {
        $test_files[] = $file->getPathname();
    }
}
$total = $passed = 0;
$test_results = [];

function it($desc, $callback) {
    global $total, $passed, $test_results;
    $total++;
    try {
        $callback();
        echo "✅ $desc\n";
        $test_results[] = ['name' => $desc, 'success' => true];
        $passed++;
    } catch (Exception $e) {
        echo "❌ $desc\n";
        echo "   ↳ " . $e->getMessage() . "\n";
        $test_results[] = ['name' => $desc, 'success' => false, 'message' => $e->getMessage()];
    }
}

function expect($actual) {
    return new class($actual) {
        private $actual;
        public function __construct($actual) {
            $this->actual = $actual;
        }
        public function toContain($expected) {
            if (strpos($this->actual, $expected) === false) {
                throw new Exception("Expected to contain '$expected'");
            }
        }
        public function toEqual($expected) {
            if ($this->actual !== $expected) {
                throw new Exception("Expected '$expected', got '{$this->actual}'");
            }
        }
    };
}

function assert_true($condition, $message = '') {
    if (!$condition) throw new Exception($message ?: 'Expected true but got false');
    echo "✅ assert_true passed.\n";
}

function assert_false($condition, $message = '') {
    if ($condition) throw new Exception($message ?: 'Expected false but got true');
    echo "✅ assert_false passed.\n";
}

function assert_equal($expected, $actual, $message = '') {
    if ($expected !== $actual) {
        throw new Exception($message ?: "Expected '$expected', got '$actual'");
    }
    echo "✅ assert_equal passed.\n";
}

function assert_not_equal($expected, $actual, $message = '') {
    if ($expected === $actual) {
        throw new Exception($message ?: "Expected not equal but both were '$actual'");
    }
    echo "✅ assert_not_equal passed.\n";
}

function assert_redirect($headers, $expectedLocation, $message = '') {
    foreach ($headers as $header) {
        if (stripos($header, 'Location:') === 0) {
            $location = trim(substr($header, 9));

            // Allow full URL with expectedLocation as suffix
            if ($location === $expectedLocation || str_contains($location, $expectedLocation)) {
                echo "✅ assert_redirect passed.\n";
                return;
            } else {
                throw new Exception($message ?: "Expected location to contain '$expectedLocation', got '$location'");
            }
        }
    }
    throw new Exception($message ?: "No Location header found");
}

function assert_has_form_errors($html, $message = '') {
    if (strpos($html, 'alert-danger') === false) {
        throw new Exception($message ?: 'Expected alert-danger but not found');
    }
    echo "✅ assert_has_form_errors passed.\n";
}

function assert_success_alert($html, $message = '') {
    if (strpos($html, 'alert-success') === false) {
        throw new Exception($message ?: 'Expected alert-success but not found');
    }
    echo "✅ assert_success_alert passed.\n";
}

function assert_danger_alert($html, $message = '') {
    if (strpos($html, 'alert-danger') === false) {
        throw new Exception($message ?: 'Expected alert-danger but not found');
    }
    echo "✅ assert_danger_alert passed.\n";
}

function assert_redirected_to($headers, $expectedPath, $message = '') {
    foreach ($headers as $header) {
        if (stripos($header, 'Location:') === 0) {
            $actual = trim(substr($header, 9));
            if ($actual === $expectedPath) {
                echo "✅ assert_redirected_to passed.\n";
                return;
            } else {
                throw new Exception($message ?: "Expected redirect to '$expectedPath', got '$actual'");
            }
        }
    }
    throw new Exception($message ?: "No Location header found in response");
}

function curl_get_with_cookie($url, $cookie_file) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_COOKIEFILE => $cookie_file,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);
    return $html;
}




function login_and_get_session_cookie($username, $password) {
    $login_url = 'http://localhost/byp/auth/login';
    $cookie_file = tempnam(sys_get_temp_dir(), 'cookies');

    // Step 1: Get login page and extract CSRF token
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $login_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_COOKIEFILE => $cookie_file,
    ]);
    $login_page = curl_exec($ch);
    curl_close($ch);

    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $login_page, $matches)) {
        throw new Exception("Unable to extract CSRF token");
    }
    $csrf_token = $matches[1];

    // Step 2: Post login
    $post_fields = http_build_query([
        'username' => $username,
        'password' => $password,
        'csrf_token' => $csrf_token
    ]);

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $login_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post_fields,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_COOKIEFILE => $cookie_file,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    return $cookie_file;
}

function print_summary() {
    global $test_results;
    $passed = $failed = 0;
    echo "\n====================================================================";
    echo "\n=== Test Summary ===================================================";
    echo "\n====================================================================\n\n";

    foreach ($test_results as $result) {
        if ($result['success']) {
            echo "✅ {$result['name']}\n";
            $passed++;
        } else {
            echo "❌ {$result['name']} - {$result['message']}\n";
            $failed++;
        }
    }

    echo "\nTotal: " . count($test_results) . " | Passed: $passed | Failed: $failed\n";
}



///////////////////
// HELPERS
///////////////////


// require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

function create_test_user($username = null, $role = 'guest', $is_verified = true) {
    $conn = db_connect();

    if (!$username) {
        $username = 'testuser_' . uniqid();
    }

    $full_name = "Test User";
    $email = $username . '@example.com';
    $password = 'password';
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $verification_token = $is_verified ? null : bin2hex(random_bytes(32));
    $verified_flag = $is_verified ? 1 : 0;

    $stmt = $conn->prepare("INSERT INTO users (
        full_name, username, email, password_hash, verification_token, is_verified, role
    ) VALUES (
        :full_name, :username, :email, :hash, :token, :verified, :role
    )");

    $stmt->execute([
        'full_name' => $full_name,
        'username' => $username,
        'email' => $email,
        'hash' => $hash,
        'token' => $verification_token,
        'verified' => $verified_flag,
        'role' => $role,
    ]);

    return [
        'id' => $conn->lastInsertId(),
        'username' => $username,
        'email' => $email,
        'full_name' => $full_name, // ✅ add this
        'password' => $password,
        'role' => $role,
        'is_verified' => $is_verified
    ];
}

function delete_user_by_username($username) {
    $conn = db_connect();

    $stmt = $conn->prepare("DELETE FROM users WHERE username = :username");
    $stmt->execute(['username' => $username]);
}

function delete_user_by_id($user_id) {
    $conn = db_connect();

    // No role cleanup needed — role is stored directly on the user
    $stmt = $conn->prepare("DELETE FROM users WHERE id = :id");
    $stmt->execute(['id' => $user_id]);
}

function set_user_role($username, $new_role) {
    $conn = db_connect();

    $stmt = $conn->prepare("UPDATE users SET role = :role WHERE username = :username");
    $stmt->execute([
        'role' => $new_role,
        'username' => $username
    ]);
}

function curl_post_with_cookie($url, $cookie, $post_fields, $follow_redirects = true) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post_fields,
        CURLOPT_COOKIEJAR => $cookie,
        CURLOPT_COOKIEFILE => $cookie,
        CURLOPT_FOLLOWLOCATION => $follow_redirects,
        CURLOPT_HEADER => !$follow_redirects, // keep headers if not following
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    return $response;
}

function curl_post_follow($url, $cookie, $post_fields) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post_fields,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
        CURLOPT_FOLLOWLOCATION => true,   // follow redirect chain
        CURLOPT_HEADER         => false,  // body only
    ]);
    $html = curl_exec($ch);
    $final_url = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    curl_close($ch);
    return [$html, $final_url];
}


function cleanup_company($company_name) {
    $conn = db_connect();

    $stmt = $conn->prepare("DELETE FROM companies WHERE company_name = ?");
    $stmt->execute([$company_name]);
}

function delete_client_by_id(int $id): void {
    $conn = db_connect();
    $stmt = $conn->prepare("DELETE FROM clients WHERE id = :id");
    $stmt->execute(['id' => $id]);
}

// function extract_csrf_from_form_OLD($url, $cookie_file) {
//     $ch = curl_init($url);
//     curl_setopt_array($ch, [
//         CURLOPT_RETURNTRANSFER => true,
//         CURLOPT_COOKIEJAR => $cookie_file,
//         CURLOPT_COOKIEFILE => $cookie_file,
//     ]);
//     $html = curl_exec($ch);
//     curl_close($ch);
//
//     if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $matches)) {
//         throw new Exception("Unable to extract CSRF token from form");
//     }
//
//     return [$matches[1], $html];
// }

function extract_csrf_from_form($url, $cookie_file) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_COOKIEFILE => $cookie_file,
        CURLOPT_FOLLOWLOCATION => true, // follow any redirects to land on the actual form
        CURLOPT_HEADER => false,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    if ($html === false || $html === '') {
        throw new Exception("Unable to load form HTML for CSRF extraction");
    }

    // Robust regex:
    // - accepts single or double quotes
    // - matches input elements where name=csrf_token appears anywhere
    // - captures the value regardless of attribute order
    $patterns = [
        // name then value (any quotes, any spacing, other attributes ok)
        '/<input[^>]*\bname=[\'"]csrf_token[\'"][^>]*\bvalue=[\'"]([^\'"]+)[\'"][^>]*>/i',
        // value then name
        '/<input[^>]*\bvalue=[\'"]([^\'"]+)[\'"][^>]*\bname=[\'"]csrf_token[\'"][^>]*>/i',
        // fallback: id="csrf_token"
        '/<input[^>]*\bid=[\'"]csrf_token[\'"][^>]*\bvalue=[\'"]([^\'"]+)[\'"][^>]*>/i',
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $html, $m)) {
            return [$m[1], $html];
        }
    }

    // Optional: write the HTML to a debug file to inspect when things fail
    // show_me_the_page_without_popup($html, 'csrf_extract_debug');

    throw new Exception("Unable to extract CSRF token from form");
}


// show_me_the_page($html, 'Blocks users without create_companies capability');
function show_me_the_page($html, $name = '') {
    // Sanitize the name to make it filename-safe
    $safeName = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '_', $name));

    // If no name, use a unique ID
    if (!$safeName) {
        $safeName = uniqid();
    }

    $file = __DIR__ . "/show_me_the_page_{$safeName}.html";
    file_put_contents($file, $html);

    // OS-specific open command
    if (PHP_OS_FAMILY === 'Windows') {
        pclose(popen("start " . escapeshellarg($file), "r"));
    } elseif (PHP_OS_FAMILY === 'Darwin') {
        exec("open " . escapeshellarg($file));
    } elseif (PHP_OS_FAMILY === 'Linux') {
        exec("xdg-open " . escapeshellarg($file));
    } else {
        echo "⚠️ Cannot auto-open browser on this OS.\n";
    }
}

// show_me_the_page_without_popup($html, 'Blocks users without create_companies capability');
function show_me_the_page_without_popup($html, $name = '') {
    // Sanitize the name to make it filename-safe
    $safeName = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '_', $name));

    // If no name, use a unique ID
    if (!$safeName) {
        $safeName = uniqid();
    }

    $file = __DIR__ . "/show_me_the_page_{$safeName}.html";
    file_put_contents($file, $html);
}

function create_test_company($suffix, $enabled = true) {
    $conn = db_connect();
    $stmt = $conn->prepare("INSERT INTO companies (company_name, company_number, contact_phone, enabled) VALUES (:company_name, :company_number, :contact_phone, :enabled)");
    $stmt->execute([
        'company_name' => "EditTest $suffix",
        'company_number' => "ET$suffix",
        'contact_phone' => '(555) 555-5555',
        'enabled' => $enabled ? 1 : 0,
    ]);
    return $conn->lastInsertId();
}

function delete_company_by_id($id) {
    $conn = db_connect();
    $stmt = $conn->prepare("DELETE FROM companies WHERE id = :id");
    $stmt->execute(['id' => $id]);
}

// Minimal fixture creator used across tests
function create_enabled_client(string $notes = 'test client', ?int $company_id = null, ?int $user_id = null): array {
    $conn = db_connect();

    if ($user_id === null) {
        $user = create_test_user(null, 'client', true);
        $user_id = (int)$user['id'];
    } else {
        $user = null;
    }

    if ($company_id === null) {
        $company_id = (int)create_test_company('SharedClient');
    }

    $stmt = $conn->prepare("INSERT INTO clients (notes, company_id, user_id, enabled)
                            VALUES (:notes, :company_id, :user_id, 1)");
    $stmt->execute([
        'notes'      => $notes,
        'company_id' => $company_id,
        'user_id'    => $user_id,
    ]);
    $client_id = (int)$conn->lastInsertId();

    return [
        'client_id'  => $client_id,
        'company_id' => $company_id,
        'user_id'    => $user_id,
        'user'       => $user, // may be null if provided
    ];
}

function seed_password_reset_token_for_username($username, $token, $expiresSeconds = 600) {
    // This mirrors your app: token is hex(64), expires is NOW() + N seconds
    require_once __DIR__ . '/../includes/db.php'; // adjust path if your runner differs
    $conn = db_connect();
    $stmt = $conn->prepare("UPDATE users SET password_reset_token = :t, password_reset_expires = DATE_ADD(NOW(), INTERVAL :s SECOND) WHERE username = :u");
    $stmt->execute(['t' => $token, 's' => (int)$expiresSeconds, 'u' => $username]);
    return $stmt->rowCount() > 0;
}

function seed_verification_token_for_username($username, $token) {
    // Adjust include path if your runner loads db differently
    require_once __DIR__ . '/../includes/db.php';
    $conn = db_connect();
    $stmt = $conn->prepare("
        UPDATE users
        SET verification_token = :t, is_verified = 0
        WHERE username = :u
    ");
    $stmt->execute(['t' => $token, 'u' => $username]);
    return $stmt->rowCount() > 0;
}

function delete_tour_by_id($id) {
    $conn = db_connect();
    $stmt = $conn->prepare("DELETE FROM tours WHERE id = :id");
    $stmt->execute(['id' => $id]);
}

function get_any_artist_id() {
    $conn = db_connect();
    $stmt = $conn->query("SELECT id FROM artists WHERE enabled=1 ORDER BY id LIMIT 1");
    $id = $stmt->fetchColumn();
    if (!$id) {
        throw new Exception("No enabled artist found in database for testing.");
    }
    return (int)$id;
}

function get_artist_name_by_id($id) {
    $conn = db_connect();
    $stmt = $conn->prepare("SELECT artist_name FROM artists WHERE id=?");
    $stmt->execute([$id]);
    $name = $stmt->fetchColumn();
    if (!$name) {
        throw new Exception("Artist with ID {$id} not found.");
    }
    return $name;
}

/** Cleanup helpers */
// function delete_artist_by_id($id) {
//     if (!$id) return;
//     $c = db_connect();
//     $s = $c->prepare("DELETE FROM artists WHERE id = :id");
//     $s->execute(['id' => (int)$id]);
// }
function delete_artist_by_name($name) {
    if (!$name) return;
    $c = db_connect();
    $s = $c->prepare("DELETE FROM artists WHERE artist_name = :n");
    $s->execute(['n' => $name]);
}
function find_artist_id_by_name($name) {
    if (!$name) return null;
    $c = db_connect();
    $s = $c->prepare("SELECT id FROM artists WHERE artist_name = :n ORDER BY id DESC LIMIT 1");
    $s->execute(['n' => $name]);
    $id = $s->fetchColumn();
    return $id ? (int)$id : null;
}

// function create_test_artist_row($name = null, $enabled = 1) {
//     $name = $name ?: ('Artist_' . uniqid());
//     $c = db_connect();
//     $s = $c->prepare("INSERT INTO artists (artist_name, enabled) VALUES (:n, :e)");
//     $s->execute(['n' => $name, 'e' => (int)$enabled]);
//     $id = (int)$c->lastInsertId();
//     if (!$id) throw new Exception("Failed to insert artist");
//     return ['id' => $id, 'artist_name' => $name];
// }

function update_tour_account_rep($tour_id, $user_id) {
    $conn = db_connect();
    $stmt = $conn->prepare("UPDATE tours SET account_rep_id = :uid WHERE id = :tid");
    $stmt->execute(['uid' => (int)$user_id, 'tid' => (int)$tour_id]);
}

function create_test_artist_row($name = null, $enabled = 1, $notes = '') {
    $name = $name ?: ('Artist_' . uniqid());
    $conn = db_connect();
    $stmt = $conn->prepare("INSERT INTO artists (artist_name, notes, enabled) VALUES (:name, :notes, :enabled)");
    $stmt->execute(['name' => $name, 'notes' => $notes, 'enabled' => (int)$enabled]);
    $id = (int)$conn->lastInsertId();
    if (!$id) throw new Exception("Failed to insert test artist");
    return ['id' => $id, 'artist_name' => $name];
}

function link_artist_to_tour($tour_id, $artist_id, $headliner = 0) {
    $conn = db_connect();
    $stmt = $conn->prepare("INSERT INTO tours_artists (tour_id, artist_id, headliner) VALUES (:tid, :aid, :headliner)");
    $stmt->execute(['tid' => (int)$tour_id, 'aid' => (int)$artist_id, 'headliner' => (int)$headliner]);
}

function cleanup_tour_and_links($tour_id) {
    $conn = db_connect();
    // Remove links first to satisfy FK constraints, if any
    $stmt = $conn->prepare("DELETE FROM tours_artists WHERE tour_id = :tid");
    $stmt->execute(['tid' => (int)$tour_id]);
    $stmt = $conn->prepare("DELETE FROM tours WHERE id = :tid");
    $stmt->execute(['tid' => (int)$tour_id]);
}

function delete_artist_by_id($id) {
    $conn = db_connect();
    // Also clear any links
    $stmt = $conn->prepare("DELETE FROM tours_artists WHERE artist_id = :aid");
    $stmt->execute(['aid' => (int)$id]);
    $stmt = $conn->prepare("DELETE FROM artists WHERE id = :aid");
    $stmt->execute(['aid' => (int)$id]);
}

/** Tours test helpers (minimal, schema-safe) */
function create_test_tour_full(array $overrides = []) {
    $c = db_connect();
    $data = array_merge([
        'tour_name' => 'Tour_' . uniqid(),
        'enabled'   => 1,
    ], $overrides);

    // Minimal insert: only certain columns to avoid schema mismatches
    $s = $c->prepare("INSERT INTO tours (tour_name, enabled) VALUES (:n, :e)");
    $s->execute(['n' => $data['tour_name'], 'e' => (int)$data['enabled']]);

    $id = (int)$c->lastInsertId();
    $data['id'] = $id;
    return $data;
}


// Run tests
// Make this the last thing in the file!
foreach ($test_files as $file) {
    require $file;
}

print_summary();
