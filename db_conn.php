<?php
    $host = "localhost";
    $user = "md317666db498658"; 
    $pass = "Nokia6600!"; 
    $dbname = "md317666db498658"; 

    $conn = new mysqli($host, $user, $pass, $dbname);
    if ($conn->connect_error) {
        die("Database connection failed: " . $conn->connect_error);
    }
	function logApiResponse($conn, $requestBody, $responseBody) {
		$stmt = $conn->prepare("INSERT INTO ghl_api_logs (request_body, request_response) VALUES (?, ?)");
		$stmt->bind_param("ss", $requestBody, $responseBody);
		$stmt->execute();
		$stmt->close();
	}
?>
