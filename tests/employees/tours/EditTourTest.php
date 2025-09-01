<?php

$base_url = 'http://localhost/byp/employee/artists/edit';
$list_url = 'http://localhost/byp/employee/artists/list';
$show_url = 'http://localhost/byp/employee/artists/show';



/**
 * Helper: delete artist by id.
 */
function delete_test_artist_row($id)
{
    if (!$id) return;
    $conn = db_connect();
    $stmt = $conn->prepare("DELETE FROM artists WHERE id = :id");
    $stmt->execute(['id' => (int)$id]);
}

it('Redirects unauthenticated users to login page', function () use ($base_url) {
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
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/artists/edit?id=1'));
});

it('Blocks users without edit_artists capability', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $viewer = create_test_user(null, 'client'); // lacks edit_artists
    $artist = null;

    try {
        $admin_cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();

        $cookie = login_and_get_session_cookie($viewer['username'], 'password');
        $html = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Access Denied');

    } finally {
        if ($artist) delete_test_artist_row($artist['id']);
        delete_user_by_username($admin['username']);
        delete_user_by_username($viewer['username']);
    }
});

it('Redirects to list when ID is missing or invalid or not found', function () use ($base_url) {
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
        expect($m1[1] ?? '')->toContain('/employee/artists/list');

        // Non-existent id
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
        expect($m2[1] ?? '')->toContain('/employee/artists/list');

    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Loads the edit artist form for authorized users', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();

        $html = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Edit Artist');
        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain(htmlspecialchars($artist['artist_name']));

    } finally {
        if ($artist) delete_test_artist_row($artist['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Rejects POST with invalid CSRF token', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();

        // Invalid token -> page re-renders with errors (no redirect)
        $post = http_build_query([
            'csrf_token'  => 'invalid',
            'artist_name' => 'Should Not Save',
            'notes'       => 'x',
            // omit enabled to test checkbox default path is irrelevant here
        ]);
        $html = curl_post_with_cookie($base_url . '?id=' . $artist['id'], $cookie, $post);
        expect($html)->toContain('Invalid CSRF token.');

    } finally {
        if ($artist) delete_test_artist_row($artist['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Shows error for missing Artist Name', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();

        // Get CSRF from edit page
        [$csrf_edit] = extract_csrf_from_form($base_url . '?id=' . $artist['id'], $cookie);

        // Submit with empty artist_name
        $post = http_build_query([
            'csrf_token'  => $csrf_edit,
            'artist_name' => '',
            'notes'       => 'whatever',
        ]);
        $html = curl_post_with_cookie($base_url . '?id=' . $artist['id'], $cookie, $post);
        expect($html)->toContain('Artist Name is required.');

    } finally {
        if ($artist) delete_test_artist_row($artist['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Prevents duplicate artist_name on update', function () use ($base_url) {
    $admin   = create_test_user(null, 'superadmin');
    $artist1 = $artist2 = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Create two artists
        $artist1 = create_test_artist_row('Dup_' . uniqid());
        $artist2 = create_test_artist_row('Other_' . uniqid());

        // Try to rename artist2 to artist1's name (should hit pre-check "Artist already exists.")
        [$csrf_edit] = extract_csrf_from_form($base_url . '?id=' . $artist2['id'], $cookie);
        $post = http_build_query([
            'csrf_token'  => $csrf_edit,
            'artist_name' => $artist1['artist_name'],
            'notes'       => 'dup test',
            'enabled'     => '1',
        ]);
        $html = curl_post_with_cookie($base_url . '?id=' . $artist2['id'], $cookie, $post);
        expect($html)->toContain('Artist already exists.');

    } finally {
        if ($artist1) delete_test_artist_row($artist1['id']);
        if ($artist2) delete_test_artist_row($artist2['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Successfully updates an artist and redirects to show', function () use ($base_url, $show_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Create artist
        $artist = create_test_artist_row('Edit_' . uniqid(), 0, 'old notes');

        // Get CSRF from edit page
        [$csrf_edit] = extract_csrf_from_form($base_url . '?id=' . $artist['id'], $cookie);

        $new_name  = 'Updated_' . uniqid();
        $new_notes = 'updated notes';

        // Submit edit (enable = checked)
        $post = http_build_query([
            'csrf_token'  => $csrf_edit,
            'artist_name' => $new_name,
            'notes'       => $new_notes,
            'enabled'     => '1',
        ]);

        $ch = curl_init($base_url . '?id=' . $artist['id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER         => true,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        // Expect redirect to show
        preg_match('/^Location:\s*(.*)$/mi', $resp, $mredir);
        $redirect = $mredir[1] ?? '';
        if (!str_contains($redirect, $show_url . '?id=' . $artist['id'])) {
            show_me_the_page($resp, 'edit_artist_no_redirect_to_show');
            throw new Exception("Expected redirect to show page, got '$redirect'");
        }

        // Verify DB values actually changed
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT artist_name, notes, enabled FROM artists WHERE id = :id");
        $stmt->execute(['id' => $artist['id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new Exception("Artist row missing after update");
        assert_equal($new_name, $row['artist_name'], 'Artist name should be updated');
        assert_equal($new_notes, $row['notes'], 'Notes should be updated');
        assert_equal(1, (int)$row['enabled'], 'Enabled should be 1');

        // Follow redirect and ensure flash is visible
        $html = curl_get_with_cookie($redirect, $cookie);
        expect($html)->toContain('✅ Artist updated successfully.');

    } finally {
        if ($artist) delete_test_artist_row($artist['id']);
        delete_user_by_username($admin['username']);
    }
});
