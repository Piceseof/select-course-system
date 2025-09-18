<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为管理员
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'admin') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// 处理添加院系
if (isset($_POST['action']) && $_POST['action'] == 'add_department') {
    $dept_name = trim($_POST['department_name'] ?? '');
    $dept_code = trim($_POST['department_code'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $founding_date = $_POST['founding_date'] ?? null;
    $dean = trim($_POST['dean'] ?? '');
    
    if (empty($dept_name) || empty($dept_code)) {
        $message = "院系名称和代码不能为空！";
        $message_type = "error";
    } else {
        // 检查代码是否已存在
        $check_stmt = $conn->prepare("SELECT DepartmentID FROM Departments WHERE DepartmentCode = ?");
        $check_stmt->bind_param("s", $dept_code);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $message = "院系代码 '$dept_code' 已存在！";
            $message_type = "error";
        } else {
            // 生成新的院系ID
            $id_stmt = $conn->query("SELECT MAX(DepartmentID) as maxID FROM Departments");
            $id_result = $id_stmt->fetch_assoc();
            $new_id = ($id_result['maxID'] ?? 0) + 1;
            
            // 插入新院系
            $insert_stmt = $conn->prepare("
                INSERT INTO Departments (DepartmentID, DepartmentName, DepartmentCode, Description, FoundingDate, Dean)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $insert_stmt->bind_param("isssss", $new_id, $dept_name, $dept_code, $description, $founding_date, $dean);
            
            if ($insert_stmt->execute()) {
                $message = "院系添加成功！";
                $message_type = "success";
                
                // 记录日志
                $details = "管理员(ID: $user_id)添加了新院系: $dept_name (代码: $dept_code)";
                $log_stmt = $conn->prepare("
                    INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                    VALUES (?, 'DEPARTMENT_MANAGEMENT', '添加院系', ?, ?)
                ");
                $ip = $_SERVER['REMOTE_ADDR'];
                $log_stmt->bind_param("iss", $user_id, $ip, $details);
                $log_stmt->execute();
            } else {
                $message = "院系添加失败：" . $conn->error;
                $message_type = "error";
            }
        }
    }
}

// 处理编辑院系
if (isset($_POST['action']) && $_POST['action'] == 'edit_department') {
    $dept_id = $_POST['department_id'] ?? 0;
    $dept_name = trim($_POST['department_name'] ?? '');
    $dept_code = trim($_POST['department_code'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $founding_date = $_POST['founding_date'] ?? null;
    $dean = trim($_POST['dean'] ?? '');
    
    if (empty($dept_name) || empty($dept_code) || empty($dept_id)) {
        $message = "院系ID、名称和代码不能为空！";
        $message_type = "error";
    } else {
        // 检查代码是否已存在（排除当前院系）
        $check_stmt = $conn->prepare("SELECT DepartmentID FROM Departments WHERE DepartmentCode = ? AND DepartmentID != ?");
        $check_stmt->bind_param("si", $dept_code, $dept_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $message = "院系代码 '$dept_code' 已被其他院系使用！";
            $message_type = "error";
        } else {
            // 更新院系信息
            $update_stmt = $conn->prepare("
                UPDATE Departments 
                SET DepartmentName = ?, DepartmentCode = ?, Description = ?, FoundingDate = ?, Dean = ?
                WHERE DepartmentID = ?
            ");
            $update_stmt->bind_param("sssssi", $dept_name, $dept_code, $description, $founding_date, $dean, $dept_id);
            
            if ($update_stmt->execute()) {
                $message = "院系更新成功！";
                $message_type = "success";
                
                // 记录日志
                $details = "管理员(ID: $user_id)更新了院系(ID: $dept_id): $dept_name (代码: $dept_code)";
                $log_stmt = $conn->prepare("
                    INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                    VALUES (?, 'DEPARTMENT_MANAGEMENT', '更新院系', ?, ?)
                ");
                $ip = $_SERVER['REMOTE_ADDR'];
                $log_stmt->bind_param("iss", $user_id, $ip, $details);
                $log_stmt->execute();
            } else {
                $message = "院系更新失败：" . $conn->error;
                $message_type = "error";
            }
        }
    }
}

// 处理删除院系
if (isset($_POST['action']) && $_POST['action'] == 'delete_department') {
    $dept_id = $_POST['department_id'] ?? 0;
    
    if (empty($dept_id)) {
        $message = "院系ID不能为空！";
        $message_type = "error";
    } else {
        // 检查是否有关联数据
        $check_stmt = $conn->prepare("
            SELECT 
                (SELECT COUNT(*) FROM Students WHERE DepartmentID = ?) as student_count,
                (SELECT COUNT(*) FROM Teachers WHERE DepartmentID = ?) as teacher_count,
                (SELECT COUNT(*) FROM Courses WHERE DepartmentID = ?) as course_count
        ");
        $check_stmt->bind_param("iii", $dept_id, $dept_id, $dept_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result()->fetch_assoc();
        
        $has_related_data = ($check_result['student_count'] > 0 || 
                          $check_result['teacher_count'] > 0 || 
                          $check_result['course_count'] > 0);
        
        if ($has_related_data) {
            $message = "该院系有关联的学生、教师或课程数据，无法删除！";
            $message_type = "error";
        } else {
            // 获取院系名称用于日志记录
            $name_stmt = $conn->prepare("SELECT DepartmentName, DepartmentCode FROM Departments WHERE DepartmentID = ?");
            $name_stmt->bind_param("i", $dept_id);
            $name_stmt->execute();
            $dept_info = $name_stmt->get_result()->fetch_assoc();
            
            // 删除院系
            $delete_stmt = $conn->prepare("DELETE FROM Departments WHERE DepartmentID = ?");
            $delete_stmt->bind_param("i", $dept_id);
            
            if ($delete_stmt->execute()) {
                $message = "院系删除成功！";
                $message_type = "success";
                
                // 记录日志
                $details = "管理员(ID: $user_id)删除了院系: " . $dept_info['DepartmentName'] . " (代码: " . $dept_info['DepartmentCode'] . ")";
                $log_stmt = $conn->prepare("
                    INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                    VALUES (?, 'DEPARTMENT_MANAGEMENT', '删除院系', ?, ?)
                ");
                $ip = $_SERVER['REMOTE_ADDR'];
                $log_stmt->bind_param("iss", $user_id, $ip, $details);
                $log_stmt->execute();
            } else {
                $message = "院系删除失败：" . $conn->error;
                $message_type = "error";
            }
        }
    }
}

// 获取要编辑的院系信息
$edit_department = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $dept_id = $_GET['id'];
    $edit_stmt = $conn->prepare("SELECT * FROM Departments WHERE DepartmentID = ?");
    $edit_stmt->bind_param("i", $dept_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    
    if ($edit_result->num_rows > 0) {
        $edit_department = $edit_result->fetch_assoc();
    }
}

// 获取院系列表
$departments_stmt = $conn->query("
    SELECT d.*, 
           (SELECT COUNT(*) FROM Students WHERE DepartmentID = d.DepartmentID) as StudentCount,
           (SELECT COUNT(*) FROM Teachers WHERE DepartmentID = d.DepartmentID) as TeacherCount,
           (SELECT COUNT(*) FROM Courses WHERE DepartmentID = d.DepartmentID) as CourseCount
    FROM Departments d
    ORDER BY d.DepartmentCode
");

$departments = [];
while ($row = $departments_stmt->fetch_assoc()) {
    $departments[] = $row;
}

// 关闭数据库连接
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>院系管理 - 选课系统</title>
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
        
        .form-container {
            background-color: #f8f9fa;
            border-radius: 4px;
            padding: 20px;
            margin-bottom: 30px;
        }
        
        .form-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 15px;
            color: #2c3e50;
        }
        
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .form-group {
            flex: 1;
            min-width: 200px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        .form-group input, 
        .form-group textarea {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .btn {
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 4px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-block;
            text-decoration: none;
        }
        
        .btn:hover {
            background: linear-gradient(135deg, #2980b9, #3498db);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
        }
        
        .btn-sm {
            padding: 5px 10px;
            font-size: 12px;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #27ae60, #2ecc71);
        }
        
        .btn-success:hover {
            background: linear-gradient(135deg, #2ecc71, #27ae60);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
        }
        
        .btn-danger:hover {
            background: linear-gradient(135deg, #c0392b, #e74c3c);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #f39c12, #e67e22);
        }
        
        .btn-warning:hover {
            background: linear-gradient(135deg, #e67e22, #f39c12);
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
        
        /* 导航按钮样式 - 更紧凑的样式 */
        .nav-actions {
            display: flex;
            gap: 8px;
        }
        
        .nav-btn {
            padding: 6px 12px;
            font-size: 13px;
            display: flex;
            align-items: center;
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
            <h1>院系管理</h1>
            <a href="admin_dashboard.php" class="btn nav-btn">
                <span class="short-text">返回</span>
                <span class="long-text">返回主页</span>
            </a>
        </div>
        
        <div class="navigation">
            <a href="admin_dashboard.php">管理员主页</a> &gt; 院系管理
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="notification <?php echo $message_type == 'success' ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <div class="form-container">
            <div class="form-title">
                <?php echo $edit_department ? '编辑院系' : '添加新院系'; ?>
            </div>
            
            <form method="post" action="">
                <input type="hidden" name="action" value="<?php echo $edit_department ? 'edit_department' : 'add_department'; ?>">
                <?php if ($edit_department): ?>
                    <input type="hidden" name="department_id" value="<?php echo $edit_department['DepartmentID']; ?>">
                <?php endif; ?>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="department_code">院系代码 <span style="color: red;">*</span></label>
                        <input type="text" id="department_code" name="department_code" required 
                               value="<?php echo htmlspecialchars($edit_department['DepartmentCode'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="department_name">院系名称 <span style="color: red;">*</span></label>
                        <input type="text" id="department_name" name="department_name" required 
                               value="<?php echo htmlspecialchars($edit_department['DepartmentName'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="founding_date">成立日期</label>
                        <input type="date" id="founding_date" name="founding_date" 
                               value="<?php echo $edit_department['FoundingDate'] ?? ''; ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="dean">院长</label>
                        <input type="text" id="dean" name="dean" 
                               value="<?php echo htmlspecialchars($edit_department['Dean'] ?? ''); ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group" style="flex-basis: 100%;">
                        <label for="description">院系描述</label>
                        <textarea id="description" name="description"><?php echo htmlspecialchars($edit_department['Description'] ?? ''); ?></textarea>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <button type="submit" class="btn btn-success">
                            <?php echo $edit_department ? '更新院系' : '添加院系'; ?>
                        </button>
                        
                        <?php if ($edit_department): ?>
                            <a href="manage_departments.php" class="btn">取消编辑</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>
        
        <h2>院系列表</h2>
        
        <?php if (empty($departments)): ?>
            <p>暂无院系数据。</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>代码</th>
                        <th>名称</th>
                        <th>院长</th>
                        <th>成立日期</th>
                        <th>学生数</th>
                        <th>教师数</th>
                        <th>课程数</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($departments as $dept): ?>
                        <tr>
                            <td><?php echo $dept['DepartmentID']; ?></td>
                            <td><?php echo $dept['DepartmentCode']; ?></td>
                            <td>
                                <?php echo $dept['DepartmentName']; ?>
                                <?php if (!empty($dept['Description'])): ?>
                                    <span title="<?php echo htmlspecialchars($dept['Description']); ?>">📝</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $dept['Dean'] ?: '-'; ?></td>
                            <td><?php echo $dept['FoundingDate'] ?: '-'; ?></td>
                            <td><?php echo $dept['StudentCount']; ?></td>
                            <td><?php echo $dept['TeacherCount']; ?></td>
                            <td><?php echo $dept['CourseCount']; ?></td>
                            <td>
                                <div class="btn-group">
                                    <a href="manage_departments.php?action=edit&id=<?php echo $dept['DepartmentID']; ?>" class="btn btn-sm">编辑</a>
                                    
                                    <?php if ($dept['StudentCount'] == 0 && $dept['TeacherCount'] == 0 && $dept['CourseCount'] == 0): ?>
                                        <form method="post" style="display: inline-block; margin-left: 5px;">
                                            <input type="hidden" name="action" value="delete_department">
                                            <input type="hidden" name="department_id" value="<?php echo $dept['DepartmentID']; ?>">
                                            <button type="submit" class="btn btn-sm btn-danger" 
                                                    onclick="return confirm('确定要删除此院系吗？此操作不可恢复！')">
                                                删除
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</body>
</html> 