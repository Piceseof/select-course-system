<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

// Add automatic redirect at the beginning of the file - after session checks
if (isset($_GET['course_id']) && is_numeric($_GET['course_id'])) {
    // Check if there's a 'from' parameter to maintain navigation path
    $from_param = isset($_GET['from']) ? "&from=" . $_GET['from'] : "";
    header("Location: course_students.php?id=" . $_GET['course_id'] . $from_param);
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// 获取教师信息
$teacher_stmt = $conn->prepare("
    SELECT TeacherID, Name FROM Teachers WHERE UserID = ?
");
$teacher_stmt->bind_param("i", $user_id);
$teacher_stmt->execute();
$teacher_result = $teacher_stmt->get_result();
$teacher = $teacher_result->fetch_assoc();

if (!$teacher) {
    // 教师账号不存在
    header('Location: login.php');
    exit;
}

// 处理成绩批量导入
if (isset($_POST['action']) && $_POST['action'] == 'import_grades' && isset($_FILES['grade_file']) && isset($_POST['offering_id'])) {
    $offering_id = $_POST['offering_id'];
    
    // 验证课程是否属于当前教师
    $verify_stmt = $conn->prepare("
        SELECT OfferingID FROM CourseOfferings WHERE OfferingID = ? AND TeacherID = ?
    ");
    $verify_stmt->bind_param("ii", $offering_id, $teacher['TeacherID']);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->get_result();
    
    if ($verify_result->num_rows == 0) {
        $message = "您没有权限管理此课程的成绩！";
        $message_type = "error";
    } else {
        // 处理上传的CSV文件
        $file = $_FILES['grade_file'];
        
        if ($file['error'] == 0 && ($file['type'] == 'text/csv' || $file['type'] == 'application/vnd.ms-excel')) {
            $handle = fopen($file['tmp_name'], 'r');
            
            // 跳过表头
            fgetcsv($handle);
            
            // 开始事务
            $conn->begin_transaction();
            
            try {
                $update_stmt = $conn->prepare("
                    UPDATE CourseSelections
                    SET Grade = ?, Remarks = ?
                    WHERE OfferingID = ? AND StudentID = (
                        SELECT StudentID FROM Students WHERE StudentNumber = ?
                    )
                ");
                
                $success_count = 0;
                $failed_count = 0;
                
                while (($data = fgetcsv($handle)) !== FALSE) {
                    if (count($data) >= 3) {
                        $student_number = trim($data[0]);
                        $grade = trim($data[1]);
                        $remarks = trim($data[2] ?? '');
                        
                        $update_stmt->bind_param("ssis", $grade, $remarks, $offering_id, $student_number);
                        
                        if ($update_stmt->execute() && $update_stmt->affected_rows > 0) {
                            $success_count++;
                        } else {
                            $failed_count++;
                        }
                    }
                }
                
                fclose($handle);
                
                // 提交事务
                $conn->commit();
                
                $message = "成绩导入完成！成功更新 {$success_count} 条记录，失败 {$failed_count} 条记录。";
                $message_type = "success";
            } catch (Exception $e) {
                // 回滚事务
                $conn->rollback();
                
                $message = "成绩导入失败：" . $e->getMessage();
                $message_type = "error";
            }
        } else {
            $message = "文件上传失败或格式不正确！请上传CSV格式文件。";
            $message_type = "error";
        }
    }
}

// 处理成绩汇总统计提交
if (isset($_POST['action']) && $_POST['action'] == 'calculate_stats' && isset($_POST['offering_id'])) {
    $offering_id = $_POST['offering_id'];
    
    // 验证课程是否属于当前教师
    $verify_stmt = $conn->prepare("
        SELECT OfferingID FROM CourseOfferings WHERE OfferingID = ? AND TeacherID = ?
    ");
    $verify_stmt->bind_param("ii", $offering_id, $teacher['TeacherID']);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->get_result();
    
    if ($verify_result->num_rows == 0) {
        $message = "您没有权限管理此课程的成绩！";
        $message_type = "error";
    } else {
        // 重定向到成绩统计页面
        header("Location: grade_statistics.php?id={$offering_id}");
        exit;
    }
}

// 处理单个成绩更新
if (isset($_POST['action']) && $_POST['action'] == 'update_grade' && isset($_POST['selection_id'])) {
    $selection_id = $_POST['selection_id'];
    $grade = trim($_POST['grade'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');
    
    // 验证选课记录是否对应当前教师的课程
    $verify_stmt = $conn->prepare("
        SELECT cs.SelectionID 
        FROM CourseSelections cs
        JOIN CourseOfferings co ON cs.OfferingID = co.OfferingID
        WHERE cs.SelectionID = ? AND co.TeacherID = ?
    ");
    $verify_stmt->bind_param("ii", $selection_id, $teacher['TeacherID']);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->get_result();
    
    if ($verify_result->num_rows == 0) {
        $message = "您没有权限更新此成绩！";
        $message_type = "error";
    } else {
        $update_stmt = $conn->prepare("
            UPDATE CourseSelections
            SET Grade = ?, Remarks = ?
            WHERE SelectionID = ?
        ");
        $update_stmt->bind_param("ssi", $grade, $remarks, $selection_id);
        
        if ($update_stmt->execute()) {
            $message = "成绩更新成功！";
            $message_type = "success";
        } else {
            $message = "成绩更新失败：" . $conn->error;
            $message_type = "error";
        }
    }
}

// 获取教师的课程列表
$courses_stmt = $conn->prepare("
    SELECT co.OfferingID, c.CourseCode, c.CourseName, co.MaxStudents, co.CurrentStudents,
           COUNT(cs.SelectionID) as StudentCount,
           SUM(CASE WHEN cs.Grade IS NOT NULL AND cs.Grade != '' THEN 1 ELSE 0 END) as GradedCount
    FROM CourseOfferings co
    JOIN Courses c ON co.CourseID = c.CourseID
    LEFT JOIN CourseSelections cs ON co.OfferingID = cs.OfferingID
    WHERE co.TeacherID = ? AND co.Status != 'pending'
    GROUP BY co.OfferingID
    ORDER BY co.Status, c.CourseCode
");
$courses_stmt->bind_param("i", $teacher['TeacherID']);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result();
$courses = [];
while ($row = $courses_result->fetch_assoc()) {
    $courses[] = $row;
}

// 如果指定了课程，获取该课程的学生名单和成绩
$students = [];
$course_info = null;
if (isset($_GET['course_id']) && is_numeric($_GET['course_id'])) {
    $course_id = $_GET['course_id'];
    
    // 验证课程是否属于当前教师
    $verify_stmt = $conn->prepare("
        SELECT co.OfferingID, c.CourseCode, c.CourseName
        FROM CourseOfferings co
        JOIN Courses c ON co.CourseID = c.CourseID
        WHERE co.OfferingID = ? AND co.TeacherID = ?
    ");
    $verify_stmt->bind_param("ii", $course_id, $teacher['TeacherID']);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->get_result();
    
    if ($verify_result->num_rows > 0) {
        $course_info = $verify_result->fetch_assoc();
        
        // 获取选课学生列表
        $students_stmt = $conn->prepare("
            SELECT cs.SelectionID, cs.StudentID, cs.Grade, cs.Remarks,
                   s.StudentNumber, s.Name, s.Gender, s.Class
            FROM CourseSelections cs
            JOIN Students s ON cs.StudentID = s.StudentID
            WHERE cs.OfferingID = ?
            ORDER BY s.StudentNumber
        ");
        if ($students_stmt === false) {
            die("错误准备SQL: " . $conn->error);
        }
        $students_stmt->bind_param("i", $course_id);
        $students_stmt->execute();
        $students_result = $students_stmt->get_result();
        
        while ($row = $students_result->fetch_assoc()) {
            $students[] = $row;
        }
    }
}

// 关闭数据库连接
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>成绩管理 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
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
        
        .btn {
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: bold;
            transition: all 0.3s ease;
        }
        
        .btn:hover {
            background: linear-gradient(135deg, #2980b9, #3498db);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .btn-sm {
            padding: 5px 10px;
            font-size: 14px;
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
        
        .navigation {
            margin-bottom: 20px;
        }
        
        .navigation a {
            color: #3498db;
            text-decoration: none;
        }
        
        .navigation a:hover {
            text-decoration: underline;
        }
        
        .form-container {
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 20px;
            margin-bottom: 20px;
            background-color: #f9f9f9;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        .form-control {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .input-group {
            display: flex;
            align-items: center;
        }
        
        .input-group .form-control {
            flex: 1;
            border-top-right-radius: 0;
            border-bottom-right-radius: 0;
        }
        
        .input-group-append {
            margin-left: -1px;
        }
        
        .input-group-append .btn {
            border-top-left-radius: 0;
            border-bottom-left-radius: 0;
        }
        
        .notification {
            padding: 15px;
            margin-bottom: 20px;
            border-radius: 4px;
        }
        
        .notification.success {
            background-color: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .notification.error {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        
        .progress-container {
            background-color: #f1f1f1;
            width: 100%;
            height: 20px;
            border-radius: 10px;
            position: relative;
            overflow: hidden;
        }
        
        .progress-bar {
            height: 100%;
            background: linear-gradient(135deg, #3498db, #2980b9);
            border-radius: 10px;
            transition: width 0.3s ease;
        }
        
        .progress-text {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #333;
            font-weight: bold;
            font-size: 12px;
        }
        
        .card {
            border: 1px solid #ddd;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            transition: all 0.3s ease;
            background-color: white;
        }
        
        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }
        
        .card-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 10px;
            color: #2c3e50;
        }
        
        .card-text {
            margin-bottom: 10px;
            color: #555;
        }
        
        .card-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 10px;
        }
        
        .card-actions .btn {
            margin-left: 10px;
        }
        
        .grade-form {
            display: flex;
            align-items: center;
        }
        
        .grade-input {
            width: 70px;
            padding: 5px;
            border: 1px solid #ddd;
            border-radius: 4px;
            margin-right: 5px;
        }
        
        .remarks-input {
            flex: 1;
            padding: 5px;
            border: 1px solid #ddd;
            border-radius: 4px;
            margin-right: 5px;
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
            <h1>成绩管理</h1>
            <a href="teacher_dashboard.php" class="btn">返回主页</a>
        </div>
        
        <div class="navigation">
            <a href="teacher_dashboard.php">教师主页</a> &gt; 成绩管理
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="notification <?php echo $message_type == 'success' ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <div class="section">
            <h2>我的课程</h2>
            
            <?php if (empty($courses)): ?>
                <p>您当前没有任何授课任务。</p>
            <?php else: ?>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(350px, 1fr)); gap: 20px;">
                    <?php foreach ($courses as $course): ?>
                        <?php
                            $progress = 0;
                            if ($course['StudentCount'] > 0) {
                                $progress = round(($course['GradedCount'] / $course['StudentCount']) * 100);
                            }
                            $progressColor = "#3498db";
                            if ($progress >= 100) {
                                $progressColor = "#27ae60";
                            } else if ($progress >= 75) {
                                $progressColor = "#2ecc71";
                            } else if ($progress >= 50) {
                                $progressColor = "#f39c12";
                            } else if ($progress >= 25) {
                                $progressColor = "#e67e22";
                            } else {
                                $progressColor = "#e74c3c";
                            }
                        ?>
                        <div class="card">
                            <div class="card-title"><?php echo $course['CourseName']; ?></div>
                            <div class="card-text"><strong>课程代码:</strong> <?php echo $course['CourseCode']; ?></div>
                            <div class="card-text"><strong>选课人数:</strong> <?php echo $course['StudentCount']; ?> / <?php echo $course['MaxStudents']; ?></div>
                            <div class="card-text"><strong>成绩录入:</strong></div>
                            <div class="progress-container">
                                <div class="progress-bar" style="width: <?php echo $progress; ?>%; background: linear-gradient(135deg, <?php echo $progressColor; ?>, <?php echo $progressColor; ?>80);"></div>
                                <div class="progress-text"><?php echo $progress; ?>%（<?php echo $course['GradedCount']; ?>/<?php echo $course['StudentCount']; ?>）</div>
                            </div>
                            <div class="card-actions">
                                <a href="course_students.php?id=<?php echo $course['OfferingID']; ?>" class="btn btn-sm">管理成绩</a>
                                <a href="grade_statistics.php?id=<?php echo $course['OfferingID']; ?>" class="btn btn-sm btn-success">成绩统计</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        
        <?php if ($course_info): ?>
            <div class="section">
                <h2>课程成绩管理: <?php echo $course_info['CourseCode'] . ' - ' . $course_info['CourseName']; ?></h2>
                
                <div style="text-align: center; margin-bottom: 20px;">
                    <div class="form-container">
                        <h3>成绩统计</h3>
                        <form method="post" action="">
                            <input type="hidden" name="action" value="calculate_stats">
                            <input type="hidden" name="offering_id" value="<?php echo $course_info['OfferingID']; ?>">
                            
                            <p>查看本课程的成绩统计数据，包括平均分、最高分、最低分、分数分布等。</p>
                            
                            <button type="submit" class="btn">查看成绩统计</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html> 