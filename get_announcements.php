<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录
if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access'
    ]);
    exit;
}

// 获取最新公告
$announcements_stmt = $conn->query("
    SELECT AnnouncementID, Title, Content, PublishTime, IsImportant
    FROM Announcements
    WHERE IsActive = 1
    ORDER BY IsImportant DESC, PublishTime DESC
    LIMIT 10
");

$announcements = [];
if ($announcements_stmt) {
    while ($row = $announcements_stmt->fetch_assoc()) {
        $announcements[] = $row;
    }
}

// 返回JSON格式的数据
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'announcements' => $announcements
]);

// 关闭数据库连接
$conn->close();
?> 