<?php

$base_url = 'http://localhost/byp/employee/artists/delete';
$list_url = 'http://localhost/byp/employee/artists/list';

/**
 * Helper: create a test artist row and return its id.
 * Uses minimal columns to avoid schema guessing.
 */
function create_test_artist($name = null) {
    $name = $name ?: ('Artist ' . strtolower(uniqid()));
    $conn = db_connect();

    // Try minimal insert; assume 'artist_name' exists and 'enabled' defaults to 1 (fallback set explicitly)
    $sql = "INSERT INTO artists (artist_name, enabled) VALUES (:artist_name, 1)";
    $stmt = $conn->prepare($sql);
    $stmt->execute(['artist_name' => $name]);

    $id = (int)$conn->lastInsertId();
    if (!$id) {
        throw new Exception("Failed to create test artist");
    }
    return ['id' => $id, 'artist_name' => $name];
}

/**
 * Helper: delete a test artist by id.
 */
// function delete_artist_by_id($id) {
//     if (!$id) return;
//     $conn = db_connect();
//     $stmt = $conn->prepare("DELETE FROM artists WHERE id = :id");
//     $stmt->execute(['id' => (int)$id]);
// }

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    // use a valid-looking id
    $url = $base_url . '?id=1';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/artists/delete?id=1'));
});

it('Blocks users without delete_artists capability', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin'); // to create the record
    $user   = create_test_user(null, 'client');     // lacks delete_artists
    $artist = null;

    try {
        // create an artist row as admin (DB direct, no UI dependency)
        $cookie_admin = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist();

        // client tries to access delete page
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Access Denied');

    } finally {
        if ($artist && $artist['id']) {
            delete_artist_by_id($artist['id']);
        }
        delete_user_by_username($admin['username']);
        delete_user_by_username($user['username']);
    }
});

it('Loads the disable artist confirmation for authorized users', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // create artist
        $artist = create_test_artist();

        $html = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Disable Artist');
        expect($html)->toContain('Are you sure you want to disable');
        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
        // should show the artist name as well
        expect($html)->toContain(htmlspecialchars($artist['artist_name']));

    } finally {
        if ($artist && $artist['id']) {
            delete_artist_by_id($artist['id']);
        }
        delete_user_by_username($admin['username']);
    }
});

it('Redirects when ID is missing or invalid', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Missing id
        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $resp, $m1);
        $loc1 = $m1[1] ?? '';
        expect($loc1)->toContain('/employee/artists/list');

        // Invalid id (non-existent)
        $bad_id = 99999999;
        $ch = curl_init($base_url . '?id=' . $bad_id);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $resp2 = curl_exec($ch);
        curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $resp2, $m2);
        $loc2 = $m2[1] ?? '';
        expect($loc2)->toContain('/employee/artists/list');

    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Rejects invalid CSRF token (redirects back and shows flash)', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // create artist
        $artist = create_test_artist();

        // Post invalid CSRF to delete page
        $post_fields = http_build_query(['csrf_token' => 'invalidtoken']);
        $ch = curl_init($base_url . '?id=' . $artist['id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        // Expect redirect back to delete page
        preg_match('/^Location:\s*(.*)$/mi', $response, $mm);
        $redirect = $mm[1] ?? '';
        expect($redirect)->toContain('/employee/artists/delete?id=' . $artist['id']);

        // Follow and confirm flash
        $html = curl_get_with_cookie($redirect, $cookie);
        expect($html)->toContain('Invalid CSRF token.');

    } finally {
        if ($artist && $artist['id']) {
            delete_artist_by_id($artist['id']);
        }
        delete_user_by_username($admin['username']);
    }
});

it('Disables an artist successfully', function () use ($base_url, $list_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // create artist
        $artist = create_test_artist();

        // get CSRF from delete page
        [$csrf_token_del, $_] = extract_csrf_from_form($base_url . '?id=' . $artist['id'], $cookie);

        // submit deletion (disable)
        $post_fields = http_build_query(['csrf_token' => $csrf_token_del]);
        $ch = curl_init($base_url . '?id=' . $artist['id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        // Check redirect to list
        preg_match('/^Location:\s*(.*)$/mi', $response, $mm);
        $redirect = $mm[1] ?? '';
        if (!str_contains($redirect, '/employee/artists/list')) {
            show_me_the_page($response, 'disable_artist_no_redirect');
            throw new Exception("Expected redirect to artists list, got '$redirect'");
        }

        // Follow and confirm flash success
        $list_html = curl_get_with_cookie($redirect, $cookie);
        expect($list_html)->toContain('✅ Artist disabled successfully.');

        // Verify DB: enabled = 0
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT enabled FROM artists WHERE id = :id");
        $stmt->execute(['id' => $artist['id']]);
        $enabled = (int)$stmt->fetchColumn();
        assert_equal(0, $enabled, 'Artist should be disabled');

    } finally {
        if ($artist && $artist['id']) {
            delete_artist_by_id($artist['id']);
        }
        delete_user_by_username($admin['username']);
    }
});
