USE CourseSelectionSystem;

-- 清空选课记录
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE CourseSelections;
SET FOREIGN_KEY_CHECKS = 1;

-- 重置所有课程的选课人数为0
UPDATE CourseOfferings SET CurrentStudents = 0;

-- 确认结果
SELECT 'CurrentStudents已重置为0' AS Message;
SELECT OfferingID, CourseID, CurrentStudents FROM CourseOfferings ORDER BY OfferingID; 