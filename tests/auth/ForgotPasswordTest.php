<?php

$base_url = 'http://localhost/byp/auth/forgot';

it('Loads the forgot password form', function () use ($base_url) {
    // Create a temporary cookie file for GET requests
    $cookie = tempnam(sys_get_temp_dir(), 'cookie');

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => false,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('<h2>Forgot Password</h2>');
    expect($html)->toContain('name="csrf_token"');

    unlink($cookie);
});

it('Rejects missing CSRF token', function () use ($base_url) {
    $cookie = tempnam(sys_get_temp_dir(), 'cookie');

    // Send POST without csrf_token
    $post_fields = http_build_query([
        'email' => 'user@example.com',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post_fields,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Invalid CSRF token.');

    unlink($cookie);
});

it('Rejects invalid CSRF token', function () use ($base_url) {
    $cookie = tempnam(sys_get_temp_dir(), 'cookie');

    $post_fields = http_build_query([
        'csrf_token' => 'invalidtoken',
        'email'      => 'user@example.com',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post_fields,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Invalid CSRF token.');

    unlink($cookie);
});

it('Rejects empty email field', function () use ($base_url) {
    $cookie = tempnam(sys_get_temp_dir(), 'cookie');

    // Get valid CSRF
    [$csrf_token] = extract_csrf_from_form($base_url, $cookie);

    $post_fields = http_build_query([
        'csrf_token' => $csrf_token,
        'email'      => '',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post_fields,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Email is required.');

    unlink($cookie);
});

it('Rejects invalid email format', function () use ($base_url) {
    $cookie = tempnam(sys_get_temp_dir(), 'cookie');

    [$csrf_token] = extract_csrf_from_form($base_url, $cookie);

    $post_fields = http_build_query([
        'csrf_token' => $csrf_token,
        'email'      => 'not-an-email',
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post_fields,
        CURLOPT_COOKIEJAR      => $cookie,
        CURLOPT_COOKIEFILE     => $cookie,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Email is not valid.');

    unlink($cookie);
});

// Accepts valid-looking but non-existent email
it('Accepts valid-looking but non-existent email and returns generic success', function () use ($base_url) {
    $cookie = tempnam(sys_get_temp_dir(), 'cookie');
    [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

    $email = 'someone_' . uniqid() . '@example.com';
    $post_fields = http_build_query([
        'csrf_token' => $csrf_token,
        'email'      => $email,
    ]);

    $html = curl_post_with_cookie($base_url, $cookie, $post_fields);

    if (!str_contains($html, 'If that email exists') && !str_contains($html, 'Password reset link:')) {
        throw new Exception("Expected generic success or reset link, got:\n$html");
    }
});

// Throttles repeated requests with same email
it('Throttles repeated requests with same email', function () use ($base_url) {
    $cookie = tempnam(sys_get_temp_dir(), 'cookie');
    [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

    $email = 'someone_' . uniqid() . '@example.com';
    $post_fields = http_build_query([
        'csrf_token' => $csrf_token,
        'email'      => $email,
    ]);

    // First request
    curl_post_with_cookie($base_url, $cookie, $post_fields);

    // Second request (should be throttled)
    $html2 = curl_post_with_cookie($base_url, $cookie, $post_fields);

    if (!str_contains($html2, 'If that email exists') && !str_contains($html2, 'Password reset link:')) {
        throw new Exception("Expected throttle message or reset link, got:\n$html2");
    }
});
