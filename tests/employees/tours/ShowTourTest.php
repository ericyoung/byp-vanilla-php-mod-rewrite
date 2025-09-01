<?php

$base_url = 'http://localhost/byp/employee/tours/show';
$list_url = 'http://localhost/byp/employee/tours/list';


/**
 * Tests
 */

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
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/tours/show?id=1'));
});

it('Redirects with error if tour ID is missing', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $ch = curl_init($base_url);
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
        assert_redirect($matches[0], '/byp/employee/tours/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Redirects with error if tour not found', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $url = "{$base_url}?id=999999";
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
        assert_redirect($matches[0], '/byp/employee/tours/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Displays tour details including artists and account rep for authorized user', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $rep   = null;
    $tour  = null;
    $aHL = $aSP = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        // Create an account rep user to link
        $rep = create_test_user(null, 'client'); // role doesn’t matter; we just need full_name
        // Fetch rep full_name for assertion
        $rep_name = $rep['full_name'] ?? $rep['username'];

        // Create tour and attach account rep
        $tour = create_test_tour_full(['enabled' => 1]);
        update_tour_account_rep($tour['id'], $rep['id']);

        // Create artists and link (one headliner, one support)
        $aHL = create_test_artist_row('HL_' . uniqid(), 1);
        $aSP = create_test_artist_row('SP_' . uniqid(), 1);
        link_artist_to_tour($tour['id'], $aHL['id'], 1);
        link_artist_to_tour($tour['id'], $aSP['id'], 0);

        $html = curl_get_with_cookie("{$base_url}?id={$tour['id']}", $cookie);

        // Core heading & fields
        expect($html)->toContain('View Tour');
        expect($html)->toContain(htmlspecialchars($tour['tour_name']));
        if (!empty($tour['intro_line'])) expect($html)->toContain(htmlspecialchars($tour['intro_line']));
        if (!empty($tour['outro_line'])) expect($html)->toContain(htmlspecialchars($tour['outro_line']));
        if (!empty($tour['notes']))      expect($html)->toContain(htmlspecialchars($tour['notes']));
        if (!empty($tour['produced_by'])) expect($html)->toContain(htmlspecialchars($tour['produced_by']));

        // Enabled value
        expect($html)->toContain((int)$tour['enabled'] === 1 ? 'Yes' : 'No');

        // Account rep
        expect($html)->toContain('Account Rep:');
        expect($html)->toContain(htmlspecialchars($rep_name));

        // Artists sections: headliner badges first, then support badges
        expect($html)->toContain('Headliner:');
        expect($html)->toContain('Support:');
        expect($html)->toContain(htmlspecialchars($aHL['artist_name']));
        expect($html)->toContain(htmlspecialchars($aSP['artist_name']));

        // Ensure headliner name appears before support name in the document
        $posHL = strpos($html, htmlspecialchars($aHL['artist_name']));
        $posSP = strpos($html, htmlspecialchars($aSP['artist_name']));
        if ($posHL === false || $posSP === false || !($posHL < $posSP)) {
            show_me_the_page($html, 'tour_show_artists_ordering');
            throw new Exception('Expected headliner artist to appear before support artist.');
        }
    } finally {
        if ($tour)  cleanup_tour_and_links($tour['id']);
        if ($aHL)   delete_artist_by_id($aHL['id']);
        if ($aSP)   delete_artist_by_id($aSP['id']);
        if ($rep)   delete_user_by_username($rep['username']);
        delete_user_by_username($admin['username']);
    }
});

it('Shows edit button if user has edit_tours', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $tour  = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $tour   = create_test_tour_full(['enabled' => 1]);

        $html = curl_get_with_cookie("{$base_url}?id={$tour['id']}", $cookie);
        expect($html)->toContain("/employee/tours/edit?id={$tour['id']}");
    } finally {
        if ($tour) cleanup_tour_and_links($tour['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Does not show edit button without edit_tours', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $client = create_test_user(null, 'client');
    $tour   = null;

    try {
        $admin_cookie  = login_and_get_session_cookie($admin['username'], 'password');
        $client_cookie = login_and_get_session_cookie($client['username'], 'password');

        $tour = create_test_tour_full(['enabled' => 1]);

        $html = curl_get_with_cookie("{$base_url}?id={$tour['id']}", $client_cookie);
        if (str_contains($html, "/employee/tours/edit?id={$tour['id']}")) {
            show_me_the_page($html, 'tour_show_edit_button_visible_to_client');
            throw new Exception("Unexpected edit button found for user without edit_tours.");
        }
    } finally {
        if ($tour) cleanup_tour_and_links($tour['id']);
        delete_user_by_username($admin['username']);
        delete_user_by_username($client['username']);
    }
});

it('Shows delete button if user has delete_tours and tour is enabled', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $tour  = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $tour   = create_test_tour_full(['enabled' => 1]);

        $html = curl_get_with_cookie("{$base_url}?id={$tour['id']}", $cookie);
        expect($html)->toContain("/employee/tours/delete?id={$tour['id']}");
    } finally {
        if ($tour) cleanup_tour_and_links($tour['id']);
        delete_user_by_username($admin['username']);
    }
});

it('Does not show delete button if tour is disabled', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    $tour  = null;

    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $tour   = create_test_tour_full(['enabled' => 0]);

        $html = curl_get_with_cookie("{$base_url}?id={$tour['id']}", $cookie);
        if (str_contains($html, "/employee/tours/delete?id={$tour['id']}")) {
            show_me_the_page($html, 'tour_show_delete_button_visible_when_disabled');
            throw new Exception("Unexpected delete button found for disabled tour.");
        }
    } finally {
        if ($tour) cleanup_tour_and_links($tour['id']);
        delete_user_by_username($admin['username']);
    }
});
