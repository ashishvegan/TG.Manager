<?php
/**
 * TG 3.0 by AshishVegan - Main Application Router & Controller
 * Developed by Ashish Vegan
 */

require_once __DIR__ . '/config.php';

// Route Routing
$route = isset($_GET['route']) ? trim($_GET['route'], '/') : '';
$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
if (empty($action) && isset($_POST['action'])) {
    $action = $_POST['action'];
}
if (empty($action) && isset($_GET['action'])) {
    $action = $_GET['action'];
}

// Dynamic Settings
$appName = get_setting('app_name', 'TG 3.0 by AshishVegan');
$footerText = get_setting('footer_text', 'Developed by Ashish Vegan');
$googleClientId = get_setting('google_client_id', '');
$googleClientSecret = get_setting('google_client_secret', '');
$adminEmail = get_setting('admin_email', 'ashishlabade@sbjit.edu.in');
$enableWhitelist = get_setting('enable_whitelist', '1');
$whitelistEmails = get_setting('student_whitelist_emails', '');

// Database Backup Logic
function perform_db_backup() {
    $todayBackupName = 'db_backup_' . date('Y-m-d') . '.sqlite';
    $backupPath = BACKUPS_DIR . '/' . $todayBackupName;
    if (copy(DB_PATH, $backupPath)) {
        return $todayBackupName;
    }
    return false;
}

