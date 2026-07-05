<?php
/**
 * نظام التذكيرات الآلي - Auto Reminder System
 * @author: نظام حجز مواعيد العيادات - محافظة حجة
 * @version: 2.0
 */

class ReminderSystem {
    private $con;
    private $debug_mode = false;
    
    public function __construct($db_connection) {
        $this->con = $db_connection;
    }
    
    /**
     * إنشاء تذكيرات للمواعيد الجديدة
     */
    public function createRemindersForAppointment($appointment_id) {
        $query = "SELECT a.*, p.UserID as patient_user_id, d.UserID as doctor_user_id,
                         p.PatientName, p.PatientEmail, p.PatientMobile,
                         d.DocName, TIMESTAMPDIFF(HOUR, NOW(), CONCAT(a.appointment_date, ' ', a.appointment_time)) as hours_until
                  FROM tblappointment a
                  JOIN tblpatients p ON a.patient_id = p.ID
                  JOIN tbldoctors d ON a.doctor_id = d.id
                  WHERE a.id = ?";
        
        $stmt = $this->con->prepare($query);
        $stmt->bind_param('i', $appointment_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $appointment = $result->fetch_assoc();
        
        if(!$appointment) return false;
        
        $reminder_times = [];
        $appointment_datetime = $appointment['appointment_date'] . ' ' . $appointment['appointment_time'];
        $appointment_timestamp = strtotime($appointment_datetime);
        
        // تذكير قبل 24 ساعة
        $reminder_times[] = [
            'type' => 'before_24h',
            'time' => date('Y-m-d H:i:s', $appointment_timestamp - (24 * 3600)),
            'message' => "تذكير: لديك موعد غداً مع د. " . $appointment['DocName']
        ];
        
        // تذكير قبل ساعتين
        $reminder_times[] = [
            'type' => 'before_2h',
            'time' => date('Y-m-d H:i:s', $appointment_timestamp - (2 * 3600)),
            'message' => "تذكير: موعدك بعد ساعتين مع د. " . $appointment['DocName']
        ];
        
        // تذكير قبل ساعة
        $reminder_times[] = [
            'type' => 'before_1h',
            'time' => date('Y-m-d H:i:s', $appointment_timestamp - 3600),
            'message' => "تذكير: موعدك بعد ساعة مع د. " . $appointment['DocName']
        ];
        
        // حفظ التذكيرات في قاعدة البيانات
        foreach($reminder_times as $reminder) {
            // التحقق من أن وقت التذكير في المستقبل
            if(strtotime($reminder['time']) > time()) {
                $insert = "INSERT INTO tbl_reminders (appointment_id, reminder_type, reminder_time, sent_status) 
                           VALUES (?, ?, ?, 'pending')";
                $stmt = $this->con->prepare($insert);
                $stmt->bind_param('iss', $appointment_id, $reminder['type'], $reminder['time']);
                $stmt->execute();
            }
        }
        
        return true;
    }
    
    /**
     * معالجة التذكيرات المستحقة (يجري كل دقيقة)
     */
    public function processDueReminders() {
        $now = date('Y-m-d H:i:s');
        
        // جلب التذكيرات المستحقة
        $query = "SELECT r.*, a.patient_id, a.doctor_id, a.appointment_date, a.appointment_time,
                         p.UserID as patient_user_id, p.PatientName, p.PatientEmail, p.PatientMobile,
                         d.DocName, d.UserID as doctor_user_id,
                         rs.enable_reminders, rs.reminder_via_inapp
                  FROM tbl_reminders r
                  JOIN tblappointment a ON r.appointment_id = a.id
                  JOIN tblpatients p ON a.patient_id = p.ID
                  JOIN tbldoctors d ON a.doctor_id = d.id
                  LEFT JOIN tbl_reminder_settings rs ON rs.user_id = p.UserID AND rs.user_role = 'patient'
                  WHERE r.reminder_time <= ? 
                  AND r.sent_status = 'pending'
                  AND a.status IN ('Confirmed', 'Pending')
                  AND (rs.enable_reminders = 1 OR rs.enable_reminders IS NULL)
                  ORDER BY r.reminder_time ASC";
        
        $stmt = $this->con->prepare($query);
        $stmt->bind_param('s', $now);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $processed = 0;
        $failed = 0;
        
        while($reminder = $result->fetch_assoc()) {
            // التحقق من أوقات الهدوء (quiet hours)
            if($this->isQuietHours($reminder['patient_user_id'])) {
                // تأجيل التذكير ساعة
                $this->postponeReminder($reminder['id'], 3600);
                continue;
            }
            
            // إرسال التذكير داخل النظام
            $notification_result = $this->sendInAppNotification($reminder);
            
            if($notification_result['success']) {
                // تحديث حالة التذكير
                $update = "UPDATE tbl_reminders 
                           SET sent_status = 'sent', sent_at = NOW(), retry_count = retry_count + 1
                           WHERE id = ?";
                $stmt2 = $this->con->prepare($update);
                $stmt2->bind_param('i', $reminder['id']);
                $stmt2->execute();
                
                // تسجيل في سجل التذكيرات
                $this->logReminderAction($reminder['id'], $notification_result['notification_id'], 
                                          $reminder['patient_user_id'], 'sent', 'تم إرسال التذكير بنجاح');
                
                $processed++;
            } else {
                // فشل في الإرسال
                $retry_count = $reminder['retry_count'] + 1;
                
                if($retry_count >= $reminder['max_retries']) {
                    $update = "UPDATE tbl_reminders SET sent_status = 'failed', error_message = ? WHERE id = ?";
                    $stmt2 = $this->con->prepare($update);
                    $stmt2->bind_param('si', $notification_result['error'], $reminder['id']);
                    $stmt2->execute();
                } else {
                    $update = "UPDATE tbl_reminders SET retry_count = ? WHERE id = ?";
                    $stmt2 = $this->con->prepare($update);
                    $stmt2->bind_param('ii', $retry_count, $reminder['id']);
                    $stmt2->execute();
                }
                
                $failed++;
            }
        }
        
        return ['processed' => $processed, 'failed' => $failed];
    }
    
    /**
     * إرسال إشعار داخل النظام
     */
    private function sendInAppNotification($reminder) {
        // إنشاء عنوان مناسب حسب نوع التذكير
        $title = $this->getNotificationTitle($reminder['reminder_type']);
        
        // إنشاء رسالة مناسبة
        $message = $this->formatReminderMessage($reminder);
        
        // إنشاء رابط الإجراء
        $action_url = 'patient/appointment-details.php?id=' . $reminder['appointment_id'];
        $action_text = 'عرض التفاصيل';
        
        // اختيار الأيقونة واللون
        switch($reminder['reminder_type']) {
            case 'before_24h':
                $icon = '📅';
                $color = '#17a2b8';
                break;
            case 'before_2h':
                $icon = '⏰';
                $color = '#ffc107';
                break;
            case 'before_1h':
                $icon = '⚠️';
                $color = '#dc3545';
                break;
            default:
                $icon = '🔔';
                $color = '#007bff';
        }
        
        // إدراج الإشعار في قاعدة البيانات
        $insert = "INSERT INTO tbl_notifications 
                   (user_id, user_role, notification_type, title, message, 
                    reference_id, reference_type, action_url, action_text, icon, color)
                   VALUES (?, 'patient', 'reminder', ?, ?, ?, 'appointment', ?, ?, ?, ?)";
        
        $stmt = $this->con->prepare($insert);
        $stmt->bind_param('ississss', 
            $reminder['patient_user_id'],
            $title,
            $message,
            $reminder['appointment_id'],
            $action_url,
            $action_text,
            $icon,
            $color
        );
        
        if($stmt->execute()) {
            $notification_id = $this->con->insert_id;
            
            // تحديث معلومات آخر تذكير في الموعد
            $update = "UPDATE tblappointment 
                       SET last_reminder_sent = NOW(), reminder_count = reminder_count + 1 
                       WHERE id = ?";
            $stmt2 = $this->con->prepare($update);
            $stmt2->bind_param('i', $reminder['appointment_id']);
            $stmt2->execute();
            
            return [
                'success' => true,
                'notification_id' => $notification_id,
                'error' => null
            ];
        } else {
            return [
                'success' => false,
                'notification_id' => null,
                'error' => $this->con->error
            ];
        }
    }
    
    /**
     * الحصول على عنوان الإشعار حسب نوع التذكير
     */
    private function getNotificationTitle($reminder_type) {
        switch($reminder_type) {
            case 'before_24h':
                return '📅 تذكير بموعد غد';
            case 'before_2h':
                return '⏰ موعدك بعد ساعتين';
            case 'before_1h':
                return '⚠️ موعدك بعد ساعة';
            default:
                return '🔔 تذكير موعد';
        }
    }
    
    /**
     * تنسيق رسالة التذكير
     */
    private function formatReminderMessage($reminder) {
        $appointment_time = date('h:i A', strtotime($reminder['appointment_time']));
        $appointment_date = date('d/m/Y', strtotime($reminder['appointment_date']));
        
        switch($reminder['reminder_type']) {
            case 'before_24h':
                return "عزيزي {$reminder['PatientName']}، نذكرك بموعدك غداً {$appointment_date} الساعة {$appointment_time} مع د. {$reminder['DocName']}. يرجى الحضور قبل الموعد بـ 15 دقيقة.";
            
            case 'before_2h':
                return "تذكير: موعدك مع د. {$reminder['DocName']} بعد ساعتين ({$appointment_time}). يرجى التوجه إلى العيادة.";
            
            case 'before_1h':
                return "تنبيه: موعدك بعد ساعة مع د. {$reminder['DocName']}. يرجى الاستعداد والتوجه إلى العيادة.";
            
            default:
                return "لديك موعد {$appointment_date} الساعة {$appointment_time} مع د. {$reminder['DocName']}";
        }
    }
    
    /**
     * التحقق من أوقات الهدوء
     */
    private function isQuietHours($user_id) {
        $query = "SELECT quiet_hours_start, quiet_hours_end FROM tbl_reminder_settings WHERE user_id = ? AND user_role = 'patient'";
        $stmt = $this->con->prepare($query);
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $settings = $result->fetch_assoc();
        
        if(!$settings) return false;
        
        $current_time = date('H:i:s');
        
        if($settings['quiet_hours_start'] < $settings['quiet_hours_end']) {
            // نفس اليوم
            return ($current_time >= $settings['quiet_hours_start'] && $current_time < $settings['quiet_hours_end']);
        } else {
            // عبر منتصف الليل
            return ($current_time >= $settings['quiet_hours_start'] || $current_time < $settings['quiet_hours_end']);
        }
    }
    
    /**
     * تأجيل تذكير
     */
    private function postponeReminder($reminder_id, $seconds) {
        $new_time = date('Y-m-d H:i:s', time() + $seconds);
        $update = "UPDATE tbl_reminders SET reminder_time = ? WHERE id = ?";
        $stmt = $this->con->prepare($update);
        $stmt->bind_param('si', $new_time, $reminder_id);
        return $stmt->execute();
    }
    
    /**
     * تسجيل إجراء في سجل التذكيرات
     */
    private function logReminderAction($reminder_id, $notification_id, $user_id, $action, $details) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        
        $insert = "INSERT INTO tbl_reminder_logs (reminder_id, notification_id, user_id, action, details, ip_address) 
                   VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $this->con->prepare($insert);
        $stmt->bind_param('iiisss', $reminder_id, $notification_id, $user_id, $action, $details, $ip);
        return $stmt->execute();
    }
    
