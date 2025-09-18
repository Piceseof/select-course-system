<?php
session_start();
require_once 'db_config.php';

// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] != 'student') {
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

// Get student information
$user_id = $_SESSION['user_id'];
$student_stmt = $conn->prepare("SELECT StudentID FROM Students WHERE UserID = ?");
$student_stmt->bind_param("i", $user_id);
$student_stmt->execute();
$student_result = $student_stmt->get_result();
$student = $student_result->fetch_assoc();
$student_id = $student['StudentID'];

// Get available courses data
$available_stmt = $conn->prepare("
    SELECT co.OfferingID, co.MaxStudents, co.CurrentStudents, co.Status,
           CASE WHEN EXISTS (
               SELECT 1 FROM CourseSelections cs 
               WHERE cs.StudentID = ? AND cs.OfferingID = co.OfferingID
           ) THEN 'selected' ELSE NULL END AS SelectionStatus
    FROM CourseOfferings co
    WHERE co.Status = 'open'
");
$available_stmt->bind_param("i", $student_id);
$available_stmt->execute();
$available_result = $available_stmt->get_result();
$available_courses = [];

while ($row = $available_result->fetch_assoc()) {
    $available_courses[$row['OfferingID']] = [
        'MaxStudents' => $row['MaxStudents'],
        'CurrentStudents' => $row['CurrentStudents'],
        'Status' => $row['Status'],
        'SelectionStatus' => $row['SelectionStatus'],
        'RemainingPercentage' => round(($row['CurrentStudents'] / $row['MaxStudents']) * 100)
    ];
}

// Get selected courses count
$selected_stmt = $conn->prepare("
    SELECT COUNT(*) as count FROM CourseSelections 
    WHERE StudentID = ?
");
$selected_stmt->bind_param("i", $student_id);
$selected_stmt->execute();
$selected_result = $selected_stmt->get_result();
$selected_data = $selected_result->fetch_assoc();
$selected_count = $selected_data['count'];

// Close connections
$student_stmt->close();
$available_stmt->close();
$selected_stmt->close();
$conn->close();

// Return the data as JSON
header('Content-Type: application/json');
echo json_encode([
    'available_courses' => $available_courses,
    'selected_count' => $selected_count
]); 