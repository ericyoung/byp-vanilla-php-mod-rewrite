<?php

$base_url = 'http://localhost/byp/employee/artists/delete';
$list_url = 'http://localhost/byp/employee/artists/list';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $ch = curl_init($base_url . '?id=1');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false]);
    $resp = curl_exec($ch); curl_close($ch);
    preg_match_all('/^Location:\s*(.*)$/mi', $resp, $m);
    assert_redirect($m[0], '/byp/auth/login?next=' . urlencode('/byp/employee/artists/delete?id=1'));
});

it('Blocks users without delete_artists capability', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $user   = create_test_user(null, 'client');
    $artist = null; $artist_name = null;

    try {
        login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Access Denied');

    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
        delete_user_by_username($user['username']);
    }
});

it('Loads the disable artist confirmation for authorized users', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null; $artist_name = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        $html = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Disable Artist');
        expect($html)->toContain('Are you sure you want to disable');
        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain($artist['artist_name']);

    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
    }
});

it('Redirects when ID is missing or invalid', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie]);
        $r1 = curl_exec($ch); curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $r1, $m1);
        expect($m1[1] ?? '')->toContain('/employee/artists/list');

        $ch = curl_init($base_url . '?id=99999999');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie]);
        $r2 = curl_exec($ch); curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $r2, $m2);
        expect($m2[1] ?? '')->toContain('/employee/artists/list');

    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Rejects invalid CSRF token (redirects back and shows flash)', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null; $artist_name = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        $post = http_build_query(['csrf_token' => 'invalidtoken']);
        $ch = curl_init($base_url . '?id=' . $artist['id']);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$post, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false]);
        $resp = curl_exec($ch); curl_close($ch);

        preg_match('/^Location:\s*(.*)$/mi', $resp, $m);
        $redirect = $m[1] ?? '';
        expect($redirect)->toContain('/employee/artists/delete?id=' . $artist['id']);

        $html = curl_get_with_cookie($redirect, $cookie);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
    }
});

it('Disables an artist successfully', function () use ($base_url, $list_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = null; $artist_name = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $artist = create_test_artist_row();
        $artist_name = $artist['artist_name'];

        [$csrf] = extract_csrf_from_form($base_url . '?id=' . $artist['id'], $cookie);
        $post = http_build_query(['csrf_token' => $csrf]);

        $ch = curl_init($base_url . '?id=' . $artist['id']);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$post, CURLOPT_COOKIEJAR=>$cookie, CURLOPT_COOKIEFILE=>$cookie, CURLOPT_HEADER=>true, CURLOPT_FOLLOWLOCATION=>false]);
        $resp = curl_exec($ch); curl_close($ch);

        preg_match('/^Location:\s*(.*)$/mi', $resp, $m);
        $loc = $m[1] ?? '';
        expect($loc)->toContain($list_url);

        $html = curl_get_with_cookie($loc, $cookie);
        expect($html)->toContain('✅ Artist disabled successfully.');

        $c = db_connect();
        $s = $c->prepare("SELECT enabled FROM artists WHERE id=:id");
        $s->execute(['id' => $artist['id']]);
        assert_equal(0, (int)$s->fetchColumn(), 'Artist should be disabled');

    } finally {
        if ($artist && $artist['id']) delete_artist_by_id($artist['id']);
        elseif ($artist_name) delete_artist_by_name($artist_name);
        delete_user_by_username($admin['username']);
    }
});
