<?php
session_start();

// Check if user is logged in and has user role
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'user') {
    header("Location: index.html");
    exit;
}

// Get user data
$user = $_SESSION['user'];

// Database connection
$db = new SQLite3('database.db');

// Initialize database with proper structure
initializeDatabase($db);

// Get user stats
$lost_count = $db->querySingle("SELECT COUNT(*) FROM items WHERE user_id = '{$user['id']}' AND type = 'lost' AND status != 'resolved'");
$found_count = $db->querySingle("SELECT COUNT(*) FROM items WHERE user_id = '{$user['id']}' AND type = 'found' AND status != 'resolved'");
$resolved_count = $db->querySingle("SELECT COUNT(*) FROM items WHERE user_id = '{$user['id']}' AND status = 'resolved'");
$recent_count = $db->querySingle("SELECT COUNT(*) FROM items WHERE user_id = '{$user['id']}' AND date >= date('now', '-1 day')");

// Get notifications count
$notification_count = $db->querySingle("SELECT COUNT(*) FROM messages WHERE recipient_id = '{$user['id']}' AND is_read = 0");

// Get recent items
$recent_items_result = $db->query("SELECT * FROM items WHERE user_id = '{$user['id']}' ORDER BY date DESC LIMIT 5");
$recent_items = [];
if ($recent_items_result) {
    while ($row = $recent_items_result->fetchArray(SQLITE3_ASSOC)) {
        $recent_items[] = $row;
    }
}

$db->close();

