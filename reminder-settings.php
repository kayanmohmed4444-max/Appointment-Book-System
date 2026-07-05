<?php
session_start();
include('../includes/config.php');

if(!isset($_SESSION['user_id']) || $_SESSION['role'] != 'patient') {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// جلب الإعدادات الحالية
$query = "SELECT * FROM tbl_reminder_settings WHERE user_id = ? AND user_role = 'patient'";
$stmt = $con->prepare($query);
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

if($result->num_rows == 0) {
    // إنشاء إعدادات افتراضية
    $insert = "INSERT INTO tbl_reminder_settings (user_id, user_role) VALUES (?, 'patient')";
    $stmt = $con->prepare($insert);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    
    // إعادة الجلب
    $stmt = $con->prepare($query);
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
}

$settings = $result->fetch_assoc();

// تحديث الإعدادات
if(isset($_POST['save_settings'])) {
    $enable_reminders = isset($_POST['enable_reminders']) ? 1 : 0;
    $reminder_before_24h = isset($_POST['reminder_before_24h']) ? 1 : 0;
    $reminder_before_2h = isset($_POST['reminder_before_2h']) ? 1 : 0;
    $reminder_before_1h = isset($_POST['reminder_before_1h']) ? 1 : 0;
    $reminder_via_inapp = isset($_POST['reminder_via_inapp']) ? 1 : 0;
    $quiet_hours_start = $_POST['quiet_hours_start'];
    $quiet_hours_end = $_POST['quiet_hours_end'];
    
    $update = "UPDATE tbl_reminder_settings 
               SET enable_reminders = ?, reminder_before_24h = ?, reminder_before_2h = ?, 
                   reminder_before_1h = ?, reminder_via_inapp = ?, 
                   quiet_hours_start = ?, quiet_hours_end = ?
               WHERE user_id = ? AND user_role = 'patient'";
    
    $stmt = $con->prepare($update);
    $stmt->bind_param('iiiiisssi', 
        $enable_reminders, $reminder_before_24h, $reminder_before_2h, $reminder_before_1h,
        $reminder_via_inapp, $quiet_hours_start, $quiet_hours_end, $user_id
    );
    
    if($stmt->execute()) {
        $success = "تم حفظ الإعدادات بنجاح";
        // إعادة الجلب
        $stmt = $con->prepare($query);
        $stmt->bind_param('i', $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $settings = $result->fetch_assoc();
    } else {
        $error = "حدث خطأ في حفظ الإعدادات";
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>إعدادات التذكيرات</title>
    <link rel="stylesheet" href="../css/bootstrap.min.css">
    <link rel="stylesheet" href="../css/font-awesome.min.css">
</head>
<body>

<?php include('../includes/header.php'); ?>
<?php include('../includes/patient-sidebar.php'); ?>

<div class="content-wrapper">
    <div class="container-fluid">
        <div class="row">
            <div class="col-md-8 mx-auto">
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h4><i class="fa fa-bell"></i> إعدادات التذكيرات</h4>
                    </div>
                    <div class="card-body">
                        
                        <?php if(isset($success)): ?>
                            <div class="alert alert-success"><?php echo $success; ?></div>
                        <?php endif; ?>
                        
                        <?php if(isset($error)): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="enable_reminders" <?php echo $settings['enable_reminders'] ? 'checked' : ''; ?>>
                                    تفعيل التذكيرات
                                </label>
                                <small class="form-text text-muted">استلام تذكيرات قبل المواعيد</small>
                            </div>
                            
                            <h5 class="mt-4">مواعيد التذكيرات</h5>
                            <hr>
                            
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="reminder_before_24h" <?php echo $settings['reminder_before_24h'] ? 'checked' : ''; ?>>
                                    تذكير قبل 24 ساعة
                                </label>
                            </div>
                            
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="reminder_before_2h" <?php echo $settings['reminder_before_2h'] ? 'checked' : ''; ?>>
                                    تذكير قبل ساعتين
                                </label>
                            </div>
                            
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="reminder_before_1h" <?php echo $settings['reminder_before_1h'] ? 'checked' : ''; ?>>
                                    تذكير قبل ساعة
                                </label>
                            </div>
                            
                            <h5 class="mt-4">طريقة التذكير</h5>
                            <hr>
                            
                            <div class="form-group">
                                <label>
                                    <input type="checkbox" name="reminder_via_inapp" <?php echo $settings['reminder_via_inapp'] ? 'checked' : ''; ?> disabled>
                                    داخل النظام (إجباري)
                                </label>
                                <small class="form-text text-muted">التذكيرات داخل النظام تعمل دائماً</small>
                            </div>
                            
                            <h5 class="mt-4">أوقات الهدوء</h5>
                            <hr>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>من الساعة</label>
                                        <input type="time" name="quiet_hours_start" class="form-control" 
                                               value="<?php echo $settings['quiet_hours_start']; ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <label>إلى الساعة</label>
                                        <input type="time" name="quiet_hours_end" class="form-control" 
                                               value="<?php echo $settings['quiet_hours_end']; ?>">
                                    </div>
                                </div>
                                <small class="text-muted">لن يتم إرسال تذكيرات خلال هذه الأوقات</small>
                            </div>
                            
                            <button type="submit" name="save_settings" class="btn btn-primary mt-4">
                                <i class="fa fa-save"></i> حفظ الإعدادات
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include('../includes/footer.php'); ?>
</body>
</html>
