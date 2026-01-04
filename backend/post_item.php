<?php
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: ../index.html");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = new SQLite3('../database.db');
    
    $user_id = $_SESSION['user']['id'];
    $type = $_POST['type'] ?? '';
    $name = $_POST['name'] ?? '';
    $category = $_POST['category'] ?? '';
    $location = $_POST['location'] ?? '';
    $date = $_POST['date'] ?? '';
    $description = $_POST['description'] ?? '';
    $contact = $_POST['contact'] ?? '';
    $status = 'active';
    
    // Validate required fields
    if (empty($type) || empty($name) || empty($category) || empty($location) || empty($date) || empty($description) || empty($contact)) {
        header("Location: ../dashboard.php?error=2");
        exit;
    }
    
    // Handle image upload
    $image_path = '';
    if (isset($_FILES['image']) && $_FILES['image']['error'] == 0) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
        $file_type = $_FILES['image']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            $upload_dir = '../uploads/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
            $file_name = uniqid() . '_' . time() . '.' . $file_ext;
            $target_path = $upload_dir . $file_name;
            
            if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
                $image_path = 'uploads/' . $file_name;
            }
        }
    }
    
    // Insert item with proper error handling
    try {
        // First, ensure the items table has all required columns
        ensureItemsTableStructure($db);
        
        $stmt = $db->prepare("INSERT INTO items (user_id, type, name, category, location, date, description, contact, image_path, status) 
                             VALUES (:user_id, :type, :name, :category, :location, :date, :description, :contact, :image_path, :status)");
        
        if ($stmt === false) {
            throw new Exception("Failed to prepare SQL statement");
        }
        
        $stmt->bindValue(':user_id', $user_id, SQLITE3_TEXT);
        $stmt->bindValue(':type', $type, SQLITE3_TEXT);
        $stmt->bindValue(':name', $name, SQLITE3_TEXT);
        $stmt->bindValue(':category', $category, SQLITE3_TEXT);
        $stmt->bindValue(':location', $location, SQLITE3_TEXT);
        $stmt->bindValue(':date', $date, SQLITE3_TEXT);
        $stmt->bindValue(':description', $description, SQLITE3_TEXT);
        $stmt->bindValue(':contact', $contact, SQLITE3_TEXT);
        $stmt->bindValue(':image_path', $image_path, SQLITE3_TEXT);
        $stmt->bindValue(':status', $status, SQLITE3_TEXT);
        
        $result = $stmt->execute();
        
        if ($result) {
            // Get the ID of the inserted item
            $item_id = $db->lastInsertRowID();
            
            // If this is a found item, check if it matches any lost items
            if ($type == 'found') {
                checkForMatches($db, $name, $category, $location, $description, $user_id, $item_id);
            }
            
            // If this is a lost item, check if it matches any found items
            if ($type == 'lost') {
                checkLostAgainstFound($db, $name, $category, $location, $description, $user_id, $item_id);
            }
            
            header("Location: ../dashboard.php?success=1");
        } else {
            header("Location: ../dashboard.php?error=1");
        }
    } catch (Exception $e) {
        error_log("Error posting item: " . $e->getMessage());
        header("Location: ../dashboard.php?error=1");
    }
    
    $db->close();
}

