<?php
ob_start();

require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'api.php';

$user = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
}

$view_type = $_GET['type'] ?? 'players';

// Dynamic SEO Content
$seo_titles = [
    'players' => 'Поиск Игроков CS2 - Найти тиммейта для FACEIT и ESEA',
    'teams' => 'Поиск Команд CS2 - Вступить в организацию или найти 5-го игрока',
    'tournaments' => 'Турниры CS2 2026 - Актуальный список чемпионатов с призовыми',
    'partners' => 'Партнеры Elais Finder - Наши друзья и спонсоры',
    'stats' => 'Статистика CS2 и FACEIT - Глобальная аналитика игроков'
];

$seo_desc = [
    'players' => 'База лучших игроков CS2. Фильтр по ELO, ролям и часам. Найди идеального напарника для игры на FACEIT прямо сейчас!',
    'teams' => 'Ищете команду в CS2? В нашем списке собраны амбициозные коллективы от Open до Pro дивизионов. Стань частью профи-сцены.',
    'tournaments' => 'Список турниров по CS2. Участвуй в битвах за призовые фонды. Реклама вашего турнира на топовой платформе.',
    'partners' => 'Надежные партнеры проекта Elais Finder. Сотрудничество и поддержка киберспортивной экосистемы.',
    'stats' => 'Узнай средний ELO сообщества, популярность ролей и топ игроков. Прозрачная аналитика всей базы Elais Finder.'
];

$current_title = $seo_titles[$view_type] ?? 'ELAIS FINDER';
$current_desc = $seo_desc[$view_type] ?? 'Элитная скаутская сеть для CS2.';

