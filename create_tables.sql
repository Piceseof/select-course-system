---- 创建数据库
--CREATE DATABASE IF NOT EXISTS CourseSelectionSystem;
--USE CourseSelectionSystem;

-- 用户基本表 - 存储所有类型用户的共同信息
CREATE TABLE Users (
    UserID INT PRIMARY KEY,
    Username VARCHAR(50) NOT NULL UNIQUE,
    Password VARCHAR(100) NOT NULL,
    Email VARCHAR(100) NOT NULL,
    Phone VARCHAR(20),
    UserType ENUM('student', 'teacher', 'admin') NOT NULL,
    CreateTime DATETIME DEFAULT CURRENT_TIMESTAMP,
    LastLoginTime DATETIME,
    Status TINYINT DEFAULT 1 COMMENT '1-正常, 0-禁用'
)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 院系表 (移到前面，确保它在被引用前创建)
CREATE TABLE Departments (
    DepartmentID INT PRIMARY KEY,
    DepartmentName VARCHAR(100) NOT NULL,
    DepartmentCode VARCHAR(20) UNIQUE,
    Description TEXT,
    FoundingDate DATE,
    Dean VARCHAR(50) COMMENT '院长'
)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 学生表
CREATE TABLE Students (
    StudentID INT PRIMARY KEY,
    UserID INT NOT NULL,
    StudentNumber VARCHAR(20) NOT NULL UNIQUE,
    Name VARCHAR(50) NOT NULL,
    Gender ENUM('male', 'female', 'other'),
    BirthDate DATE,
    EnrollmentDate DATE,
    GraduationDate DATE,
    DepartmentID INT,
    Major VARCHAR(50),
    Class VARCHAR(50),
    Credits INT DEFAULT 0 COMMENT '已修学分',
    FOREIGN KEY (UserID) REFERENCES Users(UserID),
    FOREIGN KEY (DepartmentID) REFERENCES Departments(DepartmentID)
)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 教师表
DROP TABLE IF EXISTS Teachers;
CREATE TABLE Teachers (
    TeacherID INT PRIMARY KEY AUTO_INCREMENT,
    UserID INT NOT NULL UNIQUE,
    TeacherNumber VARCHAR(20) NOT NULL UNIQUE COMMENT '工号',
    Name VARCHAR(50) NOT NULL COMMENT '姓名',
    Gender VARCHAR(10) COMMENT '性别',
    BirthDate DATE COMMENT '出生日期',
    DepartmentID INT COMMENT '所属院系ID',
    Title VARCHAR(50) COMMENT '职称',
    Office VARCHAR(100) COMMENT '办公室',
    HireDate DATE COMMENT '入职日期',
    CreateTime DATETIME DEFAULT CURRENT_TIMESTAMP,
    UpdateTime DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (UserID) REFERENCES Users(UserID),
    FOREIGN KEY (DepartmentID) REFERENCES Departments(DepartmentID)
) COMMENT '教师表'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 管理员表
CREATE TABLE Administrators (
    AdminID INT PRIMARY KEY,
    UserID INT NOT NULL,
    AdminNumber VARCHAR(20) NOT NULL UNIQUE,
    Name VARCHAR(50) NOT NULL,
    Department VARCHAR(50),
    Position VARCHAR(50),
    HireDate DATE,
    FOREIGN KEY (UserID) REFERENCES Users(UserID)
)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 课程表
DROP TABLE IF EXISTS Courses;
CREATE TABLE Courses (
    CourseID INT PRIMARY KEY AUTO_INCREMENT,
    CourseCode VARCHAR(20) NOT NULL UNIQUE COMMENT '课程代码',
    CourseName VARCHAR(100) NOT NULL COMMENT '课程名称',
    Description TEXT COMMENT '课程描述',
    Credits INT NOT NULL COMMENT '学分',
    Hours INT NOT NULL COMMENT '课时',
    PrerequisiteCourses VARCHAR(200) COMMENT '先修课程，可以存储多个课程ID，用逗号分隔',
    DepartmentID INT COMMENT '所属院系ID',
    Type VARCHAR(50) COMMENT '课程类型（必修/选修）',
    Status TINYINT DEFAULT 1 COMMENT '状态（0-关闭，1-开放）',
    CreateTime DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
    FOREIGN KEY (DepartmentID) REFERENCES Departments(DepartmentID)
) COMMENT '课程表'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 教室表
CREATE TABLE Classrooms (
    ClassroomID INT PRIMARY KEY,
    Building VARCHAR(50) NOT NULL,
    RoomNumber VARCHAR(20) NOT NULL,
    Capacity INT NOT NULL,
    Type VARCHAR(50) COMMENT '教室类型, 例如：普通教室、实验室等',
    Equipment TEXT COMMENT '设备信息'
)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 课程开设表 (特定课程)
DROP TABLE IF EXISTS CourseOfferings;
CREATE TABLE CourseOfferings (
    OfferingID INT PRIMARY KEY AUTO_INCREMENT,
    CourseID INT NOT NULL,
    TeacherID INT NOT NULL,
    ClassTime VARCHAR(200) COMMENT '上课时间',
    ClassLocation VARCHAR(200) COMMENT '上课地点',
    MaxStudents INT NOT NULL DEFAULT 50 COMMENT '最大学生数',
    CurrentStudents INT NOT NULL DEFAULT 0 COMMENT '当前选课人数',
    Status VARCHAR(20) DEFAULT 'open' COMMENT '状态（open-开放, closed-已关闭, cancelled-已取消）',
    CreateTime DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (CourseID) REFERENCES Courses(CourseID),
    FOREIGN KEY (TeacherID) REFERENCES Teachers(TeacherID),
    UNIQUE KEY (CourseID, TeacherID)
) COMMENT '课程开设表'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- 选课表
DROP TABLE IF EXISTS CourseSelections;
CREATE TABLE CourseSelections (
    SelectionID INT PRIMARY KEY AUTO_INCREMENT,
    StudentID INT NOT NULL,
    OfferingID INT NOT NULL,
    SelectionTime DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '选课时间',
    Status VARCHAR(20) DEFAULT 'selected' COMMENT '状态（selected-已选, withdrawn-已退课, completed-已完成）',
    Grade VARCHAR(10) COMMENT '成绩',
    Remarks TEXT COMMENT '备注',
    FOREIGN KEY (StudentID) REFERENCES Students(StudentID),
    FOREIGN KEY (OfferingID) REFERENCES CourseOfferings(OfferingID),
    UNIQUE KEY (StudentID, OfferingID),
    CONSTRAINT chk_grade_range CHECK (Grade IS NULL OR (Grade REGEXP '^[0-9]+$' AND CAST(Grade AS SIGNED) BETWEEN 0 AND 100))
)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 系统日志表
CREATE TABLE SystemLogs (
    LogID INT PRIMARY KEY AUTO_INCREMENT,
    UserID INT,
    LogType VARCHAR(50) NOT NULL,
    Operation VARCHAR(100) NOT NULL,
    OperationTime DATETIME DEFAULT CURRENT_TIMESTAMP,
    IPAddress VARCHAR(50),
    Details TEXT,
    FOREIGN KEY (UserID) REFERENCES Users(UserID)
)ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 通知公告表
CREATE TABLE Announcements (
    AnnouncementID INT PRIMARY KEY AUTO_INCREMENT,
    Title VARCHAR(200) NOT NULL COMMENT '公告标题',
    Content TEXT NOT NULL COMMENT '公告内容',
    PublishTime DATETIME DEFAULT CURRENT_TIMESTAMP COMMENT '发布时间',
    PublisherID INT COMMENT '发布者ID',
    IsImportant BOOLEAN DEFAULT FALSE COMMENT '是否为重要公告',
    IsActive BOOLEAN DEFAULT TRUE COMMENT '是否激活显示',
    ViewCount INT DEFAULT 0 COMMENT '查看次数',
    FOREIGN KEY (PublisherID) REFERENCES Users(UserID)
) COMMENT '系统通知公告表'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;