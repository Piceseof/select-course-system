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
    SELECT co.OfferingID, c.CourseCode, c.CourseName, co.MaxStudents, co.CurrentStudents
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

// 获取成绩统计数据
$stats_stmt = $conn->prepare("
    SELECT 
        COUNT(*) as total_students,
        COUNT(CASE WHEN Grade IS NOT NULL AND Grade != '' THEN 1 END) as graded_count,
        ROUND(AVG(CASE WHEN Grade BETWEEN 0 AND 100 THEN Grade ELSE NULL END), 2) as avg_grade,
        MAX(CASE WHEN Grade BETWEEN 0 AND 100 THEN Grade ELSE NULL END) as max_grade,
        MIN(CASE WHEN Grade BETWEEN 0 AND 100 THEN Grade ELSE NULL END) as min_grade,
        SUM(CASE WHEN Grade BETWEEN 90 AND 100 THEN 1 ELSE 0 END) as a_count,
        SUM(CASE WHEN Grade BETWEEN 80 AND 89 THEN 1 ELSE 0 END) as b_count,
        SUM(CASE WHEN Grade BETWEEN 70 AND 79 THEN 1 ELSE 0 END) as c_count,
        SUM(CASE WHEN Grade BETWEEN 60 AND 69 THEN 1 ELSE 0 END) as d_count,
        SUM(CASE WHEN Grade BETWEEN 0 AND 59 THEN 1 ELSE 0 END) as f_count,
        SUM(CASE WHEN Grade IS NULL OR Grade = '' OR Grade NOT BETWEEN 0 AND 100 THEN 1 ELSE 0 END) as no_grade_count
    FROM CourseSelections
    WHERE OfferingID = ?
");
$stats_stmt->bind_param("i", $offering_id);
$stats_stmt->execute();
$stats_result = $stats_stmt->get_result();
$stats = $stats_result->fetch_assoc();

// 获取选课学生列表和成绩
$students_stmt = $conn->prepare("
    SELECT s.StudentNumber, s.Name, s.Gender, s.Class, 
           d.DepartmentName, cs.Grade, cs.Remarks
    FROM CourseSelections cs
    JOIN Students s ON cs.StudentID = s.StudentID
    LEFT JOIN Departments d ON s.DepartmentID = d.DepartmentID
    WHERE cs.OfferingID = ?
    ORDER BY 
        CASE 
            WHEN cs.Grade IS NULL OR cs.Grade = '' THEN 1 
            ELSE 0 
        END,
        CASE 
            WHEN cs.Grade REGEXP '^[0-9]+(\.[0-9]+)?$' THEN 0
            ELSE 1
        END,
        CAST(cs.Grade AS DECIMAL(5,2)) DESC,
        s.StudentNumber
");

// 检查SQL语句是否准备成功
if ($students_stmt === false) {
    die("准备SQL语句失败: " . $conn->error);
}

$students_stmt->bind_param("i", $offering_id);
$students_stmt->execute();
$students_result = $students_stmt->get_result();

// 设置CSV文件头
$filename = "成绩单_{$course_info['CourseCode']}_{$course_info['CourseName']}_" . date("Ymd") . ".csv";
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

// 创建文件句柄
$output = fopen('php://output', 'w');

// 添加BOM以支持中文
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

// 添加课程信息
fprintf($output, "《%s》%s - 学生成绩单\n", $course_info['CourseName'], $course_info['CourseCode']);
fprintf($output, "导出时间：%s\n", date('Y-m-d H:i:s'));
fprintf($output, "选课人数：%d，已录入成绩人数：%d\n", $stats['total_students'], $stats['graded_count']);
fprintf($output, "平均分：%s，最高分：%s，最低分：%s\n\n", 
    $stats['avg_grade'] ? number_format($stats['avg_grade'], 2) : '暂无', 
    $stats['max_grade'] ? $stats['max_grade'] : '暂无', 
    $stats['min_grade'] ? $stats['min_grade'] : '暂无'
);

// 添加成绩分布统计
fprintf($output, "成绩分布情况:\n");
fprintf($output, "优秀(90-100): %d 人 (%.1f%%)\n", 
    $stats['a_count'], 
    $stats['total_students'] > 0 ? ($stats['a_count'] / $stats['total_students'] * 100) : 0
);
fprintf($output, "良好(80-89): %d 人 (%.1f%%)\n", 
    $stats['b_count'], 
    $stats['total_students'] > 0 ? ($stats['b_count'] / $stats['total_students'] * 100) : 0
);
fprintf($output, "中等(70-79): %d 人 (%.1f%%)\n", 
    $stats['c_count'], 
    $stats['total_students'] > 0 ? ($stats['c_count'] / $stats['total_students'] * 100) : 0
);
fprintf($output, "及格(60-69): %d 人 (%.1f%%)\n", 
    $stats['d_count'], 
    $stats['total_students'] > 0 ? ($stats['d_count'] / $stats['total_students'] * 100) : 0
);
fprintf($output, "不及格(<60): %d 人 (%.1f%%)\n", 
    $stats['f_count'], 
    $stats['total_students'] > 0 ? ($stats['f_count'] / $stats['total_students'] * 100) : 0
);
fprintf($output, "未录入: %d 人 (%.1f%%)\n\n", 
    $stats['no_grade_count'], 
    $stats['total_students'] > 0 ? ($stats['no_grade_count'] / $stats['total_students'] * 100) : 0
);

// 添加表头
$csv_separator = ",";
fputcsv($output, [
    '学号', '姓名', '性别', '班级', '院系', '成绩', '备注'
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
        $row['Grade'] ?? '',
        $row['Remarks'] ?? ''
    ], $csv_separator);
}

// 关闭文件句柄
fclose($output);

// 关闭数据库连接
$verify_stmt->close();
$stats_stmt->close();
$students_stmt->close();
$conn->close();

// 终止脚本防止其他输出
exit; 