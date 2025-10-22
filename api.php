<?php
session_start();

// Set error reporting
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Set headers
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$dataDir = __DIR__ . '/data/';

// Pastikan direktori data ada
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}

$method = $_SERVER['REQUEST_METHOD'];

// Get input and handle JSON errors
$rawInput = file_get_contents('php://input');
$input = null;

if (!empty($rawInput)) {
    $input = json_decode($rawInput, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        http_response_code(400);
        echo json_encode([
            'success' => false, 
            'error' => 'Invalid JSON: ' . json_last_error_msg()
        ]);
        exit;
    }
}

function sanitizeFilename($filename) {
    $filename = preg_replace('/[^a-zA-Z0-9\-_\.]/', '_', $filename);
    if (!preg_match('/\.md$/', $filename)) {
        $filename .= '.md';
    }
    return $filename;
}

function sendJsonResponse($data, $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function saveFileMetadata($filename, $metadata) {
    global $dataDir;
    $metadataFile = $dataDir . '.metadata.json';
    
    // Load existing metadata
    $allMetadata = [];
    if (file_exists($metadataFile)) {
        $allMetadata = json_decode(file_get_contents($metadataFile), true) ?: [];
    }
    
    // Update metadata for this file
    $allMetadata[$filename] = array_merge($allMetadata[$filename] ?? [], $metadata);
    
    // Save back to file
    file_put_contents($metadataFile, json_encode($allMetadata, JSON_PRETTY_PRINT));
}

function isLoggedIn() {
    return isset($_SESSION['user']);
}

function requireAuth() {
    if (!isLoggedIn()) {
        sendJsonResponse([
            'success' => false,
            'error' => 'Authentication required',
            'code' => 'AUTH_REQUIRED'
        ], 401);
    }
}

function getFileList($userRole = null) {
    global $dataDir;
    $files = [];
    $scan = glob($dataDir . '*.md');
    $metadataFile = $dataDir . '.metadata.json';
    
    // Load metadata
    $metadata = [];
    if (file_exists($metadataFile)) {
        $metadata = json_decode(file_get_contents($metadataFile), true) ?: [];
    }
    
    foreach ($scan as $file) {
        $filename = basename($file);
        $fileMeta = $metadata[$filename] ?? [];
        
        // Default visibility is true (guest can see)
        $isGuestVisible = $fileMeta['guest_visible'] ?? true;
        
        // Filter files based on user role
        if ($userRole === 'guest' && !$isGuestVisible) {
            continue; // Skip this file for guest users
        }
        
        $files[$filename] = [
            'name' => $filename,
            'size' => filesize($file),
            'modified' => filemtime($file),
            'content' => file_get_contents($file),
            'guest_visible' => $isGuestVisible
        ];
    }
    
    // Jika tidak ada file, buat file welcome default
    if (empty($files)) {
        $welcomeContent = "# Selamat Datang di Markdown Editor

## Ini adalah contoh dokumen Markdown

Anda dapat menulis **teks tebal** atau *teks miring* dengan mudah.

### Daftar yang dapat dilakukan:
- Menulis teks dengan format
- Membuat daftar
- Menyisipkan kode `console.log(\"Hello World\")`
- Membuat tabel
- Dan masih banyak lagi...

### Contoh kode:
```javascript
function helloWorld() {
    console.log(\"Halo, dunia!\");
}
```

### Contoh tabel:
| Kolom 1 | Kolom 2 | Kolom 3 |
|---------|---------|---------|
| Data 1  | Data 2  | Data 3  |
| Data 4  | Data 5  | Data 6  |

> **Catatan:** Ini adalah blockquote untuk menampilkan kutipan atau catatan penting.

---

### Link dan Gambar:
- [Link ke Google](https://www.google.com)

### Daftar Terurut:
1. Item pertama
2. Item kedua
3. Item ketiga
   - Sub item 1
   - Sub item 2";
        
        file_put_contents($dataDir . 'welcome.md', $welcomeContent);
        $files['welcome.md'] = [
            'name' => 'welcome.md',
            'size' => strlen($welcomeContent),
            'modified' => time(),
            'content' => $welcomeContent
        ];
    }
    
    return $files;
}

try {
    switch ($method) {
        case 'GET':
            if (isset($_GET['file'])) {
                $filename = sanitizeFilename($_GET['file']);
                $filepath = $dataDir . $filename;
                
                if (file_exists($filepath)) {
                    sendJsonResponse([
                        'success' => true,
                        'content' => file_get_contents($filepath),
                        'filename' => $filename
                    ]);
                } else {
                    sendJsonResponse(['success' => false, 'error' => 'File not found'], 404);
                }
            } else {
                // Determine user role for filtering
                $userRole = isset($_SESSION['user']) && $_SESSION['role'] === 'admin' ? 'admin' : 'guest';
                sendJsonResponse([
                    'success' => true,
                    'files' => getFileList($userRole)
                ]);
            }
            break;
        
        case 'POST':
            requireAuth(); // Require authentication for creating files
            
            // Check if this is a metadata update
            if (isset($input['action']) && $input['action'] === 'update_metadata') {
                if (isset($input['filename']) && isset($input['metadata'])) {
                    $filename = sanitizeFilename($input['filename']);
                    $filepath = $dataDir . $filename;
                    
                    if (file_exists($filepath)) {
                        saveFileMetadata($filename, $input['metadata']);
                        sendJsonResponse([
                            'success' => true,
                            'message' => 'File metadata updated successfully',
                            'filename' => $filename
                        ]);
                    } else {
                        sendJsonResponse(['success' => false, 'error' => 'File not found'], 404);
                    }
                } else {
                    sendJsonResponse(['success' => false, 'error' => 'Missing filename or metadata'], 400);
                }
            }
            // Regular file creation
            else if (isset($input['filename']) && isset($input['content'])) {
                $filename = sanitizeFilename($input['filename']);
                $filepath = $dataDir . $filename;
                
                if (file_exists($filepath)) {
                    sendJsonResponse(['success' => false, 'error' => 'File already exists'], 400);
                } else {
                    file_put_contents($filepath, $input['content']);
                    sendJsonResponse([
                        'success' => true,
                        'message' => 'File created successfully',
                        'filename' => $filename
                    ]);
                }
            } else {
                sendJsonResponse(['success' => false, 'error' => 'Missing filename or content'], 400);
            }
            break;
        
        case 'PUT':
            requireAuth(); // Require authentication for updating files
            if (isset($input['filename']) && isset($input['content'])) {
                $filename = sanitizeFilename($input['filename']);
                $filepath = $dataDir . $filename;
                
                file_put_contents($filepath, $input['content']);
                sendJsonResponse([
                    'success' => true,
                    'message' => 'File updated successfully',
                    'filename' => $filename
                ]);
            } else {
                sendJsonResponse(['success' => false, 'error' => 'Missing filename or content'], 400);
            }
            break;
        
        case 'DELETE':
            requireAuth(); // Require authentication for deleting files
            if (isset($input['filename'])) {
                $filename = sanitizeFilename($input['filename']);
                $filepath = $dataDir . $filename;
                
                if (file_exists($filepath)) {
                    unlink($filepath);
                    sendJsonResponse([
                        'success' => true,
                        'message' => 'File deleted successfully'
                    ]);
                } else {
                    sendJsonResponse(['success' => false, 'error' => 'File not found'], 404);
                }
            } else {
                sendJsonResponse(['success' => false, 'error' => 'Missing filename'], 400);
            }
            break;
        
        default:
            sendJsonResponse(['success' => false, 'error' => 'Method not allowed'], 405);
            break;
    }
} catch (Exception $e) {
    error_log('API Error: ' . $e->getMessage());
    sendJsonResponse([
        'success' => false,
        'error' => 'Internal server error: ' . $e->getMessage()
    ], 500);
}
?>