// Handle Form & AJAX Actions
if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($action)) {
    // 1. Test Login Action (when test_mode = true)
    if ($action === 'test-login' && $test_mode) {
        $type = isset($_POST['login_type']) ? $_POST['login_type'] : 'student';
        if ($type === 'admin') {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$adminEmail]);
            $user = $stmt->fetch();
            if (!$user) {
                $stmt = $pdo->prepare("INSERT INTO users (email, role, student_name, login_count, last_login_at, created_at) VALUES (?, 'admin', 'Ashish Vegan Admin', 1, datetime('now'), datetime('now'))");
                $stmt->execute([$adminEmail]);
                $user_id = $pdo->lastInsertId();
            } else {
                $user_id = $user['id'];
                $pdo->prepare("UPDATE users SET login_count = COALESCE(login_count, 0) + 1, last_login_at = datetime('now') WHERE id = ?")->execute([$user_id]);
            }
            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_role'] = 'admin';
            $_SESSION['user_email'] = $adminEmail;
            
            // Set Remember Me Cookie
            $token = generate_token(32);
            $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$token, $user_id]);
            setcookie('tg_remember', $token, time() + (30 * 86400), '/');

            header("Location: /admin");
            exit;
        } else {
            // Test Student Login
            $testEmail = 'student.test@tg.ashishvegan.com';
            if (!is_email_whitelisted($testEmail)) {
                $_SESSION['error'] = "Access Denied: Email '{$testEmail}' is not in the student whitelist.";
                header("Location: /login");
                exit;
            }

            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
            $stmt->execute([$testEmail]);
            $user = $stmt->fetch();
            if (!$user) {
                $stmt = $pdo->prepare("INSERT INTO users (email, role, student_name, student_calling_no, student_whatsapp_no, parents_name, parents_whatsapp, parents_calling_no, current_address, permanent_address, login_count, last_login_at, created_at) 
                    VALUES (?, 'student', 'Demo Student', '9876543210', '9876543210', 'Demo Parent', '9876543211', '9876543211', 'Nagpur, Maharashtra', 'Nagpur, Maharashtra', 1, datetime('now'), datetime('now'))");
                $stmt->execute([$testEmail]);
                $user_id = $pdo->lastInsertId();
            } else {
                $user_id = $user['id'];
                $pdo->prepare("UPDATE users SET login_count = COALESCE(login_count, 0) + 1, last_login_at = datetime('now') WHERE id = ?")->execute([$user_id]);
            }
            $_SESSION['user_id'] = $user_id;
            $_SESSION['user_role'] = 'student';
            $_SESSION['user_email'] = $testEmail;

            // Set Remember Me Cookie
            $token = generate_token(32);
            $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$token, $user_id]);
            setcookie('tg_remember', $token, time() + (30 * 86400), '/');

            header("Location: /dashboard");
            exit;
        }
    }

    // 2. Profile Update Action
    if ($action === 'update-profile') {
        require_login();
        $user = current_user();
        $targetUserId = (is_admin() && isset($_POST['user_id'])) ? intval($_POST['user_id']) : $user['id'];

        $studentName = sanitize(isset($_POST['student_name']) ? $_POST['student_name'] : '');
        $usnNo = strtoupper(sanitize(isset($_POST['usn_no']) ? $_POST['usn_no'] : ''));
        $semester = sanitize(isset($_POST['semester']) ? $_POST['semester'] : '');
        $currentSection = strtoupper(sanitize(isset($_POST['current_section']) ? $_POST['current_section'] : ''));
        $studentCallingNo = sanitize(isset($_POST['student_calling_no']) ? $_POST['student_calling_no'] : '');
        $studentWhatsappNo = sanitize(isset($_POST['student_whatsapp_no']) ? $_POST['student_whatsapp_no'] : '');
        $parentsName = sanitize(isset($_POST['parents_name']) ? $_POST['parents_name'] : '');
        $parentsWhatsapp = sanitize(isset($_POST['parents_whatsapp']) ? $_POST['parents_whatsapp'] : '');
        $parentsCallingNo = sanitize(isset($_POST['parents_calling_no']) ? $_POST['parents_calling_no'] : '');
        $parentsEmail = sanitize(isset($_POST['parents_email']) ? $_POST['parents_email'] : '');
        $currentAddress = sanitize(isset($_POST['current_address']) ? $_POST['current_address'] : '');
        $permanentAddress = sanitize(isset($_POST['permanent_address']) ? $_POST['permanent_address'] : '');
        $bloodGroup = sanitize(isset($_POST['blood_group']) ? $_POST['blood_group'] : '');

        // Validation for mandatory fields
        if (empty($studentName) || empty($usnNo) || empty($semester) || empty($currentSection) || empty($studentCallingNo) || empty($studentWhatsappNo) || empty($parentsName) || empty($parentsWhatsapp) || empty($parentsCallingNo) || empty($currentAddress) || empty($permanentAddress)) {
            $_SESSION['error'] = 'Please fill in all mandatory fields (*).';
            $ref = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '/dashboard';
            header("Location: " . $ref);
            exit;
        }

        // Photo Upload Handler
        $profilePhotoPath = null;
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                $filename = 'profile_' . $targetUserId . '_' . time() . '.' . $ext;
                $dest = UPLOADS_DIR . '/' . $filename;
                if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $dest)) {
                    $profilePhotoPath = '/uploads/' . $filename;
                }
            }
        }

        if ($profilePhotoPath) {
            $stmt = $pdo->prepare("UPDATE users SET student_name=?, usn_no=?, semester=?, current_section=?, student_calling_no=?, student_whatsapp_no=?, parents_name=?, parents_whatsapp=?, parents_calling_no=?, parents_email=?, current_address=?, permanent_address=?, blood_group=?, profile_photo=?, updated_at=datetime('now') WHERE id=?");
            $stmt->execute([$studentName, $usnNo, $semester, $currentSection, $studentCallingNo, $studentWhatsappNo, $parentsName, $parentsWhatsapp, $parentsCallingNo, $parentsEmail, $currentAddress, $permanentAddress, $bloodGroup, $profilePhotoPath, $targetUserId]);
        } else {
            $stmt = $pdo->prepare("UPDATE users SET student_name=?, usn_no=?, semester=?, current_section=?, student_calling_no=?, student_whatsapp_no=?, parents_name=?, parents_whatsapp=?, parents_calling_no=?, parents_email=?, current_address=?, permanent_address=?, blood_group=?, updated_at=datetime('now') WHERE id=?");
            $stmt->execute([$studentName, $usnNo, $semester, $currentSection, $studentCallingNo, $studentWhatsappNo, $parentsName, $parentsWhatsapp, $parentsCallingNo, $parentsEmail, $currentAddress, $permanentAddress, $bloodGroup, $targetUserId]);
        }

        $_SESSION['success'] = 'Profile updated successfully!';
        $ref = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '/dashboard';
        header("Location: " . $ref);
        exit;
    }

    // 3. Document Upload Action
    if ($action === 'upload-document') {
        require_login();
        $user = current_user();
        $documentName = sanitize(isset($_POST['document_name']) ? $_POST['document_name'] : '');

        if (empty($documentName) || !isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
            $_SESSION['error'] = 'Please provide Document Name and a valid file.';
            $ref = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '/dashboard';
            header("Location: " . $ref);
            exit;
        }

        $file = $_FILES['document_file'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $filename = 'doc_' . $user['id'] . '_' . time() . '_' . rand(100, 999) . '.' . $ext;
        $dest = UPLOADS_DIR . '/' . $filename;

        if (move_uploaded_file($file['tmp_name'], $dest)) {
            $stmt = $pdo->prepare("INSERT INTO documents (user_id, document_name, file_path, file_type, file_size, created_at) VALUES (?, ?, ?, ?, ?, datetime('now'))");
            $stmt->execute([$user['id'], $documentName, '/uploads/' . $filename, $ext, $file['size']]);
            $_SESSION['success'] = 'Document uploaded successfully!';
        } else {
            $_SESSION['error'] = 'Failed to upload document file.';
        }

        $ref = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '/dashboard';
        header("Location: " . $ref);
        exit;
    }

    // 4. Delete Document Action
    if ($action === 'delete-document') {
        require_login();
        $user = current_user();
        $docId = intval(isset($_POST['doc_id']) ? $_POST['doc_id'] : 0);

        if (is_admin()) {
            $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = ?");
            $stmt->execute([$docId]);
        } else {
            $stmt = $pdo->prepare("SELECT * FROM documents WHERE id = ? AND user_id = ?");
            $stmt->execute([$docId, $user['id']]);
        }

        $doc = $stmt->fetch();
        if ($doc) {
            $realPath = APP_DIR . $doc['file_path'];
            if (file_exists($realPath)) {
                @unlink($realPath);
            }
            $delStmt = $pdo->prepare("DELETE FROM documents WHERE id = ?");
            $delStmt->execute([$docId]);
            $_SESSION['success'] = 'Document deleted successfully.';
        }

        $ref = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : '/dashboard';
        header("Location: " . $ref);
        exit;
    }

    // Admin-Only Actions
    if (is_admin()) {
        // 5. Dismiss Unassigned RFID Card Action
        if ($action === 'dismiss-unassigned-rfid') {
            $rfidTag = strtoupper(sanitize(isset($_POST['rfid_tag']) ? $_POST['rfid_tag'] : ''));
            if (!empty($rfidTag)) {
                $del = $pdo->prepare("DELETE FROM unassigned_rfid WHERE UPPER(rfid_tag) = ?");
                $del->execute([$rfidTag]);
                $_SESSION['success'] = 'Unassigned RFID card dismissed.';
            }
            header("Location: /admin");
            exit;
        }

        // 6. Trash Student (Soft Delete) Action
        if ($action === 'trash-student') {
            $userId = intval(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
            if ($userId > 0) {
                $stmt = $pdo->prepare("UPDATE users SET is_trashed = 1 WHERE id = ? AND role = 'student'");
                $stmt->execute([$userId]);
                $_SESSION['success'] = 'Student moved to Trash Bin.';
            }
            header("Location: /admin");
            exit;
        }

        // 7. Restore Student from Trash Action
        if ($action === 'restore-student') {
            $userId = intval(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
            if ($userId > 0) {
                $stmt = $pdo->prepare("UPDATE users SET is_trashed = 0 WHERE id = ? AND role = 'student'");
                $stmt->execute([$userId]);
                $_SESSION['success'] = 'Student restored from Trash Bin.';
            }
            header("Location: /admin");
            exit;
        }

        // 8. Permanent Delete Student Action
        if ($action === 'permanent-delete-student') {
            $userId = intval(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
            if ($userId > 0) {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'student'");
                $stmt->execute([$userId]);
                $_SESSION['success'] = 'Student permanently deleted.';
            }
            header("Location: /admin");
            exit;
        }

        // 9. Assign RFID Action
        if ($action === 'assign-rfid') {
            $userId = intval(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
            $rfidCode = strtoupper(sanitize(isset($_POST['rfid_code']) ? $_POST['rfid_code'] : ''));

            if ($userId > 0 && !empty($rfidCode)) {
                $stmt = $pdo->prepare("UPDATE users SET rfid_code = ? WHERE id = ?");
                $stmt->execute([$rfidCode, $userId]);

                // Clear from unassigned table if present
                $del = $pdo->prepare("DELETE FROM unassigned_rfid WHERE UPPER(rfid_tag) = ?");
                $del->execute([$rfidCode]);

                $_SESSION['success'] = 'RFID Code assigned successfully!';
            }
            header("Location: /admin");
            exit;
        }

        // 10. Create Diary Action (Single, Selected Students, or All)
        if ($action === 'create-diary') {
            $targetType = isset($_POST['target_type']) ? $_POST['target_type'] : 'single'; // 'single', 'selected', 'all'
            $selectedUsers = isset($_POST['student_ids']) ? $_POST['student_ids'] : [];
            $singleUserId = intval(isset($_POST['user_id']) ? $_POST['user_id'] : 0);
            $diaryTitle = sanitize(isset($_POST['title']) ? $_POST['title'] : 'Diary Note');
            $diaryContent = sanitize(isset($_POST['content']) ? $_POST['content'] : '');
            $entryDate = isset($_POST['entry_date']) ? $_POST['entry_date'] : date('Y-m-d');
            $entryTime = date('H:i:s');

            // Diary File Attachment if present
            $filePath = null;
            if (isset($_FILES['diary_file']) && $_FILES['diary_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['diary_file']['name'], PATHINFO_EXTENSION));
                $filename = 'diary_' . time() . '_' . rand(100, 999) . '.' . $ext;
                if (move_uploaded_file($_FILES['diary_file']['tmp_name'], UPLOADS_DIR . '/' . $filename)) {
                    $filePath = '/uploads/' . $filename;
                }
            }

            $userList = [];
            if ($targetType === 'all') {
                $stmt = $pdo->query("SELECT id FROM users WHERE role = 'student' AND (is_trashed = 0 OR is_trashed IS NULL)");
                $userList = $stmt->fetchAll(PDO::FETCH_COLUMN);
            } elseif ($targetType === 'selected') {
                $userList = array_map('intval', (array)$selectedUsers);
            } else {
                if ($singleUserId > 0) $userList = [$singleUserId];
            }

            $insStmt = $pdo->prepare("INSERT INTO diaries (user_id, entry_date, entry_time, title, content, file_path, is_rfid_scan, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, ?, datetime('now'))");

            $adminUser = current_user();
            foreach ($userList as $uId) {
                $insStmt->execute([$uId, $entryDate, $entryTime, $diaryTitle, $diaryContent, $filePath, $adminUser['id']]);
            }

            $_SESSION['success'] = 'Diary entry saved for ' . count($userList) . ' student(s)!';
            header("Location: /admin");
            exit;
        }

        // 11. Update Diary Entry Action (Admin)
        if ($action === 'update-diary') {
            $diaryId = intval(isset($_POST['diary_id']) ? $_POST['diary_id'] : 0);
            $title = sanitize(isset($_POST['title']) ? $_POST['title'] : 'Diary Note');
            $content = sanitize(isset($_POST['content']) ? $_POST['content'] : '');

            if ($diaryId > 0) {
                $upd = $pdo->prepare("UPDATE diaries SET title = ?, content = ? WHERE id = ?");
                $upd->execute([$title, $content, $diaryId]);

                if (isset($_FILES['diary_file']) && $_FILES['diary_file']['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($_FILES['diary_file']['name'], PATHINFO_EXTENSION));
                    $filename = 'diary_' . time() . '_' . rand(100, 999) . '.' . $ext;
                    if (move_uploaded_file($_FILES['diary_file']['tmp_name'], UPLOADS_DIR . '/' . $filename)) {
                        $pdo->prepare("UPDATE diaries SET file_path = ? WHERE id = ?")->execute(['/uploads/' . $filename, $diaryId]);
                    }
                }
                $_SESSION['success'] = 'Diary entry updated successfully!';
            }
            header("Location: /admin");
            exit;
        }

        // 12. Delete Diary Action
        if ($action === 'delete-diary') {
            $diaryId = intval(isset($_POST['diary_id']) ? $_POST['diary_id'] : 0);
            $stmt = $pdo->prepare("DELETE FROM diaries WHERE id = ?");
            $stmt->execute([$diaryId]);
            $_SESSION['success'] = 'Diary entry deleted.';
            header("Location: /admin");
            exit;
        }

        // 13. Update App Settings
        if ($action === 'update-settings') {
            set_setting('app_name', sanitize(isset($_POST['app_name']) ? $_POST['app_name'] : 'TG 3.0 by AshishVegan'));
            set_setting('footer_text', sanitize(isset($_POST['footer_text']) ? $_POST['footer_text'] : 'Developed by Ashish Vegan'));
            set_setting('google_client_id', sanitize(isset($_POST['google_client_id']) ? $_POST['google_client_id'] : ''));
            set_setting('google_client_secret', sanitize(isset($_POST['google_client_secret']) ? $_POST['google_client_secret'] : ''));
            set_setting('admin_email', sanitize(isset($_POST['admin_email']) ? $_POST['admin_email'] : 'ashishlabade@sbjit.edu.in'));
            set_setting('enable_whitelist', isset($_POST['enable_whitelist']) ? '1' : '0');
            set_setting('student_whitelist_emails', sanitize(isset($_POST['student_whitelist_emails']) ? $_POST['student_whitelist_emails'] : ''));

            $_SESSION['success'] = 'Application settings updated successfully!';
            header("Location: /admin");
            exit;
        }

        // 14. Database Backup Action
        if ($action === 'backup-db') {
            $backupFile = perform_db_backup();
            if ($backupFile) {
                $_SESSION['success'] = "Database backed up successfully! File: {$backupFile}";
            } else {
                $_SESSION['error'] = "Failed to create database backup.";
            }
            header("Location: /admin");
            exit;
        }

        // 15. Database Restore Action
        if ($action === 'restore-db') {
            if (isset($_FILES['restore_file']) && $_FILES['restore_file']['error'] === UPLOAD_ERR_OK) {
                $tmpName = $_FILES['restore_file']['tmp_name'];
                // Create safety backup first
                perform_db_backup();
                if (copy($tmpName, DB_PATH)) {
                    $_SESSION['success'] = 'Database restored successfully!';
                } else {
                    $_SESSION['error'] = 'Failed to overwrite database with uploaded backup file.';
                }
            } else {
                $_SESSION['error'] = 'Please upload a valid SQLite database file.';
            }
            header("Location: /admin");
            exit;
        }
    }
}

// Handle Logout
if ($route === 'logout') {
    session_destroy();
    setcookie('tg_remember', '', time() - 3600, '/');
    header("Location: /login");
    exit;
}

// Handle Google OAuth Callback
if ($route === 'oauth-callback') {
    if (isset($_GET['code'])) {
        $code = $_GET['code'];
        // Exchange code for access token via Google API
        $tokenUrl = 'https://oauth2.googleapis.com/token';
        $redirectUri = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . "/oauth-callback";
        
        $postFields = [
            'code' => $code,
            'client_id' => $googleClientId,
            'client_secret' => $googleClientSecret,
            'redirect_uri' => $redirectUri,
            'grant_type' => 'authorization_code'
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $tokenUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $response = curl_exec($ch);
        curl_close($ch);

        $tokenData = json_decode($response, true);
        if (isset($tokenData['access_token'])) {
            // Fetch User Profile
            $userinfoUrl = 'https://www.googleapis.com/oauth2/v2/userinfo?access_token=' . $tokenData['access_token'];
            $userInfoJson = file_get_contents($userinfoUrl);
            $userInfo = json_decode($userInfoJson, true);

            if (isset($userInfo['email'])) {
                $email = strtolower($userInfo['email']);
                $role = (strtolower($email) === strtolower($adminEmail)) ? 'admin' : 'student';

                if ($role === 'student' && !is_email_whitelisted($email)) {
                    $_SESSION['error'] = "Access Denied: Your email ({$email}) is not in the authorized student whitelist. Please contact Admin.";
                    header("Location: /login");
                    exit;
                }

                $googleId = isset($userInfo['id']) ? $userInfo['id'] : null;
                $name = isset($userInfo['name']) ? $userInfo['name'] : '';
                $picture = isset($userInfo['picture']) ? $userInfo['picture'] : null;

                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if (!$user) {
                    $ins = $pdo->prepare("INSERT INTO users (google_id, email, role, student_name, profile_photo, login_count, last_login_at, created_at) VALUES (?, ?, ?, ?, ?, 1, datetime('now'), datetime('now'))");
                    $ins->execute([$googleId, $email, $role, $name, $picture]);
                    $userId = $pdo->lastInsertId();
                } else {
                    $userId = $user['id'];
                    $upd = $pdo->prepare("UPDATE users SET google_id = ?, profile_photo = COALESCE(profile_photo, ?), role = ?, is_trashed = 0, login_count = COALESCE(login_count, 0) + 1, last_login_at = datetime('now') WHERE id = ?");
                    $upd->execute([$googleId, $picture, $role, $userId]);
                }

                $_SESSION['user_id'] = $userId;
                $_SESSION['user_role'] = $role;
                $_SESSION['user_email'] = $email;

                // Set Remember Me token
                $token = generate_token(32);
                $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?")->execute([$token, $userId]);
                setcookie('tg_remember', $token, time() + (30 * 86400), '/');

                header("Location: " . ($role === 'admin' ? '/admin' : '/dashboard'));
                exit;
            }
        }
    }
    header("Location: /login");
    exit;
}

// Enforce Routing
if (empty($route)) {
    if (is_logged_in()) {
        header("Location: " . (is_admin() ? '/admin' : '/dashboard'));
    } else {
        header("Location: /login");
    }
    exit;
}

if (($route === 'dashboard' || $route === 'admin') && !is_logged_in()) {
    header("Location: /login");
    exit;
}

if ($route === 'admin' && !is_admin()) {
    header("Location: /dashboard");
    exit;
}

// Current User State
$currentUser = current_user();

// Render HTML Pages
?>
<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= sanitize($appName) ?></title>
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
            theme: {
                extend: {
                    colors: {
                        brand: {
                            50: '#eef2ff',
                            500: '#6366f1',
                            600: '#4f46e5',
                            700: '#4338ca',
                        }
                    }
                }
            }
        }
    </script>
    <link rel="stylesheet" href="/assets/css/style.css">
    <script src="/assets/js/app.js" defer></script>
</head>
<body class="bg-slate-900 text-slate-100 min-h-screen flex flex-col antialiased selection:bg-purple-500 selection:text-white">

    <!-- Header Navigation -->
    <header class="sticky top-0 z-40 backdrop-blur-xl bg-slate-900/80 border-b border-slate-800/80 transition-colors">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
            <!-- App Logo / Title -->
            <div class="flex items-center space-x-3">
                <div class="w-10 h-10 rounded-2xl grad-bg-primary flex items-center justify-center shadow-lg shadow-indigo-500/25 transform hover:scale-105 transition-transform">
                    <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 10V3L4 14h7v7l9-11h-7z"></path>
                    </svg>
                </div>
                <div>
                    <h1 class="text-lg font-bold grad-text-primary tracking-wide"><?= sanitize($appName) ?></h1>
                    <p class="text-[11px] font-extrabold tracking-wider uppercase font-mono mt-0.5">
                        <span class="grad-text-ashish">ASHISH</span> <span class="grad-text-vegan">VEGAN</span>
                    </p>
                </div>
            </div>

            <!-- Right Controls & Profile -->
            <div class="flex items-center space-x-3">
                <?php if (is_logged_in()): ?>
                    <!-- Navigation Pills for Desktop -->
                    <div class="hidden md:flex items-center space-x-2">
                        <?php if (is_admin()): ?>
                            <a href="/admin" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold <?= $route === 'admin' ? 'grad-bg-primary text-white shadow-md' : 'text-slate-300 hover:bg-slate-800' ?>">Admin Panel</a>
                        <?php endif; ?>
                        <a href="/dashboard" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold <?= $route === 'dashboard' ? 'grad-bg-primary text-white shadow-md' : 'text-slate-300 hover:bg-slate-800' ?>">My Profile & Diary</a>
                    </div>

                    <!-- Profile Photo Avatar -->
                    <div class="flex items-center space-x-2">
                        <img src="<?= !empty($currentUser['profile_photo']) ? sanitize($currentUser['profile_photo']) : 'https://api.dicebear.com/7.x/bottts/svg?seed=' . urlencode($currentUser['email']) ?>" 
                             alt="Avatar" 
                             class="w-9 h-9 rounded-full object-cover ring-2 ring-purple-500/50 shadow-md">
                        <a href="/logout" title="Logout" class="p-2 rounded-xl bg-red-500/10 hover:bg-red-500/20 text-red-400 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path>
                            </svg>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Global Toast Alert Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <script>document.addEventListener('DOMContentLoaded', () => showToast("<?= addslashes($_SESSION['success']) ?>", "success"));</script>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <script>document.addEventListener('DOMContentLoaded', () => showToast("<?= addslashes($_SESSION['error']) ?>", "error"));</script>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- Main Dynamic Content Body -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 pb-24 md:pb-12 animate-fade-in">
        <?php if ($route === 'login'): ?>
            <!-- LOGIN PAGE -->
            <div class="max-w-md mx-auto my-8 sm:my-16">
                <div class="grad-bg-card-dark glass-border-dark rounded-3xl p-8 shadow-2xl relative overflow-hidden">
                    <div class="absolute -right-12 -top-12 w-40 h-40 bg-purple-600/20 rounded-full blur-3xl pointer-events-none"></div>
                    <div class="absolute -left-12 -bottom-12 w-40 h-40 bg-pink-600/20 rounded-full blur-3xl pointer-events-none"></div>
                    
                    <div class="text-center mb-8">
                        <div class="w-16 h-16 rounded-3xl grad-bg-primary mx-auto flex items-center justify-center shadow-xl shadow-purple-500/30 mb-4 transform hover:rotate-6 transition-transform">
                            <svg class="w-9 h-9 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 11c0 3.517-1.009 6.799-2.753 9.571m-3.44-2.04l.054-.09A13.916 13.916 0 008 11a4 4 0 118 0c0 1.017-.07 2.019-.203 3m-2.118 6.844A21.88 21.88 0 0015.171 17m3.839 1.132c.645-2.266.99-4.659.99-7.132A8 8 0 008 4.07M3 15.364c.64-1.319 1-2.8 1-4.364 0-1.457-.39-2.823-1.07-4"></path>
                            </svg>
                        </div>
                        <h2 class="text-2xl font-extrabold text-white tracking-tight">Welcome to <?= sanitize($appName) ?></h2>
                        <p class="text-xs text-slate-400 mt-2">Sign in using your official Google Account to access your profile & diary</p>
                    </div>

                    <?php if (!empty($googleClientId)): ?>
                        <?php 
                            $redirectUri = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http") . "://" . $_SERVER['HTTP_HOST'] . "/oauth-callback";
                            $authUrl = "https://accounts.google.com/o/oauth2/v2/auth?" . http_build_query([
                                'client_id' => $googleClientId,
                                'redirect_uri' => $redirectUri,
                                'response_type' => 'code',
                                'scope' => 'email profile',
                                'access_type' => 'online',
                                'prompt' => 'select_account'
                            ]);
                        ?>
                        <a href="<?= $authUrl ?>" class="w-full py-3.5 px-4 rounded-2xl bg-white text-slate-900 font-bold flex items-center justify-center space-x-3 shadow-lg hover:shadow-xl transition-all duration-200 group">
                            <svg class="w-5 h-5" viewBox="0 0 24 24">
                                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                            </svg>
                            <span>Sign in with Google</span>
                        </a>
                    <?php else: ?>
                        <div class="bg-amber-500/10 border border-amber-500/20 rounded-2xl p-4 text-center">
                            <p class="text-xs text-amber-300">Google OAuth Client ID is not configured yet. Please configure it in Admin Settings.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($route === 'dashboard'): ?>
            <!-- STUDENT DASHBOARD -->
            <div class="space-y-6">
                <!-- Welcome Banner -->
                <div class="grad-bg-primary rounded-3xl p-6 sm:p-8 text-white shadow-xl relative overflow-hidden flex flex-col md:flex-row items-center justify-between gap-6">
                    <div class="flex items-center space-x-5">
                        <img src="<?= !empty($currentUser['profile_photo']) ? sanitize($currentUser['profile_photo']) : 'https://api.dicebear.com/7.x/bottts/svg?seed=' . urlencode($currentUser['email']) ?>" 
                             class="w-20 h-20 sm:w-24 sm:h-24 rounded-2xl object-cover ring-4 ring-white/30 shadow-2xl">
                        <div>
                            <span class="px-3 py-1 rounded-full bg-white/20 text-white text-xs font-semibold backdrop-blur-md">Student Dashboard</span>
                            <h2 class="text-2xl sm:text-3xl font-extrabold mt-2 text-white"><?= sanitize(isset($currentUser['student_name']) ? $currentUser['student_name'] : 'Student Profile') ?></h2>
                            <p class="text-xs sm:text-sm text-indigo-100 mt-1"><?= sanitize($currentUser['email']) ?></p>
                            <div class="mt-2 flex flex-wrap gap-2 items-center">
                                <?php if (!empty($currentUser['rfid_code'])): ?>
                                    <span class="bg-black/20 px-3 py-1 rounded-lg text-xs font-mono text-white">RFID: <?= sanitize($currentUser['rfid_code']) ?></span>
                                <?php endif; ?>
                                <span class="bg-emerald-500/30 border border-emerald-400/30 px-3 py-1 rounded-lg text-xs font-bold text-emerald-200">
                                    ⚡ <?= intval(isset($currentUser['login_count']) ? $currentUser['login_count'] : 1) ?> Logins
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-3">
                        <button onclick="openModal('modalEditProfile')" class="px-4 py-2.5 rounded-xl bg-white text-indigo-900 hover:bg-slate-100 font-bold text-xs shadow-lg transition-all flex items-center space-x-2">
                            <svg class="w-4 h-4 text-indigo-900" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                            <span>Edit Profile</span>
                        </button>
                        <button onclick="openModal('modalAddDocument')" class="px-4 py-2.5 rounded-xl bg-indigo-900/50 hover:bg-indigo-900/70 border border-white/20 text-white font-bold text-xs shadow-lg transition-all flex items-center space-x-2">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            <span>+ Add Document</span>
                        </button>
                    </div>
                </div>

                <!-- Grid Layout for Documents & Profile Info -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Left 2 Columns: Documents Card Section -->
                    <div class="lg:col-span-2 space-y-6">
                        <div class="grad-bg-card-dark glass-border-dark rounded-3xl p-6 shadow-xl">
                            <div class="flex items-center justify-between mb-6">
                                <div>
                                    <h3 class="text-lg font-bold text-white flex items-center space-x-2">
                                        <svg class="w-5 h-5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                        <span>My Uploaded Documents</span>
                                    </h3>
                                    <p class="text-xs text-slate-400">View, preview and manage your official documents</p>
                                </div>
                                <button onclick="openModal('modalAddDocument')" class="p-2 rounded-xl grad-bg-primary text-white hover:opacity-90 transition-opacity">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                                </button>
                            </div>

                            <?php
                                $stmtDocs = $pdo->prepare("SELECT * FROM documents WHERE user_id = ? ORDER BY id DESC");
                                $stmtDocs->execute([$currentUser['id']]);
                                $docs = $stmtDocs->fetchAll();
                            ?>

                            <?php if (count($docs) > 0): ?>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <?php foreach ($docs as $doc): ?>
                                        <div class="p-4 rounded-2xl bg-slate-800/60 border border-slate-700/50 hover:border-purple-500/40 transition-all flex flex-col justify-between space-y-3 group">
                                            <div class="flex items-start justify-between">
                                                <div class="flex items-center space-x-3">
                                                    <div class="w-10 h-10 rounded-xl grad-bg-emerald flex items-center justify-center text-white font-bold uppercase text-xs">
                                                        <?= sanitize(substr($doc['file_type'], 0, 3)) ?>
                                                    </div>
                                                    <div>
                                                        <h4 class="text-sm font-semibold text-slate-200 group-hover:text-purple-300 transition-colors line-clamp-1"><?= sanitize($doc['document_name']) ?></h4>
                                                        <p class="text-[11px] text-slate-400"><?= format_datetime($doc['created_at']) ?></p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="flex items-center space-x-2 pt-2 border-t border-slate-700/40">
                                                <a href="<?= sanitize($doc['file_path']) ?>" target="_blank" class="flex-1 py-1.5 px-3 rounded-xl bg-slate-700/50 hover:bg-slate-700 text-xs text-center text-slate-200 font-medium transition-colors">
                                                    Preview / Download
                                                </a>
                                                <form method="POST" action="?action=delete-document" onsubmit="return confirm('Delete this document?');">
                                                    <input type="hidden" name="action" value="delete-document">
                                                    <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
                                                    <button type="submit" class="p-1.5 rounded-xl bg-red-500/10 hover:bg-red-500/20 text-red-400">
                                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-10 bg-slate-800/30 rounded-2xl border border-dashed border-slate-700">
                                    <svg class="w-12 h-12 text-slate-500 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                                    <p class="text-xs text-slate-400">No documents uploaded yet.</p>
                                    <button onclick="openModal('modalAddDocument')" class="mt-3 px-4 py-2 rounded-xl grad-bg-primary text-white text-xs font-semibold">Upload First Document</button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Read-Only Diary Section for Student -->
                        <div class="grad-bg-card-dark glass-border-dark rounded-3xl p-6 shadow-xl">
                            <h3 class="text-lg font-bold text-white mb-4 flex items-center space-x-2">
                                <svg class="w-5 h-5 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                <span>My Teacher / Scan Diary Timeline</span>
                            </h3>

                            <?php
                                $stmtDiaries = $pdo->prepare("SELECT * FROM diaries WHERE user_id = ? ORDER BY entry_date DESC, entry_time DESC");
                                $stmtDiaries->execute([$currentUser['id']]);
                                $diaries = $stmtDiaries->fetchAll();
                            ?>

                            <?php if (count($diaries) > 0): ?>
                                <div class="relative border-l-2 border-slate-700 ml-4 space-y-6">
                                    <?php foreach ($diaries as $d): ?>
                                        <div class="relative pl-6">
                                            <span class="absolute -left-[9px] top-1 w-4 h-4 rounded-full <?= $d['is_rfid_scan'] ? 'bg-emerald-500 ring-4 ring-emerald-500/20' : 'bg-purple-500 ring-4 ring-purple-500/20' ?>"></span>
                                            <div class="p-4 rounded-2xl bg-slate-800/50 border border-slate-700/40 space-y-2">
                                                <div class="flex items-center justify-between">
                                                    <h4 class="text-sm font-bold text-slate-200"><?= sanitize(isset($d['title']) ? $d['title'] : 'Scan / Diary Note') ?></h4>
                                                    <span class="text-[11px] font-mono text-purple-400 bg-purple-500/10 px-2.5 py-0.5 rounded-full border border-purple-500/20">
                                                        <?= format_date($d['entry_date']) ?> • <?= format_time($d['entry_time']) ?>
                                                    </span>
                                                </div>
                                                <p class="text-xs text-slate-300 mt-2 leading-relaxed whitespace-pre-line"><?= sanitize($d['content']) ?></p>
                                                <?php if (!empty($d['file_path'])): ?>
                                                    <div class="mt-3">
                                                        <a href="<?= sanitize($d['file_path']) ?>" target="_blank" class="inline-flex items-center space-x-2 text-xs text-indigo-400 hover:text-indigo-300 font-medium">
                                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"></path></svg>
                                                            <span>View Attached File</span>
                                                        </a>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <p class="text-xs text-slate-400 italic">No diary entries recorded for you yet.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Right 1 Column: Profile Info Summary Card -->
                    <div class="space-y-6">
                        <div class="grad-bg-card-dark glass-border-dark rounded-3xl p-6 shadow-xl space-y-4">
                            <h3 class="text-md font-bold text-white border-b border-slate-800 pb-3 flex items-center justify-between">
                                <span>Profile Information</span>
                                <span class="text-[10px] text-purple-400 uppercase font-mono">* Mandatory</span>
                            </h3>

                            <div class="space-y-3 text-xs">
                                <div>
                                    <span class="text-slate-400 block font-medium">Student Name*</span>
                                    <span class="text-slate-200 font-semibold"><?= sanitize(isset($currentUser['student_name']) ? $currentUser['student_name'] : 'Not set') ?></span>
                                </div>
                                <div class="grid grid-cols-3 gap-2 bg-slate-800/80 p-2.5 rounded-xl border border-slate-700/60">
                                    <div>
                                        <span class="text-slate-400 block font-medium">USN No.*</span>
                                        <span class="text-purple-300 font-bold font-mono"><?= sanitize(isset($currentUser['usn_no']) ? $currentUser['usn_no'] : '-') ?></span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block font-medium">Semester*</span>
                                        <span class="text-indigo-300 font-bold"><?= sanitize(isset($currentUser['semester']) ? $currentUser['semester'] : '-') ?></span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block font-medium">Section*</span>
                                        <span class="text-emerald-300 font-bold"><?= sanitize(isset($currentUser['current_section']) ? $currentUser['current_section'] : '-') ?></span>
                                    </div>
                                </div>
                                <div>
                                    <span class="text-slate-400 block font-medium">Student Email (Hardcoded)</span>
                                    <span class="text-slate-200 font-semibold font-mono"><?= sanitize($currentUser['email']) ?></span>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <span class="text-slate-400 block font-medium">Calling No.*</span>
                                        <span class="text-slate-200 font-semibold"><?= sanitize(isset($currentUser['student_calling_no']) ? $currentUser['student_calling_no'] : '-') ?></span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block font-medium">WhatsApp No.*</span>
                                        <span class="text-slate-200 font-semibold"><?= sanitize(isset($currentUser['student_whatsapp_no']) ? $currentUser['student_whatsapp_no'] : '-') ?></span>
                                    </div>
                                </div>
                                <div class="border-t border-slate-800 pt-3">
                                    <span class="text-slate-400 block font-medium">Parents Name*</span>
                                    <span class="text-slate-200 font-semibold"><?= sanitize(isset($currentUser['parents_name']) ? $currentUser['parents_name'] : '-') ?></span>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <span class="text-slate-400 block font-medium">Parents Calling*</span>
                                        <span class="text-slate-200 font-semibold"><?= sanitize(isset($currentUser['parents_calling_no']) ? $currentUser['parents_calling_no'] : '-') ?></span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block font-medium">Parents WhatsApp*</span>
                                        <span class="text-slate-200 font-semibold"><?= sanitize(isset($currentUser['parents_whatsapp']) ? $currentUser['parents_whatsapp'] : '-') ?></span>
                                    </div>
                                </div>
                                <div>
                                    <span class="text-slate-400 block font-medium">Parents Email</span>
                                    <span class="text-slate-200 font-semibold"><?= sanitize(isset($currentUser['parents_email']) ? $currentUser['parents_email'] : '-') ?></span>
                                </div>
                                <div class="border-t border-slate-800 pt-3">
                                    <span class="text-slate-400 block font-medium">Current Address*</span>
                                    <span class="text-slate-200"><?= sanitize(isset($currentUser['current_address']) ? $currentUser['current_address'] : '-') ?></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block font-medium">Permanent Address*</span>
                                    <span class="text-slate-200"><?= sanitize(isset($currentUser['permanent_address']) ? $currentUser['permanent_address'] : '-') ?></span>
                                </div>
                                <div>
                                    <span class="text-slate-400 block font-medium">Blood Group</span>
                                    <span class="text-purple-300 font-bold"><?= sanitize(isset($currentUser['blood_group']) ? $currentUser['blood_group'] : '-') ?></span>
                                </div>
                            </div>

                            <button onclick="openModal('modalEditProfile')" class="w-full py-2.5 rounded-xl grad-bg-primary text-white font-bold text-xs shadow-md mt-4">
                                Edit Profile Details
                            </button>
                        </div>
                    </div>
                </div>
            </div>

        <?php elseif ($route === 'admin'): ?>
            <!-- ADMIN PANEL -->
            <div class="space-y-8">
                <!-- Admin Header Banner -->
                <div class="grad-bg-dark glass-border-dark rounded-3xl p-6 sm:p-8 shadow-2xl flex flex-col md:flex-row items-center justify-between gap-6 border-l-4 border-purple-500">
                    <div>
                        <span class="px-3 py-1 rounded-full grad-bg-amber text-white text-[11px] font-bold tracking-wider uppercase shadow-md">Admin Portal</span>
                        <h2 class="text-2xl sm:text-3xl font-extrabold text-white mt-2">TG 3.0 Management Dashboard</h2>
                        <p class="text-xs sm:text-sm text-slate-300 mt-1">Logged in as <span class="text-purple-300 font-mono"><?= sanitize($currentUser['email']) ?></span></p>
                    </div>

                    <?php
                        $trashedCount = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND is_trashed = 1")->fetchColumn();
                        $totalDiariesCount = $pdo->query("SELECT COUNT(*) FROM diaries")->fetchColumn();
                    ?>
                    <div class="flex flex-wrap gap-2">
                        <button onclick="openModal('modalAllDiaries')" class="px-4 py-2.5 rounded-xl grad-bg-primary text-white text-xs font-bold shadow-lg hover:opacity-90 flex items-center space-x-2">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                            <span>Diaries History (<?= $totalDiariesCount ?>)</span>
                        </button>
                        <button onclick="openModal('modalBulkDiary')" class="px-4 py-2.5 rounded-xl grad-bg-emerald text-white text-xs font-bold shadow-lg hover:opacity-90 flex items-center space-x-2">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                            <span>Write Bulk Diary</span>
                        </button>
                        <button onclick="openModal('modalTrashBin')" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-xs font-bold shadow-lg flex items-center space-x-2">
                            <svg class="w-4 h-4 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            <span>Trash Bin (<?= $trashedCount ?>)</span>
                        </button>
                        <button onclick="openModal('modalSettings')" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-xs font-bold shadow-lg flex items-center space-x-2">
                            <svg class="w-4 h-4 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path></svg>
                            <span>Settings</span>
                        </button>
                        <button onclick="openModal('modalBackupRestore')" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-xs font-bold shadow-lg flex items-center space-x-2">
                            <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"></path></svg>
                            <span>Backup & Restore DB</span>
                        </button>
                    </div>
                </div>

                <!-- Unassigned Scans Queue (If any ESP card was scanned without student) -->
                <?php
                    $unassigned = $pdo->query("SELECT * FROM unassigned_rfid ORDER BY scanned_at DESC")->fetchAll();
                ?>
                <?php if (count($unassigned) > 0): ?>
                    <div class="grad-bg-card-dark glass-border-dark rounded-3xl p-6 border-l-4 border-amber-500">
                        <div class="flex items-center justify-between mb-4">
                            <h3 class="text-sm font-bold text-amber-300 flex items-center space-x-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"></path></svg>
                                <span>Recent Unassigned Scanned Cards (ESP8266 Live)</span>
                            </h3>
                            <span class="text-xs text-slate-400">Assign or Dismiss scanned cards</span>
                        </div>
                        <div class="flex flex-wrap gap-3">
                            <?php foreach ($unassigned as $u): ?>
                                <div class="p-3 rounded-2xl bg-slate-800 border border-slate-700 flex items-center space-x-3">
                                    <div>
                                        <span class="text-xs font-mono font-bold text-white block"><?= sanitize($u['rfid_tag']) ?></span>
                                        <span class="text-[10px] text-slate-400"><?= format_datetime($u['scanned_at']) ?></span>
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        <button onclick="openAssignModal('<?= sanitize($u['rfid_tag']) ?>')" class="px-3 py-1 rounded-xl grad-bg-primary text-white text-xs font-semibold shadow-md">
                                            Assign
                                        </button>
                                        <form method="POST" action="?action=dismiss-unassigned-rfid" class="inline">
                                            <input type="hidden" name="action" value="dismiss-unassigned-rfid">
                                            <input type="hidden" name="rfid_tag" value="<?= sanitize($u['rfid_tag']) ?>">
                                            <button type="submit" class="px-2.5 py-1 rounded-xl bg-red-500/20 hover:bg-red-500/30 text-red-400 text-xs font-semibold">
                                                Dismiss
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Active Student Directory with Search, Sorting by Activity, & Ranking -->
                <div class="grad-bg-card-dark glass-border-dark rounded-3xl p-6 shadow-xl">
                    <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4 mb-6 pb-4 border-b border-slate-800">
                        <div>
                            <h3 class="text-lg font-bold text-white flex items-center space-x-2">
                                <svg class="w-5 h-5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                                <span>Active Student Directory</span>
                            </h3>
                            <p class="text-xs text-slate-400">Sorted by Activity (Most Recently Active / Logged In First)</p>
                        </div>

                        <!-- Live Search Bar -->
                        <div class="w-full md:w-80 relative">
                            <input type="text" id="adminStudentSearch" onkeyup="filterAdminStudents()" placeholder="🔍 Search name, email, phone, parent, RFID..." class="w-full pl-4 pr-4 py-2.5 rounded-2xl bg-slate-800 border border-slate-700 text-white text-xs placeholder-slate-400 focus:outline-none focus:border-purple-500 transition-colors shadow-inner">
                        </div>
                    </div>

                    <?php
                        // Sort Students by Last Login / Activity First
                        $students = $pdo->query("SELECT * FROM users WHERE role = 'student' AND (is_trashed = 0 OR is_trashed IS NULL) ORDER BY COALESCE(last_login_at, created_at) DESC, login_count DESC, id DESC")->fetchAll();
                    ?>

                    <?php if (count($students) > 0): ?>
                        <div id="studentCardsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                            <?php 
                                $rankCounter = 1;
                                foreach ($students as $st): 
                            ?>
                                <?php
                                    $stDocs = $pdo->prepare("SELECT * FROM documents WHERE user_id = ?");
                                    $stDocs->execute([$st['id']]);
                                    $stDocsCount = $stDocs->rowCount();

                                    $stDiaries = $pdo->prepare("SELECT * FROM diaries WHERE user_id = ? ORDER BY entry_date DESC, entry_time DESC");
                                    $stDiaries->execute([$st['id']]);
                                    $stDiariesList = $stDiaries->fetchAll();
                                    $stDiariesCount = count($stDiariesList);

                                    $searchStr = strtolower(sanitize(
                                        (isset($st['student_name']) ? $st['student_name'] : '') . ' ' . 
                                        (isset($st['usn_no']) ? $st['usn_no'] : '') . ' ' . 
                                        (isset($st['semester']) ? $st['semester'] : '') . ' ' . 
                                        (isset($st['current_section']) ? $st['current_section'] : '') . ' ' . 
                                        $st['email'] . ' ' . 
                                        (isset($st['student_calling_no']) ? $st['student_calling_no'] : '') . ' ' . 
                                        (isset($st['parents_name']) ? $st['parents_name'] : '') . ' ' . 
                                        (isset($st['rfid_code']) ? $st['rfid_code'] : '')
                                    ));

                                    $loginCount = intval(isset($st['login_count']) ? $st['login_count'] : 0);
                                ?>
                                <div class="student-card-item rounded-3xl bg-slate-800/60 border border-slate-700/60 hover:border-purple-500/50 transition-all p-5 flex flex-col justify-between space-y-4" data-search="<?= $searchStr ?>">
                                    
                                    <!-- Activity & Ranking Header Badge -->
                                    <div class="flex items-center justify-between border-b border-slate-700/60 pb-3">
                                        <div class="flex items-center space-x-2">
                                            <span class="px-2.5 py-0.5 rounded-xl grad-bg-primary text-white text-[11px] font-extrabold shadow-md">
                                                #<?= $rankCounter ?> Rank
                                            </span>
                                            <span class="text-[10px] text-slate-400">
                                                Last: <?= !empty($st['last_login_at']) ? format_datetime($st['last_login_at']) : 'Never' ?>
                                            </span>
                                        </div>
                                        
                                        <!-- Prominent Large-Font Login Counter -->
                                        <div class="text-right">
                                            <span class="text-xl font-black grad-text-ashish leading-none block">
                                                <?= $loginCount ?>
                                            </span>
                                            <span class="text-[9px] uppercase tracking-wider font-extrabold text-slate-400">Logins</span>
                                        </div>
                                    </div>

                                    <div class="flex items-start space-x-4">
                                        <img src="<?= !empty($st['profile_photo']) ? sanitize($st['profile_photo']) : 'https://api.dicebear.com/7.x/bottts/svg?seed=' . urlencode($st['email']) ?>" 
                                             class="w-14 h-14 rounded-2xl object-cover ring-2 ring-purple-500/40">
                                        <div class="flex-1 min-w-0">
                                            <h4 class="text-sm font-bold text-white truncate"><?= sanitize(isset($st['student_name']) ? $st['student_name'] : 'Unnamed Student') ?></h4>
                                            <p class="text-xs text-slate-400 truncate"><?= sanitize($st['email']) ?></p>
                                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                                <span class="px-2 py-0.5 rounded-md bg-purple-500/20 text-purple-300 font-mono text-[10px] font-bold">
                                                    USN: <?= sanitize(isset($st['usn_no']) ? $st['usn_no'] : 'N/A') ?>
                                                </span>
                                                <span class="px-2 py-0.5 rounded-md bg-indigo-500/20 text-indigo-300 text-[10px] font-bold">
                                                    Sem <?= sanitize(isset($st['semester']) ? $st['semester'] : '-') ?> • Sec <?= sanitize(isset($st['current_section']) ? $st['current_section'] : '-') ?>
                                                </span>
                                                <?php if (!empty($st['rfid_code'])): ?>
                                                    <span class="px-2 py-0.5 rounded-md bg-emerald-500/20 text-emerald-300 font-mono text-[10px]">
                                                        RFID: <?= sanitize($st['rfid_code']) ?>
                                                    </span>
                                                <?php endif; ?>
                                                <span class="text-[10px] text-slate-400"><?= $stDocsCount ?> doc(s)</span>
                                                <span class="text-[10px] text-purple-400 font-bold"><?= $stDiariesCount ?> diary</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="space-y-1 text-xs text-slate-300 border-t border-slate-700/50 pt-3">
                                        <p><span class="text-slate-400">Phone:</span> <?= sanitize(isset($st['student_calling_no']) ? $st['student_calling_no'] : '-') ?></p>
                                        <p><span class="text-slate-400">Parent:</span> <?= sanitize(isset($st['parents_name']) ? $st['parents_name'] : '-') ?> (<?= sanitize(isset($st['parents_calling_no']) ? $st['parents_calling_no'] : '-') ?>)</p>
                                    </div>

                                    <!-- Action Buttons -->
                                    <div class="grid grid-cols-5 gap-1 pt-2 border-t border-slate-700/50">
                                        <button onclick='editStudentProfile(<?= json_encode($st) ?>)' class="py-1.5 px-1 rounded-xl bg-slate-700/60 hover:bg-slate-700 text-[10px] text-white font-semibold text-center">
                                            Edit
                                        </button>
                                        <button onclick='openStudentDocs(<?= json_encode($st) ?>, <?= json_encode($stDocs->fetchAll()) ?>)' class="py-1.5 px-1 rounded-xl bg-purple-500/20 hover:bg-purple-500/30 text-purple-300 text-[10px] font-semibold text-center">
                                            Docs
                                        </button>
                                        <button onclick='viewStudentDiaries(<?= json_encode($st) ?>, <?= json_encode($stDiariesList) ?>)' class="py-1.5 px-1 rounded-xl bg-indigo-500/20 hover:bg-indigo-500/30 text-indigo-300 text-[10px] font-semibold text-center">
                                            Diaries
                                        </button>
                                        <button onclick='openWriteDiary(<?= $st['id'] ?>, "<?= addslashes(isset($st['student_name']) ? $st['student_name'] : '') ?>")' class="py-1.5 px-1 rounded-xl grad-bg-emerald text-white text-[10px] font-semibold text-center">
                                            +Write
                                        </button>
                                        <form method="POST" action="?action=trash-student" onsubmit="return confirm('Move student to Trash Bin?');" class="inline">
                                            <input type="hidden" name="action" value="trash-student">
                                            <input type="hidden" name="user_id" value="<?= $st['id'] ?>">
                                            <button type="submit" title="Move to Trash" class="w-full py-1.5 px-1 rounded-xl bg-red-500/10 hover:bg-red-500/20 text-red-400 text-[10px] font-semibold text-center">
                                                Trash
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php 
                                $rankCounter++;
                                endforeach; 
                            ?>
                        </div>
                    <?php else: ?>
                        <p class="text-xs text-slate-400 italic">No active students in directory.</p>
                    <?php endif; ?>
                </div>
            </div>

        <?php endif; ?>
    </main>

    <!-- App Footer -->
    <footer class="mt-auto border-t border-slate-800 bg-slate-900/90 py-6 text-center text-xs text-slate-400">
        <div class="max-w-7xl mx-auto px-4 flex items-center justify-center">
            <p><span class="font-bold grad-text-primary"><?= sanitize($appName) ?></span> • <?= sanitize($footerText) ?></p>
        </div>
    </footer>

    <!-- MODALS SECTION -->

    <!-- 1. Modal: Edit Student Profile -->
    <div id="modalEditProfile" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalEditProfile')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-4" id="modalEditProfileTitle">Manage Profile Details</h3>

            <form method="POST" action="?action=update-profile" enctype="multipart/form-data" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="update-profile">
                <input type="hidden" name="user_id" id="edit_user_id" value="<?= $currentUser['id'] ?>">

                <!-- Photo Upload -->
                <div class="flex items-center space-x-4">
                    <img id="edit_photo_preview" src="<?= !empty($currentUser['profile_photo']) ? sanitize($currentUser['profile_photo']) : 'https://api.dicebear.com/7.x/bottts/svg?seed=user' ?>" class="w-16 h-16 rounded-2xl object-cover ring-2 ring-purple-500">
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Profile Photo*</label>
                        <input type="file" name="profile_photo" accept="image/*" onchange="previewImage(this, 'edit_photo_preview')" class="text-slate-400 text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">USN No.*</label>
                        <input type="text" name="usn_no" id="edit_usn_no" required placeholder="e.g. CS24001" value="<?= sanitize(isset($currentUser['usn_no']) ? $currentUser['usn_no'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white font-mono uppercase focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Semester*</label>
                        <input type="text" name="semester" id="edit_semester" required placeholder="e.g. 5" value="<?= sanitize(isset($currentUser['semester']) ? $currentUser['semester'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Current Section*</label>
                        <input type="text" name="current_section" id="edit_current_section" required placeholder="e.g. A" value="<?= sanitize(isset($currentUser['current_section']) ? $currentUser['current_section'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white font-bold uppercase focus:outline-none focus:border-purple-500">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Student Name*</label>
                        <input type="text" name="student_name" id="edit_student_name" required value="<?= sanitize(isset($currentUser['student_name']) ? $currentUser['student_name'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Student Email (Hardcoded)</label>
                        <input type="email" id="edit_student_email" readonly value="<?= sanitize(isset($currentUser['email']) ? $currentUser['email'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-slate-400 font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Student Calling No.*</label>
                        <input type="text" name="student_calling_no" id="edit_student_calling_no" required value="<?= sanitize(isset($currentUser['student_calling_no']) ? $currentUser['student_calling_no'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Student WhatsApp No.*</label>
                        <input type="text" name="student_whatsapp_no" id="edit_student_whatsapp_no" required value="<?= sanitize(isset($currentUser['student_whatsapp_no']) ? $currentUser['student_whatsapp_no'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Parents Name*</label>
                        <input type="text" name="parents_name" id="edit_parents_name" required value="<?= sanitize(isset($currentUser['parents_name']) ? $currentUser['parents_name'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Parents WhatsApp No.*</label>
                        <input type="text" name="parents_whatsapp" id="edit_parents_whatsapp" required value="<?= sanitize(isset($currentUser['parents_whatsapp']) ? $currentUser['parents_whatsapp'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Parents Calling No.*</label>
                        <input type="text" name="parents_calling_no" id="edit_parents_calling_no" required value="<?= sanitize(isset($currentUser['parents_calling_no']) ? $currentUser['parents_calling_no'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-200 mb-1">Parents Email</label>
                        <input type="email" name="parents_email" id="edit_parents_email" value="<?= sanitize(isset($currentUser['parents_email']) ? $currentUser['parents_email'] : '') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Current Address*</label>
                    <textarea name="current_address" id="edit_current_address" required rows="2" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500"><?= sanitize(isset($currentUser['current_address']) ? $currentUser['current_address'] : '') ?></textarea>
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Permanent Address*</label>
                    <textarea name="permanent_address" id="edit_permanent_address" required rows="2" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500"><?= sanitize(isset($currentUser['permanent_address']) ? $currentUser['permanent_address'] : '') ?></textarea>
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Blood Group</label>
                    <input type="text" name="blood_group" id="edit_blood_group" value="<?= sanitize(isset($currentUser['blood_group']) ? $currentUser['blood_group'] : '') ?>" placeholder="e.g. O+, A+" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                </div>

                <div class="pt-4 border-t border-slate-800 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalEditProfile')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl grad-bg-primary text-white font-bold shadow-md">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 2. Modal: Add Document -->
    <div id="modalAddDocument" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-md p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalAddDocument')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-4">+ Upload New Document</h3>

            <form method="POST" action="?action=upload-document" enctype="multipart/form-data" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="upload-document">
                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Document Name*</label>
                    <input type="text" name="document_name" required placeholder="e.g. Aadhar Card, Marksheet, Certificate" class="w-full px-3 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Select File*</label>
                    <input type="file" name="document_file" required class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-slate-300">
                </div>

                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalAddDocument')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl grad-bg-primary text-white font-bold shadow-md">Upload Document</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 3. Modal: Student Documents Card View (Admin) -->
    <div id="modalStudentDocs" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-3xl max-h-[85vh] overflow-y-auto p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalStudentDocs')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-2" id="docsModalStudentName">Student Documents</h3>
            <p class="text-xs text-slate-400 mb-6">Cards structure for student uploaded documents</p>

            <div id="docsCardsContainer" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Dynamically rendered via JS -->
            </div>
        </div>
    </div>

    <!-- 4. Modal: All Saved Diaries History with Pagination & Search (Admin) -->
    <div id="modalAllDiaries" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-4xl max-h-[90vh] overflow-y-auto p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalAllDiaries')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
                <div>
                    <h3 class="text-lg font-bold text-white flex items-center space-x-2">
                        <svg class="w-5 h-5 text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"></path></svg>
                        <span>All Saved Diaries & Scans History</span>
                    </h3>
                    <p class="text-xs text-slate-400">View, update, or delete diary entries for any student</p>
                </div>

                <!-- Live Search in Modal -->
                <div class="w-full sm:w-72">
                    <input type="text" id="diarySearchInput" onkeyup="filterDiariesHistory()" placeholder="🔍 Search title, student, text..." class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white text-xs placeholder-slate-400 focus:outline-none focus:border-purple-500">
                </div>
            </div>

            <?php
                $allDiaries = $pdo->query("SELECT d.*, u.student_name, u.email, u.profile_photo FROM diaries d JOIN users u ON d.user_id = u.id ORDER BY d.entry_date DESC, d.entry_time DESC")->fetchAll();
            ?>

            <!-- Diaries Paginated Container -->
            <div id="diariesPaginatedList" class="space-y-4">
                <!-- JS Paginated Output -->
            </div>

            <!-- Pagination Control Bar -->
            <div id="diariesPaginationControls" class="flex items-center justify-between border-t border-slate-800 pt-4 mt-6">
                <span class="text-xs text-slate-400 font-mono" id="diaryPageStats">Page 1 of 1</span>
                <div class="flex items-center space-x-2">
                    <button id="btnPrevDiaryPage" onclick="changeDiaryPage(-1)" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs text-white disabled:opacity-40 disabled:cursor-not-allowed">
                        &larr; Previous
                    </button>
                    <button id="btnNextDiaryPage" onclick="changeDiaryPage(1)" class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs text-white disabled:opacity-40 disabled:cursor-not-allowed">
                        Next &rarr;
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- 5. Modal: View Student Saved Diaries Timeline (Admin) -->
    <div id="modalStudentDiaryView" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-2xl max-h-[85vh] overflow-y-auto p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalStudentDiaryView')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-2" id="studentDiaryModalTitle">Student Diary History</h3>
            <p class="text-xs text-slate-400 mb-6">Saved diary notes and RFID scan logs for student</p>

            <div id="studentDiariesTimelineContainer" class="space-y-4">
                <!-- Dynamically rendered via JS -->
            </div>
        </div>
    </div>

    <!-- 6. Modal: Edit Existing Diary Entry (Admin) -->
    <div id="modalEditDiary" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-md p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalEditDiary')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-4">Edit / Insert Diary Text</h3>

            <form method="POST" action="?action=update-diary" enctype="multipart/form-data" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="update-diary">
                <input type="hidden" name="diary_id" id="edit_diary_id" value="">

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Title / Subject*</label>
                    <input type="text" name="title" id="edit_diary_title" required class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Diary Content / Notes*</label>
                    <textarea name="content" id="edit_diary_content" required rows="4" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500"></textarea>
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Attach / Update File (Optional)</label>
                    <input type="file" name="diary_file" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-slate-300">
                </div>

                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalEditDiary')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl grad-bg-primary text-white font-bold shadow-md">Update Entry</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 7. Modal: Trash Bin (Admin) -->
    <div id="modalTrashBin" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-2xl max-h-[85vh] overflow-y-auto p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalTrashBin')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-red-400 mb-2 flex items-center space-x-2">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                <span>Student Trash Bin</span>
            </h3>
            <p class="text-xs text-slate-400 mb-6">Restore trashed students or delete them permanently</p>

            <?php
                $trashedStudents = $pdo->query("SELECT * FROM users WHERE role = 'student' AND is_trashed = 1 ORDER BY id DESC")->fetchAll();
            ?>

            <?php if (count($trashedStudents) > 0): ?>
                <div class="space-y-3">
                    <?php foreach ($trashedStudents as $tSt): ?>
                        <div class="p-4 rounded-2xl bg-slate-800 border border-slate-700 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
                            <div class="flex items-center space-x-3">
                                <img src="<?= !empty($tSt['profile_photo']) ? sanitize($tSt['profile_photo']) : 'https://api.dicebear.com/7.x/bottts/svg?seed=' . urlencode($tSt['email']) ?>" class="w-10 h-10 rounded-xl object-cover">
                                <div>
                                    <h4 class="text-xs font-bold text-white"><?= sanitize(isset($tSt['student_name']) ? $tSt['student_name'] : $tSt['email']) ?></h4>
                                    <p class="text-[10px] text-slate-400 font-mono"><?= sanitize($tSt['email']) ?></p>
                                </div>
                            </div>

                            <div class="flex items-center space-x-2 w-full sm:w-auto">
                                <form method="POST" action="?action=restore-student" class="flex-1 sm:flex-none">
                                    <input type="hidden" name="action" value="restore-student">
                                    <input type="hidden" name="user_id" value="<?= $tSt['id'] ?>">
                                    <button type="submit" class="w-full sm:w-auto py-1.5 px-3 rounded-xl grad-bg-emerald text-white text-xs font-semibold shadow-md">
                                        Restore
                                    </button>
                                </form>
                                <form method="POST" action="?action=permanent-delete-student" onsubmit="return confirm('PERMANENT DELETE WARNING: This action cannot be undone! Delete student permanently?');" class="flex-1 sm:flex-none">
                                    <input type="hidden" name="action" value="permanent-delete-student">
                                    <input type="hidden" name="user_id" value="<?= $tSt['id'] ?>">
                                    <button type="submit" class="w-full sm:w-auto py-1.5 px-3 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold shadow-md">
                                        Delete Permanently
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-8 bg-slate-800/30 rounded-2xl border border-dashed border-slate-700">
                    <p class="text-xs text-slate-400 italic">Trash Bin is currently empty.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- 8. Modal: Write / Manage Diary (Single Student) -->
    <div id="modalWriteDiary" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-md p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalWriteDiary')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-4">Write Student Diary Note</h3>

            <form method="POST" action="?action=create-diary" enctype="multipart/form-data" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="create-diary">
                <input type="hidden" name="target_type" value="single">
                <input type="hidden" name="user_id" id="diary_user_id" value="">

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Student</label>
                    <input type="text" id="diary_student_name" readonly class="w-full px-3 py-2 rounded-xl bg-slate-900 border border-slate-800 text-purple-300 font-bold">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Entry Date</label>
                    <input type="date" name="entry_date" value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Diary Title / Subject</label>
                    <input type="text" name="title" required placeholder="e.g. Meeting Note, RFID Scan Follow-up" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Diary Note Text*</label>
                    <textarea name="content" required rows="4" placeholder="Enter detailed note..." class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500"></textarea>
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Attach File (Optional)</label>
                    <input type="file" name="diary_file" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-slate-300">
                </div>

                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalWriteDiary')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl grad-bg-emerald text-white font-bold shadow-md">Save Diary Entry</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 9. Modal: Write Bulk Diary (Selected / All Students) -->
    <div id="modalBulkDiary" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-xl max-h-[90vh] overflow-y-auto p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalBulkDiary')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-4">Write Bulk Diary Entry</h3>

            <form method="POST" action="?action=create-diary" enctype="multipart/form-data" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="create-diary">
                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Target Audience*</label>
                    <select name="target_type" id="bulk_target_type" onchange="toggleBulkStudentsList()" class="w-full px-3 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-white font-semibold">
                        <option value="all">All Active Registered Students</option>
                        <option value="selected">Selected Students (Checkboxes)</option>
                    </select>
                </div>

                <div id="bulk_students_checkboxes" class="hidden p-4 rounded-2xl bg-slate-900/80 border border-slate-800 max-h-48 overflow-y-auto space-y-2">
                    <div class="flex items-center justify-between border-b border-slate-800 pb-2 mb-2">
                        <span class="font-bold text-slate-300">Select Students</span>
                        <label class="flex items-center space-x-2 text-purple-400 cursor-pointer">
                            <input type="checkbox" onchange="toggleSelectAllStudents(this)">
                            <span>Select All</span>
                        </label>
                    </div>
                    <?php
                        $allStudents = $pdo->query("SELECT id, student_name, email FROM users WHERE role = 'student' AND (is_trashed = 0 OR is_trashed IS NULL)")->fetchAll();
                        foreach ($allStudents as $st):
                            $stDisplayName = isset($st['student_name']) && !empty($st['student_name']) ? $st['student_name'] : $st['email'];
                    ?>
                        <label class="flex items-center space-x-3 text-slate-300 hover:text-white cursor-pointer py-1">
                            <input type="checkbox" name="student_ids[]" value="<?= $st['id'] ?>" class="student-checkbox rounded bg-slate-800 border-slate-700">
                            <span><?= sanitize($stDisplayName) ?> (<?= sanitize($st['email']) ?>)</span>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Entry Date</label>
                    <input type="date" name="entry_date" value="<?= date('Y-m-d') ?>" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Diary Title*</label>
                    <input type="text" name="title" required placeholder="e.g. Announcement, General Notice" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Diary Content*</label>
                    <textarea name="content" required rows="4" placeholder="Enter message for students..." class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white focus:outline-none focus:border-purple-500"></textarea>
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Attach File (Optional)</label>
                    <input type="file" name="diary_file" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-slate-300">
                </div>

                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalBulkDiary')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl grad-bg-emerald text-white font-bold shadow-md">Publish Bulk Diary</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 10. Modal: App Settings -->
    <div id="modalSettings" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-lg max-h-[90vh] overflow-y-auto p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalSettings')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-4">Application Dynamic Settings</h3>

            <form method="POST" action="?action=update-settings" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="update-settings">
                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Application Name*</label>
                    <input type="text" name="app_name" value="<?= sanitize($appName) ?>" required class="w-full px-3 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-white font-semibold">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Footer Branding Text*</label>
                    <input type="text" name="footer_text" value="<?= sanitize($footerText) ?>" required class="w-full px-3 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-white">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Admin Email Address*</label>
                    <input type="email" name="admin_email" value="<?= sanitize($adminEmail) ?>" required class="w-full px-3 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-white font-mono">
                </div>

                <div class="border-t border-slate-800 pt-3 space-y-3">
                    <div class="flex items-center justify-between">
                        <label class="block font-semibold text-purple-400">Student Email Whitelist Protection</label>
                        <label class="flex items-center space-x-2 text-xs cursor-pointer">
                            <input type="checkbox" name="enable_whitelist" value="1" <?= get_setting('enable_whitelist', '1') === '1' ? 'checked' : '' ?> class="rounded bg-slate-800 border-slate-700 text-purple-600">
                            <span class="text-slate-300 font-medium">Enable Whitelist</span>
                        </label>
                    </div>
                    <p class="text-[11px] text-slate-400">Only students whose emails are listed below will be allowed to log in (One email per line).</p>
                    <textarea name="student_whitelist_emails" rows="4" placeholder="student1@email.com&#10;student2@email.com" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white font-mono text-xs focus:outline-none focus:border-purple-500"><?= sanitize(get_setting('student_whitelist_emails', '')) ?></textarea>
                </div>

                <div class="border-t border-slate-800 pt-3">
                    <label class="block font-semibold text-purple-400 mb-1">Google OAuth Client ID</label>
                    <input type="text" name="google_client_id" value="<?= sanitize($googleClientId) ?>" placeholder="xxxx.apps.googleusercontent.com" class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white font-mono">
                </div>

                <div>
                    <label class="block font-semibold text-purple-400 mb-1">Google OAuth Client Secret</label>
                    <input type="password" name="google_client_secret" value="<?= sanitize($googleClientSecret) ?>" placeholder="Client secret..." class="w-full px-3 py-2 rounded-xl bg-slate-800 border border-slate-700 text-white font-mono">
                </div>

                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalSettings')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl grad-bg-primary text-white font-bold shadow-md">Save Settings</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 11. Modal: Backup & Restore DB -->
    <div id="modalBackupRestore" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-md p-6 shadow-2xl animate-pop-up relative space-y-6">
            <button onclick="closeModal('modalBackupRestore')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white">Database Backup & Restore</h3>

            <!-- Backup Section -->
            <div class="p-4 rounded-2xl bg-slate-800/80 border border-slate-700 space-y-3">
                <div class="flex items-center justify-between">
                    <h4 class="text-xs font-bold text-emerald-400 uppercase tracking-wider">Download / Save Server Backup</h4>
                </div>
                <p class="text-[11px] text-slate-400">Clicking backup will save a daily SQLite copy on server. Multiple clicks in a day overwrite the single file for that day.</p>
                <form method="POST" action="?action=backup-db">
                    <input type="hidden" name="action" value="backup-db">
                    <button type="submit" class="w-full py-2.5 px-4 rounded-xl grad-bg-emerald text-white text-xs font-bold shadow-md flex items-center justify-center space-x-2">
                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4"></path></svg>
                        <span>Backup Database Now</span>
                    </button>
                </form>
            </div>

            <!-- Restore Section -->
            <div class="p-4 rounded-2xl bg-slate-800/80 border border-slate-700 space-y-3">
                <h4 class="text-xs font-bold text-amber-400 uppercase tracking-wider">Restore Database</h4>
                <p class="text-[11px] text-slate-400">Upload a valid .sqlite database file to restore database state.</p>
                <form method="POST" action="?action=restore-db" enctype="multipart/form-data" onsubmit="return confirm('WARNING: Restoring will replace the current database! Continue?');">
                    <input type="hidden" name="action" value="restore-db">
                    <input type="file" name="restore_file" accept=".sqlite,.db" required class="w-full text-xs text-slate-300 mb-3">
                    <button type="submit" class="w-full py-2.5 px-4 rounded-xl grad-bg-amber text-white text-xs font-bold shadow-md flex items-center justify-center space-x-2">
                        <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                        <span>Restore Database</span>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- 12. Modal: Assign RFID (Admin) -->
    <div id="modalAssignRFID" class="hidden fixed inset-0 z-50 modal-backdrop items-center justify-center p-4">
        <div class="grad-bg-card-dark glass-border-dark rounded-3xl w-full max-w-md p-6 shadow-2xl animate-pop-up relative">
            <button onclick="closeModal('modalAssignRFID')" class="absolute top-5 right-5 text-slate-400 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
            </button>
            <h3 class="text-lg font-bold text-white mb-4">Assign RFID Code</h3>

            <form method="POST" action="?action=assign-rfid" class="space-y-4 text-xs">
                <input type="hidden" name="action" value="assign-rfid">
                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Scanned RFID Code*</label>
                    <input type="text" name="rfid_code" id="assign_rfid_code" required class="w-full px-3 py-2.5 rounded-xl bg-slate-900 border border-slate-800 text-purple-300 font-mono font-bold">
                </div>

                <div>
                    <label class="block font-semibold text-slate-200 mb-1">Select Student*</label>
                    <select name="user_id" required class="w-full px-3 py-2.5 rounded-xl bg-slate-800 border border-slate-700 text-white font-semibold">
                        <option value="">-- Choose Student --</option>
                        <?php
                            $stList = $pdo->query("SELECT id, student_name, email, rfid_code FROM users WHERE role = 'student' AND (is_trashed = 0 OR is_trashed IS NULL)")->fetchAll();
                            foreach ($stList as $st):
                                $stNameOption = isset($st['student_name']) && !empty($st['student_name']) ? $st['student_name'] : $st['email'];
                        ?>
                            <option value="<?= $st['id'] ?>"><?= sanitize($stNameOption) ?> (<?= sanitize($st['email']) ?>) <?= !empty($st['rfid_code']) ? '[Current: ' . $st['rfid_code'] . ']' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" onclick="closeModal('modalAssignRFID')" class="px-4 py-2 rounded-xl bg-slate-800 text-slate-300">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-xl grad-bg-primary text-white font-bold shadow-md">Assign RFID</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Front End Helpers & Dynamic Scripting -->
    <script>
        // Store All Diaries Data globally for client-side pagination
        window.rawDiariesData = <?= json_encode($allDiaries) ?>;
        window.filteredDiariesData = window.rawDiariesData;
        window.currentDiaryPage = 1;
        window.diariesPerPage = 10;

        document.addEventListener('DOMContentLoaded', () => {
            renderDiariesPage(1);
        });

        // 1. Live Filter Admin Active Student Cards
        function filterAdminStudents() {
            const query = document.getElementById('adminStudentSearch').value.toLowerCase().trim();
            const cards = document.querySelectorAll('.student-card-item');
            
            cards.forEach(card => {
                const searchVal = card.getAttribute('data-search') || '';
                if (searchVal.includes(query)) {
                    card.classList.remove('hidden');
                } else {
                    card.classList.add('hidden');
                }
            });
        }

        // 2. Diaries History Pagination & Search Logic
        function filterDiariesHistory() {
            const query = document.getElementById('diarySearchInput').value.toLowerCase().trim();
            if (!query) {
                window.filteredDiariesData = window.rawDiariesData;
            } else {
                window.filteredDiariesData = window.rawDiariesData.filter(d => {
                    const str = ((d.student_name || '') + ' ' + (d.email || '') + ' ' + (d.title || '') + ' ' + (d.content || '')).toLowerCase();
                    return str.includes(query);
                });
            }
            renderDiariesPage(1);
        }

        function changeDiaryPage(direction) {
            const totalPages = Math.ceil(window.filteredDiariesData.length / window.diariesPerPage) || 1;
            const newPage = window.currentDiaryPage + direction;
            if (newPage >= 1 && newPage <= totalPages) {
                renderDiariesPage(newPage);
            }
        }

        function renderDiariesPage(page) {
            window.currentDiaryPage = page;
            const container = document.getElementById('diariesPaginatedList');
            const data = window.filteredDiariesData;
            const totalPages = Math.ceil(data.length / window.diariesPerPage) || 1;

            const startIndex = (page - 1) * window.diariesPerPage;
            const pageData = data.slice(startIndex, startIndex + window.diariesPerPage);

            container.innerHTML = '';

            if (pageData.length > 0) {
                pageData.forEach(ad => {
                    const isRfid = ad.is_rfid_scan == 1;
                    const card = document.createElement('div');
                    card.className = "p-4 rounded-2xl bg-slate-800/80 border border-slate-700/80 space-y-3";
                    
                    const avatarSrc = ad.profile_photo ? ad.profile_photo : ('https://api.dicebear.com/7.x/bottts/svg?seed=' + encodeURIComponent(ad.email));
                    const studentName = ad.student_name ? ad.student_name : ad.email;

                    card.innerHTML = `
                        <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 border-b border-slate-700/60 pb-3">
                            <div class="flex items-center space-x-3">
                                <img src="${avatarSrc}" class="w-9 h-9 rounded-xl object-cover">
                                <div>
                                    <h4 class="text-xs font-bold text-white">${studentName}</h4>
                                    <p class="text-[10px] text-slate-400 font-mono">${ad.email}</p>
                                </div>
                            </div>
                            <div class="flex items-center space-x-2">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ${isRfid ? 'bg-emerald-500/20 text-emerald-300' : 'bg-purple-500/20 text-purple-300'}">
                                    ${isRfid ? 'RFID Card Scan' : 'Teacher Note'}
                                </span>
                                <span class="text-[11px] font-mono text-purple-400 bg-purple-500/10 px-2.5 py-0.5 rounded-full border border-purple-500/20">
                                    ${ad.entry_date} • ${ad.entry_time}
                                </span>
                            </div>
                        </div>

                        <div>
                            <h5 class="text-xs font-bold text-slate-200">${ad.title || 'Diary Entry'}</h5>
                            <p class="text-xs text-slate-300 mt-1 leading-relaxed whitespace-pre-line">${ad.content || ''}</p>
                            ${ad.file_path ? `<div class="mt-2"><a href="${ad.file_path}" target="_blank" class="inline-flex items-center space-x-1.5 text-xs text-indigo-400 hover:text-indigo-300 font-medium"><span>View Attached File</span></a></div>` : ''}
                        </div>

                        <div class="flex items-center justify-end space-x-2 pt-2 border-t border-slate-700/60">
                            <button onclick='editDiaryEntry(${JSON.stringify(ad)})' class="px-3 py-1 rounded-xl bg-slate-700 hover:bg-slate-600 text-xs text-white font-medium">
                                Edit / Insert Text
                            </button>
                            <form method="POST" action="?action=delete-diary" onsubmit="return confirm('Delete this diary entry?');" class="inline">
                                <input type="hidden" name="action" value="delete-diary">
                                <input type="hidden" name="diary_id" value="${ad.id}">
                                <button type="submit" class="px-3 py-1 rounded-xl bg-red-500/20 hover:bg-red-500/30 text-red-400 text-xs font-semibold">
                                    Delete
                                </button>
                            </form>
                        </div>
                    `;
                    container.appendChild(card);
                });
            } else {
                container.innerHTML = '<div class="text-center py-10 bg-slate-800/30 rounded-2xl border border-dashed border-slate-700"><p class="text-xs text-slate-400 italic">No diary entries found.</p></div>';
            }

            // Update Pagination UI Labels
            document.getElementById('diaryPageStats').innerText = `Page ${page} of ${totalPages} (${data.length} Total Entries)`;
            document.getElementById('btnPrevDiaryPage').disabled = (page <= 1);
            document.getElementById('btnNextDiaryPage').disabled = (page >= totalPages);
        }

        function editStudentProfile(user) {
            document.getElementById('edit_user_id').value = user.id;
            document.getElementById('edit_student_name').value = user.student_name || '';
            document.getElementById('edit_usn_no').value = user.usn_no || '';
            document.getElementById('edit_semester').value = user.semester || '';
            document.getElementById('edit_current_section').value = user.current_section || '';
            document.getElementById('edit_student_email').value = user.email || '';
            document.getElementById('edit_student_calling_no').value = user.student_calling_no || '';
            document.getElementById('edit_student_whatsapp_no').value = user.student_whatsapp_no || '';
            document.getElementById('edit_parents_name').value = user.parents_name || '';
            document.getElementById('edit_parents_whatsapp').value = user.parents_whatsapp || '';
            document.getElementById('edit_parents_calling_no').value = user.parents_calling_no || '';
            document.getElementById('edit_parents_email').value = user.parents_email || '';
            document.getElementById('edit_current_address').value = user.current_address || '';
            document.getElementById('edit_permanent_address').value = user.permanent_address || '';
            document.getElementById('edit_blood_group').value = user.blood_group || '';
            
            if (user.profile_photo) {
                document.getElementById('edit_photo_preview').src = user.profile_photo;
            }
            openModal('modalEditProfile');
        }

        function openWriteDiary(userId, name) {
            document.getElementById('diary_user_id').value = userId;
            document.getElementById('diary_student_name').value = name;
            openModal('modalWriteDiary');
        }

        function openAssignModal(tag) {
            document.getElementById('assign_rfid_code').value = tag;
            openModal('modalAssignRFID');
        }

        function toggleBulkStudentsList() {
            const select = document.getElementById('bulk_target_type');
            const box = document.getElementById('bulk_students_checkboxes');
            if (select.value === 'selected') {
                box.classList.remove('hidden');
            } else {
                box.classList.add('hidden');
            }
        }

        function openStudentDocs(student, docs) {
            document.getElementById('docsModalStudentName').innerText = (student.student_name || student.email) + " - Documents Cards";
            const container = document.getElementById('docsCardsContainer');
            container.innerHTML = '';

            if (docs && docs.length > 0) {
                docs.forEach(doc => {
                    const card = document.createElement('div');
                    card.className = "p-4 rounded-2xl bg-slate-800/80 border border-slate-700 flex flex-col justify-between space-y-3";
                    card.innerHTML = `
                        <div class="flex items-center space-x-3">
                            <div class="w-10 h-10 rounded-xl grad-bg-emerald flex items-center justify-center text-white font-bold uppercase text-xs">
                                ${(doc.file_type || 'doc').substring(0,3)}
                            </div>
                            <div>
                                <h4 class="text-xs font-bold text-white line-clamp-1">${doc.document_name}</h4>
                                <p class="text-[10px] text-slate-400">${doc.created_at || ''}</p>
                            </div>
                        </div>
                        <div class="flex items-center space-x-2 pt-2 border-t border-slate-700/60">
                            <a href="${doc.file_path}" target="_blank" class="flex-1 py-1.5 px-3 rounded-xl grad-bg-primary text-white text-xs font-semibold text-center">
                                Preview / Download
                            </a>
                        </div>
                    `;
                    container.appendChild(card);
                });
            } else {
                container.innerHTML = '<p class="text-xs text-slate-400 italic col-span-2 py-4">No documents uploaded by this student.</p>';
            }

            openModal('modalStudentDocs');
        }

        function viewStudentDiaries(student, diaries) {
            document.getElementById('studentDiaryModalTitle').innerText = (student.student_name || student.email) + " - Saved Diaries & Attendance";
            const container = document.getElementById('studentDiariesTimelineContainer');
            container.innerHTML = '';

            if (diaries && diaries.length > 0) {
                diaries.forEach(d => {
                    const isRfid = d.is_rfid_scan == 1;
                    const card = document.createElement('div');
                    card.className = "p-4 rounded-2xl bg-slate-800/80 border border-slate-700 space-y-2";
                    card.innerHTML = `
                        <div class="flex items-center justify-between">
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ${isRfid ? 'bg-emerald-500/20 text-emerald-300' : 'bg-purple-500/20 text-purple-300'}">
                                ${isRfid ? 'RFID Card Scan' : 'Teacher Note'}
                            </span>
                            <span class="text-[11px] font-mono text-purple-400">${d.entry_date} • ${d.entry_time}</span>
                        </div>
                        <h4 class="text-xs font-bold text-white">${d.title || 'Diary Note'}</h4>
                        <p class="text-xs text-slate-300 leading-relaxed whitespace-pre-line">${d.content || ''}</p>
                        ${d.file_path ? `<a href="${d.file_path}" target="_blank" class="inline-block text-xs text-indigo-400 hover:text-indigo-300 font-medium">View Attached File</a>` : ''}
                        <div class="flex items-center space-x-2 pt-2 border-t border-slate-700/60 justify-end">
                            <button onclick='editDiaryEntry(${JSON.stringify(d)})' class="px-3 py-1 rounded-xl bg-slate-700 hover:bg-slate-600 text-xs text-white">Edit / Insert Text</button>
                            <form method="POST" action="?action=delete-diary" onsubmit="return confirm('Delete this diary entry?');" class="inline">
                                <input type="hidden" name="action" value="delete-diary">
                                <input type="hidden" name="diary_id" value="${d.id}">
                                <button type="submit" class="px-3 py-1 rounded-xl bg-red-500/20 hover:bg-red-500/30 text-red-400 text-xs font-semibold">Delete</button>
                            </form>
                        </div>
                    `;
                    container.appendChild(card);
                });
            } else {
                container.innerHTML = '<p class="text-xs text-slate-400 italic py-4">No diary entries found for this student.</p>';
            }

            openModal('modalStudentDiaryView');
        }

        function editDiaryEntry(diary) {
            document.getElementById('edit_diary_id').value = diary.id;
            document.getElementById('edit_diary_title').value = diary.title || '';
            document.getElementById('edit_diary_content').value = diary.content || '';
            openModal('modalEditDiary');
        }
    </script>
</body>
</html>
