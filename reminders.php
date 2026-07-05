<?php
// 1. الاتصال بقاعدة البيانات
include('include/config.php'); 

// 2. تحديد تاريخ الغد
$tomorrow = date("Y-m-d", strtotime("+1 day"));

// 3. الاستعلام (تأكدي من أسماء الجداول في قاعدة بياناتك)
$sql = "SELECT appointment.*, users.fullName as pName, doctors.doctorName as dName 
        FROM appointment 
        JOIN users ON users.id = appointment.userId 
        JOIN doctors ON doctors.id = appointment.doctorId 
        WHERE appointmentDate = '$tomorrow'";

$result = mysqli_query($con, $sql);

if(mysqli_num_rows($result) > 0) {
    echo "<div class='alert alert-info'>📅 تذكيرات لمواعيد الغد: $tomorrow</div>";
    
    // بداية الجدول بتنسيق أنيق
    echo "<table class='table table-hover' id='sample-table-1' style='width:100%; border-collapse: collapse; margin-top: 10px;'>
            <thead>
                <tr style='background-color: #f2f2f2; border-bottom: 2px solid #ddd;'>
                    <th style='padding: 10px; text-align: center;'>اسم المريض</th>
                    <th style='padding: 10px; text-align: center;'>اسم الطبيب</th>
                    <th style='padding: 10px; text-align: center;'>وقت الموعد</th>
                    <th style='padding: 10px; text-align: center;'>الحالة</th>
                </tr>
            </thead>
            <tbody>";

    while($row = mysqli_fetch_array($result)) {
        echo "<tr style='border-bottom: 1px solid #eee;'>
                <td style='padding: 15px;'>" . $row['pName'] . "</td>
                <td style='padding: 15px;'>د. " . $row['dName'] . "</td>
                <td style='padding: 10px;'>" . $row['appointmentTime'] . "</td>
                <td style='padding: 10px;'><span class='badge badge-success'>مؤكد</span></td>
              </tr>";
    }

    echo "</tbody></table>";
} else {
    echo "<div class='alert alert-warning'>لا توجد مواعيد محجوزة ليوم الغد.</div>";
}
?>

