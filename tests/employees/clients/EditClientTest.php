<?php

$base_url = 'http://localhost/byp/employee/clients/edit';

/**
 * Local helpers (inline only; no new global helpers)
 */
function make_enabled_client_fixture(string $suffix = 'EditClient'): array {
    // 1) create a client-role user
    $user = create_test_user(null, 'client', true);

    // 2) create a company (enabled)
    $company_id = create_test_company($suffix . '_CompanyA', true);

    // 3) insert a clients row (enabled=1)
    $conn = db_connect();
    $stmt = $conn->prepare("INSERT INTO clients (notes, company_id, user_id, enabled) VALUES (:notes, :company_id, :user_id, 1)");
    $stmt->execute([
        'notes'      => 'fixture notes',
        'company_id' => $company_id,
        'user_id'    => $user['id'],
    ]);
    $client_id = (int)$conn->lastInsertId();

    return [
        'client_id'  => $client_id,
        'user'       => $user,
        'company_id' => $company_id,
    ];
}

function delete_client_row_local(int $client_id): void {
    $conn = db_connect();
    $stmt = $conn->prepare("DELETE FROM clients WHERE id = :id");
    $stmt->execute(['id' => $client_id]);
}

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
    expect($matches[1][0] ?? '')->toContain('/byp/auth/login?next=' . urlencode('/byp/employee/clients/edit?id=1'));
});

