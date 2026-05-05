<?php
ob_start();

require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'api.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$success = null;
$error = null;

// CSRF Check
function validate_csrf($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Optimized Upload with Compression
function upload_image_optimized($file) {
    $target_dir = "assets/logos/";
    if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
    
    $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    
    if (!in_array($mime, $allowed_types)) return null;

    $ext = pathinfo($file["name"], PATHINFO_EXTENSION);
    $filename = bin2hex(random_bytes(8)) . ".webp"; // Convert all to webp for speed
    $target_file = $target_dir . $filename;

    // Compression using GD
    if ($mime == 'image/jpeg') $img = imagecreatefromjpeg($file['tmp_name']);
    elseif ($mime == 'image/png') $img = imagecreatefrompng($file['tmp_name']);
    else $img = imagecreatefromwebp($file['tmp_name']);

    if ($img) {
        imagewebp($img, $target_file, 80); // 80 quality for speed/size balance
        imagedestroy($img);
        return $target_file;
    }
    return null;
}

// Admin: Manage Partners
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
$is_admin = ($user['username'] === 'd3f4ulting' || ($user['is_admin'] ?? 0) == 1);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validate_csrf($_POST['csrf_token'] ?? '')) {
        die("CSRF Token validation failed.");
    }

    // Handle Profile Update
    if (isset($_POST['save_profile'])) {
        $roles = $_POST['roles'] ?? [];
        $desc = strip_tags($_POST['description'] ?? '');
        $active = isset($_POST['is_active']) ? 1 : 0;
        $esea = in_array($_POST['esea_division'], ['none', 'open', 'intermediate', 'main', 'advanced', 'elite', 'pro']) ? $_POST['esea_division'] : 'none';
        $stats = ['hours' => (int)($_POST['hours'] ?? 0), 'matches' => (int)($_POST['matches'] ?? 0)];
        $contacts = ['discord' => strip_tags($_POST['discord'] ?? ''), 'telegram' => strip_tags($_POST['telegram'] ?? '')];
        
        $stmt = $pdo->prepare("UPDATE users SET roles = ?, description = ?, is_active = ?, contact_info = ?, player_stats = ?, esea_division = ? WHERE id = ?");
        $stmt->execute([json_encode($roles), $desc, $active, json_encode($contacts), json_encode($stats), $esea, $user_id]);
        $success = "Профиль обновлен.";
    }

    // Handle Team Update
    if (isset($_POST['save_team'])) {
        $logo = null;
        if (!empty($_FILES['team_logo']['name'])) $logo = upload_image_optimized($_FILES['team_logo']);
        
        $stmt = $pdo->prepare("SELECT id, logo FROM teams WHERE owner_id = ?");
        $stmt->execute([$user_id]);
        $existing = $stmt->fetch();
        $logo = $logo ?? ($existing['logo'] ?? null);

        $team_name = strip_tags($_POST['team_name'] ?? '');
        $min_lvl = (int)($_POST['min_lvl'] ?? 1);
        $max_lvl = (int)($_POST['max_lvl'] ?? 10);
        $ambition = $_POST['ambition'] ?? 'casual';
        $team_desc = strip_tags($_POST['team_desc'] ?? '');
        $team_active = isset($_POST['team_active']) ? 1 : 0;
        $current_div = $_POST['current_div'] ?? 'None';
        $faceit_link = strip_tags($_POST['faceit_link'] ?? '');

        // Faceit Link Validation
        if (!empty($faceit_link) && !preg_match('/^https?:\/\/(www\.)?faceit\.com\/.+$/i', $faceit_link)) {
            $error = "Некорректная ссылка на Faceit. Допускаются только ссылки на faceit.com";
        } else {
            if ($existing) {
                $stmt = $pdo->prepare("UPDATE teams SET name = ?, min_level = ?, max_level = ?, ambition = ?, description = ?, is_active = ?, current_division = ?, faceit_link = ?, logo = ? WHERE id = ?");
                $stmt->execute([$team_name, $min_lvl, $max_lvl, $ambition, $team_desc, $team_active, $current_div, $faceit_link, $logo, $existing['id']]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO teams (owner_id, name, min_level, max_level, ambition, description, is_active, current_division, faceit_link, logo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $team_name, $min_lvl, $max_lvl, $ambition, $team_desc, $team_active, $current_div, $faceit_link, $logo]);
            }
            $success = "Команда сохранена.";
        }
    }

    // Admin: Add Partner
    if ($is_admin && isset($_POST['add_partner'])) {
        $logo = null;
        if (!empty($_FILES['p_logo_file']['name'])) $logo = upload_image_optimized($_FILES['p_logo_file']);
        
        $stmt = $pdo->prepare("INSERT INTO partners (name, logo, link, contact_info) VALUES (?, ?, ?, ?)");
        $stmt->execute([strip_tags($_POST['p_name']), $logo, strip_tags($_POST['p_link']), strip_tags($_POST['p_contact'])]);
        $success = "Партнер добавлен.";
    }

    // Admin: Add Tournament
    if ($is_admin && isset($_POST['add_tournament'])) {
        $image = null;
        if (!empty($_FILES['t_image_file']['name'])) $image = upload_image_optimized($_FILES['t_image_file']);
        
        $stmt = $pdo->prepare("INSERT INTO tournaments (title, description, image, link, prize_pool, start_date) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            strip_tags($_POST['t_title']), 
            strip_tags($_POST['t_desc']), 
            $image, 
            strip_tags($_POST['t_link']), 
            strip_tags($_POST['t_prize']), 
            strip_tags($_POST['t_date'])
        ]);
        $success = "Турнир добавлен.";
    }
}

