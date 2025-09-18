<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

// 获取课程ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: teacher_dashboard.php');
    exit;
}

$offering_id = $_GET['id'];
$user_id = $_SESSION['user_id'];

// 验证该教师是否有权查看此课程
$verify_stmt = $conn->prepare("
    SELECT co.OfferingID, c.CourseCode, c.CourseName
    FROM CourseOfferings co
    JOIN Courses c ON co.CourseID = c.CourseID
    JOIN Teachers t ON co.TeacherID = t.TeacherID
    WHERE co.OfferingID = ? AND t.UserID = ?
");
$verify_stmt->bind_param("ii", $offering_id, $user_id);
$verify_stmt->execute();
$result = $verify_stmt->get_result();

if ($result->num_rows == 0) {
    // 没有权限查看此课程
    header('Location: teacher_dashboard.php');
    exit;
}

$course_info = $result->fetch_assoc();

// 获取选课学生列表
$students_stmt = $conn->prepare("
    SELECT s.StudentNumber, s.Name, s.Gender, s.Class, 
           d.DepartmentName, cs.Grade, cs.Remarks, cs.SelectionTime
    FROM CourseSelections cs
    JOIN Students s ON cs.StudentID = s.StudentID
    LEFT JOIN Departments d ON s.DepartmentID = d.DepartmentID
    WHERE cs.OfferingID = ?
    ORDER BY s.StudentNumber
");

// 检查SQL语句是否准备成功
if ($students_stmt === false) {
    die("准备SQL语句失败: " . $conn->error);
}

$students_stmt->bind_param("i", $offering_id);
$students_stmt->execute();
$students_result = $students_stmt->get_result();

// 设置CSV文件头，使用Excel友好的格式
$filename = "学生名单_{$course_info['CourseCode']}_{$course_info['CourseName']}_" . date("Ymd") . ".csv";
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// 创建文件句柄
$output = fopen('php://output', 'w');

// 添加BOM以支持中文和Excel兼容
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// 添加标题行
fprintf($output, "《%s》%s - 选课学生名单\n", $course_info['CourseName'], $course_info['CourseCode']);
fprintf($output, "导出时间：%s\n\n", date('Y-m-d H:i:s'));

// 添加表头并定义更美观的分隔符和格式
$csv_separator = ",";
fputcsv($output, [
    '学号', '姓名', '性别', '班级', '院系', '选课时间', '成绩', '备注'
], $csv_separator);

// 添加数据行
while ($row = $students_result->fetch_assoc()) {
    // 转换性别
    $gender = $row['Gender'] == 'male' ? '男' : ($row['Gender'] == 'female' ? '女' : '其他');
    
    fputcsv($output, [
        $row['StudentNumber'],
        $row['Name'],
        $gender,
        $row['Class'],
        $row['DepartmentName'] ?? '未分配',
        date('Y-m-d H:i', strtotime($row['SelectionTime'])),
        $row['Grade'] ?? '',
        $row['Remarks'] ?? ''
    ], $csv_separator);
}

// 添加总结信息
fprintf($output, "\n总学生数：%d\n", $students_result->num_rows);

// 关闭文件句柄
fclose($output);

// 关闭数据库连接
$verify_stmt->close();
$students_stmt->close();
$conn->close();

// 终止脚本防止其他输出
exit; 