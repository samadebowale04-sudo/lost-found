<?php
session_start();

// For testing - remove this in production
header('Content-Type: application/json');

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'error' => 'Not authenticated', 'conversations' => []]);
    exit;
}

$user_id = $_SESSION['user']['id'];
$db = new SQLite3('../database.db');

try {
    $query = "SELECT c.*, 
              CASE 
                WHEN c.user1_id = :user_id THEN u2.fullname
                ELSE u1.fullname
              END as other_user_name,
              CASE 
                WHEN c.user1_id = :user_id THEN c.unread_count_user1
                ELSE c.unread_count_user2
              END as unread_count,
              i.name as item_name,
              i.type as item_type
              FROM conversations c
              LEFT JOIN users u1 ON c.user1_id = u1.id
              LEFT JOIN users u2 ON c.user2_id = u2.id
              LEFT JOIN items i ON c.item_id = i.id
              WHERE c.user1_id = :user_id OR c.user2_id = :user_id
              ORDER BY c.last_message_at DESC";

    $stmt = $db->prepare($query);
    if (!$stmt) {
        throw new Exception("Failed to prepare statement: " . $db->lastErrorMsg());
    }
    
    $stmt->bindValue(':user_id', $user_id, SQLITE3_TEXT);
    $result = $stmt->execute();
    
    if (!$result) {
        throw new Exception("Failed to execute query: " . $db->lastErrorMsg());
    }

    $conversations = [];
    while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
        // Determine the other user's ID
        $other_user_id = ($row['user1_id'] == $user_id) ? $row['user2_id'] : $row['user1_id'];
        
        $conversations[] = [
            'id' => $row['id'] ?? '',
            'other_user_id' => $other_user_id,
            'other_user_name' => $row['other_user_name'] ?? 'Unknown User',
            'item_id' => $row['item_id'] ?? 0,
            'item_name' => $row['item_name'] ?? 'Unknown Item',
            'item_type' => $row['item_type'] ?? 'lost',
            'last_message' => $row['last_message'] ?? 'No messages yet',
            'last_message_at' => $row['last_message_at'] ?? date('Y-m-d H:i:s'),
            'unread_count' => $row['unread_count'] ?? 0
        ];
    }
    
    echo json_encode([
        'success' => true,
        'conversations' => $conversations,
        'user_id' => $user_id, // For debugging
        'count' => count($conversations)
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'conversations' => [],
        'user_id' => $user_id
    ]);
}

$db->close();
?>