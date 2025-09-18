<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

// 处理发布公告
if (isset($_POST['action']) && $_POST['action'] == 'create_announcement') {
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $is_important = isset($_POST['is_important']) ? 1 : 0;
    
    // 检查是否是AJAX请求
    $is_ajax = isset($_POST['is_ajax']) && $_POST['is_ajax'] == 'true';
    
    if (empty($title) || empty($content)) {
        $message = "标题和内容不能为空！";
        $message_type = "error";
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => $message]);
            exit;
        }
    } else {
        $create_stmt = $conn->prepare("
            INSERT INTO Announcements (Title, Content, PublisherID, IsImportant)
            VALUES (?, ?, ?, ?)
        ");
        $create_stmt->bind_param("ssis", $title, $content, $user_id, $is_important);
        
        if ($create_stmt->execute()) {
            $message = "公告发布成功！";
            $message_type = "success";
            
            // 如果是AJAX请求，返回JSON响应
            if ($is_ajax) {
                // 获取刚刚插入的公告ID
                $new_announcement_id = $conn->insert_id;
                
                // 查询新公告信息
                $new_announcement_stmt = $conn->prepare("
                    SELECT a.*, u.Username
                    FROM Announcements a
                    JOIN Users u ON a.PublisherID = u.UserID
                    WHERE a.AnnouncementID = ?
                ");
                $new_announcement_stmt->bind_param("i", $new_announcement_id);
                $new_announcement_stmt->execute();
                $new_announcement_result = $new_announcement_stmt->get_result();
                $new_announcement = $new_announcement_result->fetch_assoc();
                
                header('Content-Type: application/json');
                echo json_encode([
                    'status' => 'success', 
                    'message' => $message,
                    'announcement' => $new_announcement
                ]);
                exit;
            }
        } else {
            $message = "公告发布失败：" . $conn->error;
            $message_type = "error";
            
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $message]);
                exit;
            }
        }
    }
}

// 处理公告编辑
if (isset($_POST['action']) && $_POST['action'] == 'edit_announcement') {
    $announcement_id = $_POST['announcement_id'] ?? 0;
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $is_important = isset($_POST['is_important']) ? 1 : 0;
    $is_active = isset($_POST['is_active']) ? 1 : 0;
    
    // AJAX 处理
    $is_ajax = isset($_POST['is_ajax']) && $_POST['is_ajax'] == 'true';
    
    if (empty($title) || empty($content) || empty($announcement_id)) {
        $message = "编辑失败：请填写所有必填字段！";
        $message_type = "error";
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => $message]);
            exit;
        }
    } else {
        // 验证公告是否属于当前教师
        $verify_stmt = $conn->prepare("
            SELECT AnnouncementID FROM Announcements 
            WHERE AnnouncementID = ? AND PublisherID = ?
        ");
        $verify_stmt->bind_param("ii", $announcement_id, $user_id);
        $verify_stmt->execute();
        $verify_result = $verify_stmt->get_result();
        
        if ($verify_result->num_rows > 0) {
            $update_stmt = $conn->prepare("
                UPDATE Announcements 
                SET Title = ?, Content = ?, IsImportant = ?, IsActive = ?
                WHERE AnnouncementID = ?
            ");
            $update_stmt->bind_param("ssiii", $title, $content, $is_important, $is_active, $announcement_id);
            
            if ($update_stmt->execute()) {
                $message = "公告更新成功！";
                $message_type = "success";
                
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'success', 'message' => $message]);
                    exit;
                }
            } else {
                $message = "公告更新失败：" . $conn->error;
                $message_type = "error";
                
                if ($is_ajax) {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => $message]);
                    exit;
                }
            }
        } else {
            $message = "您没有权限编辑此公告！";
            $message_type = "error";
            
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $message]);
                exit;
            }
        }
    }
}

