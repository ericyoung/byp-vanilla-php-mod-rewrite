<?php

$base_url = 'http://localhost/byp/employee/companies/delete';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $url = $base_url . '?id=1';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/companies/delete?id=1'));
});

it('Blocks users without delete_companies capability', function () use ($base_url) {
    $company_id = create_test_company(uniqid('NoPerm'));
    $user       = create_test_user(null, 'client');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $company_id, $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_company_by_id($company_id);
        delete_user_by_username($user['username']);
    }
});

it('Loads the disable company confirmation for authorized users', function () use ($base_url) {
    $company_id = create_test_company(uniqid('Confirm'));
    $user       = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $company_id, $cookie);

        expect($html)->toContain('Disable Company');
        expect($html)->toContain('Are you sure you want to disable');
        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
    } finally {
        delete_company_by_id($company_id);
        delete_user_by_username($user['username']);
    }
});

it('Rejects invalid CSRF token', function () use ($base_url) {
    $company_id = create_test_company(uniqid('BadCSRF'));
    $user       = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');

        // Step 1: POST with invalid token
        $post_fields = http_build_query([
            'csrf_token' => 'invalidtoken',
        ]);

        $ch = curl_init($base_url . '?id=' . $company_id);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_FOLLOWLOCATION => false, // capture redirect
            CURLOPT_HEADER         => true,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        // Step 2: Extract redirect location
        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        $redirect = $matches[1][0] ?? '';
        if (!$redirect) {
            throw new Exception("No redirect found after invalid CSRF POST");
        }

        // Step 3: Follow redirect and check error
        $html = curl_get_with_cookie($redirect, $cookie);
        assert_has_form_errors($html);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_company_by_id($company_id);
        delete_user_by_username($user['username']);
    }
});



it('Disables a company successfully', function () use ($base_url) {
    $company_id = create_test_company(uniqid('Disable'));
    $user       = create_test_user(null, 'superadmin');
    $cookie     = login_and_get_session_cookie($user['username'], 'password');

    try {
        [$csrf_token, $_] = extract_csrf_from_form($base_url . '?id=' . $company_id, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
        ]);

        $ch = curl_init($base_url . '?id=' . $company_id);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER         => true,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        // Expect redirect to companies list
        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        $redirect = $matches[1][0] ?? '';
        if (!str_contains($redirect, '/employee/companies/list')) {
            show_me_the_page($response, 'disable_company_no_redirect');
            throw new Exception("Expected redirect to companies list, got '$redirect'");
        }

        // Verify in DB that company is disabled
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT enabled FROM companies WHERE id = :id");
        $stmt->execute(['id' => $company_id]);
        $enabled = (int)$stmt->fetchColumn();
        assert_equal(0, $enabled, 'Company should be disabled');
    } finally {
        delete_company_by_id($company_id);
        delete_user_by_username($user['username']);
    }
});
