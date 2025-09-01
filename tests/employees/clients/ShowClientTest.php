<?php

$base_url = 'http://localhost/byp/employee/clients/show';

/**
 * Local helpers for this file only
 */
function make_client_fixture(string $suffix = 'ShowClient'): array {
    // 1) create a client-role user
    $user = create_test_user(null, 'client', true);

    // 2) create a company (enabled)
    $company_id = create_test_company($suffix . '_Company', true);

    // 3) insert a clients row (enabled=1)
    $conn = db_connect();
    $stmt = $conn->prepare("INSERT INTO clients (notes, company_id, user_id, enabled) VALUES ('fixture', :company_id, :user_id, 1)");
    $stmt->execute([
        'company_id' => (int)$company_id,
        'user_id'    => (int)$user['id'],
    ]);
    $client_id = (int)$conn->lastInsertId();

    return [
        'client_id'  => $client_id,
        'user'       => $user,
        'company_id' => $company_id,
    ];
}

// function delete_client_by_id_local(int $client_id): void {
//     $conn = db_connect();
//     $stmt = $conn->prepare("DELETE FROM clients WHERE id = :id");
//     $stmt->execute(['id' => $client_id]);
// }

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
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/clients/show?id=1'));
});

it('Denies access to users without view_clients capability', function () use ($base_url) {
    $fixture = make_client_fixture('NoViewCaps');
    $actor   = create_test_user(null, 'client'); // no view_clients

    try {
        $cookie = login_and_get_session_cookie($actor['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?id={$fixture['client_id']}", $cookie);

        expect($html)->toContain('Access Denied');
    } finally {
        delete_client_by_id($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($actor['username']);
    }
});

it('Redirects with error if client ID is missing', function () use ($base_url) {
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
        assert_redirect($matches[0], '/byp/employee/clients/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Redirects with error if client not found', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $url = "{$base_url}?id=99999999"; // unlikely to exist

        $ch = curl_init($url);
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
        assert_redirect($matches[0], '/byp/employee/clients/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Displays client details for authorized user', function () use ($base_url) {
    $fixture = make_client_fixture('ShowOK');
    $admin   = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?id={$fixture['client_id']}", $cookie);

        // Page heading and key fields the page actually renders
        expect($html)->toContain('View Client');
        expect($html)->toContain($fixture['user']['full_name']);

        // Company name visible
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT company_name FROM companies WHERE id = :id");
        $stmt->execute(['id' => $fixture['company_id']]);
        $company_name = $stmt->fetchColumn();
        expect($html)->toContain($company_name);

        // Status text should be present (Enabled by default in fixture)
        expect($html)->toContain('Enabled');
    } finally {
        delete_client_by_id($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($admin['username']);
    }
});



it('Shows edit button if user has edit_clients', function () use ($base_url) {
    $fixture = make_client_fixture('ShowEditBtn');
    $admin   = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?id={$fixture['client_id']}", $cookie);

        expect($html)->toContain("/employee/clients/edit?id={$fixture['client_id']}");
    } finally {
        delete_client_by_id($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($admin['username']);
    }
});

it('Does not show edit button without edit_clients', function () use ($base_url) {
    $fixture = make_client_fixture('NoEditBtn');
    $actor   = create_test_user(null, 'client'); // no edit_clients

    try {
        $cookie = login_and_get_session_cookie($actor['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?id={$fixture['client_id']}", $cookie);

        if (str_contains($html, "/employee/clients/edit?id={$fixture['client_id']}")) {
            throw new Exception("Unexpected edit button found.");
        }
    } finally {
        delete_client_by_id($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($actor['username']);
    }
});

it('Shows disable button if user has delete_clients and client is enabled', function () use ($base_url) {
    $fixture = make_client_fixture('ShowDisableBtn');
    $admin   = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?id={$fixture['client_id']}", $cookie);

        expect($html)->toContain("/employee/clients/delete?id={$fixture['client_id']}");
    } finally {
        delete_client_by_id($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($admin['username']);
    }
});

it('Does not show disable button when client is disabled', function () use ($base_url) {
    $fixture = make_client_fixture('HideDisableBtn');
    $admin   = create_test_user(null, 'superadmin');

    // disable the client row
    $conn = db_connect();
    $conn->prepare("UPDATE clients SET enabled = 0 WHERE id = :id")
         ->execute(['id' => $fixture['client_id']]);

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie("{$base_url}?id={$fixture['client_id']}", $cookie);

        if (str_contains($html, "/employee/clients/delete?id={$fixture['client_id']}")) {
            throw new Exception("Unexpected disable button for a disabled client.");
        }
    } finally {
        delete_client_by_id($fixture['client_id']);
        delete_company_by_id($fixture['company_id']);
        delete_user_by_username($fixture['user']['username']);
        delete_user_by_username($admin['username']);
    }
});

it('Still renders or redirects gracefully when related user/company is removed', function () use ($base_url) {
    $fixture = make_client_fixture('LeftJoinOK');
    $admin   = create_test_user(null, 'superadmin');

    // Try to simulate drift: removing related rows may cascade-delete the client in some schemas
    delete_user_by_username($fixture['user']['username']);
    delete_company_by_id($fixture['company_id']);

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Fetch with headers to detect redirect
        $ch = curl_init("{$base_url}?id={$fixture['client_id']}");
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
            // If FK cascade removed the client, the app should redirect to list
            expect($redirect)->toContain('/employee/clients/list');
        } else {
            // Otherwise, with LEFT JOINs, the page should still render
            $html = substr($response, $hsize);
            expect($html)->toContain('View Client');
        }
    } finally {
        // Safe cleanup (client may already be gone due to cascade)
        delete_client_by_id($fixture['client_id']);
        delete_user_by_username($admin['username']);
    }
});
