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

// 获取部门列表
$departments = [];
$dept_query = "SELECT DepartmentID, DepartmentName FROM Departments ORDER BY DepartmentName";
$dept_result = $conn->query($dept_query);
if ($dept_result) {
    while ($row = $dept_result->fetch_assoc()) {
        $departments[] = $row;
    }
    $dept_result->free(); // 释放结果集
}

// 调试输出
if (empty($departments)) {
    error_log("No departments found in database");
}

// 处理注册请求
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // 获取表单数据
    $username = $_POST['username'];
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $user_type = $_POST['user_type'];
    $name = $_POST['name'];
    $gender = $_POST['gender'];
    $birth_date = $_POST['birth_date'];
    $number = $_POST['number']; // 学号/工号/管理员编号
    $department_id = $_POST['department_id'] ?? null; // 新增：部门ID
    $class_name = $_POST['class_name'] ?? null; // 新增：班级名称
    
    // 验证密码
    if ($password !== $confirm_password) {
        $error_message = "两次输入的密码不一致，请重新输入。";
    } else {
        // 检查用户名是否已存在
        $check_stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username = ?");
        $check_stmt->bind_param("s", $username);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            $error_message = "用户名已存在，请选择其他用户名。";
        } else {
            // 检查学号/工号是否已存在
            $number_check_sql = "";
            $number_column = "";
            
            switch ($user_type) {
                case 'student':
                    $number_check_sql = "SELECT StudentID FROM Students WHERE StudentNumber = ?";
                    $number_column = "StudentNumber";
                    break;
                case 'teacher':
                    $number_check_sql = "SELECT TeacherID FROM Teachers WHERE TeacherNumber = ?";
                    $number_column = "TeacherNumber";
                    break;
                case 'admin':
                    $number_check_sql = "SELECT AdminID FROM Administrators WHERE AdminNumber = ?";
                    $number_column = "AdminNumber";
                    break;
            }
            
            $number_check_stmt = $conn->prepare($number_check_sql);
            $number_check_stmt->bind_param("s", $number);
            $number_check_stmt->execute();
            $number_check_result = $number_check_stmt->get_result();
            
            if ($number_check_result->num_rows > 0) {
                $error_message = "该" . ($user_type == 'student' ? '学号' : ($user_type == 'teacher' ? '工号' : '管理员编号')) . "已被注册，请检查或联系管理员。";
            } else {
                // 开始事务
                $conn->begin_transaction();
                
                try {
                    // 获取最大的UserID
                    $max_id_stmt = $conn->query("SELECT MAX(UserID) as max_id FROM Users");
                    $max_id_row = $max_id_stmt->fetch_assoc();
                    $next_user_id = $max_id_row['max_id'] + 1;
                    
                    // 插入用户基本信息
                    $user_stmt = $conn->prepare("INSERT INTO Users (UserID, Username, Password, Email, Phone, UserType, CreateTime, LastLoginTime) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $user_stmt->bind_param("isssss", $next_user_id, $username, $password, $email, $phone, $user_type);
                    $user_stmt->execute();
                    
                    // 根据用户类型插入不同表
                    switch ($user_type) {
                        case 'student':
                            // 获取最大的StudentID
                            $max_student_id_stmt = $conn->query("SELECT MAX(StudentID) as max_id FROM Students");
                            $max_student_id_row = $max_student_id_stmt->fetch_assoc();
                            $next_student_id = $max_student_id_row['max_id'] + 1;
                            
                            // 插入学生信息
                            $student_stmt = $conn->prepare("INSERT INTO Students (StudentID, UserID, StudentNumber, Name, Gender, BirthDate, EnrollmentDate, DepartmentID, Class) VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?, ?)");
                            $student_stmt->bind_param("iissssss", $next_student_id, $next_user_id, $number, $name, $gender, $birth_date, $department_id, $class_name);
                            $student_stmt->execute();
                            break;
                            
                        case 'teacher':
                            // 获取最大的TeacherID
                            $max_teacher_id_stmt = $conn->query("SELECT MAX(TeacherID) as max_id FROM Teachers");
                            $max_teacher_id_row = $max_teacher_id_stmt->fetch_assoc();
                            $next_teacher_id = ($max_teacher_id_row['max_id'] ?? 0) + 1;
                            
                            // 插入教师信息
                            $teacher_stmt = $conn->prepare("INSERT INTO Teachers (TeacherID, UserID, TeacherNumber, Name, Gender, BirthDate, HireDate, DepartmentID) VALUES (?, ?, ?, ?, ?, ?, CURDATE(), ?)");
                            if (!$teacher_stmt) {
                                throw new Exception("准备教师信息插入语句失败: " . $conn->error);
                            }
                            
                            $teacher_stmt->bind_param("iissssi", $next_teacher_id, $next_user_id, $number, $name, $gender, $birth_date, $department_id);
                            if (!$teacher_stmt->execute()) {
                                throw new Exception("插入教师信息失败: " . $teacher_stmt->error);
                            }
                            
                            // 记录日志
                            error_log("Teacher registration successful - ID: $next_teacher_id, UserID: $next_user_id");
                            break;
                            
                        case 'admin':
                            // 获取最大的AdminID
                            $max_admin_id_stmt = $conn->query("SELECT MAX(AdminID) as max_id FROM Administrators");
                            $max_admin_id_row = $max_admin_id_stmt->fetch_assoc();
                            $next_admin_id = ($max_admin_id_row['max_id'] ?? 0) + 1;
                            
                            // 插入管理员信息
                            $admin_stmt = $conn->prepare("INSERT INTO Administrators (AdminID, UserID, AdminNumber, Name, HireDate) VALUES (?, ?, ?, ?, CURDATE())");
                            if (!$admin_stmt) {
                                throw new Exception("准备管理员信息插入语句失败: " . $conn->error);
                            }
                            
                            $admin_stmt->bind_param("iiss", $next_admin_id, $next_user_id, $number, $name);
                            if (!$admin_stmt->execute()) {
                                throw new Exception("插入管理员信息失败: " . $admin_stmt->error);
                            }
                            
                            // 记录日志
                            error_log("Admin registration successful - ID: $next_admin_id, UserID: $next_user_id");
                            break;
                    }
                    
                    // 更新LastLoginTime
                    $update_login_time = $conn->prepare("UPDATE Users SET LastLoginTime = NOW() WHERE UserID = ?");
                    if (!$update_login_time) {
                        throw new Exception("准备更新登录时间语句失败: " . $conn->error);
                    }
                    $update_login_time->bind_param("i", $next_user_id);
                    if (!$update_login_time->execute()) {
                        throw new Exception("更新登录时间失败: " . $update_login_time->error);
                    }
                    
                    // 提交事务
                    if (!$conn->commit()) {
                        throw new Exception("提交事务失败: " . $conn->error);
                    }
                    
                    // 设置会话变量
                    $_SESSION['user_id'] = $next_user_id;
                    $_SESSION['username'] = $username;
                    $_SESSION['user_type'] = $user_type;
                    
                    // 记录注册日志
                    $log_stmt = $conn->prepare("INSERT INTO SystemLogs (UserID, LogType, Operation, IPAddress, Details) VALUES (?, '注册', '用户注册', ?, ?)");
                    $ip = $_SERVER['REMOTE_ADDR'];
                    $details = "新用户注册 - 类型: $user_type, 用户名: $username";
                    $log_stmt->bind_param("iss", $next_user_id, $ip, $details);
                    $log_stmt->execute();
                    
                    // 记录日志
                    error_log("Session variables set - UserID: $next_user_id, Username: $username, Type: $user_type");
                    
                    // 根据用户类型重定向到不同界面
                    $redirect_url = '';
                    switch ($user_type) {
                        case 'student':
                            $redirect_url = 'student_dashboard.php';
                            break;
                        case 'teacher':
                            $redirect_url = 'teacher_dashboard.php';
                            break;
                        case 'admin':
                            $redirect_url = 'admin_dashboard.php';
                            break;
                    }
                    
                    if (!empty($redirect_url)) {
                        error_log("Redirecting to: $redirect_url");
                        header("Location: $redirect_url");
                    exit;
                    } else {
                        throw new Exception("无效的用户类型: $user_type");
                    }
                    
                } catch (Exception $e) {
                    // 回滚事务
                    $conn->rollback();
                    $error_message = "注册失败：" . $e->getMessage();
                    error_log("Registration error: " . $e->getMessage());
                }
            }
            
            $number_check_stmt->close();
        }
        
        $check_stmt->close();
    }
}

