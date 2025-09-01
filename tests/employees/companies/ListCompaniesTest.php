<?php

$base_url = 'http://localhost/byp/employee/companies/list';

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

it('Blocks users without view_companies capability', function () use ($base_url) {
    $user = create_test_user(null, 'guest', true); // unprivileged but verified

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Loads companies list for user with view_companies capability', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true); // verified admin with access

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('Companies List');
        expect($html)->toContain('Search companies...');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Supports pagination with known companies', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);
    $ids = [];

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');

        // Insert 11 companies (limit is 10)
        foreach (range(1, 11) as $i) {
            $ids[] = create_test_company("Pagination{$i}");
        }

        $html = curl_get_with_cookie("{$base_url}?page=1", $cookie);
        show_me_the_page_without_popup($html, 'pagination_page_1');

        expect($html)->toContain('Companies List');
        expect($html)->toContain('class="pagination"');
    } finally {
        foreach ($ids as $id) {
            delete_company_by_id($id);
        }
        delete_user_by_username($user['username']);
    }
});

it('Search returns correct result', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);
    $suffix = uniqid('SearchTest');
    $id = null;

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $id = create_test_company($suffix);

        $search_url = "{$base_url}?search=" . urlencode("EditTest {$suffix}");
        $html = curl_get_with_cookie($search_url, $cookie);

        expect($html)->toContain("EditTest {$suffix}");
    } finally {
        if ($id) delete_company_by_id($id);
        delete_user_by_username($user['username']);
    }
});

it('Search returns no result for junk term', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $search_url = "{$base_url}?search=doesnotexistxyz" . rand(10000, 99999);
        $html = curl_get_with_cookie($search_url, $cookie);

        expect($html)->toContain('No companies found');
    } finally {
        delete_user_by_username($user['username']);
    }
});
