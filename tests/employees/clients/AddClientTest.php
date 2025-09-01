<?php

$base_url = 'http://localhost/byp/employee/clients/add';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $url = $base_url . '?user_id=1'; // any id
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/clients/add?user_id=1'));
});

it('Blocks users without create_clients capability', function () use ($base_url) {
    $guest = create_test_user(null, 'guest'); // no capability
    $target = create_test_user(null, 'client'); // target user must exist
    $company_id = create_test_company('NoCapsGuard');

    try {
        $cookie = login_and_get_session_cookie($guest['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?user_id={$target['id']}", $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($guest['username']);
        delete_user_by_username($target['username']);
        delete_company_by_id($company_id);
    }
});

it('Redirects when user_id is missing', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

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
        assert_redirect($matches[0], '/byp/employee/clients/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Redirects when target user does not exist', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init("{$base_url}?user_id=99999999");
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
        assert_redirect($matches[0], '/byp/employee/clients/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Redirects when target user is disabled', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');
    $company_id = create_test_company('DisabledUser');

    // disable target
    $conn = db_connect();
    $stmt = $conn->prepare("UPDATE users SET enabled = 0 WHERE id = :id");
    $stmt->execute(['id' => $target['id']]);

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init("{$base_url}?user_id={$target['id']}");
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
        assert_redirect($matches[0], '/byp/employee/clients/list');
    } finally {
        delete_user_by_username($admin['username']);
        delete_user_by_username($target['username']);
        delete_company_by_id($company_id);
    }
});

it('Redirects when target user does not have a client role', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'guest'); // not client/client_admin
    $company_id = create_test_company('BadRole');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init("{$base_url}?user_id={$target['id']}");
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
        assert_redirect($matches[0], '/byp/employee/clients/list');

    } finally {
        delete_user_by_username($admin['username']);
        delete_user_by_username($target['username']);
        delete_company_by_id($company_id);
    }
});

it('Loads the Assign Client form for authorized users', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');
    $company_id = create_test_company('FormLoad');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?user_id={$target['id']}", $cookie);

        expect($html)->toContain('Assign Client');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain('Select Company');
    } finally {
        delete_user_by_username($admin['username']);
        delete_user_by_username($target['username']);
        delete_company_by_id($company_id);
    }
});

it('Rejects invalid CSRF token', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');
    $company_id = create_test_company('BadCSRF');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $post_fields = http_build_query([
            'csrf_token' => 'bogus-token',
            'company_id' => $company_id,
            'notes'      => 'Test',
            'enabled'    => '1',
        ]);

        $ch = curl_init("{$base_url}?user_id={$target['id']}");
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
        delete_user_by_username($admin['username']);
        delete_user_by_username($target['username']);
        delete_company_by_id($company_id);
    }
});

it('Rejects invalid company selection', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $target = create_test_user(null, 'client');
    $company_id = create_test_company('BadCompany');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf, $_] = extract_csrf_from_form("{$base_url}?user_id={$target['id']}", $cookie);

        // 0 will not be in the company options list
        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'company_id' => 0,
            'notes'      => 'Bad company',
            'enabled'    => '1',
        ]);

        $ch = curl_init("{$base_url}?user_id={$target['id']}");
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
        expect($html)->toContain('Invalid company selected.');
    } finally {
        delete_user_by_username($admin['username']);
        delete_user_by_username($target['username']);
        delete_company_by_id($company_id);
    }
});

it('Submits a valid client successfully', function () use ($base_url) {
    $admin      = create_test_user(null, 'superadmin');
    $target     = create_test_user(null, 'client');
    $company_id = create_test_company('GoodSubmit');

    $created_client_id = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf, $_] = extract_csrf_from_form("{$base_url}?user_id={$target['id']}", $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'user_id'    => $target['id'],     // REQUIRED by the page
            'company_id' => $company_id,
            'notes'      => 'A good client',
            'enabled'    => '1',
        ]);

        // POST without following redirects, capture headers
        $ch = curl_init("{$base_url}?user_id={$target['id']}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER         => true, // capture Location
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        // Extract redirect location
        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        $redirect = $matches[1][0] ?? '';

        if (!str_contains($redirect, '/employee/clients/show?id=')) {
            throw new Exception("Expected redirect to show page, got '$redirect'");
        }

        // (Optional) Follow to show page and check success flash
        $html = curl_get_with_cookie($redirect, $cookie);
        assert_success_alert($html);

        // Parse ID from redirect for cleanup
        $parsed = parse_url($redirect);
        parse_str($parsed['query'] ?? '', $q);
        $created_client_id = isset($q['id']) ? (int)$q['id'] : null;

        if (!$created_client_id) {
            throw new Exception("No client ID returned in redirect");
        }

    } finally {
        if ($created_client_id) {
            $conn = db_connect();
            $stmt = $conn->prepare("DELETE FROM clients WHERE id = :id");
            $stmt->execute(['id' => $created_client_id]);
        }
        delete_company_by_id($company_id);
        delete_user_by_username($target['username']);
        delete_user_by_username($admin['username']);
    }
});





it('Prevents duplicate client assignment for same user', function () {
    $base_url   = 'http://localhost/byp/employee/clients/add';
    $admin      = create_test_user(null, 'superadmin', true);
    $client     = create_test_user(null, 'client', true);
    $company_id = create_test_company('DupCheck');

    $created_client_id = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // First assignment (valid)
        [$csrf1, $_] = extract_csrf_from_form("{$base_url}?user_id={$client['id']}", $cookie);
        $post1 = http_build_query([
            'csrf_token' => $csrf1,
            'user_id'    => $client['id'],   // REQUIRED
            'company_id' => $company_id,
            'notes'      => 'first',
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url . "?user_id={$client['id']}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post1,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER         => true,
        ]);
        $resp1 = curl_exec($ch);
        curl_close($ch);

        // Expect redirect to show page; grab id for cleanup
        preg_match_all('/^Location:\s*(.*)$/mi', $resp1, $m1);
        $redir1 = $m1[1][0] ?? '';
        if (!str_contains($redir1, '/employee/clients/show?id=')) {
            throw new Exception("After first create, expected redirect to show page, got '$redir1'");
        }
        $parts1 = parse_url($redir1);
        parse_str($parts1['query'] ?? '', $q1);
        $created_client_id = isset($q1['id']) ? (int)$q1['id'] : null;
        if (!$created_client_id) {
            throw new Exception("Could not parse created client id");
        }

        // Second assignment (duplicate) — should render form with danger alert (no redirect to show)
        [$csrf2, $_] = extract_csrf_from_form("{$base_url}?user_id={$client['id']}", $cookie);
        $post2 = http_build_query([
            'csrf_token' => $csrf2,
            'user_id'    => $client['id'],   // REQUIRED
            'company_id' => $company_id,
            'notes'      => 'second',
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url . "?user_id={$client['id']}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post2,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER         => false, // read HTML body (errors are rendered on same page)
        ]);
        $dup_html = curl_exec($ch);
        curl_close($ch);

        // Assert error UI and message from the try/catch (SQLSTATE 23000)
        assert_has_form_errors($dup_html);
        expect($dup_html)->toContain('This user is already assigned as a client.');

    } finally {
        if ($created_client_id) {
            $conn = db_connect();
            $stmt = $conn->prepare("DELETE FROM clients WHERE id = :id");
            $stmt->execute(['id' => $created_client_id]);
        }
        delete_company_by_id($company_id);
        delete_user_by_username($client['username']);
        delete_user_by_username($admin['username']);
    }
});
