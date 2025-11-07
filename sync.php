<?php

declare(strict_types=1);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

/* ==================== CONFIG ==================== */
$apiKey     = 'MA6krccS9fDXJv4k2';
$projectUrl = 'Mr-Carwash';
$userAgent  = 'MyMAKSAPIScript/1.0';

$loginUrl   = 'https://api.mijnmaks.nl/term/login';
$apiBase    = 'https://api.mijnmaks.nl/term/';
$dateFilter = date('Y-m-d');
//$dateFilter = date('Y-m-d', strtotime('-1 days'));

$filter = ['cust.Changed' => $dateFilter];
$order = ['Created'];
$group = true;
$pageSize = 100;

/* ==================== GHL CONFIG ==================== */
include_once 'db_conn.php';
include 'token.php';

$locationId = 'QUz9hni7qeCQQtAkoc0m'; 

$tokenData = getValidGhlToken($locationId);
if (isset($tokenData['error'])) {
    die("GHL Token Error: " . $tokenData['error'] . "<br> \n");
}
$ghlToken = $tokenData['token'];
echo "GHL Token retrieved from " . $tokenData['source'] . " <br> \n";

/* ======= GHL Custom Fields (Replace with your real field IDs) ======= */
$ghlCustomFields = [
    'CardNo'      => 'your_card_no_field_id',
    'CardName'    => 'your_card_name_field_id',
    'Transection' => 'your_transection_field_id',
    'Balance'     => 'your_balance_field_id',
    'Currency'    => 'your_currency_field_id'
];

/* ==================== LOGIN ==================== */
function login(): ?string {
    global $loginUrl, $apiKey, $projectUrl, $userAgent;

    $username = 'api: ' . $apiKey;
    $passKey  = time();
    $sha2     = hash('sha256', 'Ap1' . $apiKey . 'K3y$');
    $pass     = md5($username . '}' . $passKey . '{' . $sha2);

    $payload = [
        'PassKey'     => $passKey,
        'User'        => $username,
        'Pass'        => $pass,
        'ProjectUrl'  => $projectUrl,
        'ApiSession'  => true
    ];

    $json = json_encode($payload);
    $ch = curl_init($loginUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $json,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'User-Agent: ' . $userAgent
        ],
        CURLOPT_TIMEOUT        => 30
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200) return null;
    $data = json_decode($resp, true);
    return $data['Session'] ?? null;
}

/* ==================== PING ==================== */
function ping(string $sid): void {
    global $apiBase, $userAgent;
    $ch = curl_init($apiBase . 'ping');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Session ' . $sid,
            'User-Agent: ' . $userAgent
        ],
        CURLOPT_TIMEOUT => 5
    ]);
    curl_exec($ch);
    curl_close($ch);
}

/* ==================== GET CUSTOMERS ==================== */
function getAllCustomers(string $sid): ?array {
    global $apiBase, $userAgent, $filter, $order, $group, $pageSize;

    /* ==================== MANUAL PAGINATION ==================== */
    // Get page number manually (default = 1)
    $page = 0;
    if ($page < 1) $page = 1;

    // Calculate start offset
    $start = ($page - 1) * $pageSize;
    /* ============================================================ */

    $payload = [
        'start' => $start,
        'limit' => $pageSize,
        'filter' => $filter,
        'order' => $order,
        'group' => $group
    ];

    $ch = curl_init($apiBase . 'findcustomer');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Session ' . $sid,
            'User-Agent: ' . $userAgent
        ],
        CURLOPT_TIMEOUT => 60
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
	
	
    if ($code !== 200) {
        echo "HTTP $code: $resp\n";
        return null;
    }

    $data = json_decode($resp, true);
	
    if (empty($data['Rows'])) {
        echo "No records found for page $page\n";
        return [];
    }

    $rows = $data['Rows'];
    $total = $data['RowCount'] ?? count($rows);
    $totalPages = ceil($total / $pageSize);

    echo "✅ Retrieved " . count($rows) . " records for page $page of $totalPages\n";

    return $rows;
}

/* ==================== GHL search CONTACT ==================== */

