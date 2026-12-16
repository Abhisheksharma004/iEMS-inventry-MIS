<?php
/**
 * iEMS - MSSQL Server Database Connection
 * File: viros_config/viros_db.php
 */

require_once __DIR__ . '/viros_license.php';

// $serverName = "192.168.14.73";
$serverName = "MSI\SQLEXPRESS";
$port = 1433;

$connectionOptions = [
    "Database"               => "iEMS",
    "Uid"                    => "sa",
    // "PWD"                    => "NewViros##9141",
     "PWD"                    => "",
    "TrustServerCertificate" => true,
    "CharacterSet"           => "UTF-8",
    "LoginTimeout"           => 30,
    "ConnectRetryCount"      => 3
];

// Initial connection attempt
$conn = sqlsrv_connect($serverName, $connectionOptions);

// If first attempt fails, retry with explicit port
if ($conn === false) {
    $serverWithPort = $serverName . "," . $port;
    $conn = sqlsrv_connect($serverWithPort, $connectionOptions);
}

// Check final connection status
if ($conn === false) {
    die(print_r(sqlsrv_errors(), true));
}
?>