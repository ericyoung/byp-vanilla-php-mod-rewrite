<?php
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

function cleanup_company($company_name) {
    $conn = db_connect();

    $stmt = $conn->prepare("DELETE FROM companies WHERE company_name = ?");
    $stmt->execute([$company_name]);
}

function extract_csrf_from_form($url, $cookie_file) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookie_file,
        CURLOPT_COOKIEFILE => $cookie_file,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $matches)) {
        throw new Exception("Unable to extract CSRF token from form");
    }

    return [$matches[1], $html];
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
