<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'api.php';

$user = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
}

// Redirect if not logged in
if (!$user) {
    header("Location: index.php");
    exit;
}

// AUTO-MIGRATION (Ensure tables exist)
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS purchases (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        item_key VARCHAR(50) NOT NULL,
        amount DECIMAL(10, 2) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS faceit_talents (
        id INT AUTO_INCREMENT PRIMARY KEY,
        faceit_id VARCHAR(255) UNIQUE NOT NULL,
        nickname VARCHAR(255) NOT NULL,
        avatar VARCHAR(255) DEFAULT NULL,
        elo INT DEFAULT 0,
        level INT DEFAULT 1,
        country VARCHAR(10) DEFAULT NULL,
        parsed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
    
    // Incremental migration: Add new columns if they don't exist
    $columns = [
        'contacts' => "JSON DEFAULT NULL",
        'bio' => "TEXT DEFAULT NULL",
        'is_pro' => "TINYINT(1) DEFAULT 0"
    ];

    foreach ($columns as $col => $definition) {
        $check = $pdo->query("SHOW COLUMNS FROM faceit_talents LIKE '$col'")->fetch();
        if (!$check) {
            $pdo->exec("ALTER TABLE faceit_talents ADD COLUMN $col $definition");
        }
    }

} catch (Exception $e) {}

$is_admin = ($user['username'] === 'd3f4ulting' || ($user['is_admin'] ?? 0) == 1);
$is_paid = $is_admin; // Admins have free access

if (!$is_paid) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM purchases WHERE user_id = ? AND item_key = 'faceit_talents'");
    $stmt->execute([$user['id']]);
    if ($stmt->fetchColumn() > 0) {
        $is_paid = true;
    }
}

$action = $_GET['action'] ?? '';

// Handle Simulated Purchase
if ($action === 'buy' && !$is_paid) {
    $stmt = $pdo->prepare("INSERT INTO purchases (user_id, item_key, amount) VALUES (?, 'faceit_talents', 499.00)");
    $stmt->execute([$user['id']]);
    header("Location: talent_parser.php?success=1");
    exit;
}

// Handle Refresh/Parse logic
if ($action === 'parse' && $is_paid) {
    $regions = ['EU', 'US']; // Focusing on biggest regions
    $parsed_count = 0;
    
    // To find "Talents" and avoid established pros, we start from rank 300
    // established pros are usually top 1-200.
    $offsets = [200, 400, 600]; 

    foreach ($regions as $region) {
        foreach ($offsets as $offset) {
            $ranking = faceit_api_request("rankings/games/cs2/regions/$region?offset=$offset&limit=50");
            
            if ($ranking && isset($ranking['items'])) {
                foreach ($ranking['items'] as $player) {
                    // Fetch full player info for contacts and bio
                    $p_info = faceit_api_request("players/" . $player['player_id']);
                    if (!$p_info) continue;

                    $contacts = [
                        'steam' => $p_info['platforms']['steam'] ?? '',
                        'twitter' => $p_info['socials']['twitter'] ?? '',
                        'twitch' => $p_info['socials']['twitch'] ?? '',
                        'discord' => ''
                    ];

                    // Extract discord/telegram from bio
                    $bio = $p_info['settings']['description'] ?? '';
                    if (preg_match('/discord[:\s]+([^\s\n,]+)/i', $bio, $m)) $contacts['discord'] = $m[1];
                    if (preg_match('/t\.me\/([^\s\n,]+)/i', $bio, $m)) $contacts['telegram'] = $m[1];
                    if (empty($contacts['telegram']) && preg_match('/tg[:\s]+@?([^\s\n,]+)/i', $bio, $m)) $contacts['telegram'] = $m[1];

                    // Heuristic: If ELO > 3800 or has "Official" verified status, likely a Pro
                    $is_pro_heuristic = ($player['faceit_elo'] > 3800 || !empty($p_info['verified'])) ? 1 : 0;

                    $stmt = $pdo->prepare("INSERT INTO faceit_talents (faceit_id, nickname, avatar, elo, level, country, contacts, bio, is_pro) 
                                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) 
                                           ON DUPLICATE KEY UPDATE 
                                           nickname = VALUES(nickname), 
                                           avatar = VALUES(avatar), 
                                           elo = VALUES(elo), 
                                           level = VALUES(level), 
                                           contacts = VALUES(contacts),
                                           bio = VALUES(bio),
                                           is_pro = VALUES(is_pro),
                                           parsed_at = CURRENT_TIMESTAMP");
                    
                    $avatar = !empty($p_info['avatar']) ? $p_info['avatar'] : (!empty($player['avatar']) ? str_replace('{size}', '200', $player['avatar']) : null);
                    
                    $stmt->execute([
                        $player['player_id'],
                        $player['nickname'],
                        $avatar,
                        $player['faceit_elo'] ?? 0,
                        $player['game_skill_level'] ?? 1,
                        $player['country'] ?? $region,
                        json_encode($contacts),
                        $bio,
                        $is_pro_heuristic
                    ]);
                    $parsed_count++;
                }
            }
            // Sleep to avoid rate limits
            usleep(200000); 
        }
    }
    header("Location: talent_parser.php?parsed=" . $parsed_count);
    exit;
}

