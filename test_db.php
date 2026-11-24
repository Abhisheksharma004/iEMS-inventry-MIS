<?php
/**
 * Database Connection Test Page
 * URL: http://localhost/iEMS/test_db.php
 */

require_once 'viros_config/viros_db.php';

// Test query to fetch SQL Server version and server time
$versionQuery = "SELECT @@VERSION AS sql_version, GETDATE() AS server_time, DB_NAME() AS current_db";
$stmt = sqlsrv_query($conn, $versionQuery);

$db_info = null;
if ($stmt !== false) {
    $db_info = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Connection Test &mdash; iEMS</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: 'Plus Jakarta Sans', -apple-system, sans-serif;
        }
        body {
            background-color: #f8fafc;
            color: #1e293b;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .test-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.05);
            max-width: 520px;
            width: 100%;
            padding: 24px;
        }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            background-color: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
            margin-bottom: 16px;
        }
        .status-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #10b981;
        }
        h1 {
            font-size: 18px;
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 6px;
        }
        p.subtitle {
            font-size: 13px;
            color: #64748b;
            margin-bottom: 20px;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 12.5px;
            margin-bottom: 20px;
        }
        .info-table tr {
            border-bottom: 1px solid #f1f5f9;
        }
        .info-table tr:last-child {
            border-bottom: none;
        }
        .info-table td {
            padding: 10px 4px;
        }
        .info-table td.label {
            color: #64748b;
            font-weight: 500;
            width: 130px;
        }
        .info-table td.val {
            color: #0f172a;
            font-weight: 600;
            word-break: break-all;
        }
        .btn-back {
            display: inline-block;
            text-decoration: none;
            background: #0f172a;
            color: #ffffff;
            font-size: 12px;
            font-weight: 600;
            padding: 8px 16px;
            border-radius: 6px;
            transition: all 0.15s ease;
        }
        .btn-back:hover {
            background: #1e293b;
        }
    </style>
</head>
<body>

<div class="test-card">
    <div class="status-badge">
        <span class="status-dot"></span>
        MSSQL Connection Successful
    </div>

    <h1>Database Connected</h1>
    <p class="subtitle">iEMS is successfully communicating with Microsoft SQL Server.</p>

    <table class="info-table">
        <tr>
            <td class="label">Server Host</td>
            <td class="val"><?= htmlspecialchars($serverName) ?> : <?= htmlspecialchars($port) ?></td>
        </tr>
        <tr>
            <td class="label">Database Name</td>
            <td class="val"><?= htmlspecialchars($db_info['current_db'] ?? $connectionOptions['Database']) ?></td>
        </tr>
        <tr>
            <td class="label">Database User</td>
            <td class="val"><?= htmlspecialchars($connectionOptions['Uid']) ?></td>
        </tr>
        <tr>
            <td class="label">Server Time</td>
            <td class="val"><?= isset($db_info['server_time']) ? $db_info['server_time']->format('Y-m-d H:i:s') : 'N/A' ?></td>
        </tr>
        <tr>
            <td class="label">SQL Server Info</td>
            <td class="val" style="font-size: 11px; font-weight: 400; color: #64748b;">
                <?= htmlspecialchars(explode("\n", $db_info['sql_version'] ?? '')[0]) ?>
            </td>
        </tr>
    </table>

    <a href="dashboard.php" class="btn-back">&larr; Go to Dashboard</a>
</div>

</body>
</html>
