<?php
// koneksi.php
define('SUPABASE_URL', 'https://gpubinlaxgalmrtijyyc.supabase.co');
define('SUPABASE_KEY', 'sb_publishable_1u6cthckJM0BUA3WV462Bg_jh-Qw8ZY');

function supabaseRequest($endpoint, $method = 'GET', $data = null) {
    $url = SUPABASE_URL . '/rest/v1/' . $endpoint;

    $headers = [
        'apikey: ' . SUPABASE_KEY,
        'Authorization: Bearer ' . SUPABASE_KEY,
        'Content-Type: application/json',
        'Prefer: return=representation'
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, 0);

    if ($data !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    }

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        return ['status' => false, 'code' => 0, 'error' => $error, 'data' => []];
    }

    return [
        'status' => ($httpCode >= 200 && $httpCode < 300),
        'code'   => $httpCode,
        'data'   => json_decode($response, true) ?? []
    ];
}
?>