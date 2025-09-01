<?php

$base_url = 'http://localhost/byp/employee/tours/add';

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/tours/add'));
});

it('Denies access to users without create_tours capability', function () use ($base_url) {
    $user = create_test_user(null, 'client');
    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('You do not have permission');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Loads Add Tour form for authorized user', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('<form');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain('Add Tour');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Rejects invalid CSRF token', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $post_fields = http_build_query([
            'csrf_token' => 'invalidtoken',
            'tour_name'  => 'Bad Tour',
            'enabled'    => '1',
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post_fields);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Validates required Tour Name', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'tour_name'  => '',
            'enabled'    => '1',
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post_fields);
        expect($html)->toContain('Tour Name is required.');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Creates a Tour successfully (redirect then flash on show)', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $created_tour_id = null;
    $created_tour_name = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $uniq = strtolower(uniqid('tour_'));
        $created_tour_name = "Tour $uniq";

        $post_fields = http_build_query([
            'csrf_token' => $csrf_token,
            'tour_name'  => $created_tour_name,
            'enabled'    => '1',
        ]);

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);

        preg_match('/^Location:\s*(.*)$/mi', $response, $m);
        $location = $m[1] ?? '';
        expect($location)->toContain('/employee/tours/show?id=');

        if (preg_match('/id=(\d+)/', $location, $idm)) {
            $created_tour_id = (int)$idm[1];
        } else {
            $conn = db_connect();
            $stmt = $conn->prepare("SELECT id FROM tours WHERE tour_name = :n ORDER BY id DESC LIMIT 1");
            $stmt->execute(['n' => $created_tour_name]);
            $created_tour_id = (int)$stmt->fetchColumn();
        }

        $show_html = curl_get_with_cookie($location, $cookie);
        expect($show_html)->toContain('✅ Tour added successfully.');
        expect($show_html)->toContain($created_tour_name);
    } finally {
        if ($created_tour_id) {
            $conn = db_connect();
            $stmt = $conn->prepare("DELETE FROM tours WHERE id = :id");
            $stmt->execute(['id' => $created_tour_id]);
        } elseif ($created_tour_name) {
            $conn = db_connect();
            $stmt = $conn->prepare("DELETE FROM tours WHERE tour_name = :n");
            $stmt->execute(['n' => $created_tour_name]);
        }
        delete_user_by_username($admin['username']);
    }
});

it('Prevents duplicate Tour Name', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $created_tour_id = null;
    $created_tour_name = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Create first
        [$csrf1, $_] = extract_csrf_from_form($base_url, $cookie);
        $created_tour_name = strtolower(uniqid('dup_tour_'));
        $post1 = http_build_query([
            'csrf_token' => $csrf1,
            'tour_name'  => $created_tour_name,
            'enabled'    => '1',
        ]);
        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post1,
            CURLOPT_HEADER         => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $resp1 = curl_exec($ch);
        curl_close($ch);

        preg_match('/^Location:\s*(.*)$/mi', $resp1, $m1);
        $loc1 = $m1[1] ?? '';
        expect($loc1)->toContain('/employee/tours/show?id=');
        if (preg_match('/id=(\d+)/', $loc1, $idm)) {
            $created_tour_id = (int)$idm[1];
        } else {
            $conn = db_connect();
            $stmt = $conn->prepare("SELECT id FROM tours WHERE tour_name = :n ORDER BY id DESC LIMIT 1");
            $stmt->execute(['n' => $created_tour_name]);
            $created_tour_id = (int)$stmt->fetchColumn();
        }

        // Attempt duplicate
        [$csrf2, $_] = extract_csrf_from_form($base_url, $cookie);
        $post2 = http_build_query([
            'csrf_token' => $csrf2,
            'tour_name'  => $created_tour_name,
            'enabled'    => '1',
        ]);
        $html = curl_post_with_cookie($base_url, $cookie, $post2);
        expect($html)->toContain('Tour already exists.');
    } finally {
        if ($created_tour_id) {
            $conn = db_connect();
            $stmt = $conn->prepare("DELETE FROM tours WHERE id = :id");
            $stmt->execute(['id' => $created_tour_id]);
        } elseif ($created_tour_name) {
            $conn = db_connect();
            $stmt = $conn->prepare("DELETE FROM tours WHERE tour_name = :n");
            $stmt->execute(['n' => $created_tour_name]);
        }
        delete_user_by_username($admin['username']);
    }
});
