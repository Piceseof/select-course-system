<?php
session_start();
require_once 'db_config.php';

// 检查用户是否登录，以及是否为教师
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'teacher') {
    header('Location: login.php');
    exit;
}

// 获取教师信息
$user_id = $_SESSION['user_id'];
$message = '';
$message_type = '';

$stmt = $conn->prepare("
    SELECT t.*, u.Username, u.Email, u.Phone, u.Password, d.DepartmentName
    FROM Teachers t
    JOIN Users u ON t.UserID = u.UserID
    LEFT JOIN Departments d ON t.DepartmentID = d.DepartmentID
    WHERE t.UserID = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$teacher = $result->fetch_assoc();

// 处理表单提交
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 修改个人信息
    if (isset($_POST['update_info'])) {
        $name = $_POST['name'];
        $username = $_POST['username'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $office = $_POST['office'];

        // 检查用户名是否已被使用
        $check_username = $conn->prepare("SELECT UserID FROM Users WHERE Username = ? AND UserID != ?");
        $check_username->bind_param("si", $username, $user_id);
        $check_username->execute();
        $username_result = $check_username->get_result();

        if ($username_result->num_rows > 0) {
            $message = '用户名已被使用，请选择其他用户名！';
            $message_type = 'error';
        } else {
            // 更新Users表
            $update_user_stmt = $conn->prepare("UPDATE Users SET Username = ?, Email = ?, Phone = ? WHERE UserID = ?");
            $update_user_stmt->bind_param("sssi", $username, $email, $phone, $user_id);

            // 更新Teachers表
            $update_teacher_stmt = $conn->prepare("UPDATE Teachers SET Name = ?, Office = ? WHERE UserID = ?");
            $update_teacher_stmt->bind_param("ssi", $name, $office, $user_id);

            if ($update_user_stmt->execute() && $update_teacher_stmt->execute()) {
                $message = '个人信息更新成功！请注意，如果您更改了用户名，下次需要使用新用户名登录。';
                $message_type = 'success';
                // 更新会话中的用户名
                $_SESSION['username'] = $username;
            } else {
                $message = '个人信息更新失败：' . $conn->error;
                $message_type = 'error';
            }

            $update_user_stmt->close();
            $update_teacher_stmt->close();
        }
        $check_username->close();
    }

    // 修改密码
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        // 验证当前密码
        if ($current_password == $teacher['Password']) { // 实际生产环境应使用 password_verify()
            if ($new_password == $confirm_password) {
                // 更新密码
                $update_pwd_stmt = $conn->prepare("UPDATE Users SET Password = ? WHERE UserID = ?");
                $update_pwd_stmt->bind_param("si", $new_password, $user_id);

                if ($update_pwd_stmt->execute()) {
                    $message = '密码修改成功！下次登录请使用新密码。';
                    $message_type = 'success';
                } else {
                    $message = '密码修改失败：' . $conn->error;
                    $message_type = 'error';
                }
                $update_pwd_stmt->close();
            } else {
                $message = '两次输入的新密码不一致！';
                $message_type = 'error';
            }
        } else {
            $message = '当前密码输入错误！';
            $message_type = 'error';
        }
    }
}

// 关闭数据库连接
$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>个人设置 - 选课系统</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f5f7fa;
            color: #333;
        }

        .main-container {
            max-width: 800px;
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
            padding: 20px;
            background: #f9f9f9;
            border-radius: 8px;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.05);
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
            transition: border-color 0.3s;
        }

        .form-control:focus {
            border-color: #3498db;
            outline: none;
        }

        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
            border: none;
            border-radius: 4px;
            text-decoration: none;
            cursor: pointer;
            font-weight: bold;
            text-align: center;
            transition: all 0.3s ease;
            margin-right: 10px;
        }

        .btn:hover {
            background: linear-gradient(135deg, #2980b9, #3498db);
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.1);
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

        .tabs {
            display: flex;
            margin-bottom: 20px;
            border-bottom: 1px solid #ddd;
        }

        .tab {
            padding: 10px 20px;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            transition: all 0.3s ease;
        }

        .tab.active {
            border-bottom: 2px solid #3498db;
            color: #3498db;
            font-weight: bold;
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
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
            <h1>教师个人设置</h1>
            <a href="teacher_dashboard.php" class="btn">返回主页</a>
        </div>

        <?php if (!empty($message)): ?>
            <div class="notification <?php echo $message_type; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="tabs">
            <div class="tab active" data-tab="profile">个人信息</div>
            <div class="tab" data-tab="password">修改密码</div>
        </div>

        <div id="profile" class="tab-content active">
            <div class="section">
                <h2>修改个人信息</h2>
                <form method="post" action="">
                    <div class="form-group">
                        <label for="username">用户名</label>
                        <input type="text" id="username" name="username" class="form-control" value="<?php echo $teacher['Username']; ?>" required>
                        <small style="color: #777;">更改用户名后将影响您下次登录</small>
                    </div>

                    <div class="form-group">
                        <label for="name">姓名</label>
                        <input type="text" id="name" name="name" class="form-control" value="<?php echo $teacher['Name']; ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email">邮箱</label>
                        <input type="email" id="email" name="email" class="form-control" value="<?php echo $teacher['Email']; ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="phone">手机号码</label>
                        <input type="text" id="phone" name="phone" class="form-control" value="<?php echo $teacher['Phone']; ?>">
                    </div>

                    <div class="form-group">
                        <label for="office">办公室</label>
                        <input type="text" id="office" name="office" class="form-control" value="<?php echo $teacher['Office']; ?>">
                    </div>

                    <button type="submit" name="update_info" class="btn">保存修改</button>
                </form>
            </div>
        </div>

        <div id="password" class="tab-content">
            <div class="section">
                <h2>修改密码</h2>
                <form method="post" action="">
                    <div class="form-group">
                        <label for="current_password">当前密码</label>
                        <input type="password" id="current_password" name="current_password" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label for="new_password">新密码</label>
                        <input type="password" id="new_password" name="new_password" class="form-control" required>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">确认新密码</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" required>
                    </div>

                    <button type="submit" name="change_password" class="btn">修改密码</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // 标签切换功能
        document.querySelectorAll('.tab').forEach(tab => {
            tab.addEventListener('click', function() {
                // 移除所有标签的active类
                document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
                // 添加当前标签的active类
                this.classList.add('active');

                // 隐藏所有内容
                document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
                // 显示当前内容
                document.getElementById(this.dataset.tab).classList.add('active');
            });
        });
    </script>
</body>
</html>