<?php

$edit_base_url = 'http://localhost/byp/employee/companies/edit';

it('Redirects unauthenticated users to login', function () use ($edit_base_url) {
    $company_id = create_test_company(uniqid('RedirectTest'));

    $ch = curl_init("{$edit_base_url}?id=$company_id");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode("/byp/employee/companies/edit?id=$company_id"));

    delete_company_by_id($company_id);
});

it('Blocks users without edit_companies capability', function () use ($edit_base_url) {
    $company_id = create_test_company(uniqid('NoCap'));
    $user = create_test_user(null, 'guest');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie("{$edit_base_url}?id=$company_id", $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($company_id);
    }
});

it('Rejects invalid or missing ID', function () use ($edit_base_url) {
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');

        // No ID
        $ch = curl_init($edit_base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE => $cookie,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_HEADER => true,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        assert_redirect($matches[0], '/byp/employee/companies/list');

        // Invalid ID
        $ch = curl_init("{$edit_base_url}?id=abc");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE => $cookie,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_HEADER => true,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        assert_redirect($matches[0], '/byp/employee/companies/list');

    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Rejects missing required fields on update', function () use ($edit_base_url) {
    $suffix = uniqid('EditMissing');
    $company_id = create_test_company($suffix);
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        [$csrf_token, $_] = extract_csrf_from_form("{$edit_base_url}?id=$company_id", $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => '',
            'company_number' => '',
            'contact_phone' => '',
        ]);

        $ch = curl_init("{$edit_base_url}?id=$company_id");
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
        delete_company_by_id($company_id);
    }
});

it('Rejects duplicate company name or number', function () use ($edit_base_url) {
    $suffix1 = uniqid('DupA');
    $suffix2 = uniqid('DupB');
    $id1 = create_test_company($suffix1);
    $id2 = create_test_company($suffix2);
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        [$csrf_token, $_] = extract_csrf_from_form("{$edit_base_url}?id=$id2", $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => "EditTest $suffix1", // same as id1
            'company_number' => "ET$suffix1",       // same as id1
            'contact_phone' => '(555) 555-5555',
        ]);

        $ch = curl_init("{$edit_base_url}?id=$id2");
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
        delete_company_by_id($id1);
        delete_company_by_id($id2);
    }
});

it('Rejects invalid phone format', function () use ($edit_base_url) {
    $suffix = uniqid('BadPhone');
    $id = create_test_company($suffix);
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        [$csrf_token, $_] = extract_csrf_from_form("{$edit_base_url}?id=$id", $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => "EditTest $suffix",
            'company_number' => "ET$suffix",
            'contact_phone' => '1234567890',
        ]);

        $ch = curl_init("{$edit_base_url}?id=$id");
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
        delete_company_by_id($id);
    }
});

it('Updates company successfully with valid input', function () use ($edit_base_url) {
    $suffix = uniqid('UpdateOK');
    $id = create_test_company($suffix);
    $user = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        [$csrf_token, $_] = extract_csrf_from_form("{$edit_base_url}?id=$id", $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'company_name' => "EditTest $suffix Updated",
            'company_number' => "ET$suffix",
            'contact_phone' => '(123) 456-7890',
        ]);

        $ch = curl_init("{$edit_base_url}?id=$id");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $post_fields,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_COOKIEFILE => $cookie,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        $redirect = $matches[1][0] ?? '';
        if (!str_contains($redirect, "/employee/companies/show?id=$id")) {
            throw new Exception("Expected redirect to show page, got '$redirect'");
        }

    } finally {
        delete_user_by_username($user['username']);
        delete_company_by_id($id);
    }
});
