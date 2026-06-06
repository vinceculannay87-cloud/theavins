<?php
header('Content-Type: application/json; charset=UTF-8');

// Database connection settings.
// Update these values to match your MySQL environment.
$dbHost = '127.0.0.1';
$dbName = 'gallery_db';
$dbUser = 'root';
$dbPass = '';

$uploadDir = __DIR__ . '/uploads/gallery/';
$uploadWebPath = 'uploads/gallery/';

$action = $_GET['action'] ?? $_POST['action'] ?? '';

function respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function getJsonPayload() {
    $input = file_get_contents('php://input');
    if (empty($input)) {
        return [];
    }
    $data = json_decode($input, true);
    return is_array($data) ? $data : [];
}

try {
    $pdo = new PDO("mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4", $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    respond(['error' => 'Database connection failed.'], 500);
}

if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    respond(['error' => 'Unable to create upload directory.'], 500);
}

switch ($action) {
    case 'list':
        $stmt = $pdo->query('SELECT id, image_path AS image, date, description AS desc FROM gallery_memories ORDER BY created_at DESC');
        $memories = $stmt->fetchAll();
        respond(['memories' => $memories]);
        break;

    case 'upload':
        if (empty($_FILES['image']) || !isset($_POST['date']) || !isset($_POST['desc'])) {
            respond(['error' => 'Missing upload data.'], 400);
        }

        $image = $_FILES['image'];
        $date = trim($_POST['date']);
        $desc = trim($_POST['desc']);

        if (empty($date) || empty($desc)) {
            respond(['error' => 'Date and description are required.'], 400);
        }

        if ($image['error'] !== UPLOAD_ERR_OK) {
            respond(['error' => 'Image upload failed.'], 400);
        }

        $imageInfo = @getimagesize($image['tmp_name']);
        if ($imageInfo === false) {
            respond(['error' => 'Uploaded file is not a valid image.'], 400);
        }

        $allowedExt = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($image['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            respond(['error' => 'Unsupported image type.'], 400);
        }

        $filename = sprintf('%s_%s.%s', time(), bin2hex(random_bytes(8)), $ext);
        $targetPath = $uploadDir . $filename;
        if (!move_uploaded_file($image['tmp_name'], $targetPath)) {
            respond(['error' => 'Failed to save the uploaded image.'], 500);
        }

        $stmt = $pdo->prepare('INSERT INTO gallery_memories (image_path, date, description) VALUES (?, ?, ?)');
        $stmt->execute([$uploadWebPath . $filename, $date, $desc]);

        respond(['success' => true]);
        break;

    case 'edit':
        $data = getJsonPayload();
        $id = $data['id'] ?? null;
        $desc = trim($data['desc'] ?? '');

        if (!$id || $desc === '') {
            respond(['error' => 'Invalid edit request.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE gallery_memories SET description = ? WHERE id = ?');
        $stmt->execute([$desc, $id]);
        respond(['success' => true]);
        break;

    case 'delete':
        $data = getJsonPayload();
        $id = $data['id'] ?? null;

        if (!$id) {
            respond(['error' => 'Invalid delete request.'], 400);
        }

        $stmt = $pdo->prepare('SELECT image_path FROM gallery_memories WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) {
            respond(['error' => 'Memory not found.'], 404);
        }

        $imageFile = __DIR__ . '/' . $row['image_path'];
        if (is_file($imageFile)) {
            @unlink($imageFile);
        }

        $stmt = $pdo->prepare('DELETE FROM gallery_memories WHERE id = ?');
        $stmt->execute([$id]);

        respond(['success' => true]);
        break;

    default:
        respond(['error' => 'Invalid action.'], 400);
}
