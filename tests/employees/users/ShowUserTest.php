<?php

$base_url = 'http://localhost/byp/employee/users/show';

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
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/users/show?id=1'));
});

it('Denies access to users without view_users capability', function () use ($base_url) {
    $user = create_test_user(null, 'client'); // no view_users
    $another_user = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$another_user['id']}", $cookie);

        expect($html)->toContain('Access Denied');

    } finally {
        delete_user_by_id($user['id']);
        delete_user_by_id($another_user['id']);
    }
});

it('Redirects with error if user ID is missing', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');

        $ch = curl_init($base_url);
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
        assert_redirect($matches[0], '/byp/employee/users/list');

    } finally {
        delete_user_by_id($user['id']);
    }
});

it('Redirects with error if user not found', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $url = "{$base_url}?id=999999"; // unlikely to exist

        $ch = curl_init($url);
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
        assert_redirect($matches[0], '/byp/employee/users/list');

    } finally {
        delete_user_by_id($user['id']);
    }
});

it('Displays user details for authorized user', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $another_user = create_test_user();

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$another_user['id']}", $cookie);

        expect($html)->toContain($another_user['username']);
        expect($html)->toContain($another_user['email']);
        expect($html)->toContain('View User');

    } finally {
        delete_user_by_id($user['id']);
        delete_user_by_id($another_user['id']);
    }
});

it('Shows edit button if user has edit_users', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $another_user = create_test_user();

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$another_user['id']}", $cookie);

        expect($html)->toContain("/employee/users/edit?id={$another_user['id']}");

    } finally {
        delete_user_by_id($user['id']);
        delete_user_by_id($another_user['id']);
    }
});

it('Does not show edit button without edit_users', function () use ($base_url) {
    $user = create_test_user(null, 'client'); // no edit_users
    $another_user = create_test_user();

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$another_user['id']}", $cookie);

        if (str_contains($html, "/employee/users/edit?id={$another_user['id']}")) {
            throw new Exception("Unexpected edit button found.");
        }

    } finally {
        delete_user_by_id($user['id']);
        delete_user_by_id($another_user['id']);
    }
});

it('Shows delete button if user has delete_users and user is enabled', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $another_user = create_test_user();

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$another_user['id']}", $cookie);

        expect($html)->toContain("/employee/users/delete?id={$another_user['id']}");

    } finally {
        delete_user_by_id($user['id']);
        delete_user_by_id($another_user['id']);
    }
});

it('Does not show delete button if user is disabled', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $another_user = create_test_user();

    // Disable the user
    $conn = db_connect();
    $stmt = $conn->prepare("UPDATE users SET enabled = 0 WHERE id = :id");
    $stmt->execute(['id' => $another_user['id']]);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$another_user['id']}", $cookie);

        if (str_contains($html, "/employee/users/delete?id={$another_user['id']}")) {
            throw new Exception("Unexpected delete button found for disabled user.");
        }

    } finally {
        delete_user_by_id($user['id']);
        delete_user_by_id($another_user['id']);
    }
});
