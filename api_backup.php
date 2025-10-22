<?php
// Set error reporting to catch any issues
error_reporting(E_ALL);
ini_set('display_errors', 0); // Don't display errors in output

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
    // Hapus karakter yang tidak aman dan pastikan ekstensi .md
    $filename = preg_replace('/[^a-zA-Z0-9\-_\.]/', '_', $filename);
    if (!preg_match('/\.md$/', $filename)) {
        $filename .= '.md';
    }
    return $filename;
}

function sendJsonResponse($data, $httpCode = 200) {
    http_response_code($httpCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function getFileList() {
    global $dataDir;
    $files = [];
    $scan = glob($dataDir . '*.md');
    
    foreach ($scan as $file) {
        $filename = basename($file);
        $files[$filename] = [
            'name' => $filename,
            'size' => filesize($file),
            'modified' => filemtime($file),
            'content' => file_get_contents($file)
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
- ![Placeholder Image](https://via.placeholder.com/300x200/3498db/white?text=Sample+Image)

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
            // Ambil daftar file atau konten file tertentu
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
                // Ambil daftar semua file
                sendJsonResponse([
                    'success' => true,
                    'files' => getFileList()
                ]);
            }
            break;
    
    case 'POST':
        // Buat file baru
        if (isset($input['filename']) && isset($input['content'])) {
            $filename = sanitizeFilename($input['filename']);
            $filepath = $dataDir . $filename;
            
            if (file_exists($filepath)) {
                echo json_encode(['success' => false, 'error' => 'File already exists']);
            } else {
                file_put_contents($filepath, $input['content']);
                echo json_encode([
                    'success' => true,
                    'message' => 'File created successfully',
                    'filename' => $filename
                ]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Missing filename or content']);
        }
        break;
    
    case 'PUT':
        // Update file yang sudah ada
        if (isset($input['filename']) && isset($input['content'])) {
            $filename = sanitizeFilename($input['filename']);
            $filepath = $dataDir . $filename;
            
            file_put_contents($filepath, $input['content']);
            echo json_encode([
                'success' => true,
                'message' => 'File updated successfully',
                'filename' => $filename
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => 'Missing filename or content']);
        }
        break;
    
    case 'DELETE':
        // Hapus file
        if (isset($input['filename'])) {
            $filename = sanitizeFilename($input['filename']);
            $filepath = $dataDir . $filename;
            
            if (file_exists($filepath)) {
                unlink($filepath);
                echo json_encode([
                    'success' => true,
                    'message' => 'File deleted successfully'
                ]);
            } else {
                echo json_encode(['success' => false, 'error' => 'File not found']);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Missing filename']);
        }
        break;
    
    default:
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
        break;
}
?>