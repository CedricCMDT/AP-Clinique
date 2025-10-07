<?php
require_once __DIR__.'/config.php';

mysqli_report(MYSQLI_REPORT_OFF);

// Utilise le socket Unix -> évite tout "Connection refused" TCP
$socket = '/var/run/mysqld/mysqld.sock';
$conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, 3306, $socket);

if ($conn->connect_errno) {
    http_response_code(500);
    die('<h1>Erreur DB</h1><pre>'.$conn->connect_error.'</pre>');
}
$conn->set_charset(DB_CHARSET);
