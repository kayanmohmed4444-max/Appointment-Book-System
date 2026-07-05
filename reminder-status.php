<?php
session_start();
include('include/config.php');
?>
<center>
<h2 >حالةالتذكير</h2>

<table border="0" bordercolor="blue" cellpadding="20">
<tr>
<th>المستخدم</th>
<th>التاريخ</th>
<th>الحالة</th>
</tr>
</center>
<?php
$query=mysqli_query($con,"
SELECT users.fullName,appointment.appointmentDate,
appointment.reminder_status
FROM appointment
JOIN users ON users.id=appointment.userId
");

while($row=mysqli_fetch_array($query)){
?>
<tr>
<td><?php echo $row['fullName']; ?></td>
<td><?php echo $row['appointmentDate']; ?></td>
<td>
<?php
echo $row['reminder_status']==1 
? "<span style='color:green'>معروض</span>"
: "<span style='color:red'>لا حتى الان</span>";
?>
</td>
</tr>
<?php } ?>
</table>
