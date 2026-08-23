<?php
/**
 * ESP8266 RC522 API Endpoint
 * URL: http://tg.ashishvegan.com/api.php
 */

require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');

// Test Connection Endpoint
if (isset($_GET['test']) && $_GET['test'] == '1') {
    echo json_encode([
        'status' => 'online',
        'app' => get_setting('app_name', 'TG 3.0 by AshishVegan'),
        'timezone' => date_default_timezone_get(),
        'current_time' => date('Y-m-d H:i:s')
    ]);
    exit;
}

// Tag scan endpoint
$tag = isset($_GET['tag']) ? strtoupper(trim($_GET['tag'])) : '';

if (empty($tag)) {
    echo json_encode([
        'success' => false,
        'message' => 'No RFID Tag Provided',
        'student_name' => ''
    ]);
    exit;
}

// Lookup Student by RFID
$stmt = $pdo->prepare("SELECT * FROM users WHERE UPPER(rfid_code) = ?");
$stmt->execute([$tag]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

$currentDate = date('Y-m-d');
$currentTime = date('H:i:s');
$displayTime = date('H:i'); // 24-hr string for LCD parsing or 12-hr display

if ($student) {
    $studentName = !empty($student['student_name']) ? $student['student_name'] : $student['email'];

    // Check if already scanned today
    $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM diaries WHERE user_id = ? AND entry_date = ? AND is_rfid_scan = 1");
    $checkStmt->execute([$student['id'], $currentDate]);
    $alreadyScanned = ($checkStmt->fetchColumn() > 0);

    // Insert Scan Log in Diaries table
    $insStmt = $pdo->prepare("INSERT INTO diaries (user_id, entry_date, entry_time, title, content, is_rfid_scan, rfid_tag, created_at) VALUES (?, ?, ?, ?, ?, 1, ?, datetime('now'))");
    $insStmt->execute([
        $student['id'],
        $currentDate,
        $currentTime,
        'Card Scan Attendance',
        'Scanned RFID Card ' . $tag . ' at ' . format_time($currentTime),
        $tag
    ]);

    if ($alreadyScanned) {
        echo json_encode([
            'success' => false,
            'message' => 'Already Scanned Today',
            'student_name' => $studentName,
            'time' => $displayTime
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'message' => 'Success',
            'student_name' => $studentName,
            'time' => $displayTime
        ]);
    }

} else {
    // Unassigned Tag: Store in unassigned_rfid table for Admin to assign easily
    $insTag = $pdo->prepare("INSERT OR REPLACE INTO unassigned_rfid (rfid_tag, scanned_at, status) VALUES (?, datetime('now'), 'pending')");
    $insTag->execute([$tag]);

    echo json_encode([
        'success' => false,
        'message' => 'Student Not Found',
        'student_name' => ''
    ]);
}
