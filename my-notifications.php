<?php
session_start();
include('includes/config.php');
include('includes/notification-functions.php');

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patient') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// جلب الإشعارات
$notifications = getUserNotifications($con, $user_id, 'patient', $limit, $offset);

// جلب العدد الكلي للإشعارات
$total_query = "SELECT COUNT(*) as total FROM tbl_notifications WHERE user_id = ? AND user_role = 'patient' AND is_archived = 0";
$stmt = $con->prepare($total_query);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$total_result = $stmt->get_result();
$total = $total_result->fetch_assoc()['total'];
$total_pages = ceil($total / $limit);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الإشعارات - نظام حجز المواعيد</title>
    
    <link rel="stylesheet" href="../css/bootstrap.min.css">
    <link rel="stylesheet" href="../css/font-awesome.min.css">
    <link rel="stylesheet" href="../css/notifications.css">
    
    <style>
        .notifications-page {
            max-width: 800px;
            margin: 30px auto;
            background: white;
            border-radius: 15px;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .notifications-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .notifications-header h2 {
            margin: 0;
            font-size: 24px;
        }
        
        .notifications-actions {
            display: flex;
            gap: 10px;
        }
        
        .notifications-actions button {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 8px 15px;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .notifications-actions button:hover {
            background: rgba(255,255,255,0.3);
        }
        
        .notification-item {
            display: flex;
            padding: 20px;
            border-bottom: 1px solid #eee;
            transition: all 0.3s;
            cursor: pointer;
            position: relative;
        }
        
        .notification-item:hover {
            background: #f8f9fa;
        }
        
        .notification-item.unread {
            background: #e3f2fd;
            border-right: 4px solid #2196f3;
        }
        
        .notification-item.unread:hover {
            background: #bbdefb;
        }
        
        .notification-icon {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-left: 20px;
            font-size: 24px;
        }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        
        .notification-message {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
            line-height: 1.6;
        }
        
        .notification-meta {
            display: flex;
            gap: 20px;
            font-size: 12px;
            color: #999;
        }
        
        .notification-time {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .notification-badge {
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: bold;
        }
        
        .badge-high {
            background: #f8d7da;
            color: #721c24;
        }
        
        .badge-normal {
            background: #d4edda;
            color: #155724;
        }
        
        .notification-actions {
            position: absolute;
            left: 20px;
            top: 20px;
            opacity: 0;
            transition: opacity 0.3s;
        }
        
        .notification-item:hover .notification-actions {
            opacity: 1;
        }
        
        .notification-actions button {
            background: none;
            border: none;
            color: #999;
            cursor: pointer;
            font-size: 16px;
        }
        
        .notification-actions button:hover {
            color: #dc3545;
        }
        
        .empty-notifications {
            text-align: center;
            padding: 50px;
            color: #999;
        }
        
        .empty-notifications i {
            font-size: 80px;
            margin-bottom: 20px;
        }
        
        .pagination {
            justify-content: center;
            margin: 20px 0;
        }
        
        .filter-tabs {
            display: flex;
            border-bottom: 1px solid #dee2e6;
            background: #f8f9fa;
        }
        
        .filter-tab {
            padding: 12px 24px;
            cursor: pointer;
            border: none;
            background: none;
            font-size: 14px;
            font-weight: 500;
            color: #6c757d;
            transition: all 0.3s;
        }
        
        .filter-tab.active {
            color: #007bff;
            border-bottom: 2px solid #007bff;
            background: white;
        }
        
        .filter-tab:hover {
            color: #0056b3;
        }
        
        @media print {
            .no-print {
                display: none;
            }
        }
    </style>
</head>
<body>

<?php include('../includes/header.php'); ?>
<?php include('../includes/patient-sidebar.php'); ?>

<div class="content-wrapper">
    <div class="container-fluid">
        
        <div class="notifications-page">
            <div class="notifications-header">
                <h2><i class="fa fa-bell"></i> الإشعارات</h2>
                <div class="notifications-actions">
                    <button onclick="markAllAsRead()" title="تحديد الكل كمقروء">
                        <i class="fa fa-check-double"></i>
                    </button>
                    <button onclick="refreshNotifications()" title="تحديث">
                        <i class="fa fa-sync-alt"></i>
                    </button>
                </div>
            </div>
            
            <div class="filter-tabs">
                <button class="filter-tab active" data-filter="all">الكل</button>
                <button class="filter-tab" data-filter="unread">غير مقروءة</button>
                <button class="filter-tab" data-filter="reminder">تذكيرات</button>
                <button class="filter-tab" data-filter="system">إشعارات النظام</button>
            </div>
            
            <div class="notifications-list" id="notificationsList">
                <?php if($notifications->num_rows > 0): ?>
                    <?php while($notif = $notifications->fetch_assoc()): ?>
                        <div class="notification-item <?php echo $notif['is_read'] ? '' : 'unread'; ?>" 
                             data-id="<?php echo $notif['id']; ?>"
                             data-type="<?php echo $notif['notification_type']; ?>"
                             onclick="handleNotificationClick(<?php echo $notif['id']; ?>, '<?php echo $notif['action_url']; ?>')">
                            
                            <div class="notification-icon" style="background-color: <?php echo $notif['color']; ?>20; color: <?php echo $notif['color']; ?>">
                                <?php echo $notif['icon']; ?>
                            </div>
                            
                            <div class="notification-content">
                                <div class="notification-title">
                                    <?php echo $notif['title']; ?>
                                    <?php if($notif['priority'] == 'high' || $notif['priority'] == 'urgent'): ?>
                                        <span class="notification-badge badge-high">مهم</span>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="notification-message">
                                    <?php echo nl2br(htmlspecialchars($notif['message'])); ?>
                                </div>
                                
                                <div class="notification-meta">
                                    <span class="notification-time">
                                        <i class="fa fa-clock-o"></i>
                                        <?php 
                                        $time_ago = strtotime($notif['created_at']);
                                        $now = time();
                                        $diff = $now - $time_ago;
                                        
                                        if($diff < 60) {
                                            echo 'منذ لحظات';
                                        } elseif($diff < 3600) {
                                            $minutes = floor($diff / 60);
                                            echo "منذ $minutes دقيقة";
                                        } elseif($diff < 86400) {
                                            $hours = floor($diff / 3600);
                                            echo "منذ $hours ساعة";
                                        } else {
                                            $days = floor($diff / 86400);
                                            echo "منذ $days يوم";
                                        }
                                        ?>
                                    </span>
                                    
                                    <?php if($notif['action_text']): ?>
                                        <span class="notification-action">
                                            <i class="fa fa-link"></i>
                                            <?php echo $notif['action_text']; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="notification-actions">
                                <button onclick="deleteNotification(event, <?php echo $notif['id']; ?>)" title="حذف">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    <?php endwhile; ?>
                <?php else: ?>
                    <div class="empty-notifications">
                        <i class="fa fa-bell-slash"></i>
                        <h4>لا توجد إشعارات</h4>
                        <p>سيتم عرض الإشعارات والتذكيرات هنا</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <?php if($total_pages > 1): ?>
                <div class="pagination">
                    <ul class="pagination">
                        <?php for($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
        
    </div>
</div>

<script>
function markAllAsRead() {
    $.ajax({
        url: 'mark-notification-read.php',
        type: 'POST',
        data: { all: true },
        success: function() {
            location.reload();
        }
    });
}

function refreshNotifications() {
    location.reload();
}

function handleNotificationClick(id, url) {
    // تحديد الإشعار كمقروء
    $.ajax({
        url: 'mark-notification-read.php',
        type: 'POST',
        data: { id: id }
    });
    
    // التوجيه إلى الرابط إذا كان موجوداً
    if(url && url != '#' && url != '') {
        window.location.href = url;
    }
}

function deleteNotification(event, id) {
    event.stopPropagation();
    
    if(confirm('هل أنت متأكد من حذف هذا الإشعار؟')) {
        $.ajax({
            url: 'delete-notification.php',
            type: 'POST',
            data: { id: id },
            success: function() {
                location.reload();
            }
        });
    }
}

// تصفية الإشعارات
$('.filter-tab').click(function() {
    $('.filter-tab').removeClass('active');
    $(this).addClass('active');
    
    var filter = $(this).data('filter');
    
    if(filter == 'all') {
        $('.notification-item').show();
    } else if(filter == 'unread') {
        $('.notification-item').hide();
        $('.notification-item.unread').show();
    } else if(filter == 'reminder') {
        $('.notification-item').hide();
        $('.notification-item[data-type="reminder"]').show();
    } else if(filter == 'system') {
        $('.notification-item').hide();
        $('.notification-item[data-type="system"]').show();
    }
});
</script>

<?php include('includes/footer.php'); ?>
</body>
</html>
