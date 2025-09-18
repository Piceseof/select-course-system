<?php
// Start the session
session_start();

// Check if user is logged in and is a student
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'student') {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access'
    ]);
    exit;
}

// Include database connection
require_once 'db_config.php';

// Get student information
$user_id = $_SESSION['user_id'];
$student_stmt = $conn->prepare("
    SELECT StudentID FROM Students WHERE UserID = ?
");
$student_stmt->bind_param("i", $user_id);
$student_stmt->execute();
$student_result = $student_stmt->get_result();

if ($student_result->num_rows === 0) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false,
        'message' => 'Student information not found'
    ]);
    exit;
}

$student = $student_result->fetch_assoc();
$student_id = $student['StudentID'];

// Get all selected courses with grades
$grades_stmt = $conn->prepare("
    SELECT cs.Grade, co.OfferingID, c.CourseCode, c.CourseName, c.Credits
    FROM CourseSelections cs
    JOIN CourseOfferings co ON cs.OfferingID = co.OfferingID
    JOIN Courses c ON co.CourseID = c.CourseID
    WHERE cs.StudentID = ?
");
$grades_stmt->bind_param("i", $student_id);
$grades_stmt->execute();
$grades_result = $grades_stmt->get_result();

$grades = [];
while ($row = $grades_result->fetch_assoc()) {
    $grades[] = [
        'courseCode' => $row['CourseCode'],
        'courseName' => $row['CourseName'],
        'credits' => $row['Credits'],
        'grade' => $row['Grade'] ? $row['Grade'] : '-'
    ];
}

// Return the data as JSON
header('Content-Type: application/json');
echo json_encode([
    'success' => true,
    'grades' => $grades
]);

// Close the database connection
$student_stmt->close();
$grades_stmt->close();
$conn->close();
?> 