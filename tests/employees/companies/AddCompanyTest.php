<?php

$base_url = 'http://localhost/byp/employee/companies/add';

it('Redirects unauthenticated users to login page', function () {
    $url = 'http://localhost/byp/employee/companies/add';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location: (.*)$/mi', $response, $matches);

    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/companies/add'));
});

it('Blocks users without create_companies capability', function () use ($base_url) {
    $user = create_test_user(null, 'guest');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Loads the add company form for authorized users', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('Add Company');
        expect($html)->toContain('<form');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Submits a valid company successfully', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $suffix = uniqid('TestCo');
    $cookie = login_and_get_session_cookie($user['username'], 'password');

    try {
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => "Test Company $suffix",
            'company_number' => "TC$suffix",
            'contact_phone' => '(555) 555-5555',
            'enabled' => '1',
        ]);

        $ch = curl_init($base_url);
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

        // Extract redirect location
        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        $redirect = $matches[1][0] ?? '';

        if (!str_contains($redirect, '/employee/companies/show?id=')) {
            throw new Exception("Expected redirect to show page, got '$redirect'");
        }

        // Parse the query string to extract the ID
        $parsed_url = parse_url($redirect);
        parse_str($parsed_url['query'] ?? '', $query);
        $id = isset($query['id']) ? (int)$query['id'] : null;

        if (!$id) {
            throw new Exception("No ID returned in redirect");
        }

        // Clean up the created company
        delete_company_by_id($id);

    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Shows error for missing required fields', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => '',
            'company_number' => '',
            'contact_phone' => '',
        ]);

        $ch = curl_init($base_url);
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
        delete_user_by_username($user['username']);
    }
});

it('Rejects duplicate company name and number', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $suffix = uniqid('DupCheck');
    $cookie = login_and_get_session_cookie($user['username'], 'password');

    try {
        // First insert
        $id = create_test_company($suffix);

        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => "EditTest $suffix",
            'company_number' => "ET$suffix",
            'contact_phone' => '(555) 555-5555',
        ]);

        $ch = curl_init($base_url);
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
        delete_company_by_id($id ?? null);
        delete_user_by_username($user['username']);
    }
});

it('Rejects invalid phone number', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $suffix = uniqid('BadPhone');
    $cookie = login_and_get_session_cookie($user['username'], 'password');

    try {
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => "Invalid Phone Co $suffix",
            'company_number' => "IPC$suffix",
            'contact_phone' => '1234567890', // wrong format
        ]);

        $ch = curl_init($base_url);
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
        delete_user_by_username($user['username']);
    }
});