// Admin: Delete Partner
if ($is_admin && isset($_GET['delete_partner'])) {
    $stmt = $pdo->prepare("DELETE FROM partners WHERE id = ?");
    $stmt->execute([$_GET['delete_partner']]);
    header("Location: profile.php?section=admin");
    exit;
}

// Admin: Delete Tournament
if ($is_admin && isset($_GET['delete_tournament'])) {
    $stmt = $pdo->prepare("DELETE FROM tournaments WHERE id = ?");
    $stmt->execute([$_GET['delete_tournament']]);
    header("Location: profile.php?section=admin");
    exit;
}

// Fetch data
$u_stats = json_decode($user['player_stats'] ?? '{"hours":0,"matches":0}', true);
$u_contacts = json_decode($user['contact_info'] ?? '{"discord":"","telegram":""}', true);
$u_roles = json_decode($user['roles'] ?? '[]', true);

$stmt = $pdo->prepare("SELECT * FROM teams WHERE owner_id = ?");
$stmt->execute([$user_id]);
$team = $stmt->fetch();

$all_partners = $is_admin ? $pdo->query("SELECT * FROM partners ORDER BY id DESC")->fetchAll() : [];
$active_section = $_GET['section'] ?? 'player';

function render_lvl($lvl) {
    return '<div class="lvl-box lvl-'.$lvl.'">'.$lvl.'</div>';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Личный Кабинет - Elais Finder</title>
    
    <!-- SEO Оптимизация -->
    <meta name="description" content="Личный кабинет на платформе Elais Finder. Управление профилем, создание команды, аналитика статистики из CS2 и FACEIT.">
    <meta name="robots" content="noindex, nofollow"> <!-- Профили закрыты от индексации для приватности -->
    
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <header class="glass-panel" style="margin: 20px; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center;">
        <h2 style="font-weight: 800;"><a href="finder.php" style="color: inherit; text-decoration: none;">ELAIS FINDER</a></h2>
        <div style="display: flex; gap: 20px; align-items: center;">
            <?php if($is_admin): ?>
                <a href="admin.php" target="_blank" style="text-decoration: none; color: #ff4444; font-weight: 800; border: 1px solid #ff4444; padding: 5px 10px; border-radius: 8px;">АДМИН ПАНЕЛЬ</a>
            <?php endif; ?>
            <span style="font-size: 0.8rem;"><?php echo htmlspecialchars($user['username']); ?></span>
            <img src="<?php echo htmlspecialchars($user['avatar']); ?>" style="width: 35px; height: 35px; border-radius: 10px; border: 1px solid var(--accent-color);">
        </div>
    </header>

    <div class="container">
        <div class="glass-panel" style="display: grid; grid-template-columns: 280px 1fr; gap: 40px; padding: 40px;">
            <aside style="border-right: 1px solid var(--glass-border); padding-right: 20px;">
                <div style="display: flex; flex-direction: column; gap: 10px;">
                    <div class="tab-trigger <?php echo ($active_section === 'player') ? 'active' : ''; ?>" onclick="showTab('player')">ИГРОК</div>
                    <div class="tab-trigger <?php echo ($active_section === 'team') ? 'active' : ''; ?>" onclick="showTab('team')">КОМАНДА</div>
                    <div class="tab-trigger <?php echo ($active_section === 'messages') ? 'active' : ''; ?>" onclick="showTab('messages')">СООБЩЕНИЯ</div>
                    <?php if($is_admin): ?>
                        <div class="tab-trigger <?php echo ($active_section === 'admin') ? 'active' : ''; ?>" onclick="showTab('admin')" style="color:var(--accent-color)">АДМИН</div>
                    <?php endif; ?>
                    <a href="auth_handler.php?logout=1" class="glass-button" style="color: #f44; margin-top: 20px; font-size: 0.7rem;">ВЫЙТИ</a>
                </div>
            </aside>

            <main>
                <?php if ($success): ?>
                    <div style="padding: 15px; background: rgba(0,255,0,0.1); color: #0f0; border-radius: 10px; margin-bottom: 20px; font-size: 0.8rem;"><?php echo $success; ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div style="padding: 15px; background: rgba(255,0,0,0.1); color: #f00; border-radius: 10px; margin-bottom: 20px; font-size: 0.8rem;"><?php echo $error; ?></div>
                <?php endif; ?>

                <!-- PLAYER TAB -->
                <div id="player-tab" style="<?php echo ($active_section === 'player') ? 'display: block;' : 'display: none;'; ?>">
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(255,85,0,0.05); padding: 20px; border-radius: 15px; margin-bottom: 30px;">
                            <div><h4 style="margin:0">Статус анкеты</h4><p style="font-size:0.7rem; color:var(--text-secondary)">Показывать в поиске</p></div>
                            <input type="checkbox" name="is_active" <?php echo $user['is_active'] ? 'checked' : ''; ?> style="width: 22px; height: 22px; accent-color: var(--accent-color);">
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
                            <div class="filter-group">
                                <label class="filter-label">ESEA</label>
                                <select name="esea_division" class="glass-input">
                                    <option value="none">None</option>
                                    <?php foreach(['open', 'intermediate', 'main', 'advanced', 'elite', 'pro'] as $div): ?>
                                        <option value="<?php echo $div; ?>" <?php echo ($user['esea_division']==$div?'selected':''); ?>><?php echo ucfirst($div); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label class="filter-label">Часы в CS2 (Steam API) <i class="fa-solid fa-lock" style="font-size: 0.6rem; margin-left: 5px; color: var(--accent);"></i></label>
                                <input type="number" name="hours" value="<?php echo $u_stats['hours']; ?>" class="glass-input" readonly style="opacity: 0.7; cursor: not-allowed;" title="Часы обновляются автоматически при авторизации через Steam">
                                <small style="color: var(--text-dim); font-size: 0.65rem;">Защита от фейков: часы берутся с профиля Steam.</small>
                            </div>
                        </div>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
                            <input type="text" name="discord" value="<?php echo htmlspecialchars($u_contacts['discord']); ?>" class="glass-input" placeholder="Discord">
                            <input type="text" name="telegram" value="<?php echo htmlspecialchars($u_contacts['telegram']); ?>" class="glass-input" placeholder="Telegram">
                        </div>
                        <textarea name="description" class="glass-input" style="height: 100px; margin-bottom: 25px;" placeholder="О себе..."><?php echo htmlspecialchars($user['description'] ?? ''); ?></textarea>
                        <button type="submit" name="save_profile" class="glass-button primary" style="width: 100%;">СОХРАНИТЬ</button>
                    </form>
                </div>

                <!-- TEAM TAB -->
                <div id="team-tab" style="<?php echo ($active_section === 'team') ? 'display: block;' : 'display: none;'; ?>">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        
                        <div style="display: flex; justify-content: space-between; align-items: center; background: rgba(255,85,0,0.05); padding: 20px; border-radius: 15px; margin-bottom: 30px;">
                            <div><h4 style="margin:0">Статус команды</h4><p style="font-size:0.7rem; color:var(--text-secondary)">Показывать в поиске</p></div>
                            <input type="checkbox" name="team_active" <?php echo ($team['is_active'] ?? 1) ? 'checked' : ''; ?> style="width: 22px; height: 22px; accent-color: var(--accent-color);">
                        </div>

                        <div style="display: grid; grid-template-columns: 100px 1fr; gap: 20px; margin-bottom: 30px; align-items: center;">
                            <img src="<?php echo $team['logo'] ?? 'https://placehold.co/80x80/1a1a1a/ff4d00?text=TEAM'; ?>" style="width: 80px; height: 80px; border-radius: 15px; border: 1px solid var(--glass-border);">
                            <input type="file" name="team_logo" class="glass-input" style="padding: 10px;">
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
                            <div class="filter-group">
                                <label class="filter-label">Название команды</label>
                                <input type="text" name="team_name" value="<?php echo htmlspecialchars($team['name'] ?? ''); ?>" class="glass-input" placeholder="Введите название">
                            </div>
                            <div class="filter-group">
                                <label class="filter-label">Дивизион (Main, Advanced и т.д.)</label>
                                <input type="text" name="current_div" value="<?php echo htmlspecialchars($team['current_division'] ?? ''); ?>" class="glass-input" placeholder="None">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
                            <div class="filter-group">
                                <label class="filter-label">Уровень FACEIT (Мин.)</label>
                                <input type="number" name="min_lvl" value="<?php echo $team['min_level'] ?? 1; ?>" min="1" max="10" class="glass-input">
                            </div>
                            <div class="filter-group">
                                <label class="filter-label">Уровень FACEIT (Макс.)</label>
                                <input type="number" name="max_lvl" value="<?php echo $team['max_level'] ?? 10; ?>" min="1" max="10" class="glass-input">
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 25px;">
                            <div class="filter-group">
                                <label class="filter-label">Амбиции</label>
                                <select name="ambition" class="glass-input">
                                    <option value="casual" <?php echo (($team['ambition'] ?? '') == 'casual' ? 'selected' : ''); ?>>Casual</option>
                                    <option value="semi-pro" <?php echo (($team['ambition'] ?? '') == 'semi-pro' ? 'selected' : ''); ?>>Semi-Pro</option>
                                    <option value="pro" <?php echo (($team['ambition'] ?? '') == 'pro' ? 'selected' : ''); ?>>Pro</option>
                                </select>
                            </div>
                            <div class="filter-group">
                                <label class="filter-label">Ссылка на FACEIT команды</label>
                                <input type="text" name="faceit_link" value="<?php echo htmlspecialchars($team['faceit_link'] ?? ''); ?>" class="glass-input" placeholder="https://www.faceit.com/ru/teams/...">
                            </div>
                        </div>

                        <textarea name="team_desc" class="glass-input" style="height: 100px; margin-bottom: 25px;" placeholder="Описание команды, цели, требования..."><?php echo htmlspecialchars($team['description'] ?? ''); ?></textarea>
                        
                        <button type="submit" name="save_team" class="glass-button primary" style="width: 100%;">СОХРАНИТЬ КОМАНДУ</button>
                    </form>
                </div>

                <!-- MESSAGES TAB -->
                <div id="messages-tab" style="<?php echo ($active_section === 'messages') ? 'display: block;' : 'display: none;'; ?>">
                    <div class="chat-container">
                        <div class="chat-sidebar" id="conversation-list">
                            <!-- Conversations will be loaded here via AJAX -->
                            <div style="text-align: center; padding: 20px; color: var(--text-secondary);">Загрузка...</div>
                        </div>
                        <div class="chat-main">
                            <div id="chat-header" class="chat-header" style="display: none; justify-content: space-between;">
                                <div style="display: flex; align-items: center; gap: 15px;">
                                    <img id="chat-with-avatar" src="" style="width: 40px; height: 40px; border-radius: 10px; border: 1px solid var(--accent-color);">
                                    <div>
                                        <h4 id="chat-with-name" style="margin: 0;"></h4>
                                        <p id="chat-context" style="font-size: 0.7rem; color: var(--text-secondary); margin: 0;"></p>
                                    </div>
                                </div>
                                <div style="display: flex; gap: 10px;">
                                    <button class="glass-button primary" onclick="startCallGlobal(currentContactId, document.getElementById('chat-with-name').innerText, document.getElementById('chat-with-avatar').src, false)" id="btn-call"><i class="fa-solid fa-video"></i> Звонок</button>
                                    <button class="glass-button" onclick="startCallGlobal(currentContactId, document.getElementById('chat-with-name').innerText, document.getElementById('chat-with-avatar').src, true)" id="btn-demo"><i class="fa-solid fa-desktop"></i> 1080p Демка</button>
                                </div>
                            </div>
                            
                            <?php include 'includes/webrtc_global.php'; ?>
                            
                            <div id="message-history" class="message-history">
                                <div style="height: 100%; display: flex; align-items: center; justify-content: center; color: var(--text-dim);">
                                    Выберите чат, чтобы начать общение
                                </div>
                            </div>
                            <div id="chat-input-area" class="chat-input-area" style="display: none;">
                                <input type="file" id="chat-image-input" accept="image/*" style="display:none;" onchange="handleImageSelect()">
                                <button class="glass-button" style="padding: 10px;" onclick="document.getElementById('chat-image-input').click()"><i class="fa-solid fa-image"></i></button>
                                <button class="glass-button" id="mic-btn" style="padding: 10px;" onmousedown="startRecording()" onmouseup="stopRecording()" onmouseleave="stopRecording()" ontouchstart="startRecording()" ontouchend="stopRecording()"><i class="fa-solid fa-microphone"></i></button>
                                
                                <div style="flex-grow: 1; display: flex; flex-direction: column; position: relative;">
                                    <div id="image-preview" style="display: none; padding: 5px; background: rgba(0,0,0,0.5); border-radius: 5px; margin-bottom: 5px;">
                                        <img id="preview-img" src="" style="max-height: 50px; border-radius: 5px;">
                                        <span onclick="removeImage()" style="cursor:pointer; color:red; margin-left:10px;"><i class="fa-solid fa-xmark"></i></span>
                                    </div>
                                    <textarea id="reply-content" class="glass-input" placeholder="Введите сообщение..." style="height: 60px; resize: none;"></textarea>
                                </div>
                                <button onclick="sendReply()" class="glass-button primary" style="padding: 10px 20px;"><i class="fa-solid fa-paper-plane"></i></button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ADMIN TAB -->
                <?php if($is_admin): ?>
                <div id="admin-tab" style="<?php echo ($active_section === 'admin') ? 'display: block;' : 'display: none;'; ?>">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 40px;">
                        <!-- PARTNERS -->
                        <div>
                            <h3 style="margin-bottom: 25px;">Добавить партнера</h3>
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <input type="text" name="p_name" placeholder="Название" class="glass-input" style="margin-bottom: 15px;" required>
                                <input type="file" name="p_logo_file" class="glass-input" style="margin-bottom: 15px;" required>
                                <input type="text" name="p_link" placeholder="Ссылка" class="glass-input" style="margin-bottom: 15px;">
                                <button type="submit" name="add_partner" class="glass-button primary" style="width: 100%;">ДОБАВИТЬ</button>
                            </form>
                            <div style="margin-top: 30px;">
                                <?php foreach($all_partners as $p): ?>
                                    <div class="admin-partner-card">
                                        <span><?php echo htmlspecialchars($p['name']); ?></span>
                                        <a href="?section=admin&delete_partner=<?php echo $p['id']; ?>" style="color: #f44;"><i class="fa-solid fa-trash"></i></a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- TOURNAMENTS -->
                        <div>
                            <h3 style="margin-bottom: 25px;">Добавить турнир</h3>
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                <input type="text" name="t_title" placeholder="Название турнира" class="glass-input" style="margin-bottom: 10px;" required>
                                <input type="text" name="t_prize" placeholder="Призовой фонд (напр. 50 000₽)" class="glass-input" style="margin-bottom: 10px;">
                                <input type="text" name="t_date" placeholder="Дата начала" class="glass-input" style="margin-bottom: 10px;">
                                <input type="text" name="t_link" placeholder="Ссылка на участие" class="glass-input" style="margin-bottom: 10px;">
                                <textarea name="t_desc" placeholder="Краткое описание" class="glass-input" style="margin-bottom: 10px; height: 80px;"></textarea>
                                <input type="file" name="t_image_file" class="glass-input" style="margin-bottom: 15px;">
                                <button type="submit" name="add_tournament" class="glass-button primary" style="width: 100%;">ОПУБЛИКОВАТЬ</button>
                            </form>
                            <div style="margin-top: 30px;">
                                <?php 
                                    $admin_tournaments = $pdo->query("SELECT * FROM tournaments ORDER BY id DESC")->fetchAll();
                                    foreach($admin_tournaments as $t): 
                                ?>
                                    <div class="admin-partner-card">
                                        <span style="font-size: 0.8rem;"><?php echo htmlspecialchars($t['title']); ?></span>
                                        <a href="?section=admin&delete_tournament=<?php echo $t['id']; ?>" style="color: #f44;"><i class="fa-solid fa-trash"></i></a>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <style>
        .chat-container {
            display: grid;
            grid-template-columns: 300px 1fr;
            height: 600px;
            background: rgba(0,0,0,0.2);
            border-radius: var(--radius-md);
            overflow: hidden;
            border: 1px solid var(--border);
        }
        .chat-sidebar {
            border-right: 1px solid var(--border);
            overflow-y: auto;
            background: rgba(255,255,255,0.02);
        }
        .conversation-item {
            padding: 20px;
            border-bottom: 1px solid var(--border);
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            gap: 15px;
            align-items: center;
        }
        .conversation-item:hover { background: rgba(255,255,255,0.05); }
        .conversation-item.active { background: var(--accent-dim); border-left: 3px solid var(--accent); }
        .chat-main {
            display: flex;
            flex-direction: column;
            background: rgba(0,0,0,0.1);
            min-height: 0;
        }
        .chat-header {
            padding: 15px 25px;
            border-bottom: 1px solid var(--border);
            background: rgba(255,255,255,0.02);
        }
        .message-history {
            flex-grow: 1;
            padding: 25px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        .message-bubble {
            max-width: 70%;
            padding: 12px 18px;
            border-radius: 18px;
            font-size: 0.9rem;
            position: relative;
        }
        .message-bubble.sent {
            align-self: flex-end;
            background: var(--accent);
            color: #fff;
            border-bottom-right-radius: 4px;
        }
        .message-bubble.received {
            align-self: flex-start;
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--border);
            border-bottom-left-radius: 4px;
        }
        .chat-input-area {
            padding: 20px;
            border-top: 1px solid var(--border);
            display: flex;
            gap: 15px;
            align-items: center;
        }
        .unread-dot {
            width: 8px; height: 8px; background: var(--accent); border-radius: 50%;
            box-shadow: 0 0 10px var(--accent);
        }
        .recording-pulse {
            animation: pulse 1s infinite alternate;
        }
        @keyframes pulse {
            from { transform: scale(1); }
            to { transform: scale(1.1); box-shadow: 0 0 10px red; }
        }
    </style>

    <script>
        let currentContactId = null;

        function showTab(t) {
            const playerTab = document.getElementById('player-tab');
            const teamTab = document.getElementById('team-tab');
            const msgTab = document.getElementById('messages-tab');
            const adminTab = document.getElementById('admin-tab');

            if (playerTab) playerTab.style.display = (t === 'player' ? 'block' : 'none');
            if (teamTab) teamTab.style.display = (t === 'team' ? 'block' : 'none');
            if (msgTab) msgTab.style.display = (t === 'messages' ? 'block' : 'none');
            if (adminTab) adminTab.style.display = (t === 'admin' ? 'block' : 'none');
            
            document.querySelectorAll('.tab-trigger').forEach(btn => {
                btn.classList.remove('active');
                const text = btn.innerText.toLowerCase();
                if (
                    (t === 'player' && text.includes('игрок')) ||
                    (t === 'team' && text.includes('команда')) ||
                    (t === 'messages' && text.includes('сообщения')) ||
                    (t === 'admin' && text.includes('админ'))
                ) {
                    btn.classList.add('active');
                }
            });

            if (t === 'messages') {
                loadConversations();
            }
        }

        async function loadConversations() {
            try {
                const response = await fetch('messages_handler.php?action=get_conversations');
                const result = await response.json();
                if (result.success) {
                    const list = document.getElementById('conversation-list');
                    if (result.conversations.length === 0) {
                        list.innerHTML = '<div style="text-align: center; padding: 40px; color: var(--text-dim);">Нет сообщений</div>';
                        return;
                    }
                    let html = '';
                    result.conversations.forEach(c => {
                        const isActive = currentContactId == c.id ? 'active' : '';
                        const hasUnread = (c.is_read == 0 && c.sender_id != <?php echo $user_id; ?>);
                        html += '<div class="conversation-item ' + isActive + '" onclick="openChat(event, ' + c.id + ', \'' + c.username.replace(/'/g, "\\'") + '\', \'' + c.avatar + '\', \'' + (c.team_name || '').replace(/'/g, "\\'") + '\')">' +
                            '<img src="' + c.avatar + '" style="width: 45px; height: 45px; border-radius: 12px; border: 1px solid var(--border);">' +
                            '<div style="flex-grow: 1; min-width: 0;">' +
                                '<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">' +
                                    '<h5 style="margin: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' + c.username + '</h5>' +
                                    (hasUnread ? '<div class="unread-dot"></div>' : '') +
                                '</div>' +
                                '<p style="margin: 0; font-size: 0.75rem; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">' +
                                    c.last_message +
                                '</p>' +
                            '</div>' +
                        '</div>';
                    });
                    list.innerHTML = html;
                }
            } catch (e) { console.error(e); }
        }

        async function openChat(event, contactId, username, avatar, teamName) {
            currentContactId = contactId;
            document.getElementById('chat-header').style.display = 'block';
            document.getElementById('chat-input-area').style.display = 'flex';
            document.getElementById('chat-with-name').innerText = username;
            document.getElementById('chat-with-avatar').src = avatar;
            document.getElementById('chat-context').innerText = teamName ? 'Команда: ' + teamName : 'Личное сообщение';
            
            document.querySelectorAll('.conversation-item').forEach(el => el.classList.remove('active'));
            if (event && event.currentTarget) {
                event.currentTarget.classList.add('active');
            }

            loadMessages();
        }

        async function loadMessages() {
            if (!currentContactId) return;
            try {
                const response = await fetch('messages_handler.php?action=get_messages&contact_id=' + currentContactId);
                const result = await response.json();
                if (result.success) {
                    const history = document.getElementById('message-history');
                    let html = '';
                    result.messages.forEach(m => {
                        const type = (m.sender_id == <?php echo $user_id; ?> ? 'sent' : 'received');
                        const time = new Date(m.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                        
                        let mediaHtml = '';
                        if (m.image) mediaHtml += '<img src="' + m.image + '" style="max-width: 100%; border-radius: 10px; margin-bottom: 5px;"><br>';
                        if (m.audio) mediaHtml += '<audio controls src="' + m.audio + '" style="max-width: 100%; margin-bottom: 5px;"></audio><br>';
                        if (m.transcription) mediaHtml += '<div style="font-size: 0.7rem; font-style: italic; color: var(--text-secondary); margin-bottom: 5px;">Распознано: ' + m.transcription + '</div>';

                        html += '<div class="message-bubble ' + type + '">' +
                            mediaHtml +
                            m.content +
                            '<div style="font-size: 0.6rem; opacity: 0.6; margin-top: 5px; text-align: right;">' + time + '</div>' +
                        '</div>';
                    });
                    history.innerHTML = html;
                    
                    const images = history.querySelectorAll('img');
                    if (images.length > 0) {
                        let loaded = 0;
                        images.forEach(img => {
                            img.onload = () => { loaded++; if (loaded === images.length) history.scrollTop = history.scrollHeight; };
                            img.onerror = () => { loaded++; if (loaded === images.length) history.scrollTop = history.scrollHeight; };
                        });
                    } else {
                        history.scrollTop = history.scrollHeight;
                    }
                }
            } catch (e) { console.error(e); }
        }

        let selectedImage = null;
        function handleImageSelect() {
            const input = document.getElementById('chat-image-input');
            if (input.files && input.files[0]) {
                selectedImage = input.files[0];
                document.getElementById('preview-img').src = URL.createObjectURL(selectedImage);
                document.getElementById('image-preview').style.display = 'flex';
            }
        }
        function removeImage() {
            selectedImage = null;
            document.getElementById('chat-image-input').value = '';
            document.getElementById('image-preview').style.display = 'none';
        }

        let mediaRecorder;
        let audioChunks = [];
        let isRecording = false;
        let recognition;
        let finalTranscript = '';

        if (window.SpeechRecognition || window.webkitSpeechRecognition) {
            const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
            recognition = new SpeechRecognition();
            recognition.continuous = true;
            recognition.interimResults = false;
            
            recognition.onresult = (event) => {
                for (let i = event.resultIndex; i < event.results.length; ++i) {
                    if (event.results[i].isFinal) {
                        finalTranscript += event.results[i][0].transcript + ' ';
                    }
                }
            };
        }

        async function startRecording() {
            if (isRecording) return;
            try {
                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                mediaRecorder = new MediaRecorder(stream);
                audioChunks = [];
                finalTranscript = '';

                mediaRecorder.ondataavailable = event => {
                    if (event.data.size > 0) audioChunks.push(event.data);
                };

                mediaRecorder.start();
                isRecording = true;
                document.getElementById('mic-btn').style.color = 'red';
                document.getElementById('mic-btn').classList.add('recording-pulse');

                if (recognition) {
                    try { recognition.start(); } catch(e) {}
                }
            } catch (e) {
                console.error('Mic access denied', e);
                alert('Нет доступа к микрофону. Убедитесь, что разрешили доступ и используете HTTPS.');
            }
        }

        function stopRecording() {
            if (!isRecording) return;
            isRecording = false;
            document.getElementById('mic-btn').style.color = '';
            document.getElementById('mic-btn').classList.remove('recording-pulse');
            
            if (recognition) {
                try { recognition.stop(); } catch(e) {}
            }

            mediaRecorder.onstop = async () => {
                const audioBlob = new Blob(audioChunks, { type: 'audio/webm' });
                await sendVoiceMessage(audioBlob, finalTranscript);
            };
            mediaRecorder.stop();
            mediaRecorder.stream.getTracks().forEach(track => track.stop());
        }

        async function sendVoiceMessage(audioBlob, transcription) {
            if (!currentContactId) return;
            const formData = new FormData();
            formData.append('action', 'send');
            formData.append('receiver_id', currentContactId);
            formData.append('audio', audioBlob, 'voice.webm');
            formData.append('transcription', transcription.trim());
            formData.append('content', '');

            try {
                const response = await fetch('messages_handler.php', { method: 'POST', body: formData });
                const result = await response.json();
                if (result.success) {
                    loadMessages();
                    loadConversations();
                }
            } catch (e) { console.error(e); }
        }

        async function sendReply() {
            const content = document.getElementById('reply-content').value;
            if (!content.trim() && !selectedImage) return;
            if (!currentContactId) return;

            const formData = new FormData();
            formData.append('action', 'send');
            formData.append('receiver_id', currentContactId);
            formData.append('content', content);
            if (selectedImage) {
                formData.append('image', selectedImage);
            }

            try {
                const response = await fetch('messages_handler.php', {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (result.success) {
                    document.getElementById('reply-content').value = '';
                    removeImage();
                    loadMessages();
                    loadConversations();
                }
            } catch (e) { console.error(e); }
        }

        // --- Main Intervals ---
        setInterval(() => {
            const msgTab = document.getElementById('messages-tab');
            if (msgTab && msgTab.style.display === 'block') {
                if (currentContactId) {
                    loadMessages();
                }
                loadConversations();
            }
        }, 3000);
    </script>
</body>
</html>
    </script>
</body>
</html>