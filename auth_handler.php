<?php
ob_start();
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'api.php';

header('Content-Type: text/html; charset=utf-8');

// Logout logic
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

$type = $_GET['type'] ?? '';

if ($type === 'steam') {
    handle_steam_auth();
} elseif ($type === 'faceit') {
    handle_faceit_auth();
} else {
    header('Location: index.php');
    exit;
}

/**
 * STEAM AUTHENTICATION
 */
function handle_steam_auth() {
    global $pdo;
    $openid_url = 'https://steamcommunity.com/openid/login';
    
    if (!isset($_GET['openid_assoc_handle']) && !isset($_GET['openid_claimed_id'])) {
        $params = [
            'openid.ns' => 'http://specs.openid.net/auth/2.0',
            'openid.mode' => 'checkid_setup',
            'openid.return_to' => STEAM_RETURN_URL,
            'openid.realm' => SITE_URL,
            'openid.identity' => 'http://specs.openid.net/auth/2.0/identifier_select',
            'openid.claimed_id' => 'http://specs.openid.net/auth/2.0/identifier_select',
        ];
        header('Location: ' . $openid_url . '?' . http_build_query($params));
        exit;
    } else {
        if ($_GET['openid_mode'] === 'id_res') {
            $claimed_id = $_GET['openid_claimed_id'];
            $steam_id = str_replace('https://steamcommunity.com/openid/id/', '', $claimed_id);
            
            $steam_info_url = "https://api.steampowered.com/ISteamUser/GetPlayerSummaries/v0002/?key=" . STEAM_API_KEY . "&steamids=" . $steam_id;
            $steam_data = json_decode(file_get_contents($steam_info_url), true);
            $player = $steam_data['response']['players'][0];
            
            $username = $player['personaname'];
            $avatar = $player['avatarfull'];

            $stmt = $pdo->prepare("INSERT INTO users (steam_id, username, avatar) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE username = ?, avatar = ?");
            $stmt->execute([$steam_id, $username, $avatar, $username, $avatar]);
            
            $faceit_data = get_player_by_steam_id($steam_id);
            $p_stats = ['hours' => 0, 'matches' => 0];
            
            // Auto-fetch real CS2 hours from Steam
            $real_hours = get_steam_cs2_hours($steam_id);
            if ($real_hours > 0) {
                $p_stats['hours'] = $real_hours;
            }

            if ($faceit_data) {
                $f_id = $faceit_data['player_id'];
                $f_nick = $faceit_data['nickname'];
                $f_elo = $faceit_data['games']['cs2']['faceit_elo'] ?? 0;
                $f_lvl = $faceit_data['games']['cs2']['skill_level'] ?? 1;
                $winrate = calculate_winrate($f_id);
                
                // Fetch Faceit matches count if possible (simplified here)
                $f_stats = get_player_stats($f_id);
                if (isset($f_stats['lifetime']['Matches'])) {
                    $p_stats['matches'] = (int)$f_stats['lifetime']['Matches'];
                }
                
                $stmt = $pdo->prepare("UPDATE users SET faceit_id = ?, faceit_nickname = ?, faceit_elo = ?, faceit_level = ?, winrate = ?, player_stats = ? WHERE steam_id = ?");
                $stmt->execute([$f_id, $f_nick, $f_elo, $f_lvl, $winrate, json_encode($p_stats), $steam_id]);
            } else {
                // Just update hours if no faceit
                $stmt = $pdo->prepare("UPDATE users SET player_stats = ? WHERE steam_id = ?");
                $stmt->execute([json_encode($p_stats), $steam_id]);
            }

            $stmt = $pdo->prepare("SELECT id FROM users WHERE steam_id = ?");
            $stmt->execute([$steam_id]);
            $_SESSION['user_id'] = $stmt->fetchColumn();
            
            header('Location: finder.php');
            exit;
        }
    }
}

/**
 * FACEIT AUTHENTICATION
 */
function handle_faceit_auth() {
    global $pdo;
    if (!isset($_GET['code'])) {
        $verifier = bin2hex(random_bytes(32));
        $_SESSION['faceit_code_verifier'] = $verifier;
        
        $challenge = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode(hash('sha256', $verifier, true)));
        
        $params = [
            'client_id' => FACEIT_CLIENT_ID,
            'response_type' => 'code',
            'redirect_uri' => FACEIT_REDIRECT_URI,
            'scope' => 'openid profile',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256'
        ];
        
        $auth_url = 'https://accounts.faceit.com/?' . http_build_query($params);
        header('Location: ' . $auth_url);
        exit;
    } else {
        $code = $_GET['code'];
        $verifier = $_SESSION['faceit_code_verifier'] ?? '';
        
        $ch = curl_init('https://api.faceit.com/auth/v1/oauth/token');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => FACEIT_REDIRECT_URI,
            'code_verifier' => $verifier,
            'client_id' => FACEIT_CLIENT_ID,
            'client_secret' => FACEIT_CLIENT_SECRET
        ]));
        
        $response = json_decode(curl_exec($ch), true);
        curl_close($ch);
        
        if (isset($response['access_token'])) {
            $access_token = $response['access_token'];
            
            $ch = curl_init('https://api.faceit.com/auth/v1/resources/userinfo');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $access_token]);
            $user_info = json_decode(curl_exec($ch), true);
            curl_close($ch);
            
            $faceit_id = $user_info['guid'];
            $nickname = $user_info['nickname'];
            $avatar = $user_info['picture'] ?? null;
            
            $details = faceit_api_request("players/" . $faceit_id);
            $f_elo = $details['games']['cs2']['faceit_elo'] ?? 0;
            $f_lvl = $details['games']['cs2']['skill_level'] ?? 1;
            $winrate = calculate_winrate($faceit_id);

            $stmt = $pdo->prepare("INSERT INTO users (faceit_id, username, avatar, faceit_nickname, faceit_elo, faceit_level, winrate) 
                                   VALUES (?, ?, ?, ?, ?, ?, ?) 
                                   ON DUPLICATE KEY UPDATE username = ?, avatar = ?, faceit_nickname = ?, faceit_elo = ?, faceit_level = ?, winrate = ?");
            $stmt->execute([
                $faceit_id, $nickname, $avatar, $nickname, $f_elo, $f_lvl, $winrate,
                $nickname, $avatar, $nickname, $f_elo, $f_lvl, $winrate
            ]);

            $stmt = $pdo->prepare("SELECT id FROM users WHERE faceit_id = ?");
            $stmt->execute([$faceit_id]);
            $_SESSION['user_id'] = $stmt->fetchColumn();
            
            header('Location: finder.php');
            exit;
        } else {
            // Error handling
            header('Location: index.php?error=faceit_auth_failed');
            exit;
        }
    }
}
?>
