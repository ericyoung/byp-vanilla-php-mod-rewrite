<?php

/*******************************
 * tests/VerifyEmailTest.php
 *******************************/
$base_url = 'http://localhost/byp/auth/verify';

function make_hex_token_64_for_verify() {
    return bin2hex(random_bytes(32));
}

it('Rejects request with no token', function () use ($base_url) {
    $ch = curl_init($base_url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Invalid verification request.');
});

it('Rejects bad-format token (non-hex/length)', function () use ($base_url) {
    $url = $base_url . '?token=' . urlencode('zzzz'); // wrong length + not hex-only
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Invalid verification request.');
});

it('Rejects unknown token (well-formed but not in DB)', function () use ($base_url) {
    $token = make_hex_token_64_for_verify();
    $url = $base_url . '?token=' . urlencode($token);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    expect($html)->toContain('Invalid or already used token.');
});

it('Verifies successfully and prevents reuse', function () use ($base_url) {
    $u = create_test_user(); // ['username'=>..., 'email'=>..., 'id'=>...]
    $token = make_hex_token_64_for_verify();

    try {
        // Seed verification token for this user
        if (!seed_verification_token_for_username($u['username'], $token)) {
            throw new Exception('Failed to seed verification token for user');
        }

        // 1) First visit with valid token should verify and show success
        $url = $base_url . '?token=' . urlencode($token);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
        ]);
        $html = curl_exec($ch);
        curl_close($ch);

        // Check for success message and login link (BASE_URL may vary, so just check path)
        expect($html)->toContain('✅ Email verified.');
        expect($html)->toContain('/auth/login');

        // 2) Second visit with the same token should be rejected as used
        $ch2 = curl_init($url);
        curl_setopt_array($ch2, [
            CURLOPT_RETURNTRANSFER => true,
        ]);
        $html2 = curl_exec($ch2);
        curl_close($ch2);

        expect($html2)->toContain('Invalid or already used token.');
    } finally {
        delete_user_by_username($u['username']);
    }
});