    /**
     * إلغاء تذكيرات موعد معين
     */
    public function cancelRemindersForAppointment($appointment_id) {
        $update = "UPDATE tbl_reminders SET sent_status = 'cancelled' WHERE appointment_id = ? AND sent_status = 'pending'";
        $stmt = $this->con->prepare($update);
        $stmt->bind_param('i', $appointment_id);
        return $stmt->execute();
    }
    
    /**
     * الحصول على إحصائيات التذكيرات
     */
    public function getReminderStats($days = 7) {
        $stats = [];
        
        // إجمالي التذكيرات
        $query = "SELECT 
                    COUNT(*) as total,
                    SUM(CASE WHEN sent_status = 'sent' THEN 1 ELSE 0 END) as sent,
                    SUM(CASE WHEN sent_status = 'pending' THEN 1 ELSE 0 END) as pending,
                    SUM(CASE WHEN sent_status = 'failed' THEN 1 ELSE 0 END) as failed,
                    SUM(CASE WHEN sent_status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
                  FROM tbl_reminders
                  WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)";
        
        $stmt = $this->con->prepare($query);
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $result = $stmt->get_result();
        $stats['overall'] = $result->fetch_assoc();
        
        // تذكيرات اليوم
        $query = "SELECT COUNT(*) as today FROM tbl_reminders WHERE DATE(reminder_time) = CURDATE()";
        $result = $this->con->query($query);
        $stats['today'] = $result->fetch_assoc()['today'];
        
        // تذكيرات الغد
        $query = "SELECT COUNT(*) as tomorrow FROM tbl_reminders WHERE DATE(reminder_time) = DATE_ADD(CURDATE(), INTERVAL 1 DAY)";
        $result = $this->con->query($query);
        $stats['tomorrow'] = $result->fetch_assoc()['tomorrow'];
        
        return $stats;
    }
    
    /**
     * تفعيل وضع التصحيح
     */
    public function setDebugMode($mode = true) {
        $this->debug_mode = $mode;
    }
}

/**
 * دالة مساعدة لإنشاء تذكيرات بعد حجز موعد
 */
function createRemindersForNewAppointment($con, $appointment_id) {
    $reminderSystem = new ReminderSystem($con);
    return $reminderSystem->createRemindersForAppointment($appointment_id);
}

/**
 * دالة مساعدة لإلغاء تذكيرات موعد
 */
function cancelRemindersForAppointment($con, $appointment_id) {
    $reminderSystem = new ReminderSystem($con);
    return $reminderSystem->cancelRemindersForAppointment($appointment_id);
}
?>
