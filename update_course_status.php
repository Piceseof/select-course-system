<?php
require_once 'db_config.php';

// 更新所有待开放的课程为开放状态
$update_sql = "UPDATE CourseOfferings SET Status = 'open' WHERE Status = 'pending'";
$result = $conn->query($update_sql);

if ($result) {
    $affected_rows = $conn->affected_rows;
    echo "成功更新了 {$affected_rows} 门待开放课程为开放状态。";
} else {
    echo "更新失败: " . $conn->error;
}

$conn->close();
?> 