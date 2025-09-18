<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

// 获取教师信息
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("
    SELECT t.*, u.Username, u.Email, u.Phone, d.DepartmentName 
    FROM Teachers t
    JOIN Users u ON t.UserID = u.UserID
    LEFT JOIN Departments d ON t.DepartmentID = d.DepartmentID
    WHERE t.UserID = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$teacher = $result->fetch_assoc();

// 获取教师授课信息
$courses_stmt = $conn->prepare("
    SELECT c.CourseCode, c.CourseName, c.Credits, c.Hours,
           co.OfferingID, co.MaxStudents, co.CurrentStudents, co.Status
    FROM CourseOfferings co
    JOIN Courses c ON co.CourseID = c.CourseID
    WHERE co.TeacherID = ?
    ORDER BY co.Status
");
$courses_stmt->bind_param("i", $teacher['TeacherID']);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result();
$courses = [];
while ($row = $courses_result->fetch_assoc()) {
    $courses[] = $row;
}

// 获取最近公告
$announcements_stmt = $conn->prepare("
    SELECT AnnouncementID, Title, PublishTime, IsImportant, IsActive
    FROM Announcements
    WHERE PublisherID = ?
    ORDER BY PublishTime DESC
    LIMIT 5
");
$announcements_stmt->bind_param("i", $user_id);
$announcements_stmt->execute();
$announcements_result = $announcements_stmt->get_result();
$announcements = [];
while ($row = $announcements_result->fetch_assoc()) {
    $announcements[] = $row;
}

// 关闭数据库连接
$stmt->close();
$courses_stmt->close();
$announcements_stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>教师主页 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        /* 整体容器样式 */
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f5f7fa;
            color: #333;
        }
        
        .dashboard-container {
            display: flex;
            height: 100vh;
        }
        
        /* 左侧边栏样式 */
        .sidebar {
            width: 250px;
            background: rgba(26, 26, 46, 0.95);
            color: white;
            padding: 20px 0;
            overflow-y: auto;
            border-radius: 0 10px 10px 0;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            position: fixed;
            height: 100%;
            z-index: 100;
        }
        
        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
        }
        
        .sidebar-header h2 {
            margin-bottom: 5px;
            font-size: 20px;
        }
        
        .sidebar-header p {
            margin: 0;
            opacity: 0.7;
            font-size: 14px;
        }
        
        .menu-section {
            margin-bottom: 20px;
        }
        
        .menu-section-title {
            padding: 10px 20px;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 1px;
            opacity: 0.5;
        }
        
        .menu-item {
            padding: 12px 20px;
            cursor: pointer;
            position: relative;
            display: flex;
            align-items: center;
            transition: all 0.3s ease;
        }
        
        .menu-item:hover {
            background: rgba(255, 255, 255, 0.1);
        }
        
        .menu-item.active {
            background: rgba(255, 255, 255, 0.05);
            border-left: 4px solid #3498db;
        }
        
        .menu-item.active::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: #3498db;
        }
        
        .menu-item i {
            margin-right: 10px;
            font-size: 18px;
            width: 20px;
            text-align: center;
        }
        
        .logout-item {
            margin-top: auto;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            padding-top: 10px;
            color: #e74c3c;
        }
        
        /* 右侧内容区样式 */
        .content-area {
            flex: 1;
            padding: 20px;
            margin-left: 250px;
            overflow-y: auto;
        }
        
        /* 导航按钮样式 - 更紧凑的样式 */
        .nav-buttons {
            position: absolute;
            top: 20px;
            right: 20px;
            display: flex;
            gap: 8px;
        }
        
        .nav-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            transition: background 0.3s;
            text-decoration: none;
            font-size: 13px;
            display: flex;
            align-items: center;
        }
        
        .nav-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .nav-btn i {
            margin-right: 5px;
            font-size: 14px;
        }
        
        /* 简短的按钮文本 */
        .nav-btn .long-text {
            display: none;
        }
        
        .nav-btn .short-text {
            display: inline;
        }
        
        /* 响应式调整 */
        @media (min-width: 1200px) {
            .nav-btn .long-text {
                display: inline;
            }
            
            .nav-btn .short-text {
                display: none;
            }
        }
        
        .main-container {
            max-width: 1200px;
            margin: 20px auto;
            padding: 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
        }
        
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .header h1 {
            margin: 0;
            font-size: 24px;
            color: #333;
        }
        
        .section {
            margin-bottom: 30px;
            padding: 20px;
            background: #f9f9f9;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
        }
        
        .section h2 {
            color: #2c3e50;
            border-bottom: 2px solid #3498db;
            padding-bottom: 10px;
            margin-top: 0;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            background: white;
        }
        
        th, td {
            padding: 12px 15px;
            border: 1px solid #ddd;
            text-align: left;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: bold;
        }
        
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        
        .user-info {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            padding: 20px;
            background: #f9f9f9;
            border-radius: 8px;
            margin-bottom: 20px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
        }
        
        .user-info p {
            margin: 8px 0;
        }
        
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            cursor: pointer;
            font-weight: bold;
            text-align: center;
            transition: all 0.3s ease;
            margin-right: 10px;
            margin-bottom: 10px;
        }
        
        .btn:hover {
            background: linear-gradient(135deg, #2980b9, #3498db);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .btn-success {
            background: linear-gradient(135deg, #27ae60, #2ecc71);
        }
        
        .btn-success:hover {
            background: linear-gradient(135deg, #2ecc71, #27ae60);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #f39c12, #e67e22);
        }
        
        .btn-warning:hover {
            background: linear-gradient(135deg, #e67e22, #f39c12);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
        }
        
        .btn-danger:hover {
            background: linear-gradient(135deg, #c0392b, #e74c3c);
        }
        
        .logout-btn {
            color: #e74c3c;
        }
        
        .feature-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .feature-card {
            padding: 15px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
        }
        
        .feature-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        
        .feature-icon {
            font-size: 40px;
            margin-bottom: 15px;
            color: #3498db;
        }
        
        .feature-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 10px;
            color: #2c3e50;
        }
        
        .feature-desc {
            font-size: 14px;
            color: #7f8c8d;
            margin-bottom: 15px;
        }
        
        .announcement-list {
            margin-top: 15px;
        }
        
        .announcement-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 15px;
            background: white;
            border-radius: 4px;
            margin-bottom: 10px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        
        .announcement-title {
            font-weight: bold;
        }
        
        .announcement-date {
            color: #7f8c8d;
            font-size: 12px;
        }
        
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: bold;
            color: white;
            margin-left: 10px;
        }
        
        .badge-important {
            background-color: #e74c3c;
        }
        
        .badge-inactive {
            background-color: #95a5a6;
        }
    </style>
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
            <h1>教师主页</h1>
            <div class="nav-actions">
                <a href="settings.php" class="btn nav-btn">
                    <span class="short-text">设置</span>
                    <span class="long-text">个人设置</span>
                </a>
                <a href="logout.php" class="btn btn-danger nav-btn">
                    <span class="short-text">退出</span>
                    <span class="long-text">退出登录</span>
                </a>
            </div>
        </div>
        
        <div class="user-info">
            <div>
                <h2>个人信息</h2>
                <p><strong>工号:</strong> <?php echo $teacher['TeacherNumber']; ?></p>
                <p><strong>姓名:</strong> <?php echo $teacher['Name']; ?></p>
                <p><strong>性别:</strong> <?php echo $teacher['Gender'] == 'male' ? '男' : ($teacher['Gender'] == 'female' ? '女' : '其他'); ?></p>
                <p><strong>院系:</strong> <?php echo $teacher['DepartmentName'] ?? '未分配'; ?></p>
            </div>
            <div>
                <h2>联系方式</h2>
                <p><strong>职称:</strong> <?php echo $teacher['Title'] ?? '未设置'; ?></p>
                <p><strong>办公室:</strong> <?php echo $teacher['Office'] ?? '未设置'; ?></p>
                <p><strong>邮箱:</strong> <?php echo $teacher['Email']; ?></p>
                <p><strong>手机:</strong> <?php echo $teacher['Phone'] ?? '未设置'; ?></p>
            </div>
        </div>
        
        <div class="section">
            <h2>功能导航</h2>
            <div class="feature-grid">
                <div class="feature-card">
                    <div class="feature-icon">📊</div>
                    <div class="feature-title">成绩管理</div>
                    <div class="feature-desc">录入和管理课程成绩，查看成绩统计分析</div>
                    <a href="grade_management.php" class="btn btn-success">进入管理</a>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">📝</div>
                    <div class="feature-title">学生名单</div>
                    <div class="feature-desc">查看选课学生信息，导出学生名单</div>
                    <?php if (!empty($courses)): ?>
                        <a href="all_students.php" class="btn">查看名单</a>
                    <?php else: ?>
                        <button class="btn" disabled>暂无课程</button>
                    <?php endif; ?>
                </div>
                
                <div class="feature-card">
                    <div class="feature-icon">📢</div>
                    <div class="feature-title">通知公告</div>
                    <div class="feature-desc">发布和管理通知公告</div>
                    <a href="announcements_manage.php" class="btn btn-warning">发布公告</a>
                </div>
            </div>
        </div>
        
        <div class="section">
            <h2>我的课程</h2>
            
            <?php if (empty($courses)): ?>
                <p>您当前没有授课任务。</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>课程代码</th>
                            <th>课程名称</th>
                            <th>学分</th>
                            <th>课时</th>
                            <th>选课人数</th>
                            <th>状态</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($courses as $course): ?>
                            <tr>
                                <td><?php echo $course['CourseCode']; ?></td>
                                <td><?php echo $course['CourseName']; ?></td>
                                <td><?php echo $course['Credits']; ?></td>
                                <td><?php echo $course['Hours']; ?></td>
                                <td><?php echo $course['CurrentStudents'] . ' / ' . $course['MaxStudents']; ?></td>
                                <td>
                                    <?php 
                                        switch ($course['Status']) {
                                            case 'pending':
                                                echo '<span class="badge" style="background-color: #f39c12;">待开放</span>';
                                                break;
                                            case 'open':
                                                echo '<span class="badge" style="background-color: #2ecc71;">已开放</span>';
                                                break;
                                            case 'closed':
                                                echo '<span class="badge" style="background-color: #95a5a6;">已关闭</span>';
                                                break;
                                            case 'cancelled':
                                                echo '<span class="badge" style="background-color: #e74c3c;">已取消</span>';
                                                break;
                                            default:
                                                echo $course['Status'];
                                        }
                                    ?>
                                </td>
                                <td>
                                    <a href="all_students.php" class="btn btn-sm view-btn">查看学生</a>
                                    <a href="grade_management.php?course_id=<?php echo $course['OfferingID']; ?>" class="btn btn-sm btn-success">管理成绩</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        
        <div class="section">
            <h2>我的公告</h2>
            
            <div style="margin-bottom: 15px;">
                <a href="announcements_manage.php" class="btn btn-warning">管理公告</a>
            </div>
            
            <?php if (empty($announcements)): ?>
                <p>您尚未发布任何公告。</p>
            <?php else: ?>
                <div class="announcement-list">
                    <?php foreach ($announcements as $announcement): ?>
                        <div class="announcement-item">
                            <div>
                                <span class="announcement-title"><?php echo $announcement['Title']; ?></span>
                                <?php if ($announcement['IsImportant']): ?>
                                    <span class="badge badge-important">重要</span>
                                <?php endif; ?>
                                <?php if (!$announcement['IsActive']): ?>
                                    <span class="badge badge-inactive">已隐藏</span>
                                <?php endif; ?>
                            </div>
                            <span class="announcement-date"><?php echo date('Y-m-d', strtotime($announcement['PublishTime'])); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                
                <div style="text-align: right; margin-top: 10px;">
                    <a href="announcements_manage.php" style="color: #3498db; text-decoration: none;">查看全部公告 »</a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html> 