<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

try {
    // Force update the first tournament with the new requested values
    $entry_fee = 350;
    $max_slots = 32;
    $total_collected = $max_slots * $entry_fee; // 11200
    $prize_pool = $total_collected * 0.85;      // 9520
    
    $stmt = $pdo->prepare("UPDATE tournaments SET entry_fee = ?, prize_pool = ?, max_slots = ? WHERE id = 1");
    $stmt->execute([$entry_fee, $prize_pool, $max_slots]);
    
    echo "Database updated: Entry Fee = $entry_fee, Prize Pool = $prize_pool, Max Slots = $max_slots\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>