<?php
// Configure session settings
ini_set('session.cookie_lifetime', 3600); // 1 hour
ini_set('session.gc_maxlifetime', 3600);
ini_set('session.cookie_httponly', 1);
session_start();

// Set headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

// Default credentials (dalam aplikasi nyata, gunakan database dan hash password)
$users = [
    'admin' => 'adminsatuduatiga'
];

function sendJsonResponse($data, $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    switch ($method) {
        case 'GET':
            // Check login status
            if (isset($_GET['action']) && $_GET['action'] === 'check') {
                sendJsonResponse([
                    'success' => true,
                    'logged_in' => isset($_SESSION['user']),
                    'user' => $_SESSION['user'] ?? null,
                    'role' => $_SESSION['role'] ?? null
                ]);
            }
            break;
        
        case 'POST':
            $input = json_decode(file_get_contents('php://input'), true);
            
            if (isset($input['action'])) {
                switch ($input['action']) {
                    case 'login':
                        if (isset($input['username']) && isset($input['password'])) {
                            $username = $input['username'];
                            $password = $input['password'];
                            
                            if (isset($users[$username]) && $users[$username] === $password && $username === 'admin') {
                                $_SESSION['user'] = $username;
                                $_SESSION['role'] = 'admin';
                                $_SESSION['login_time'] = time();
                                
                                sendJsonResponse([
                                    'success' => true,
                                    'message' => 'Login successful',
                                    'user' => $username,
                                    'role' => 'admin'
                                ]);
                            } else {
                                sendJsonResponse([
                                    'success' => false,
                                    'error' => 'Invalid admin credentials'
                                ], 401);
                            }
                        } else {
                            sendJsonResponse([
                                'success' => false,
                                'error' => 'Username and password required'
                            ], 400);
                        }
                        break;
                    
                    case 'logout':
                        session_destroy();
                        sendJsonResponse([
                            'success' => true,
                            'message' => 'Logout successful'
                        ]);
                        break;
                    
                    default:
                        sendJsonResponse([
                            'success' => false,
                            'error' => 'Unknown action'
                        ], 400);
                        break;
                }
            } else {
                sendJsonResponse([
                    'success' => false,
                    'error' => 'Action required'
                ], 400);
            }
            break;
        
        default:
            sendJsonResponse([
                'success' => false,
                'error' => 'Method not allowed'
            ], 405);
            break;
    }
} catch (Exception $e) {
    error_log('Auth Error: ' . $e->getMessage());
    sendJsonResponse([
        'success' => false,
        'error' => 'Internal server error: ' . $e->getMessage()
    ], 500);
}
?>