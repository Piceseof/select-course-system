<?php
session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['error' => 'Invalid request method']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);
$type = $input['type'] ?? '';
$value = $input['value'] ?? '';
$user_type = $input['user_type'] ?? '';

if (empty($type) || empty($value)) {
    echo json_encode(['error' => 'Missing parameters']);
    exit;
}

$is_duplicate = false;
$message = '';

try {
    switch ($type) {
        case 'username':
            $stmt = $conn->prepare("SELECT UserID FROM Users WHERE Username = ?");
            $stmt->bind_param("s", $value);
            $stmt->execute();
            $result = $stmt->get_result();
            $is_duplicate = $result->num_rows > 0;
            $message = $is_duplicate ? '用户名已存在，请选择其他用户名' : '用户名可用';
            break;
            
        case 'number':
            if (empty($user_type)) {
                echo json_encode(['error' => 'User type required for number check']);
                exit;
            }
            
            $check_sql = "";
            switch ($user_type) {
                case 'student':
                    $check_sql = "SELECT StudentID FROM Students WHERE StudentNumber = ?";
                    break;
                case 'teacher':
                    $check_sql = "SELECT TeacherID FROM Teachers WHERE TeacherNumber = ?";
                    break;
                case 'admin':
                    $check_sql = "SELECT AdminID FROM Administrators WHERE AdminNumber = ?";
                    break;
                default:
                    echo json_encode(['error' => 'Invalid user type']);
                    exit;
            }
            
            $stmt = $conn->prepare($check_sql);
            $stmt->bind_param("s", $value);
            $stmt->execute();
            $result = $stmt->get_result();
            $is_duplicate = $result->num_rows > 0;
            
            // 在检查结果后设置消息
            switch ($user_type) {
                case 'student':
                    $message = $is_duplicate ? '学号已存在' : '学号可用';
                    break;
                case 'teacher':
                    $message = $is_duplicate ? '工号已存在' : '工号可用';
                    break;
                case 'admin':
                    $message = $is_duplicate ? '管理员编号已存在' : '管理员编号可用';
                    break;
            }
            break;
            
        default:
            echo json_encode(['error' => 'Invalid check type']);
            exit;
    }
    
    echo json_encode([
        'duplicate' => $is_duplicate,
        'message' => $message,
        'valid' => !$is_duplicate
    ]);
    
} catch (Exception $e) {
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
} finally {
    if (isset($stmt)) {
        $stmt->close();
    }
    $conn->close();
}
?>