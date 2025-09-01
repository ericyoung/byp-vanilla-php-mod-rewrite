<?php

$base_url = 'http://localhost/byp/employee/artists/list';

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

it('Blocks users without view_artists capability', function () use ($base_url) {
    $user = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
    }
});

it('Loads artists list for authorized user', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin', true);
    $row = null; $row_name = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $row = create_test_artist_row('List_' . uniqid(), 1);
        $row_name = $row['artist_name'];

        $html = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('Artists List');
        expect($html)->toContain('Search artists...');
        expect($html)->toContain(htmlspecialchars($row['artist_name']));
    } finally {
        if ($row && $row['id']) delete_artist_by_id($row['id']); elseif ($row_name) delete_artist_by_name($row_name);
        delete_user_by_username($admin['username']);
    }
});

it('Search returns correct result', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin', true);
    $row = null; $marker = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $marker = 'Search_' . uniqid();
        $row = create_test_artist_row($marker, 1);

        $html = curl_get_with_cookie($base_url . '?search=' . urlencode($marker), $cookie);
        expect($html)->toContain(htmlspecialchars($marker));
    } finally {
        if ($row && $row['id']) delete_artist_by_id($row['id']); elseif ($marker) delete_artist_by_name($marker);
        delete_user_by_username($admin['username']);
    }
});

it('Search returns no result for junk term', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin', true);
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html = curl_get_with_cookie($base_url . '?search=doesnotexist_' . uniqid(), $cookie);
        expect($html)->toContain('No Artists found.');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Sorts by artist_name DESC (verifies display order)', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin', true);
    $a = $z = null; $nameA = $nameZ = null;
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $marker = 'Sort_' . uniqid();
        $a = create_test_artist_row($marker . '_A_' . uniqid(), 1);
        $nameA = $a['artist_name'];
        usleep(20000);
        $z = create_test_artist_row($marker . '_Z_' . uniqid(), 1);
        $nameZ = $z['artist_name'];

        $url = $base_url . '?search=' . urlencode($marker) . '&sort=artist_name&direction=DESC';
        $html = curl_get_with_cookie($url, $cookie);

        $hA = htmlspecialchars($nameA);
        $hZ = htmlspecialchars($nameZ);
        if (strpos($html, $hA) === false || strpos($html, $hZ) === false) {
            show_me_the_page($html, 'artists_sort_desc_missing_rows');
            throw new Exception('Expected both seeded rows to appear.');
        }
        $posZ = strpos($html, $hZ);
        $posA = strpos($html, $hA);
        if (!($posZ < $posA)) {
            show_me_the_page($html, 'artists_sort_desc_wrong_order');
            throw new Exception("Expected '{$nameZ}' before '{$nameA}' for DESC.");
        }
    } finally {
        if ($a && $a['id']) delete_artist_by_id($a['id']); elseif ($nameA) delete_artist_by_name($nameA);
        if ($z && $z['id']) delete_artist_by_id($z['id']); elseif ($nameZ) delete_artist_by_name($nameZ);
        delete_user_by_username($admin['username']);
    }
});

it('Paginates when more than 10 rows exist', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin', true);
    $rows = []; $names = [];
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $prefix = 'Page_' . uniqid();
        for ($i = 0; $i < 15; $i++) {
            $r = create_test_artist_row($prefix . '_' . $i, 1);
            $rows[] = $r;
            $names[] = $r['artist_name'];
            usleep(10000);
        }
        $html = curl_get_with_cookie($base_url . '?search=' . urlencode($prefix), $cookie);
        if (strpos($html, 'page=2') === false) {
            show_me_the_page($html, 'artists_pagination_missing_page2');
            throw new Exception('Expected pagination link for page=2.');
        }
    } finally {
        foreach ($rows as $idx => $r) {
            if (!empty($r['id'])) delete_artist_by_id($r['id']);
            elseif (!empty($names[$idx])) delete_artist_by_name($names[$idx]);
        }
        delete_user_by_username($admin['username']);
    }
});

it('Shows/ hides Add New Artist button based on create_artists capability', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin', true);
    $client = create_test_user(null, 'client', true);
    try {
        $admin_cookie  = login_and_get_session_cookie($admin['username'], 'password');
        $client_cookie = login_and_get_session_cookie($client['username'], 'password');

        $html_admin = curl_get_with_cookie($base_url, $admin_cookie);
        expect($html_admin)->toContain('Add New Artist');

        $html_client = curl_get_with_cookie($base_url, $client_cookie);
        if (strpos($html_client, 'Add New Artist') !== false) {
            show_me_the_page($html_client, 'artists_list_add_button_visible_to_client');
            throw new Exception('Add New Artist should be hidden from users without create_artists');
        }
    } finally {
        delete_user_by_username($admin['username']);
        delete_user_by_username($client['username']);
    }
});
