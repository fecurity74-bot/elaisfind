<?php
ob_start();
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'includes/config.php';
require_once 'includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();

$is_admin = ($user['username'] === 'd3f4ulting' || ($user['is_admin'] ?? 0) == 1);

if (!$is_admin) {
    header('Location: finder.php');
    exit;
}

$msg = '';
$sql_results = null;
$view = $_GET['view'] ?? 'dashboard';

// Fetch tournament info for tournament id 1
$tournament = $pdo->query("SELECT * FROM tournaments WHERE id = 1")->fetch();

function faceit_api_request($endpoint) {
    $url = "https://open.faceit.com/data/v4/" . $endpoint;
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . FACEIT_SERVER_KEY,
        'Accept: application/json'
    ]);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($http_code === 200) ? json_decode($response, true) : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['execute_sql'])) {
        $sql = $_POST['sql_query'];
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute();
            if (stripos(trim($sql), 'SELECT') === 0 || stripos(trim($sql), 'SHOW') === 0 || stripos(trim($sql), 'DESCRIBE') === 0) {
                $sql_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $msg = "SQL запрос выполнен. Возвращено строк: " . count($sql_results);
            } else {
                $msg = "SQL запрос выполнен. Затронуто строк: " . $stmt->rowCount();
            }
        } catch (PDOException $e) {
            $msg = "Ошибка SQL: " . $e->getMessage();
        }
    } elseif (isset($_POST['add_participant'])) {
        $name = strip_tags($_POST['p_name']);
        $points = (int)$_POST['p_points'];
        try {
            $pdo->prepare("INSERT INTO tournament_participants (tournament_id, team_name, points) VALUES (1, ?, ?)")->execute([$name, $points]);
            $msg = "Команда $name добавлена в лигу.";
        } catch (PDOException $e) {
            $msg = "Ошибка при добавлении: " . $e->getMessage();
        }
    } elseif (isset($_POST['update_points'])) {
        $id = (int)$_POST['p_id'];
        $points = (int)$_POST['p_points'];
        $wins = (int)$_POST['p_wins'];
        $losses = (int)$_POST['p_losses'];
        $matches = $wins + $losses;
        $pdo->prepare("UPDATE tournament_participants SET points = ?, wins = ?, losses = ?, matches_played = ? WHERE id = ?")->execute([$points, $wins, $losses, $matches, $id]);
        $msg = "Статистика команды обновлена.";
    } elseif (isset($_POST['delete_participant'])) {
        $id = (int)$_POST['p_id'];
        $pdo->prepare("DELETE FROM tournament_participants WHERE id = ?")->execute([$id]);
        $msg = "Команда удалена из лиги.";
    } elseif (isset($_POST['update_tournament_settings'])) {
        $faceit_url = strip_tags($_POST['faceit_url']);
        $max_slots = (int)$_POST['max_slots'];
        $entry_fee = (int)$_POST['entry_fee'];
        
        // Calculate prize pool: (slots * fee) - 15%
        $total_collected = $max_slots * $entry_fee;
        $prize_pool = $total_collected * 0.85;
        
        $stmt = $pdo->prepare("UPDATE tournaments SET faceit_url = ?, max_slots = ?, entry_fee = ?, prize_pool = ? WHERE id = 1");
        $stmt->execute([$faceit_url, $max_slots, $entry_fee, $prize_pool]);
        $msg = "Настройки турнира обновлены. Общий сбор: " . number_format($total_collected, 0, '.', ' ') . " руб. Призовой фонд (85%): " . number_format($prize_pool, 0, '.', ' ') . " руб. Ваша доля (15%): " . number_format($total_collected * 0.15, 0, '.', ' ') . " руб.";
        $tournament = $pdo->query("SELECT * FROM tournaments WHERE id = 1")->fetch();
    } elseif (isset($_POST['sync_faceit'])) {
        $url = $tournament['faceit_url'] ?? '';
        $pdo->exec("ALTER TABLE tournament_participants ADD COLUMN IF NOT EXISTS player_stats JSON DEFAULT NULL");
        if (preg_match('/championships\/([a-z0-9-]+)/i', $url, $matches)) {
            $id = $matches[1];
            $results = faceit_api_request("championships/$id/results?offset=0&limit=50");
            if ($results && isset($results['items'])) {
                $synced_count = 0;
                foreach ($results['items'] as $item) {
                    if (!isset($item['team'])) continue;
                    $team_id = $item['team']['team_id'];
                    $team_name = $item['team']['name'];
                    $points = $item['points'] ?? 0;
                    $logo = $item['team']['avatar'] ?? '';
                    $team_details = faceit_api_request("teams/$team_id");
                    $player_stats_data = [];
                    if ($team_details && isset($team_details['members'])) {
                        foreach ($team_details['members'] as $member) {
                            $p_id = $member['user_id'];
                            $p_details = faceit_api_request("players/$p_id");
                            if ($p_details) {
                                // Fetch extra stats for K/D
                                $p_stats = faceit_api_request("players/$p_id/stats/cs2");
                                $kd = $p_stats['lifetime']['Average K/D Ratio'] ?? '0.00';
                                $player_stats_data[] = [
                                    'nickname' => $p_details['nickname'],
                                    'avatar' => $p_details['avatar'] ?? '',
                                    'elo' => $p_details['games']['cs2']['faceit_elo'] ?? 0,
                                    'level' => $p_details['games']['cs2']['skill_level'] ?? 1,
                                    'kd' => $kd
                                ];
                            }
                            usleep(50000);
                        }
                    }
                    $player_stats_json = json_encode($player_stats_data, JSON_UNESCAPED_UNICODE);
                    $check = $pdo->prepare("SELECT id FROM tournament_participants WHERE team_name = ? AND tournament_id = 1");
                    $check->execute([$team_name]);
                    if ($check->fetch()) {
                        $pdo->prepare("UPDATE tournament_participants SET points = ?, logo = ?, player_stats = ? WHERE team_name = ? AND tournament_id = 1")->execute([$points, $logo, $player_stats_json, $team_name]);
                    } else {
                        $pdo->prepare("INSERT INTO tournament_participants (tournament_id, team_name, points, logo, player_stats) VALUES (1, ?, ?, ?, ?)")->execute([$team_name, $points, $logo, $player_stats_json]);
                    }
                    $synced_count++;
                    if ($synced_count >= 32) break;
                }
                $msg = "Синхронизация выполнена! Обработано команд: $synced_count.";
            } else {
                $msg = "Не удалось получить данные о чемпионате.";
            }
        } else {
            $msg = "Некорректная ссылка Faceit. Должна содержать /championships/ID";
        }
    } elseif (isset($_POST['delete_user'])) {
        $id = (int)$_POST['user_id'];
        if ($id !== (int)$user['id']) {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            $msg = "Пользователь $id удален.";
        } else {
            $msg = "Нельзя удалить самого себя.";
        }
    } elseif (isset($_POST['toggle_admin'])) {
        $id = (int)$_POST['user_id'];
        $pdo->prepare("UPDATE users SET is_admin = NOT COALESCE(is_admin, 0) WHERE id = ?")->execute([$id]);
        $msg = "Права администратора изменены.";
    } elseif (isset($_POST['toggle_active'])) {
        $id = (int)$_POST['user_id'];
        $pdo->prepare("UPDATE users SET is_active = NOT COALESCE(is_active, 0) WHERE id = ?")->execute([$id]);
        $msg = "Статус анкеты изменен.";
    } elseif (isset($_POST['delete_team'])) {
        $id = (int)$_POST['team_id'];
        $pdo->prepare("DELETE FROM teams WHERE id = ?")->execute([$id]);
        $msg = "Команда $id удалена.";
    } elseif (isset($_POST['delete_message'])) {
        $id = (int)$_POST['msg_id'];
        $pdo->prepare("DELETE FROM messages WHERE id = ?")->execute([$id]);
        $msg = "Сообщение $id удалено.";
    }
}

