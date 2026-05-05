<?php
require_once 'config.php';

try {
    $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Auto-create site_visits table for analytics
    $pdo->exec("CREATE TABLE IF NOT EXISTS site_visits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip_address VARCHAR(45) NOT NULL,
        visit_date DATE NOT NULL,
        UNIQUE KEY unique_visit (ip_address, visit_date)
    )");

    // Global stats table for simple counters
    $pdo->exec("CREATE TABLE IF NOT EXISTS global_stats (
        stat_key VARCHAR(50) PRIMARY KEY,
        stat_value BIGINT DEFAULT 0
    )");
    $pdo->exec("INSERT IGNORE INTO global_stats (stat_key, stat_value) VALUES ('total_hits', 0)");

    // Increment total hits (the "dumb" counter)
    $pdo->exec("UPDATE global_stats SET stat_value = stat_value + 1 WHERE stat_key = 'total_hits'");

    // Track current unique visit
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $date = date('Y-m-d');
    try {
        $stmt = $pdo->prepare("INSERT IGNORE INTO site_visits (ip_address, visit_date) VALUES (?, ?)");
        $stmt->execute([$ip, $date]);
    } catch (PDOException $e) {}

    // WebRTC Signaling Table
    $pdo->exec("CREATE TABLE IF NOT EXISTS webrtc_signaling (
        id INT AUTO_INCREMENT PRIMARY KEY,
        sender_id INT NOT NULL,
        receiver_id INT NOT NULL,
        type VARCHAR(50) NOT NULL,
        data TEXT NOT NULL,
        is_read TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Group Calls Tables
    $pdo->exec("CREATE TABLE IF NOT EXISTS call_rooms (
        id VARCHAR(50) PRIMARY KEY,
        host_id INT NOT NULL,
        name VARCHAR(255) DEFAULT 'Group Call',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS call_participants (
        room_id VARCHAR(50) NOT NULL,
        user_id INT NOT NULL,
        last_ping TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (room_id, user_id)
    )");

    // Tournament Tables
    $pdo->exec("CREATE TABLE IF NOT EXISTS tournaments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        image VARCHAR(255) DEFAULT NULL,
        prize_pool VARCHAR(255) DEFAULT NULL,
        start_date VARCHAR(255) DEFAULT NULL,
        entry_fee VARCHAR(255) DEFAULT '0',
        duration VARCHAR(255) DEFAULT '1 месяц',
        is_internal TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS tournament_applications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tournament_id INT NOT NULL,
        user_id INT NOT NULL,
        team_name VARCHAR(255) NOT NULL,
        team_link VARCHAR(255) DEFAULT NULL,
        player1_faceit VARCHAR(255) NOT NULL,
        player2_faceit VARCHAR(255) NOT NULL,
        player3_faceit VARCHAR(255) NOT NULL,
        player4_faceit VARCHAR(255) NOT NULL,
        player5_faceit VARCHAR(255) NOT NULL,
        sub1_faceit VARCHAR(255) DEFAULT NULL,
        sub2_faceit VARCHAR(255) DEFAULT NULL,
        coach_faceit VARCHAR(255) DEFAULT NULL,
        status ENUM('pending', 'accepted', 'rejected') DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS tournament_participants (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tournament_id INT NOT NULL,
        team_name VARCHAR(255) NOT NULL,
        points INT DEFAULT 0,
        matches_played INT DEFAULT 0,
        wins INT DEFAULT 0,
        losses INT DEFAULT 0,
        logo VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    // Seed Elais League if not exists
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tournaments WHERE id = 1");
    $stmt->execute();
    if ($stmt->fetchColumn() == 0) {
        $pdo->exec("INSERT INTO tournaments (id, title, description, prize_pool, start_date, entry_fee, duration, is_internal) 
                   VALUES (1, 'ELAIS LEAGUE', 'Главная лига проекта Elais Finder.', '50 000₽', '01.06.2026', '1 000₽', '1 МЕСЯЦ', 1)");
    }

} catch (PDOException $e) {
    // In production, you might want to log this instead of displaying it.
    die("Database connection failed: " . $e->getMessage());
}