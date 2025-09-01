<?php

$base_url = 'http://localhost/byp/employee/users/delete';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $url = $base_url . '?id=1';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/users/delete?id=1'));
});

it('Blocks users without delete_users capability', function () use ($base_url) {
    $target = create_test_user();              // user we will try to disable
    $user   = create_test_user(null, 'client'); // lacks delete_users

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $target['id'], $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($target['username']);
        delete_user_by_username($user['username']);
    }
});

it('Loads the disable user confirmation for authorized users', function () use ($base_url) {
    $target = create_test_user();
    $admin  = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $target['id'], $cookie);

        expect($html)->toContain('Disable User');
        expect($html)->toContain('Are you sure you want to disable');
        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
    } finally {
        delete_user_by_username($target['username']);
        delete_user_by_username($admin['username']);
    }
});

it('Prevents disabling own account (no form shown)', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $admin['id'], $cookie);

        expect($html)->toContain('You are attempting to disable your own account.');
        assert_true(strpos($html, 'id="disable-user-form"') === false, 'Form should be hidden when self-disable blocked');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Rejects invalid CSRF token', function () use ($base_url) {
    $target = create_test_user();
    $admin  = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $post_fields = http_build_query([
            'csrf_token' => 'invalidtoken',
        ]);

        $ch = curl_init($base_url . '?id=' . $target['id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post_fields,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_COOKIEFILE => $cookie,
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        assert_has_form_errors($html);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_user_by_username($target['username']);
        delete_user_by_username($admin['username']);
    }
});

it('Disables a user successfully', function () use ($base_url) {
    $target = create_test_user();
    $admin  = create_test_user(null, 'superadmin');
    $cookie = login_and_get_session_cookie($admin['username'], 'password');

    try {
        [$csrf_token, $_] = extract_csrf_from_form($base_url . '?id=' . $target['id'], $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
        ]);

        $ch = curl_init($base_url . '?id=' . $target['id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post_fields,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_COOKIEFILE => $cookie,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => true,
        ]);

        $response = curl_exec($ch);
        curl_close($ch);

        // Check redirect to users list
        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        $redirect = $matches[1][0] ?? '';
        if (!str_contains($redirect, '/employee/users/list')) {
            show_me_the_page($response, 'disable_user_no_redirect');
            throw new Exception("Expected redirect to users list, got '$redirect'");
        }

        // Verify DB: target user is disabled
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT enabled FROM users WHERE id = :id");
        $stmt->execute(['id' => $target['id']]);
        $enabled = (int)$stmt->fetchColumn();
        assert_equal(0, $enabled, 'User should be disabled');

    } finally {
        delete_user_by_username($target['username']);
        delete_user_by_username($admin['username']);
    }
});
