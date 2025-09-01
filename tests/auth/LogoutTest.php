<?php
// tests/LogoutTest.php
// Run: php tests/test_runner.php LogoutTest

$base = 'http://localhost/byp';
$protected_page = $base . '/employee/companies/list';
$logout_url = $base . '/auth/logout';

it('Renders hidden logout form with CSRF in header', function () use ($protected_page) {
    $cookie = login_and_get_session_cookie('eric', 'password');
    $html   = curl_get_with_cookie($protected_page, $cookie);

    expect($html)->toContain('id="logoutForm"');
    expect($html)->toContain('name="csrf_token"');
    expect($html)->toContain('Profile'); // sanity: header rendered (logged-in UI)
});

it('Rejects logout POST with missing CSRF and keeps session alive', function () use ($logout_url, $protected_page) {
    $cookie = login_and_get_session_cookie('eric', 'password');

    // POST without csrf_token (bodyOnly=true to capture error text)
    $html = curl_post_with_cookie($logout_url, $cookie, http_build_query([]), true);
    expect($html)->toContain('Invalid CSRF token.');

    // Should still be logged in: header/profile visible on protected page
    $after = curl_get_with_cookie($protected_page, $cookie);
    expect($after)->toContain('Profile');        // still authenticated
    expect($after)->toContain('id="logoutForm"'); // header still shows logout form
});

it('Logs out successfully with valid CSRF token from header (then protected page redirects to login)', function () use ($logout_url, $protected_page) {
    $cookie = login_and_get_session_cookie('eric', 'password');

    // Load header to extract CSRF
    $html = curl_get_with_cookie($protected_page, $cookie);
    if (!preg_match('#<form[^>]*id=["\']logoutForm["\'][\s\S]*?<input[^>]*name=["\']csrf_token["\'][^>]*value=["\']([^"\']+)#i', $html, $m)) {
        throw new Exception("Unable to extract logout CSRF token from header.");
    }
    $csrf = $m[1];

    // Submit logout (no need for response body)
    curl_post_with_cookie($logout_url, $cookie, http_build_query(['csrf_token' => $csrf]));

    // Now hit a protected page WITHOUT following redirects to assert 302 → /auth/login
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $protected_page,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ["Cookie: $cookie"],
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);

    // Status should be 302
    if (!preg_match('#^HTTP/\d\.\d\s+(\d{3})#m', $resp, $mcode)) {
        throw new Exception("Unable to parse HTTP status on protected-page check:\n$resp");
    }
    $code = (int)$mcode[1];
    if ($code !== 302) {
        throw new Exception("Expected 302 redirect to login after logout; got {$code}.\nResponse:\n$resp");
    }

    // Location should point to /auth/login (allowing next= param)
    if (!preg_match('/^Location:\s*(.+)$/mi', $resp, $mloc)) {
        throw new Exception("Missing Location header after logout when requesting protected page.\nResponse:\n$resp");
    }
    $loc = trim($mloc[1]);
    if (stripos($loc, '/auth/login') === false) {
        throw new Exception("Expected redirect to /auth/login; got Location: {$loc}");
    }
});

it('Rejects CSRF token from a different session (token not portable)', function () use ($logout_url, $protected_page) {
    // Session A: login and grab CSRF from header
    $cookieA = login_and_get_session_cookie('eric', 'password');
    $htmlA   = curl_get_with_cookie($protected_page, $cookieA);
    if (!preg_match('#<form[^>]*id=["\']logoutForm["\'][\s\S]*?<input[^>]*name=["\']csrf_token["\'][^>]*value=["\']([^"\']+)#i', $htmlA, $mA)) {
        throw new Exception("Unable to extract logout CSRF token (session A).");
    }
    $csrfA = $mA[1];

    // Session B: separate login
    $cookieB = login_and_get_session_cookie('eric', 'password');

    // Attempt logout with foreign CSRF (display body to catch error text)
    $htmlB = curl_post_with_cookie($logout_url, $cookieB, http_build_query(['csrf_token' => $csrfA]), true);
    expect($htmlB)->toContain('Invalid CSRF token.');

    // Session B should still be logged in
    $check = curl_get_with_cookie($protected_page, $cookieB);
    expect($check)->toContain('Profile');      // logged-in header
    expect($check)->toContain('id="logoutForm"');
});
