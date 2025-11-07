<?php
include_once 'db_conn.php';
include 'auth.php';

function getLatestToken($location_id = null) {
    global $conn;

    if ($location_id) {
        $stmt = $conn->prepare("SELECT * FROM ghl_tokens WHERE location_id = ? LIMIT 1");
        $stmt->bind_param("s", $location_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $tokenData = $result->fetch_assoc();
        $stmt->close();
    } else {
        $result = $conn->query("SELECT * FROM ghl_tokens ORDER BY id DESC LIMIT 1");
        $tokenData = $result ? $result->fetch_assoc() : null;
    }

    return $tokenData;
}

function storeRefreshedToken($newTokenData, $location_id = null) {
    global $conn;

    $access_token = $newTokenData['access_token'];
    $refresh_token = $newTokenData['refresh_token'];
    $expires_at = date('Y-m-d H:i:s', time() + $newTokenData['expires_in']);

    if ($location_id) {
        $stmt = $conn->prepare("UPDATE ghl_tokens SET access_token = ?, refresh_token = ?, expires_at = ?, updated_at = NOW() WHERE location_id = ?");
        $stmt->bind_param("ssss", $access_token, $refresh_token, $expires_at, $location_id);
    } else {
        $stmt = $conn->prepare("UPDATE ghl_tokens SET access_token = ?, refresh_token = ?, expires_at = ?, updated_at = NOW() ORDER BY id DESC LIMIT 1");
        $stmt->bind_param("sss", $access_token, $refresh_token, $expires_at);
    }

    return $stmt->execute();
}

function getValidGhlToken($location_id = null) {
    $tokenData = getLatestToken($location_id);

    if (!$tokenData) {
        return ['error' => 'No token data found in database.'];
    }

    if (strtotime($tokenData['expires_at']) > time()) {
        return ['token' => $tokenData['access_token'], 'source' => 'db'];
    }

    $refreshedData = ghlRefreshToken($tokenData['refresh_token'], $location_id);

    if (!isset($refreshedData['access_token'])) {
        return ['error' => 'Token refresh failed', 'details' => $refreshedData];
    }

    storeRefreshedToken($refreshedData, $location_id);

    return ['token' => $refreshedData['access_token'], 'source' => 'refreshed'];
}

?>
