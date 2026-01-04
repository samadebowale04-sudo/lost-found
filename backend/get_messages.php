<?php
session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['messages' => []]);
    exit;
}

$user_id = $_SESSION['user']['id'];
$conversation_id = $_GET['conversation_id'] ?? '';

if (empty($conversation_id)) {
    echo json_encode(['messages' => []]);
    exit;
}

$db = new SQLite3('../database.db');

// Verify user is part of this conversation
$check = $db->querySingle("SELECT id FROM conversations WHERE id = '{$conversation_id}' AND (user1_id = '{$user_id}' OR user2_id = '{$user_id}')");

if (!$check) {
    echo json_encode(['messages' => []]);
    exit;
}

// Get messages
$query = "SELECT m.*, u.fullname as sender_name, u.id as sender_id
          FROM messages m
          JOIN users u ON m.sender_id = u.id
          WHERE m.conversation_id = :conversation_id
          ORDER BY m.created_at ASC";

$stmt = $db->prepare($query);
$stmt->bindValue(':conversation_id', $conversation_id, SQLITE3_TEXT);
$result = $stmt->execute();

$messages = [];
while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
    $messages[] = [
        'id' => $row['id'],
        'sender_id' => $row['sender_id'],
        'sender_name' => $row['sender_name'],
        'message' => htmlspecialchars($row['message']),
        'created_at' => $row['created_at'],
        'is_read' => $row['is_read'],
        'is_own' => ($row['sender_id'] == $user_id)
    ];
}

// Mark messages as read
$db->exec("UPDATE messages SET is_read = 1 WHERE conversation_id = '{$conversation_id}' AND recipient_id = '{$user_id}'");

// Reset unread count for this user
if (strpos($conversation_id, $user_id . '_') === 0) {
    $db->exec("UPDATE conversations SET unread_count_user1 = 0 WHERE id = '{$conversation_id}'");
} else {
    $db->exec("UPDATE conversations SET unread_count_user2 = 0 WHERE id = '{$conversation_id}'");
}

echo json_encode(['messages' => $messages]);
$db->close();
?>