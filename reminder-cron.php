<?php
/**
 * ملف التشغيل التلقائي للتذكيرات
 * يجب تشغيل هذا الملف كل دقيقة عبر Cron Job
 * 
 * في cPanel: */1 * * * * php /path/to/hospital/includes/reminder-cron.php
 */

require_once 'config.php';
require_once 'reminder-system.php';
require_once 'notification-functions.php';

// إنشاء سجل للتشغيل
$log_file = dirname(__DIR__) . '/logs/reminder_cron.log';
$log_dir = dirname($log_file);

// إنشاء مجلد logs إذا لم يكن موجوداً
if(!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

function writeLog($message) {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    file_put_contents($log_file, "[$timestamp] $message" . PHP_EOL, FILE_APPEND);
}

writeLog("بدء تشغيل نظام التذكيرات التلقائي");

try {
    $reminderSystem = new ReminderSystem($con);
    
    // تفعيل وضع التصحيح للتجربة
    if(isset($_GET['debug']) && $_GET['debug'] == 1) {
        $reminderSystem->setDebugMode(true);
        writeLog("وضع التصحيح مفعل");
    }
    
    // معالجة التذكيرات المستحقة
    $result = $reminderSystem->processDueReminders();
    
    writeLog("تمت المعالجة: {$result['processed']} تذكير ناجح, {$result['failed']} فاشل");
    
    // تنظيف التذكيرات القديمة (أكثر من 30 يوماً)
    $cleanup = "DELETE FROM tbl_reminders WHERE reminder_time < DATE_SUB(NOW(), INTERVAL 30 DAY) AND sent_status IN ('sent', 'failed', 'cancelled')";
    $con->query($cleanup);
    $deleted = $con->affected_rows;
    
    if($deleted > 0) {
        writeLog("تم حذف $deleted تذكير قديم");
    }
    
} catch(Exception $e) {
    writeLog("خطأ: " . $e->getMessage());
}

writeLog("انتهى التشغيل");
?>
