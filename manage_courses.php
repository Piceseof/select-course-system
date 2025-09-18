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
$department_id = isset($_GET['department']) ? intval($_GET['department']) : 0;
$course_status = isset($_GET['status']) ? intval($_GET['status']) : -1; // -1表示全部
$search_term = isset($_GET['search']) ? trim($_GET['search']) : '';
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$per_page = 10;
$offset = ($page - 1) * $per_page;

// 处理课程状态更改
if (isset($_POST['action']) && $_POST['action'] == 'toggle_status') {
    $course_id = $_POST['course_id'] ?? 0;
    $new_status = $_POST['new_status'] ?? 0;
    
    if ($course_id) {
        $update_stmt = $conn->prepare("UPDATE Courses SET Status = ? WHERE CourseID = ?");
        $update_stmt->bind_param("ii", $new_status, $course_id);
        
        if ($update_stmt->execute()) {
            $message = "课程状态已更新！";
            $message_type = "success";
            
            // 记录日志
            $operation = $new_status == 1 ? "启用课程" : "禁用课程";
            $details = "管理员(ID: $user_id)将课程(ID: $course_id)的状态更改为" . ($new_status == 1 ? "启用" : "禁用");
            $log_stmt = $conn->prepare("
                INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                VALUES (?, 'COURSE_MANAGEMENT', ?, ?, ?)
            ");
            $ip = $_SERVER['REMOTE_ADDR'];
            $log_stmt->bind_param("isss", $user_id, $operation, $ip, $details);
            $log_stmt->execute();
        } else {
            $message = "状态更新失败：" . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "无效的课程ID！";
        $message_type = "error";
    }
}

// 处理课程开设状态更改
if (isset($_POST['action']) && $_POST['action'] == 'update_offering_status') {
    $offering_id = $_POST['offering_id'] ?? 0;
    $new_status = $_POST['new_status'] ?? '';
    
    if ($offering_id && in_array($new_status, ['open', 'closed', 'cancelled'])) {
        $update_stmt = $conn->prepare("UPDATE CourseOfferings SET Status = ? WHERE OfferingID = ?");
        $update_stmt->bind_param("si", $new_status, $offering_id);
        
        if ($update_stmt->execute()) {
            $message = "开课状态已更新！";
            $message_type = "success";
            
            // 记录日志
            $operation = "更新开课状态";
            $details = "管理员(ID: $user_id)将开课(ID: $offering_id)的状态更改为" . $new_status;
            $log_stmt = $conn->prepare("
                INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details)
                VALUES (?, 'COURSE_MANAGEMENT', ?, ?, ?)
            ");
            $ip = $_SERVER['REMOTE_ADDR'];
            $log_stmt->bind_param("isss", $user_id, $operation, $ip, $details);
            $log_stmt->execute();
        } else {
            $message = "状态更新失败：" . $conn->error;
            $message_type = "error";
        }
    } else {
        $message = "无效的开课ID或状态值！";
        $message_type = "error";
    }
}

// 构建查询条件
$where_clauses = [];
$params = [];
$param_types = "";

if ($department_id > 0) {
    $where_clauses[] = "c.DepartmentID = ?";
    $params[] = $department_id;
    $param_types .= "i";
}

if ($course_status != -1) {
    $where_clauses[] = "c.Status = ?";
    $params[] = $course_status;
    $param_types .= "i";
}

if (!empty($search_term)) {
    $search_term_like = "%$search_term%";
    $where_clauses[] = "(c.CourseCode LIKE ? OR c.CourseName LIKE ?)";
    $params[] = $search_term_like;
    $params[] = $search_term_like;
    $param_types .= "ss";
}

$where_sql = empty($where_clauses) ? "" : "WHERE " . implode(" AND ", $where_clauses);

// 获取总记录数
$count_sql = "SELECT COUNT(*) as total FROM Courses c $where_sql";
$count_stmt = $conn->prepare($count_sql);

if (!empty($params)) {
    $count_stmt->bind_param($param_types, ...$params);
}

$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $per_page);

// 获取课程列表
$sql = "
    SELECT c.*, d.DepartmentName, 
           (SELECT COUNT(*) FROM CourseOfferings co WHERE co.CourseID = c.CourseID) as OfferingCount
    FROM Courses c
    LEFT JOIN Departments d ON c.DepartmentID = d.DepartmentID
    $where_sql
    ORDER BY c.CreateTime DESC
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
$courses = [];
while ($row = $result->fetch_assoc()) {
    $courses[] = $row;
}

// 获取院系列表（用于筛选）
$departments_stmt = $conn->query("SELECT DepartmentID, DepartmentName FROM Departments ORDER BY DepartmentName");
$departments = [];
while ($row = $departments_stmt->fetch_assoc()) {
    $departments[] = $row;
}

// 获取指定课程的开课信息（用于展开/折叠显示）
$course_offerings = [];
if (isset($_GET['view_offerings']) && is_numeric($_GET['view_offerings'])) {
    $course_id = intval($_GET['view_offerings']);
    
    $offerings_stmt = $conn->prepare("
        SELECT co.*, c.CourseCode, c.CourseName, t.Name as TeacherName, t.Title as TeacherTitle
        FROM CourseOfferings co
        JOIN Courses c ON co.CourseID = c.CourseID
        JOIN Teachers t ON co.TeacherID = t.TeacherID
        WHERE co.CourseID = ?
        ORDER BY co.CreateTime DESC
    ");
    $offerings_stmt->bind_param("i", $course_id);
    $offerings_stmt->execute();
    $offerings_result = $offerings_stmt->get_result();
    
    while ($row = $offerings_result->fetch_assoc()) {
        $course_offerings[] = $row;
    }
}

// 关闭数据库连接
$conn->close();

// 获取状态文字表示
function getStatusText($status) {
    switch ($status) {
        case 'open':
            return '开放';
        case 'closed':
            return '已关闭';
        case 'cancelled':
            return '已取消';
        case 'pending':
            return '待审核';
        default:
            return $status;
    }
}

// 获取状态样式类
function getStatusClass($status) {
    switch ($status) {
        case 'open':
            return 'status-active';
        case 'closed':
            return 'status-inactive';
        case 'cancelled':
            return 'status-danger';
        case 'pending':
            return 'status-warning';
        default:
            return '';
    }
}
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>课程管理 - 选课系统</title>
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
        
        .status-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: bold;
            color: white;
        }
        
        .status-active {
            background-color: #27ae60;
        }
        
        .status-inactive {
            background-color: #e74c3c;
        }
        
        .status-warning {
            background-color: #f39c12;
        }
        
        .status-danger {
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
            padding: 8px 16px;
            text-decoration: none;
            transition: background-color .3s;
            border: 1px solid #ddd;
            margin: 0 4px;
        }
        
        .pagination a.active {
            background-color: #3498db;
            color: white;
            border: 1px solid #3498db;
        }
        
        .pagination a:hover:not(.active) {
            background-color: #f1f1f1;
        }
        
        .offerings-container {
            margin-top: 10px;
            margin-bottom: 20px;
            background-color: #f9f9f9;
            padding: 15px;
            border-radius: 4px;
        }
        
        .offerings-table {
            margin-top: 10px;
        }
        
        .offerings-title {
            font-size: 16px;
            font-weight: bold;
            margin-bottom: 10px;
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
            <h1>课程管理</h1>
            <a href="admin_dashboard.php" class="btn nav-btn">
                <span class="short-text">返回</span>
                <span class="long-text">返回主页</span>
            </a>
        </div>
        
        <div class="navigation">
            <a href="admin_dashboard.php">管理员主页</a> &gt; 课程管理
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
                        <label for="department">院系</label>
                        <select id="department" name="department">
                            <option value="0">所有院系</option>
                            <?php foreach ($departments as $dept): ?>
                                <option value="<?php echo $dept['DepartmentID']; ?>" <?php echo $department_id == $dept['DepartmentID'] ? 'selected' : ''; ?>>
                                    <?php echo $dept['DepartmentName']; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="status">状态</label>
                        <select id="status" name="status">
                            <option value="-1" <?php echo $course_status == -1 ? 'selected' : ''; ?>>所有状态</option>
                            <option value="1" <?php echo $course_status === 1 ? 'selected' : ''; ?>>开放</option>
                            <option value="0" <?php echo $course_status === 0 ? 'selected' : ''; ?>>关闭</option>
                        </select>
                    </div>
                    
                    <div class="filter-group">
                        <label for="search">搜索</label>
                        <input type="text" id="search" name="search" placeholder="课程代码或名称" value="<?php echo htmlspecialchars($search_term); ?>">
                    </div>
                    
                    <div class="filter-actions">
                        <button type="submit" class="btn">筛选</button>
                        <a href="manage_courses.php" class="btn" style="background: #6c757d;">重置</a>
                    </div>
                </div>
            </form>
        </div>
        
        <?php if (isset($_GET['view_offerings']) && !empty($course_offerings)): ?>
            <div class="offerings-container">
                <div class="offerings-title">
                    课程 "<?php echo $course_offerings[0]['CourseCode'] . ' - ' . $course_offerings[0]['CourseName']; ?>" 的开课情况
                </div>
                <table class="offerings-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>教师</th>
                            <th>上课时间</th>
                            <th>上课地点</th>
                            <th>容量</th>
                            <th>已选人数</th>
                            <th>状态</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($course_offerings as $offering): ?>
                            <tr>
                                <td><?php echo $offering['OfferingID']; ?></td>
                                <td><?php echo $offering['TeacherName'] . ' (' . $offering['TeacherTitle'] . ')'; ?></td>
                                <td><?php echo $offering['ClassTime']; ?></td>
                                <td><?php echo $offering['ClassLocation']; ?></td>
                                <td><?php echo $offering['MaxStudents']; ?></td>
                                <td><?php echo $offering['CurrentStudents']; ?></td>
                                <td>
                                    <span class="status-badge <?php echo getStatusClass($offering['Status']); ?>">
                                        <?php echo getStatusText($offering['Status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="btn-group">
                                        <form method="post" style="display: inline-block; margin-right: 5px;">
                                            <input type="hidden" name="action" value="update_offering_status">
                                            <input type="hidden" name="offering_id" value="<?php echo $offering['OfferingID']; ?>">
                                            <input type="hidden" name="new_status" value="<?php echo $offering['Status'] == 'open' ? 'closed' : 'open'; ?>">
                                            <button type="submit" class="btn btn-sm <?php echo $offering['Status'] == 'open' ? 'btn-warning' : 'btn-success'; ?>" 
                                                onclick="return confirm('确定要<?php echo $offering['Status'] == 'open' ? '关闭' : '开放'; ?>此开课吗？')">
                                                <?php echo $offering['Status'] == 'open' ? '关闭' : '开放'; ?>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <div style="margin-top: 15px;">
                    <a href="manage_courses.php?<?php echo http_build_query(array_filter([
                        'department' => $department_id ?: null,
                        'status' => $course_status != -1 ? $course_status : null,
                        'search' => !empty($search_term) ? $search_term : null,
                        'page' => $page != 1 ? $page : null
                    ])); ?>" class="btn btn-sm">返回课程列表</a>
                </div>
            </div>
        <?php endif; ?>
        
        <?php if (empty($courses)): ?>
            <p>没有找到符合条件的课程。</p>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>课程代码</th>
                        <th>课程名称</th>
                        <th>学分</th>
                        <th>课时</th>
                        <th>院系</th>
                        <th>类型</th>
                        <th>开课数</th>
                        <th>状态</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($courses as $course): ?>
                        <tr>
                            <td><?php echo $course['CourseID']; ?></td>
                            <td><?php echo $course['CourseCode']; ?></td>
                            <td><?php echo $course['CourseName']; ?></td>
                            <td><?php echo $course['Credits']; ?></td>
                            <td><?php echo $course['Hours']; ?></td>
                            <td><?php echo $course['DepartmentName'] ?: '-'; ?></td>
                            <td><?php echo $course['Type'] ?: '-'; ?></td>
                            <td>
                                <?php if ($course['OfferingCount'] > 0): ?>
                                    <a href="manage_courses.php?view_offerings=<?php echo $course['CourseID']; ?>" class="btn btn-sm">
                                        查看 (<?php echo $course['OfferingCount']; ?>)
                                    </a>
                                <?php else: ?>
                                    0
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge <?php echo $course['Status'] == 1 ? 'status-active' : 'status-inactive'; ?>">
                                    <?php echo $course['Status'] == 1 ? '开放' : '关闭'; ?>
                                </span>
                            </td>
                            <td>
                                <div class="btn-group">
                                    <form method="post" style="display: inline-block; margin-right: 5px;">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="course_id" value="<?php echo $course['CourseID']; ?>">
                                        <input type="hidden" name="new_status" value="<?php echo $course['Status'] == 1 ? '0' : '1'; ?>">
                                        <button type="submit" class="btn btn-sm <?php echo $course['Status'] == 1 ? 'btn-warning' : 'btn-success'; ?>" 
                                            onclick="return confirm('确定要<?php echo $course['Status'] == 1 ? '关闭' : '开放'; ?>该课程吗？')">
                                            <?php echo $course['Status'] == 1 ? '关闭' : '开放'; ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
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
                        if ($department_id > 0) $url_params[] = "department=$department_id";
                        if ($course_status != -1) $url_params[] = "status=$course_status";
                        if (!empty($search_term)) $url_params[] = "search=" . urlencode($search_term);
                        $url_base = "manage_courses.php?" . implode("&", $url_params);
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
    </div>
</body>
</html> 