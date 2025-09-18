<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为管理员
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'admin') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

// 设置默认查询条件
$log_type = isset($_GET['type']) ? trim($_GET['type']) : '';
$user_search = isset($_GET['user']) ? trim($_GET['user']) : '';
$date_from = isset($_GET['date_from']) ? trim($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? trim($_GET['date_to']) : '';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$per_page = 20; // 每页显示20条记录
$offset = ($page - 1) * $per_page;

// 构建查询条件
$where_clauses = [];
$params = [];
$param_types = "";

if (!empty($log_type)) {
    $where_clauses[] = "sl.LogType = ?";
    $params[] = $log_type;
    $param_types .= "s";
}

if (!empty($user_search)) {
    $where_clauses[] = "(u.Username LIKE ? OR u.Email LIKE ?)";
    $user_search_pattern = "%$user_search%";
    $params[] = $user_search_pattern;
    $params[] = $user_search_pattern;
    $param_types .= "ss";
}

if (!empty($date_from)) {
    $where_clauses[] = "DATE(sl.OperationTime) >= ?";
    $params[] = $date_from;
    $param_types .= "s";
}

if (!empty($date_to)) {
    $where_clauses[] = "DATE(sl.OperationTime) <= ?";
    $params[] = $date_to;
    $param_types .= "s";
}

$where_sql = empty($where_clauses) ? "" : "WHERE " . implode(" AND ", $where_clauses);

// 获取符合条件的总记录数
$count_sql = "
    SELECT COUNT(*) as total 
    FROM SystemLogs sl
    LEFT JOIN Users u ON sl.UserID = u.UserID
    $where_sql
";
$count_stmt = $conn->prepare($count_sql);

if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}

$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $per_page);

// 获取日志记录
$logs_sql = "
    SELECT sl.*, u.Username, u.UserType
    FROM SystemLogs sl
    LEFT JOIN Users u ON sl.UserID = u.UserID
    $where_sql
    ORDER BY sl.OperationTime DESC
    LIMIT ?, ?
";

$logs_stmt = $conn->prepare($logs_sql);

if (!empty($params)) {
    $params[] = $offset;
    $params[] = $per_page;
    $param_types .= "ii";
    $logs_stmt->bind_param($param_types, ...$params);
} else {
    $logs_stmt->bind_param("ii", $offset, $per_page);
}

$logs_stmt->execute();
$logs_result = $logs_stmt->get_result();
$logs = [];
while ($row = $logs_result->fetch_assoc()) {
    $logs[] = $row;
}

// 获取所有日志类型用于筛选
$log_types_stmt = $conn->query("SELECT DISTINCT LogType FROM SystemLogs ORDER BY LogType");
$log_types = [];
while ($row = $log_types_stmt->fetch_assoc()) {
    $log_types[] = $row['LogType'];
}

