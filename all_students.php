<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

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

// 获取教师教授的所有课程
$courses_stmt = $conn->prepare("
    SELECT co.OfferingID, c.CourseCode, c.CourseName, 
           COUNT(cs.SelectionID) as StudentCount
    FROM CourseOfferings co
    JOIN Courses c ON co.CourseID = c.CourseID
    LEFT JOIN CourseSelections cs ON co.OfferingID = cs.OfferingID
    WHERE co.TeacherID = ?
    GROUP BY co.OfferingID
    ORDER BY c.CourseCode
");
$courses_stmt->bind_param("i", $teacher['TeacherID']);
$courses_stmt->execute();
$courses_result = $courses_stmt->get_result();
$courses = [];
$total_students = 0;
while ($row = $courses_result->fetch_assoc()) {
    $courses[] = $row;
    $total_students += $row['StudentCount'];
}

// 获取所有选修了教师课程的学生（去重）
$students_stmt = $conn->prepare("
    SELECT DISTINCT s.StudentID, s.StudentNumber, s.Name, s.Gender, s.Class, 
           d.DepartmentName, COUNT(cs.SelectionID) as CourseCount
    FROM Students s
    JOIN CourseSelections cs ON s.StudentID = cs.StudentID
    JOIN CourseOfferings co ON cs.OfferingID = co.OfferingID
    LEFT JOIN Departments d ON s.DepartmentID = d.DepartmentID
    WHERE co.TeacherID = ?
    GROUP BY s.StudentID
    ORDER BY s.StudentNumber
");
$students_stmt->bind_param("i", $teacher['TeacherID']);
$students_stmt->execute();
$students_result = $students_stmt->get_result();
$students = [];
while ($row = $students_result->fetch_assoc()) {
    $students[] = $row;
}

// 获取班级统计
$class_stats = [];
foreach ($students as $student) {
    $class = $student['Class'] ?: '未分配班级';
    if (!isset($class_stats[$class])) {
        $class_stats[$class] = 0;
    }
    $class_stats[$class]++;
}

// 按人数降序排序班级
arsort($class_stats);

// 获取院系统计
$department_stats = [];
foreach ($students as $student) {
    $department = $student['DepartmentName'] ?: '未分配院系';
    if (!isset($department_stats[$department])) {
        $department_stats[$department] = 0;
    }
    $department_stats[$department]++;
}

// 按人数降序排序院系
arsort($department_stats);

// 关闭数据库连接
$teacher_stmt->close();
$courses_stmt->close();
$students_stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>学生名单 - 选课系统</title>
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
        
        .stats-container {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .stats-box {
            flex: 1;
            padding: 20px;
            background-color: #f9f9f9;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
        
        .stats-box h3 {
            margin-top: 0;
            border-bottom: 1px solid #ddd;
            padding-bottom: 10px;
            margin-bottom: 15px;
        }
        
        .stat-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px dashed #eee;
        }
        
        .summary-box {
            display: flex;
            gap: 20px;
            margin-bottom: 20px;
        }
        
        .summary-item {
            flex: 1;
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .summary-item h3 {
            margin: 0;
            font-size: 36px;
            margin-bottom: 5px;
        }
        
        .summary-item p {
            margin: 0;
            opacity: 0.8;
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
            <h1>学生名单</h1>
            <a href="teacher_dashboard.php" class="btn">返回主页</a>
        </div>
        
        <div class="navigation">
            <a href="teacher_dashboard.php">教师主页</a> &gt; 学生名单
        </div>
        
        <div class="summary-box">
            <div class="summary-item">
                <h3><?php echo count($courses); ?></h3>
                <p>开设课程数</p>
            </div>
            <div class="summary-item">
                <h3><?php echo count($students); ?></h3>
                <p>总学生人数</p>
            </div>
            <div class="summary-item">
                <h3><?php echo $total_students; ?></h3>
                <p>总选课人次</p>
            </div>
            <div class="summary-item">
                <h3><?php echo count($class_stats); ?></h3>
                <p>涉及班级数</p>
            </div>
        </div>
        
        <div class="stats-container">
            <div class="stats-box">
                <h3>班级分布</h3>
                <?php if (empty($class_stats)): ?>
                    <p>暂无数据</p>
                <?php else: ?>
                    <?php foreach ($class_stats as $class => $count): ?>
                        <div class="stat-item">
                            <span><?php echo $class; ?></span>
                            <span><strong><?php echo $count; ?></strong> 人</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <div class="stats-box">
                <h3>院系分布</h3>
                <?php if (empty($department_stats)): ?>
                    <p>暂无数据</p>
                <?php else: ?>
                    <?php foreach ($department_stats as $department => $count): ?>
                        <div class="stat-item">
                            <span><?php echo $department; ?></span>
                            <span><strong><?php echo $count; ?></strong> 人</span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="section">
            <h2>我的课程 (<?php echo count($courses); ?>)</h2>
            
            <?php if (empty($courses)): ?>
                <p>您当前没有任何授课任务。</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>课程代码</th>
                            <th>课程名称</th>
                            <th>选课人数</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($courses as $course): ?>
                            <tr>
                                <td><?php echo $course['CourseCode']; ?></td>
                                <td><?php echo $course['CourseName']; ?></td>
                                <td><?php echo $course['StudentCount']; ?></td>
                                <td>
                                    <a href="course_students.php?id=<?php echo $course['OfferingID']; ?>&from=all_students" class="btn">查看学生</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        
        <div class="section">
            <h2>学生列表 (<?php echo count($students); ?>)</h2>
            
            <?php if (empty($students)): ?>
                <p>暂无学生选修您的课程。</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>学号</th>
                            <th>姓名</th>
                            <th>性别</th>
                            <th>班级</th>
                            <th>院系</th>
                            <th>选课数量</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <tr>
                                <td><?php echo $student['StudentNumber']; ?></td>
                                <td><?php echo $student['Name']; ?></td>
                                <td><?php echo $student['Gender'] == 'male' ? '男' : ($student['Gender'] == 'female' ? '女' : '其他'); ?></td>
                                <td><?php echo $student['Class'] ?: '未分配'; ?></td>
                                <td><?php echo $student['DepartmentName'] ?: '未分配'; ?></td>
                                <td><?php echo $student['CourseCount']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html> 