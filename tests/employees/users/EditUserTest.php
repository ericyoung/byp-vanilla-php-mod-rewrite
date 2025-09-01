<?php

$base_url = 'http://localhost/byp/employee/users/edit';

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
    expect($matches[1][0] ?? '')->toContain('/byp/auth/login?next=' . urlencode('/byp/employee/users/edit?id=1'));
});

it('Blocks users without edit_users capability', function () use ($base_url) {
    $target = create_test_user(null, 'client');

    try {
        $user = create_test_user(null, 'client'); // test actor
        $cookie = login_and_get_session_cookie($user['username'], 'password');

        $html = curl_get_with_cookie($base_url . '?id=' . $target['id'], $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username'] ?? null);
        delete_user_by_username($target['username'] ?? null);
    }
});

it('Redirects to list when ID is invalid', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init($base_url . '?id=999999');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_COOKIEFILE => $cookie,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        expect($matches[1][0] ?? '')->toContain('/employee/users/list');
    } finally {
        delete_user_by_username($admin['username'] ?? null);
    }
});


it('Loads the edit user form for authorized users', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html = curl_get_with_cookie($base_url . '?id=' . $target['id'], $cookie);

        expect($html)->toContain('Edit User');
        expect($html)->toContain('<form');
    } finally {
        delete_user_by_username($admin['username'] ?? null);
        delete_user_by_username($target['username'] ?? null);
    }
});

it('Rejects POST with invalid CSRF token', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $post_fields = http_build_query([
            'csrf_token' => 'invalid',
            'id' => $target['id'],
            'full_name' => 'Updated Name',
            'username' => $target['username'],
            'email' => $target['email'],
            'primary_phone' => '(555) 555-5555',
            'enabled' => '1',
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
    } finally {
        delete_user_by_username($admin['username'] ?? null);
        delete_user_by_username($target['username'] ?? null);
    }
});

it('Shows error for missing required fields', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token] = extract_csrf_from_form($base_url . '?id=' . $target['id'], $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'id' => $target['id'],
            'full_name' => '',
            'username' => '',
            'email' => '',
            'primary_phone' => '',
        ]);

        $html = curl_post_with_cookie($base_url . '?id=' . $target['id'], $cookie, $post_fields);
        assert_has_form_errors($html);
    } finally {
        delete_user_by_username($admin['username'] ?? null);
        delete_user_by_username($target['username'] ?? null);
    }
});

it('Rejects invalid email format', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token] = extract_csrf_from_form($base_url . '?id=' . $target['id'], $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'id' => $target['id'],
            'full_name' => 'Valid Name',
            'username' => $target['username'],
            'email' => 'invalid-email',
            'primary_phone' => '(555) 555-5555',
        ]);

        $html = curl_post_with_cookie($base_url . '?id=' . $target['id'], $cookie, $post_fields);
        assert_has_form_errors($html);
    } finally {
        delete_user_by_username($admin['username'] ?? null);
        delete_user_by_username($target['username'] ?? null);
    }
});

it('Rejects invalid phone format', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token] = extract_csrf_from_form($base_url . '?id=' . $target['id'], $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'id' => $target['id'],
            'full_name' => 'Valid Name',
            'username' => $target['username'],
            'email' => $target['email'],
            'primary_phone' => '1234567890',
        ]);

        $html = curl_post_with_cookie($base_url . '?id=' . $target['id'], $cookie, $post_fields);
        assert_has_form_errors($html);
    } finally {
        delete_user_by_username($admin['username'] ?? null);
        delete_user_by_username($target['username'] ?? null);
    }
});

it('Successfully updates user details', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token] = extract_csrf_from_form($base_url . '?id=' . $target['id'], $cookie);

        $new_name = 'Updated Name ' . uniqid();

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'id' => $target['id'],
            'full_name' => $new_name,
            'username' => $target['username'],
            'email' => $target['email'],
            'primary_phone' => '(555) 555-5555',
            'enabled' => '1',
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

        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        $redirect = $matches[1][0] ?? '';

        if (!str_contains($redirect, '/employee/users/show?id=' . $target['id'])) {
            throw new Exception("Expected redirect to show page, got '$redirect'");
        }
    } finally {
        delete_user_by_username($admin['username'] ?? null);
        delete_user_by_username($target['username'] ?? null);
    }
});
