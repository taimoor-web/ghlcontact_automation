<?php
include_once 'db_conn.php';
$config = include 'config.php';

function ghlAuthorize() {
    global $config;
    $url = $config['auth_url'] . '?' . http_build_query([
        'response_type' => 'code',
        'client_id' => $config['client_id'],
        'redirect_uri' => $config['redirect_uri'],
        'scope' => 'contacts.readonly contacts.write calendars.readonly users.readonly conversations.write locations.readonly',
    ]);
    header("Location: $url");
    exit;
}

function ghlGetAccessToken($code) {
    global $config;
    $data = [
        'grant_type' => 'authorization_code',
        'client_id' => $config['client_id'],
        'client_secret' => $config['client_secret'],
        'redirect_uri' => $config['redirect_uri'],
        'code' => $code
    ];
    $response = ghlCurlPost($config['token_url'], $data);
    return json_decode($response, true);
}

function ghlRefreshToken($refresh_token, $location_id = null) {
    global $conn, $config;

    $url = "https://services.leadconnectorhq.com/oauth/token";
    $post = [
        'client_id' => $config['client_id'],
        'client_secret' => $config['client_secret'],
        'grant_type' => 'refresh_token',
        'refresh_token' => $refresh_token,
    ];

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    $response = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($response, true);
    if (isset($data['access_token'])) {
        $expires_at = date('Y-m-d H:i:s', time() + $data['expires_in']);
        $stmt = $conn->prepare("UPDATE ghl_tokens SET access_token=?, refresh_token=?, expires_at=? WHERE location_id=?");
        $stmt->bind_param("ssss", $data['access_token'], $data['refresh_token'], $expires_at, $location_id);
        $stmt->execute();
        $stmt->close();
    }

    return $data;
}

function ghlCurlPost($url, $postData) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    if ($error = curl_error($ch)) {
        return json_encode(['error' => $error]);
    }
    curl_close($ch);
    return $response;
}
?>
