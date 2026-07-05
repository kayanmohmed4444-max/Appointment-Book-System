<?php
session_start();
include ('includes/config.php');
include ('includes/notification-functions.php');

header('Content-Type: application/json');

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patient') {
    echo json_encode(['success' => false, 'message' => 'غير مصرح']);
    exit;
}

$user_id = $_SESSION['user_id'];

if(isset($_POST['id'])) {
    $notification_id = intval($_POST['id']);
    $result = markNotificationAsRead($con, $notification_id, $user_id);
    echo json_encode(['success' => $result]);
    
} elseif(isset($_POST['all'])) {
    $result = markAllNotificationsAsRead($con, $user_id, 'patient');
    echo json_encode(['success' => $result]);
    
} else {
    echo json_encode(['success' => false, 'message' => 'بيانات غير كاملة']);
}
?>
