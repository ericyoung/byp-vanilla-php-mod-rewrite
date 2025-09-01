<?php

$base_url = 'http://localhost/byp/employee/companies/show';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $url = $base_url . '?id=1'; // ID doesn't matter
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/companies/show?id=1'));
});

it('Denies access to users without view_companies capability', function () use ($base_url) {
    $user = create_test_user(null, 'guest');
    $company_id = create_test_company('NoCaps');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$company_id}", $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($company_id);
    }
});

it('Redirects with error if company ID is missing', function () use ($base_url) {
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
        assert_redirect($matches[0], '/byp/employee/companies/list');

    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Redirects with error if company not found', function () use ($base_url) {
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
        assert_redirect($matches[0], '/byp/employee/companies/list');

    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Displays company details for authorized user', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $suffix = uniqid('ShowTest');
    $company_id = create_test_company($suffix);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$company_id}", $cookie);

        expect($html)->toContain("EditTest {$suffix}");
        expect($html)->toContain("ET{$suffix}");
        expect($html)->toContain('View Company');

    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($company_id);
    }
});

it('Shows edit button if user has edit_companies', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $company_id = create_test_company('EditBtn');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$company_id}", $cookie);

        expect($html)->toContain("/employee/companies/edit?id={$company_id}");

    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($company_id);
    }
});

it('Does not show edit button without edit_companies', function () use ($base_url) {
    $user = create_test_user(null, 'accounting'); // a role without edit_companies
    $company_id = create_test_company('NoEditBtn');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$company_id}", $cookie);

        if (str_contains($html, "/employee/companies/edit?id={$company_id}")) {
            throw new Exception("Unexpected edit button found.");
        }

    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($company_id);
    }
});

it('Shows delete button if user has delete_companies and company is enabled', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $company_id = create_test_company('DelBtn');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$company_id}", $cookie);

        expect($html)->toContain("/employee/companies/delete?id={$company_id}");

    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($company_id);
    }
});

it('Does not show delete button if company is disabled', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin');
    $company_id = create_test_company('NoDeleteBtn');

    // Disable the company
    $conn = db_connect();
    $stmt = $conn->prepare("UPDATE companies SET enabled = 0 WHERE id = :id");
    $stmt->execute(['id' => $company_id]);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$base_url}?id={$company_id}", $cookie);

        if (str_contains($html, "/employee/companies/delete?id={$company_id}")) {
            throw new Exception("Unexpected delete button found for disabled company.");
        }

    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($company_id);
    }
});
