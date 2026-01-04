<?php
session_start();

if (!isset($_SESSION['user'])) {
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = new SQLite3('../database.db');
    
    $user_id = $_SESSION['user']['id'];
    $item_id = $_POST['item_id'] ?? 0;
    $resolution_notes = $_POST['resolution_notes'] ?? '';
    
    if (empty($item_id)) {
        echo json_encode(['success' => false, 'message' => 'Missing item ID']);
        exit;
    }
    
    // Check if user owns the item
    $item = $db->querySingle("SELECT * FROM items WHERE id = {$item_id} AND user_id = '{$user_id}'", true);
    
    if (!$item) {
        echo json_encode(['success' => false, 'message' => 'Item not found or not authorized']);
        exit;
    }
    
    // Check if item is already resolved
    if ($item['status'] == 'resolved') {
        echo json_encode(['success' => false, 'message' => 'Item is already resolved']);
        exit;
    }
    
    // Update item status
    $stmt = $db->prepare("UPDATE items SET 
                         status = 'resolved',
                         resolution_notes = :resolution_notes,
                         resolved_by = :resolved_by,
                         resolved_at = CURRENT_TIMESTAMP
                         WHERE id = :item_id");
    
    $stmt->bindValue(':resolution_notes', $resolution_notes, SQLITE3_TEXT);
    $stmt->bindValue(':resolved_by', $user_id, SQLITE3_TEXT);
    $stmt->bindValue(':item_id', $item_id, SQLITE3_INTEGER);
    
    if ($stmt->execute()) {
        // If this is a match, update the match status
        if (isset($_POST['match_id'])) {
            $match_id = $_POST['match_id'];
            $db->exec("UPDATE item_matches SET status = 'resolved' WHERE id = {$match_id}");
        }
        
        echo json_encode(['success' => true, 'message' => 'Item marked as resolved']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update item']);
    }
    
    $db->close();
}
?>