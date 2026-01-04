<?php
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: ../index.html");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $db = new SQLite3('../database.db');
    
    $user_id = $_SESSION['user']['id'];
    $email = $_POST['email'] ?? '';
    $phone = $_POST['phone'] ?? '';
    $student_id = $_POST['student_id'] ?? '';
    $department = $_POST['department'] ?? '';
    $year = $_POST['year'] ?? '';
    
    // Check if profile exists
    $profile_exists = $db->querySingle("SELECT COUNT(*) FROM user_profiles WHERE user_id = '{$user_id}'");
    
    if ($profile_exists) {
        // Update profile
        $stmt = $db->prepare("UPDATE user_profiles SET 
                             email = :email, 
                             phone = :phone, 
                             student_id = :student_id,
                             department = :department,
                             year = :year,
                             updated_at = CURRENT_TIMESTAMP
                             WHERE user_id = :user_id");
    } else {
        // Create profile
        $stmt = $db->prepare("INSERT INTO user_profiles (user_id, email, phone, student_id, department, year) 
                             VALUES (:user_id, :email, :phone, :student_id, :department, :year)");
    }
    
    if ($stmt) {
        $stmt->bindValue(':user_id', $user_id, SQLITE3_TEXT);
        $stmt->bindValue(':email', $email, SQLITE3_TEXT);
        $stmt->bindValue(':phone', $phone, SQLITE3_TEXT);
        $stmt->bindValue(':student_id', $student_id, SQLITE3_TEXT);
        $stmt->bindValue(':department', $department, SQLITE3_TEXT);
        $stmt->bindValue(':year', $year, SQLITE3_TEXT);
        
        if ($stmt->execute()) {
            // Also update main users table email if changed
            $update_user = $db->prepare("UPDATE users SET email = :email WHERE id = :user_id");
            $update_user->bindValue(':email', $email, SQLITE3_TEXT);
            $update_user->bindValue(':user_id', $user_id, SQLITE3_TEXT);
            $update_user->execute();
            
            $_SESSION['user']['email'] = $email;
            header("Location: ../dashboard.php?success=profile");
        } else {
            header("Location: ../dashboard.php?error=profile");
        }
    } else {
        header("Location: ../dashboard.php?error=profile");
    }
    
    $db->close();
}
?>