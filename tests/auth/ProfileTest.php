<?php
$base_url = 'http://localhost/byp/auth/profile';

it('Redirects unauthenticated users to login', function () use ($base_url) {
    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login');
});

it('Loads profile form and shows CSRF + current values', function () use ($base_url) {
    $u = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($u['username'], 'password');
        $html   = curl_get_with_cookie($base_url, $cookie);

        expect($html)->toContain('<h2>Profile');
        expect($html)->toContain('name="csrf_token"');
        expect($html)->toContain('value="' . htmlspecialchars($u['username']) . '"');
        expect($html)->toContain('value="' . htmlspecialchars($u['email']) . '"');
    } finally {
        delete_user_by_username($u['username']);
    }
});

it('Rejects invalid CSRF on POST (shows an error)', function () use ($base_url) {
    $u = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($u['username'], 'password');

        $post = http_build_query([
            'csrf_token' => 'bogus',
            'full_name' => 'X',
            'username'  => $u['username'],
            'email'     => $u['email'],
            'skin'      => 'vapor',
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post, true);
        assert_has_form_errors($html);
        expect($html)->toContain('Invalid CSRF token.');
    } finally {
        delete_user_by_username($u['username']);
    }
});

it('Valid update succeeds (PRG redirect + flash shown, values updated)', function () use ($base_url) {
    $u = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($u['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url, $cookie);

        $new_name = 'Updated ' . uniqid();
        $new_user = 'upd_' . uniqid();
        $new_mail = $new_user . '@example.com';

        $post = http_build_query([
            'csrf_token' => $csrf,
            'full_name'  => $new_name,
            'username'   => $new_user,
            'email'      => $new_mail,
            'skin'       => 'cosmo',
        ]);

        // Follow PRG redirect; the page should show a success alert
        [$html, $final_url] = curl_post_follow($base_url, $cookie, $post);
        assert_success_alert($html);

        // Verify DB actually changed
        $conn = db_connect();
        $stmt = $conn->prepare("SELECT full_name, username, email, skin FROM users WHERE id = :id");
        $stmt->execute(['id' => $u['id']]);
        $row = $stmt->fetch();

        assert_equal($new_name, $row['full_name']);
        assert_equal($new_user, $row['username']);
        assert_equal($new_mail, $row['email']);
        assert_equal('cosmo',   $row['skin']);
    } finally {
        delete_user_by_id($u['id']);
    }
});

it('Rejects invalid skin values', function () use ($base_url) {
    $u = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($u['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url, $cookie);

        $post = http_build_query([
            'csrf_token' => $csrf,
            'full_name'  => $u['full_name'],
            'username'   => $u['username'],
            'email'      => $u['email'],
            'skin'       => 'n0t-a-skin',
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post, true);
        assert_has_form_errors($html);
        expect($html)->toContain('Invalid theme selection.');
    } finally {
        delete_user_by_username($u['username']);
    }
});

it('Enforces username/email uniqueness with friendly error', function () use ($base_url) {
    $u1 = create_test_user(null, 'client', true);
    $u2 = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($u1['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url, $cookie);

        // Try to change u1 to u2's username/email
        $post = http_build_query([
            'csrf_token' => $csrf,
            'full_name'  => $u1['full_name'],
            'username'   => $u2['username'],
            'email'      => $u2['email'],
            'skin'       => 'vapor',
        ]);

        $html = curl_post_with_cookie($base_url, $cookie, $post, true);
        assert_has_form_errors($html);
        expect($html)->toContain('Username or email already exists.');
    } finally {
        delete_user_by_username($u1['username']);
        delete_user_by_username($u2['username']);
    }
});

it('Validates password mismatch and minimum length', function () use ($base_url) {
    $u = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($u['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url, $cookie);

        // mismatch
        $post1 = http_build_query([
            'csrf_token'       => $csrf,
            'full_name'        => $u['full_name'],
            'username'         => $u['username'],
            'email'            => $u['email'],
            'skin'             => 'vapor',
            'password'         => 'newpassword',
            'password_confirm' => 'different',
        ]);
        $html1 = curl_post_with_cookie($base_url, $cookie, $post1, true);
        assert_has_form_errors($html1);
        expect($html1)->toContain('Passwords do not match.');

        // too short
        [$csrf2] = extract_csrf_from_form($base_url, $cookie);
        $post2 = http_build_query([
            'csrf_token'       => $csrf2,
            'full_name'        => $u['full_name'],
            'username'         => $u['username'],
            'email'            => $u['email'],
            'skin'             => 'vapor',
            'password'         => 'short',
            'password_confirm' => 'short',
        ]);
        $html2 = curl_post_with_cookie($base_url, $cookie, $post2, true);
        assert_has_form_errors($html2);
        expect($html2)->toContain('Password must be at least 8 characters.');
    } finally {
        delete_user_by_username($u['username']);
    }
});

it('Successfully changes password and allows login with the new password', function () use ($base_url) {
    $u = create_test_user(null, 'client', true);
    try {
        $cookie = login_and_get_session_cookie($u['username'], 'password');
        [$csrf] = extract_csrf_from_form($base_url, $cookie);

        $new_pass = 'NewPass_' . substr(uniqid(), -6);

        $post = http_build_query([
            'csrf_token'       => $csrf,
            'full_name'        => $u['full_name'],
            'username'         => $u['username'],
            'email'            => $u['email'],
            'skin'             => 'vapor',
            'password'         => $new_pass,
            'password_confirm' => $new_pass,
        ]);

        // Follow PRG redirect and expect success
        [$html, $final_url] = curl_post_follow($base_url, $cookie, $post);
        assert_success_alert($html);

        // Try logging in with the new password (fresh cookie jar)
        $cookie2 = login_and_get_session_cookie($u['username'], $new_pass);
        $profile = curl_get_with_cookie($base_url, $cookie2);
        expect($profile)->toContain('<h2>Profile');
    } finally {
        delete_user_by_username($u['username']);
    }
});