$stats = [];
if ($view_type === 'stats') {
    // Total Counts
    $stats['total_users'] = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $stats['total_teams'] = $pdo->query("SELECT COUNT(*) FROM teams")->fetchColumn();
    $stats['total_tournaments'] = $pdo->query("SELECT COUNT(*) FROM tournaments")->fetchColumn();
    $stats['total_messages'] = $pdo->query("SELECT COUNT(*) FROM messages")->fetchColumn();
    $stats['total_visits'] = $pdo->query("SELECT COUNT(*) FROM site_visits")->fetchColumn();
    $stats['visits_24h'] = $pdo->query("SELECT COUNT(*) FROM site_visits WHERE visit_date = CURDATE()")->fetchColumn();
    $stats['total_hits'] = $pdo->query("SELECT stat_value FROM global_stats WHERE stat_key = 'total_hits'")->fetchColumn();
    $stats['total_partners'] = $pdo->query("SELECT COUNT(*) FROM partners")->fetchColumn();
    $stats['total_active'] = $pdo->query("SELECT COUNT(*) FROM users WHERE is_active = 1")->fetchColumn();

    // Elo Average
    $stats['avg_elo'] = (int)$pdo->query("SELECT AVG(faceit_elo) FROM users WHERE faceit_elo > 0")->fetchColumn();

    // Level Distribution
    $stats['levels'] = $pdo->query("SELECT faceit_level, COUNT(*) as count FROM users WHERE faceit_level > 0 GROUP BY faceit_level ORDER BY faceit_level ASC")->fetchAll();

    // Ambition Distribution
    $stats['ambitions'] = $pdo->query("SELECT ambition, COUNT(*) as count FROM teams GROUP BY ambition")->fetchAll();
    
    // Recent registrations
    $stats['recent_users'] = $pdo->query("SELECT username, avatar, created_at FROM users ORDER BY created_at DESC LIMIT 5")->fetchAll();

    // --- NEW ADVANCED STATS ---
    // Top 5 Players
    $stats['top_players'] = $pdo->query("SELECT username, avatar, faceit_elo, faceit_level FROM users WHERE faceit_elo > 0 ORDER BY faceit_elo DESC LIMIT 5")->fetchAll();

    // ESEA Distribution
    $stats['esea'] = $pdo->query("SELECT esea_division, COUNT(*) as count FROM users WHERE esea_division != 'none' GROUP BY esea_division")->fetchAll();

    // Activity Last 24h
    $stats['new_users_24h'] = $pdo->query("SELECT COUNT(*) FROM users WHERE created_at > NOW() - INTERVAL 1 DAY")->fetchColumn();
    $stats['messages_24h'] = $pdo->query("SELECT COUNT(*) FROM messages WHERE created_at > NOW() - INTERVAL 1 DAY")->fetchColumn();

    // Average Hours & Matches (Manual parsing from JSON)
    $all_stats = $pdo->query("SELECT player_stats FROM users WHERE player_stats IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $total_hours = 0;
    $total_matches = 0;
    $valid_entries = 0;
    foreach($all_stats as $json_str) {
        $data = json_decode($json_str, true);
        if (isset($data['hours'])) {
            $total_hours += (int)$data['hours'];
            $total_matches += (int)$data['matches'];
            $valid_entries++;
        }
    }
    $stats['avg_hours'] = $valid_entries > 0 ? round($total_hours / $valid_entries) : 0;
    $stats['avg_matches'] = $valid_entries > 0 ? round($total_matches / $valid_entries) : 0;
    $stats['total_hours_sum'] = $total_hours;

    // Role Popularity (Manual parsing)
    $all_roles = $pdo->query("SELECT roles FROM users WHERE roles IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
    $role_counts = [];
    foreach($all_roles as $json_str) {
        $roles = json_decode($json_str, true);
        if (is_array($roles)) {
            foreach($roles as $r) {
                $role_counts[$r] = ($role_counts[$r] ?? 0) + 1;
            }
        }
    }
    arsort($role_counts);
    $stats['role_popularity'] = array_slice($role_counts, 0, 6, true);
}

// Fetch Results based on type
if ($view_type === 'partners') {
    $results = $pdo->query("SELECT * FROM partners ORDER BY id DESC")->fetchAll();
} elseif ($view_type === 'teams') {
    $results = $pdo->query("SELECT t.*, u.username as owner_name, u.contact_info FROM teams t JOIN users u ON t.owner_id = u.id WHERE t.is_active = 1")->fetchAll();
} elseif ($view_type === 'tournaments') {
    $results = $pdo->query("SELECT * FROM tournaments ORDER BY id DESC")->fetchAll();
} else {
    // Basic player fetch
    $results = $pdo->query("SELECT * FROM users WHERE faceit_id IS NOT NULL AND is_active = 1 ORDER BY faceit_elo DESC")->fetchAll();
}

function render_lvl($lvl) {
    return '<div class="lvl-box lvl-'.$lvl.'">'.$lvl.'</div>';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ELAIS FINDER - Поиск Игроков и Команд CS2 (<?php echo ucfirst($view_type); ?>)</title>
    
    <meta name="google-site-verification" content="Ffb3Xbd3kZ5nBldlodvRzrcCHBuDOV-NY8iEcxo5aNw" />
    <!-- Жесткая SEO Оптимизация -->
    <meta name="description" content="Elais Finder — лучшая платформа для поиска игроков, команд и турниров по CS2. Находите тиммейтов по FACEIT ELO, ролям и ESEA дивизионам. Статистика, лидерборды и киберспорт.">
    <meta name="keywords" content="CS2, CS:GO, поиск команды, поиск игроков, FACEIT, ESEA, турниры CS2, киберспорт, найти тимейта, Elais Finder, статистика FACEIT">
    <meta name="author" content="Elais">
    <meta name="robots" content="index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1">
    
    <!-- Open Graph / Facebook / VK -->
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php echo SITE_URL; ?>/finder.php">
    <meta property="og:title" content="ELAIS FINDER - Поиск Игроков и Команд CS2">
    <meta property="og:description" content="Платформа №1 для подбора тиммейтов и команд в CS2. Аналитика ELO, ролей и ESEA.">
    <meta property="og:image" content="<?php echo SITE_URL; ?>/assets/og-image.jpg">
    <meta property="og:site_name" content="Elais Finder">
    <meta property="og:locale" content="ru_RU">

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="ELAIS FINDER - Поиск Игроков CS2">
    <meta name="twitter:description" content="Платформа №1 для подбора тиммейтов и команд в CS2.">
    
    <link rel="canonical" href="<?php echo SITE_URL; ?>/finder.php?type=<?php echo htmlspecialchars($view_type); ?>">
    
    <!-- DNS Preconnect для Core Web Vitals -->
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="preconnect" href="https://placehold.co">
    
    <meta name="theme-color" content="#ff4d00">

    <!-- Critical CSS Inlined (Optimization) -->
    <style>
        <?php echo file_get_contents('assets/style.css'); ?>
    </style>

    <!-- Async FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
    
    <!-- Schema.org Markup -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebSite",
      "name": "Elais Finder",
      "url": "<?php echo SITE_URL; ?>",
      "potentialAction": {
        "@type": "SearchAction",
        "target": "<?php echo SITE_URL; ?>/finder.php?type=players&q={search_term_string}",
        "query-input": "required name=search_term_string"
      }
    }
    </script>
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "BreadcrumbList",
      "itemListElement": [{
        "@type": "ListItem",
        "position": 1,
        "name": "Главная",
        "item": "<?php echo SITE_URL; ?>/"
      },{
        "@type": "ListItem",
        "position": 2,
        "name": "<?php echo mb_strtoupper($view_type); ?>",
        "item": "<?php echo SITE_URL; ?>/finder.php?type=<?php echo htmlspecialchars($view_type); ?>"
      }]
    }
    </script>
</head>
<body>
    <header class="glass-panel" style="margin: 20px; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 20px; z-index: 1000;">
        <h2 style="font-weight: 800;"><a href="index.php" style="color: inherit; text-decoration: none;">ELAIS FINDER</a></h2>
        <div style="display: flex; gap: 20px; align-items: center;">
            <?php if ($user): ?>
                <?php $is_admin = ($user['username'] === 'd3f4ulting' || ($user['is_admin'] ?? 0) == 1); ?>
                <?php if($is_admin): ?>
                    <a href="admin.php" target="_blank" style="text-decoration: none; color: #ff4444; font-weight: 800; border: 1px solid #ff4444; padding: 5px 10px; border-radius: 8px;">АДМИН ПАНЕЛЬ</a>
                <?php endif; ?>
                <a href="profile.php" style="text-decoration: none; color: #fff; display: flex; align-items: center; gap: 10px;">
                    <span style="font-size: 0.8rem; font-weight: 600;"><?php echo htmlspecialchars($user['username']); ?></span>
                    <img src="<?php echo htmlspecialchars($user['avatar']); ?>" style="width: 35px; height: 35px; border-radius: 10px; border: 1px solid var(--accent-color);">
                </a>
            <?php else: ?>
                <a href="index.php" class="glass-button primary">ВОЙТИ</a>
            <?php endif; ?>
        </div>
    </header>

    <div class="container">
        <div class="tabs-nav" style="margin: 30px auto; display: flex; justify-content: center; width: 100%; flex-wrap: wrap; gap: 10px;">
            <a href="?type=players" class="tab-btn <?php echo ($view_type === 'players') ? 'active' : ''; ?>">ИГРОКИ</a>
            <a href="?type=teams" class="tab-btn <?php echo ($view_type === 'teams') ? 'active' : ''; ?>">КОМАНДЫ</a>
            <a href="?type=tournaments" class="tab-btn <?php echo ($view_type === 'tournaments') ? 'active' : ''; ?>">ТУРНИРЫ</a>
            <a href="?type=partners" class="tab-btn <?php echo ($view_type === 'partners') ? 'active' : ''; ?>">ПАРТНЕРЫ</a>
            <a href="?type=stats" class="tab-btn <?php echo ($view_type === 'stats') ? 'active' : ''; ?>">СТАТИСТИКА</a>
            <a href="talent_parser.php" class="tab-btn" style="border-color: var(--accent); color: var(--accent);">ПАРСЕР ТАЛАНТОВ (499₽)</a>
        </div>

        <?php if($view_type === 'tournaments'): ?>
            <div style="text-align: center; margin-bottom: 40px;">
                <button class="glass-button primary" onclick="alert('Для размещения турнира (199₽):\nTelegram: @d3f4ulting\nDiscord: d3f4ulting')">КУПИТЬ РЕКЛАМУ ТУРНИРА</button>
            </div>
        <?php endif; ?>

        <main>
            <div class="player-grid">
                <?php if ($view_type === 'stats'): ?>
                    <!-- GLOBAL COUNTERS -->
                    <div class="glass-panel fade-in" style="grid-column: 1/-1; padding: 40px;">
                        <h2 style="margin-bottom: 30px; text-align: center; color: var(--accent-color);">ГЛОБАЛЬНАЯ СТАТИСТИКА</h2>
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px;">
                            <div class="stat-card">
                                <i class="fa-solid fa-users" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_users']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">ИГРОКОВ</div>
                            </div>
                            <div class="stat-card">
                                <i class="fa-solid fa-shield-halved" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_teams']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">КОМАНД</div>
                            </div>
                            <div class="stat-card">
                                <i class="fa-solid fa-trophy" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_tournaments']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">ТУРНИРОВ</div>
                            </div>
                            <div class="stat-card">
                                <i class="fa-solid fa-handshake" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_partners']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">ПАРТНЕРОВ</div>
                            </div>
                            <div class="stat-card">
                                <i class="fa-solid fa-comment-dots" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_messages']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">СООБЩЕНИЙ</div>
                            </div>
                            <div class="stat-card">
                                <i class="fa-solid fa-magnifying-glass" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_active']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">В ПОИСКЕ</div>
                            </div>
                            <div class="stat-card">
                                <i class="fa-solid fa-eye" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_hits']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">ПРОСМОТРОВ</div>
                            </div>
                            <div class="stat-card">
                                <i class="fa-solid fa-clock" style="font-size: 2rem; color: var(--accent); margin-bottom: 15px;"></i>
                                <div style="font-size: 2rem; font-weight: 900;"><?php echo number_format($stats['total_hours_sum']); ?></div>
                                <div style="font-size: 0.8rem; color: var(--text-secondary);">ЧАСОВ В CS2</div>
                            </div>
                        </div>
                    </div>

                    <!-- LEVEL DISTRIBUTION -->
                    <div class="glass-panel fade-in" style="grid-column: span 2; padding: 40px;">
                        <h3 style="margin-bottom: 25px;">Распределение по уровням</h3>
                        <div style="display: flex; align-items: flex-end; gap: 10px; height: 200px; padding-bottom: 20px;">
                            <?php 
                                $max_count = 1;
                                foreach($stats['levels'] as $l) if($l['count'] > $max_count) $max_count = $l['count'];
                                
                                $level_map = [];
                                foreach($stats['levels'] as $l) $level_map[$l['faceit_level']] = $l['count'];

                                for($i=1; $i<=10; $i++):
                                    $count = $level_map[$i] ?? 0;
                                    $height = ($count / $max_count) * 100;
                            ?>
                                <div style="flex: 1; display: flex; flex-direction: column; align-items: center; gap: 10px;">
                                    <div style="font-size: 0.6rem; color: var(--text-dim);"><?php echo $count; ?></div>
                                    <div style="width: 100%; height: <?php echo $height; ?>%; background: var(--accent); border-radius: 4px 4px 0 0; min-height: 2px; opacity: <?php echo 0.3 + ($i/15); ?>;"></div>
                                    <div class="lvl-box lvl-<?php echo $i; ?>" style="width: 25px; height: 25px; font-size: 0.7rem;"><?php echo $i; ?></div>
                                </div>
                            <?php endfor; ?>
                        </div>
                        <div style="display: flex; justify-content: space-around; margin-top: 30px; border-top: 1px solid var(--border); padding-top: 20px;">
                            <div style="text-align: center;">
                                <div style="font-size: 1.2rem; font-weight: 800; color: var(--accent);"><?php echo $stats['avg_elo']; ?></div>
                                <div style="font-size: 0.65rem; color: var(--text-dim);">СРЕДНИЙ ELO</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 1.2rem; font-weight: 800; color: var(--accent);"><?php echo number_format($stats['avg_hours']); ?></div>
                                <div style="font-size: 0.65rem; color: var(--text-dim);">СРЕДНИЕ ЧАСЫ</div>
                            </div>
                            <div style="text-align: center;">
                                <div style="font-size: 1.2rem; font-weight: 800; color: var(--accent);"><?php echo number_format($stats['avg_matches']); ?></div>
                                <div style="font-size: 0.65rem; color: var(--text-dim);">СРЕДНИЕ МАТЧИ</div>
                            </div>
                        </div>
                    </div>

                    <!-- ACTIVITY TRENDS -->
                    <div class="glass-panel fade-in" style="padding: 40px; display: flex; flex-direction: column; justify-content: center; gap: 20px;">
                        <h3 style="margin-bottom: 5px;">Активность (24ч)</h3>
                        <div style="background: rgba(0,255,100,0.05); padding: 20px; border-radius: 15px; border: 1px solid rgba(0,255,100,0.1); text-align: center;">
                            <div style="font-size: 1.8rem; font-weight: 900; color: #0f8;"><?php echo $stats['new_users_24h']; ?></div>
                            <div style="font-size: 0.7rem; color: var(--text-secondary);">НОВЫХ ИГРОКОВ</div>
                        </div>
                        <div style="background: rgba(0,150,255,0.05); padding: 20px; border-radius: 15px; border: 1px solid rgba(0,150,255,0.1); text-align: center;">
                            <div style="font-size: 1.8rem; font-weight: 900; color: #09f;"><?php echo $stats['messages_24h']; ?></div>
                            <div style="font-size: 0.7rem; color: var(--text-secondary);">ОТПРАВЛЕНО СООБЩЕНИЙ</div>
                        </div>
                    </div>

                    <!-- LEADERBOARD -->
                    <div class="glass-panel fade-in" style="grid-column: span 2; padding: 40px;">
                        <h3 style="margin-bottom: 25px;">ТОП 5 ИГРОКОВ</h3>
                        <div style="display: flex; flex-direction: column; gap: 12px;">
                            <?php foreach($stats['top_players'] as $idx => $tp): ?>
                                <div style="display: flex; align-items: center; gap: 20px; padding: 15px; background: rgba(255,255,255,0.02); border-radius: 15px; border: 1px solid var(--border);">
                                    <div style="font-size: 1.2rem; font-weight: 900; color: var(--accent); width: 30px;">#<?php echo $idx+1; ?></div>
                                    <img src="<?php echo htmlspecialchars($tp['avatar']); ?>" style="width: 45px; height: 45px; border-radius: 12px; border: 1px solid var(--accent-color);">
                                    <div style="flex-grow: 1; font-weight: 700;"><?php echo htmlspecialchars($tp['username']); ?></div>
                                    <?php echo render_lvl($tp['faceit_level']); ?>
                                    <div class="stat-badge" style="width: 80px; text-align: center; background: var(--accent-dim); color: var(--accent);">
                                        <?php echo $tp['faceit_elo']; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- ROLE POPULARITY -->
                    <div class="glass-panel fade-in" style="padding: 40px;">
                        <h3 style="margin-bottom: 25px;">Популярные роли</h3>
                        <div style="display: flex; flex-direction: column; gap: 15px;">
                            <?php 
                                $max_role = reset($stats['role_popularity']) ?: 1;
                                foreach($stats['role_popularity'] as $role => $count): 
                                    $w = ($count / $max_role) * 100;
                            ?>
                                <div>
                                    <div style="display: flex; justify-content: space-between; font-size: 0.75rem; margin-bottom: 5px;">
                                        <span style="text-transform: uppercase; font-weight: 700;"><?php echo $role; ?></span>
                                        <span style="color: var(--text-dim);"><?php echo $count; ?> чел.</span>
                                    </div>
                                    <div style="width: 100%; height: 6px; background: rgba(255,255,255,0.05); border-radius: 10px; overflow: hidden;">
                                        <div style="width: <?php echo $w; ?>%; height: 100%; background: var(--accent); box-shadow: 0 0 10px var(--accent);"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- ESEA BREAKDOWN -->
                    <div class="glass-panel fade-in" style="grid-column: 1/-1; padding: 40px;">
                        <h3 style="margin-bottom: 25px; text-align: center;">Дивизионы ESEA</h3>
                        <div style="display: flex; justify-content: center; gap: 15px; flex-wrap: wrap;">
                            <?php foreach($stats['esea'] as $ed): ?>
                                <div style="padding: 20px 40px; background: rgba(255,85,0,0.05); border: 1px solid var(--accent); border-radius: 15px; text-align: center; min-width: 150px;">
                                    <div style="font-size: 0.6rem; color: var(--text-dim); margin-bottom: 5px;">ESEA</div>
                                    <div style="font-weight: 900; text-transform: uppercase; letter-spacing: 1px;"><?php echo $ed['esea_division']; ?></div>
                                    <div style="font-size: 1.5rem; font-weight: 800; color: var(--accent); margin-top: 10px;"><?php echo $ed['count']; ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- RECENT USERS -->
                    <div class="glass-panel fade-in" style="padding: 40px;">
                        <h3 style="margin-bottom: 25px;">Новые лица</h3>
                        <div style="display: flex; flex-direction: column; gap: 15px;">
                            <?php foreach($stats['recent_users'] as $ru): ?>
                                <div style="display: flex; align-items: center; gap: 15px; padding: 10px; background: rgba(255,255,255,0.03); border-radius: 12px; border: 1px solid var(--border);">
                                    <img src="<?php echo htmlspecialchars($ru['avatar']); ?>" style="width: 40px; height: 40px; border-radius: 10px; border: 1px solid var(--accent-color);">
                                    <div style="flex-grow: 1;">
                                        <div style="font-weight: 700; font-size: 0.9rem;"><?php echo htmlspecialchars($ru['username']); ?></div>
                                        <div style="font-size: 0.7rem; color: var(--text-dim);"><?php echo date('d.m.Y H:i', strtotime($ru['created_at'])); ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <style>
                        .stat-card {
                            background: rgba(255,255,255,0.03);
                            padding: 30px;
                            border-radius: 20px;
                            text-align: center;
                            border: 1px solid var(--border);
                            transition: var(--transition);
                        }
                        .stat-card:hover {
                            background: rgba(255,255,255,0.06);
                            transform: translateY(-5px);
                            border-color: var(--accent);
                        }
                    </style>

                <?php elseif ($view_type === 'partners'): ?>
                    <?php foreach ($results as $p): ?>
                        <div class="glass-panel fade-in" style="padding: 40px; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 20px;">
                            <img src="<?php echo htmlspecialchars($p['logo']); ?>" style="max-height: 80px; filter: drop-shadow(0 0 10px var(--accent-glow));">
                            <h3 style="font-size: 1.5rem; font-weight: 800;"><?php echo htmlspecialchars($p['name']); ?></h3>
                            <p style="font-size: 0.85rem; color: var(--text-secondary);"><?php echo htmlspecialchars($p['contact_info'] ?? ''); ?></p>
                            <a href="<?php echo htmlspecialchars($p['link']); ?>" target="_blank" class="glass-button primary" style="width: 100%;">ПЕРЕЙТИ</a>
                        </div>
                    <?php endforeach; ?>

                <?php elseif ($view_type === 'tournaments'): ?>
                    <!-- SPECIAL: ELAIS LEAGUE -->
                    <div class="glass-panel fade-in" style="grid-column: 1/-1; padding: 0; overflow: hidden; display: grid; grid-template-columns: 1fr 1fr; border: 1px solid var(--accent); box-shadow: 0 0 30px rgba(255,77,0,0.15); margin-bottom: 30px;">
                        <div style="position: relative;">
                            <img src="https://placehold.co/800x400/1a1a1a/ff4d00?text=ELAIS+LEAGUE+2026" style="width: 100%; height: 100%; object-fit: cover;">
                            <div style="position: absolute; top: 20px; left: 20px; background: var(--accent); color: #fff; padding: 5px 15px; font-weight: 900; font-size: 0.7rem; border-radius: 5px; box-shadow: 0 0 10px rgba(0,0,0,0.5);">OFFICIAL</div>
                        </div>
                        <div style="padding: 40px; display: flex; flex-direction: column; justify-content: center;">
                            <h2 style="font-size: 2.2rem; font-weight: 900; margin-bottom: 15px; color: #fff;">ELAIS <span style="color: var(--accent);">LEAGUE</span></h2>
                            <div style="display: flex; gap: 15px; margin-bottom: 25px;">
                                <div style="background: rgba(255,255,255,0.05); padding: 10px 20px; border-radius: 10px; text-align: center;">
                                    <div style="font-size: 0.6rem; color: var(--text-dim);">ПРИЗОВОЙ</div>
                                    <div style="font-weight: 900; color: #0f8;">50 000₽</div>
                                </div>
                                <div style="background: rgba(255,255,255,0.05); padding: 10px 20px; border-radius: 10px; text-align: center;">
                                    <div style="font-size: 0.6rem; color: var(--text-dim);">ВЗНОС</div>
                                    <div style="font-weight: 900; color: var(--accent);">1 000₽</div>
                                </div>
                                <div style="background: rgba(255,255,255,0.05); padding: 10px 20px; border-radius: 10px; text-align: center;">
                                    <div style="font-size: 0.6rem; color: var(--text-dim);">ПЕРИОД</div>
                                    <div style="font-weight: 900;">1 МЕСЯЦ</div>
                                </div>
                            </div>
                            <p style="color: var(--text-secondary); line-height: 1.6; margin-bottom: 30px;">
                                Главное киберспортивное событие нашей платформы. Профессиональная сетка, трансляции матчей и лучшие коллективы.
                            </p>
                            <div style="display: flex; gap: 15px;">
                                <a href="tournament_details.php" class="glass-button primary" style="flex-grow: 1; padding: 15px;">ПОДАТЬ ЗАЯВКУ</a>
                                <a href="tournament_details.php#bracket" class="glass-button" style="flex-grow: 1; padding: 15px;">СЕТКА</a>
                            </div>
                        </div>
                    </div>

                    <?php if(empty($results)): ?>
                        <div class="glass-panel" style="grid-column: 1/-1; padding: 60px; text-align: center;">
                            <h3 style="color: var(--text-secondary);">Здесь пока нет активных турниров.</h3>
                            <p style="margin-top: 10px; font-size: 0.9rem;">Станьте первым — разместите свой турнир всего за 199₽!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($results as $t): ?>
                            <div class="glass-panel fade-in" style="padding: 0; overflow: hidden; display: flex; flex-direction: column;">
                                <img src="<?php echo htmlspecialchars($t['image'] ?? 'assets/no-tournament.png'); ?>" style="width: 100%; height: 180px; object-fit: cover;">
                                <div style="padding: 24px; flex-grow: 1; display: flex; flex-direction: column;">
                                    <h3 style="margin-bottom: 10px; font-size: 1.4rem;"><?php echo htmlspecialchars($t['title'] ?? ''); ?></h3>
                                    <div style="display: flex; gap: 10px; margin-bottom: 15px;">
                                        <div class="lvl-box" style="background: var(--accent-dim); color: var(--accent); border: 1px solid var(--accent); font-size: 0.7rem;">
                                            PRIZE: <?php echo htmlspecialchars($t['prize_pool'] ?? ''); ?>
                                        </div>
                                        <div class="lvl-box" style="background: rgba(255,255,255,0.05); font-size: 0.7rem;">
                                            DATE: <?php echo htmlspecialchars($t['start_date'] ?? ''); ?>
                                        </div>
                                    </div>
                                    <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 20px; flex-grow: 1;">
                                        <?php echo htmlspecialchars($t['description'] ?? ''); ?>
                                    </p>
                                    <?php 
                                        $t_link = $t['link'] ?? '#';
                                        $is_internal = ($t['id'] == 1 || ($t['is_internal'] ?? 0) == 1);
                                        if ($is_internal) $t_link = "tournament_details.php?id=" . $t['id'];
                                    ?>
                                    <a href="<?php echo htmlspecialchars($t_link); ?>" <?php echo $is_internal ? '' : 'target="_blank"'; ?> class="glass-button primary" style="width: 100%;">УЧАСТВОВАТЬ</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                <?php else: ?>
                    <?php foreach ($results as $item): ?>
                        <div class="player-card glass-panel fade-in">
                            <script type="application/ld+json">
                            {
                              "@context": "https://schema.org",
                              "@type": "<?php echo ($view_type === 'players' ? 'Person' : 'SportsTeam'); ?>",
                              "name": "<?php echo htmlspecialchars($item['username'] ?? $item['name']); ?>",
                              "description": "<?php echo htmlspecialchars($item['description'] ?? ''); ?>",
                              "image": "<?php echo htmlspecialchars($item['avatar'] ?? $item['logo'] ?? ''); ?>"
                            }
                            </script>
                            <div style="text-align: center;">
                                <?php if ($view_type === 'players'): ?>
                                    <?php $p_stats = json_decode($item['player_stats'] ?? '{"hours":0,"matches":0}', true); ?>
                                    <div style="position: relative; display: inline-block; margin-bottom: 20px;">
                                        <img src="<?php echo htmlspecialchars($item['avatar']); ?>" class="player-avatar" alt="Профиль игрока <?php echo htmlspecialchars($item['username']); ?> CS2" loading="lazy">
                                        <div style="position: absolute; bottom: -5px; right: -5px;"><?php echo render_lvl($item['faceit_level']); ?></div>
                                    </div>
                                    <h3 style="margin-bottom: 5px;"><?php echo htmlspecialchars($item['username']); ?></h3>
                                    
                                    <div style="display: flex; gap: 10px; justify-content: center; margin-bottom: 20px; flex-wrap: wrap;">
                                        <div class="stat-badge"><span class="stat-label">ELO</span><span class="stat-value"><?php echo $item['faceit_elo']; ?></span></div>
                                        <div class="stat-badge"><span class="stat-label">WINRATE</span><span class="stat-value"><?php echo $item['winrate'] ?: '0%'; ?></span></div>
                                    </div>

                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 20px;">
                                        <div class="stat-badge" style="padding: 8px;"><span class="stat-label" style="font-size: 0.55rem;">ЧАСЫ</span><span class="stat-value" style="font-size: 0.85rem;"><?php echo $p_stats['hours'] ?? 0; ?></span></div>
                                        <div class="stat-badge" style="padding: 8px;"><span class="stat-label" style="font-size: 0.55rem;">МАТЧИ</span><span class="stat-value" style="font-size: 0.85rem;"><?php echo $p_stats['matches'] ?? 0; ?></span></div>
                                    </div>

                                    <?php if(($item['esea_division'] ?? 'none') !== 'none'): ?>
                                        <div class="badge-esea" style="margin-bottom: 15px; font-size: 0.6rem; padding: 4px 12px; border-radius: 6px; background: var(--accent-dim); color: var(--accent); border: 1px solid var(--accent); font-weight: 800;">
                                            ESEA <?php echo strtoupper($item['esea_division']); ?>
                                        </div>
                                    <?php endif; ?>

                                <?php else: ?>
                                    <img src="<?php echo $item['logo'] ?? 'https://placehold.co/80x80/1a1a1a/ff4d00?text=TEAM'; ?>" style="width: 80px; height: 80px; border-radius: 20px; margin-bottom: 15px; border: 1px solid var(--accent-color);" alt="Логотип команды <?php echo htmlspecialchars($item['name']); ?> CS2" loading="lazy">
                                    <h3 style="color: var(--accent-color); font-weight: 900;"><?php echo htmlspecialchars($item['name']); ?></h3>
                                    <p style="font-size: 0.7rem; color: #fff; margin-top: 5px;"><?php echo strtoupper($item['ambition']); ?></p>
                                <?php endif; ?>

                                <div style="font-size: 0.75rem; color: var(--text-secondary); margin: 20px 0; line-height: 1.6;">
                                    <?php echo mb_strimwidth(htmlspecialchars($item['description'] ?? ''), 0, 100, "..."); ?>
                                </div>

                                <div style="display: flex; gap: 10px;">
                                    <?php 
                                        $f_link = "https://www.faceit.com/ru/players/" . ($view_type=='players'?$item['faceit_nickname']:$item['owner_name']);
                                        if ($view_type === 'teams' && !empty($item['faceit_link'])) {
                                            $f_link = $item['faceit_link'];
                                        }
                                        
                                        $contacts = json_decode($item['contact_info'] ?? '{"discord":"","telegram":""}', true);
                                        $tg = trim($contacts['telegram'] ?? '');
                                        $dc = trim($contacts['discord'] ?? '');
                                        $contact_msg = "";
                                        if ($tg) $contact_msg .= "Telegram: " . addslashes(htmlspecialchars($tg)) . "\\n";
                                        if ($dc) $contact_msg .= "Discord: " . addslashes(htmlspecialchars($dc)) . "\\n";
                                        if (!$contact_msg) $contact_msg = "Пользователь не указал контакты.";
                                    ?>
                                    <a href="<?php echo $f_link; ?>" target="_blank" class="glass-button" style="flex: 1;">FACEIT</a>
                                    <?php if ($user): ?>
                                        <?php 
                                            $receiver_id = ($view_type === 'players') ? $item['id'] : $item['owner_id'];
                                            $team_id = ($view_type === 'teams') ? $item['id'] : 'null';
                                            $display_name = ($view_type === 'players') ? $item['username'] : $item['name'];
                                        ?>
                                        <button class="glass-button primary" onclick="openMessageModal(<?php echo $receiver_id; ?>, <?php echo $team_id; ?>, '<?php echo addslashes(htmlspecialchars($display_name)); ?>')">НАПИСАТЬ</button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Message Modal -->
    <div id="msgModal" class="modal-overlay" style="display:none;">
        <div class="glass-panel modal-content" style="max-width: 500px; width: 90%; padding: 40px;">
            <h3 id="modalTitle" style="margin-bottom: 20px;">Написать сообщение</h3>
            <input type="hidden" id="msg_receiver_id">
            <input type="hidden" id="msg_team_id">
            <textarea id="msg_content" class="glass-input" style="height: 150px; margin-bottom: 20px;" placeholder="Ваше сообщение..."></textarea>
            <div style="display: flex; gap: 15px;">
                <button class="glass-button" onclick="closeMessageModal()" style="flex: 1;">Отмена</button>
                <button class="glass-button primary" onclick="sendMessage()" style="flex: 1;">Отправить</button>
            </div>
        </div>
    </div>

    <style>
        .modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.8);
            backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 2000;
        }
        .modal-content {
            transform: scale(0.9);
            animation: modalIn 0.3s forwards cubic-bezier(0.16, 1, 0.3, 1);
        }
        @keyframes modalIn {
            to { transform: scale(1); opacity: 1; }
        }
    </style>

    <script>
        function openMessageModal(receiverId, teamId, name) {
            document.getElementById('msg_receiver_id').value = receiverId;
            document.getElementById('msg_team_id').value = teamId === null ? '' : teamId;
            document.getElementById('modalTitle').innerText = 'Сообщение для ' + name;
            document.getElementById('msgModal').style.display = 'flex';
            document.getElementById('msg_content').focus();
        }

        function closeMessageModal() {
            document.getElementById('msgModal').style.display = 'none';
            document.getElementById('msg_content').value = '';
        }

        async function sendMessage() {
            const receiver_id = document.getElementById('msg_receiver_id').value;
            const team_id = document.getElementById('msg_team_id').value;
            const content = document.getElementById('msg_content').value;

            if (!content.trim()) return alert('Введите сообщение');

            const formData = new FormData();
            formData.append('action', 'send');
            formData.append('receiver_id', receiver_id);
            if (team_id) formData.append('team_id', team_id);
            formData.append('content', content);

            try {
                const response = await fetch('messages_handler.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (result.success) {
                    alert('Сообщение отправлено!');
                    closeMessageModal();
                } else {
                    alert('Ошибка: ' + result.error);
                }
            } catch (e) {
                alert('Произошла ошибка при отправке');
            }
        }
    </script>

    <footer class="footer">
        <p>&copy; 2026 Elais Finder. Безопасность и Качество.</p>
    </footer>

    <?php include 'includes/webrtc_global.php'; ?>
</body>
</html>