<?php

$base_url = 'http://localhost/byp/employee/clients/list';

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

it('Blocks users without view_clients capability', function () use ($base_url) {
    $user = create_test_user(null, 'guest', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Loads clients list for user with view_clients capability', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('Clients List');
        expect($html)->toContain('Search clients...');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Supports pagination with known clients', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);
    $ids = [];

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');

        // Insert 11 test clients (limit is 10)
        foreach (range(1, 11) as $i) {
            $client_user = create_test_user(null, 'client', true);
            $ids[] = $client_user['id'];
        }

        $html = curl_get_with_cookie("{$base_url}?page=1", $cookie);

        expect($html)->toContain('Clients List');
        expect($html)->toContain('class="pagination"');
    } finally {
        foreach ($ids as $id) {
            delete_user_by_id($id);
        }
        delete_user_by_username($user['username']);
    }
});



it('Search returns correct result', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);
    $client_username = null;
    $company_id = null;
    $client_id = null;

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $conn = db_connect();

        $company_id = create_test_company('SearchClient');
        $client = create_test_user(null, 'client', true);
        $client_username = $client['username'];

        $stmt = $conn->prepare("INSERT INTO clients (user_id, company_id, enabled) VALUES (?, ?, 1)");
        $stmt->execute([$client['id'], $company_id]);
        $client_id = (int)$conn->lastInsertId();

        $search_url = "{$base_url}?search=" . urlencode($client['full_name'] ?? 'Test User');
        $html = curl_get_with_cookie($search_url, $cookie);

        expect($html)->toContain($client['full_name']);
    } finally {
        if ($client_id) {
            $conn = db_connect();
            $conn->prepare("DELETE FROM clients WHERE id = :id")->execute(['id' => $client_id]);
        }
        if ($client_username) delete_user_by_username($client_username);
        if ($company_id) delete_company_by_id($company_id);
        delete_user_by_username($user['username']);
    }
});


it('Search returns no result for junk term', function () use ($base_url) {
    $user = create_test_user(null, 'superadmin', true);

    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $search_url = "{$base_url}?search=doesnotexistxyz" . rand(10000, 99999);
        $html = curl_get_with_cookie($search_url, $cookie);

        expect($html)->toContain('None');
    } finally {
        delete_user_by_username($user['username']);
    }
});