function ensureItemsTableStructure($db) {
    // Check if items table exists
    $table_exists = $db->querySingle("SELECT name FROM sqlite_master WHERE type='table' AND name='items'");
    
    if (!$table_exists) {
        // Create items table
        $db->exec("CREATE TABLE items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id TEXT NOT NULL,
            type TEXT NOT NULL CHECK(type IN ('lost', 'found')),
            name TEXT NOT NULL,
            category TEXT NOT NULL,
            location TEXT NOT NULL,
            date DATE NOT NULL,
            description TEXT NOT NULL,
            contact TEXT NOT NULL,
            image_path TEXT,
            status TEXT DEFAULT 'active' CHECK(status IN ('active', 'resolved', 'claimed')),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
    } else {
        // Add missing columns if needed
        $columns_to_add = [
            'contact' => "ALTER TABLE items ADD COLUMN contact TEXT NOT NULL DEFAULT ''",
            'image_path' => "ALTER TABLE items ADD COLUMN image_path TEXT",
            'status' => "ALTER TABLE items ADD COLUMN status TEXT DEFAULT 'active'"
        ];
        
        foreach ($columns_to_add as $column => $sql) {
            $column_exists = $db->querySingle("SELECT COUNT(*) FROM pragma_table_info('items') WHERE name='$column'");
            if (!$column_exists) {
                $db->exec($sql);
            }
        }
    }
}

function checkForMatches($db, $name, $category, $location, $description, $found_by, $found_item_id) {
    // First ensure messages table exists with proper structure
    ensureMessagesTableStructure($db);
    
    // Look for similar lost items
    $query = "SELECT * FROM items WHERE type = 'lost' AND status = 'active' 
              AND (name LIKE :name OR category = :category OR location = :location)";
    
    $stmt = $db->prepare($query);
    if ($stmt === false) {
        error_log("Failed to prepare match query");
        return;
    }
    
    $stmt->bindValue(':name', '%' . $name . '%', SQLITE3_TEXT);
    $stmt->bindValue(':category', $category, SQLITE3_TEXT);
    $stmt->bindValue(':location', $location, SQLITE3_TEXT);
    
    $result = $stmt->execute();
    
    if ($result === false) {
        error_log("Failed to execute match query");
        return;
    }
    
    $matches_found = false;
    while ($lost_item = $result->fetchArray(SQLITE3_ASSOC)) {
        // Calculate similarity score
        $similarity = 0;
        if (strpos(strtolower($lost_item['name']), strtolower($name)) !== false) $similarity += 40;
        if ($lost_item['category'] == $category) $similarity += 30;
        if ($lost_item['location'] == $location) $similarity += 20;
        
        // Check description keywords
        $lost_desc = strtolower($lost_item['description']);
        $found_desc = strtolower($description);
        $common_words = array_intersect(explode(' ', $lost_desc), explode(' ', $found_desc));
        $similarity += count($common_words) * 2;
        
        if ($similarity >= 50) { // If similarity is 50% or more
            $matches_found = true;
            
            // Create notification for the person who lost the item
            $message = "🔍 Potential match found for your lost item '{$lost_item['name']}'!\n\n";
            $message .= "📍 Location: " . ucfirst(str_replace('-', ' ', $location)) . "\n";
            $message .= "📋 Category: " . ucfirst($category) . "\n";
            $message .= "📊 Match confidence: {$similarity}%\n\n";
            $message .= "Please check the found items list to see if this is your item.";
            
            // Insert message
            $stmt2 = $db->prepare("INSERT INTO messages (sender_id, recipient_id, item_id, message, is_read) 
                                  VALUES (:sender_id, :recipient_id, :item_id, :message, 0)");
            
            if ($stmt2 !== false) {
                $stmt2->bindValue(':sender_id', $found_by, SQLITE3_TEXT);
                $stmt2->bindValue(':recipient_id', $lost_item['user_id'], SQLITE3_TEXT);
                $stmt2->bindValue(':item_id', $lost_item['id'], SQLITE3_INTEGER);
                $stmt2->bindValue(':message', $message, SQLITE3_TEXT);
                $stmt2->execute();
            }
            
            // Also notify the finder
            $message2 = "✅ Your found item '{$name}' might match a previously reported lost item.\n\n";
            $message2 .= "The owner has been notified. You'll be contacted if they confirm it's their item.";
            
            $stmt3 = $db->prepare("INSERT INTO messages (sender_id, recipient_id, item_id, message, is_read) 
                                  VALUES ('system', :recipient_id, :item_id, :message, 0)");
            
            if ($stmt3 !== false) {
                $stmt3->bindValue(':recipient_id', $found_by, SQLITE3_TEXT);
                $stmt3->bindValue(':item_id', $found_item_id, SQLITE3_INTEGER);
                $stmt3->bindValue(':message', $message2, SQLITE3_TEXT);
                $stmt3->execute();
            }
        }
    }
    
    if (!$matches_found) {
        // Still notify the finder that their item was posted
        $message = "✅ Thank you for reporting a found item!\n\n";
        $message .= "Your found item '{$name}' has been added to the database.\n";
        $message .= "If someone reports a similar lost item, you'll be notified automatically.";
        
        $stmt = $db->prepare("INSERT INTO messages (sender_id, recipient_id, item_id, message, is_read) 
                             VALUES ('system', :recipient_id, :item_id, :message, 0)");
        
        if ($stmt !== false) {
            $stmt->bindValue(':recipient_id', $found_by, SQLITE3_TEXT);
            $stmt->bindValue(':item_id', $found_item_id, SQLITE3_INTEGER);
            $stmt->bindValue(':message', $message, SQLITE3_TEXT);
            $stmt->execute();
        }
    }
}

function checkLostAgainstFound($db, $name, $category, $location, $description, $lost_by, $lost_item_id) {
    // First ensure messages table exists
    ensureMessagesTableStructure($db);
    
    // Look for similar found items
    $query = "SELECT * FROM items WHERE type = 'found' AND status = 'active' 
              AND (name LIKE :name OR category = :category OR location = :location)";
    
    $stmt = $db->prepare($query);
    if ($stmt === false) return;
    
    $stmt->bindValue(':name', '%' . $name . '%', SQLITE3_TEXT);
    $stmt->bindValue(':category', $category, SQLITE3_TEXT);
    $stmt->bindValue(':location', $location, SQLITE3_TEXT);
    
    $result = $stmt->execute();
    if ($result === false) return;
    
    $matches_found = false;
    while ($found_item = $result->fetchArray(SQLITE3_ASSOC)) {
        // Calculate similarity score
        $similarity = 0;
        if (strpos(strtolower($found_item['name']), strtolower($name)) !== false) $similarity += 40;
        if ($found_item['category'] == $category) $similarity += 30;
        if ($found_item['location'] == $location) $similarity += 20;
        
        // Check description keywords
        $found_desc = strtolower($found_item['description']);
        $lost_desc = strtolower($description);
        $common_words = array_intersect(explode(' ', $found_desc), explode(' ', $lost_desc));
        $similarity += count($common_words) * 2;
        
        if ($similarity >= 50) {
            $matches_found = true;
            
            // Notify the person who lost the item
            $message = "🎉 Good news! A potential match was found for your lost item '{$name}'!\n\n";
            $message .= "📌 Item found at: " . ucfirst(str_replace('-', ' ', $found_item['location'])) . "\n";
            $message .= "📊 Match confidence: {$similarity}%\n\n";
            $message .= "The finder has been notified. Check your notifications for updates.";
            
            $stmt2 = $db->prepare("INSERT INTO messages (sender_id, recipient_id, item_id, message, is_read) 
                                  VALUES ('system', :recipient_id, :item_id, :message, 0)");
            
            if ($stmt2 !== false) {
                $stmt2->bindValue(':recipient_id', $lost_by, SQLITE3_TEXT);
                $stmt2->bindValue(':item_id', $lost_item_id, SQLITE3_INTEGER);
                $stmt2->bindValue(':message', $message, SQLITE3_TEXT);
                $stmt2->execute();
            }
        }
    }
    
    if (!$matches_found) {
        // Still notify the user
        $message = "📝 Your lost item '{$name}' has been reported.\n\n";
        $message .= "We'll notify you if someone finds a similar item.\n";
        $message .= "You can also search the found items database yourself.";
        
        $stmt = $db->prepare("INSERT INTO messages (sender_id, recipient_id, item_id, message, is_read) 
                             VALUES ('system', :recipient_id, :item_id, :message, 0)");
        
        if ($stmt !== false) {
            $stmt->bindValue(':recipient_id', $lost_by, SQLITE3_TEXT);
            $stmt->bindValue(':item_id', $lost_item_id, SQLITE3_INTEGER);
            $stmt->bindValue(':message', $message, SQLITE3_TEXT);
            $stmt->execute();
        }
    }
}

function ensureMessagesTableStructure($db) {
    // Check if messages table exists
    $table_exists = $db->querySingle("SELECT name FROM sqlite_master WHERE type='table' AND name='messages'");
    
    if (!$table_exists) {
        // Create messages table
        $db->exec("CREATE TABLE messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sender_id TEXT NOT NULL,
            recipient_id TEXT NOT NULL,
            item_id INTEGER,
            message TEXT NOT NULL,
            is_read INTEGER DEFAULT 0 CHECK(is_read IN (0, 1)),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
    } else {
        // Check for required columns
        $required_columns = ['sender_id', 'recipient_id', 'item_id', 'message', 'is_read'];
        
        foreach ($required_columns as $column) {
            $column_exists = $db->querySingle("SELECT COUNT(*) FROM pragma_table_info('messages') WHERE name='$column'");
            if (!$column_exists) {
                // Add missing column with appropriate type
                switch ($column) {
                    case 'sender_id':
                    case 'recipient_id':
                    case 'message':
                        $db->exec("ALTER TABLE messages ADD COLUMN $column TEXT NOT NULL DEFAULT ''");
                        break;
                    case 'item_id':
                        $db->exec("ALTER TABLE messages ADD COLUMN $column INTEGER");
                        break;
                    case 'is_read':
                        $db->exec("ALTER TABLE messages ADD COLUMN $column INTEGER DEFAULT 0");
                        break;
                }
            }
        }
    }
}
?>