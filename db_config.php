<?php
// 数据库连接配置
// $host = "sql305.infinityfree.com";
// $username = "if0_38839237";
// $password = "ujcInxn2SWeW";
// $database = "if0_38839237_courseselectionsystem";
$host = "localhost";
$username = "root";
$password = "Lcy10194815!";
$database = "courseselectionsystem";
// 创建数据库连接
$conn = new mysqli($host, $username, $password, $database);

// 检查连接
if ($conn->connect_error) {
    die("连接失败: " . $conn->connect_error);
}

// 设置字符集
$conn->set_charset("utf8");
?> 