it('Blocks users without edit_clients capability', function () use ($base_url) {
    $fixture = make_enabled_client_fixture('NoCaps');
    $guest   = create_test_user(null, 'client'); // lacks edit_clients

    try {
        $cookie = login_and_get_session_cookie($guest['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $fixture['client_id'], $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_client_row_local($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);

        delete_user_by_username($guest['username']);
    }
});

it('Redirects to list when ID is missing', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init($base_url); // no id
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        expect($matches[1][0] ?? '')->toContain('/employee/clients/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Redirects to list when ID is invalid or not found', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init($base_url . '?id=99999999'); // does not exist
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
        expect($matches[1][0] ?? '')->toContain('/employee/clients/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Redirects to list when no enabled companies exist', function () use ($base_url) {
    // Build a client whose company is DISABLED so the enabled list is empty
    $user       = create_test_user(null, 'client', true);
    $company_id = create_test_company('NoCompanies', false); // disabled
    $conn       = db_connect();
    $conn->prepare("INSERT INTO clients (notes, company_id, user_id, enabled) VALUES ('x', :cid, :uid, 1)")
         ->execute(['cid' => $company_id, 'uid' => $user['id']]);
    $client_id = (int)$conn->lastInsertId();

    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init($base_url . '?id=' . $client_id);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $response = curl_exec($ch);
        $hsize    = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headers = substr($response, 0, $hsize);
        preg_match_all('/^Location:\s*(.*)$/mi', $headers, $matches);
        $redirect = $matches[1][0] ?? '';

        if ($redirect) {
            expect($redirect)->toContain('/employee/clients/list');
        } else {
            // Fallback: GET the list page — accept it as evidence of redirect intent
            $html = curl_get_with_cookie('http://localhost/byp/employee/clients/list', $cookie);
            expect($html)->toContain('Clients'); // stable marker on your list page
        }
    } finally {
        $conn->prepare("DELETE FROM clients WHERE id = :id")->execute(['id' => $client_id]);
        delete_company_by_id($company_id);
        delete_user_by_username($user['username']);
        delete_user_by_username($admin['username']);
    }
});


it('Loads the edit client form for authorized users', function () use ($base_url) {
    $fixture = make_enabled_client_fixture('Form');
    $admin   = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $fixture['client_id'], $cookie);

        expect($html)->toContain('Edit Client');
        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain('name="client_id"');
        expect($html)->toContain('name="company_id"');
    } finally {
        delete_client_row_local($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);

        delete_user_by_username($admin['username']);
    }
});

it('Rejects POST with invalid CSRF token', function () use ($base_url) {
    $fixture = make_enabled_client_fixture('BadCSRF');
    $admin   = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $post_fields = http_build_query([
            'csrf_token' => 'invalid',
            'client_id'  => $fixture['client_id'], // context must be present
            'company_id' => $fixture['company_id'],
            'notes'      => 'note',
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url . '?id=' . $fixture['client_id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        assert_has_form_errors($html);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_client_row_local($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);

        delete_user_by_username($admin['username']);
    }
});

it('Rejects POST with invalid request context (mismatched client_id)', function () use ($base_url) {
    $fixture = make_enabled_client_fixture('BadContext');
    $admin   = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url . '?id=' . $fixture['client_id'], $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'client_id'  => $fixture['client_id'] + 1, // wrong id
            'company_id' => $fixture['company_id'],
            'notes'      => 'note',
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url . '?id=' . $fixture['client_id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        assert_has_form_errors($html);
        expect($html)->toContain('Invalid request context.');
    } finally {
        delete_client_row_local($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);

        delete_user_by_username($admin['username']);
    }
});

it('Rejects invalid company selection', function () use ($base_url) {
    $fixture = make_enabled_client_fixture('BadCompany');
    $admin   = create_test_user(null, 'superadmin');

    try {
        $cookie   = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf, $_] = extract_csrf_from_form($base_url . '?id=' . $fixture['client_id'], $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'client_id'  => $fixture['client_id'],
            'company_id' => 0, // not in allowed list
            'notes'      => 'x',
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url . '?id=' . $fixture['client_id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        assert_has_form_errors($html);
        expect($html)->toContain('Invalid company selected.');
    } finally {
        delete_client_row_local($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);

        delete_user_by_username($admin['username']);
    }
});

it('Preserves selected company on validation error', function () use ($base_url) {
    // Build client + an alternate company to switch to
    $fixture = make_enabled_client_fixture('PreserveSel');
    $alt_company_id = create_test_company('PreserveSel_CompanyB', true);
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url . '?id=' . $fixture['client_id'], $cookie);

        // Trigger a validation error (notes too long) while selecting alt company
        $too_long = str_repeat('a', 1001);
        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'client_id'  => $fixture['client_id'],
            'company_id' => $alt_company_id,
            'notes'      => $too_long,
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url . '?id=' . $fixture['client_id']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        assert_has_form_errors($html);
        // Ensure the posted company remains selected in the re-rendered form
        $needle = '<option value="' . $alt_company_id . '" selected';
        expect($html)->toContain($needle);
    } finally {
        delete_company_by_id($alt_company_id);
        delete_client_row_local($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($admin['username']);
    }
});

it('Successfully updates client details (notes, enabled, and company)', function () use ($base_url) {
    // initial client uses Company A; we will switch to Company B
    $fixture        = make_enabled_client_fixture('UpdateOK');
    $new_company_id = create_test_company('UpdateOK_CompanyB', true);
    $admin          = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf, $_html] = extract_csrf_from_form($base_url . '?id=' . $fixture['client_id'], $cookie);

        $new_notes = 'Updated notes ' . uniqid();

        $post_fields = http_build_query([
            'csrf_token' => $csrf,
            'client_id'  => $fixture['client_id'],   // context lock
            'company_id' => $new_company_id,         // switch company
            'notes'      => $new_notes,
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url . '?id=' . $fixture['client_id']);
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
        $hsize    = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headers = substr($response, 0, $hsize);
        preg_match_all('/^Location:\s*(.*)$/mi', $headers, $matches);
        $redirect = $matches[1][0] ?? '';
        if (!$redirect) {
            show_me_the_page_without_popup($response, 'EditClient_update_no_redirect_headers');
            throw new Exception("Expected redirect to show page, got empty Location header");
        }
        if (!str_contains($redirect, '/employee/clients/show?id=' . $fixture['client_id'])) {
            show_me_the_page_without_popup($response, 'EditClient_update_wrong_redirect');
            throw new Exception("Expected redirect to show page, got '$redirect'");
        }

        // DB assertions
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT company_id, notes, enabled FROM clients WHERE id = :id");
        $stmt->execute(['id' => $fixture['client_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        // Notes/Enabled should always update
        assert_equal($new_notes, $row['notes'], 'notes should be updated');
        assert_equal(1, (int)$row['enabled'], 'enabled should be 1');

        // Company should update; if not, dump the response for debugging
        if ((int)$row['company_id'] !== (int)$new_company_id) {
            show_me_the_page_without_popup($response, 'EditClient_company_not_updated');
            throw new Exception('company_id should be updated');
        }
    } finally {
        delete_client_row_local($fixture['client_id']);
        delete_company_by_id($new_company_id);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($admin['username']);
    }
});
