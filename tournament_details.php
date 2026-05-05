<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$user_id = $_SESSION['user_id'] ?? null;
$tournament_id = $_GET['id'] ?? 'elais-league';

// Fetch current user if logged in
$user = null;
if ($user_id) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();
}

// Hardcoded tournament settings as requested
$max_slots = 32;
$entry_fee = 350;
$total_collected = $max_slots * $entry_fee; // 11200
$prize_pool = 9520; // 11200 - 15% (1680)

$participants = $pdo->query("SELECT * FROM tournament_participants WHERE tournament_id = 1 ORDER BY points DESC, wins DESC")->fetchAll();
$occupied_slots = count($participants);
$free_slots = max(0, $max_slots - $occupied_slots);

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply'])) {
    if (!$user_id) {
        $error = "Войдите через Steam, чтобы подать заявку.";
    } elseif ($occupied_slots >= $max_slots) {
        $error = "Извините, все слоты на турнир уже заняты.";
    } else {
        $team_name = strip_tags($_POST['team_name']);
        $team_link = strip_tags($_POST['team_link']);
        $p1 = strip_tags($_POST['p1']);
        $p2 = strip_tags($_POST['p2']);
        $p3 = strip_tags($_POST['p3']);
        $p4 = strip_tags($_POST['p4']);
        $p5 = strip_tags($_POST['p5']);
        $sub1 = strip_tags($_POST['sub1']);
        $sub2 = strip_tags($_POST['sub2']);
        $coach = strip_tags($_POST['coach']);

        if (empty($team_name) || empty($p1) || empty($p2) || empty($p3) || empty($p4) || empty($p5)) {
            $error = "Пожалуйста, заполните все обязательные поля (Название и 5 основных игроков).";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO tournament_applications 
                    (tournament_id, user_id, team_name, team_link, player1_faceit, player2_faceit, player3_faceit, player4_faceit, player5_faceit, sub1_faceit, sub2_faceit, coach_faceit) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([1, $user_id, $team_name, $team_link, $p1, $p2, $p3, $p4, $p5, $sub1, $sub2, $coach]);
                $success = "Ваша заявка на Elais League принята! Администратор свяжется с вами в ближайшее время.";
            } catch (PDOException $e) {
                $error = "Ошибка при сохранении заявки: " . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Elais League - Детали и Регистрация</title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .tab-btn {
            background: none; border: none; color: var(--text-secondary); padding: 15px 30px;
            font-weight: 700; cursor: pointer; border-bottom: 2px solid transparent; transition: var(--transition);
        }
        .tab-btn.active {
            color: #fff; background: var(--accent); border-radius: 12px; box-shadow: 0 5px 15px var(--accent-glow);
        }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 768px) { .form-grid { grid-template-columns: 1fr; } }
        
        .player-card {
            background: rgba(255,255,255,0.03); border: 1px solid var(--border); border-radius: 15px;
            padding: 20px; display: flex; align-items: center; gap: 15px; transition: 0.3s;
        }
        .player-card:hover { border-color: var(--accent); transform: translateY(-5px); background: rgba(255,77,0,0.05); }
        .lvl-badge { background: #000; color: #fff; padding: 2px 8px; border-radius: 4px; font-weight: 900; font-size: 0.7rem; border: 1px solid #333; }
        
        .regulations-content { line-height: 1.8; color: var(--text-secondary); font-size: 0.95rem; }
        .regulations-content h4 { color: #fff; margin-top: 25px; margin-bottom: 10px; border-left: 3px solid var(--accent); padding-left: 15px; }
    </style>
</head>
<body>
    <header class="glass-panel" style="margin: 20px; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; position: sticky; top: 20px; z-index: 1000;">
        <h2 style="font-weight: 800;"><a href="finder.php" style="color: inherit; text-decoration: none;">ELAIS FINDER</a></h2>
        <div style="display: flex; gap: 20px; align-items: center;">
            <a href="finder.php?type=tournaments" class="glass-button"><i class="fa-solid fa-arrow-left"></i> НАЗАД К ТУРНИРАМ</a>
            <?php if($user): ?>
                <img src="<?php echo htmlspecialchars($user['avatar']); ?>" style="width: 35px; height: 35px; border-radius: 10px; border: 1px solid var(--accent-color);">
            <?php endif; ?>
        </div>
    </header>

    <div class="container" style="max-width: 1100px; margin-bottom: 100px;">
        <div class="glass-panel fade-in" style="padding: 40px; margin-top: 20px;">
            <div style="text-align: center; margin-bottom: 40px;">
                <div style="display: inline-block; background: var(--accent); color: #fff; padding: 4px 12px; border-radius: 5px; font-weight: 900; font-size: 0.7rem; margin-bottom: 15px; letter-spacing: 1px; box-shadow: 0 0 10px rgba(0,0,0,0.5);">OFFICIAL PROJECT LEAGUE</div>
                <h1 style="font-size: 3rem; font-weight: 900; color: #fff; margin-bottom: 10px;">ELAIS <span style="color: var(--accent);">LEAGUE</span></h1>
                
                <div style="display: flex; justify-content: center; gap: 20px; margin-top: 40px; flex-wrap: wrap;">
                    <div class="stat-box" style="background: rgba(0,255,100,0.03); border-color: rgba(0,255,100,0.1); min-width: 180px; padding: 25px;">
                        <div style="font-size: 0.65rem; color: #0f8; font-weight: 800; text-transform: uppercase;">Призовой фонд</div>
                        <div style="font-size: 1.8rem; font-weight: 900; color: #0f8; margin-top: 5px;"><?php echo number_format($prize_pool, 0, '.', ' '); ?>₽</div>
                    </div>
                    <div class="stat-box" style="background: rgba(255,77,0,0.03); border-color: rgba(255,77,0,0.1); min-width: 180px; padding: 25px;">
                        <div style="font-size: 0.65rem; color: var(--accent); font-weight: 800; text-transform: uppercase;">Слотов осталось</div>
                        <div style="font-size: 1.8rem; font-weight: 900; color: var(--accent); margin-top: 5px;"><?php echo $free_slots; ?> / <?php echo $max_slots; ?></div>
                    </div>
                    <div class="stat-box" style="background: rgba(255,255,255,0.03); border-color: rgba(255,255,255,0.05); min-width: 180px; padding: 25px;">
                        <div style="font-size: 0.65rem; color: var(--text-dim); font-weight: 800; text-transform: uppercase;">Взнос</div>
                        <div style="font-size: 1.8rem; font-weight: 900; color: #fff; margin-top: 5px;"><?php echo number_format($entry_fee, 0, '.', ' '); ?>₽</div>
                    </div>
                </div>
            </div>

            <div class="tabs-nav" style="margin: 40px 0; display: flex; justify-content: center; border-bottom: 1px solid var(--border);">
                <button id="btn-bracket" class="tab-btn active" onclick="showSec('bracket')">СЕТКА</button>
                <button id="btn-regulations" class="tab-btn" onclick="showSec('regulations')">РЕГЛАМЕНТ</button>
                <button id="btn-stats" class="tab-btn" onclick="showSec('stats')">СТАТИСТИКА</button>
                <button id="btn-apply" class="tab-btn" onclick="showSec('apply')">РЕГИСТРАЦИЯ</button>
            </div>

            <!-- BRACKET SECTION -->
            <div id="sec-bracket">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
                    <h3>Турнирная таблица</h3>
                </div>
                <div class="glass-panel" style="padding: 0; overflow: hidden; border: 1px solid var(--border);">
                    <table style="width: 100%; border-collapse: collapse; text-align: left;">
                        <thead>
                            <tr style="background: rgba(255,255,255,0.02); border-bottom: 1px solid var(--border);">
                                <th style="padding: 20px; font-size: 0.7rem; color: var(--text-dim);">МЕСТО</th>
                                <th style="padding: 20px; font-size: 0.7rem; color: var(--text-dim);">КОМАНДА</th>
                                <th style="padding: 20px; font-size: 0.7rem; color: var(--text-dim); text-align: center;">ИГРЫ</th>
                                <th style="padding: 20px; font-size: 0.7rem; color: var(--text-dim); text-align: center; color: var(--accent);">ОЧКИ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(empty($participants)): ?>
                                <tr><td colspan="4" style="padding: 60px; text-align: center; color: var(--text-dim);">Сетка пуста.</td></tr>
                            <?php else: ?>
                                <?php foreach($participants as $idx => $p): ?>
                                    <tr style="border-bottom: 1px solid var(--border);">
                                        <td style="padding: 20px; font-weight: 900; color: <?php echo $idx < 3 ? 'var(--accent)' : 'inherit'; ?>;">#<?php echo $idx + 1; ?></td>
                                        <td style="padding: 20px;"><div style="display: flex; align-items: center; gap: 15px;"><img src="<?php echo $p['logo'] ?: 'https://placehold.co/32x32/1a1a1a/ff4d00?text=T'; ?>" style="width: 32px; height: 32px; border-radius: 8px;"><b><?php echo htmlspecialchars($p['team_name']); ?></b></div></td>
                                        <td style="padding: 20px; text-align: center;"><?php echo $p['matches_played']; ?></td>
                                        <td style="padding: 20px; text-align: center; font-weight: 900; color: var(--accent);"><?php echo $p['points']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- REGULATIONS SECTION -->
            <div id="sec-regulations" style="display: none;">
                <div class="regulations-content">
                    <h3>Регламент Elais League</h3>
                    
                    <h4>1. Формат турнира</h4>
                    <p>Турнир проводится по системе Group Stage + Playoffs. Все матчи группового этапа — BO1. Плей-офф проводится по системе Double Elimination.</p>
                    
                    <h4>2. Участники и слоты</h4>
                    <p>Максимальное количество команд: 32. Взнос с каждой команды составляет <?php echo number_format($entry_fee, 0, '.', ' '); ?> рублей. Регистрация считается подтвержденной только после оплаты взноса.</p>
                    
                    <h4>3. Призовой фонд</h4>
                    <p>Общий призовой фонд формируется из взносов участников за вычетом комиссии организатора (15%). При полном заполнении слотов призовой фонд составляет <?php echo number_format($prize_pool, 0, '.', ' '); ?> рублей.</p>
                    
                    <h4>4. Игровой процесс</h4>
                    <p>Игры проходят на платформе FACEIT. Использование любых сторонних программ, дающих преимущество (читы, скрипты), карается немедленной дисквалификацией всей команды без возврата взноса.</p>
                    
                    <h4>5. Технические поражения</h4>
                    <p>Опоздание на матч более чем на 15 минут без уважительной причины влечет за собой техническое поражение в текущем матче.</p>
                </div>
            </div>

            <!-- STATS SECTION -->
            <div id="sec-stats" style="display: none;">
                <h3 style="margin-bottom: 25px;">Статистика игроков</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px;">
                    <?php 
                        $has_player_stats = false;
                        foreach($participants as $p) {
                            $stats = json_decode($p['player_stats'] ?? '[]', true);
                            if(!empty($stats)) {
                                $has_player_stats = true;
                                foreach($stats as $ps) {
                                    echo '<div class="player-card">';
                                    echo '<img src="'.($ps['avatar'] ?: 'https://placehold.co/40x40/1a1a1a/fff?text=?').'" style="width: 40px; height: 40px; border-radius: 10px;">';
                                    echo '<div style="flex: 1;"><div style="font-weight: 700; color: #fff;">'.$ps['nickname'].'</div><div style="font-size: 0.7rem; color: var(--text-dim);">'.$p['team_name'].'</div></div>';
                                    echo '<div style="text-align: right;"><div style="font-weight: 900; color: var(--accent);">'.($ps['kd'] ?? '0.00').' K/D</div><div class="lvl-badge">LVL '.($ps['level'] ?? 1).'</div></div>';
                                    echo '</div>';
                                }
                            }
                        }
                        if(!$has_player_stats) echo '<div style="grid-column: 1/-1; padding: 40px; text-align: center; color: var(--text-dim);">Статистика будет доступна после начала игр.</div>';
                    ?>
                </div>
            </div>

            <!-- APPLY SECTION -->
            <div id="sec-apply" style="display: none;">
                <?php if ($success): ?><div style="padding: 20px; background: rgba(0,255,0,0.05); color: #0f8; border-radius: 15px; margin-bottom: 30px; border: 1px solid rgba(0,255,100,0.2); text-align: center;"><?php echo $success; ?></div><?php endif; ?>
                <?php if ($error): ?><div style="padding: 20px; background: rgba(255,0,0,0.05); color: #f44; border-radius: 15px; margin-bottom: 30px; border: 1px solid rgba(255,0,0,0.2); text-align: center;"><?php echo $error; ?></div><?php endif; ?>

                <form method="POST" style="max-width: 800px; margin: 0 auto;">
                    <div class="glass-panel" style="padding: 30px; margin-bottom: 30px;">
                        <h3 style="margin-bottom: 25px;"><i class="fa-solid fa-trophy" style="color: var(--accent);"></i> Регистрация</h3>
                        <div class="form-grid">
                            <input type="text" name="team_name" class="glass-input" placeholder="Название команды" required>
                            <input type="text" name="team_link" class="glass-input" placeholder="Faceit Team Link" required>
                        </div>
                    </div>
                    <div class="glass-panel" style="padding: 30px; margin-bottom: 30px;">
                        <h4 style="margin-bottom: 20px; color: var(--accent);">Состав (Faceit Links)</h4>
                        <div class="form-grid">
                            <input type="text" name="p1" class="glass-input" placeholder="Игрок 1 (Cap) *" required>
                            <input type="text" name="p2" class="glass-input" placeholder="Игрок 2 *" required>
                            <input type="text" name="p3" class="glass-input" placeholder="Игрок 3 *" required>
                            <input type="text" name="p4" class="glass-input" placeholder="Игрок 4 *" required>
                            <input type="text" name="p5" class="glass-input" placeholder="Игрок 5 *" required>
                        </div>
                    </div>
                    <div style="text-align: center;">
                        <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 25px;">Взнос: <b><?php echo number_format($entry_fee, 0, '.', ' '); ?>₽</b></p>
                        <button type="submit" name="apply" class="glass-button primary" style="width: 100%; padding: 20px; font-weight: 900;">ОТПРАВИТЬ ЗАЯВКУ</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function showSec(id) {
            document.getElementById('sec-bracket').style.display = id === 'bracket' ? 'block' : 'none';
            document.getElementById('sec-regulations').style.display = id === 'regulations' ? 'block' : 'none';
            document.getElementById('sec-stats').style.display = id === 'stats' ? 'block' : 'none';
            document.getElementById('sec-apply').style.display = id === 'apply' ? 'block' : 'none';
            
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            document.getElementById('btn-' + id).classList.add('active');
            window.scrollTo({ top: 400, behavior: 'smooth' });
        }
    </script>
</body>
</html>
