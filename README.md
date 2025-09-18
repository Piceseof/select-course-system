选课系统文档

系统简介

这是一个完整的选课系统，包含了用户管理、课程管理、选课管理等功能，并支持学生、教师和管理员三种角色的不同操作。系统使用PHP编写，后端数据库使用MySQL。

文件结构与功能说明

核心文件

db_config.php

功能：数据库连接配置文件

包含数据库服务器地址、用户名、密码、数据库名等配置信息

创建和初始化数据库连接

index.php

功能：系统入口文件

作用：将访问者重定向到登录页面

login.php

功能：用户登录页面

处理用户登录请求，验证身份

根据用户类型（学生、教师、管理员）重定向到相应的控制面板

记录登录日志

logout.php

功能：用户退出登录

清除会话数据，重定向到登录页面

register.php

功能：用户注册页面

允许新用户创建账号

数据库文件

create_tables.sql

功能：创建数据库结构

创建所有必要的表：Users、Students、Teachers、Administrators、Departments、Courses、CourseOfferings、CourseSchedules、CourseSelections、Classrooms、SystemLogs、Announcements等

insert_data.sql

功能：插入测试数据

为系统提供初始演示数据

reset_database.sql

功能：重置数据库

用于开发和测试环境快速重置数据库状态

用户界面文件

学生端

student_dashboard.php

功能：学生控制面板

显示学生个人信息

提供课程选择、课程撤回、查看已选课程等功能

显示课程表和成绩信息

查看系统公告

get_grades.php

功能：获取学生成绩数据

为学生控制面板提供实时成绩数据

教师端

teacher_dashboard.php

功能：教师控制面板

显示教师个人信息和教授的课程

管理课程信息和状态

grade_management.php

功能：成绩管理界面

允许教师录入和修改学生成绩

grade_statistics.php

功能：成绩统计页面

显示课程成绩的统计分析

course_students.php

功能：课程学生名单

查看选择特定课程的学生列表

all_students.php

功能：所有学生列表

查看系统中的所有学生信息

export_grades.php & export_students.php

功能：数据导出工具

将学生和成绩数据导出为可下载的格式

管理员端

admin_dashboard.php

功能：管理员控制面板

系统概览，包括用户统计、课程统计等

快速操作链接（用户管理、课程管理、院系管理、系统日志）

manage_users.php

功能：用户管理页面

添加、编辑、删除用户账号

修改用户权限和状态

manage_courses.php

功能：课程管理页面

添加、编辑、删除课程

管理课程开设和关闭

manage_departments.php

功能：院系管理页面

添加、编辑、删除院系信息

system_logs.php

功能：系统日志查看页面

查看系统操作记录、用户登录等日志

announcements_manage.php

功能：公告管理页面

发布、编辑、删除系统公告

辅助文件

get_course_data.php

功能：获取课程数据

为前端页面提供课程相关的数据接口

get_announcements.php

功能：获取公告数据

为前端页面提供公告相关的数据接口

update_course_status.php

功能：更新课程状态

处理课程状态变更请求

数据库表结构

Users表：所有用户的基本信息

Students表：学生特有信息

Teachers表：教师特有信息

Administrators表：管理员特有信息

Departments表：院系信息

Courses表：课程基本信息

CourseOfferings表：特定学期开设的课程

CourseSchedules表：课程时间安排

CourseSelections表：学生选课记录

Classrooms表：教室信息

SystemLogs表：系统操作日志

Announcements表：系统公告

系统运行流程

用户通过index.php访问系统，被重定向到login.php

用户登录后，根据角色被重定向到相应的控制面板

各角色在自己的控制面板执行不同操作：

学生：选课、退课、查看课表和成绩

教师：管理课程、录入成绩、查看学生名单

管理员：管理用户、管理课程、管理院系、查看日志