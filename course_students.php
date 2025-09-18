<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

// 处理AJAX成绩更新请求
if (isset($_POST['ajax_update']) && $_POST['ajax_update'] == 'true') {
    $student_id = $_POST['student_id'] ?? 0;
    $offering_id = $_POST['offering_id'] ?? 0;
    $grade = $_POST['grade'] ?? '';
    $remarks = $_POST['remarks'] ?? '';
    $user_id = $_SESSION['user_id'];
    
    // 验证成绩格式
    $response = array();
    if ($grade !== '') {
        if (!is_numeric($grade) || !is_int((int)$grade) || $grade < 0 || $grade > 100) {
            $response['status'] = 'error';
            $response['message'] = '成绩必须是0-100之间的整数';
            header('Content-Type: application/json');
            echo json_encode($response);
            exit;
        }
    }
    
    // 验证权限
    $verify_stmt = $conn->prepare("
        SELECT co.OfferingID 
        FROM CourseOfferings co
        JOIN Teachers t ON co.TeacherID = t.TeacherID
        WHERE co.OfferingID = ? AND t.UserID = ?
    ");
    $verify_stmt->bind_param("ii", $offering_id, $user_id);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->get_result();
    
    $response = array();
    
    if ($verify_result->num_rows == 0) {
        $response['status'] = 'error';
        $response['message'] = '您没有权限更新此成绩';
    } else {
        // 更新成绩
        $update_stmt = $conn->prepare("
            UPDATE CourseSelections 
            SET Grade = ?, Remarks = ? 
            WHERE StudentID = ? AND OfferingID = ?
        ");
        $update_stmt->bind_param("ssii", $grade, $remarks, $student_id, $offering_id);
        
        if ($update_stmt->execute()) {
            $response['status'] = 'success';
            $response['message'] = '成绩已更新';
        } else {
            $response['status'] = 'error';
            $response['message'] = '更新失败: ' . $conn->error;
        }
    }
    
    // 返回 JSON 响应
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

// 获取课程ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: teacher_dashboard.php');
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

// 验证该教师是否有权查看此课程
$verify_stmt = $conn->prepare("
    SELECT co.OfferingID, co.CourseID, c.CourseCode, c.CourseName, t.TeacherID, t.Name as TeacherName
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

// 处理成绩提交
$message = '';
$message_type = '';

if (isset($_POST['action']) && $_POST['action'] == 'update_grades') {
    $student_ids = $_POST['student_id'] ?? [];
    $grades = $_POST['grade'] ?? [];
    $remarks = $_POST['remarks'] ?? [];
    
    // 验证所有成绩
    foreach ($grades as $grade) {
        if ($grade !== '') {
            if (!is_numeric($grade) || !is_int((int)$grade) || $grade < 0 || $grade > 100) {
                $message = "成绩必须是0-100之间的整数";
                $message_type = "error";
                break;
            }
        }
    }
    
    if ($message_type !== "error") {
        // 开始事务
        $conn->begin_transaction();
        
        try {
            $update_stmt = $conn->prepare("
                UPDATE CourseSelections 
                SET Grade = ?, Remarks = ? 
                WHERE StudentID = ? AND OfferingID = ?
            ");
            
            foreach ($student_ids as $index => $student_id) {
                $grade = $grades[$index] ?? '';
                $remark = $remarks[$index] ?? '';
                
                $update_stmt->bind_param("ssii", $grade, $remark, $student_id, $offering_id);
                $update_stmt->execute();
            }
            
            // 提交事务
            $conn->commit();
            
            $message = "成绩更新成功！";
            $message_type = "success";
        } catch (Exception $e) {
            // 回滚事务
            $conn->rollback();
            
            $message = "成绩更新失败：" . $e->getMessage();
            $message_type = "error";
        }
    }
}

// 获取选课学生列表
$students_stmt = $conn->prepare("
    SELECT cs.SelectionID, cs.StudentID, cs.Grade, cs.Remarks, cs.SelectionTime,
           s.StudentNumber, s.Name, s.Gender, s.Class, d.DepartmentName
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
$verify_stmt->close();
$students_stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>课程学生列表 - 选课系统</title>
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
        
        input[type="text"] {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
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
        
        .export-btn {
            margin-left: 10px;
            background: linear-gradient(135deg, #27ae60, #2ecc71);
        }
        
        .export-btn:hover {
            background: linear-gradient(135deg, #2ecc71, #27ae60);
        }
        
        .grade-input {
            width: 80px;
        }
        
        .remarks-input {
            width: 100%;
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
        
        /* 添加即时反馈的样式 */
        .field-feedback {
            display: inline-block;
            margin-left: 10px;
            font-size: 12px;
            padding: 2px 6px;
            border-radius: 3px;
            opacity: 0;
            transition: opacity 0.3s;
        }
        
        .field-feedback.success {
            color: #155724;
            background-color: #d4edda;
            opacity: 1;
        }
        
        .field-feedback.error {
            color: #721c24;
            background-color: #f8d7da;
            opacity: 1;
        }
        
        .fadeOut {
            opacity: 0;
            transition: opacity 2s;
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
            <h1>课程学生列表</h1>
            <div>
                <?php if ($from_all_students): ?>
                    <a href="all_students.php" class="btn">返回学生名单</a>
                <?php else: ?>
                    <a href="grade_management.php" class="btn">返回成绩管理</a>
                <?php endif; ?>
                <a href="grade_statistics.php?id=<?php echo $offering_id; ?><?php echo $from_all_students ? '&from=all_students' : ''; ?>" class="btn btn-success">查看成绩统计</a>
            </div>
        </div>
        
        <div class="navigation">
            <a href="teacher_dashboard.php">教师主页</a> &gt; 
            <?php if ($from_all_students): ?>
                <a href="all_students.php">学生名单</a> &gt; 
            <?php else: ?>
                <a href="grade_management.php">成绩管理</a> &gt; 
            <?php endif; ?>
            <?php echo $course_info['CourseCode']; ?> - 学生名单
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="notification <?php echo $message_type == 'success' ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <div class="section">
            <h2>课程信息</h2>
            <p><strong>课程代码:</strong> <?php echo $course_info['CourseCode']; ?></p>
            <p><strong>课程名称:</strong> <?php echo $course_info['CourseName']; ?></p>
            <p><strong>授课教师:</strong> <?php echo $course_info['TeacherName']; ?></p>
        </div>
        
        <div class="section">
            <h2>学生列表 (共<?php echo count($students); ?>人)</h2>
            
            <div style="margin-bottom: 10px; text-align: right;">
                <a href="export_students.php?id=<?php echo $offering_id; ?>" class="btn export-btn">导出学生名单</a>
            </div>
            
            <?php if (empty($students)): ?>
                <p>当前没有学生选择此课程。</p>
            <?php else: ?>
                <form method="post" action="" id="gradeForm">
                    <input type="hidden" name="action" value="update_grades">
                    <table>
                        <thead>
                            <tr>
                                <th>学号</th>
                                <th>姓名</th>
                                <th>性别</th>
                                <th>年级</th>
                                <th>班级</th>
                                <th>院系</th>
                                <th>选课时间</th>
                                <th>成绩</th>
                                <th>备注</th>
                                <th>状态</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <tr>
                                    <td><?php echo $student['StudentNumber']; ?></td>
                                    <td><?php echo $student['Name']; ?></td>
                                    <td><?php echo $student['Gender'] == 'male' ? '男' : ($student['Gender'] == 'female' ? '女' : '其他'); ?></td>
                                    <td>-</td>
                                    <td><?php echo $student['Class']; ?></td>
                                    <td><?php echo $student['DepartmentName'] ?? '未分配'; ?></td>
                                    <td><?php echo date('Y-m-d H:i', strtotime($student['SelectionTime'])); ?></td>
                                    <td>
                                        <input type="hidden" name="student_id[]" value="<?php echo $student['StudentID']; ?>">
                                        <input type="text" name="grade[]" class="grade-input" 
                                               value="<?php echo $student['Grade'] ?? ''; ?>" 
                                               placeholder="输入成绩" 
                                               data-student-id="<?php echo $student['StudentID']; ?>"
                                               data-offering-id="<?php echo $offering_id; ?>">
                                    </td>
                                    <td>
                                        <input type="text" name="remarks[]" class="remarks-input" 
                                               value="<?php echo $student['Remarks'] ?? ''; ?>" 
                                               placeholder="备注"
                                               data-student-id="<?php echo $student['StudentID']; ?>"
                                               data-offering-id="<?php echo $offering_id; ?>">
                                    </td>
                                    <td>
                                        <span class="field-feedback" id="feedback-<?php echo $student['StudentID']; ?>"></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    
                    <div style="margin-top: 20px; text-align: center;">
                        <button type="submit" class="btn">保存所有成绩</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
        // 实时更新成绩功能
        document.addEventListener('DOMContentLoaded', function() {
            const gradeInputs = document.querySelectorAll('.grade-input');
            const remarksInputs = document.querySelectorAll('.remarks-input');
            
            // 处理成绩输入框变化
            gradeInputs.forEach(input => {
                input.addEventListener('change', function() {
                    updateGrade(this);
                });
            });
            
            // 处理备注输入框变化
            remarksInputs.forEach(input => {
                input.addEventListener('change', function() {
                    // 找到对应行的成绩输入框来触发更新
                    const studentId = this.getAttribute('data-student-id');
                    const gradeInput = document.querySelector(`.grade-input[data-student-id="${studentId}"]`);
                    updateGrade(gradeInput);
                });
            });
            
            function validateGrade(input) {
                const value = input.value;
                const feedbackElement = document.getElementById(`feedback-${input.getAttribute('data-student-id')}`);
                
                if (value === '') {
                    feedbackElement.textContent = '';
                    feedbackElement.className = 'field-feedback';
                    return true;
                }
                
                if (!/^\d+$/.test(value)) {
                    feedbackElement.textContent = '请输入整数';
                    feedbackElement.className = 'field-feedback error';
                    return false;
                }
                
                const numValue = parseInt(value);
                if (numValue < 0 || numValue > 100) {
                    feedbackElement.textContent = '成绩必须在0-100之间';
                    feedbackElement.className = 'field-feedback error';
                    return false;
                }
                
                feedbackElement.textContent = '';
                feedbackElement.className = 'field-feedback';
                return true;
            }

            function updateGrade(gradeInput) {
                if (!validateGrade(gradeInput)) {
                    return;
                }
                
                const studentId = gradeInput.getAttribute('data-student-id');
                const offeringId = gradeInput.getAttribute('data-offering-id');
                const grade = gradeInput.value;
                
                // 找到同一行的备注输入框
                const remarksInput = document.querySelector(`.remarks-input[data-student-id="${studentId}"]`);
                const remarks = remarksInput.value;
                
                // 显示反馈元素
                const feedbackElement = document.getElementById(`feedback-${studentId}`);
                feedbackElement.textContent = "更新中...";
                feedbackElement.className = "field-feedback";
                
                // 发送AJAX请求
                const formData = new FormData();
                formData.append('ajax_update', 'true');
                formData.append('student_id', studentId);
                formData.append('offering_id', offeringId);
                formData.append('grade', grade);
                formData.append('remarks', remarks);
                
                fetch('course_students.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    feedbackElement.textContent = data.message;
                    feedbackElement.className = `field-feedback ${data.status}`;
                })
                .catch(error => {
                    feedbackElement.textContent = '更新失败，请重试';
                    feedbackElement.className = 'field-feedback error';
                });
            }

            // 添加表单提交验证
            document.getElementById('gradeForm').addEventListener('submit', function(e) {
                const gradeInputs = document.querySelectorAll('.grade-input');
                let isValid = true;
                
                gradeInputs.forEach(input => {
                    if (!validateGrade(input)) {
                        isValid = false;
                    }
                });
                
                if (!isValid) {
                    e.preventDefault();
                    alert('请检查成绩输入，确保所有成绩都是0-100之间的整数');
                }
            });
        });
    </script>
</body>
</html> 