// 关闭数据库连接
$conn->close();
?>

<!DOCTYPE html>
<html lang="zh">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>用户注册 - 选课系统</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Microsoft YaHei', Arial, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #c3cfe2 100%);
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 20px;
        }

        .container {
            background: white;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 600px;
        }

        h1 {
            text-align: center;
            color: #333;
            margin-bottom: 30px;
            font-size: 24px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-bottom: 8px;
            color: #555;
            font-weight: 500;
        }

        input, select {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 5px;
            font-size: 14px;
            transition: border-color 0.3s ease;
        }

        input:focus, select:focus {
            outline: none;
            border-color: #4a90e2;
        }

        .error-message {
            color: #dc3545;
            font-size: 0.875rem;
            margin-top: 0.25rem;
            display: none;
        }

        .form-group.error input,
        .form-group.error select {
            border-color: #dc3545;
        }

        .form-group.error .error-message {
            display: block;
        }

        .form-group.success input,
        .form-group.success select {
            border-color: #28a745;
        }

        .btn {
            display: inline-block;
            padding: 12px 24px;
            background: #4a90e2;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            text-decoration: none;
            text-align: center;
            transition: background-color 0.3s ease;
            width: 100%;
            margin-bottom: 10px;
        }

        .btn:hover {
            background: #357abd;
        }

        .btn:last-child {
            background: #6c757d;
        }

        .btn:last-child:hover {
            background: #5a6268;
        }

        .error-message, .success-message {
            padding: 10px;
            border-radius: 5px;
            margin-bottom: 20px;
            text-align: center;
        }

        .error-message {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .success-message {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        /* 响应式设计 */
        @media (max-width: 480px) {
            .container {
                padding: 20px;
            }

            .btn {
                padding: 10px 20px;
                font-size: 14px;
            }
        }

        /* 输入框占位符样式 */
        ::placeholder {
            color: #999;
        }

        /* 下拉框样式 */
        select {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 10px center;
            background-size: 1em;
        }

        /* 日期输入框样式 */
        input[type="date"] {
            font-family: inherit;
        }

        /* 密码输入框样式 */
        input[type="password"] {
            letter-spacing: 0.1em;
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
    
    <div class="container">
        <h1>选课系统注册</h1>
        
        <?php if ($error_message): ?>
            <div class="error-message"><?php echo $error_message; ?></div>
        <?php endif; ?>
        
        <?php if ($success_message): ?>
            <div class="success-message"><?php echo $success_message; ?></div>
        <?php endif; ?>
        
        <form id="registerForm" method="post" action="" onsubmit="return handleFormSubmit(event)">
                <div class="form-group">
                <label for="user_type">用户类型</label>
                <select id="user_type" name="user_type" required onchange="updateNumberField()">
                    <option value="">请选择用户类型</option>
                    <option value="student" <?php echo $user_type == 'student' ? 'selected' : ''; ?>>学生</option>
                    <option value="teacher" <?php echo $user_type == 'teacher' ? 'selected' : ''; ?>>教师</option>
                    <option value="admin" <?php echo $user_type == 'admin' ? 'selected' : ''; ?>>管理员</option>
                    </select>
                </div>
                
                <div class="form-group">
                <label for="number" id="number_label">学号/工号</label>
                <input type="text" id="number" name="number" required 
                       pattern="[0-9]+" 
                       oninput="validateNumber(this)"
                       placeholder="请输入学号/工号">
                <div class="error-message" id="number_error"></div>
                </div>
                
                <div class="form-group">
                    <label for="username">用户名</label>
                <input type="text" id="username" name="username" required 
                       oninput="validateUsername(this)"
                       placeholder="请输入用户名">
                <div class="error-message" id="username_error"></div>
                </div>
                
                <div class="form-group">
                    <label for="password">密码</label>
                <input type="password" id="password" name="password" required 
                       oninput="validatePassword(this)"
                       placeholder="请输入密码">
                <div class="error-message" id="password_error"></div>
                </div>
                
                <div class="form-group">
                    <label for="confirm_password">确认密码</label>
                <input type="password" id="confirm_password" name="confirm_password" required 
                       oninput="validateConfirmPassword(this)"
                       placeholder="请再次输入密码">
                <div class="error-message" id="confirm_password_error"></div>
                </div>
                
                <div class="form-group">
                    <label for="email">邮箱</label>
                <input type="email" id="email" name="email" required 
                       oninput="validateEmail(this)"
                       placeholder="请输入邮箱">
                <div class="error-message" id="email_error"></div>
                </div>
                
                <div class="form-group">
                    <label for="phone">手机号码</label>
                <input type="tel" id="phone" name="phone" required 
                       pattern="[0-9]{11}"
                       oninput="validatePhone(this)"
                       placeholder="请输入11位手机号码">
                <div class="error-message" id="phone_error"></div>
            </div>

            <div class="form-group">
                <label for="name">姓名</label>
                <input type="text" id="name" name="name" required 
                       oninput="validateName(this)"
                       placeholder="请输入姓名">
                <div class="error-message" id="name_error"></div>
            </div>

            <div class="form-group">
                <label for="gender">性别</label>
                <select id="gender" name="gender" required>
                    <option value="">请选择性别</option>
                    <option value="male">男</option>
                    <option value="female">女</option>
                    <option value="other">其他</option>
                </select>
            </div>

            <!-- 部门选择 -->
            <div class="form-group" id="department_group" style="display: none;">
                <label for="department_id">所属部门</label>
                <select id="department_id" name="department_id">
                    <option value="">请选择部门</option>
                    <?php 
                    if (!empty($departments)) {
                        foreach ($departments as $dept) {
                            echo '<option value="' . htmlspecialchars($dept['DepartmentID']) . '">' . 
                                 htmlspecialchars($dept['DepartmentName']) . '</option>';
                        }
                    } else {
                        echo '<option value="" disabled>暂无可用部门</option>';
                    }
                    ?>
                </select>
                <div class="error-message" id="department_error"></div>
            </div>

            <!-- 班级输入 -->
            <div class="form-group" id="class_group" style="display: none;">
                <label for="class_name">班级</label>
                <input type="text" id="class_name" name="class_name" 
                       placeholder="请输入班级名称">
                <div class="error-message" id="class_error"></div>
                </div>

            <div class="form-group">
                <label for="birth_date">出生日期</label>
                <input type="date" id="birth_date" name="birth_date" required>
            </div>
            
            <button type="submit" class="btn">注册</button>
            <a href="login.php" class="btn">返回登录</a>
        </form>
    </div>
    
    <script>
        // 更新学号/工号字段的标签和验证规则
        function updateNumberField() {
            const userType = document.getElementById('user_type').value;
            const numberLabel = document.getElementById('number_label');
            const numberInput = document.getElementById('number');
            const departmentGroup = document.getElementById('department_group');
            const classGroup = document.getElementById('class_group');
            
            // 显示/隐藏部门和班级字段
            if (userType === 'student') {
                departmentGroup.style.display = 'block';
                classGroup.style.display = 'block';
                document.getElementById('department_id').required = true;
                document.getElementById('class_name').required = true;
            } else if (userType === 'teacher') {
                departmentGroup.style.display = 'block';
                classGroup.style.display = 'none';
                document.getElementById('department_id').required = true;
                document.getElementById('class_name').required = false;
            } else {
                departmentGroup.style.display = 'none';
                classGroup.style.display = 'none';
                document.getElementById('department_id').required = false;
                document.getElementById('class_name').required = false;
            }
            
                    switch(userType) {
                        case 'student':
                            numberLabel.textContent = '学号';
                    numberInput.pattern = '[0-9]{8}';
                    numberInput.placeholder = '请输入8位学号';
                            break;
                        case 'teacher':
                            numberLabel.textContent = '工号';
                    numberInput.pattern = '[0-9]{6}';
                    numberInput.placeholder = '请输入6位工号';
                            break;
                        case 'admin':
                            numberLabel.textContent = '管理员编号';
                    numberInput.pattern = '[0-9]{4}';
                    numberInput.placeholder = '请输入4位管理员编号';
                    break;
                default:
                    numberLabel.textContent = '学号/工号';
                    numberInput.pattern = '[0-9]+';
                    numberInput.placeholder = '请输入学号/工号';
            }
            validateNumber(numberInput);
        }

        // 验证学号/工号
        function validateNumber(input) {
            const userType = document.getElementById('user_type').value;
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('number_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请输入学号/工号');
                return false;
            }

            if (!/^\d+$/.test(value)) {
                showError(formGroup, errorElement, '只能输入数字');
                return false;
            }

            let isValid = true;
            let errorMessage = '';

            switch(userType) {
                case 'student':
                    if (value.length !== 8) {
                        isValid = false;
                        errorMessage = '学号必须是8位数字';
                    }
                    break;
                case 'teacher':
                    if (value.length !== 6) {
                        isValid = false;
                        errorMessage = '工号必须是6位数字';
                    }
                            break;
                case 'admin':
                    if (value.length !== 4) {
                        isValid = false;
                        errorMessage = '管理员编号必须是4位数字';
                    }
                    break;
            }

            if (!isValid) {
                showError(formGroup, errorElement, errorMessage);
                return false;
            }

            // 实时检查学号/工号是否重复
            if (userType && value) {
                checkNumberDuplicate(value, userType, formGroup, errorElement);
            }
            
            return true;
        }

        // 检查学号/工号是否重复
        function checkNumberDuplicate(number, userType, formGroup, errorElement) {
            if (!number || !userType) {
                return;
            }

            fetch('check_duplicate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    type: 'number',
                    value: number,
                    user_type: userType
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    showError(formGroup, errorElement, '检查学号/工号时出错');
                } else if (data.duplicate) {
                    showError(formGroup, errorElement, data.message);
                } else {
                    showSuccess(formGroup, errorElement);
                }
            })
            .catch(error => {
                console.error('Error checking number:', error);
                showError(formGroup, errorElement, '网络错误，请稍后重试');
            });
        }

        // 验证用户名
        function validateUsername(input) {
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('username_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请输入用户名');
                return false;
            }

            if (value.length < 3 || value.length > 20) {
                showError(formGroup, errorElement, '用户名长度必须在3-20个字符之间');
                return false;
            }

            if (!/^[a-zA-Z0-9_]+$/.test(value)) {
                showError(formGroup, errorElement, '用户名只能包含字母、数字和下划线');
                return false;
            }

            // 实时检查用户名是否重复
            checkUsernameDuplicate(value, formGroup, errorElement);
            return true;
        }

        // 检查用户名是否重复
        function checkUsernameDuplicate(username, formGroup, errorElement) {
            if (!username || username.length < 3) {
                return;
            }

            fetch('check_duplicate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    type: 'username',
                    value: username
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.error) {
                    showError(formGroup, errorElement, '检查用户名时出错');
                } else if (data.duplicate) {
                    showError(formGroup, errorElement, data.message);
                } else {
                    showSuccess(formGroup, errorElement);
                }
            })
            .catch(error => {
                console.error('Error checking username:', error);
                showError(formGroup, errorElement, '网络错误，请稍后重试');
            });
        }

        // 验证密码
        function validatePassword(input) {
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('password_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请输入密码');
                return false;
            }

            if (value.length < 6 || value.length > 20) {
                showError(formGroup, errorElement, '密码长度必须在6-20个字符之间');
                return false;
            }

            if (!/^(?=.*[A-Za-z])(?=.*\d)[A-Za-z\d]{6,20}$/.test(value)) {
                showError(formGroup, errorElement, '密码必须包含字母和数字');
                return false;
            }

            showSuccess(formGroup, errorElement);
            return true;
        }

        // 验证确认密码
        function validateConfirmPassword(input) {
            const password = document.getElementById('password').value;
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('confirm_password_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请确认密码');
                return false;
            }

            if (value !== password) {
                showError(formGroup, errorElement, '两次输入的密码不一致');
                return false;
            }

            showSuccess(formGroup, errorElement);
            return true;
        }

        // 验证邮箱
        function validateEmail(input) {
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('email_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请输入邮箱');
                return false;
            }

            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                showError(formGroup, errorElement, '请输入有效的邮箱地址');
                return false;
            }

            showSuccess(formGroup, errorElement);
            return true;
        }

        // 验证手机号码
        function validatePhone(input) {
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('phone_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请输入手机号码');
                return false;
            }

            if (!/^1[3-9]\d{9}$/.test(value)) {
                showError(formGroup, errorElement, '请输入有效的11位手机号码');
                return false;
            }

            showSuccess(formGroup, errorElement);
            return true;
        }

        // 验证姓名
        function validateName(input) {
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('name_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请输入姓名');
                return false;
            }

            if (value.length < 2 || value.length > 20) {
                showError(formGroup, errorElement, '姓名长度必须在2-20个字符之间');
                return false;
            }

            showSuccess(formGroup, errorElement);
            return true;
        }

        // 验证部门选择
        function validateDepartment(input) {
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('department_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请选择部门');
                return false;
            }

            showSuccess(formGroup, errorElement);
            return true;
        }

        // 验证班级
        function validateClass(input) {
            const value = input.value;
            const formGroup = input.parentElement;
            const errorElement = document.getElementById('class_error');
            
            if (!value) {
                showError(formGroup, errorElement, '请输入班级');
                return false;
            }

            if (value.length < 2 || value.length > 20) {
                showError(formGroup, errorElement, '班级名称长度必须在2-20个字符之间');
                return false;
            }

            showSuccess(formGroup, errorElement);
            return true;
        }

        // 显示错误信息
        function showError(formGroup, errorElement, message) {
            formGroup.classList.remove('success');
            formGroup.classList.add('error');
            errorElement.textContent = message;
        }

        // 显示成功状态
        function showSuccess(formGroup, errorElement) {
            formGroup.classList.remove('error');
            formGroup.classList.add('success');
            errorElement.textContent = '';
        }

        // 验证整个表单
        function validateForm() {
            const userType = document.getElementById('user_type').value;
            if (!userType) {
                alert('请选择用户类型');
                return false;
            }

            // 检查是否有错误状态
            const errorElements = document.querySelectorAll('.error');
            if (errorElements.length > 0) {
                alert('请修正表单中的错误后再提交');
                return false;
            }

            const number = validateNumber(document.getElementById('number'));
            const username = validateUsername(document.getElementById('username'));
            const password = validatePassword(document.getElementById('password'));
            const confirmPassword = validateConfirmPassword(document.getElementById('confirm_password'));
            const email = validateEmail(document.getElementById('email'));
            const phone = validatePhone(document.getElementById('phone'));
            const name = validateName(document.getElementById('name'));

            let isValid = number && username && password && confirmPassword && email && phone && name;

            // 如果是学生，还需要验证部门和班级
            if (userType === 'student') {
                const department = validateDepartment(document.getElementById('department_id'));
                const className = validateClass(document.getElementById('class_name'));
                isValid = isValid && department && className;
            }

            // 最终检查：确保没有重复项
            if (isValid) {
                return checkFinalDuplicates();
            }

            return isValid;
        }

        // 最终检查重复项
        function checkFinalDuplicates() {
            const username = document.getElementById('username').value;
            const number = document.getElementById('number').value;
            const userType = document.getElementById('user_type').value;

            // 使用Promise.all来同时检查用户名和学号
            const checks = [
                checkUsernameDuplicateSync(username),
                checkNumberDuplicateSync(number, userType)
            ];

            return Promise.all(checks)
                .then(results => {
                    const hasErrors = results.some(result => result.duplicate);
                    if (hasErrors) {
                        alert('检测到重复项，请修改后重试');
                        return false;
                    }
                    return true;
                })
                .catch(error => {
                    console.error('Error in final duplicate check:', error);
                    alert('检查重复项时出错，请稍后重试');
                    return false;
                });
        }

        // 同步检查用户名重复
        function checkUsernameDuplicateSync(username) {
            return fetch('check_duplicate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    type: 'username',
                    value: username
                })
            })
            .then(response => response.json());
        }

        // 同步检查学号重复
        function checkNumberDuplicateSync(number, userType) {
            return fetch('check_duplicate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    type: 'number',
                    value: number,
                    user_type: userType
                })
            })
            .then(response => response.json());
        }

        // 处理表单提交
        function handleFormSubmit(event) {
            event.preventDefault();
            
            // 先进行基本验证
            if (!validateForm()) {
                return false;
            }
            
            // 显示提交状态
            const submitBtn = document.querySelector('button[type="submit"]');
            const originalText = submitBtn.textContent;
            submitBtn.textContent = '正在提交...';
            submitBtn.disabled = true;
            
            // 最终检查重复项
            checkFinalDuplicates()
                .then(isValid => {
                    if (isValid) {
                        // 提交表单
                        document.getElementById('registerForm').submit();
                    } else {
                        // 恢复按钮状态
                        submitBtn.textContent = originalText;
                        submitBtn.disabled = false;
                    }
                })
                .catch(error => {
                    console.error('Form submission error:', error);
                    alert('提交时出错，请稍后重试');
                    submitBtn.textContent = originalText;
                    submitBtn.disabled = false;
                });
            
            return false;
        }
    </script>
</body>
</html> 