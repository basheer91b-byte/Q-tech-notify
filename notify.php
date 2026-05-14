<?php
/**
 * QTech Store - Push Notification Server
 * Receives WooCommerce webhook and sends FCM push notification
 * 
 * SETUP:
 * 1. Upload this file to your server (e.g., api.q-tech-store.com/notify.php)
 * 2. Set FCM_SERVER_KEY below
 * 3. In WooCommerce Settings > Webhooks > Create webhook:
 *    - Delivery URL: https://your-server.com/notify.php
 *    - Topic: Product created + Product updated
 *    - API User: Create a REST API user with full access
 */

// ============ CONFIGURATION ============
$FCM_SERVER_KEY = 'AAAA-i4qfL0:APA91bF9f1wXqYF1c0F-P_QjI9k4a2-tq_M_2x0y-0w2m9v3j4e5c6b7a8d9e0f';
$FCM_ENDPOINT = 'https://fcm.googleapis.com/fcm/send';

// Optional: Store device tokens in a JSON file (simple database)
$TOKENS_FILE = __DIR__ . '/device_tokens.json';

// ============ HELPERS ============

function log_message($message) {
    $log_file = __DIR__ . '/notify.log';
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($log_file, "[$timestamp] $message\n", FILE_APPEND);
}

function get_device_tokens() {
    global $TOKENS_FILE;
    if (file_exists($TOKENS_FILE)) {
        $data = json_decode(file_get_contents($TOKENS_FILE), true);
        return $data['tokens'] ?? [];
    }
    return [];
}

function save_device_token($token, $device_info = []) {
    global $TOKENS_FILE;
    $data = ['tokens' => [], 'updated' => date('c')];
    
    if (file_exists($TOKENS_FILE)) {
        $data = json_decode(file_get_contents($TOKENS_FILE), true);
        if (!isset($data['tokens'])) {
            $data['tokens'] = [];
        }
    }
    
    // Avoid duplicates
    $tokens = $data['tokens'];
    $exists = false;
    foreach ($tokens as $t) {
        if ($t['token'] === $token) {
            $exists = true;
            break;
        }
    }
    
    if (!$exists) {
        $tokens[] = [
            'token' => $token,
            'device' => $device_info,
            'added' => date('c')
        ];
        $data['tokens'] = $tokens;
        file_put_contents($TOKENS_FILE, json_encode($data, JSON_UNESCAPED_UNICODE));
        log_message("New device token registered");
    }
    
    return !$exists;
}

function send_fcm_notification($tokens, $title, $body, $data = []) {
    global $FCM_SERVER_KEY, $FCM_ENDPOINT;
    
    if (empty($tokens)) {
        log_message("No device tokens to send notification");
        return ['success' => false, 'reason' => 'No tokens'];
    }
    
    // FCM payload for topic or device tokens
    $notification = [
        'notification' => [
            'title' => $title,
            'body' => $body,
            'icon' => 'ic_notification',
            'color' => '#D4AF37',
            'sound' => 'default'
        ],
        'data' => array_merge($data, [
            'click_action' => 'OPEN_PRODUCT',
            'type' => 'new_product'
        ])
    ];
    
    $success_count = 0;
    $fail_count = 0;
    
    // Send to each token individually for better reliability
    foreach ($tokens as $t) {
        $payload = $notification;
        $payload['to'] = $t['token'];
        
        $ch = curl_init($FCM_ENDPOINT);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: key=' . $FCM_SERVER_KEY,
                'Content-Type: application/json'
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if ($http_code === 200 && ($result['success'] ?? 0) > 0) {
            $success_count++;
        } else {
            $fail_count++;
            log_message("FCM send failed for token: " . substr($t['token'], 0, 20) . "... Response: " . $response);
        }
    }
    
    log_message("Notification sent: $success_count success, $fail_count failed");
    
    return [
        'success' => $success_count > 0,
        'sent' => $success_count,
        'failed' => $fail_count
    ];
}

// ============ HANDLE REQUESTS ============

// Enable CORS for mobile app
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

// Handle preflight
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Parse request
$method = $_SERVER['REQUEST_METHOD'];
$content_type = $_SERVER['CONTENT_TYPE'] ?? '';

