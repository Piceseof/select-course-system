<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

// 检查课程ID参数
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: grade_management.php');
    exit;
}

$offering_id = $_GET['id'];
$user_id = $_SESSION['user_id'];

// 检查来源页面
$from_all_students = false;
if (isset($_GET['from']) && $_GET['from'] == 'all_students') {
    $from_all_students = true;
}
// 如果没有指定来源但有HTTP_REFERER，检查是否来自all_students.php
else if (isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'all_students.php') !== false) {
    $from_all_students = true;
}

// 获取教师信息
$teacher_stmt = $conn->prepare("
    SELECT TeacherID FROM Teachers WHERE UserID = ?
");
$teacher_stmt->bind_param("i", $user_id);
$teacher_stmt->execute();
$teacher_result = $teacher_stmt->get_result();
$teacher = $teacher_result->fetch_assoc();

if (!$teacher) {
    header('Location: login.php');
    exit;
}

// 验证教师是否有权限查看此课程
$verify_stmt = $conn->prepare("
    SELECT co.OfferingID, c.CourseCode, c.CourseName, co.MaxStudents, co.CurrentStudents
    FROM CourseOfferings co
    JOIN Courses c ON co.CourseID = c.CourseID
    WHERE co.OfferingID = ? AND co.TeacherID = ?
");
$verify_stmt->bind_param("ii", $offering_id, $teacher['TeacherID']);
$verify_stmt->execute();
$verify_result = $verify_stmt->get_result();

if ($verify_result->num_rows == 0) {
    header('Location: grade_management.php');
    exit;
}

$course_info = $verify_result->fetch_assoc();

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

// 获取成绩详情
$grades_stmt = $conn->prepare("
    SELECT cs.Grade, COUNT(*) as count
    FROM CourseSelections cs
    WHERE cs.OfferingID = ? AND cs.Grade IS NOT NULL AND cs.Grade != ''
    GROUP BY cs.Grade
    ORDER BY cs.Grade DESC
");
$grades_stmt->bind_param("i", $offering_id);
$grades_stmt->execute();
$grades_result = $grades_stmt->get_result();
$grades = [];
while ($row = $grades_result->fetch_assoc()) {
    $grades[] = $row;
}

// 获取学生成绩列表
$students_stmt = $conn->prepare("
    SELECT s.StudentNumber, s.Name, s.Gender, s.Class, d.DepartmentName,
           cs.Grade, cs.Remarks
    FROM CourseSelections cs
    JOIN Students s ON cs.StudentID = s.StudentID
    LEFT JOIN Departments d ON s.DepartmentID = d.DepartmentID
    WHERE cs.OfferingID = ?
    ORDER BY s.StudentNumber
");
if ($students_stmt === false) {
    die("错误准备SQL: " . $conn->error);
}
$students_stmt->bind_param("i", $offering_id);
$students_stmt->execute();
$students_result = $students_stmt->get_result();
$students = [];
while ($row = $students_result->fetch_assoc()) {
    $students[] = $row;
}

// 关闭数据库连接
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>成绩统计 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
        
        .stats-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background-color: #f9f9f9;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            text-align: center;
        }
        
        .stat-value {
            font-size: 28px;
            font-weight: bold;
            color: #2980b9;
            margin: 10px 0;
        }
        
        .stat-label {
            color: #7f8c8d;
            font-size: 14px;
        }
        
        .charts-container {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .chart-container {
            flex: 1;
            min-width: 300px;
            background-color: #f9f9f9;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
        }
        
        .grade-distribution {
            display: flex;
            margin-bottom: 20px;
            height: 40px;
            border-radius: 4px;
            overflow: hidden;
        }
        
        .grade-segment {
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            transition: width 0.5s ease;
        }
        
        .grade-a {
            background-color: #27ae60;
        }
        
        .grade-b {
            background-color: #2ecc71;
        }
        
        .grade-c {
            background-color: #f39c12;
        }
        
        .grade-d {
            background-color: #e67e22;
        }
        
        .grade-f {
            background-color: #e74c3c;
        }
        
        .grade-none {
            background-color: #95a5a6;
        }
        
        .grade-legend {
            display: flex;
            flex-wrap: wrap;
            margin-top: 10px;
            gap: 10px;
        }
        
        .legend-item {
            display: flex;
            align-items: center;
            margin-right: 15px;
            font-size: 14px;
        }
        
        .legend-color {
            width: 15px;
            height: 15px;
            border-radius: 3px;
            margin-right: 5px;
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
            text-decoration: none;
            display: inline-block;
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
        
        .export-btn {
            background: linear-gradient(135deg, #27ae60, #2ecc71);
        }
        
        .export-btn:hover {
            background: linear-gradient(135deg, #2ecc71, #27ae60);
        }
        
        .grade-a-bg {
            background-color: rgba(39, 174, 96, 0.1);
        }
        
        .grade-b-bg {
            background-color: rgba(46, 204, 113, 0.1);
        }
        
        .grade-c-bg {
            background-color: rgba(243, 156, 18, 0.1);
        }
        
        .grade-d-bg {
            background-color: rgba(230, 126, 34, 0.1);
        }
        
        .grade-f-bg {
            background-color: rgba(231, 76, 60, 0.1);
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
            <h1>成绩统计分析</h1>
            <div>
                <?php if ($from_all_students): ?>
                    <a href="course_students.php?id=<?php echo $offering_id; ?>&from=all_students" class="btn">返回学生列表</a>
                <?php else: ?>
                    <a href="grade_management.php?course_id=<?php echo $offering_id; ?>" class="btn">返回成绩管理</a>
                <?php endif; ?>
                <a href="export_grades.php?id=<?php echo $offering_id; ?>" class="btn export-btn">导出成绩</a>
            </div>
        </div>
        
        <div class="navigation">
            <a href="teacher_dashboard.php">教师主页</a> &gt; 
            <?php if ($from_all_students): ?>
                <a href="all_students.php">学生名单</a> &gt;
                <a href="course_students.php?id=<?php echo $offering_id; ?>&from=all_students">学生列表</a> &gt;
            <?php else: ?>
                <a href="grade_management.php">成绩管理</a> &gt; 
            <?php endif; ?>
            成绩统计
        </div>
        
        <div class="section">
            <h2>课程信息</h2>
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-label">课程编码</div>
                    <div class="stat-value" style="font-size: 20px;"><?php echo $course_info['CourseCode']; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">课程名称</div>
                    <div class="stat-value" style="font-size: 20px;"><?php echo $course_info['CourseName']; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">选课人数</div>
                    <div class="stat-value"><?php echo $stats['total_students']; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">已录入成绩</div>
                    <div class="stat-value"><?php echo $stats['graded_count']; ?></div>
                    <div style="font-size: 12px; color: #7f8c8d;">
                        <?php echo $stats['total_students'] > 0 ? round(($stats['graded_count'] / $stats['total_students']) * 100, 1) : 0; ?>%
                    </div>
                </div>
            </div>
        </div>
        
        <div class="section">
            <h2>成绩统计</h2>
            
            <div class="stats-container">
                <div class="stat-card">
                    <div class="stat-label">平均分</div>
                    <div class="stat-value"><?php echo $stats['avg_grade'] ?: '暂无'; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">最高分</div>
                    <div class="stat-value"><?php echo $stats['max_grade'] ?: '暂无'; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">最低分</div>
                    <div class="stat-value"><?php echo $stats['min_grade'] ?: '暂无'; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">及格率</div>
                    <?php
                    $graded_numeric_count = $stats['a_count'] + $stats['b_count'] + $stats['c_count'] + $stats['d_count'] + $stats['f_count'];
                    $pass_rate = $graded_numeric_count > 0 ? round((($stats['a_count'] + $stats['b_count'] + $stats['c_count'] + $stats['d_count']) / $graded_numeric_count) * 100, 1) : 0;
                    ?>
                    <div class="stat-value"><?php echo $pass_rate; ?>%</div>
                </div>
            </div>
            
            <div class="charts-container">
                <div class="chart-container">
                    <h3>分数段分布</h3>
                    
                    <?php
                    $total_with_grades = $stats['a_count'] + $stats['b_count'] + $stats['c_count'] + $stats['d_count'] + $stats['f_count'] + $stats['no_grade_count'];
                    $a_percent = $total_with_grades > 0 ? ($stats['a_count'] / $total_with_grades) * 100 : 0;
                    $b_percent = $total_with_grades > 0 ? ($stats['b_count'] / $total_with_grades) * 100 : 0;
                    $c_percent = $total_with_grades > 0 ? ($stats['c_count'] / $total_with_grades) * 100 : 0;
                    $d_percent = $total_with_grades > 0 ? ($stats['d_count'] / $total_with_grades) * 100 : 0;
                    $f_percent = $total_with_grades > 0 ? ($stats['f_count'] / $total_with_grades) * 100 : 0;
                    $no_grade_percent = $total_with_grades > 0 ? ($stats['no_grade_count'] / $total_with_grades) * 100 : 0;
                    ?>
                    
                    <div class="grade-distribution">
                        <div class="grade-segment grade-a" style="width: <?php echo $a_percent; ?>%;" title="优秀(90-100分): <?php echo $stats['a_count']; ?>人">
                            <?php if ($a_percent >= 5): echo $stats['a_count']; endif; ?>
                        </div>
                        <div class="grade-segment grade-b" style="width: <?php echo $b_percent; ?>%;" title="良好(80-89分): <?php echo $stats['b_count']; ?>人">
                            <?php if ($b_percent >= 5): echo $stats['b_count']; endif; ?>
                        </div>
                        <div class="grade-segment grade-c" style="width: <?php echo $c_percent; ?>%;" title="中等(70-79分): <?php echo $stats['c_count']; ?>人">
                            <?php if ($c_percent >= 5): echo $stats['c_count']; endif; ?>
                        </div>
                        <div class="grade-segment grade-d" style="width: <?php echo $d_percent; ?>%;" title="及格(60-69分): <?php echo $stats['d_count']; ?>人">
                            <?php if ($d_percent >= 5): echo $stats['d_count']; endif; ?>
                        </div>
                        <div class="grade-segment grade-f" style="width: <?php echo $f_percent; ?>%;" title="不及格(<60分): <?php echo $stats['f_count']; ?>人">
                            <?php if ($f_percent >= 5): echo $stats['f_count']; endif; ?>
                        </div>
                        <div class="grade-segment grade-none" style="width: <?php echo $no_grade_percent; ?>%;" title="未录入成绩: <?php echo $stats['no_grade_count']; ?>人">
                            <?php if ($no_grade_percent >= 5): echo $stats['no_grade_count']; endif; ?>
                        </div>
                    </div>
                    
                    <div class="grade-legend">
                        <div class="legend-item">
                            <div class="legend-color grade-a"></div>
                            <span>优秀(90-100): <?php echo $stats['a_count']; ?>人</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color grade-b"></div>
                            <span>良好(80-89): <?php echo $stats['b_count']; ?>人</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color grade-c"></div>
                            <span>中等(70-79): <?php echo $stats['c_count']; ?>人</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color grade-d"></div>
                            <span>及格(60-69): <?php echo $stats['d_count']; ?>人</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color grade-f"></div>
                            <span>不及格(<60): <?php echo $stats['f_count']; ?>人</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-color grade-none"></div>
                            <span>未录入: <?php echo $stats['no_grade_count']; ?>人</span>
                        </div>
                    </div>
                </div>
                
                <div class="chart-container">
                    <h3>分数分布图</h3>
                    <canvas id="gradeDistributionChart"></canvas>
                </div>
            </div>
            
            <?php if (!empty($grades)): ?>
            <h3>成绩明细</h3>
            <table>
                <thead>
                    <tr>
                        <th>分数/等级</th>
                        <th>人数</th>
                        <th>占比</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grades as $grade): ?>
                        <?php
                        $percent = $stats['total_students'] > 0 ? round(($grade['count'] / $stats['total_students']) * 100, 1) : 0;
                        $grade_class = '';
                        if (is_numeric($grade['Grade'])) {
                            if ($grade['Grade'] >= 90) $grade_class = 'grade-a-bg';
                            else if ($grade['Grade'] >= 80) $grade_class = 'grade-b-bg';
                            else if ($grade['Grade'] >= 70) $grade_class = 'grade-c-bg';
                            else if ($grade['Grade'] >= 60) $grade_class = 'grade-d-bg';
                            else $grade_class = 'grade-f-bg';
                        }
                        ?>
                        <tr class="<?php echo $grade_class; ?>">
                            <td><?php echo $grade['Grade']; ?></td>
                            <td><?php echo $grade['count']; ?></td>
                            <td><?php echo $percent; ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        
        <div class="section">
            <h2>学生成绩列表</h2>
            
            <?php if (empty($students)): ?>
                <p>当前没有学生选择此课程。</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>学号</th>
                            <th>姓名</th>
                            <th>性别</th>
                            <th>年级班级</th>
                            <th>院系</th>
                            <th>成绩</th>
                            <th>备注</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): 
                            $grade_class = '';
                            if (is_numeric($student['Grade'])) {
                                if ($student['Grade'] >= 90) $grade_class = 'grade-a-bg';
                                else if ($student['Grade'] >= 80) $grade_class = 'grade-b-bg';
                                else if ($student['Grade'] >= 70) $grade_class = 'grade-c-bg';
                                else if ($student['Grade'] >= 60) $grade_class = 'grade-d-bg';
                                else $grade_class = 'grade-f-bg';
                            }
                        ?>
                            <tr class="<?php echo $grade_class; ?>">
                                <td><?php echo $student['StudentNumber']; ?></td>
                                <td><?php echo $student['Name']; ?></td>
                                <td><?php echo $student['Gender'] == 'male' ? '男' : ($student['Gender'] == 'female' ? '女' : '其他'); ?></td>
                                <td><?php echo $student['Class']; ?></td>
                                <td><?php echo $student['DepartmentName'] ?? '未分配'; ?></td>
                                <td><?php echo $student['Grade'] ?? '-'; ?></td>
                                <td><?php echo $student['Remarks'] ?? ''; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- 成绩统计图表 -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    
    <script>
        // 使用setTimeout延迟图表渲染，提高页面加载速度
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(function() {
                // 成绩分布饼图
                var ctxPie = document.getElementById('gradeDistributionChart').getContext('2d');
                var gradeDistributionChart = new Chart(ctxPie, {
                    type: 'pie',
                    data: {
                        labels: ['优秀(90-100)', '良好(80-89)', '中等(70-79)', '及格(60-69)', '不及格(<60)', '未录入'],
                        datasets: [{
                            data: [
                                <?php echo $stats['a_count']; ?>,
                                <?php echo $stats['b_count']; ?>,
                                <?php echo $stats['c_count']; ?>,
                                <?php echo $stats['d_count']; ?>,
                                <?php echo $stats['f_count']; ?>,
                                <?php echo $stats['no_grade_count']; ?>
                            ],
                            backgroundColor: [
                                '#27ae60',
                                '#2ecc71',
                                '#f39c12',
                                '#e67e22',
                                '#e74c3c',
                                '#95a5a6'
                            ],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: true,
                        plugins: {
                            legend: {
                                position: 'right',
                            }
                        }
                    }
                });
            }, 100); // 延迟100毫秒加载图表
        });
    </script>
</body>
</html> 