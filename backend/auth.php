<?php
include "config.php";

if ($_POST['action'] === 'register') {
    $name = $_POST['fullname'];
    $add = $_POST['add_no'];
    $pass = password_hash($_POST['password'], PASSWORD_DEFAULT);

    $stmt = $db->prepare("INSERT INTO users (fullname, add_no, password) VALUES (?, ?, ?)");
    $stmt->bindValue(1, $name);
    $stmt->bindValue(2, $add);
    $stmt->bindValue(3, $pass);
    $stmt->execute();
    header("Location: ../index.html");
}

if ($_POST['action'] === 'login') {
    $add = $_POST['add_no'];
    $pass = $_POST['password'];

    $user = $db->querySingle("SELECT * FROM users WHERE add_no='$add'", true);

    if ($user && password_verify($pass, $user['password'])) {
        $_SESSION['user'] = $user;
        if ($user['role'] === 'admin') {
            header("Location: ../admin_dashboard.php");
        } else {
            header("Location: ../dashboard.php");
        }
    } else {
        echo "Invalid login";
    }
}
