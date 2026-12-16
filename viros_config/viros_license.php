<?php
/**
 * iEMS - Software License & Expiry Guard
 * File: viros_config/viros_license.php
 */

if (!defined('VIROS_LICENSE_EXPIRY')) {
    // Valid through 2026-12-18 23:59:59 IST (2 days from 2026-12-16)
    define('VIROS_LICENSE_EXPIRY', '2026-12-31');
}

function viros_is_license_expired(?string $nowDate = null): bool
{
    if ($nowDate === null) {
        $dt = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
        $nowDate = $dt->format('Y-m-d');
    }
    return $nowDate > VIROS_LICENSE_EXPIRY;
}

function viros_enforce_license(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    if (!viros_is_license_expired()) {
        return;
    }

    if (!headers_sent()) {
        http_response_code(403);
    }

    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $isApi  = (strpos($script, '/viros_api/') !== false) || (stripos($accept, 'application/json') !== false);

    if ($isApi) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'status'          => false,
            'license_expired' => true,
            'expiry_date'     => VIROS_LICENSE_EXPIRY,
            'message'         => 'Software license expired on ' . VIROS_LICENSE_EXPIRY . '. Please contact your administrator.'
        ]);
        exit;
    }

    $expFormatted = date('d M Y', strtotime(VIROS_LICENSE_EXPIRY));
    echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>iEMS — License Expired</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        .card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            max-width: 440px;
            width: 100%;
            padding: 32px 28px;
            text-align: center;
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08);
        }
        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 56px;
            height: 56px;
            border-radius: 50%;
            background: #fee2e2;
            color: #dc2626;
            font-size: 26px;
            font-weight: 700;
            margin-bottom: 16px;
        }
        h1 { font-size: 20px; font-weight: 700; margin-bottom: 8px; color: #0f172a; }
        p { font-size: 14px; color: #475569; line-height: 1.55; margin-bottom: 14px; }
        .meta {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 13px;
            color: #334155;
        }
        .meta strong { color: #dc2626; }
    </style>
</head>
<body>
    <div class="card">
        <div class="badge">!</div>
        <h1>Software License Expired</h1>
        <p>Your iEMS application license has expired. Access to all modules and APIs has been locked.</p>
        <div class="meta">Expired After: <strong>' . htmlspecialchars($expFormatted, ENT_QUOTES, 'UTF-8') . '</strong><br>Please contact your system administrator to renew.</div>
    </div>
</body>
</html>';
    exit;
}

viros_enforce_license();