// Stats for Dashboard
$stats = [
    'users' => $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    'teams' => $pdo->query("SELECT COUNT(*) FROM teams")->fetchColumn(),
    'messages' => $pdo->query("SELECT COUNT(*) FROM messages")->fetchColumn(),
    'visits' => $pdo->query("SELECT COUNT(*) FROM site_visits")->fetchColumn(),
    'users_24h' => $pdo->query("SELECT COUNT(*) FROM users WHERE created_at > NOW() - INTERVAL 1 DAY")->fetchColumn(),
    'msgs_24h' => $pdo->query("SELECT COUNT(*) FROM messages WHERE created_at > NOW() - INTERVAL 1 DAY")->fetchColumn(),
];

// Data for views
$users = ($view === 'users') ? $pdo->query("SELECT * FROM users ORDER BY id DESC")->fetchAll() : [];
$teams = ($view === 'teams') ? $pdo->query("SELECT t.*, u.username as owner_name FROM teams t JOIN users u ON t.owner_id = u.id ORDER BY t.id DESC")->fetchAll() : [];
$all_messages = ($view === 'messages') ? $pdo->query("SELECT m.*, u1.username as sender, u2.username as receiver FROM messages m JOIN users u1 ON m.sender_id = u1.id JOIN users u2 ON m.receiver_id = u2.id ORDER BY m.id DESC LIMIT 100")->fetchAll() : [];
$league_teams = ($view === 'league') ? $pdo->query("SELECT * FROM tournament_participants WHERE tournament_id = 1 ORDER BY points DESC")->fetchAll() : [];
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advanced Admin - Elais Finder</title>
    <style>
        <?php echo file_get_contents('assets/style.css'); ?>
        body { background: #0a0a0a; color: #eee; font-family: 'Inter', sans-serif; margin: 0; display: flex; }
        .sidebar { width: 260px; height: 100vh; background: #111; border-right: 1px solid #222; position: fixed; padding: 30px 0; }
        .main-content { margin-left: 260px; flex-grow: 1; padding: 40px; min-height: 100vh; }
        .nav-item { padding: 15px 30px; color: #888; text-decoration: none; display: flex; align-items: center; gap: 15px; transition: 0.3s; }
        .nav-item:hover, .nav-item.active { background: rgba(255,77,0,0.1); color: var(--accent); border-right: 3px solid var(--accent); }
        .admin-card { background: #161616; border: 1px solid #222; border-radius: 15px; padding: 25px; margin-bottom: 25px; }
        .stat-box { background: #1a1a1a; border: 1px solid #222; padding: 20px; border-radius: 12px; text-align: center; }
        .stat-value { font-size: 1.8rem; font-weight: 800; color: var(--accent); }
        .stat-label { font-size: 0.75rem; color: #666; text-transform: uppercase; margin-top: 5px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; color: #666; font-size: 0.8rem; padding: 15px; border-bottom: 1px solid #222; }
        td { padding: 15px; border-bottom: 1px solid #222; font-size: 0.9rem; }
        .action-btn { background: #222; border: 1px solid #333; color: #aaa; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 0.75rem; }
        .action-btn:hover { background: var(--accent); color: #fff; border-color: var(--accent); }
        .btn-danger:hover { background: #cc2222; border-color: #cc2222; }
        .sql-editor { width: 100%; height: 200px; background: #000; border: 1px solid #333; color: #0f0; font-family: 'Consolas', monospace; padding: 15px; border-radius: 8px; margin-bottom: 15px; }
        .badge { padding: 3px 8px; border-radius: 4px; font-size: 0.7rem; font-weight: 700; }
        .badge-admin { background: rgba(255,0,0,0.1); color: #ff4444; border: 1px solid #ff4444; }
        .badge-active { background: rgba(0,255,0,0.1); color: #00ff00; border: 1px solid #00ff00; }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="sidebar">
        <h2 style="padding: 0 30px; margin-bottom: 40px; color: #fff; font-size: 1.2rem;">ELAIS <span style="color: var(--accent);">ADMIN</span></h2>
        <nav>
            <a href="?view=dashboard" class="nav-item <?php echo $view==='dashboard'?'active':''; ?>"><i class="fa-solid fa-gauge"></i> Дашборд</a>
            <a href="?view=users" class="nav-item <?php echo $view==='users'?'active':''; ?>"><i class="fa-solid fa-users"></i> Пользователи</a>
            <a href="?view=teams" class="nav-item <?php echo $view==='teams'?'active':''; ?>"><i class="fa-solid fa-shield-halved"></i> Команды</a>
            <a href="?view=league" class="nav-item <?php echo $view==='league'?'active':''; ?>"><i class="fa-solid fa-trophy"></i> Elais League</a>
            <a href="?view=messages" class="nav-item <?php echo $view==='messages'?'active':''; ?>"><i class="fa-solid fa-envelope"></i> Логи сообщений</a>
            <a href="?view=sql" class="nav-item <?php echo $view==='sql'?'active':''; ?>"><i class="fa-solid fa-database"></i> SQL Консоль</a>
            <div style="margin-top: 40px; padding: 0 30px;">
                <a href="finder.php" class="glass-button" style="width: 100%; padding: 10px; font-size: 0.7rem; text-align: center;">НА САЙТ</a>
            </div>
        </nav>
    </div>

    <div class="main-content">
        <?php if ($msg): ?>
            <div style="padding: 15px; background: rgba(255,77,0,0.1); border: 1px solid var(--accent); color: var(--accent); border-radius: 10px; margin-bottom: 30px;">
                <?php echo htmlspecialchars($msg); ?>
            </div>
        <?php endif; ?>

        <?php if ($view === 'dashboard'): ?>
            <h2 style="margin-bottom: 30px;">Сводка за все время</h2>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 40px;">
                <div class="stat-box"><div class="stat-value"><?php echo $stats['users']; ?></div><div class="stat-label">Игроков</div></div>
                <div class="stat-box"><div class="stat-value"><?php echo $stats['teams']; ?></div><div class="stat-label">Команд</div></div>
                <div class="stat-box"><div class="stat-value"><?php echo $stats['messages']; ?></div><div class="stat-label">Сообщений</div></div>
                <div class="stat-box"><div class="stat-value"><?php echo $stats['visits']; ?></div><div class="stat-label">Просмотров</div></div>
            </div>
        <?php elseif ($view === 'users'): ?>
            <h2 style="margin-bottom: 30px;">Управление пользователями</h2>
            <div class="admin-card" style="padding: 0; overflow: hidden;">
                <table>
                    <thead><tr><th>User</th><th>Status</th><th>Elo</th><th>Joined</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php foreach($users as $u): ?>
                            <tr>
                                <td style="display: flex; align-items: center; gap: 12px;">
                                    <img src="<?php echo htmlspecialchars($u['avatar']); ?>" style="width: 32px; height: 32px; border-radius: 8px;">
                                    <div><div style="font-weight: 700;"><?php echo htmlspecialchars($u['username']); ?></div></div>
                                </td>
                                <td><?php if($u['is_admin']): ?><span class="badge badge-admin">ADMIN</span><?php endif; ?></td>
                                <td><?php echo $u['faceit_elo']; ?></td>
                                <td><?php echo date('d.m.Y', strtotime($u['created_at'])); ?></td>
                                <td><form method="POST"><input type="hidden" name="user_id" value="<?php echo $u['id']; ?>"><button type="submit" name="delete_user" class="action-btn btn-danger">DEL</button></form></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($view === 'league'): ?>
            <h2 style="margin-bottom: 30px;">Управление Elais League</h2>
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
                <div class="admin-card">
                    <h3>Настройки турнира</h3>
                    <form method="POST">
                        <label>Faceit Link</label><input type="text" name="faceit_url" value="<?php echo htmlspecialchars($tournament['faceit_url'] ?? ''); ?>" class="glass-input" style="width:100%;background:#000;">
                        <label>Slots</label><input type="number" name="max_slots" value="<?php echo $tournament['max_slots'] ?? 32; ?>" class="glass-input" style="width:100%;background:#000;">
                        <label>Fee</label><input type="number" name="entry_fee" value="<?php echo $tournament['entry_fee'] ?? 500; ?>" class="glass-input" style="width:100%;background:#000;">
                        <button type="submit" name="update_tournament_settings" class="glass-button">SAVE</button>
                        <button type="submit" name="sync_faceit" class="glass-button primary">SYNC FROM FACEIT</button>
                    </form>
                </div>
                <div class="admin-card">
                    <h3>Состояние</h3>
                    <div style="font-size: 2.5rem; color: var(--accent);"><?php echo count($league_teams); ?> / <?php echo $tournament['max_slots']; ?></div>
                    <div style="color: #0f8;">Prize: <?php echo number_format($tournament['prize_pool'] ?? 0, 0, '.', ' '); ?> руб.</div>
                </div>
            </div>
            <div class="admin-card" style="padding: 0; overflow: hidden;">
                <table>
                    <thead><tr><th>Logo</th><th>Team</th><th>Points</th><th>Actions</th></tr></thead>
                    <tbody>
                        <?php foreach($league_teams as $lt): ?>
                            <tr>
                                <td><img src="<?php echo $lt['logo'] ?: 'https://placehold.co/32x32/1a1a1a/ff4d00?text=T'; ?>" style="width: 32px; height: 32px; border-radius: 6px;"></td>
                                <td><?php echo htmlspecialchars($lt['team_name']); ?></td>
                                <td><?php echo $lt['points']; ?></td>
                                <td><form method="POST"><input type="hidden" name="p_id" value="<?php echo $lt['id']; ?>"><button type="submit" name="delete_participant" class="action-btn btn-danger">DEL</button></form></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($view === 'sql'): ?>
            <h2 style="margin-bottom: 30px;">SQL Консоль</h2>
            <form method="POST"><textarea name="sql_query" class="sql-editor"></textarea><button type="submit" name="execute_sql" class="glass-button primary">EXECUTE</button></form>
            <?php if ($sql_results): ?><div class="admin-card">PREVIEW DATA... (Check Console)</div><?php endif; ?>
        <?php endif; ?>
    </div>
</body>
</html>
