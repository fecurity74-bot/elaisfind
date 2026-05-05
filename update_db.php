<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

try {
    // Add columns if they don't exist
    $pdo->exec("ALTER TABLE tournaments ADD COLUMN IF NOT EXISTS max_slots INT DEFAULT 32");
    $pdo->exec("ALTER TABLE tournaments ADD COLUMN IF NOT EXISTS faceit_url VARCHAR(255) DEFAULT NULL");
    
    // Update tournament id 1
    $stmt = $pdo->prepare("UPDATE tournaments SET max_slots = 32, entry_fee = '500', prize_pool = '13600' WHERE id = 1");
    $stmt->execute();
    
    echo "Database updated successfully.\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>