// 处理公告删除
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $announcement_id = $_GET['id'];
    
    // 检查是否AJAX请求
    $is_ajax = isset($_GET['is_ajax']) && $_GET['is_ajax'] == 'true';
    
    // 验证公告是否属于当前教师
    $verify_stmt = $conn->prepare("
        SELECT AnnouncementID FROM Announcements 
        WHERE AnnouncementID = ? AND PublisherID = ?
    ");
    $verify_stmt->bind_param("ii", $announcement_id, $user_id);
    $verify_stmt->execute();
    $verify_result = $verify_stmt->get_result();
    
    if ($verify_result->num_rows > 0) {
        $delete_stmt = $conn->prepare("DELETE FROM Announcements WHERE AnnouncementID = ?");
        $delete_stmt->bind_param("i", $announcement_id);
        
        if ($delete_stmt->execute()) {
            $message = "公告删除成功！";
            $message_type = "success";
            
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'success', 'message' => $message]);
                exit;
            }
        } else {
            $message = "公告删除失败：" . $conn->error;
            $message_type = "error";
            
            if ($is_ajax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => $message]);
                exit;
            }
        }
    } else {
        $message = "您没有权限删除此公告！";
        $message_type = "error";
        
        if ($is_ajax) {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'error', 'message' => $message]);
            exit;
        }
    }
}

