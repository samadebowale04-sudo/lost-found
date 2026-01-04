<?php
session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = new SQLite3('../database.db');
    
    $sender_id = $_SESSION['user']['id'];
    $recipient_id = $_POST['recipient_id'] ?? '';
    $item_id = $_POST['item_id'] ?? 0;
    $message = trim($_POST['message'] ?? '');
    
    if (empty($recipient_id) || empty($message)) {
        echo json_encode(['success' => false, 'message' => 'Missing required fields']);
        exit;
    }
    
    // Generate conversation ID (sorted user IDs to ensure uniqueness)
    $user_ids = [$sender_id, $recipient_id];
    sort($user_ids);
    $conversation_id = implode('_', $user_ids) . '_' . $item_id;
    
    try {
        // Check if conversation exists
        $conversation_exists = $db->querySingle("SELECT id FROM conversations WHERE id = '{$conversation_id}'");
        
        if (!$conversation_exists) {
            // Create new conversation
            $stmt = $db->prepare("INSERT INTO conversations (id, user1_id, user2_id, item_id, last_message, last_message_at) 
                                 VALUES (:id, :user1_id, :user2_id, :item_id, :last_message, CURRENT_TIMESTAMP)");
            
            $stmt->bindValue(':id', $conversation_id, SQLITE3_TEXT);
            $stmt->bindValue(':user1_id', $user_ids[0], SQLITE3_TEXT);
            $stmt->bindValue(':user2_id', $user_ids[1], SQLITE3_TEXT);
            $stmt->bindValue(':item_id', $item_id, SQLITE3_INTEGER);
            $stmt->bindValue(':last_message', $message, SQLITE3_TEXT);
            $stmt->execute();
        } else {
            // Update conversation
            $db->exec("UPDATE conversations SET 
                      last_message = '{$message}',
                      last_message_at = CURRENT_TIMESTAMP
                      WHERE id = '{$conversation_id}'");
        }
        
        // Insert message
        $stmt = $db->prepare("INSERT INTO messages (conversation_id, sender_id, recipient_id, item_id, message, is_read) 
                             VALUES (:conversation_id, :sender_id, :recipient_id, :item_id, :message, 0)");
        
        $stmt->bindValue(':conversation_id', $conversation_id, SQLITE3_TEXT);
        $stmt->bindValue(':sender_id', $sender_id, SQLITE3_TEXT);
        $stmt->bindValue(':recipient_id', $recipient_id, SQLITE3_TEXT);
        $stmt->bindValue(':item_id', $item_id, SQLITE3_INTEGER);
        $stmt->bindValue(':message', $message, SQLITE3_TEXT);
        
        if ($stmt->execute()) {
            // Update unread count for recipient
            if ($recipient_id == $user_ids[0]) {
                $db->exec("UPDATE conversations SET unread_count_user1 = unread_count_user1 + 1 WHERE id = '{$conversation_id}'");
            } else {
                $db->exec("UPDATE conversations SET unread_count_user2 = unread_count_user2 + 1 WHERE id = '{$conversation_id}'");
            }
            
            echo json_encode(['success' => true, 'message_id' => $db->lastInsertRowID()]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Failed to send message']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    
    $db->close();
}
?>