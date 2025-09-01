<?php

$base_url = 'http://localhost/byp/employee/users/list';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $base_url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Login');
    expect($html)->toContain('Forgot Password?');
});

it('Blocks users without view_users capability', function () use ($base_url) {
    $user = create_test_user(null, 'guest', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Loads users list for user with view_users capability', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('Users List');
        expect($html)->toContain('Search users...');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Search returns correct result for known user', function () use ($base_url) {
    $suffix = uniqid('UserSearch');
    $user = create_test_user($suffix, 'superadmin', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $search_url = "{$base_url}?search=" . urlencode($suffix);
        $html = curl_get_with_cookie($search_url, $cookie);

        expect($html)->toContain($user['username']);
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Search returns no result for junk term', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $search_url = "{$base_url}?search=notlikely_" . rand(10000, 99999);
        $html = curl_get_with_cookie($search_url, $cookie);

        expect($html)->toContain('No users found');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Supports pagination with >10 users', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);
    $usernames = [];

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');

        foreach (range(1, 11) as $i) {
            $usernames[] = create_test_user("PageTestUser{$i}", 'guest', true)['username'];
        }

        $html = curl_get_with_cookie("{$base_url}?page=1", $cookie);
        show_me_the_page_without_popup($html, 'users_pagination');

        expect($html)->toContain('Users List');
        expect($html)->toContain('class="pagination"');
    } finally {
        foreach ($usernames as $u) delete_user_by_username($u);
        delete_user_by_username($user['username']);
    }
});