function getGhlContact($email)
{
	global $locationId, $conn;

	$tokenData = getValidGhlToken($locationId);
	if (isset($tokenData['error'])) {
		die("GHL Token Error: " . $tokenData['error'] . "\n");
	}
	if(empty($email)){
		return null;
	}
	$ghlToken = $tokenData['token'];
	
    $url = "https://services.leadconnectorhq.com/contacts/?locationId=$locationId&query=" . urlencode($email);

    $curl = curl_init();

    curl_setopt_array($curl, array(
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_ENCODING => '',
        CURLOPT_MAXREDIRS => 10,
        CURLOPT_TIMEOUT => 0,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
        CURLOPT_CUSTOMREQUEST => 'GET',
        CURLOPT_HTTPHEADER => array(
            'Accept: application/json',
            'Version: 2021-07-28',
            'Authorization: Bearer ' .$ghlToken
        ),
    ));

    $response = curl_exec($curl);
    $error = curl_error($curl);

    curl_close($curl);

    if ($error) {
        return "cURL Error: " . $error;
    }
	$decode = json_decode($response, true);
	$contacts = $decode['contacts'] ?? null;
	
	if($contacts && $contacts[0]['id']){
		return $contacts[0]['id'];
	}
	
    return null;
}

/* ==================== GHL SEND CONTACT ==================== */
function sendContactToGHL(array $contact): ?array {
	$statusCode = isset($contact['customer']['Status']) ? (int) trim($contact['customer']['Status']) : 0;
    if (in_array($statusCode, [10, 50, 100])) {
        $statusText = 'Active';
    } elseif (in_array($statusCode, [110, 255])) {
        $statusText = 'Inactive';
    } else {
        $statusText = 'Inactive';
    }

	global $ghlToken, $locationId, $ghlCustomFields, $conn;
	
	$payload = [
		"firstName"   => $contact['Firstname'] ?? $contact['Initials'] ?? '',
		"lastName"    => $contact['Surname'] ?? '',
		"email"       => $contact['Email'] ?? null,
		"phone"       => $contact['Phone'] ?? null,
		"address1"    => $contact['Address1'] ?? '',
		"postalCode"  => $contact['Zipcode'] ?? '',
		"city"        => $contact['City'] ?? '',
		"gender"      => $contact['Gender'] ?? '',
		"locationId"  => $locationId,
		"tags"        => ["MAKS Import"],
		"source"      => "MAKS API",
		"customFields" => [
			[
				"id"    => "xqUrzcd7Kd3hFHgeSDOj", // Card No
				"value" => $contact['card']['CardNo'] ?? ''
			],
			[
				"id"    => "1SBGfoyX9x2evZRDkUes", // Card Name
				"value" => $contact['card']['CardName'] ?? ''
			],
			[
				"id"    => "FkB7eYXyD6EbgCNEarJY", // Transaction (Last Update)
				"value" => $contact['balance']['LastUpdate'] ?? ''
			],
			[
				"id"    => "jjGCIylFiRZpuviU0Mhh", // Currency
				"value" => $contact['balance']['Currency'] ?? ''
			],
			[
				"id"    => "faUYw5zeLU1yEtcT17jI", // Balance
				"value" => $contact['balance']['Balance'] ?? ''
			],
			[
				"id"    => "xYtaguo0Z6zeVa5802RB", 
				"value" => $statusText
			]
		]
	];

    $ch = curl_init('https://services.leadconnectorhq.com/contacts/upsert');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'POST',
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            "Content-Type: application/json",
            "Authorization: Bearer $ghlToken",
            "Accept: application/json",
            "Version: 2021-07-28"
        ],
        CURLOPT_TIMEOUT => 30
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    logApiResponse($conn, json_encode($payload), $resp);

    if ($code !== 200 && $code !== 201) {
        echo "GHL API create error ($code): $resp\n";
        return null;
    }

    $data = json_decode($resp, true);
    if (isset($data['contact']['id'])) {
        echo "Contact Created with ID: " . $data['contact']['id'] . "\n";
    }
    return $data;
}