// 清除老旧日志（超过30天的日志）
if (isset($_POST['action']) && $_POST['action'] == 'clear_old_logs') {
    $days = isset($_POST['days']) ? intval($_POST['days']) : 30;
    
    if ($days > 0) {
        $clear_stmt = $conn->prepare("DELETE FROM SystemLogs WHERE OperationTime < DATE_SUB(NOW(), INTERVAL ? DAY)");
        $clear_stmt->bind_param("i", $days);
        
        if ($clear_stmt->execute()) {
            $affected_rows = $clear_stmt->affected_rows;
            $message = "成功清除 $affected_rows 条超过 {$days} 天的日志记录！";
            $message_type = "success";
            
            // 记录清除日志的操作
            $details = "管理员(ID: $user_id)清除了 $affected_rows 条超过 {$days} 天的日志记录";
            $log_stmt = $conn->prepare("
                INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                VALUES (?, 'SYSTEM_MAINTENANCE', '清除旧日志', ?, ?)
            ");
            $ip = $_SERVER['REMOTE_ADDR'];
            $log_stmt->bind_param("iss", $user_id, $ip, $details);
            $log_stmt->execute();
            
            // 刷新页面以显示最新日志列表
            header("Location: system_logs.php?message=" . urlencode($message) . "&message_type=" . $message_type);
            exit;
        } else {
            $message = "清除日志失败：" . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "请输入有效的天数！";
        $message_type = "error";
    }
}

// 处理通过URL参数传递的消息
if (isset($_GET['message'])) {
    $message = $_GET['message'];
    $message_type = $_GET['message_type'] ?? 'success';
}

// 关闭数据库连接
$conn->close();

// 获取用户类型的文字表示
function getUserTypeText($type) {
    switch ($type) {
        case 'student':
            return '学生';
        case 'teacher':
            return '教师';
        case 'admin':
            return '管理员';
        default:
            return $type ?? '未知';
    }
}

// 获取日志类型的简短表示
function getShortLogType($type) {
    switch ($type) {
        case 'SYSTEM_MAINTENANCE':
            return '系统维护';
        // 可以根据需要添加更多简化映射
        default:
            return $type;
    }
}
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>系统日志 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .main-container {
            max-width: 1200px;
            margin: 20px auto;
            padding: 20px;
            background: white;
            border-radius: 8px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
            overflow-x: hidden; /* 防止内容溢出 */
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
            min-width: 150px;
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
        
        /* 表格容器，添加水平滚动条 */
        .table-container {
            width: 100%;
            overflow-x: auto;
            margin-bottom: 20px;
            /* 确保滚动条正常工作 */
            -webkit-overflow-scrolling: touch;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            min-width: 800px; /* 确保表格不会太窄 */
            table-layout: fixed; /* 固定表格布局 */
        }
        
        th, td {
            padding: 10px 12px;
            border: 1px solid #ddd;
            text-align: left;
            font-size: 14px;
        }
        
        th {
            background-color: #f8f9fa;
            font-weight: bold;
            white-space: nowrap; /* 防止表头换行 */
        }
        
        /* 设置各列的宽度 */
        th:nth-child(1), td:nth-child(1) { width: 5%; } /* ID列 */
        th:nth-child(2), td:nth-child(2) { width: 15%; } /* 用户列 */
        th:nth-child(3), td:nth-child(3) { width: 15%; } /* 类型列 - 从10%增加到15% */
        th:nth-child(4), td:nth-child(4) { width: 12%; } /* 操作列 - 从15%减少到12% */
        th:nth-child(5), td:nth-child(5) { width: 13%; } /* 时间列 - 从15%减少到13% */
        th:nth-child(6), td:nth-child(6) { width: 10%; } /* IP地址列 */
        th:nth-child(7), td:nth-child(7) { width: 30%; } /* 详情列 */
        
        tr:nth-child(even) {
            background-color: #f2f2f2;
        }
        
        .pagination {
            display: flex;
            justify-content: center;
            flex-wrap: wrap; /* 让分页按钮在必要时换行 */
            list-style: none;
            padding: 0;
            margin-top: 20px;
            gap: 5px;
        }
        
        .pagination a {
            color: #3498db;
            padding: 8px 16px;
            text-decoration: none;
            transition: background-color .3s;
            border: 1px solid #ddd;
            border-radius: 4px;
            margin: 0 2px;
        }
        
        .pagination a.active {
            background-color: #3498db;
            color: white;
            border: 1px solid #3498db;
        }
        
        .pagination a:hover:not(.active) {
            background-color: #f1f1f1;
        }
        
        .maintenance-section {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        
        .maintenance-section h2 {
            font-size: 20px;
            margin-bottom: 15px;
            color: #2c3e50;
        }
        
        .maintenance-form {
            display: flex;
            flex-wrap: wrap; /* 允许在小屏幕上换行 */
            align-items: center;
            gap: 10px;
            margin-top: 15px;
        }
        
        .maintenance-form input[type="number"] {
            width: 100px;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        
        /* 用户类型标签样式 */
        .user-type {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 12px;
            color: white;
        }
        
        .user-type-student {
            background-color: #3498db;
        }
        
        .user-type-teacher {
            background-color: #9b59b6;
        }
        
        .user-type-admin {
            background-color: #e74c3c;
        }
        
        /* 日志类型标签样式 */
        .log-type {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 3px;
            font-size: 12px;
            color: white;
            background-color: #7f8c8d;
            word-break: break-word; /* 允许在单词内换行 */
            max-width: 100%; /* 确保不超出单元格 */
            box-sizing: border-box; /* 包含padding在内的宽度计算 */
        }
        
        /* 截断长文本 */
        .truncate {
            max-width: 250px; /* 减小最大宽度 */
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            display: inline-block;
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
        @media (min-width: 768px) {
            .nav-btn .long-text {
                display: inline;
            }
            
            .nav-btn .short-text {
                display: none;
            }
            
            .truncate {
                max-width: 300px; /* 在大屏幕上增加最大宽度 */
            }
        }
        
        /* 小屏幕适配 */
        @media (max-width: 768px) {
            .filter-group {
                min-width: 100%;
            }
            
            .filter-actions {
                width: 100%;
                justify-content: space-between;
            }
            
            .maintenance-form {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .maintenance-form button {
                margin-top: 10px;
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
            <h1>系统日志</h1>
            <a href="admin_dashboard.php" class="btn nav-btn">
                <span class="short-text">返回</span>
                <span class="long-text">返回主页</span>
            </a>
        </div>
        
        <div class="navigation">
            <a href="admin_dashboard.php">管理员主页</a> &gt; 系统日志
        </div>
        
        <?php if (isset($message)): ?>
            <div class="notification <?php echo $message_type == 'success' ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <div class="filters">
            <form method="get" action="">
                <div style="display: flex; flex-wrap: wrap; gap: 15px;">
                    <div class="filter-group">
                        <label for="type">日志类型</label>
                        <select id="type" name="type">
                            <option value="">所有类型</option>
                            <?php foreach ($log_types as $type): ?>
                                <option value="<?php echo $type; ?>" <?php echo $log_type == $type ? 'selected' : ''; ?>>
                                    <?php echo getShortLogType($type); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="user">用户</label>
                        <input type="text" id="user" name="user" placeholder="用户名或邮箱" value="<?php echo htmlspecialchars($user_search); ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="date_from">开始日期</label>
                        <input type="date" id="date_from" name="date_from" value="<?php echo $date_from; ?>">
                    </div>
                    
                    <div class="filter-group">
                        <label for="date_to">结束日期</label>
                        <input type="date" id="date_to" name="date_to" value="<?php echo $date_to; ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn">筛选</button>
                        <a href="system_logs.php" class="btn" style="background: #6c757d;">重置</a>
                    </div>
                </div>
            </form>
        </div>
        
        <div>
            <strong>共 <?php echo $total_records; ?> 条记录</strong>
        </div>
        
        <?php if (empty($logs)): ?>
            <p>没有找到符合条件的日志记录。</p>
        <?php else: ?>
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>用户</th>
                            <th>类型</th>
                            <th>操作</th>
                            <th>时间</th>
                            <th>IP地址</th>
                            <th>详情</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($logs as $log): ?>
                            <tr>
                                <td><?php echo $log['LogID']; ?></td>
                                <td>
                                    <?php if ($log['UserID']): ?>
                                        <?php echo $log['Username'] ?? '未知用户'; ?>
                                        <?php if ($log['UserType']): ?>
                                            <span class="user-type user-type-<?php echo $log['UserType']; ?>">
                                                <?php echo getUserTypeText($log['UserType']); ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        系统
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="log-type" title="<?php echo $log['LogType']; ?>">
                                        <?php echo getShortLogType($log['LogType']); ?>
                                    </span>
                                </td>
                                <td><?php echo $log['Operation']; ?></td>
                                <td><?php echo date('Y-m-d H:i:s', strtotime($log['OperationTime'])); ?></td>
                                <td><?php echo $log['IPAddress'] ?: '-'; ?></td>
                                <td>
                                    <?php if (!empty($log['Details'])): ?>
                                        <span class="truncate" title="<?php echo htmlspecialchars($log['Details']); ?>">
                                            <?php echo htmlspecialchars($log['Details']); ?>
                                        </span>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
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
                        if (!empty($log_type)) $url_params[] = "type=" . urlencode($log_type);
                        if (!empty($user_search)) $url_params[] = "user=" . urlencode($user_search);
                        if (!empty($date_from)) $url_params[] = "date_from=" . urlencode($date_from);
                        if (!empty($date_to)) $url_params[] = "date_to=" . urlencode($date_to);
                        
                        $url_base = "system_logs.php?" . implode("&", $url_params);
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
        <?php endif; ?>
        
        <!-- 日志维护 -->
        <div class="maintenance-section">
            <h2>日志维护</h2>
            <p>清除旧的日志记录以优化数据库性能。</p>
            
            <form method="post" class="maintenance-form" onsubmit="return confirm('确定要清除旧日志吗？此操作不可恢复！');">
                <input type="hidden" name="action" value="clear_old_logs">
                <label for="days">清除超过</label>
                <input type="number" id="days" name="days" value="30" min="1" max="365">
                <label for="days">天的日志</label>
                <button type="submit" class="btn btn-danger">执行清除</button>
            </form>
        </div>
    </div>
</body>
</html> 