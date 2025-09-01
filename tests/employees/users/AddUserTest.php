<?php

$base_url = 'http://localhost/byp/auth/register';

it('Loads the registration form', function () use ($base_url) {
    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('<form');
    expect($html)->toContain('name="csrf_token"');
});

it('Rejects invalid CSRF token', function () use ($base_url) {
    $post_fields = http_build_query([
        'csrf_token'       => 'invalidtoken',
        'full_name'        => 'Test User',
        'username'         => 'testuser1',
        'email'            => 'testuser1@example.com',
        'password'         => 'password123',
        'confirm_password' => 'password123'
    ]);

    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post_fields,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Invalid CSRF token.');
});

it('Rejects password mismatch', function () use ($base_url) {
    $cookie = tempnam(sys_get_temp_dir(), 'usr');

    try {
        // now pass the cookie to the helper
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $uname = uniqid('Mismatch');
        $post_fields = http_build_query([
            'csrf_token'       => $csrf_token,
            'full_name'        => "Mismatch User",
            'username'         => $uname,
            'email'            => "$uname@example.com",
            'primary_phone'    => '(555) 555-5555',
            'role'             => 'client',
            'enabled'          => '1',
            'is_verified'      => '1',
            'notes'            => 'Test notes',
            // whatever your form needs...
            'password'         => 'password123',
            'confirm_password' => 'different',
        ]);

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $post_fields,
            // use the same cookie for the POST
            CURLOPT_COOKIEJAR      => $cookie,
            CURLOPT_COOKIEFILE     => $cookie,
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        assert_has_form_errors($html);
        expect($html)->toContain('Passwords do not match.');
    } finally {
        @unlink($cookie);
    }
});


it('Registers a new user successfully', function () use ($base_url) {
    $uname  = strtolower(uniqid('TestReg'));
    $email  = "$uname@example.com";
    $cookie = tempnam(sys_get_temp_dir(), 'reg');

    try {
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token'       => $csrf_token,
            'full_name'        => "Test User $uname",
            'username'         => $uname,
            'email'            => $email,
            'password'         => 'password123',
            'confirm_password' => 'password123'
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

        // Match exactly what register.php renders on success
        expect($html)->toContain('✅ Registration successful.');
        expect($html)->toContain('Verification link:');
        expect($html)->toContain('/auth/verify?token=');
    } finally {
        delete_user_by_username($uname);
        @unlink($cookie);
    }
});



it('Rejects duplicate username', function () use ($base_url) {
    $existing = create_test_user(); // creates a user with known username/email
    $cookie   = tempnam(sys_get_temp_dir(), 'reg');

    try {
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token'       => $csrf_token,
            'full_name'        => 'Dup Username',
            'username'         => $existing['username'],           // collide on username
            'email'            => uniqid('fresh') . '@example.com',// unique email
            'password'         => 'password123',
            'confirm_password' => 'password123'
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

        expect($html)->toContain('That username is already taken.');
    } finally {
        delete_user_by_username($existing['username']);
        @unlink($cookie);
    }
});


it('Rejects duplicate email', function () use ($base_url) {
    $existing = create_test_user(); // creates a user with known username/email
    $cookie   = tempnam(sys_get_temp_dir(), 'reg');

    try {
        [$csrf_token, $_] = extract_csrf_from_form($base_url, $cookie);

        $post_fields = http_build_query([
            'csrf_token'       => $csrf_token,
            'full_name'        => 'Dup Email',
            'username'         => uniqid('freshuser'), // unique username
            'email'            => $existing['email'],  // collide on email
            'password'         => 'password123',
            'confirm_password' => 'password123'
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

        expect($html)->toContain('That email address is already in use.');
    } finally {
        delete_user_by_username($existing['username']);
        @unlink($cookie);
    }
});
