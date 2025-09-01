<?php

$base_url = 'http://localhost/byp/employee/artists/edit';
$show_url = 'http://localhost/byp/employee/artists/show';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $ch = curl_init($base_url . '?id=1');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false]);
    $resp = curl_exec($ch); curl_close($ch);
    preg_match_all('/^Location:\s*(.*)$/mi', $resp, $m);
    assert_redirect($m[0], '/byp/auth/login?next=' . urlencode('/byp/employee/artists/edit?id=1'));
});

it('Blocks users without edit_artists capability', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $viewer = create_test_user(null, 'client');
    $artist = null; $artist_name = null;
    try {
        login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        $cookie = login_and_get_session_cookie($viewer['username'], 'password');
        $html = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
        delete_user_by_username($viewer['username']);
    }
});

it('Redirects to list when ID is missing, invalid, or not found', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Missing id
        $ch = curl_init($base_url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie]);
        $r1 = curl_exec($ch); curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $r1, $m1);
        expect($m1[1] ?? '')->toContain('/employee/artists/list');

        // Invalid id format
        $ch = curl_init($base_url . '?id=abc');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie]);
        $r2 = curl_exec($ch); curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $r2, $m2);
        expect($m2[1] ?? '')->toContain('/employee/artists/list');

        // Non-existent id
        $ch = curl_init($base_url . '?id=99999999');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie]);
        $r3 = curl_exec($ch); curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $r3, $m3);
        expect($m3[1] ?? '')->toContain('/employee/artists/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Loads the edit artist form for authorized users', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null; $artist_name = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        $html = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Edit Artist');
        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain(htmlspecialchars($artist['artist_name']));
    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
    }
});

it('Rejects POST with invalid CSRF token', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null; $artist_name = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        $post = http_build_query([
            'csrf_token'  => 'invalid',
            'artist_name' => 'Should Not Save',
            'notes'       => 'x',
            'enabled'     => '1',
        ]);
        $html = curl_post_with_cookie($base_url . '?id=' . $artist['id'], $cookie, $post);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
    }
});

it('Shows error for missing Artist Name', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null; $artist_name = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        [$csrf_edit] = extract_csrf_from_form($base_url . '?id=' . $artist['id'], $cookie);
        $post = http_build_query([
            'csrf_token'  => $csrf_edit,
            'artist_name' => '',
            'notes'       => 'whatever',
        ]);
        $html = curl_post_with_cookie($base_url . '?id=' . $artist['id'], $cookie, $post);
        expect($html)->toContain('Artist Name is required.');
    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
    }
});

it('Prevents duplicate artist_name on update', function () use ($base_url) {
    $admin   = create_test_user(null, 'superadmin');
    $a1 = $a2 = null; $n1 = $n2 = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $a1 = create_test_artist_row('Dup_' . uniqid());
        $a2 = create_test_artist_row('Other_' . uniqid());
        $n1 = $a1['artist_name']; $n2 = $a2['artist_name'];

        [$csrf] = extract_csrf_from_form($base_url . '?id=' . $a2['id'], $cookie);
        $post = http_build_query([
            'csrf_token'  => $csrf,
            'artist_name' => $a1['artist_name'],
            'notes'       => 'dup test',
            'enabled'     => '1',
        ]);
        $html = curl_post_with_cookie($base_url . '?id=' . $a2['id'], $cookie, $post);
        expect($html)->toContain('Artist already exists.');
    } finally {
        if ($a1 && $a1['id']) delete_artist_by_id($a1['id']); elseif ($n1) delete_artist_by_name($n1);
        if ($a2 && $a2['id']) delete_artist_by_id($a2['id']); elseif ($n2) delete_artist_by_name($n2);
        delete_user_by_username($admin['username']);
    }
});

it('Successfully updates an artist and redirects to show', function () use ($base_url, $show_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null; $artist_name = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row('Edit_' . uniqid(), 0);
        $artist_name = $artist['artist_name'];

        [$csrf] = extract_csrf_from_form($base_url . '?id=' . $artist['id'], $cookie);

        $new_name  = 'Updated_' . uniqid();
        $new_notes = 'updated notes';

        $post = http_build_query([
            'csrf_token'  => $csrf,
            'artist_name' => $new_name,
            'notes'       => $new_notes,
            'enabled'     => '1',
        ]);

        $ch = curl_init($base_url . '?id=' . $artist['id']);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$post, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false]);
        $resp = curl_exec($ch); curl_close($ch);

        preg_match('/^Location:\s*(.*)$/mi', $resp, $mredir);
        $redirect = $mredir[1] ?? '';
        if (!str_contains($redirect, $show_url . '?id=' . $artist['id'])) {
            show_me_the_page($resp, 'edit_artist_no_redirect_to_show');
            throw new Exception("Expected redirect to show page, got '$redirect'");
        }

        // DB values changed
        $c = db_connect();
        $s = $c->prepare("SELECT artist_name, notes, enabled FROM artists WHERE id = :id");
        $s->execute(['id' => $artist['id']]);
        $row = $s->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new Exception("Artist row missing after update");
        assert_equal($new_name, $row['artist_name'], 'Artist name should be updated');
        assert_equal($new_notes, $row['notes'], 'Notes should be updated');
        assert_equal(1, (int)$row['enabled'], 'Enabled should be 1');

        // Follow redirect for flash
        $html = curl_get_with_cookie($redirect, $cookie);
        expect($html)->toContain('✅ Artist updated successfully.');
    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
    }
});
