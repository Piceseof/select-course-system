<?php
session_start();
require_once 'db_config.php';

// 如果用户已登录，记录退出日志
if (isset($_SESSION['user_id'])) {
    $user_id = $_SESSION['user_id'];
    
    // 记录退出日志
    $log_stmt = $conn->prepare("INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details) VALUES (?, '登出', '用户退出', ?, ?)");
    $ip = $_SERVER['REMOTE_ADDR'];
    $details = "用户退出系统 - 用户名: {$_SESSION['username']}, 类型: {$_SESSION['user_type']}";
    $log_stmt->bind_param("iss", $user_id, $ip, $details);
    $log_stmt->execute();
    $log_stmt->close();
    
    $conn->close();
    
    // 清除所有会话变量
    $_SESSION = array();
    
    // 如果要删除会话 cookie，需要设置过期时间为过去时间点
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // 销毁会话
    session_destroy();
}

// 重定向到登录页面
header('Location: login.php');
exit;
?> 