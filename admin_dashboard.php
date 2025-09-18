<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为管理员
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'admin') {
    header('Location: login.php');
    exit;
}

// 获取管理员信息
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("
    SELECT a.*, u.Username, u.Email, u.Phone
    FROM Administrators a
    JOIN Users u ON a.UserID = u.UserID
    WHERE a.UserID = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$admin = $result->fetch_assoc();

// 获取系统统计信息
$stats = [];

// 用户数量统计
$users_stmt = $conn->query("
    SELECT UserType, COUNT(*) as count
    FROM Users
    GROUP BY UserType
");
while ($row = $users_stmt->fetch_assoc()) {
    $stats['users'][$row['UserType']] = $row['count'];
}

// 课程统计
$courses_stmt = $conn->query("
    SELECT COUNT(*) as total_courses FROM Courses;
");
$stats['courses']['total'] = $courses_stmt->fetch_assoc()['total_courses'];

$active_courses_stmt = $conn->query("
    SELECT COUNT(*) as active_courses FROM Courses WHERE Status = 1;
");
$stats['courses']['active'] = $active_courses_stmt->fetch_assoc()['active_courses'];

// 选课统计
$selections_stmt = $conn->query("
    SELECT COUNT(*) as total_selections FROM CourseSelections;
");
$stats['selections']['total'] = $selections_stmt->fetch_assoc()['total_selections'];

// 最近的系统日志
$logs_stmt = $conn->query("
    SELECT sl.*, u.Username
    FROM SystemLogs sl
    JOIN Users u ON sl.UserID = u.UserID
    ORDER BY sl.OperationTime DESC
    LIMIT 10
");
$logs = [];
while ($row = $logs_stmt->fetch_assoc()) {
    $logs[] = $row;
}

// 关闭数据库连接
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>管理员主页 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <!-- 科技感背景元素 -->
    <div class="grid-lines"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    <div class="main-container">
        <div class="header">
            <h1>选课系统 - 管理员界面</h1>
            <a href="logout.php" class="logout-btn">退出登录</a>
        </div>
        
        <div class="user-info">
            <h2>管理员信息</h2>
            <p><strong>管理员编号:</strong> <?php echo $admin['AdminNumber']; ?></p>
            <p><strong>姓名:</strong> <?php echo $admin['Name']; ?></p>
            <p><strong>部门:</strong> <?php echo $admin['Department'] ?? '未设置'; ?></p>
            <p><strong>职位:</strong> <?php echo $admin['Position'] ?? '未设置'; ?></p>
            <p><strong>入职日期:</strong> <?php echo $admin['HireDate']; ?></p>
            <p><strong>邮箱:</strong> <?php echo $admin['Email']; ?></p>
            <p><strong>手机:</strong> <?php echo $admin['Phone'] ?? '未设置'; ?></p>
        </div>
        
        <div class="section" style="display: flex; flex-wrap: wrap; gap: 20px; justify-content: space-between;">
            <div style="background-color: #f8f9fa; padding: 20px; border-radius: 5px; flex: 1; min-width: 200px;">
                <h3 style="margin-top: 0;">用户统计</h3>
                <p><strong>学生:</strong> <?php echo $stats['users']['student'] ?? 0; ?></p>
                <p><strong>教师:</strong> <?php echo $stats['users']['teacher'] ?? 0; ?></p>
                <p><strong>管理员:</strong> <?php echo $stats['users']['admin'] ?? 0; ?></p>
                <p><strong>总用户数:</strong> <?php echo array_sum($stats['users'] ?? []); ?></p>
            </div>
            
            <div style="background-color: #f8f9fa; padding: 20px; border-radius: 5px; flex: 1; min-width: 200px;">
                <h3 style="margin-top: 0;">课程统计</h3>
                <p><strong>总课程数:</strong> <?php echo $stats['courses']['total'] ?? 0; ?></p>
                <p><strong>活跃课程:</strong> <?php echo $stats['courses']['active'] ?? 0; ?></p>
                <p><strong>选课记录:</strong> <?php echo $stats['selections']['total'] ?? 0; ?></p>
            </div>
        </div>
        
        <div class="section">
            <h2>快速操作</h2>
            <div style="display: flex; flex-wrap: wrap; gap: 15px; margin-top: 20px;">
                <a href="manage_users.php" style="flex: 1; min-width: 150px; background-color: #3498db; color: white; padding: 15px; text-align: center; border-radius: 5px; text-decoration: none; font-weight: 500;">用户管理</a>
                <a href="manage_courses.php" style="flex: 1; min-width: 150px; background-color: #2ecc71; color: white; padding: 15px; text-align: center; border-radius: 5px; text-decoration: none; font-weight: 500;">课程管理</a>
                <a href="manage_departments.php" style="flex: 1; min-width: 150px; background-color: #9b59b6; color: white; padding: 15px; text-align: center; border-radius: 5px; text-decoration: none; font-weight: 500;">院系管理</a>
                <a href="system_logs.php" style="flex: 1; min-width: 150px; background-color: #e74c3c; color: white; padding: 15px; text-align: center; border-radius: 5px; text-decoration: none; font-weight: 500;">系统日志</a>
            </div>
        </div>
        
        <div class="section">
            <h2>最近操作日志</h2>
            <table style="width: 100%; border-collapse: collapse; margin-top: 20px;">
                <thead>
                    <tr style="background-color: #f8f9fa;">
                        <th style="padding: 10px; border: 1px solid #ddd; text-align: left;">用户</th>
                        <th style="padding: 10px; border: 1px solid #ddd; text-align: left;">类型</th>
                        <th style="padding: 10px; border: 1px solid #ddd; text-align: left;">操作</th>
                        <th style="padding: 10px; border: 1px solid #ddd; text-align: left;">时间</th>
                        <th style="padding: 10px; border: 1px solid #ddd; text-align: left;">IP地址</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="5" style="padding: 10px; border: 1px solid #ddd; text-align: center;">暂无日志记录</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td style="padding: 10px; border: 1px solid #ddd;"><?php echo $log['Username']; ?></td>
                                <td style="padding: 10px; border: 1px solid #ddd;"><?php echo $log['LogType']; ?></td>
                                <td style="padding: 10px; border: 1px solid #ddd;"><?php echo $log['Operation']; ?></td>
                                <td style="padding: 10px; border: 1px solid #ddd;"><?php echo $log['OperationTime']; ?></td>
                                <td style="padding: 10px; border: 1px solid #ddd;"><?php echo $log['IPAddress']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html> 