// 获取公告详情（用于编辑）
$edit_announcement = null;
if (isset($_GET['action']) && $_GET['action'] == 'edit' && isset($_GET['id'])) {
    $announcement_id = $_GET['id'];
    
    $edit_stmt = $conn->prepare("
        SELECT * FROM Announcements 
        WHERE AnnouncementID = ? AND PublisherID = ?
    ");
    $edit_stmt->bind_param("ii", $announcement_id, $user_id);
    $edit_stmt->execute();
    $edit_result = $edit_stmt->get_result();
    
    if ($edit_result->num_rows > 0) {
        $edit_announcement = $edit_result->fetch_assoc();
    } else {
        $message = "您没有权限编辑此公告！";
        $message_type = "error";
    }
}

// 获取当前教师发布的公告
$announcements_stmt = $conn->prepare("
    SELECT a.*, u.Username
    FROM Announcements a
    JOIN Users u ON a.PublisherID = u.UserID
    WHERE a.PublisherID = ?
    ORDER BY a.PublishTime DESC
");
$announcements_stmt->bind_param("i", $user_id);
$announcements_stmt->execute();
$announcements_result = $announcements_stmt->get_result();
$announcements = [];
while ($row = $announcements_result->fetch_assoc()) {
    $announcements[] = $row;
}

// 关闭数据库连接
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>公告管理 - 选课系统</title>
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
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
        }
        
        textarea.form-control {
            min-height: 200px;
            resize: vertical;
        }
        
        .checkbox-group {
            margin-top: 10px;
        }
        
        .checkbox-group label {
            font-weight: normal;
            display: inline-flex;
            align-items: center;
            cursor: pointer;
            margin-right: 20px;
        }
        
        .checkbox-group input[type="checkbox"] {
            margin-right: 5px;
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
        
        table {
            width: 100%;
            border-collapse: collapse;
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
        
        .action-links a {
            margin-right: 10px;
            color: #3498db;
            text-decoration: none;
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
            background-color: #7f8c8d;
        }
        
        .status-important {
            background-color: #e74c3c;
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
            <h1>公告管理</h1>
            <a href="teacher_dashboard.php" class="btn nav-btn">
                <span class="short-text">返回</span>
                <span class="long-text">返回主页</span>
            </a>
        </div>
        
        <div class="navigation">
            <a href="teacher_dashboard.php">教师主页</a> &gt; 公告管理
        </div>
        
        <?php if (!empty($message)): ?>
            <div class="notification <?php echo $message_type == 'success' ? 'success' : 'error'; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>
        
        <div class="section">
            <h2><?php echo $edit_announcement ? '编辑公告' : '发布新公告'; ?></h2>
            
            <form method="post" action="">
                <?php if ($edit_announcement): ?>
                    <input type="hidden" name="action" value="edit_announcement">
                    <input type="hidden" name="announcement_id" value="<?php echo $edit_announcement['AnnouncementID']; ?>">
                <?php else: ?>
                    <input type="hidden" name="action" value="create_announcement">
                <?php endif; ?>
                
                <div class="form-group">
                    <label for="title">公告标题 <span style="color: red;">*</span></label>
                    <input type="text" id="title" name="title" class="form-control" required value="<?php echo $edit_announcement['Title'] ?? ''; ?>">
                </div>
                
                <div class="form-group">
                    <label for="content">公告内容 <span style="color: red;">*</span></label>
                    <textarea id="content" name="content" class="form-control" required><?php echo $edit_announcement['Content'] ?? ''; ?></textarea>
                </div>
                
                <div class="checkbox-group">
                    <label>
                        <input type="checkbox" name="is_important" <?php echo ($edit_announcement['IsImportant'] ?? 0) ? 'checked' : ''; ?>>
                        设为重要公告
                    </label>
                    
                    <?php if ($edit_announcement): ?>
                        <label>
                            <input type="checkbox" name="is_active" <?php echo ($edit_announcement['IsActive'] ?? 1) ? 'checked' : ''; ?>>
                            公告可见
                        </label>
                    <?php endif; ?>
                </div>
                
                <div style="margin-top: 20px; display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-success">
                        <?php echo $edit_announcement ? '更新公告' : '发布公告'; ?>
                    </button>
                    
                    <?php if ($edit_announcement): ?>
                        <a href="announcements_manage.php" class="btn">取消编辑</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
        
        <div class="section">
            <h2>我的公告列表</h2>
            
            <?php if (empty($announcements)): ?>
                <p>您尚未发布任何公告。</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th width="25%">标题</th>
                            <th width="35%">内容预览</th>
                            <th>发布时间</th>
                            <th>状态</th>
                            <th>查看次数</th>
                            <th>操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($announcements as $announcement): ?>
                            <tr>
                                <td><?php echo $announcement['Title']; ?></td>
                                <td><?php echo mb_substr($announcement['Content'], 0, 50) . (mb_strlen($announcement['Content']) > 50 ? '...' : ''); ?></td>
                                <td><?php echo date('Y-m-d H:i', strtotime($announcement['PublishTime'])); ?></td>
                                <td>
                                    <?php if ($announcement['IsImportant']): ?>
                                        <span class="status-badge status-important">重要</span>
                                    <?php endif; ?>
                                    
                                    <?php if ($announcement['IsActive']): ?>
                                        <span class="status-badge status-active">可见</span>
                                    <?php else: ?>
                                        <span class="status-badge status-inactive">隐藏</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $announcement['ViewCount']; ?></td>
                                <td class="action-links">
                                    <a href="announcements_manage.php?action=edit&id=<?php echo $announcement['AnnouncementID']; ?>">编辑</a>
                                    <a href="announcements_manage.php?action=delete&id=<?php echo $announcement['AnnouncementID']; ?>" class="delete-link">删除</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    
    <script>
    // Add AJAX functionality for announcements
    document.addEventListener('DOMContentLoaded', function() {
        // 处理删除链接的函数
        function setupDeleteLinks() {
            const deleteLinks = document.querySelectorAll('.delete-link');
            deleteLinks.forEach(link => {
                // 移除旧的事件监听器，避免重复绑定
                link.removeEventListener('click', handleDeleteClick);
                // 添加新的事件监听器
                link.addEventListener('click', handleDeleteClick);
            });
        }
        
        // 删除链接的点击处理函数
        function handleDeleteClick(e) {
            e.preventDefault();
            
            if (confirm('确定要删除此公告吗？此操作无法撤销。')) {
                const url = new URL(this.href);
                url.searchParams.set('is_ajax', 'true');
                
                fetch(url)
                .then(response => response.json())
                .then(data => {
                    if (data.status === 'success') {
                        // Remove the announcement row
                        const row = this.closest('tr');
                        if (row) {
                            row.remove();
                        }
                        
                        // Show notification
                        const notification = document.createElement('div');
                        notification.className = 'notification success';
                        notification.innerText = data.message;
                        
                        const container = document.querySelector('.main-container');
                        const existingNotification = container.querySelector('.notification');
                        
                        if (existingNotification) {
                            container.replaceChild(notification, existingNotification);
                        } else {
                            const navigation = container.querySelector('.navigation');
                            container.insertBefore(notification, navigation.nextSibling);
                        }
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                });
            }
        }
        
        // 初始设置删除链接
        setupDeleteLinks();
        
        // Handle announcement form submission
        const announcementForm = document.querySelector('form[action=""]');
        if (announcementForm) {
            announcementForm.addEventListener('submit', function(e) {
                e.preventDefault();
                
                const formData = new FormData(this);
                formData.append('is_ajax', 'true');
                
                fetch('announcements_manage.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    // Create notification
                    const notification = document.createElement('div');
                    notification.className = `notification ${data.status === 'success' ? 'success' : 'error'}`;
                    notification.innerText = data.message;
                    
                    // Find a place to show notification
                    const container = document.querySelector('.main-container');
                    const existingNotification = container.querySelector('.notification');
                    
                    if (existingNotification) {
                        container.replaceChild(notification, existingNotification);
                    } else {
                        const navigation = container.querySelector('.navigation');
                        container.insertBefore(notification, navigation.nextSibling);
                    }
                    
                    // 如果发布成功，立即添加新公告到列表中
                    if (data.status === 'success' && data.announcement) {
                        // 清空表单
                        this.reset();
                        
                        // 获取公告列表表格
                        let announcementTable = document.querySelector('.section:nth-of-type(2) table tbody');
                        
                        // 如果表格为空（显示"您尚未发布任何公告"），则移除该消息并创建表格
                        const emptyMessage = document.querySelector('.section:nth-of-type(2) p');
                        if (emptyMessage && emptyMessage.textContent.includes('尚未发布任何公告')) {
                            emptyMessage.remove();
                            
                            // 创建新表格
                            const table = document.createElement('table');
                            table.innerHTML = `
                                <thead>
                                    <tr>
                                        <th width="25%">标题</th>
                                        <th width="35%">内容预览</th>
                                        <th>发布时间</th>
                                        <th>状态</th>
                                        <th>查看次数</th>
                                        <th>操作</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            `;
                            
                            document.querySelector('.section:nth-of-type(2)').appendChild(table);
                            announcementTable = table.querySelector('tbody');
                        }
                        
                        if (announcementTable) {
                            // 创建新行
                            const newRow = document.createElement('tr');
                            
                            // 格式化日期
                            const publishDate = new Date(data.announcement.PublishTime);
                            const formattedDate = `${publishDate.getFullYear()}-${String(publishDate.getMonth() + 1).padStart(2, '0')}-${String(publishDate.getDate()).padStart(2, '0')} ${String(publishDate.getHours()).padStart(2, '0')}:${String(publishDate.getMinutes()).padStart(2, '0')}`;
                            
                            // 获取内容预览
                            const contentPreview = data.announcement.Content.length > 50 
                                ? data.announcement.Content.substring(0, 50) + '...' 
                                : data.announcement.Content;
                            
                            // 填充行内容
                            newRow.innerHTML = `
                                <td>${data.announcement.Title}</td>
                                <td>${contentPreview}</td>
                                <td>${formattedDate}</td>
                                <td>
                                    ${data.announcement.IsImportant == 1 ? '<span class="status-badge status-important">重要</span>' : ''}
                                    ${data.announcement.IsActive == 1 ? '<span class="status-badge status-active">可见</span>' : '<span class="status-badge status-inactive">隐藏</span>'}
                                </td>
                                <td>${data.announcement.ViewCount || 0}</td>
                                <td class="action-links">
                                    <a href="announcements_manage.php?action=edit&id=${data.announcement.AnnouncementID}">编辑</a>
                                    <a href="announcements_manage.php?action=delete&id=${data.announcement.AnnouncementID}" class="delete-link">删除</a>
                                </td>
                            `;
                            
                            // 添加到表格顶部
                            announcementTable.insertBefore(newRow, announcementTable.firstChild);
                            
                            // 高亮显示新行
                            newRow.style.animation = 'highlight-new-row 3s';
                            
                            // 重新设置所有删除链接的事件监听器
                            setupDeleteLinks();
                        }
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    // 显示错误消息
                    const notification = document.createElement('div');
                    notification.className = 'notification error';
                    notification.innerText = '发生错误，请重试';
                    
                    const container = document.querySelector('.main-container');
                    const existingNotification = container.querySelector('.notification');
                    
                    if (existingNotification) {
                        container.replaceChild(notification, existingNotification);
                    } else {
                        const navigation = container.querySelector('.navigation');
                        container.insertBefore(notification, navigation.nextSibling);
                    }
                });
            });
        }
    });
    
    // 添加高亮动画样式
    const style = document.createElement('style');
    style.textContent = `
        @keyframes highlight-new-row {
            0% { background-color: rgba(0, 255, 0, 0.2); }
            100% { background-color: transparent; }
        }
    `;
    document.head.appendChild(style);
    </script>
</body>
</html> 