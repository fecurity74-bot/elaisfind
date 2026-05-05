<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

session_start();
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// --- Group Room Logic ---
if ($action === 'create_room') {
    $room_id = bin2hex(random_bytes(8));
    $name = strip_tags($_POST['name'] ?? 'Group Call');
    $pdo->prepare("INSERT INTO call_rooms (id, host_id, name) VALUES (?, ?, ?)")->execute([$room_id, $user_id, $name]);
    $pdo->prepare("INSERT INTO call_participants (room_id, user_id) VALUES (?, ?)")->execute([$room_id, $user_id]);
    echo json_encode(['success' => true, 'room_id' => $room_id]);
    exit;
}

if ($action === 'join_room') {
    $room_id = $_POST['room_id'];
    $pdo->prepare("INSERT IGNORE INTO call_participants (room_id, user_id) VALUES (?, ?)")->execute([$room_id, $user_id]);
    $pdo->prepare("UPDATE call_participants SET last_ping = CURRENT_TIMESTAMP WHERE room_id = ? AND user_id = ?")->execute([$room_id, $user_id]);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'leave_room') {
    $room_id = $_POST['room_id'];
    $pdo->prepare("DELETE FROM call_participants WHERE room_id = ? AND user_id = ?")->execute([$room_id, $user_id]);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'ping_room') {
    $room_id = $_POST['room_id'];
    
    // Check if room still active
    $room = $pdo->prepare("SELECT id FROM call_rooms WHERE id = ?");
    $room->execute([$room_id]);
    if (!$room->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Room closed']);
        exit;
    }

    // Update ping
    $pdo->prepare("UPDATE call_participants SET last_ping = CURRENT_TIMESTAMP WHERE room_id = ? AND user_id = ?")->execute([$room_id, $user_id]);
    
    // Cleanup stale participants (no ping in 15 seconds)
    $pdo->prepare("DELETE FROM call_participants WHERE room_id = ? AND last_ping < NOW() - INTERVAL 15 SECOND")->execute([$room_id]);
    
    // Get current participants
    $stmt = $pdo->prepare("SELECT user_id FROM call_participants WHERE room_id = ? AND user_id != ?");
    $stmt->execute([$room_id, $user_id]);
    $participants = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    echo json_encode(['success' => true, 'participants' => $participants]);
    exit;
}

// --- Standard Signaling Logic ---
if ($action === 'send') {
    $receiver_id = (int)$_POST['receiver_id'];
    $type = $_POST['type'];
    $data = $_POST['data']; // JSON string
    
    $stmt = $pdo->prepare("INSERT INTO webrtc_signaling (sender_id, receiver_id, type, data) VALUES (?, ?, ?, ?)");
    $stmt->execute([$user_id, $receiver_id, $type, $data]);
    
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'poll') {
    // Cleanup old signals (1 min TTL)
    $pdo->prepare("DELETE FROM webrtc_signaling WHERE created_at < NOW() - INTERVAL 1 MINUTE")->execute();

    $peer_id = (int)($_GET['peer_id'] ?? 0);
    
    // Fetch unread signals to us.
    if ($peer_id > 0) {
        $stmt = $pdo->prepare("SELECT * FROM webrtc_signaling WHERE receiver_id = ? AND sender_id = ? AND is_read = 0 ORDER BY id ASC");
        $stmt->execute([$user_id, $peer_id]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM webrtc_signaling WHERE receiver_id = ? AND is_read = 0 ORDER BY id ASC");
        $stmt->execute([$user_id]);
    }
    $signals = $stmt->fetchAll();
    
    if (count($signals) > 0) {
        $ids = array_column($signals, 'id');
        $placeholders = str_repeat('?,', count($ids) - 1) . '?';
        $updateStmt = $pdo->prepare("UPDATE webrtc_signaling SET is_read = 1 WHERE id IN ($placeholders)");
        $updateStmt->execute($ids);
    }
    
    echo json_encode(['success' => true, 'signals' => $signals]);
    exit;
}

echo json_encode(['success' => false, 'error' => 'Invalid action']);
?>