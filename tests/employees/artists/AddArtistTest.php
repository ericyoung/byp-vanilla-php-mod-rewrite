<?php

$add_url  = 'http://localhost/byp/employee/artists/add';
$show_url = 'http://localhost/byp/employee/artists/show';

it('Redirects unauthenticated users to login page', function () use ($add_url) {
    $ch = curl_init($add_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/artists/add'));
});

it('Denies access to users without create_artists capability', function () use ($add_url) {
    $user = create_test_user(null, 'client');
    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($add_url, $cookie);
        expect($html)->toContain('You do not have permission');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Loads Add Artist form for authorized user', function () use ($add_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($add_url, $cookie);

        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain('Add Artist');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Rejects invalid CSRF token', function () use ($add_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $post_fields = http_build_query([
            'csrf_token'  => 'invalidtoken',
            'artist_name' => 'Bad Artist',
            'enabled'     => '1',
        ]);

        $html = curl_post_with_cookie($add_url, $cookie, $post_fields);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Validates required Artist Name', function () use ($add_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token] = extract_csrf_from_form($add_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token'  => $csrf_token,
            'artist_name' => '',
            'enabled'     => '1',
        ]);

        $html = curl_post_with_cookie($add_url, $cookie, $post_fields);
        expect($html)->toContain('Artist Name is required.');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Creates an Artist successfully (redirect then flash on show)', function () use ($add_url, $show_url) {
    $admin = create_test_user(null, 'superadmin');
    $created_id = null;
    $uniq = 'Artist_' . uniqid();
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token] = extract_csrf_from_form($add_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token'  => $csrf_token,
            'artist_name' => $uniq,
            'notes'       => 'notes ' . $uniq,
            'enabled'     => '1',
        ]);

        // capture Location header
        $ch = curl_init($add_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        preg_match('/^Location:\s*(.*)$/mi', $response, $m);
        $location = $m[1] ?? '';
        expect($location)->toContain($show_url . '?id=');

        if (preg_match('/id=(\d+)/', $location, $idm)) {
            $created_id = (int)$idm[1];
        } else {
            // Fallback if header parse fails
            $created_id = find_artist_id_by_name($uniq);
        }

        $show_html = curl_get_with_cookie($location ?: ($show_url . '?id=' . $created_id), $cookie);
        expect($show_html)->toContain('✅ Artist added successfully.');
        expect($show_html)->toContain($uniq);
    } finally {
        if ($created_id) delete_artist_by_id($created_id);
        else delete_artist_by_name($uniq);
        delete_user_by_username($admin['username']);
    }
});

it('Prevents duplicate Artist (name+enabled)', function () use ($add_url) {
    $admin = create_test_user(null, 'superadmin');
    $created_id = null;
    $name = 'Dup_' . uniqid();
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // First create
        [$csrf1] = extract_csrf_from_form($add_url, $cookie);
        $post1 = http_build_query([
            'csrf_token'  => $csrf1,
            'artist_name' => $name,
            'enabled'     => '1',
        ]);
        $ch = curl_init($add_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post1,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $resp1 = curl_exec($ch);
        curl_close($ch);
        preg_match('/^Location:\s*(.*)$/mi', $resp1, $m1);
        if (preg_match('/id=(\d+)/', $m1[1] ?? '', $idm)) {
            $created_id = (int)$idm[1];
        } else {
            // Fallback to lookup by unique name
            $created_id = find_artist_id_by_name($name);
        }

        // Attempt duplicate (same name, same enabled=1)
        [$csrf2] = extract_csrf_from_form($add_url, $cookie);
        $post2 = http_build_query([
            'csrf_token'  => $csrf2,
            'artist_name' => $name,
            'enabled'     => '1',
        ]);
        $html = curl_post_with_cookie($add_url, $cookie, $post2);
        expect($html)->toContain('Artist already exists.');
    } finally {
        if ($created_id) delete_artist_by_id($created_id);
        else delete_artist_by_name($name);
        delete_user_by_username($admin['username']);
    }
});
