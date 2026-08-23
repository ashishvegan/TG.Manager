<?php
/**
 * Database connection and auto-migration
 */

try {
    $pdo = new PDO("sqlite:" . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Enable WAL mode for better concurrency in SQLite
    $pdo->exec("PRAGMA journal_mode = WAL;");
    $pdo->exec("PRAGMA foreign_keys = ON;");

    // 1. Settings Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        key TEXT PRIMARY KEY,
        value TEXT NOT NULL
    )");

    // Initialize Default Settings
    $defaultSettings = [
        'app_name' => 'TG 3.0 by AshishVegan',
        'footer_text' => 'Developed by Ashish Vegan',
        'google_client_id' => '',
        'google_client_secret' => '',
        'admin_email' => 'ashishlabade@sbjit.edu.in',
        'enable_whitelist' => '1',
        'student_whitelist_emails' => 'student.test@tg.ashishvegan.com'
    ];

    foreach ($defaultSettings as $key => $val) {
        $stmt = $pdo->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)");
        $stmt->execute([$key, $val]);
    }

    // 2. Users Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        google_id TEXT UNIQUE,
        email TEXT UNIQUE NOT NULL,
        role TEXT NOT NULL DEFAULT 'student',
        rfid_code TEXT UNIQUE,
        student_name TEXT,
        profile_photo TEXT,
        student_calling_no TEXT,
        student_whatsapp_no TEXT,
        parents_name TEXT,
        parents_whatsapp TEXT,
        parents_calling_no TEXT,
        parents_email TEXT,
        current_address TEXT,
        permanent_address TEXT,
        blood_group TEXT,
        remember_token TEXT,
        is_trashed INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    // Auto Migration: Add is_trashed, login_count, and last_login_at columns if users table was created earlier without them
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN is_trashed INTEGER DEFAULT 0;");
    } catch (PDOException $e) { }

    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN login_count INTEGER DEFAULT 0;");
    } catch (PDOException $e) { }

    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN last_login_at DATETIME;");
    } catch (PDOException $e) { }

    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN usn_no TEXT;");
    } catch (PDOException $e) { }

    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN semester TEXT;");
    } catch (PDOException $e) { }

    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN current_section TEXT;");
    } catch (PDOException $e) { }

    // Seed default Admin user if not existing
    $adminEmail = 'ashishlabade@sbjit.edu.in';
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
    $stmt->execute([$adminEmail]);
    if ($stmt->fetchColumn() == 0) {
        $stmtIns = $pdo->prepare("INSERT INTO users (email, role, student_name, created_at) VALUES (?, 'admin', 'Ashish Vegan Admin', datetime('now'))");
        $stmtIns->execute([$adminEmail]);
    }

    // 3. Documents Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS documents (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        document_name TEXT NOT NULL,
        file_path TEXT NOT NULL,
        file_type TEXT,
        file_size INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    // 4. Diaries / Scans Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS diaries (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        entry_date DATE NOT NULL,
        entry_time TIME NOT NULL,
        title TEXT,
        content TEXT,
        file_path TEXT,
        is_rfid_scan INTEGER DEFAULT 0,
        rfid_tag TEXT,
        created_by INTEGER,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    // 5. Unassigned RFID Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS unassigned_rfid (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        rfid_tag TEXT UNIQUE NOT NULL,
        scanned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        status TEXT DEFAULT 'pending'
    )");

} catch (PDOException $e) {
    die("Database Connection / Migration Failed: " . $e->getMessage());
}
