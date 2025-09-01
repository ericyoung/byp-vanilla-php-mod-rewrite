<?php

$base_url = 'http://localhost/byp/auth/impersonate';

it('Denies access without impersonate capability (and not impersonating)', function () use ($base_url) {
    $user = create_test_user(null, 'client'); // no impersonate

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_id($user['id']);
    }
});

it('Loads the impersonate list for admins', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('Impersonate a User');
        expect($html)->toContain('<form');                 // has forms for impersonation
        expect($html)->toContain('name="csrf_token"');     // CSRF present
        expect($html)->toContain('name="user_id"');        // hidden user_id inputs
    } finally {
        delete_user_by_id($admin['id']);
    }
});

it('Rejects start impersonation with invalid CSRF', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $post_fields = http_build_query([
            'csrf_token' => 'badtoken',
            'user_id'    => $target['id'],
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post_fields, true);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_user_by_id($admin['id']);
        delete_user_by_id($target['id']);
    }
});

it('Prevents impersonating yourself', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf]  = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'user_id'    => $admin['id'], // same user
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post_fields, true);
        expect($html)->toContain('You cannot impersonate yourself.');
    } finally {
        delete_user_by_id($admin['id']);
    }
});



it('Starts impersonation and shows Stop button with impersonated name', function () {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], $admin['password']);

        [$csrf, $html] = extract_csrf_from_form('http://localhost/byp/auth/impersonate', $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'user_id'    => $target['id']
        ]);
        curl_post_with_cookie('http://localhost/byp/auth/impersonate', $cookie, $post_fields);

        $html_after = curl_get_with_cookie('http://localhost/byp/auth/impersonate', $cookie);
        expect($html_after)->toContain($target['full_name']);
    } finally {
        delete_user_by_id($target['id']);
        delete_user_by_id($admin['id']);
    }
});



it('Rejects stop impersonation with invalid CSRF', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Start impersonation first
        [$csrf] = extract_csrf_from_form($base_url, $cookie);
        $start_fields = http_build_query([
            'csrf_token' => $csrf,
            'user_id'    => $target['id'],
        ]);
        curl_post_follow($base_url, $cookie, $start_fields);

        // Now try to stop with bad CSRF
        $bad_fields = http_build_query([
            'csrf_token' => 'nope',
            'stop'       => '1',
        ]);
        $html = curl_post_with_cookie($base_url, $cookie, $bad_fields, true);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_user_by_id($admin['id']);
        delete_user_by_id($target['id']);
    }
});

it('Stops impersonation and hides the Stop button', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Start impersonation
        [$csrf1] = extract_csrf_from_form($base_url, $cookie);
        $start_fields = http_build_query([
            'csrf_token' => $csrf1,
            'user_id'    => $target['id'],
        ]);
        curl_post_follow($base_url, $cookie, $start_fields);

        // Stop impersonation
        [$csrf2] = extract_csrf_from_form($base_url, $cookie);
        $stop_fields = http_build_query([
            'csrf_token' => $csrf2,
            'stop'       => '1',
        ]);
        [$html_after, $_] = curl_post_follow($base_url, $cookie, $stop_fields);

        // Stop button should be gone
        if (strpos($html_after, 'Stop Impersonating') !== false) {
            throw new Exception("Stop button still visible after stopping impersonation");
        }
    } finally {
        delete_user_by_id($admin['id']);
        delete_user_by_id($target['id']);
    }
});

it('Returns "User not found." when starting impersonation with invalid user', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'user_id'    => 99999999, // unlikely to exist
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post_fields, true);
        expect($html)->toContain('User not found.');
    } finally {
        delete_user_by_id($admin['id']);
    }
});