function initializeDatabase($db) {
    // Create items table if it doesn't exist
    $db->exec("CREATE TABLE IF NOT EXISTS items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id TEXT NOT NULL,
        type TEXT NOT NULL CHECK(type IN ('lost', 'found')),
        name TEXT NOT NULL,
        category TEXT NOT NULL,
        location TEXT NOT NULL,
        date DATE NOT NULL,
        description TEXT NOT NULL,
        contact_method TEXT NOT NULL,
        image_path TEXT,
        status TEXT DEFAULT 'active' CHECK(status IN ('active', 'resolved', 'claimed')),
        resolution_notes TEXT,
        resolved_by TEXT,
        resolved_at TIMESTAMP,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Create messages table with conversation support
    $db->exec("CREATE TABLE IF NOT EXISTS messages (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        conversation_id TEXT NOT NULL,
        sender_id TEXT NOT NULL,
        recipient_id TEXT NOT NULL,
        item_id INTEGER,
        message TEXT NOT NULL,
        is_read INTEGER DEFAULT 0 CHECK(is_read IN (0, 1)),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Create conversations table
    $db->exec("CREATE TABLE IF NOT EXISTS conversations (
        id TEXT PRIMARY KEY,
        user1_id TEXT NOT NULL,
        user2_id TEXT NOT NULL,
        item_id INTEGER,
        last_message TEXT,
        last_message_at TIMESTAMP,
        unread_count_user1 INTEGER DEFAULT 0,
        unread_count_user2 INTEGER DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Create user_profiles table
    $db->exec("CREATE TABLE IF NOT EXISTS user_profiles (
        user_id TEXT PRIMARY KEY,
        email TEXT NOT NULL,
        phone TEXT,
        student_id TEXT,
        department TEXT,
        year TEXT,
        avatar_color TEXT DEFAULT '#4361ee',
        notifications_enabled INTEGER DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");
    
    // Create item_matches table for tracking potential matches
    $db->exec("CREATE TABLE IF NOT EXISTS item_matches (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        lost_item_id INTEGER NOT NULL,
        found_item_id INTEGER NOT NULL,
        similarity_score INTEGER NOT NULL,
        status TEXT DEFAULT 'pending' CHECK(status IN ('pending', 'accepted', 'rejected', 'resolved')),
        initiated_by TEXT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (lost_item_id) REFERENCES items(id),
        FOREIGN KEY (found_item_id) REFERENCES items(id)
    )");
    
    // Create users table if it doesn't exist
    $db->exec("CREATE TABLE IF NOT EXISTS users (
        id TEXT PRIMARY KEY,
        username TEXT UNIQUE NOT NULL,
        password TEXT NOT NULL,
        fullname TEXT NOT NULL,
        email TEXT UNIQUE NOT NULL,
        role TEXT NOT NULL CHECK(role IN ('user', 'admin')),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Campus Lost & Found - Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #4361ee;
            --secondary: #3f37c9;
            --success: #4cc9f0;
            --danger: #f72585;
            --warning: #f8961e;
            --light: #f8f9fa;
            --dark: #212529;
            --gray: #6c757d;
            --light-gray: #e9ecef;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f5f7fb;
            color: #333;
            line-height: 1.6;
        }

        .container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles */
        .sidebar {
            width: 250px;
            background: linear-gradient(180deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            padding: 25px 0;
            position: fixed;
            height: 100vh;
            box-shadow: 3px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 100;
        }

        .logo {
            text-align: center;
            margin-bottom: 30px;
            padding: 0 20px;
        }

        .logo h2 {
            font-size: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }

        .logo i {
            color: var(--success);
        }

        .user-profile {
            text-align: center;
            padding: 0 20px;
            margin-bottom: 30px;
        }

        .avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--success) 0%, #3a86ff 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 2rem;
            font-weight: bold;
            border: 3px solid white;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }

        .user-profile h3 {
            font-size: 1.2rem;
            margin-bottom: 5px;
        }

        .user-profile p {
            font-size: 0.9rem;
            opacity: 0.9;
            margin-bottom: 5px;
        }

        .user-id {
            background: rgba(255, 255, 255, 0.2);
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
        }

        .nav-menu {
            list-style: none;
        }

        .nav-item {
            padding: 15px 25px;
            transition: all 0.3s ease;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
            color: white;
        }

        .nav-item:hover, .nav-item.active {
            background-color: rgba(255, 255, 255, 0.15);
            border-left: 4px solid var(--success);
        }

        .nav-item i {
            width: 20px;
            text-align: center;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: 250px;
            padding: 20px;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0 30px;
            border-bottom: 1px solid var(--light-gray);
        }

        .welcome-section h1 {
            font-size: 1.8rem;
            color: var(--dark);
        }

        .welcome-section p {
            color: var(--gray);
            margin-top: 5px;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .notification {
            position: relative;
            cursor: pointer;
            font-size: 1.3rem;
            color: var(--gray);
        }

        .notification-count {
            position: absolute;
            top: -5px;
            right: -5px;
            background-color: var(--danger);
            color: white;
            border-radius: 50%;
            width: 18px;
            height: 18px;
            font-size: 0.7rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .logout-btn {
            background-color: var(--danger);
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .logout-btn:hover {
            background-color: #d63384;
            transform: translateY(-2px);
        }

        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin: 30px 0;
        }

        .card {
            background-color: white;
            border-radius: 10px;
            padding: 25px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            transition: transform 0.3s, box-shadow 0.3s;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 15px rgba(0, 0, 0, 0.1);
        }

        .card-icon {
            width: 50px;
            height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            margin-bottom: 15px;
        }

        .card.lost .card-icon {
            background-color: rgba(248, 150, 30, 0.1);
            color: var(--warning);
        }

        .card.found .card-icon {
            background-color: rgba(76, 201, 240, 0.1);
            color: var(--success);
        }

        .card.resolved .card-icon {
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary);
        }

        .card.recent .card-icon {
            background-color: rgba(247, 37, 133, 0.1);
            color: var(--danger);
        }

        .card h3 {
            font-size: 1rem;
            color: var(--gray);
            margin-bottom: 5px;
        }

        .card .value {
            font-size: 2rem;
            font-weight: bold;
            color: var(--dark);
        }

        /* Form Section */
        .form-section {
            background-color: white;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
        }

        .form-section h2 {
            margin-bottom: 25px;
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-section h2 i {
            color: var(--primary);
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--dark);
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--light-gray);
            border-radius: 5px;
            font-size: 1rem;
            transition: border 0.3s;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
        }

        textarea.form-control {
            min-height: 120px;
            resize: vertical;
        }

        .file-upload {
            border: 2px dashed var(--light-gray);
            border-radius: 5px;
            padding: 25px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
        }

        .file-upload:hover {
            border-color: var(--primary);
            background-color: rgba(67, 97, 238, 0.05);
        }

        .file-upload i {
            font-size: 2rem;
            color: var(--gray);
            margin-bottom: 10px;
        }

        .submit-btn {
            background-color: var(--primary);
            color: white;
            border: none;
            padding: 15px 30px;
            border-radius: 5px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 20px;
        }

        .submit-btn:hover {
            background-color: var(--secondary);
            transform: translateY(-2px);
        }

        /* Recent Items Section */
        .recent-items {
            background-color: white;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .section-header h2 {
            color: var(--dark);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .view-all {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
        }

        .items-table th {
            text-align: left;
            padding: 15px;
            background-color: var(--light-gray);
            color: var(--dark);
            font-weight: 600;
            border-bottom: 2px solid var(--light-gray);
        }

        .items-table td {
            padding: 15px;
            border-bottom: 1px solid var(--light-gray);
        }

        .status {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .status.lost {
            background-color: rgba(248, 150, 30, 0.1);
            color: var(--warning);
        }

        .status.found {
            background-color: rgba(76, 201, 240, 0.1);
            color: var(--success);
        }

        .status.resolved {
            background-color: rgba(67, 97, 238, 0.1);
            color: var(--primary);
        }

        .status.active {
            background-color: rgba(76, 201, 240, 0.1);
            color: var(--success);
        }

        /* Alert Messages */
        .alert {
            padding: 15px;
            border-radius: 5px;
            margin-bottom: 20px;
        }

        .alert-success {
            background-color: rgba(76, 201, 240, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .alert-danger {
            background-color: rgba(247, 37, 133, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        /* Footer */
        .footer {
            text-align: center;
            padding: 20px;
            color: var(--gray);
            font-size: 0.9rem;
            margin-top: 40px;
            border-top: 1px solid var(--light-gray);
        }

        /* Messages Modal */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: white;
            margin: 5% auto;
            padding: 20px;
            border-radius: 10px;
            width: 80%;
            max-width: 600px;
            max-height: 80%;
            overflow-y: auto;
        }

        .close-modal {
            float: right;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--gray);
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
                overflow: hidden;
            }
            
            .sidebar .logo h2 span,
            .sidebar .user-profile,
            .sidebar .nav-item span {
                display: none;
            }
            
            .sidebar .logo {
                padding: 0;
                margin-bottom: 40px;
            }
            
            .sidebar .logo h2 {
                justify-content: center;
            }
            
            .main-content {
                margin-left: 70px;
            }
        }

        @media (max-width: 768px) {
            .dashboard-cards {
                grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .header-actions {
                width: 100%;
                justify-content: space-between;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="logo">
                <h2><i class="fas fa-map-marker-alt"></i> <span>Campus Lost & Found</span></h2>
            </div>
            
            <div class="user-profile">
                <div class="avatar">
                    <?php 
                    // Get initials from fullname
                    $initials = "";
                    $names = explode(" ", $user['fullname']);
                    foreach($names as $n) {
                        $initials .= strtoupper(substr($n, 0, 1));
                    }
                    echo substr($initials, 0, 2);
                    ?>
                </div>
                <h3><?php echo htmlspecialchars($user['fullname']); ?></h3>
                <p><?php echo htmlspecialchars(ucfirst($user['role'])); ?></p>
                <div class="user-id">ID: <?php echo isset($user['id']) ? htmlspecialchars($user['id']) : 'N/A'; ?></div>
            </div>
            <ul class="nav-menu">
    <a href="dashboard.php" class="nav-item active">
        <i class="fas fa-home"></i>
        <span>Dashboard</span>
    </a>
    <a href="search.php" class="nav-item">
        <i class="fas fa-search"></i>
        <span>Search Items</span>
    </a>
    <a href="my_reports.php" class="nav-item">
        <i class="fas fa-box-open"></i>
        <span>My Reports</span>
    </a>
    <a href="#" class="nav-item" onclick="showMessages()">
        <i class="fas fa-comments"></i>
        <span>Messages</span>
        <?php if($notification_count > 0): ?>
        <span style="margin-left: auto; background: var(--danger); color: white; border-radius: 10px; padding: 2px 8px; font-size: 0.8rem;">
            <?php echo $notification_count; ?>
        </span>
        <?php endif; ?>
    </a>
    <a href="#" class="nav-item" onclick="showProfile()">
        <i class="fas fa-user"></i>
        <span>Profile</span>
    </a>
    <a href="#" class="nav-item" onclick="showNotifications()">
        <i class="fas fa-bell"></i>
        <span>Notifications</span>
        <?php if($system_notification_count > 0): ?>
        <span style="margin-left: auto; background: var(--danger); color: white; border-radius: 10px; padding: 2px 8px; font-size: 0.8rem;">
            <?php echo $system_notification_count; ?>
        </span>
        <?php endif; ?>
    </a>
</ul>
            <ul class="nav-menu">
                <a href="dashboard.php" class="nav-item active">
                    <i class="fas fa-home"></i>
                    <span>Dashboard</span>
                </a>
                <a href="search.php" class="nav-item">
                    <i class="fas fa-search"></i>
                    <span>Search Items</span>
                </a>
                <a href="my_reports.php" class="nav-item">
                    <i class="fas fa-box-open"></i>
                    <span>My Reports</span>
                </a>
                <a href="#" class="nav-item" onclick="showMessages()">
                    <i class="fas fa-bell"></i>
                    <span>Notifications</span>
                    <?php if($notification_count > 0): ?>
                    <span style="margin-left: auto; background: var(--danger); color: white; border-radius: 10px; padding: 2px 8px; font-size: 0.8rem;">
                        <?php echo $notification_count; ?>
                    </span>
                    <?php endif; ?>
                </a>
            </ul>
        </div>
        
        <!-- Main Content -->
        <div class="main-content">
            <!-- Header -->
            <div class="header">
                <div class="welcome-section">
                    <h1>Welcome back, <?php echo htmlspecialchars(explode(" ", $user['fullname'])[0]); ?>!</h1>
                    <p><?php echo date('l, F j, Y'); ?> - Here's what's happening with your lost and found reports.</p>
                </div>
                
                <div class="header-actions">
                    <div class="notification" onclick="showMessages()">
                        <i class="fas fa-bell"></i>
                        <?php if($notification_count > 0): ?>
                        <span class="notification-count"><?php echo $notification_count; ?></span>
                        <?php endif; ?>
                    </div>
                    <a href="backend/logout.php" class="logout-btn">
                        <i class="fas fa-sign-out-alt"></i>
                        Logout
                    </a>
                </div>
            </div>
            
            <!-- Show success/error messages -->
            <?php if(isset($_GET['success'])): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> Item reported successfully! Check your notifications for updates.
            </div>
            <?php endif; ?>
            
            <?php if(isset($_GET['error'])): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> 
                <?php 
                if($_GET['error'] == '1') {
                    echo 'Error reporting item. Please try again.';
                } elseif($_GET['error'] == '2') {
                    echo 'Please fill in all required fields.';
                } else {
                    echo 'An error occurred. Please try again.';
                }
                ?>
            </div>
            <?php endif; ?>
            
            <!-- Dashboard Stats -->
            <div class="dashboard-cards">
                <div class="card lost">
                    <div class="card-icon">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h3>Lost Items</h3>
                    <div class="value"><?php echo $lost_count ?: '0'; ?></div>
                    <p>Active reports</p>
                </div>
                
                <div class="card found">
                    <div class="card-icon">
                        <i class="fas fa-search"></i>
                    </div>
                    <h3>Found Items</h3>
                    <div class="value"><?php echo $found_count ?: '0'; ?></div>
                    <p>Items you found</p>
                </div>
                
                <div class="card resolved">
                    <div class="card-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h3>Resolved</h3>
                    <div class="value"><?php echo $resolved_count ?: '0'; ?></div>
                    <p>Successful matches</p>
                </div>
                
                <div class="card recent">
                    <div class="card-icon">
                        <i class="fas fa-history"></i>
                    </div>
                    <h3>Recent Activity</h3>
                    <div class="value"><?php echo $recent_count ?: '0'; ?></div>
                    <p>Last 24 hours</p>
                </div>
            </div>
            
            <!-- Report Item Form -->
            <div class="form-section">
                <h2><i class="fas fa-plus-circle"></i> Report Lost or Found Item</h2>
                <form action="backend/post_item.php" method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="type">Report Type</label>
                            <select name="type" id="type" class="form-control" required>
                                <option value="">Select Type</option>
                                <option value="lost">Lost Item</option>
                                <option value="found">Found Item</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="name">Item Name</label>
                            <input type="text" name="name" id="name" class="form-control" placeholder="e.g., MacBook Pro, Water Bottle, Keys" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="category">Category</label>
                            <select name="category" id="category" class="form-control" required>
                                <option value="">Select Category</option>
                                <option value="electronics">Electronics</option>
                                <option value="documents">Documents</option>
                                <option value="clothing">Clothing</option>
                                <option value="accessories">Accessories</option>
                                <option value="books">Books & Notes</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="location">Location</label>
                            <select name="location" id="location" class="form-control" required>
                                <option value="">Select Location</option>
                                <option value="library">Library</option>
                                <option value="cafeteria">Cafeteria</option>
                                <option value="gym">Gym</option>
                                <option value="science-building">Science Building</option>
                                <option value="dormitory">Dormitory</option>
                                <option value="parking-lot">Parking Lot</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="date">Date Lost/Found</label>
                            <input type="date" name="date" id="date" class="form-control" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="contact">Contact Method</label>
                            <select name="contact" id="contact" class="form-control" required>
                                <option value="">Select Contact Method</option>
                                <option value="email">Campus Email</option>
                                <option value="phone">Phone</option>
                                <option value="both">Both</option>
                            </select>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Description</label>
                        <textarea name="description" id="description" class="form-control" placeholder="Provide detailed description of the item including brand, color, unique features, etc." required></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label>Upload Image (Optional but recommended)</label>
                        <div class="file-upload" id="fileUpload">
                            <i class="fas fa-cloud-upload-alt"></i>
                            <p>Click to upload or drag and drop</p>
                            <p>PNG, JPG, GIF up to 5MB</p>
                            <input type="file" name="image" id="image" accept="image/*" style="display: none;">
                        </div>
                        <div id="fileName" style="margin-top: 10px; font-size: 0.9rem;"></div>
                    </div>
                    
                    <button type="submit" class="submit-btn">
                        <i class="fas fa-paper-plane"></i>
                        Submit Report
                    </button>
                </form>
            </div>
            
            <!-- Recent Items Section -->
            <div class="recent-items">
                <div class="section-header">
                    <h2><i class="fas fa-history"></i> Recent Reports</h2>
                    <a href="my_reports.php" class="view-all">
                        View All
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                
                <?php if(count($recent_items) > 0): ?>
                
                
                <table class="items-table">
    <thead>
        <tr>
            <th>Item Name</th>
            <th>Type</th>
            <th>Category</th>
            <th>Location</th>
            <th>Date</th>
            <th>Status</th>
            <th>Actions</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach($recent_items as $item): ?>
        <tr>
            <td><?php echo htmlspecialchars($item['name']); ?></td>
            <td><?php echo ucfirst($item['type']); ?></td>
            <td><?php echo ucfirst($item['category']); ?></td>
            <td><?php echo ucfirst(str_replace('-', ' ', $item['location'])); ?></td>
            <td><?php echo date('Y-m-d', strtotime($item['date'])); ?></td>
            <td>
                <span class="status <?php echo $item['status'] == 'resolved' ? 'resolved' : $item['type']; ?>">
                    <?php 
                    if($item['status'] == 'resolved') {
                        echo 'Resolved';
                    } else {
                        echo $item['type'] == 'lost' ? 'Active' : 'Waiting Claim';
                    }
                    ?>
                </span>
            </td>
            <td>
                <?php if($item['status'] != 'resolved'): ?>
                <button onclick="showResolutionModal(<?php echo $item['id']; ?>)" 
                        class="submit-btn" 
                        style="padding: 5px 15px; font-size: 0.9rem; background-color: var(--success);">
                    <i class="fas fa-check"></i> Resolve
                </button>
                
                <!-- Check for matches and show message button -->
                <?php 
                $db2 = new SQLite3('database.db');
                $match = $db2->querySingle("SELECT id FROM item_matches WHERE 
                    (lost_item_id = {$item['id']} OR found_item_id = {$item['id']}) AND status = 'accepted'", true);
                $db2->close();
                
                if($match): ?>
                <button onclick="showMessages()" 
                        class="submit-btn" 
                        style="padding: 5px 15px; font-size: 0.9rem; margin-left: 5px;">
                    <i class="fas fa-comment"></i> Message
                </button>
                <?php endif; ?>
                
                <?php else: ?>
                <span style="color: var(--success); font-size: 0.9rem;">
                    <i class="fas fa-lock"></i> Resolved
                </span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
                
                
                
                    <?php else: ?>
                <div style="text-align: center; padding: 40px; color: var(--gray);">
                    <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 20px;"></i>
                    <h3>No reports yet</h3>
                    <p>Submit your first lost or found item report above!</p>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Footer -->
            <div class="footer">
                <p>Campus Lost & Found System &copy; <?php echo date('Y'); ?>. Helping reunite students with their belongings.</p>
                <p>If you need immediate assistance, visit the Student Services Office.</p>
            </div>
        </div>
    </div>
<!-- Profile Modal -->
<div id="profileModal" class="modal">
    <div class="modal-content" style="max-width: 500px;">
        <span class="close-modal" onclick="closeModal('profileModal')">&times;</span>
        <h2><i class="fas fa-user-circle"></i> My Profile</h2>
        
        <form id="profileForm" onsubmit="updateProfile(event)">
            <div class="form-group">
                <label for="profileFullname">Full Name</label>
                <input type="text" id="profileFullname" class="form-control" value="<?php echo htmlspecialchars($user['fullname']); ?>" readonly>
            </div>
            
            <div class="form-group">
                <label for="profileEmail">Email Address *</label>
                <input type="email" id="profileEmail" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" required>
            </div>
            
            <div class="form-group">
                <label for="profilePhone">Phone Number</label>
                <input type="tel" id="profilePhone" class="form-control" placeholder="+1234567890">
            </div>
            
            <div class="form-group">
                <label for="profileStudentId">Student ID</label>
                <input type="text" id="profileStudentId" class="form-control" placeholder="STU123456">
            </div>
            
            <div class="form-grid">
                <div class="form-group">
                    <label for="profileDepartment">Department</label>
                    <select id="profileDepartment" class="form-control">
                        <option value="">Select Department</option>
                        <option value="computer-science">Computer Science</option>
                        <option value="engineering">Engineering</option>
                        <option value="business">Business</option>
                        <option value="arts">Arts & Humanities</option>
                        <option value="science">Science</option>
                        <option value="medicine">Medicine</option>
                        <option value="law">Law</option>
                        <option value="other">Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="profileYear">Year of Study</label>
                    <select id="profileYear" class="form-control">
                        <option value="">Select Year</option>
                        <option value="1">First Year</option>
                        <option value="2">Second Year</option>
                        <option value="3">Third Year</option>
                        <option value="4">Fourth Year</option>
                        <option value="5+">Fifth Year+</option>
                        <option value="graduate">Graduate</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label>
                    <input type="checkbox" id="profileNotifications" checked>
                    Receive email notifications
                </label>
            </div>
            
            <button type="submit" class="submit-btn">
                <i class="fas fa-save"></i>
                Save Profile
            </button>
        </form>
    </div>
</div>

<!-- Messages Modal -->
<div id="messagesModal" class="modal">
    <div class="modal-content" style="max-width: 800px;">
        <span class="close-modal" onclick="closeModal('messagesModal')">&times;</span>
        <h2><i class="fas fa-comments"></i> Messages</h2>
        
        <div style="display: flex; height: 500px;">
            <!-- Conversations List -->
            <div id="conversationsList" style="width: 300px; border-right: 1px solid #e0e0e0; overflow-y: auto;">
                <div style="padding: 20px; text-align: center; color: #666;">
                    <i class="fas fa-spinner fa-spin"></i>
                    <p>Loading conversations...</p>
                </div>
            </div>
            
            <!-- Messages Area -->
            <div style="flex: 1; display: flex; flex-direction: column;">
                <div id="messageHeader" style="padding: 15px; border-bottom: 1px solid #e0e0e0; display: none;">
                    <h3 style="margin: 0;" id="messageRecipientName"></h3>
                    <p style="margin: 5px 0 0 0; color: #666; font-size: 0.9em;" id="messageItemInfo"></p>
                </div>
                
                <div id="messagesArea" style="flex: 1; padding: 20px; overflow-y: auto; background: #f9f9f9;">
                    <div style="text-align: center; padding: 40px; color: #666;">
                        <i class="fas fa-comment-slash"></i>
                        <p>Select a conversation to start messaging</p>
                    </div>
                </div>
                
                <div id="messageInputContainer" style="padding: 15px; border-top: 1px solid #e0e0e0; display: none;">
                    <form id="sendMessageForm" onsubmit="sendMessage(event)">
                        <div style="display: flex; gap: 10px;">
                            <input type="text" id="messageInput" class="form-control" placeholder="Type your message..." style="flex: 1;">
                            <button type="submit" class="submit-btn" style="padding: 10px 20px;">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Notifications Modal -->
<div id="notificationsModal" class="modal">
    <div class="modal-content" style="max-width: 600px;">
        <span class="close-modal" onclick="closeModal('notificationsModal')">&times;</span>
        <h2><i class="fas fa-bell"></i> System Notifications</h2>
        <div id="notificationsList">
            <!-- Notifications will be loaded here -->
        </div>
    </div>
</div>

<!-- Resolution Modal -->
<div id="resolutionModal" class="modal">
    <div class="modal-content" style="max-width: 500px;">
        <span class="close-modal" onclick="closeModal('resolutionModal')">&times;</span>
        <h2><i class="fas fa-check-circle"></i> Mark as Resolved</h2>
        
        <form id="resolutionForm" onsubmit="submitResolution(event)">
            <input type="hidden" id="resolutionItemId">
            <input type="hidden" id="resolutionMatchId">
            
            <div class="form-group">
                <label for="resolutionNotes">Resolution Notes (Optional)</label>
                <textarea id="resolutionNotes" class="form-control" placeholder="Describe how the item was returned/resolved..." rows="4"></textarea>
                <small style="color: #666;">Example: "Met with the owner and returned the item successfully"</small>
            </div>
            
            <div class="alert alert-warning" style="background-color: #fff3cd; border-left: 4px solid #ffc107;">
                <i class="fas fa-exclamation-triangle"></i>
                <strong>Important:</strong> Once marked as resolved, this action cannot be undone. The item will be removed from active searches.
            </div>
            
            <button type="submit" class="submit-btn" style="background-color: var(--success);">
                <i class="fas fa-check"></i>
                Confirm Resolution
            </button>
        </form>
    </div>
</div>
    <!-- Messages Modal -->
    <div id="messagesModal" class="modal">
        <div class="modal-content">
            <span class="close-modal" onclick="closeModal()">&times;</span>
            <h2><i class="fas fa-bell"></i> Notifications</h2>
            <div id="messagesList">
                <!-- Messages will be loaded here via AJAX -->
                <div style="text-align: center; padding: 40px; color: var(--gray);">
                    <i class="fas fa-spinner fa-spin" style="font-size: 2rem; margin-bottom: 20px;"></i>
                    <p>Loading notifications...</p>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Set today's date as default for date field
        document.getElementById('date').valueAsDate = new Date();
        
        // File upload functionality
        const fileUpload = document.getElementById('fileUpload');
        const fileInput = document.getElementById('image');
        const fileName = document.getElementById('fileName');
        
        fileUpload.addEventListener('click', () => {
            fileInput.click();
        });
        
        fileInput.addEventListener('change', (e) => {
            if (e.target.files.length > 0) {
                const file = e.target.files[0];
                if (file.size > 5 * 1024 * 1024) {
                    alert('File size must be less than 5MB');
                    fileInput.value = '';
                    fileName.textContent = '';
                    return;
                }
                fileName.textContent = `Selected file: ${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;
                fileName.style.color = 'var(--primary)';
            } else {
                fileName.textContent = '';
            }
        });
        
        // Drag and drop functionality
        fileUpload.addEventListener('dragover', (e) => {
            e.preventDefault();
            fileUpload.style.borderColor = 'var(--primary)';
            fileUpload.style.backgroundColor = 'rgba(67, 97, 238, 0.05)';
        });
        
        fileUpload.addEventListener('dragleave', () => {
            fileUpload.style.borderColor = 'var(--light-gray)';
            fileUpload.style.backgroundColor = 'transparent';
        });
        
        fileUpload.addEventListener('drop', (e) => {
            e.preventDefault();
            fileUpload.style.borderColor = 'var(--light-gray)';
            fileUpload.style.backgroundColor = 'transparent';
            
            if (e.dataTransfer.files.length > 0) {
                fileInput.files = e.dataTransfer.files;
                const file = e.dataTransfer.files[0];
                if (file.size > 5 * 1024 * 1024) {
                    alert('File size must be less than 5MB');
                    fileInput.value = '';
                    fileName.textContent = '';
                    return;
                }
                fileName.textContent = `Selected file: ${file.name} (${(file.size / 1024 / 1024).toFixed(2)} MB)`;
                fileName.style.color = 'var(--primary)';
            }
        });
        
        // Navigation menu active state
        const navItems = document.querySelectorAll('.nav-item');
        navItems.forEach(item => {
            item.addEventListener('click', () => {
                navItems.forEach(i => i.classList.remove('active'));
                item.classList.add('active');
            });
        });
        
        // Modal functions
        function showMessages() {
            const modal = document.getElementById('messagesModal');
            const messagesList = document.getElementById('messagesList');
            
            // Load messages via AJAX
            fetch('backend/get_messages.php')
                .then(response => response.text())
                .then(data => {
                    messagesList.innerHTML = data;
                })
                .catch(error => {
                    messagesList.innerHTML = '<div style="text-align: center; padding: 40px; color: var(--gray);"><i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 20px;"></i><p>Error loading notifications</p></div>';
                });
            
            modal.style.display = 'block';
        }
        
        function closeModal() {
            document.getElementById('messagesModal').style.display = 'none';
            // Reload page to update notification count
            location.reload();
        }
        
        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('messagesModal');
            if (event.target == modal) {
                closeModal();
            }
        }

        // Auto-refresh notifications every 30 seconds
setInterval(() => {
    const notificationCount = document.querySelector('.notification-count');
    if (notificationCount) {
        fetch('backend/check_notifications.php')
            .then(response => response.json())
            .then(data => {
                if (data.count > 0) {
                    notificationCount.textContent = data.count;
                    notificationCount.style.display = 'flex';
                } else {
                    notificationCount.style.display = 'none';
                }
            })
            .catch(error => console.error('Error checking notifications:', error));
    }
}, 30000);
// Profile Functions
function showProfile() {
    // Load profile data
    fetch('backend/get_profile.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                document.getElementById('profilePhone').value = data.profile.phone || '';
                document.getElementById('profileStudentId').value = data.profile.student_id || '';
                document.getElementById('profileDepartment').value = data.profile.department || '';
                document.getElementById('profileYear').value = data.profile.year || '';
                document.getElementById('profileNotifications').checked = data.profile.notifications_enabled == 1;
            }
        })
        .catch(error => console.error('Error loading profile:', error));
    
    document.getElementById('profileModal').style.display = 'block';
}

function updateProfile(event) {
    event.preventDefault();
    
    const formData = new FormData();
    formData.append('email', document.getElementById('profileEmail').value);
    formData.append('phone', document.getElementById('profilePhone').value);
    formData.append('student_id', document.getElementById('profileStudentId').value);
    formData.append('department', document.getElementById('profileDepartment').value);
    formData.append('year', document.getElementById('profileYear').value);
    
    fetch('backend/update_profile.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(() => {
        alert('Profile updated successfully!');
        closeModal('profileModal');
        location.reload();
    })
    .catch(error => {
        alert('Error updating profile: ' + error.message);
    });
}

// Messaging Functions
let currentConversationId = '';
let currentRecipientId = '';
let currentItemId = '';

function showMessages() {
    loadConversations();
    document.getElementById('messagesModal').style.display = 'block';
}



function loadConversations() {
    console.log('Loading conversations...');
    
    fetch('backend/get_conversations.php')
        .then(response => {
            console.log('Response status:', response.status);
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            console.log('Received data:', data);
            const container = document.getElementById('conversationsList');
            
            if (!data.conversations || data.conversations.length === 0) {
                container.innerHTML = `
                    <div style="padding: 40px; text-align: center; color: #666;">
                        <i class="fas fa-comment-slash" style="font-size: 2rem; margin-bottom: 10px;"></i>
                        <p>No conversations yet</p>
                        <p style="font-size: 0.8em; margin-top: 10px;">When you match with someone, conversations will appear here.</p>
                    </div>
                `;
                return;
            }
            
            let html = '<div style="padding: 10px;">';
            data.conversations.forEach(conv => {
                const hasUnread = conv.unread_count > 0;
                const timeAgo = formatTimeAgo(conv.last_message_at);
                
                html += `
                    <div onclick="openConversation('${conv.id}', '${conv.other_user_id}', '${conv.other_user_name}', '${conv.item_id}', '${conv.item_name}', '${conv.item_type}')" 
                         style="padding: 12px; border-bottom: 1px solid #eee; cursor: pointer; ${hasUnread ? 'background-color: #f0f8ff;' : ''}">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <strong>${conv.other_user_name}</strong>
                            ${hasUnread ? `<span style="background: #f72585; color: white; border-radius: 10px; padding: 2px 8px; font-size: 0.8rem;">${conv.unread_count}</span>` : ''}
                        </div>
                        <div style="font-size: 0.9em; color: #666; margin-top: 5px;">
                            <div style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; font-weight: 500;">
                                ${conv.item_name} (${conv.item_type})
                            </div>
                            <div style="font-size: 0.85em; color: #999; margin-top: 3px; display: flex; justify-content: space-between;">
                                <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-right: 10px;">
                                    ${conv.last_message}
                                </span>
                                <span style="flex-shrink: 0;">
                                    ${timeAgo}
                                </span>
                            </div>
                        </div>
                    </div>
                `;
            });
            html += '</div>';
            container.innerHTML = html;
        })
        .catch(error => {
            console.error('Error loading conversations:', error);
            const container = document.getElementById('conversationsList');
            container.innerHTML = `
                <div style="padding: 40px; text-align: center; color: #666;">
                    <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 10px;"></i>
                    <p>Error loading conversations</p>
                    <p style="font-size: 0.8em; margin-top: 10px;">Error: ${error.message}</p>
                    <button onclick="loadConversations()" style="margin-top: 10px; padding: 5px 15px; background: var(--primary); color: white; border: none; border-radius: 4px; cursor: pointer;">
                        Retry
                    </button>
                </div>
            `;
        });
}



function openConversation(conversationId, recipientId, recipientName, itemId, itemName, itemType) {
    currentConversationId = conversationId;
    currentRecipientId = recipientId;
    currentItemId = itemId;
    
    // Update header
    document.getElementById('messageRecipientName').textContent = recipientName;
    document.getElementById('messageItemInfo').textContent = `${itemName} (${itemType})`;
    document.getElementById('messageHeader').style.display = 'block';
    document.getElementById('messageInputContainer').style.display = 'block';
    
    // Load messages
    loadMessages(conversationId);
}

function loadMessages(conversationId) {
    fetch(`backend/get_messages.php?conversation_id=${conversationId}`)
        .then(response => response.json())
        .then(data => {
            const container = document.getElementById('messagesArea');
            if (data.messages.length === 0) {
                container.innerHTML = `
                    <div style="text-align: center; padding: 40px; color: #666;">
                        <i class="fas fa-comment-medical"></i>
                        <p>No messages yet. Start the conversation!</p>
                    </div>
                `;
                return;
            }
            
            let html = '';
            data.messages.forEach(msg => {
                const time = new Date(msg.created_at).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
                html += `
                    <div style="margin-bottom: 15px; display: flex; ${msg.is_own ? 'justify-content: flex-end;' : 'justify-content: flex-start;'}">
                        <div style="max-width: 70%;">
                            <div style="font-size: 0.8em; color: #666; margin-bottom: 4px; ${msg.is_own ? 'text-align: right;' : 'text-align: left;'}">
                                ${msg.sender_name} • ${time}
                            </div>
                            <div style="background: ${msg.is_own ? '#4361ee' : '#e9ecef'}; 
                                       color: ${msg.is_own ? 'white' : '#333'}; 
                                       padding: 10px 15px; 
                                       border-radius: 18px; 
                                       border-bottom-${msg.is_own ? 'right' : 'left'}-radius: 4px;
                                       word-wrap: break-word;">
                                ${msg.message}
                            </div>
                        </div>
                    </div>
                `;
            });
            container.innerHTML = html;
            container.scrollTop = container.scrollHeight;
        });
}

function sendMessage(event) {
    event.preventDefault();
    
    const messageInput = document.getElementById('messageInput');
    const message = messageInput.value.trim();
    
    if (!message || !currentRecipientId) return;
    
    const formData = new FormData();
    formData.append('recipient_id', currentRecipientId);
    formData.append('item_id', currentItemId);
    formData.append('message', message);
    
    fetch('backend/send_message.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            messageInput.value = '';
            loadMessages(currentConversationId);
            loadConversations(); // Refresh conversation list
        } else {
            alert('Failed to send message: ' + data.message);
        }
    })
    .catch(error => {
        alert('Error sending message: ' + error.message);
    });
}

// Resolution Functions
function showResolutionModal(itemId, matchId = '') {
    document.getElementById('resolutionItemId').value = itemId;
    document.getElementById('resolutionMatchId').value = matchId;
    document.getElementById('resolutionModal').style.display = 'block';
}

function submitResolution(event) {
    event.preventDefault();
    
    const itemId = document.getElementById('resolutionItemId').value;
    const matchId = document.getElementById('resolutionMatchId').value;
    const notes = document.getElementById('resolutionNotes').value;
    
    const formData = new FormData();
    formData.append('item_id', itemId);
    if (matchId) formData.append('match_id', matchId);
    formData.append('resolution_notes', notes);
    
    fetch('backend/resolve_item.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Item marked as resolved successfully!');
            closeModal('resolutionModal');
            location.reload();
        } else {
            alert('Error: ' + data.message);
        }
    })
    .catch(error => {
        alert('Error: ' + error.message);
    });
}

// Notification Functions
function showNotifications() {
    fetch('backend/get_messages.php?type=system')
        .then(response => response.text())
        .then(html => {
            document.getElementById('notificationsList').innerHTML = html;
        })
        .catch(error => {
            document.getElementById('notificationsList').innerHTML = `
                <div style="text-align: center; padding: 40px; color: #666;">
                    <i class="fas fa-exclamation-triangle"></i>
                    <p>Error loading notifications</p>
                </div>
            `;
        });
    
    document.getElementById('notificationsModal').style.display = 'block';
}

// Helper Functions
function formatTimeAgo(dateString) {
    const date = new Date(dateString);
    const now = new Date();
    const diffMs = now - date;
    const diffMins = Math.floor(diffMs / 60000);
    const diffHours = Math.floor(diffMs / 3600000);
    const diffDays = Math.floor(diffMs / 86400000);
    
    if (diffMins < 1) return 'just now';
    if (diffMins < 60) return `${diffMins}m ago`;
    if (diffHours < 24) return `${diffHours}h ago`;
    if (diffDays < 7) return `${diffDays}d ago`;
    return date.toLocaleDateString();
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// Close modals when clicking outside
window.onclick = function(event) {
    const modals = ['profileModal', 'messagesModal', 'notificationsModal', 'resolutionModal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    });
}

// Auto-refresh conversations every 30 seconds
setInterval(() => {
    if (document.getElementById('messagesModal').style.display === 'block') {
        if (currentConversationId) {
            loadMessages(currentConversationId);
        }
        loadConversations();
    }
}, 30000);
    </script>
</body>
</html>