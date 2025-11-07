<?php
include 'auth.php';
include_once 'db_conn.php';

if (!isset($_GET['code'])) {
    die('No authorization code received from GHL.');
}

$code = $_GET['code'];
$tokenData = ghlGetAccessToken($code);

if (isset($tokenData['access_token'])) {
    $access_token = $tokenData['access_token'];
    $refresh_token = $tokenData['refresh_token'];
    $expires_at = date('Y-m-d H:i:s', time() + $tokenData['expires_in']);
    $location_id = isset($tokenData['locationId']) ? $tokenData['locationId'] : null;
    if ($location_id) {
        $stmt = $conn->prepare("SELECT id FROM ghl_tokens WHERE location_id = ? LIMIT 1");
        $stmt->bind_param("s", $location_id);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();
        $stmt->close();

        if ($row) {
            $upd = $conn->prepare("UPDATE ghl_tokens SET access_token = ?, refresh_token = ?, expires_at = ?, updated_at = NOW() WHERE id = ?");
            $upd->bind_param("sssi", $access_token, $refresh_token, $expires_at, $row['id']);
            $upd->execute();
            $upd->close();
        } else {
            $ins = $conn->prepare("INSERT INTO ghl_tokens (location_id, access_token, refresh_token, expires_at) VALUES (?, ?, ?, ?)");
            $ins->bind_param("ssss", $location_id, $access_token, $refresh_token, $expires_at);
            $ins->execute();
            $ins->close();
        }
    } else {
        $ins = $conn->prepare("INSERT INTO ghl_tokens (access_token, refresh_token, expires_at) VALUES (?, ?, ?)");
        $ins->bind_param("sss", $access_token, $refresh_token, $expires_at);
        $ins->execute();
        $ins->close();
    }

    echo "<h3> GHL Authorization Successful!</h3>";
    echo "<p>Tokens stored in database successfully.</p>";

    echo "<pre>";
    print_r($tokenData);
    echo "</pre>";
} else {
    echo "<h3>Failed to get access token:</h3>";
    echo "<pre>";
    print_r($tokenData);
    echo "</pre>";
}
?>
