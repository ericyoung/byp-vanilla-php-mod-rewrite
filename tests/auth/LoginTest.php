<?php

it('Login form loads and contains CSRF token', function () {
    $login_url = 'http://localhost/byp/auth/login';

    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $login_url,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('csrf_token');
    expect($html)->toContain('Login');
});

it('Login with valid credentials works and grants access', function () {
    $cookie_file = login_and_get_session_cookie('eric', 'password');
    $html = curl_get_with_cookie('http://localhost/byp/employee/dashboard', $cookie_file);

    expect($html)->toContain('Dashboard'); // adjust text to match your view
});