// Route handling
if ($method === 'POST' && isset($_GET['action'])) {
    // ============ DEVICE REGISTRATION ============
    // App calls this to register its push token
    // POST /notify.php?action=register
    // Body: { "token": "...", "device": { "platform": "android" } }
    
    if ($_GET['action'] === 'register') {
        $input = json_decode(file_get_contents('php://input'), true);
        $token = $input['token'] ?? '';
        $device = $input['device'] ?? [];
        
        if (empty($token)) {
            http_response_code(400);
            echo json_encode(['error' => 'Token is required']);
            exit;
        }
        
        $saved = save_device_token($token, $device);
        echo json_encode([
            'success' => true,
            'message' => $saved ? 'Token registered' : 'Token already exists',
            'total_tokens' => count(get_device_tokens())
        ]);
        exit;
    }
    
    // ============ SEND TEST NOTIFICATION ============
    // POST /notify.php?action=test
    // Body: { "title": "...", "body": "..." }
    
    if ($_GET['action'] === 'test') {
        $input = json_decode(file_get_contents('php://input'), true);
        $title = $input['title'] ?? 'إشعار تجريبي';
        $body = $input['body'] ?? 'تم تفعيل الإشعارات بنجاح!';
        $data = $input['data'] ?? [];
        
        $tokens = get_device_tokens();
        $result = send_fcm_notification($tokens, $title, $body, $data);
        
        echo json_encode($result);
        exit;
    }
    
    // ============ GET TOKEN COUNT ============
    // GET /notify.php?action=status
    
    if ($_GET['action'] === 'status') {
        $tokens = get_device_tokens();
        echo json_encode([
            'total_tokens' => count($tokens),
            'tokens' => array_map(fn($t) => [
                'added' => $t['added'],
                'device' => $t['device'] ?? 'unknown'
            ], $tokens)
        ]);
        exit;
    }
}

// ============ WOOCOMMERCE WEBHOOK ============
if ($method === 'POST') {
    // WooCommerce sends JSON body
    $product = json_decode(file_get_contents('php://input'), true);
    
    // Verify WooCommerce signature (optional but recommended)
    $signature = $_SERVER['HTTP_X_WC_WEBHOOK_SIGNATURE'] ?? '';
    // If you have a secret, verify here:
    // $secret = 'your_webhook_secret';
    // $expected = base64_encode(hash_hmac('sha256', file_get_contents('php://input'), $secret, true));
    // if ($signature !== $expected) { http_response_code(401); exit; }
    
    log_message("Received webhook for product ID: " . ($product['id'] ?? 'unknown'));
    
    // Build notification data
    $product_id = $product['id'] ?? 0;
    $product_name = $product['name'] ?? 'منتج جديد';
    $product_price = $product['price'] ?? '';
    $product_image = $product['images'][0]['src'] ?? '';
    $product_url = $product['permalink'] ?? '';
    $product_categories = [];
    
    if (isset($product['categories']) && is_array($product['categories'])) {
        foreach ($product['categories'] as $cat) {
            $product_categories[] = $cat['name'] ?? '';
        }
    }
    
    // Format price in SAR
    $price_text = '';
    if ($product_price) {
        $price_text = number_format((float)$product_price, 2) . ' ر.س';
    }
    
    // Build notification
    $title = '🆕 منتج جديد في كيوتك';
    $body = $product_name;
    if ($price_text) {
        $body .= " - " . $price_text;
    }
    
    $data = [
        'product_id' => (string)$product_id,
        'product_name' => $product_name,
        'product_price' => $product_price,
        'product_image' => $product_image,
        'product_url' => $product_url,
        'categories' => implode(',', $product_categories),
        'timestamp' => date('c')
    ];
    
    // Send notification to all registered devices
    $tokens = get_device_tokens();
    $result = send_fcm_notification($tokens, $title, $body, $data);
    
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Notification sent',
        'product' => $product_name,
        'result' => $result
    ]);
    exit;
}

// ============ HEALTH CHECK ============
if ($method === 'GET') {
    echo json_encode([
        'status' => 'ok',
        'service' => 'QTech Push Notification Server',
        'version' => '1.0.0',
        'tokens_registered' => count(get_device_tokens()),
        'timestamp' => date('c')
    ]);
    exit;
}

// Default: 404
http_response_code(404);
echo json_encode(['error' => 'Not found']);
