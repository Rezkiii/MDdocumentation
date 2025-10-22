<?php
session_start();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Check authentication
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'error' => 'Authentication required',
        'code' => 'AUTH_REQUIRED'
    ]);
    exit;
}

$dataDir = __DIR__ . '/data/';
$input = json_decode(file_get_contents('php://input'), true);

function sanitizeFilename($filename) {
    $filename = preg_replace('/[^a-zA-Z0-9\-_\.]/', '', $filename);
    if (!preg_match('/\.md$/', $filename)) {
        $filename .= '.md';
    }
    return $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($input['oldName']) && isset($input['newName'])) {
        $oldName = sanitizeFilename($input['oldName']);
        $newName = sanitizeFilename($input['newName']);
        
        $oldPath = $dataDir . $oldName;
        $newPath = $dataDir . $newName;
        
        if (!file_exists($oldPath)) {
            echo json_encode(['success' => false, 'error' => 'Original file not found']);
            exit;
        }
        
        if (file_exists($newPath)) {
            echo json_encode(['success' => false, 'error' => 'File with new name already exists']);
            exit;
        }
        
        if (rename($oldPath, $newPath)) {
            echo json_encode([
                'success' => true,
                'message' => 'File renamed successfully',
                'oldName' => $oldName,
                'newName' => $newName
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Failed to rename file']);
        }
    } else {
        echo json_encode(['success' => false, 'error' => 'Missing old name or new name']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
}
?>