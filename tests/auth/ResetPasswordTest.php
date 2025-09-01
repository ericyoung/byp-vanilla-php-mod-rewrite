<?php

$base_url = 'http://localhost/byp/auth/reset';

// Utility to generate a 64-char hex token
function make_hex_token_64() {
    return bin2hex(random_bytes(32));
}

it('Loads the reset form with token field present', function () use ($base_url) {
    $token = make_hex_token_64();
    $url = $base_url . '?token=' . urlencode($token);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('<form');
    expect($html)->toContain('name="csrf_token"');
    // hidden token echoed back
    expect($html)->toContain('name="token"');
    expect($html)->toContain($token);
});

it('Rejects invalid CSRF token', function () use ($base_url) {
    $token = make_hex_token_64();

    $post = http_build_query([
        'csrf_token'       => 'badtoken',
        'token'            => $token,
        'password'         => 'password123',
        'confirm_password' => 'password123',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Invalid CSRF token.');
});

it('Shows error when passwords are missing', function () use ($base_url) {
    // Need a real CSRF token; fetch form first
    $token = make_hex_token_64();
    $form  = curl_init($base_url . '?token=' . urlencode($token));
    curl_setopt_array($form, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($form);
    curl_close($form);

    // Extract CSRF from form (reuse your existing helper if you have it)
    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/i', $html, $m)) {
        throw new Exception('Unable to extract CSRF token from reset form');
    }
    $csrf = $m[1];

    $post = http_build_query([
        'csrf_token'       => $csrf,
        'token'            => $token,
        'password'         => '',
        'confirm_password' => '',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    expect($resp)->toContain('Both password fields are required.');
});

it('Rejects password mismatch', function () use ($base_url) {
    $token = make_hex_token_64();
    $form  = curl_init($base_url . '?token=' . urlencode($token));
    curl_setopt_array($form, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($form);
    curl_close($form);

    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/i', $html, $m)) {
        throw new Exception('Unable to extract CSRF token from reset form');
    }
    $csrf = $m[1];

    $post = http_build_query([
        'csrf_token'       => $csrf,
        'token'            => $token,
        'password'         => 'password123',
        'confirm_password' => 'different',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    expect($resp)->toContain('Passwords do not match.');
});

it('Rejects too-short password (min 8)', function () use ($base_url) {
    $token = make_hex_token_64();
    $form  = curl_init($base_url . '?token=' . urlencode($token));
    curl_setopt_array($form, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($form);
    curl_close($form);

    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/i', $html, $m)) {
        throw new Exception('Unable to extract CSRF token from reset form');
    }
    $csrf = $m[1];

    $post = http_build_query([
        'csrf_token'       => $csrf,
        'token'            => $token,
        'password'         => '1234567', // 7 chars
        'confirm_password' => '1234567',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    expect($resp)->toContain('Password must be at least 8 characters.');
});

it('Rejects non-hex or bad-length token before DB', function () use ($base_url) {
    // non-hex and wrong length
    $bad_token = 'zzzz';
    // Need CSRF
    $form  = curl_init($base_url . '?token=' . urlencode($bad_token));
    curl_setopt_array($form, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($form);
    curl_close($form);

    if (!preg_match('/name="csrf_token"\s+value="([^"]+)"/i', $html, $m)) {
        throw new Exception('Unable to extract CSRF token from reset form');
    }
    $csrf = $m[1];

    $post = http_build_query([
        'csrf_token'       => $csrf,
        'token'            => $bad_token,
        'password'         => 'password123',
        'confirm_password' => 'password123',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    expect($resp)->toContain('Invalid or expired token.');
});


it('Rejects unknown/expired token from DB path', function () use ($base_url) {
    $token  = bin2hex(random_bytes(32)); // valid shape but not in DB
    $cookie = tempnam(sys_get_temp_dir(), 'rst');

    try {
        // Use your standard CSRF extractor with cookie jar
        [$csrf_token, $_] = extract_csrf_from_form($base_url . '?token=' . urlencode($token), $cookie);

        $post = http_build_query([
            'csrf_token'       => $csrf_token,
            'token'            => $token,
            'password'         => 'password123',
            'confirm_password' => 'password123',
        ]);

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        // Expect the DB-path error; if we see CSRF error instead, surface it explicitly
        if (!str_contains($resp, 'Invalid or expired token.')) {
            if (str_contains($resp, 'Invalid CSRF token.')) {
                throw new Exception("Got 'Invalid CSRF token.' instead of DB-path token error. Session/CSRF mismatch.");
            }
            throw new Exception("Expected to contain 'Invalid or expired token.'");
        }
    } finally {
        @unlink($cookie);
    }
});

it('Resets password successfully and clears token', function () use ($base_url) {
    $u      = create_test_user(); // ['username'=>..., 'email'=>..., 'id'=>...]
    $token  = bin2hex(random_bytes(32));
    $cookie = tempnam(sys_get_temp_dir(), 'rst');

    // Seed valid reset token + expiry for this user (helper in test_runner.php)
    if (!seed_password_reset_token_for_username($u['username'], $token, 600)) {
        delete_user_by_username($u['username']);
        throw new Exception('Failed to seed reset token for user');
    }

    try {
        // Get CSRF with the seeded token URL using the same cookie jar
        [$csrf_token, $_] = extract_csrf_from_form($base_url . '?token=' . urlencode($token), $cookie);

        $newpass = 'password123'; // >= 8 chars
        $post = http_build_query([
            'csrf_token'       => $csrf_token,
            'token'            => $token,
            'password'         => $newpass,
            'confirm_password' => $newpass,
        ]);

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        // Accept with or without the emoji to avoid encoding issues
        $ok = str_contains($resp, '✅ Password reset successfully.')
           || str_contains($resp, 'Password reset successfully.');
        if (!$ok) {
            if (str_contains($resp, 'Invalid CSRF token.')) {
                throw new Exception("Got 'Invalid CSRF token.' on success path. Session/CSRF mismatch.");
            }
            throw new Exception("Expected to contain '✅ Password reset successfully.'");
        }
        if (!str_contains($resp, '/auth/login')) {
            throw new Exception("Expected to contain login link.");
        }

        // Reuse same token should now fail (token cleared)
        [$csrf2, $_2] = extract_csrf_from_form($base_url . '?token=' . urlencode($token), $cookie);

        $post2 = http_build_query([
            'csrf_token'       => $csrf2,
            'token'            => $token,
            'password'         => $newpass,
            'confirm_password' => $newpass,
        ]);

        $ch2 = curl_init($base_url);
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post2,
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $resp2 = curl_exec($ch2);
        curl_close($ch2);

        if (!str_contains($resp2, 'Invalid or expired token.')) {
            throw new Exception("Expected to contain 'Invalid or expired token.' on reuse.");
        }
    } finally {
        delete_user_by_username($u['username']);
        @unlink($cookie);
    }
});
