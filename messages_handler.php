<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

// Auto-create table if not exists
$pdo->exec("CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    team_id INT DEFAULT NULL,
    content TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL
)");

try {
    $pdo->exec("ALTER TABLE messages ADD COLUMN image VARCHAR(255) DEFAULT NULL AFTER content");
    $pdo->exec("ALTER TABLE messages ADD COLUMN audio VARCHAR(255) DEFAULT NULL AFTER image");
    $pdo->exec("ALTER TABLE messages ADD COLUMN transcription TEXT DEFAULT NULL AFTER audio");
} catch (PDOException $e) {}

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'send') {
    $receiver_id = (int)($_POST['receiver_id'] ?? 0);
    $team_id = isset($_POST['team_id']) && $_POST['team_id'] !== '' ? (int)$_POST['team_id'] : null;
    $content = trim(strip_tags($_POST['content'] ?? ''));
    $transcription = trim(strip_tags($_POST['transcription'] ?? ''));

    $image_path = null;
    $audio_path = null;

    $upload_dir = 'assets/uploads/';
    if (!file_exists($upload_dir)) mkdir($upload_dir, 0777, true);

    if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
        $image_path = $upload_dir . uniqid('img_') . '.' . $ext;
        move_uploaded_file($_FILES['image']['tmp_name'], $image_path);
    }

    if (isset($_FILES['audio']) && $_FILES['audio']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['audio']['name'], PATHINFO_EXTENSION) ?: 'webm';
        $audio_path = $upload_dir . uniqid('aud_') . '.' . $ext;
        move_uploaded_file($_FILES['audio']['tmp_name'], $audio_path);
    }

    if (empty($content) && !$image_path && !$audio_path) {
        echo json_encode(['success' => false, 'error' => 'Message cannot be empty']);
        exit;
    }

    if ($receiver_id === $user_id) {
        echo json_encode(['success' => false, 'error' => 'You cannot message yourself']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, team_id, content, image, audio, transcription) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $receiver_id, $team_id, $content, $image_path, $audio_path, $transcription]);
        echo json_encode(['success' => true]);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => 'Database error']);
    }
} elseif ($action === 'get_conversations') {
    // Get list of people the user has chatted with
    $stmt = $pdo->prepare("
        SELECT 
            u.id, u.username, u.avatar, 
            m.content as last_message, m.created_at, m.is_read, m.sender_id,
            t.name as team_name
        FROM messages m
        JOIN users u ON (u.id = m.sender_id OR u.id = m.receiver_id) AND u.id != ?
        LEFT JOIN teams t ON m.team_id = t.id
        WHERE m.id IN (
            SELECT MAX(id) FROM messages 
            WHERE sender_id = ? OR receiver_id = ? 
            GROUP BY IF(sender_id = ?, receiver_id, sender_id)
        )
        ORDER BY m.created_at DESC
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id]);
    echo json_encode(['success' => true, 'conversations' => $stmt->fetchAll()]);
} elseif ($action === 'get_messages') {
    $contact_id = (int)($_GET['contact_id'] ?? 0);
    
    // Mark as read
    $stmt = $pdo->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ?");
    $stmt->execute([$contact_id, $user_id]);

    $stmt = $pdo->prepare("
        SELECT m.*, u.username as sender_name, u.avatar as sender_avatar
        FROM messages m
        JOIN users u ON m.sender_id = u.id
        WHERE (m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?)
        ORDER BY m.created_at ASC
    ");
    $stmt->execute([$user_id, $contact_id, $contact_id, $user_id]);
    echo json_encode(['success' => true, 'messages' => $stmt->fetchAll()]);
}