function updateGHLContact(string $contactId, array $contactData): ?array
{
    global $ghlToken, $locationId, $conn;

    $statusCode = isset($contactData['customer']['Status']) ? (int) trim($contactData['customer']['Status']) : 0;
    if (in_array($statusCode, [10, 50, 100])) {
        $statusText = 'Active';
    } elseif (in_array($statusCode, [110, 255])) {
        $statusText = 'Inactive';
    } else {
        $statusText = 'Inactive';
    }

    $payload = [
        "firstName"   => $contactData['Firstname'] ?? $contactData['Initials'] ?? '',
        "lastName"    => $contactData['Surname'] ?? '',
        "email"       => $contactData['Email'] ?? null,
        "phone"       => $contactData['Phone'] ?? null,
        "address1"    => $contactData['Address1'] ?? '',
        "postalCode"  => $contactData['Zipcode'] ?? '',
        "city"        => $contactData['City'] ?? '',
       // "gender"      => $contactData['Gender'] ?? '',
       // "locationId"  => $locationId,
        "tags"        => ["MAKS Updated"],
        "customFields" => [
            [
                "id"    => "xqUrzcd7Kd3hFHgeSDOj", // Card No
                "value" => $contactData['card']['CardNo'] ?? ''
            ],
            [
                "id"    => "1SBGfoyX9x2evZRDkUes", // Card Name
                "value" => $contactData['card']['CardName'] ?? ''
            ],
            [
                "id"    => "FkB7eYXyD6EbgCNEarJY", // Transaction (Last Update)
                "value" => $contactData['balance']['LastUpdate'] ?? ''
            ],
            [
                "id"    => "jjGCIylFiRZpuviU0Mhh", // Currency
                "value" => $contactData['balance']['Currency'] ?? ''
            ],
            [
                "id"    => "faUYw5zeLU1yEtcT17jI", // Balance
                "value" => $contactData['balance']['Balance'] ?? ''
            ],
            [
                "id"    => "xYtaguo0Z6zeVa5802RB", // Status
                "value" => $statusText
            ]
        ]
    ];

    $url = "https://services.leadconnectorhq.com/contacts/{$contactId}";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'PUT',
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            "Content-Type: application/json",
            "Authorization: Bearer $ghlToken",
            "Accept: application/json",
            "Version: 2021-07-28"
        ],
        CURLOPT_TIMEOUT => 30
    ]);

    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);


    if (function_exists('logApiResponse')) {
        logApiResponse($conn, json_encode($payload), $resp);
    }

    if ($code !== 200 && $code !== 201) {
        echo "GHL Update error ($code): $resp\n";
        return null;
    }

    $data = json_decode($resp, true);
    echo "Contact Updated in GHL | ID: {$contactId}\n";
    return $data;
}

/* ==================== MAIN ==================== */
echo "Logging in...\n";
$session = login();
if (!$session) die("Login failed.\n");

echo "Login OK → $session\nFetching all customers...\n";

$customers = getAllCustomers($session);

if (!$customers) die("Failed to fetch customers.\n");

echo "SUCCESS! " . count($customers) . " customers retrieved.\n";

/* ==================== MANUAL PAGINATION ==================== */
$perPage = 50; // number of customers per page
$total = count($customers);
$totalPages = ceil($total / $perPage);

$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
if ($page < 1) $page = 1;
if ($page > $totalPages) $page = $totalPages;

$start = ($page - 1) * $perPage;
$customers = array_slice($customers, $start, $perPage);

echo "Processing page $page of $totalPages (" . count($customers) . " records)\n";
/* ============================================================ */

foreach ($customers as $i => $c) {
    $cust = $c['customer'] ?? [];
    $card = $c['card'] ?? [];
    $bal  = $c['balance'] ?? [];
	
	$contact_email = $cust['Email'] ?? $cust['NewEmail'] ?? null;
	
	$ghl_conatct_id = getGhlContact($contact_email);
	
	
    $contactData = [
        'Firstname' => $cust['Firstname'] ?? $cust['Initials'] ?? '',
        'Surname'   => $cust['Surname'] ?? '',
        'Email'     => $cust['Email'] ?? $cust['NewEmail'] ?? null,
        'Phone'     => $cust['Phone'] ?? $cust['Mobile'] ?? null,
        'Address1'  => $cust['Address1'] ?? '',
        'Zipcode'   => $cust['Zipcode'] ?? '',
        'City'      => $cust['City'] ?? '',
        'Gender'    => $cust['Gender'] ?? '',
        'card'      => $card,
        'balance'   => $bal,
        'customer'  => $cust
    ];
	
	
    printf("%d. Processing: %s %s ...\n", $i + 1 + $start, $contactData['Firstname'], $contactData['Surname']);
	
	if($ghl_conatct_id){
		
		$update_contact = updateGHLContact($ghl_conatct_id, $contactData);
		
		if($update_contact && $update_contact['contact']){
			echo "Contact ID: {$ghl_conatct_id} Updated sucesfully to GHL. <br> \n";
		}else{
			echo "Error updating contact in GHL. <br> \n ";
			echo json_encode($update_contact);
			echo "<br> \n";
		}
		
		continue;
	}
	
    $res = sendContactToGHL($contactData);
	
    if (is_string($res)) {
        $res = json_decode($res, true);
    }

    if (isset($res['contact']['id'])) {
        $contactId = $res['contact']['id'];
        echo "✅ Added to GHL | Contact ID: {$contactId} <br> \n";
    } else {
        echo "❌ Failed to add contact or no ID returned <br> \n";
        echo "Response: " . print_r($res, true) . " <br> \n";
    }

    usleep(500000); // 0.5 sec delay between each request
}

/* ==================== EXPORT JSON ==================== */
$file = 'maks_customers_' . date('Y-m-d_His') . '.json';
file_put_contents($file, json_encode($customers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "\nExported to: $file\n";
?>
