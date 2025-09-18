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

// 设置默认查询条件
$user_type = isset($_GET['type']) ? $_GET['type'] : 'all';
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// 处理用户状态更改
if (isset($_POST['action']) && $_POST['action'] == 'toggle_status') {
    $target_user_id = $_POST['user_id'] ?? 0;
    $new_status = $_POST['new_status'] ?? 0;
    
    if ($target_user_id && $target_user_id != $user_id) { // 不能修改自己的状态
        $update_stmt = $conn->prepare("UPDATE Users SET Status = ? WHERE UserID = ?");
        $update_stmt->bind_param("ii", $new_status, $target_user_id);
        
        if ($update_stmt->execute()) {
            $message = "用户状态已更新！";
            $message_type = "success";
            
            // 记录日志
            $operation = $new_status == 1 ? "启用用户" : "禁用用户";
            $details = "管理员(ID: $user_id)将用户(ID: $target_user_id)的状态更改为" . ($new_status == 1 ? "启用" : "禁用");
            $log_stmt = $conn->prepare("
                INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                VALUES (?, 'USER_MANAGEMENT', ?, ?, ?)
            ");
            $ip = $_SERVER['REMOTE_ADDR'];
            $log_stmt->bind_param("isss", $user_id, $operation, $ip, $details);
            $log_stmt->execute();
        } else {
            $message = "状态更新失败：" . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "无效的用户ID或尝试修改自己的状态！";
        $message_type = "error";
    }
}

// 处理删除用户
if (isset($_POST['action']) && $_POST['action'] == 'delete_user') {
    $target_user_id = $_POST['user_id'] ?? 0;
    
    if ($target_user_id && $target_user_id != $user_id) { // 不能删除自己
        // 先检查该用户是否有相关联数据
        $check_stmt = $conn->prepare("
            SELECT 
                (SELECT COUNT(*) FROM CourseSelections cs 
                 JOIN Students s ON cs.StudentID = s.StudentID 
                 WHERE s.UserID = ?) as selection_count,
                (SELECT COUNT(*) FROM CourseOfferings co 
                 JOIN Teachers t ON co.TeacherID = t.TeacherID 
                 WHERE t.UserID = ?) as offering_count,
                (SELECT COUNT(*) FROM Announcements 
                 WHERE PublisherID = ?) as announcement_count
        ");
        $check_stmt->bind_param("iii", $target_user_id, $target_user_id, $target_user_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result()->fetch_assoc();
        
        $has_related_data = ($check_result['selection_count'] > 0 || 
                           $check_result['offering_count'] > 0 || 
                           $check_result['announcement_count'] > 0);
        
        if ($has_related_data) {
            $message = "该用户有相关联数据，无法删除。请考虑禁用该账户而不是删除。";
            $message_type = "error";
        } else {
            // 开始事务
            $conn->begin_transaction();
            try {
                // 获取用户类型
                $user_type_stmt = $conn->prepare("SELECT UserType FROM Users WHERE UserID = ?");
                $user_type_stmt->bind_param("i", $target_user_id);
                $user_type_stmt->execute();
                $user_type_result = $user_type_stmt->get_result();
                $user_type_row = $user_type_result->fetch_assoc();
                $target_user_type = $user_type_row['UserType'];
                
                // 根据用户类型删除关联表中的数据
                if ($target_user_type == 'student') {
                    $delete_student_stmt = $conn->prepare("DELETE FROM Students WHERE UserID = ?");
                    $delete_student_stmt->bind_param("i", $target_user_id);
                    $delete_student_stmt->execute();
                } elseif ($target_user_type == 'teacher') {
                    $delete_teacher_stmt = $conn->prepare("DELETE FROM Teachers WHERE UserID = ?");
                    $delete_teacher_stmt->bind_param("i", $target_user_id);
                    $delete_teacher_stmt->execute();
                } elseif ($target_user_type == 'admin') {
                    $delete_admin_stmt = $conn->prepare("DELETE FROM Administrators WHERE UserID = ?");
                    $delete_admin_stmt->bind_param("i", $target_user_id);
                    $delete_admin_stmt->execute();
                }
                
                // 删除Users表中的记录
                $delete_user_stmt = $conn->prepare("DELETE FROM Users WHERE UserID = ?");
                $delete_user_stmt->bind_param("i", $target_user_id);
                $delete_user_stmt->execute();
                
                // 提交事务
                $conn->commit();
                
                $message = "用户已成功删除！";
                $message_type = "success";
                
                // 记录日志
                $details = "管理员(ID: $user_id)删除了用户(ID: $target_user_id, 类型: $target_user_type)";
                $log_stmt = $conn->prepare("
                    INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                    VALUES (?, 'USER_MANAGEMENT', '删除用户', ?, ?)
                ");
                $ip = $_SERVER['REMOTE_ADDR'];
                $log_stmt->bind_param("iss", $user_id, $ip, $details);
                $log_stmt->execute();
                
            } catch (Exception $e) {
                // 回滚事务
                $conn->rollback();
                $message = "删除用户失败：" . $e->getMessage();
                $message_type = "error";
            }
        }
    } else {
        $message = "无效的用户ID或尝试删除自己！";
        $message_type = "error";
    }
}

// 构建查询
$where_clauses = [];
$params = [];
$param_types = "";

if ($user_type != 'all') {
    $where_clauses[] = "u.UserType = ?";
    $params[] = $user_type;
    $param_types .= "s";
}

if (!empty($search_term)) {
    $search_term_like = "%$search_term%";
    $where_clauses[] = "(u.Username LIKE ? OR u.Email LIKE ?)";
    $params[] = $search_term_like;
    $params[] = $search_term_like;
    $param_types .= "ss";
}

$where_sql = empty($where_clauses) ? "" : "WHERE " . implode(" AND ", $where_clauses);

// 获取总记录数
$count_sql = "SELECT COUNT(*) as total FROM Users u $where_sql";
$count_stmt = $conn->prepare($count_sql);

if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}

$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $per_page);

// 查询用户列表
$sql = "
    SELECT u.*, 
           CASE 
               WHEN u.UserType = 'student' THEN s.Name
               WHEN u.UserType = 'teacher' THEN t.Name
               WHEN u.UserType = 'admin' THEN a.Name
               ELSE NULL
           END as Name,
           CASE 
               WHEN u.UserType = 'student' THEN s.StudentNumber
               WHEN u.UserType = 'teacher' THEN t.TeacherNumber
               WHEN u.UserType = 'admin' THEN a.AdminNumber
               ELSE NULL
           END as Number
    FROM Users u
    LEFT JOIN Students s ON u.UserID = s.UserID
    LEFT JOIN Teachers t ON u.UserID = t.UserID
    LEFT JOIN Administrators a ON u.UserID = a.UserID
    $where_sql
    ORDER BY u.CreateTime DESC
    LIMIT ?, ?
";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $params[] = $offset;
    $params[] = $per_page;
    $param_types .= "ii";
    $stmt->bind_param($param_types, ...$params);
} else {
    $stmt->bind_param("ii", $offset, $per_page);
}

$stmt->execute();
$result = $stmt->get_result();
$users = [];
while ($row = $result->fetch_assoc()) {
    $users[] = $row;
}

// 关闭数据库连接
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>用户管理 - 选课系统</title>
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
        
        .filters {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 20px;
            padding: 15px;
            background-color: #f8f9fa;
            border-radius: 4px;
        }
        
        .filter-group {
            flex: 1;
            min-width: 200px;
        }
        
        .filter-group label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        
        .filter-group select,
        .filter-group input {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        .filter-actions {
            display: flex;
            align-items: flex-end;
            gap: 10px;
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
        
        /* 表格样式优化 */
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            font-size: 14px;
        }
        
        th, td {
            padding: 8px 10px;
            border: 1px solid #ddd;
            text-align: left;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: bold;
            white-space: nowrap;
        }
        
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        
        /* 紧凑表格 */
        .table-compact th,
        .table-compact td {
            padding: 6px 8px;
            font-size: 13px;
        }
        
        .status-badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 11px;
            font-weight: bold;
            color: white;
        }
        
        .status-active {
            background-color: #27ae60;
        }
        
        .status-inactive {
            background-color: #e74c3c;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            list-style: none;
            padding: 0;
            margin-top: 20px;
        }
        
        .pagination a {
            color: #3498db;
            padding: 6px 12px;
            text-decoration: none;
            transition: background-color .3s;
            border: 1px solid #ddd;
            margin: 0 4px;
            font-size: 13px;
        }
        
        .pagination a.active {
            background-color: #3498db;
            color: white;
            border: 1px solid #3498db;
        }
        
        .pagination a:hover:not(.active) {
            background-color: #f1f1f1;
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
        
        /* 视图切换 */
        .view-toggle {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
        }
        
        .view-toggle button {
            background: #f8f9fa;
            border: 1px solid #ddd;
            padding: 5px 10px;
            border-radius: 4px;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .view-toggle button.active {
            background: #e9ecef;
            font-weight: bold;
        }
        
        /* 卡片视图 */
        .cards-view {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .user-card {
            border: 1px solid #ddd;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        
        .user-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
        }
        
        .card-header {
            padding: 12px 15px;
            background: #f8f9fa;
            border-bottom: 1px solid #ddd;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .card-title {
            font-weight: bold;
            font-size: 16px;
            margin: 0;
        }
        
        .card-content {
            padding: 15px;
        }
        
        .user-info {
            margin-bottom: 15px;
        }
        
        .info-row {
            display: flex;
            margin-bottom: 8px;
        }
        
        .info-label {
            width: 80px;
            font-weight: bold;
            color: #666;
        }
        
        .info-value {
            flex: 1;
        }
        
        .card-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding-top: 10px;
            border-top: 1px solid #eee;
        }
        
        /* 显示/隐藏视图 */
        .hide {
            display: none;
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
            <h1>用户管理</h1>
            <a href="admin_dashboard.php" class="btn nav-btn">
                <span class="short-text">返回</span>
                <span class="long-text">返回主页</span>
            </a>
        </div>
        
        <div class="navigation">
            <a href="admin_dashboard.php">管理员主页</a> &gt; 用户管理
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="notification <?php echo $message_type == 'success' ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <div class="filters">
            <form method="get" action="">
                <div style="display: flex; flex-wrap: wrap; gap: 15px;">
                    <div class="filter-group">
                        <label for="type">用户类型</label>
                        <select id="type" name="type">
                            <option value="all" <?php echo $user_type == 'all' ? 'selected' : ''; ?>>所有用户</option>
                            <option value="student" <?php echo $user_type == 'student' ? 'selected' : ''; ?>>学生</option>
                            <option value="teacher" <?php echo $user_type == 'teacher' ? 'selected' : ''; ?>>教师</option>
                            <option value="admin" <?php echo $user_type == 'admin' ? 'selected' : ''; ?>>管理员</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="search">搜索</label>
                        <input type="text" id="search" name="search" placeholder="用户名或邮箱" value="<?php echo htmlspecialchars($search_term); ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn">筛选</button>
                        <a href="manage_users.php" class="btn" style="background: #6c757d;">重置</a>
                        <a href="register.php" class="btn btn-success">添加用户</a>
                    </div>
                </div>
            </form>
        </div>
        
        <?php if (empty($users)): ?>
            <p>没有找到符合条件的用户。</p>
        <?php else: ?>
            <div class="view-toggle">
                <button type="button" id="table-view-btn" class="active">
                    <svg width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M0 2a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V2zm15 0a1 1 0 0 0-1-1H2a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V2z"/>
                        <path d="M0 3h16v2H0V3zm0 4h16v2H0V7zm0 4h16v2H0v-2z"/>
                    </svg>
                    表格视图
                </button>
                <button type="button" id="card-view-btn">
                    <svg width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V4zm2-1a1 1 0 0 0-1 1v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4a1 1 0 0 0-1-1H2z"/>
                        <path d="M4 10a1 1 0 0 1 1-1h6a1 1 0 0 1 1 1v1a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-1z"/>
                    </svg>
                    卡片视图
                </button>
            </div>
            
            <!-- 表格视图 -->
            <div id="table-view">
                <table class="table-compact">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>用户类型</th>
                            <th>姓名/编号</th>
                            <th>账号信息</th>
                            <th>创建/登录</th>
                            <th>状态</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td><?php echo $u['UserID']; ?></td>
                                <td>
                                    <?php
                                        switch ($u['UserType']) {
                                            case 'student':
                                                echo '学生';
                                                break;
                                            case 'teacher':
                                                echo '教师';
                                                break;
                                            case 'admin':
                                                echo '管理员';
                                                break;
                                            default:
                                                echo $u['UserType'];
                                        }
                                    ?>
                                </td>
                                <td>
                                    <div><strong><?php echo $u['Name'] ?: '-'; ?></strong></div>
                                    <div style="color: #666; font-size: 12px;"><?php echo $u['Number'] ?: '-'; ?></div>
                                </td>
                                <td>
                                    <div><?php echo $u['Username']; ?></div>
                                    <div style="color: #666; font-size: 12px;"><?php echo $u['Email']; ?></div>
                                    <?php if($u['Phone']): ?>
                                    <div style="color: #666; font-size: 12px;"><?php echo $u['Phone']; ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="font-size: 12px;">创建: <?php echo date('Y-m-d', strtotime($u['CreateTime'])); ?></div>
                                    <div style="font-size: 12px;">登录: <?php echo $u['LastLoginTime'] ? date('Y-m-d', strtotime($u['LastLoginTime'])) : '从未'; ?></div>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $u['Status'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                                        <?php echo $u['Status'] == 1 ? '正常' : '禁用'; ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <?php if ($u['UserID'] != $user_id): ?>
                                            <form method="post" style="display: inline-block; margin-right: 5px;">
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="user_id" value="<?php echo $u['UserID']; ?>">
                                                <input type="hidden" name="new_status" value="<?php echo $u['Status'] == 1 ? '0' : '1'; ?>">
                                                <button type="submit" class="btn btn-sm <?php echo $u['Status'] == 1 ? 'btn-warning' : 'btn-success'; ?>" 
                                                    onclick="return confirm('确定要<?php echo $u['Status'] == 1 ? '禁用' : '启用'; ?>该用户吗？')">
                                                    <?php echo $u['Status'] == 1 ? '禁用' : '启用'; ?>
                                                </button>
                                            </form>
                                            
                                            <form method="post" style="display: inline-block;">
                                                <input type="hidden" name="action" value="delete_user">
                                                <input type="hidden" name="user_id" value="<?php echo $u['UserID']; ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" 
                                                    onclick="return confirm('确定要删除该用户吗？此操作不可撤销！')">
                                                    删除
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span style="color: #6c757d; font-style: italic;">当前账号</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- 卡片视图 -->
            <div id="card-view" class="cards-view hide">
                <?php foreach ($users as $u): ?>
                    <div class="user-card">
                        <div class="card-header">
                            <h3 class="card-title"><?php echo $u['Name'] ?: $u['Username']; ?></h3>
                            <span class="status-badge <?php echo $u['Status'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                                <?php echo $u['Status'] == 1 ? '正常' : '禁用'; ?>
                            </span>
                        </div>
                        <div class="card-content">
                            <div class="user-info">
                                <div class="info-row">
                                    <div class="info-label">ID</div>
                                    <div class="info-value"><?php echo $u['UserID']; ?></div>
                                </div>
                                <div class="info-row">
                                    <div class="info-label">用户类型</div>
                                    <div class="info-value">
                                        <?php
                                            switch ($u['UserType']) {
                                                case 'student':
                                                    echo '学生';
                                                    break;
                                                case 'teacher':
                                                    echo '教师';
                                                    break;
                                                case 'admin':
                                                    echo '管理员';
                                                    break;
                                                default:
                                                    echo $u['UserType'];
                                            }
                                        ?>
                                    </div>
                                </div>
                                <div class="info-row">
                                    <div class="info-label">编号</div>
                                    <div class="info-value"><?php echo $u['Number'] ?: '-'; ?></div>
                                </div>
                                <div class="info-row">
                                    <div class="info-label">用户名</div>
                                    <div class="info-value"><?php echo $u['Username']; ?></div>
                                </div>
                                <div class="info-row">
                                    <div class="info-label">邮箱</div>
                                    <div class="info-value"><?php echo $u['Email']; ?></div>
                                </div>
                                <?php if($u['Phone']): ?>
                                <div class="info-row">
                                    <div class="info-label">手机</div>
                                    <div class="info-value"><?php echo $u['Phone']; ?></div>
                                </div>
                                <?php endif; ?>
                                <div class="info-row">
                                    <div class="info-label">创建时间</div>
                                    <div class="info-value"><?php echo date('Y-m-d', strtotime($u['CreateTime'])); ?></div>
                                </div>
                                <div class="info-row">
                                    <div class="info-label">最后登录</div>
                                    <div class="info-value"><?php echo $u['LastLoginTime'] ? date('Y-m-d H:i', strtotime($u['LastLoginTime'])) : '从未登录'; ?></div>
                                </div>
                            </div>
                            
                            <div class="card-actions">
                                <?php if ($u['UserID'] != $user_id): ?>
                                    <form method="post">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="user_id" value="<?php echo $u['UserID']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $u['Status'] == 1 ? '0' : '1'; ?>">
                                        <button type="submit" class="btn btn-sm <?php echo $u['Status'] == 1 ? 'btn-warning' : 'btn-success'; ?>" 
                                            onclick="return confirm('确定要<?php echo $u['Status'] == 1 ? '禁用' : '启用'; ?>该用户吗？')">
                                            <?php echo $u['Status'] == 1 ? '禁用' : '启用'; ?>
                                        </button>
                                    </form>
                                    
                                    <form method="post">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?php echo $u['UserID']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" 
                                            onclick="return confirm('确定要删除该用户吗？此操作不可撤销！')">
                                            删除
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="color: #6c757d; font-style: italic;">当前账号</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- 分页 -->
            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php
                        // 计算页码范围
                        $range = 2; // 当前页前后显示的页数
                        $start_page = max(1, $page - $range);
                        $end_page = min($total_pages, $page + $range);
                        
                        // 构建分页URL的基础
                        $url_params = [];
                        if (!empty($user_type) && $user_type != 'all') $url_params[] = "type=$user_type";
                        if (!empty($search_term)) $url_params[] = "search=" . urlencode($search_term);
                        $url_base = "manage_users.php?" . implode("&", $url_params);
                        $page_url = $url_base . (empty($url_params) ? "" : "&") . "page=";
                    ?>
                    
                    <!-- 首页和上一页 -->
                    <?php if ($page > 1): ?>
                        <a href="<?php echo $page_url . '1'; ?>">首页</a>
                        <a href="<?php echo $page_url . ($page - 1); ?>">上一页</a>
                    <?php endif; ?>
                    
                    <!-- 页码 -->
                    <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                        <a href="<?php echo $page_url . $i; ?>" <?php echo $i == $page ? 'class="active"' : ''; ?>>
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                    
                    <!-- 下一页和末页 -->
                    <?php if ($page < $total_pages): ?>
                        <a href="<?php echo $page_url . ($page + 1); ?>">下一页</a>
                        <a href="<?php echo $page_url . $total_pages; ?>">末页</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
            <script>
                // 视图切换功能
                document.addEventListener('DOMContentLoaded', function() {
                    const tableViewBtn = document.getElementById('table-view-btn');
                    const cardViewBtn = document.getElementById('card-view-btn');
                    const tableView = document.getElementById('table-view');
                    const cardView = document.getElementById('card-view');
                    
                    tableViewBtn.addEventListener('click', function() {
                        tableView.classList.remove('hide');
                        cardView.classList.add('hide');
                        tableViewBtn.classList.add('active');
                        cardViewBtn.classList.remove('active');
                        
                        // 保存用户偏好
                        localStorage.setItem('userManagementView', 'table');
                    });
                    
                    cardViewBtn.addEventListener('click', function() {
                        tableView.classList.add('hide');
                        cardView.classList.remove('hide');
                        tableViewBtn.classList.remove('active');
                        cardViewBtn.classList.add('active');
                        
                        // 保存用户偏好
                        localStorage.setItem('userManagementView', 'card');
                    });
                    
                    // 加载用户偏好
                    const savedView = localStorage.getItem('userManagementView');
                    if (savedView === 'card') {
                        cardViewBtn.click();
                    }
                });
            </script>
        <?php endif; ?>
    </div>
</body>
</html> 