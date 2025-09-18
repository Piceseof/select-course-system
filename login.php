<?php
session_start();
require_once 'db_config.php';

// 检查是否已登录
if (isset($_SESSION['user_id'])) {
    // 根据用户类型重定向到不同界面
    switch ($_SESSION['user_type']) {
        case 'student':
            header('Location: student_dashboard.php');
            break;
        case 'teacher':
            header('Location: teacher_dashboard.php');
            break;
        case 'admin':
            header('Location: admin_dashboard.php');
            break;
    }
    exit;
}

$error_message = "";
$success_message = "";

// 处理登录请求
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    $password = $_POST['password'];
    
    // 查询用户信息
    $stmt = $conn->prepare("SELECT UserID, Username, Password, UserType, Status FROM Users WHERE Username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        
        // 检查密码是否正确
        if ($password == $user['Password']) { // 实际应用中应使用password_verify()函数比对哈希密码
            
            // 检查账号是否被禁用
            if ($user['Status'] == 0) {
                $error_message = "您的账号已被禁用，请联系管理员。";
            } else {
                // 登录成功
                $_SESSION['user_id'] = $user['UserID'];
                $_SESSION['username'] = $user['Username'];
                $_SESSION['user_type'] = $user['UserType'];
                
                // 更新最后登录时间
                $update_stmt = $conn->prepare("UPDATE Users SET LastLoginTime = NOW() WHERE UserID = ?");
                $update_stmt->bind_param("i", $user['UserID']);
                $update_stmt->execute();
                
                // 记录登录日志
                $log_stmt = $conn->prepare("INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details) VALUES (?, '登录', '用户登录', ?, ?)");
                $ip = $_SERVER['REMOTE_ADDR'];
                $details = "用户登录 - 类型: {$user['UserType']}, 用户名: {$user['Username']}";
                $log_stmt->bind_param("iss", $user['UserID'], $ip, $details);
                $log_stmt->execute();
                
                // 重定向到对应界面
                switch ($user['UserType']) {
                    case 'student':
                        header('Location: student_dashboard.php');
                        break;
                    case 'teacher':
                        header('Location: teacher_dashboard.php');
                        break;
                    case 'admin':
                        header('Location: admin_dashboard.php');
                        break;
                }
                exit;
            }
        } else {
            $error_message = "密码错误，请重试。";
        }
    } else {
        $error_message = "用户名不存在，请检查或注册新账号。";
    }
    
    $stmt->close();
}

// 关闭数据库连接
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>登录 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="grid-lines"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    <div class="particle"></div>
    
    <div class="container">
        <h1>选课系统登录</h1>
        
        <?php if ($error_message): ?>
            <div class="error-message"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <?php if ($success_message): ?>
            <div class="success-message"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>">
            <div class="form-group">
                <label for="username">用户名</label>
                <input type="text" id="username" name="username" class="input-field" required>
            </div>
            
            <div class="form-group">
                <label for="password">密码</label>
                <input type="password" id="password" name="password" class="input-field" required>
            </div>
            
            <button type="submit" class="btn">登录</button>
        </form>
        
        <a href="register.php" class="link">没有账号？立即注册</a>
    </div>
</body>
</html> 