$talents = [];
$countries = [];
if ($is_paid) {
    // Get filter params
    $f_country = $_GET['country'] ?? '';
    $f_min_elo = $_GET['min_elo'] ?? '';
    $f_hide_pro = isset($_GET['hide_pro']);
    $f_has_contacts = isset($_GET['has_contacts']);

    $query = "SELECT * FROM faceit_talents WHERE 1=1";
    $params = [];

    if ($f_country) {
        $query .= " AND country = ?";
        $params[] = $f_country;
    }
    if ($f_min_elo) {
        $query .= " AND elo >= ?";
        $params[] = (int)$f_min_elo;
    }
    if ($f_hide_pro) {
        $query .= " AND is_pro = 0 AND elo < 3800";
    }
    if ($f_has_contacts) {
        $query .= " AND (contacts LIKE '%steam%' OR contacts LIKE '%discord%' OR contacts LIKE '%telegram%')";
    }

    $query .= " ORDER BY elo DESC LIMIT 200";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $talents = $stmt->fetchAll();

    $countries = $pdo->query("SELECT DISTINCT country FROM faceit_talents WHERE country IS NOT NULL ORDER BY country ASC")->fetchAll(PDO::FETCH_COLUMN);
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TALENT FINDER PRO - Elais Finder</title>
    <style>
        <?php echo file_get_contents('assets/style.css'); ?>
        .talent-card {
            background: rgba(255,255,255,0.03);
            border: 1px solid var(--border);
            border-radius: 20px;
            padding: 25px;
            display: flex;
            flex-direction: column;
            gap: 15px;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }
        .talent-card:hover {
            border-color: var(--accent);
            background: rgba(255,77,0,0.07);
            transform: translateY(-5px);
        }
        .talent-header {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .contact-row {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 10px;
        }
        .contact-badge {
            background: rgba(255,255,255,0.05);
            padding: 5px 12px;
            border-radius: 8px;
            font-size: 0.7rem;
            color: var(--text-secondary);
            border: 1px solid var(--border);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .contact-badge:hover {
            background: var(--accent);
            color: #fff;
            border-color: var(--accent);
        }
        .pro-tag {
            position: absolute;
            top: 0; right: 0;
            background: #f1c40f;
            color: #000;
            padding: 5px 15px;
            font-size: 0.6rem;
            font-weight: 900;
            transform: rotate(45deg) translate(15px, -10px);
            width: 80px;
            text-align: center;
        }
    </style>
</head>
<body>
    <header class="glass-panel" style="margin: 20px; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center;">
        <h2 style="font-weight: 800;"><a href="finder.php" style="color: inherit; text-decoration: none;">ELAIS FINDER</a></h2>
        <div style="display: flex; gap: 20px; align-items: center;">
            <a href="profile.php" style="text-decoration: none; color: #fff; display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 0.8rem; font-weight: 600;"><?php echo htmlspecialchars($user['username']); ?></span>
                <img src="<?php echo htmlspecialchars($user['avatar']); ?>" style="width: 35px; height: 35px; border-radius: 10px; border: 1px solid var(--accent-color);">
            </a>
        </div>
    </header>

    <div class="container" style="max-width: 1400px; margin: 40px auto; padding: 0 20px;">
        <div class="glass-panel" style="padding: 50px; text-align: center; margin-bottom: 30px; border-color: var(--accent);">
            <h1 style="font-size: 3rem; font-weight: 900; margin-bottom: 15px; letter-spacing: -1px;">TALENT <span style="color: var(--accent);">FINDER</span> PRO</h1>
            <p style="color: var(--text-secondary); max-width: 700px; margin: 0 auto 30px; font-size: 1.1rem;">
                Профессиональный инструмент для поиска "неограненных алмазов". Мы фильтруем медийных прошников и ищем контакты молодых талантов.
            </p>

            <?php if (!$is_paid): ?>
                <div style="background: rgba(255,77,0,0.1); border: 1px solid var(--accent); padding: 40px; border-radius: 25px; max-width: 500px; margin: 0 auto;">
                    <h2 style="margin-bottom: 10px;">PREMIUM ДОСТУП</h2>
                    <p style="margin-bottom: 25px; color: var(--text-secondary);">Глубокий парсинг, контакты (DS/TG) и скрытие Pro-игроков.</p>
                    <p style="margin-bottom: 30px;">Цена: <b style="font-size: 1.8rem; color: var(--accent);">499₽</b></p>
                    <a href="?action=buy" class="glass-button primary" style="padding: 18px 50px; font-size: 1.2rem; width: 100%;">РАЗБЛОКИРОВАТЬ</a>
                </div>
            <?php else: ?>
                <div style="display: flex; justify-content: center; gap: 30px;">
                    <div class="stat-badge" style="padding: 20px 40px; background: rgba(255,255,255,0.03);">
                        <span class="stat-label" style="font-size: 0.8rem;">БАЗА ТАЛАНТОВ</span>
                        <span class="stat-value" style="font-size: 1.8rem; color: var(--accent);"><?php echo $pdo->query("SELECT COUNT(*) FROM faceit_talents")->fetchColumn(); ?></span>
                    </div>
                    <a href="?action=parse" class="glass-button" style="padding: 20px 40px; display: flex; align-items: center; gap: 10px;">
                        <i class="fa-solid fa-sync"></i> ГЛУБОКИЙ ПАРСИНГ
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($is_paid): ?>
            <form class="glass-panel" method="GET" style="padding: 25px; margin-bottom: 40px; display: flex; gap: 20px; align-items: flex-end; flex-wrap: wrap;">
                <div class="filter-group">
                    <label>СТРАНА</label>
                    <select name="country" class="glass-input" style="width: 180px;">
                        <option value="">Все страны</option>
                        <?php foreach($countries as $c): ?>
                            <option value="<?php echo $c; ?>" <?php echo ($f_country == $c) ? 'selected' : ''; ?>><?php echo strtoupper($c); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label>МИН. ELO</label>
                    <input type="number" name="min_elo" value="<?php echo htmlspecialchars($f_min_elo); ?>" placeholder="2800" class="glass-input" style="width: 120px;">
                </div>
                <div style="display: flex; gap: 20px; margin-bottom: 12px;">
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.8rem;">
                        <input type="checkbox" name="hide_pro" <?php echo $f_hide_pro ? 'checked' : ''; ?>> СКРЫТЬ ПРО (HLTV)
                    </label>
                    <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-size: 0.8rem;">
                        <input type="checkbox" name="has_contacts" <?php echo $f_has_contacts ? 'checked' : ''; ?>> ТОЛЬКО С КОНТАКТАМИ
                    </label>
                </div>
                <button type="submit" class="glass-button primary" style="padding: 12px 30px;">ПРИМЕНИТЬ</button>
            </form>

            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(400px, 1fr)); gap: 25px;">
                <?php foreach ($talents as $t): ?>
                    <?php 
                        $contacts = json_decode($t['contacts'] ?? '{}', true); 
                        $has_any_contact = !empty($contacts['steam']) || !empty($contacts['discord']) || !empty($contacts['telegram']);
                    ?>
                    <div class="talent-card">
                        <?php if($t['is_pro']): ?><div class="pro-tag">PRO</div><?php endif; ?>
                        
                        <div class="talent-header">
                            <img src="<?php echo $t['avatar'] ?: 'https://placehold.co/80x80/1a1a1a/ff4d00?text='.$t['nickname'][0]; ?>" style="width: 70px; height: 70px; border-radius: 15px; border: 2px solid var(--border); object-fit: cover;">
                            <div style="flex-grow: 1;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <h3 style="margin: 0; font-size: 1.3rem;"><?php echo htmlspecialchars($t['nickname']); ?></h3>
                                    <img src="https://flagsapi.com/<?php echo strtoupper($t['country'] ?: 'EU'); ?>/flat/24.png" style="height: 18px;">
                                </div>
                                <div style="margin-top: 5px;">
                                    <span style="color: var(--accent); font-weight: 900;"><?php echo $t['elo']; ?> ELO</span>
                                    <span style="color: var(--text-dim); margin: 0 8px;">|</span>
                                    <span style="color: var(--text-secondary); font-size: 0.8rem;">LVL <?php echo $t['level']; ?></span>
                                </div>
                            </div>
                        </div>

                        <?php if($t['bio']): ?>
                            <div style="font-size: 0.75rem; color: var(--text-dim); line-height: 1.4; background: rgba(0,0,0,0.2); padding: 10px; border-radius: 10px; max-height: 60px; overflow-y: auto;">
                                <?php echo htmlspecialchars($t['bio']); ?>
                            </div>
                        <?php endif; ?>

                        <div class="contact-row">
                            <?php if(!empty($contacts['discord'])): ?>
                                <div class="contact-badge" title="Discord ID"><i class="fa-brands fa-discord"></i> <?php echo htmlspecialchars($contacts['discord']); ?></div>
                            <?php endif; ?>
                            <?php if(!empty($contacts['telegram'])): ?>
                                <a href="https://t.me/<?php echo htmlspecialchars($contacts['telegram']); ?>" target="_blank" class="contact-badge"><i class="fa-brands fa-telegram"></i> @<?php echo htmlspecialchars($contacts['telegram']); ?></a>
                            <?php endif; ?>
                            <?php if(!empty($contacts['steam'])): ?>
                                <a href="https://steamcommunity.com/profiles/<?php echo htmlspecialchars($contacts['steam']); ?>" target="_blank" class="contact-badge"><i class="fa-brands fa-steam"></i> Steam</a>
                            <?php endif; ?>
                            <?php if(!empty($contacts['twitter'])): ?>
                                <a href="https://twitter.com/<?php echo htmlspecialchars($contacts['twitter']); ?>" target="_blank" class="contact-badge"><i class="fa-brands fa-twitter"></i> Twitter</a>
                            <?php endif; ?>
                        </div>

                        <div style="display: flex; gap: 10px; margin-top: auto;">
                            <a href="https://www.faceit.com/ru/players/<?php echo $t['nickname']; ?>" target="_blank" class="glass-button" style="flex: 1; font-size: 0.8rem;">FACEIT PROFILE</a>
                            <button class="glass-button primary" style="flex: 1; font-size: 0.8rem;" onclick="openMessageModal(null, null, '<?php echo $t['nickname']; ?>')">CONTACT</button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <footer style="text-align: center; padding: 40px; color: var(--text-dim); font-size: 0.8rem;">
        &copy; 2026 Elais Finder. Платные услуги.
    </footer>
</body>
</html>