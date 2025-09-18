<?php
session_start();
mb_internal_encoding('UTF-8');
require_once 'db_config.php';

// 检查用户是否登录，以及是否为学生
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'student') {
    header('Location: login.php');
    exit;
}

// 获取当前活动页面
$active_page = isset($_GET['page']) ? $_GET['page'] : 'dashboard';

// 获取学生信息
$user_id = $_SESSION['user_id'];
$stmt = $conn->prepare("
    SELECT s.*, u.Username, u.Email, u.Phone, u.Password, d.DepartmentName 
    FROM Students s
    JOIN Users u ON s.UserID = u.UserID
    LEFT JOIN Departments d ON s.DepartmentID = d.DepartmentID
    WHERE s.UserID = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$student = $result->fetch_assoc();

// 处理选课请求
if (isset($_POST['action']) && $_POST['action'] == 'select_course' && isset($_POST['offering_id'])) {
    $offering_id = $_POST['offering_id'];
    
    // 先检查是否已经选过这门课
    $check_stmt = $conn->prepare("
        SELECT COUNT(*) as count FROM CourseSelections 
        WHERE StudentID = ? AND OfferingID = ?
    ");
    $check_stmt->bind_param("ii", $student['StudentID'], $offering_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    $check_data = $check_result->fetch_assoc();
    
    if ($check_data['count'] > 0) {
        // 已经选过这门课
        $message = "您已经选过这门课程了！";
        $message_type = "error";
    } else {
        // 获取要选课程的上课时间
        $new_course_time_stmt = $conn->prepare("
            SELECT ClassTime FROM CourseOfferings WHERE OfferingID = ?
        ");
        $new_course_time_stmt->bind_param("i", $offering_id);
        $new_course_time_stmt->execute();
        $new_course_time_result = $new_course_time_stmt->get_result();
        $new_course_time_data = $new_course_time_result->fetch_assoc();
        $new_class_time = $new_course_time_data['ClassTime'];
        
        // 检查与已选课程的时间冲突
        $conflict_stmt = $conn->prepare("
            SELECT co.ClassTime, c.CourseName
            FROM CourseSelections cs
            JOIN CourseOfferings co ON cs.OfferingID = co.OfferingID
            JOIN Courses c ON co.CourseID = c.CourseID
            WHERE cs.StudentID = ?
        ");
        $conflict_stmt->bind_param("i", $student['StudentID']);
        $conflict_stmt->execute();
        $conflict_result = $conflict_stmt->get_result();
        
        $time_conflict = false;
        $conflict_course = '';
        
        // 解析新课程时间
        $new_time_parts = preg_split('/[\s,]+/', $new_class_time);
        $new_day = null;
        $new_time_slot = null;
        
        foreach ($new_time_parts as $part) {
            if (in_array($part, ['周一', '周二', '周三', '周四', '周五', '周六', '周日'])) {
                $new_day = $part;
            } elseif (preg_match('/\d{2}:\d{2}-\d{2}:\d{2}/', $part)) {
                $new_time_slot = $part;
            }
        }
        
        if ($new_day && $new_time_slot) {
            while ($existing = $conflict_result->fetch_assoc()) {
                $existing_time_parts = preg_split('/[\s,]+/', $existing['ClassTime']);
                $existing_day = null;
                $existing_time_slot = null;
                
                foreach ($existing_time_parts as $part) {
                    if (in_array($part, ['周一', '周二', '周三', '周四', '周五', '周六', '周日'])) {
                        $existing_day = $part;
                    } elseif (preg_match('/\d{2}:\d{2}-\d{2}:\d{2}/', $part)) {
                        $existing_time_slot = $part;
                    }
                }
                
                if ($existing_day && $existing_time_slot && 
                    $existing_day == $new_day && $existing_time_slot == $new_time_slot) {
                    $time_conflict = true;
                    $conflict_course = $existing['CourseName'];
                    break;
                }
            }
        }
        
        if ($time_conflict) {
            $message = "选课失败：时间冲突！该课程与您已选的《{$conflict_course}》在同一时间段上课。";
            $message_type = "error";
        } else {
            // 检查课程是否还有名额以及状态是否为开放
        $capacity_stmt = $conn->prepare("
            SELECT MaxStudents, CurrentStudents, Status 
            FROM CourseOfferings 
            WHERE OfferingID = ?
        ");
        $capacity_stmt->bind_param("i", $offering_id);
        $capacity_stmt->execute();
        $capacity_result = $capacity_stmt->get_result();
        $course_info = $capacity_result->fetch_assoc();
        
        if ($course_info['Status'] != 'open') {
                $message = "该课程不处于开放状态，无法选课！";
            $message_type = "error";
            } else if ($course_info['CurrentStudents'] >= $course_info['MaxStudents']) {
            $message = "该课程已经达到最大选课人数！";
            $message_type = "error";
        } else {
            // 开始事务
            $conn->begin_transaction();
            
            try {
                // 插入选课记录
                $insert_stmt = $conn->prepare("
                    INSERT INTO CourseSelections (StudentID, OfferingID, SelectionTime, Status)
                    VALUES (?, ?, NOW(), 'selected')
                ");
                $insert_stmt->bind_param("ii", $student['StudentID'], $offering_id);
                    $result = $insert_stmt->execute();
                    
                    if (!$result) {
                        throw new Exception("选课记录插入失败");
                    }
                
                // 更新课程当前选课人数
                $update_stmt = $conn->prepare("
                    UPDATE CourseOfferings 
                    SET CurrentStudents = CurrentStudents + 1 
                    WHERE OfferingID = ?
                ");
                $update_stmt->bind_param("i", $offering_id);
                    $result = $update_stmt->execute();
                    
                    if (!$result) {
                        throw new Exception("更新课程人数失败");
                    }
                
                // 提交事务
                $conn->commit();
                
                $message = "选课成功！";
                $message_type = "success";
            } catch (Exception $e) {
                // 回滚事务
                $conn->rollback();
                $message = "选课失败：" . $e->getMessage();
                $message_type = "error";
            }
        }
    }
    }
    
    // 设置返回页面为选课页面
    $active_page = 'course-selection';
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;
    
    // 保存用户当前视图位置
    if(isset($_POST['scroll_position'])) {
        $_SESSION['scroll_position'] = $_POST['scroll_position'];
    }
    
    // 重定向回带有页面参数的当前页面
    header("Location: student_dashboard.php?page=$active_page#maintain_position");
    exit;
}

// 处理退课请求
if (isset($_POST['action']) && $_POST['action'] == 'withdraw_course' && isset($_POST['offering_id'])) {
    $offering_id = $_POST['offering_id'];
    $return_page = isset($_POST['return_page']) ? $_POST['return_page'] : 'course-selection';
    
    // 获取选课信息
    $selection_stmt = $conn->prepare("
        SELECT cs.*, co.Status as OfferingStatus
        FROM CourseSelections cs
        JOIN CourseOfferings co ON cs.OfferingID = co.OfferingID
        WHERE cs.OfferingID = ? AND cs.StudentID = ?
    ");
    $selection_stmt->bind_param("ii", $offering_id, $student['StudentID']);
    $selection_stmt->execute();
    $selection_result = $selection_stmt->get_result();
    
    if ($selection_result->num_rows == 0) {
        $message = "未找到该选课记录！";
        $message_type = "error";
    } else {
        $selection_data = $selection_result->fetch_assoc();
        
            // 开始事务
            $conn->begin_transaction();
            
            try {
            // 删除选课记录，而不是仅标记为withdrawn
            $delete_selection_stmt = $conn->prepare("
                DELETE FROM CourseSelections 
                WHERE OfferingID = ? AND StudentID = ?
            ");
            $delete_selection_stmt->bind_param("ii", $offering_id, $student['StudentID']);
            $result = $delete_selection_stmt->execute();
            
            if (!$result) {
                throw new Exception("删除选课记录失败");
            }
                
                // 更新课程当前选课人数
                $update_offering_stmt = $conn->prepare("
                    UPDATE CourseOfferings 
                    SET CurrentStudents = CurrentStudents - 1 
                    WHERE OfferingID = ?
                ");
            $update_offering_stmt->bind_param("i", $offering_id);
            $result = $update_offering_stmt->execute();
            
            if (!$result) {
                throw new Exception("更新课程人数失败");
            }
                
                // 提交事务
                $conn->commit();
                
                $message = "退课成功！";
                $message_type = "success";
            } catch (Exception $e) {
                // 回滚事务
                $conn->rollback();
                $message = "退课失败：" . $e->getMessage();
                $message_type = "error";
            }
        }
    
    // 设置返回页面
    $active_page = $return_page;
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;
    
    // 保存用户当前视图位置
    if(isset($_POST['scroll_position'])) {
        $_SESSION['scroll_position'] = $_POST['scroll_position'];
    }
    
    // 重定向回带有页面参数的当前页面
    header("Location: student_dashboard.php?page=$active_page#maintain_position");
    exit;
}

// 处理个人信息更新
if (isset($_POST['action']) && $_POST['action'] == 'update_profile') {
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // 验证当前密码
    if (password_verify($current_password, $student['Password'])) {
        $update_user = true;
        
        // 如果要修改密码
        if (!empty($new_password)) {
            if ($new_password === $confirm_password) {
                // 密码哈希
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                
                // 更新用户信息包括密码
                $update_stmt = $conn->prepare("
                    UPDATE Users 
                    SET Email = ?, Phone = ?, Password = ? 
                    WHERE UserID = ?
                ");
                $update_stmt->bind_param("sssi", $email, $phone, $hashed_password, $user_id);
            } else {
                $message = "新密码与确认密码不匹配！";
                $message_type = "error";
                $update_user = false;
            }
        } else {
            // 只更新邮箱和电话
            $update_stmt = $conn->prepare("
                UPDATE Users 
                SET Email = ?, Phone = ? 
                WHERE UserID = ?
            ");
            $update_stmt->bind_param("ssi", $email, $phone, $user_id);
        }
        
        if ($update_user) {
            if ($update_stmt->execute()) {
                $message = "个人信息更新成功！";
                $message_type = "success";
                
                // 更新会话中的用户信息
                $student['Email'] = $email;
                $student['Phone'] = $phone;
            } else {
                $message = "个人信息更新失败：" . $conn->error;
                $message_type = "error";
            }
        }
    } else {
        $message = "当前密码不正确！";
        $message_type = "error";
    }
    
    // 设置返回页面为个人信息页面
    $active_page = 'profile';
    $_SESSION['message'] = $message;
    $_SESSION['message_type'] = $message_type;
    
    // 重定向回带有页面参数的当前页面
    header("Location: student_dashboard.php?page=$active_page");
    exit;
}

// 处理SESSION中的消息
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    $message_type = $_SESSION['message_type'];
    unset($_SESSION['message']);
    unset($_SESSION['message_type']);
}

// 获取学生选课信息
$courses_stmt = $conn->prepare("
    SELECT cs.SelectionID, c.CourseCode, c.CourseName, c.Credits, c.Description, 
           co.OfferingID, co.ClassTime, co.ClassLocation, co.MaxStudents, co.CurrentStudents,
           co.Status AS OfferingStatus, 
           cs.SelectionTime, 'selected' AS SelectionStatus, cs.Grade,
           t.Name AS TeacherName, t.Title AS TeacherTitle, t.Office AS TeacherOffice
    FROM CourseSelections cs
    JOIN CourseOfferings co ON cs.OfferingID = co.OfferingID
    JOIN Courses c ON co.CourseID = c.CourseID
    JOIN Teachers t ON co.TeacherID = t.TeacherID
    WHERE cs.StudentID = ?
    ORDER BY cs.SelectionTime DESC
");
$courses_stmt->bind_param("i", $student['StudentID']);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result();
$selected_courses = [];
while ($row = $courses_result->fetch_assoc()) {
    // 处理上课时间，只取第一个时间段
    $class_times = explode(',', $row['ClassTime']);
    $row['ClassTime'] = trim($class_times[0]);
    $selected_courses[] = $row;
    // 保存OfferingID以便后续检查
    $selected_offering_ids[$row['OfferingID']] = true;
}

// 获取所有课程列表（不排除已选的课程）
$available_stmt = $conn->prepare("
    SELECT co.OfferingID, c.CourseCode, c.CourseName, c.Credits, c.Description, c.Type,
           co.ClassTime, co.ClassLocation, co.MaxStudents, co.CurrentStudents, co.Status,
           t.Name AS TeacherName, t.Title AS TeacherTitle, t.Office AS TeacherOffice,
           CASE WHEN EXISTS (
               SELECT 1 FROM CourseSelections cs 
               WHERE cs.StudentID = ? AND cs.OfferingID = co.OfferingID
           ) THEN 'selected' ELSE NULL END AS SelectionStatus
    FROM CourseOfferings co
    JOIN Courses c ON co.CourseID = c.CourseID
    JOIN Teachers t ON co.TeacherID = t.TeacherID
    WHERE co.Status = 'open'
    ORDER BY c.CourseCode
");
$available_stmt->bind_param("i", $student['StudentID']);
$available_stmt->execute();
$available_result = $available_stmt->get_result();
$available_courses = [];
while ($row = $available_result->fetch_assoc()) {
    // 处理上课时间，只取第一个时间段
    $class_times = explode(',', $row['ClassTime']);
    $row['ClassTime'] = trim($class_times[0]);
    $available_courses[] = $row;
}

// 获取通知公告
$announcements_stmt = $conn->query("
    SELECT AnnouncementID, Title, Content, PublishTime, IsImportant
    FROM Announcements
    WHERE IsActive = 1
    ORDER BY IsImportant DESC, PublishTime DESC
    LIMIT 10
");
$announcements = [];
while ($row = $announcements_stmt->fetch_assoc()) {
    $announcements[] = $row;
}

// 关闭数据库连接
$stmt->close();
$courses_stmt->close();
$available_stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>学生主页 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        /* 左侧边栏和右侧内容区布局 */
        .dashboard-container {
            display: flex;
            width: 100%;
            height: 100%;
        }
        
        /* 左侧边栏 */
        .sidebar {
            width: 250px;
            background: rgba(26, 26, 46, 0.95);
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 20px 0;
            border-right: 1px solid rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            height: calc(100vh - 40px);
            position: fixed;
            overflow-y: auto;
        }
        
        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
            text-align: center;
        }
        
        .sidebar-header h2 {
            color: #fff;
            font-size: 20px;
            margin-bottom: 10px;
        }
        
        .sidebar-header p {
            color: rgba(255, 255, 255, 0.7);
            font-size: 14px;
        }
        
        .menu-item {
            padding: 12px 20px;
            color: rgba(255, 255, 255, 0.8);
            cursor: pointer;
            transition: var(--transition);
            font-size: 15px;
            display: flex;
            align-items: center;
            position: relative;
        }
        
        .menu-item:hover {
            background: rgba(255, 255, 255, 0.1);
            color: #fff;
        }
        
        .menu-item.active {
            background: linear-gradient(90deg, rgba(0, 112, 243, 0.2), transparent);
            color: #fff;
            border-left: 3px solid var(--primary-color);
        }
        
        .menu-item i {
            margin-right: 10px;
            font-size: 18px;
            opacity: 0.8;
        }
        
        .logout-item {
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            margin-top: 20px;
            color: #e74c3c;
        }
        
        /* 右侧内容区 */
        .content-area {
            flex: 1;
            padding: 20px;
            margin-left: 250px;
            min-height: 100vh;
        }
        
        .content-section {
            background: rgba(255, 255, 255, 0.95);
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 25px;
            margin-bottom: 20px;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            display: none;
        }
        
        .content-section.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }
        
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }
        
        .section-header h2 {
            margin-bottom: 0;
            color: var(--dark-color);
            font-size: 22px;
        }
        
        /* 保留现有的选课按钮与退课按钮样式 */
        .enroll-btn, .withdraw-btn {
            background: linear-gradient(90deg, var(--primary-color), var(--secondary-color));
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: var(--border-radius);
            cursor: pointer;
            font-size: 13px;
            font-weight: 500;
            transition: var(--transition);
        }
        
        .withdraw-btn {
            background: linear-gradient(90deg, #e74c3c, #c0392b);
        }
        
        .enroll-btn:hover, .withdraw-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 3px 8px rgba(0, 0, 0, 0.2);
        }
        
        /* 更新成绩的高亮样式 */
        .updated-grade {
            animation: highlight-grade 3s ease;
        }
        
        @keyframes highlight-grade {
            0% { background-color: rgba(255, 255, 0, 0.7); }
            100% { background-color: transparent; }
        }
        
        /* 统计卡片样式调整 */
        .dashboard-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }
        
        /* 课程表样式 */
        .schedule-grid {
            display: grid;
            grid-template-columns: 100px repeat(7, 1fr);
            gap: 5px;
            border-radius: var(--border-radius);
            overflow: hidden;
            margin-top: 20px;
        }
        
        .schedule-header, .time-slot {
            background: rgba(0, 112, 243, 0.1);
            padding: 10px;
            text-align: center;
            font-weight: bold;
        }
        
        .schedule-cell {
            min-height: 100px;
            background: rgba(255, 255, 255, 0.5);
            padding: 10px;
            border-radius: 4px;
            font-size: 13px;
        }
        
        .course-card {
            background: linear-gradient(135deg, var(--primary-color), var(--secondary-color));
            color: white;
            padding: 8px;
            border-radius: 4px;
            height: 100%;
            font-size: 12px;
            line-height: 1.4;
            position: relative;
            overflow: hidden;
        }
        
        .course-card h4 {
            margin: 0 0 5px 0;
            font-size: 14px;
        }
        
        /* 表单样式 */
        .form-row {
            display: flex;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .form-group {
            flex: 1;
        }
        
        .form-control {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid var(--gray-color);
            border-radius: var(--border-radius);
            transition: var(--transition);
        }
        
        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(0, 112, 243, 0.2);
        }
        
        /* 通知公告样式 */
        .announcement-item {
            padding: 15px;
            margin-bottom: 10px;
            border-radius: var(--border-radius);
            background: rgba(255, 255, 255, 0.5);
            border-left: 3px solid var(--primary-color);
            transition: var(--transition);
        }
        
        .announcement-item.important {
            border-left-color: var(--error-color);
            background: rgba(230, 57, 70, 0.1);
        }
        
        .announcement-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        
        .announcement-title {
            font-weight: 600;
            font-size: 16px;
        }
        
        .announcement-time {
            font-size: 12px;
            color: #666;
        }
        
        .announcement-content {
            font-size: 14px;
            line-height: 1.5;
        }
        
        /* 响应式调整 */
        @media (max-width: 768px) {
            .dashboard-container {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
                margin-bottom: 20px;
            }
            
            .content-area {
                margin-left: 0;
            }
            
            .form-row {
                flex-direction: column;
            }
        }
        
        /* 更醒目的消息提示 */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1000;
            padding: 15px 20px;
            border-radius: 8px;
            font-weight: 500;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.2);
            color: white;
            display: flex;
            align-items: center;
            min-width: 300px;
            transform: translateX(400px);
            animation: slideIn 0.5s forwards;
        }
        
        @keyframes slideIn {
            to { transform: translateX(0); }
        }
        
        @keyframes slideOut {
            to { transform: translateX(400px); }
        }
        
        .notification.success {
            background: linear-gradient(135deg, #2ecc71, #27ae60);
            border-left: 5px solid #27ae60;
        }
        
        .notification.error {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            border-left: 5px solid #c0392b;
        }
        
        .notification-icon {
            margin-right: 15px;
            font-size: 20px;
        }
        
        .notification-content {
            flex: 1;
        }
        
        .notification-close {
            background: none;
            border: none;
            color: white;
            font-size: 16px;
            cursor: pointer;
            opacity: 0.8;
            transition: opacity 0.3s;
        }
        
        .notification-close:hover {
            opacity: 1;
        }
        
        /* 模态框样式 */
        .modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.7);
            z-index: 1000;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        
        .modal-content {
            background: white;
            padding: 25px;
            border-radius: 8px;
            max-width: 600px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            position: relative;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.3);
        }
        
        .close-modal {
            position: absolute;
            right: 15px;
            top: 10px;
            font-size: 24px;
            cursor: pointer;
            color: #666;
        }
        
        .close-modal:hover {
            color: #333;
        }
        
        /* 链接样式 */
        .course-info-link, .teacher-info-link {
            color: var(--primary-color);
            text-decoration: none;
            cursor: pointer;
        }
        
        .course-info-link:hover, .teacher-info-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="grid-lines"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    
    <!-- 跳转位置锚点 -->
    <a id="maintain_position"></a>
        
        <?php if (isset($message)): ?>
        <div class="notification <?php echo $message_type == 'success' ? 'success' : 'error'; ?>">
            <div class="notification-icon">
                <?php echo $message_type == 'success' ? '✓' : '✗'; ?>
            </div>
            <div class="notification-content">
                <?php echo $message; ?>
            </div>
            <button class="notification-close" onclick="this.parentElement.style.animation='slideOut 0.5s forwards'">×</button>
            </div>
        <?php endif; ?>
    
    <div class="dashboard-container">
        <!-- 左侧菜单栏 -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h2>选课系统</h2>
                <p>欢迎，<?php echo $student['Name']; ?></p>
            </div>
            
            <div class="menu-item <?php echo $active_page == 'dashboard' ? 'active' : ''; ?>" data-target="dashboard">
                <i>📊</i> 控制面板
            </div>
            <div class="menu-item <?php echo $active_page == 'course-selection' ? 'active' : ''; ?>" data-target="course-selection">
                <i>📝</i> 自主选课
            </div>
            <div class="menu-item <?php echo $active_page == 'selected-courses' ? 'active' : ''; ?>" data-target="selected-courses">
                <i>📚</i> 我的已选课程
            </div>
            <div class="menu-item <?php echo $active_page == 'schedule' ? 'active' : ''; ?>" data-target="schedule">
                <i>📅</i> 个人课表
            </div>
            <div class="menu-item <?php echo $active_page == 'announcements' ? 'active' : ''; ?>" data-target="announcements">
                <i>📢</i> 通知公告
            </div>
            <div class="menu-item <?php echo $active_page == 'profile' ? 'active' : ''; ?>" data-target="profile">
                <i>👤</i> 个人信息
            </div>
            
            <a href="logout.php" class="menu-item logout-item">
                <i>🚪</i> 退出登录
            </a>
        </div>
        
        <!-- 右侧内容区 -->
        <div class="content-area">
            <!-- 控制面板 -->
            <div class="content-section <?php echo $active_page == 'dashboard' ? 'active' : ''; ?>" id="dashboard">
                <div class="section-header">
                    <h2>学生控制面板</h2>
                </div>
        
        <div class="dashboard-stats">
            <div class="stat-card">
                <div class="stat-label">已选课程</div>
                <div class="stat-value"><?php echo count($selected_courses); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">已修学分</div>
                <div class="stat-value"><?php echo $student['Credits']; ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">可选课程</div>
                <div class="stat-value"><?php echo count(array_filter($available_courses, function($c) { return !$c['SelectionStatus']; })); ?></div>
            </div>
            </div>
        
                <div class="section-header">
                    <h2>最新通知</h2>
        </div>
        
                <?php if(empty($announcements)): ?>
                    <p>目前没有最新通知。</p>
                <?php else: ?>
                    <?php 
                    // 只显示前3条
                    $latest_announcements = array_slice($announcements, 0, 3);
                    foreach($latest_announcements as $announcement): 
                    ?>
                        <div class="announcement-item <?php echo $announcement['IsImportant'] == 1 ? 'important' : ''; ?>">
                            <div class="announcement-header">
                                <div class="announcement-title"><?php echo $announcement['Title']; ?></div>
                                <div class="announcement-time"><?php echo date('Y-m-d H:i', strtotime($announcement['PublishTime'])); ?></div>
        </div>
                            <div class="announcement-content">
                                <?php echo mb_substr($announcement['Content'], 0, 100) . (mb_strlen($announcement['Content']) > 100 ? '...' : ''); ?>
        </div>
                        </div>
                    <?php endforeach; ?>
                    
                    <div style="text-align: right; margin-top: 10px;">
                        <a href="student_dashboard.php?page=announcements" class="view-more-link">查看更多通知 »</a>
            </div>
                <?php endif; ?>
        </div>
        
            <!-- 自主选课 -->
            <div class="content-section <?php echo $active_page == 'course-selection' ? 'active' : ''; ?>" id="course-selection">
                <div class="section-header">
                    <h2>自主选课</h2>
                </div>
                
                <?php if (empty($available_courses)): ?>
                    <p>当前没有可选课程。</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>课程代码</th>
                            <th>课程名称</th>
                                <th>类型</th>
                            <th>学分</th>
                            <th>任课教师</th>
                            <th>上课时间</th>
                            <th>上课地点</th>
                            <th>状态</th>
                                <th>剩余名额</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                                <?php foreach ($available_courses as $course): ?>
                            <tr>
                                <td><?php echo $course['CourseCode']; ?></td>
                                    <td><a href="javascript:void(0)" class="course-info-link" data-description="<?php echo htmlspecialchars($course['Description']); ?>"><?php echo $course['CourseName']; ?></a></td>
                                    <td><?php echo $course['Type'] == '必修' ? '<span class="tech-badge" style="background:#e74c3c;">必修</span>' : '<span class="tech-badge" style="background:#3498db;">选修</span>'; ?></td>
                                <td><?php echo $course['Credits']; ?></td>
                                    <td><a href="javascript:void(0)" class="teacher-info-link" data-name="<?php echo htmlspecialchars($course['TeacherName']); ?>" data-title="<?php echo htmlspecialchars($course['TeacherTitle']); ?>" data-office="<?php echo htmlspecialchars($course['TeacherOffice']); ?>"><?php echo $course['TeacherName']; ?> (<?php echo $course['TeacherTitle']; ?>)</a></td>
                                <td><?php echo $course['ClassTime']; ?></td>
                                <td><?php echo $course['ClassLocation']; ?></td>
                                <td>
                                    <?php 
                                            $statusColor = $course['Status'] == 'open' ? '#2ecc71' : ($course['Status'] == 'pending' ? '#f39c12' : '#e74c3c');
                                            $statusText = $course['Status'] == 'open' ? '开放' : ($course['Status'] == 'pending' ? '待开放' : '已关闭');
                                            echo '<span class="tech-badge" style="background:' . $statusColor . ';">' . $statusText . '</span>';
                                    ?>
                                </td>
                                    <td>
                                        <?php 
                                                $remaining = $course['MaxStudents'] - $course['CurrentStudents'];
                                                $percentage = ($course['CurrentStudents'] / $course['MaxStudents']) * 100;
                                                $color = $percentage > 80 ? '#e74c3c' : ($percentage > 50 ? '#f39c12' : '#2ecc71');
                                                
                                                echo '<div style="position:relative; width:100%; background:#eee; height:20px; border-radius:10px; overflow:hidden;">';
                                                echo '<div style="position:absolute; width:' . $percentage . '%; background:' . $color . '; height:100%;"></div>';
                                                echo '<div style="position:relative; text-align:center; line-height:20px; font-size:12px; color:#333;">' . $course['CurrentStudents'] . '/' . $course['MaxStudents'] . '</div>';
                                                echo '</div>';
                                        ?>
                                    </td>
                                    <td>
                                            <?php if ($course['SelectionStatus'] == 'selected'): ?>
                                                <form method="post" onsubmit="return confirm('确定要退出这门课程吗？');" class="action-form">
                                            <input type="hidden" name="action" value="withdraw_course">
                                                    <input type="hidden" name="offering_id" value="<?php echo $course['OfferingID']; ?>">
                                                    <input type="hidden" name="return_page" value="course-selection">
                                                    <input type="hidden" name="scroll_position" class="scroll_position-input">
                                                    <button type="submit" class="withdraw-btn">退选</button>
                                        </form>
                                    <?php else: ?>
                                                <form method="post" class="action-form">
                                                    <input type="hidden" name="action" value="select_course">
                                                    <input type="hidden" name="offering_id" value="<?php echo $course['OfferingID']; ?>">
                                                    <input type="hidden" name="scroll_position" class="scroll_position-input">
                                                    <button type="submit" class="enroll-btn" <?php echo $course['Status'] != 'open' ? 'disabled title="只能选择开放状态的课程"' : ''; ?>>选课</button>
                                                </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        
                <!-- 我的已选课程 -->
                <div class="content-section <?php echo $active_page == 'selected-courses' ? 'active' : ''; ?>" id="selected-courses">
                    <div class="section-header">
                        <h2>我的已选课程</h2>
                    </div>
                    
                    <?php if (empty($selected_courses)): ?>
                        <p>您尚未选择任何课程。</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>课程代码</th>
                            <th>课程名称</th>
                            <th>学分</th>
                            <th>任课教师</th>
                            <th>上课时间</th>
                            <th>上课地点</th>
                                <th>状态</th>
                                <th>成绩</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                                <?php foreach ($selected_courses as $course): ?>
                            <tr>
                                <td><?php echo $course['CourseCode']; ?></td>
                                        <td><a href="javascript:void(0)" class="course-info-link" data-description="<?php echo htmlspecialchars($course['Description']); ?>"><?php echo $course['CourseName']; ?></a></td>
                                <td><?php echo $course['Credits']; ?></td>
                                        <td><a href="javascript:void(0)" class="teacher-info-link" data-name="<?php echo htmlspecialchars($course['TeacherName']); ?>" data-title="<?php echo htmlspecialchars($course['TeacherTitle']); ?>" data-office="<?php echo htmlspecialchars($course['TeacherOffice']); ?>"><?php echo $course['TeacherName']; ?> (<?php echo $course['TeacherTitle']; ?>)</a></td>
                                <td><?php echo $course['ClassTime']; ?></td>
                                <td><?php echo $course['ClassLocation']; ?></td>
                                    <td>
                                            <span class="tech-badge">已选</span>
                                </td>
                                        <td><?php echo $course['Grade'] ? $course['Grade'] : '-'; ?></td>
                                <td>
                                            <?php if ($course['OfferingStatus'] == 'open'): ?>
                                                <form method="post" onsubmit="return confirm('确定要退出这门课程吗？');" class="action-form">
                                                    <input type="hidden" name="action" value="withdraw_course">
                                        <input type="hidden" name="offering_id" value="<?php echo $course['OfferingID']; ?>">
                                                    <input type="hidden" name="return_page" value="selected-courses">
                                                    <input type="hidden" name="scroll_position" class="scroll_position-input">
                                                    <button type="submit" class="withdraw-btn">退课</button>
                                    </form>
                                            <?php else: ?>
                                                <form method="post" onsubmit="return confirm('这门课程当前状态不是开放选课，确定要退出这门课程吗？');" class="action-form">
                                                    <input type="hidden" name="action" value="withdraw_course">
                                                    <input type="hidden" name="offering_id" value="<?php echo $course['OfferingID']; ?>">
                                                    <input type="hidden" name="return_page" value="selected-courses">
                                                    <input type="hidden" name="scroll_position" class="scroll_position-input">
                                                    <button type="submit" class="withdraw-btn">强制退课</button>
                                                </form>
                                            <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            </div>
                
                <!-- 个人课表 -->
                <div class="content-section <?php echo $active_page == 'schedule' ? 'active' : ''; ?>" id="schedule">
                    <div class="section-header">
                        <h2>个人课表</h2>
        </div>
        
                    <?php if (empty($selected_courses)): ?>
                        <p>您尚未选择任何课程，暂无课表信息。</p>
                    <?php else: ?>
                        <?php
                        // 整理课表数据
                        $schedule = [];
                        $time_slots = [
                            '08:00-09:40',
                            '10:00-11:40',
                            '14:00-15:40',
                            '16:00-17:40',
                            '19:00-20:40'
                        ];
                        
                        $days = ['周一', '周二', '周三', '周四', '周五', '周六', '周日'];
                        
                        // 初始化课表
                        foreach ($time_slots as $time) {
                            foreach ($days as $day) {
                                $schedule[$time][$day] = [];
                            }
                        }
                        
                        // 填充课表
                        foreach ($selected_courses as $course) {
                            // 解析上课时间格式
                            $class_time = $course['ClassTime'];
                            
                            // 匹配格式如"周一 08:00-09:40"
                            if (preg_match('/^(周[一二三四五六日])\s+(\d{2}:\d{2}-\d{2}:\d{2})$/', $class_time, $matches)) {
                                $day = $matches[1];
                                $time = $matches[2];
                                
                                if (in_array($time, $time_slots) && in_array($day, $days)) {
                                    $schedule[$time][$day][] = [
                                        'name' => $course['CourseName'],
                                        'location' => $course['ClassLocation'],
                                        'teacher' => $course['TeacherName'],
                                        'code' => $course['CourseCode']
                                    ];
                                }
                            }
                            // 匹配可能的其他格式，比如只有日期如"周一"，使用默认时间
                            elseif (in_array($class_time, $days)) {
                                // 默认使用第一个时间段
                                $time = $time_slots[0];
                                $schedule[$time][$class_time][] = [
                                    'name' => $course['CourseName'],
                                    'location' => $course['ClassLocation'],
                                    'teacher' => $course['TeacherName'],
                                    'code' => $course['CourseCode']
                                ];
                            }
                            // 匹配格式如"08:00-09:40"，使用默认周一
                            elseif (in_array($class_time, $time_slots)) {
                                // 默认使用周一
                                $day = $days[0];
                                $schedule[$class_time][$day][] = [
                                    'name' => $course['CourseName'],
                                    'location' => $course['ClassLocation'],
                                    'teacher' => $course['TeacherName'],
                                    'code' => $course['CourseCode']
                                ];
                            }
                            // 如果都不匹配，尝试简单的分割
                            else {
                                $parts = preg_split('/[\s,]+/', $class_time);
                                $found_day = null;
                                $found_time = null;
                                
                                foreach ($parts as $part) {
                                    if (in_array($part, $days)) {
                                        $found_day = $part;
                                    } elseif (in_array($part, $time_slots) || preg_match('/\d{2}:\d{2}-\d{2}:\d{2}/', $part)) {
                                        $found_time = $part;
                                    }
                                }
                                
                                if ($found_day && $found_time) {
                                    $schedule[$found_time][$found_day][] = [
                                        'name' => $course['CourseName'],
                                        'location' => $course['ClassLocation'],
                                        'teacher' => $course['TeacherName'],
                                        'code' => $course['CourseCode']
                                    ];
                                } elseif ($found_day) {
                                    // 只找到日期，使用默认时间
                                    $time = $time_slots[0];
                                    $schedule[$time][$found_day][] = [
                                        'name' => $course['CourseName'],
                                        'location' => $course['ClassLocation'],
                                        'teacher' => $course['TeacherName'],
                                        'code' => $course['CourseCode']
                                    ];
                                } elseif ($found_time) {
                                    // 只找到时间，使用默认日期
                                    $day = $days[0];
                                    $schedule[$found_time][$day][] = [
                                        'name' => $course['CourseName'],
                                        'location' => $course['ClassLocation'],
                                        'teacher' => $course['TeacherName'],
                                        'code' => $course['CourseCode']
                                    ];
                            } else {
                                    // 无法解析，使用默认位置
                                    $day = $days[0];
                                    $time = $time_slots[0];
                                    $schedule[$time][$day][] = [
                                        'name' => $course['CourseName'] . ' (时间未知)',
                                        'location' => $course['ClassLocation'],
                                        'teacher' => $course['TeacherName'],
                                        'code' => $course['CourseCode']
                                    ];
                                }
                            }
                        }
                        ?>
                        
                        <div class="schedule-grid">
                            <div class="time-slot"></div>
                            <?php foreach ($days as $day): ?>
                                <div class="schedule-header"><?php echo $day; ?></div>
                            <?php endforeach; ?>
                            
                            <?php foreach ($time_slots as $time): ?>
                                <div class="time-slot"><?php echo $time; ?></div>
                                <?php foreach ($days as $day): ?>
                                    <div class="schedule-cell">
                                        <?php if (!empty($schedule[$time][$day])): ?>
                                            <?php foreach ($schedule[$time][$day] as $course): ?>
                                                <div class="course-card">
                                                    <h4><?php echo $course['name']; ?></h4>
                                                    <div><?php echo $course['code']; ?></div>
                                                    <div><?php echo $course['location']; ?></div>
                                                    <div><?php echo $course['teacher']; ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </div>
                        
                        <div style="margin-top: 20px; font-size: 13px; color: #666;">
                            <p>注: 如果课程时间格式不标准，系统会尝试自动解析，但可能出现位置不准确的情况。请联系教务处统一时间格式为"周X XX:XX-XX:XX"。</p>
                        </div>
                    <?php endif; ?>
                </div>
                
                <!-- 通知公告 -->
                <div class="content-section <?php echo $active_page == 'announcements' ? 'active' : ''; ?>" id="announcements">
                    <div class="section-header">
                        <h2>通知公告</h2>
                    </div>
                    
                    <?php if (empty($announcements)): ?>
                        <p>目前没有通知公告。</p>
                    <?php else: ?>
                        <?php foreach ($announcements as $announcement): ?>
                            <div class="announcement-item <?php echo $announcement['IsImportant'] == 1 ? 'important' : ''; ?>">
                                <div class="announcement-header">
                                    <div class="announcement-title"><?php echo $announcement['Title']; ?></div>
                                    <div class="announcement-time"><?php echo date('Y-m-d H:i', strtotime($announcement['PublishTime'])); ?></div>
                                </div>
                                <div class="announcement-content">
                                    <?php echo nl2br($announcement['Content']); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- 个人信息 -->
                <div class="content-section <?php echo $active_page == 'profile' ? 'active' : ''; ?>" id="profile">
                    <div class="section-header">
                        <h2>个人信息</h2>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="user-info">
                                <h3>基本信息</h3>
                                <p><strong>学号:</strong> <?php echo $student['StudentNumber']; ?></p>
                                <p><strong>姓名:</strong> <?php echo $student['Name']; ?></p>
                                <p><strong>性别:</strong> <?php echo $student['Gender'] == 'male' ? '男' : ($student['Gender'] == 'female' ? '女' : '其他'); ?></p>
                                <p><strong>院系:</strong> <?php echo $student['DepartmentName'] ?? '未分配'; ?></p>
                                <p><strong>专业:</strong> <?php echo $student['Major'] ?? '未分配'; ?></p>
                                <p><strong>班级:</strong> <?php echo $student['Class'] ?? '未分配'; ?></p>
                                <p><strong>已修学分:</strong> <?php echo $student['Credits']; ?></p>
                                <p><strong>入学日期:</strong> <?php echo $student['EnrollmentDate']; ?></p>
                                <p><strong>预计毕业日期:</strong> <?php echo $student['GraduationDate'] ?? '未设置'; ?></p>
                                <p><strong>邮箱:</strong> <?php echo $student['Email']; ?></p>
                                <p><strong>手机:</strong> <?php echo $student['Phone'] ?? '未设置'; ?></p>
                                
                                <button id="show-edit-form" class="btn" style="margin-top: 20px;">修改个人信息</button>
                            </div>
                        </div>
                        
                        <div class="col-md-6">
                            <div id="edit-info-form" style="display: none;">
                                <h3>修改信息</h3>
                                <form method="post">
                                    <input type="hidden" name="action" value="update_profile">
                                    
                                    <div class="form-group">
                                        <label for="email">邮箱</label>
                                        <input type="email" id="email" name="email" class="form-control" value="<?php echo $student['Email']; ?>" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="phone">手机号码</label>
                                        <input type="text" id="phone" name="phone" class="form-control" value="<?php echo $student['Phone']; ?>" required>
                                    </div>
                                    
                                    <div class="form-group">
                                        <label for="current_password">当前密码</label>
                                        <input type="password" id="current_password" name="current_password" class="form-control" required>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="form-group">
                                            <label for="new_password">新密码 (不修改请留空)</label>
                                            <input type="password" id="new_password" name="new_password" class="form-control">
                                        </div>
                                        
                                        <div class="form-group">
                                            <label for="confirm_password">确认新密码</label>
                                            <input type="password" id="confirm_password" name="confirm_password" class="form-control">
                                        </div>
                                    </div>
                                    
                                    <div class="form-row">
                                        <div class="form-group" style="flex: 1;">
                                            <button type="submit" class="btn" style="width: 100%;">保存修改</button>
                                        </div>
                                        <div class="form-group" style="flex: 1;">
                                            <button type="button" id="cancel-edit" class="btn" style="width: 100%; background: #ccc;">取消</button>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- 模态框 - 课程详情 -->
    <div id="course-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <span class="close-modal">&times;</span>
            <h3>课程详情</h3>
            <div id="course-description"></div>
        </div>
    </div>
    
    <!-- 模态框 - 教师详情 -->
    <div id="teacher-modal" class="modal" style="display: none;">
        <div class="modal-content">
            <span class="close-modal">&times;</span>
            <h3>教师详情</h3>
            <div id="teacher-info"></div>
        </div>
    </div>
    
    <script>
        // 页面滚动位置记忆功能
        document.addEventListener('DOMContentLoaded', function() {
            // 设置通知消息3秒后自动淡出
            const notifications = document.querySelectorAll('.notification');
            notifications.forEach(notification => {
                setTimeout(() => {
                    notification.style.animation = 'slideOut 0.5s forwards';
                }, 3000);
            });
            
            // 表单提交前保存滚动位置
            const forms = document.querySelectorAll('.action-form');
            forms.forEach(form => {
                form.addEventListener('submit', function() {
                    const scrollPosition = window.scrollY || document.documentElement.scrollTop;
                    const scrollInput = this.querySelector('.scroll_position-input');
                    if (scrollInput) {
                        scrollInput.value = scrollPosition;
                    }
                });
            });
            
            // 如果URL中包含maintain_position，则恢复滚动位置
            if (window.location.hash === '#maintain_position') {
                if (typeof <?php echo isset($_SESSION['scroll_position']) ? $_SESSION['scroll_position'] : '0'; ?> === 'number') {
                    const currentScroll = <?php echo isset($_SESSION['scroll_position']) ? $_SESSION['scroll_position'] : '0'; ?>;
                    
                    window.scrollTo(0, currentScroll);
                    
                    // 移除锚点但不改变滚动位置
                    history.replaceState(null, document.title, window.location.pathname + window.location.search);
                    window.scrollTo(0, currentScroll);
                }
            }

            // 实时更新公告功能
            function fetchAnnouncements() {
                fetch('get_announcements.php?_=' + new Date().getTime()) // 添加时间戳防止缓存
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            updateAnnouncementsDisplay(data.announcements);
                        }
                    })
                    .catch(error => console.error('Error fetching announcements:', error));
            }

            // 更新公告显示
            function updateAnnouncementsDisplay(announcements) {
                // 获取公告容器
                const announcementSection = document.getElementById('announcements');
                const dashboardAnnouncementsSection = document.querySelector('.announcements-preview');
                
                if (!announcementSection || announcements.length === 0) return;
                
                // 清空现有公告，除了标题
                while (announcementSection.childNodes.length > 2) {
                    announcementSection.removeChild(announcementSection.lastChild);
                }
                
                if (announcements.length === 0) {
                    const noAnnouncementMsg = document.createElement('p');
                    noAnnouncementMsg.textContent = '目前没有通知公告。';
                    announcementSection.appendChild(noAnnouncementMsg);
                    
                    if (dashboardAnnouncementsSection) {
                        dashboardAnnouncementsSection.innerHTML = '<p>目前没有通知公告。</p>';
                    }
                    return;
                }
                
                // 添加新公告
                announcements.forEach(announcement => {
                    const announcementItem = document.createElement('div');
                    announcementItem.className = `announcement-item ${announcement.IsImportant == 1 ? 'important' : ''}`;
                    
                    const publishDate = new Date(announcement.PublishTime);
                    const formattedDate = `${publishDate.getFullYear()}-${String(publishDate.getMonth() + 1).padStart(2, '0')}-${String(publishDate.getDate()).padStart(2, '0')} ${String(publishDate.getHours()).padStart(2, '0')}:${String(publishDate.getMinutes()).padStart(2, '0')}`;
                    
                    announcementItem.innerHTML = `
                        <div class="announcement-header">
                            <div class="announcement-title">${announcement.Title}</div>
                            <div class="announcement-time">${formattedDate}</div>
                        </div>
                        <div class="announcement-content">
                            ${announcement.Content.replace(/\n/g, '<br>')}
                        </div>
                    `;
                    
                    announcementSection.appendChild(announcementItem);
                });
                
                // 同时更新仪表盘中的公告预览
                if (dashboardAnnouncementsSection) {
                    const latestAnnouncements = announcements.slice(0, 3);
                    
                    // 清空现有预览
                    dashboardAnnouncementsSection.innerHTML = '';
                    
                    // 添加最新的3条公告
                    latestAnnouncements.forEach(announcement => {
                        const announcementPreview = document.createElement('div');
                        announcementPreview.className = `announcement-preview-item ${announcement.IsImportant == 1 ? 'important' : ''}`;
                        
                        const publishDate = new Date(announcement.PublishTime);
                        const formattedDate = `${publishDate.getFullYear()}-${String(publishDate.getMonth() + 1).padStart(2, '0')}-${String(publishDate.getDate()).padStart(2, '0')} ${String(publishDate.getHours()).padStart(2, '0')}:${String(publishDate.getMinutes()).padStart(2, '0')}`;
                        
                        announcementPreview.innerHTML = `
                            <div class="announcement-title">${announcement.Title}</div>
                            <div class="announcement-time">${formattedDate}</div>
                            <div class="announcement-content">${announcement.Content.length > 100 ? announcement.Content.substring(0, 100) + '...' : announcement.Content}</div>
                        `;
                        
                        dashboardAnnouncementsSection.appendChild(announcementPreview);
                    });
                    
                    // 添加"查看更多"链接
                    const viewMoreLink = document.createElement('a');
                    viewMoreLink.href = "student_dashboard.php?page=announcements";
                    viewMoreLink.className = "view-more-link";
                    viewMoreLink.textContent = "查看更多通知 »";
                    dashboardAnnouncementsSection.appendChild(viewMoreLink);
                }
            }
            
            // 初始获取公告
            fetchAnnouncements();
            
            // 定期自动刷新公告（每15秒更新一次，减少间隔）
            setInterval(fetchAnnouncements, 3000);
            
            // 课程详情点击处理
            const courseInfoLinks = document.querySelectorAll('.course-info-link');
            const courseModal = document.getElementById('course-modal');
            const courseDescription = document.getElementById('course-description');
            const closeBtns = document.querySelectorAll('.close-modal');
            
            courseInfoLinks.forEach(link => {
                link.addEventListener('click', function() {
                    const description = this.getAttribute('data-description');
                    courseDescription.textContent = description || '暂无课程描述';
                    courseModal.style.display = 'block';
                });
            });
            
            // 教师详情点击处理
            const teacherInfoLinks = document.querySelectorAll('.teacher-info-link');
            const teacherModal = document.getElementById('teacher-modal');
            const teacherInfo = document.getElementById('teacher-info');
            
            teacherInfoLinks.forEach(link => {
                link.addEventListener('click', function() {
                    const name = this.getAttribute('data-name');
                    const title = this.getAttribute('data-title');
                    const office = this.getAttribute('data-office');
                    
                    teacherInfo.innerHTML = `
                        <p><strong>姓名:</strong> ${name}</p>
                        <p><strong>职称:</strong> ${title}</p>
                        <p><strong>办公室:</strong> ${office || '未设置'}</p>
                    `;
                    
                    teacherModal.style.display = 'block';
                });
            });
            
            // 关闭模态框
            closeBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    this.closest('.modal').style.display = 'none';
                });
            });
            
            // 点击模态框外部关闭
            window.addEventListener('click', function(event) {
                if (event.target.classList.contains('modal')) {
                    event.target.style.display = 'none';
                }
            });
            
            // 切换编辑个人信息表单显示
            const showEditFormBtn = document.getElementById('show-edit-form');
            const editInfoForm = document.getElementById('edit-info-form');
            const cancelEditBtn = document.getElementById('cancel-edit');
            
            if (showEditFormBtn && editInfoForm) {
                showEditFormBtn.addEventListener('click', function() {
                    editInfoForm.style.display = 'block';
                    this.style.display = 'none';
                });
                
                if (cancelEditBtn) {
                    cancelEditBtn.addEventListener('click', function() {
                        editInfoForm.style.display = 'none';
                        showEditFormBtn.style.display = 'block';
                    });
                }
            }
            
            // 菜单项点击处理函数
            function attachMenuEventListeners() {
                const menuItems = document.querySelectorAll('.menu-item');
                const contentSections = document.querySelectorAll('.content-section');
                
                menuItems.forEach(item => {
                item.addEventListener('click', function() {
                    const target = this.getAttribute('data-target');
                    
                        // 如果是登出链接，不做处理
                        if (target === 'logout') {
                            return;
                        }
                        
                        // 更新活动菜单
                        menuItems.forEach(mi => mi.classList.remove('active'));
                    this.classList.add('active');
                    
                        // 更新活动内容区
                        contentSections.forEach(section => {
                            section.classList.remove('active');
                        if (section.id === target) {
                                section.classList.add('active');
                        }
                    });
                        
                        // 更新URL以反映当前页面，但不刷新
                        history.pushState(null, '', `?page=${target}`);
                });
            });
            }
            
            // 初始化菜单点击事件
            attachMenuEventListeners();
            
            // 实时数据刷新功能
            function refreshCourseData() {
                fetch('get_course_data.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.error) {
                            console.error('Error fetching course data:', data.error);
                            return;
                        }

                        // 更新已选课程数
                        const selectedCountElements = document.querySelectorAll('.dashboard-stats .stat-card:first-child .stat-value');
                        selectedCountElements.forEach(el => {
                            el.textContent = data.selected_count;
                        });

                        // 更新课程表中的剩余名额和选课状态
                        Object.keys(data.available_courses).forEach(offeringId => {
                            const courseData = data.available_courses[offeringId];
                            
                            // 更新剩余名额进度条
                            const capacityElement = document.querySelector(`form input[value="${offeringId}"]`);
                            if (capacityElement) {
                                const row = capacityElement.closest('tr');
                                if (row) {
                                    const capacityCell = row.querySelector('td:nth-child(9) div');
                                    if (capacityCell) {
                                        const percentage = courseData.RemainingPercentage;
                                        const color = percentage > 80 ? '#e74c3c' : (percentage > 50 ? '#f39c12' : '#2ecc71');
                                        
                                        capacityCell.innerHTML = `
                                            <div style="position:relative; width:100%; background:#eee; height:20px; border-radius:10px; overflow:hidden;">
                                                <div style="position:absolute; width:${percentage}%; background:${color}; height:100%;"></div>
                                                <div style="position:relative; text-align:center; line-height:20px; font-size:12px; color:#333;">${courseData.CurrentStudents}/${courseData.MaxStudents}</div>
                                            </div>
                                        `;
                                    }
                                }
                            }
                            
                            // 更新按钮状态 - 如果当前学生已选该课或课程已满，更新按钮状态
                            const actionForm = document.querySelector(`form input[value="${offeringId}"]`);
                            if (actionForm) {
                                const actionCell = actionForm.closest('td');
                                if (actionCell) {
                                    if (courseData.SelectionStatus === 'selected') {
                                        // 已选课，显示退选按钮
                                        actionCell.innerHTML = `
                                            <form method="post" onsubmit="return confirm('确定要退出这门课程吗？');" class="action-form">
                                                <input type="hidden" name="action" value="withdraw_course">
                                                <input type="hidden" name="offering_id" value="${offeringId}">
                                                <input type="hidden" name="return_page" value="course-selection">
                                                <input type="hidden" name="scroll_position" class="scroll_position-input">
                                                <button type="submit" class="withdraw-btn">退选</button>
                                            </form>
                                        `;
                                    } else if (courseData.CurrentStudents >= courseData.MaxStudents) {
                                        // 课程已满，禁用选课按钮
                                        actionCell.innerHTML = `
                                            <form method="post" class="action-form">
                                                <input type="hidden" name="action" value="select_course">
                                                <input type="hidden" name="offering_id" value="${offeringId}">
                                                <input type="hidden" name="scroll_position" class="scroll_position-input">
                                                <button type="submit" class="enroll-btn" disabled title="该课程已满">选课</button>
                                            </form>
                                        `;
                                    }
                                    
                                    // 重新绑定表单提交事件
                                    const newForm = actionCell.querySelector('form');
                                    if (newForm) {
                                        newForm.addEventListener('submit', function() {
                                            const scrollPosition = window.scrollY || document.documentElement.scrollTop;
                                            const scrollInput = this.querySelector('.scroll_position-input');
                                            if (scrollInput) {
                                                scrollInput.value = scrollPosition;
                                            }
                                        });
                                    }
                                }
                            }
                        });

                        // 更新可选课程数
                        const availableCountElement = document.querySelector('.dashboard-stats .stat-card:last-child .stat-value');
                        if (availableCountElement) {
                            const availableCourses = Object.values(data.available_courses).filter(course => 
                                !course.SelectionStatus && course.CurrentStudents < course.MaxStudents
                            ).length;
                            availableCountElement.textContent = availableCourses;
                        }
                        
                        // 确保菜单事件监听器在DOM更新后仍然有效
                        attachMenuEventListeners();
                    })
                    .catch(error => {
                        console.error('Error refreshing course data:', error);
                    });
            }

            // 每15秒自动刷新一次课程数据（减少间隔）
            setInterval(refreshCourseData, 3000);
        });

        // Function to update grades in real-time
        function updateGrades() {
            fetch('get_grades.php?_=' + new Date().getTime()) // 添加时间戳防止缓存
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const grades = data.grades;
                        // Loop through each course in the selected courses table
                        document.querySelectorAll('#selected-courses table tbody tr').forEach(row => {
                            // Get the course code from the first cell
                            const courseCode = row.cells[0].textContent.trim();
                            // Find the matching course in the returned data
                            const course = grades.find(g => g.courseCode === courseCode);
                            if (course) {
                                // Update the grade cell (8th column, index 7)
                                const gradeCell = row.cells[7];
                                if (gradeCell) {
                                    // Only update if the grade has changed
                                    if (gradeCell.textContent.trim() !== course.grade) {
                                        gradeCell.textContent = course.grade;
                                        // Highlight the cell to indicate it was updated
                                        gradeCell.classList.add('updated-grade');
                                        setTimeout(() => {
                                            gradeCell.classList.remove('updated-grade');
                                        }, 3000);
                                    }
                                }
                            }
                        });
                    }
                })
                .catch(error => console.error('Error fetching grades:', error));
        }

        // Update grades every 15 seconds (减少间隔)
        setInterval(updateGrades, 3000);

        // 页面加载后立即更新一次成绩
        updateGrades();
    </script>
</body>
</html> 