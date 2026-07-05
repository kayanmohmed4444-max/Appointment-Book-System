<?php
/**
 * دوال الإشعارات المساعدة
 */

/**
 * جلب إشعارات المستخدم
 */
function getUserNotifications($con, $user_id, $user_role, $limit = 20, $offset = 0) {
    $query = "SELECT * FROM tbl_notifications 
              WHERE user_id = ? AND user_role = ? 
              ORDER BY created_at DESC 
              LIMIT ? OFFSET ?";
    
    $stmt = $con->prepare($query);
    $stmt->bind_param('isii', $user_id, $user_role, $limit, $offset);
    $stmt->execute();
    return $stmt->get_result();
}

/**
 * جلب عدد الإشعارات غير المقروءة
 */
function getUnreadNotificationCount($con, $user_id, $user_role) {
    $query = "SELECT COUNT(*) as count FROM tbl_notifications 
              WHERE user_id = ? AND user_role = ? AND is_read = 0 AND is_archived = 0";
    
    $stmt = $con->prepare($query);
    $stmt->bind_param('is', $user_id, $user_role);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    return $row['count'];
}

/**
 * تحديد إشعار كمقروء
 */
function markNotificationAsRead($con, $notification_id, $user_id) {
    $query = "UPDATE tbl_notifications 
              SET is_read = 1, read_at = NOW() 
              WHERE id = ? AND user_id = ?";
    
    $stmt = $con->prepare($query);
    $stmt->bind_param('ii', $notification_id, $user_id);
    return $stmt->execute();
}

/**
 * تحديد جميع إشعارات المستخدم كمقروءة
 */
function markAllNotificationsAsRead($con, $user_id, $user_role) {
    $query = "UPDATE tbl_notifications 
              SET is_read = 1, read_at = NOW() 
              WHERE user_id = ? AND user_role = ? AND is_read = 0";
    
    $stmt = $con->prepare($query);
    $stmt->bind_param('is', $user_id, $user_role);
    return $stmt->execute();
}

/**
 * حذف إشعار
 */
function deleteNotification($con, $notification_id, $user_id) {
    $query = "UPDATE tbl_notifications SET is_archived = 1 WHERE id = ? AND user_id = ?";
    $stmt = $con->prepare($query);
    $stmt->bind_param('ii', $notification_id, $user_id);
    return $stmt->execute();
}

/**
 * إضافة إشعار مخصص
 */
function addCustomNotification($con, $user_id, $user_role, $title, $message, $type = 'general', $priority = 'normal') {
    $insert = "INSERT INTO tbl_notifications (user_id, user_role, notification_type, title, message, priority) 
               VALUES (?, ?, ?, ?, ?, ?)";
    
    $stmt = $con->prepare($insert);
    $stmt->bind_param('isssss', $user_id, $user_role, $type, $title, $message, $priority);
    return $stmt->execute();
}

/**
 * عرض أيقونة الإشعارات في رأس الصفحة
 */
function renderNotificationBell($con, $user_id, $user_role) {
    $unread_count = getUnreadNotificationCount($con, $user_id, $user_role);
    ?>
    <div class="notification-bell dropdown">
        <button class="btn btn-link nav-link dropdown-toggle" type="button" id="notificationDropdown" data-toggle="dropdown">
            <i class="fa fa-bell"></i>
            <?php if($unread_count > 0): ?>
                <span class="badge badge-danger notification-badge"><?php echo $unread_count; ?></span>
            <?php endif; ?>
        </button>
        <div class="dropdown-menu dropdown-menu-left notification-dropdown" aria-labelledby="notificationDropdown">
            <div class="dropdown-header d-flex justify-content-between">
                <span>الإشعارات</span>
                <?php if($unread_count > 0): ?>
                    <a href="#" onclick="markAllRead()" class="text-primary">تحديد الكل كمقروء</a>
                <?php endif; ?>
            </div>
            <div class="notification-list" id="notificationList">
                <div class="text-center p-3">
                    <i class="fa fa-spinner fa-spin"></i> جاري التحميل...
                </div>
            </div>
            <div class="dropdown-footer text-center">
                <a href="my-notifications.php" class="btn btn-sm btn-primary">عرض كل الإشعارات</a>
            </div>
        </div>
    </div>
    
    <script>
    $(document).ready(function() {
        loadNotifications();
        
        // تحديث الإشعارات كل 30 ثانية
        setInterval(loadNotifications, 30000);
    });
    
    function loadNotifications() {
        $.ajax({
            url: 'api/get-notifications.php',
            type: 'GET',
            dataType: 'json',
            success: function(data) {
                let html = '';
                if(data.notifications.length > 0) {
                    data.notifications.forEach(function(notif) {
                        html += `
                            <a class="dropdown-item notification-item ${notif.is_read == 0 ? 'unread' : ''}" 
                               href="${notif.action_url || '#'}" 
                               onclick="markRead(${notif.id})">
                                <div class="notification-icon" style="background-color: ${notif.color}20; color: ${notif.color}">
                                    ${notif.icon}
                                </div>
                                <div class="notification-content">
                                    <div class="notification-title">${notif.title}</div>
                                    <div class="notification-message">${notif.message.substring(0, 50)}...</div>
                                    <div class="notification-time">${notif.time_ago}</div>
                                </div>
                            </a>
                        `;
                    });
                } else {
                    html = '<div class="text-center p-3">لا توجد إشعارات</div>';
                }
                $('#notificationList').html(html);
                
                // تحديث العداد
                if(data.unread_count > 0) {
                    $('.notification-badge').text(data.unread_count).show();
                } else {
                    $('.notification-badge').hide();
                }
            }
        });
    }
    
    function markRead(id) {
        $.ajax({
            url: 'mark-notification-read.php',
            type: 'POST',
            data: { id: id }
        });
    }
    
    function markAllRead() {
        $.ajax({
            url: 'mark-notification-read.php',
            type: 'POST',
            data: { all: true },
            success: function() {
                loadNotifications();
            }
        });
    }
    </script>
    
    <style>
    .notification-bell {
        position: relative;
        margin-left: 15px;
    }
    .notification-badge {
        position: absolute;
        top: 0;
        right: 0;
        font-size: 10px;
        padding: 2px 5px;
    }
    .notification-dropdown {
        width: 350px;
        padding: 0;
        max-height: 400px;
        overflow-y: auto;
    }
    .notification-item {
        display: flex;
        padding: 10px;
        border-bottom: 1px solid #eee;
        transition: background 0.3s;
    }
    .notification-item:hover {
        background: #f8f9fa;
    }
    .notification-item.unread {
        background: #e8f4fd;
    }
    .notification-icon {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-left: 10px;
        font-size: 20px;
    }
    .notification-content {
        flex: 1;
    }
    .notification-title {
        font-weight: bold;
        font-size: 14px;
    }
    .notification-message {
        font-size: 12px;
        color: #666;
    }
    .notification-time {
        font-size: 10px;
        color: #999;
        margin-top: 5px;
    }
    .dropdown-footer {
        padding: 10px;
        border-top: 1px solid #eee;
    }
    </style>
    <?php
}
?>
