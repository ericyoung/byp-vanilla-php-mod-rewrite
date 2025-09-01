<?php

$base_url = 'http://localhost/byp/employee/artists/show';

/** Helpers **/
// function create_test_artist_row($name = null, $enabled = 1, $notes = null) {
//     $name  = $name ?: ('Artist_' . uniqid());
//     $notes = $notes ?? ('Notes_' . uniqid());
//     $c = db_connect();
//     $s = $c->prepare("INSERT INTO artists (artist_name, notes, enabled) VALUES (:n, :notes, :e)");
//     $s->execute(['n'=>$name, 'notes'=>$notes, 'e'=>(int)$enabled]);
//     $id = (int)$c->lastInsertId();
//     if (!$id) throw new Exception("Failed to insert artist");
//     return ['id'=>$id, 'artist_name'=>$name, 'notes'=>$notes, 'enabled'=>(int)$enabled];
// }
function delete_test_artist_row($id) {
    if (!$id) return;
    $c = db_connect();
    $s = $c->prepare("DELETE FROM artists WHERE id=:id");
    $s->execute(['id'=>(int)$id]);
}

/** Tests **/

it('Redirects unauthenticated users to login page', function () use ($base_url) {
    $url = $base_url . '?id=1';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    preg_match_all('/^Location:\s*(.*)$/mi', $response, $matches);
    assert_redirect($matches[0], '/byp/auth/login?next=' . urlencode('/byp/employee/artists/show?id=1'));
});

it('Denies access to users without view_artists capability', function () use ($base_url) {
    $user   = create_test_user(null, 'client'); // lacks view_artists
    $artist = create_test_artist_row('NoCaps_' . uniqid(), 1);
    try {
        $cookie = login_and_get_session_cookie($user['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain('Access Denied');
    } finally {
        delete_user_by_username($user['username']);
        delete_test_artist_row($artist['id']);
    }
});

it('Redirects with error if artist ID is missing', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init($base_url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_COOKIEFILE => $cookie,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        preg_match_all('/^Location:\s*(.*)$/mi', $resp, $m);
        assert_redirect($m[0], '/byp/employee/artists/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Redirects with error if artist not found', function () use ($base_url) {
    $admin = create_test_user(null, 'superadmin');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');

        $ch = curl_init($base_url . '?id=999999');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $cookie,
            CURLOPT_COOKIEFILE => $cookie,
        ]);
        $resp = curl_exec($ch);
        curl_close($ch);

        preg_match_all('/^Location:\s*(.*)$/mi', $resp, $m);
        assert_redirect($m[0], '/byp/employee/artists/list');
    } finally {
        delete_user_by_username($admin['username']);
    }
});

it('Displays artist details for authorized user', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = create_test_artist_row('Show_' . uniqid(), 1, 'Some notes');
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);

        expect($html)->toContain('View Artist');
        expect($html)->toContain(htmlspecialchars($artist['artist_name']));
        if (!empty($artist['notes'])) expect($html)->toContain(htmlspecialchars($artist['notes']));
        expect($html)->toContain('Enabled:');
        expect($html)->toContain('Yes');
    } finally {
        delete_user_by_username($admin['username']);
        delete_test_artist_row($artist['id']);
    }
});

it('Shows edit button if user has edit_artists', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = create_test_artist_row();
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain("/employee/artists/edit?id={$artist['id']}");
    } finally {
        delete_user_by_username($admin['username']);
        delete_test_artist_row($artist['id']);
    }
});

it('Does not show edit button without edit_artists', function () use ($base_url) {
    // role expected to have view_artists but not edit_artists
    $viewer = create_test_user(null, 'accounting');
    $artist = create_test_artist_row();
    try {
        $cookie = login_and_get_session_cookie($viewer['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        if (str_contains($html, "/employee/artists/edit?id={$artist['id']}")) {
            throw new Exception('Unexpected edit button found.');
        }
    } finally {
        delete_user_by_username($viewer['username']);
        delete_test_artist_row($artist['id']);
    }
});

it('Shows delete button if user has delete_artists and artist is enabled', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = create_test_artist_row(null, 1);
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        expect($html)->toContain("/employee/artists/delete?id={$artist['id']}");
    } finally {
        delete_user_by_username($admin['username']);
        delete_test_artist_row($artist['id']);
    }
});

it('Does not show delete button if artist is disabled', function () use ($base_url) {
    $admin  = create_test_user(null, 'superadmin');
    $artist = create_test_artist_row(null, 0);
    try {
        $cookie = login_and_get_session_cookie($admin['username'], 'password');
        $html   = curl_get_with_cookie($base_url . '?id=' . $artist['id'], $cookie);
        if (str_contains($html, "/employee/artists/delete?id={$artist['id']}")) {
            throw new Exception('Unexpected delete button found for disabled artist.');
        }
    } finally {
        delete_user_by_username($admin['username']);
        delete_test_artist_row($artist['id']);
    }
});
