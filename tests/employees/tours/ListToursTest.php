<?php

$base_url = 'http://localhost/byp/employee/tours/list';

/**
 * Helper: create a test tour row (only columns used by list.php).
 * Returns ['id' => int, 'tour_name' => string].
 */
function create_test_tour_row($name = null, $enabled = 1) {
    $name = $name ?: ('Tour ' . strtolower(uniqid()));
    $conn = db_connect();
    $stmt = $conn->prepare("INSERT INTO tours (tour_name, enabled) VALUES (:tour_name, :enabled)");
    $stmt->execute([
        'tour_name' => $name,
        'enabled'   => (int)$enabled,
    ]);
    $id = (int)$conn->lastInsertId();
    if (!$id) throw new Exception("Failed to insert test tour");
    return ['id' => $id, 'tour_name' => $name, 'enabled' => (int)$enabled];
}

/**
 * Helper: delete a test tour by id.
 */
function delete_test_tour_row($id) {
    if (!$id) return;
    $conn = db_connect();
    $stmt = $conn->prepare("DELETE FROM tours WHERE id = :id");
    $stmt->execute(['id' => (int)$id]);
}

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match('/^Location:\s*(.*)$/mi', $response, $m);
    expect($m[1] ?? '')->toContain('/byp/auth/login?next=' . urlencode('/byp/employee/tours/list'));
});

it('Loads tours list for authorized user', function () use ($base_url) {
    $admin   = create_test_user(null, 'superadmin');
    $tour    = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $uniq = 'List_' . uniqid();
        $tour = create_test_tour_row($uniq, 1);

        $html = curl_get_with_cookie($base_url, $cookie);
        expect($html)->toContain('Tours List');
        expect($html)->toContain(htmlspecialchars($uniq));
        expect($html)->toContain('badge');
    } finally {
        if ($tour) delete_test_tour_row($tour['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Searches tours by keyword (matches tour_name)', function () use ($base_url) {
    $admin   = create_test_user(null, 'superadmin');
    $tour    = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $marker = 'Search_' . uniqid();
        $tour   = create_test_tour_row($marker, 1);

        $html = curl_get_with_cookie($base_url . '?search=' . urlencode($marker), $cookie);
        expect($html)->toContain(htmlspecialchars($marker));
    } finally {
        if ($tour) delete_test_tour_row($tour['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Sorts by tour_name DESC (verifies display order)', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $tA = $tZ = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Shared marker so both appear together
        $marker = 'SortMarker_' . uniqid();
        $tA = create_test_tour_row($marker . '_A_' . uniqid(), 1);
        usleep(20000);
        $tZ = create_test_tour_row($marker . '_Z_' . uniqid(), 1);

        $url = $base_url . '?search=' . urlencode($marker) . '&sort=tour_name&direction=DESC';
        $html = curl_get_with_cookie($url, $cookie);

        $nameA = $tA['tour_name'];
        $nameZ = $tZ['tour_name'];

        if (strpos($html, htmlspecialchars($nameA)) === false || strpos($html, htmlspecialchars($nameZ)) === false) {
            show_me_the_page($html, 'tours_sort_desc_missing_rows');
            throw new Exception("Expected to see both seeded rows in filtered list.");
        }

        $posZ = strpos($html, htmlspecialchars($nameZ));
        $posA = strpos($html, htmlspecialchars($nameA));
        if (!($posZ < $posA)) {
            show_me_the_page($html, 'tours_sort_desc_wrong_order');
            throw new Exception("Expected '{$nameZ}' to appear before '{$nameA}' when sorting DESC by tour_name.");
        }
    } finally {
        if ($tA) delete_test_tour_row($tA['id']);
        if ($tZ) delete_test_tour_row($tZ['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Shows "No tours found." when search yields no rows', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?search=nomatch_' . uniqid(), $cookie);
        expect($html)->toContain('No tours found.');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Paginates when more than 10 rows exist', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $rows  = [];

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $prefix = 'PageMarker_' . uniqid();
        for ($i = 0; $i < 15; $i++) {
            $rows[] = create_test_tour_row($prefix . '_' . $i, 1);
            usleep(10000);
        }

        $html = curl_get_with_cookie($base_url . '?search=' . urlencode($prefix), $cookie);

        if (strpos($html, 'page=2') === false) {
            show_me_the_page($html, 'tours_pagination_missing_page2');
            throw new Exception("Expected pagination to include a link for page=2.");
        }
    } finally {
        foreach ($rows as $r) {
            delete_test_tour_row($r['id']);
        }
        delete_user_by_username($admin['username']);
    }
});

it('Shows/ hides Add New Tour button based on create_tours capability', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $client = create_test_user(null, 'client');

    try {
        $admin_cookie = login_and_get_session_cookie($admin['username'], 'password');
        $client_cookie = login_and_get_session_cookie($client['username'], 'password');

        $html_admin = curl_get_with_cookie($base_url, $admin_cookie);
        expect($html_admin)->toContain('Add New Tour');

        $html_client = curl_get_with_cookie($base_url, $client_cookie);
        if (strpos($html_client, 'Add New Tour') !== false) {
            show_me_the_page($html_client, 'tours_list_add_button_visible_to_client');
            throw new Exception('Add New Tour button should be hidden from users without create_tours');
        }
    } finally {
        delete_user_by_username($admin['username']);
        delete_user_by_username($client['username']);
    }
});
