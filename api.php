<?php
require_once 'includes/config.php';
require_once 'includes/db.php';

/**
 * Elais Finder API Proxy
 * Handles communication with FACEIT Data API using the Server-side Key.
 */

function faceit_api_request($endpoint) {
    if (!defined('FACEIT_SERVER_KEY')) return null;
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

    if ($http_code !== 200) {
        return null;
    }

    return json_decode($response, true);
}

function get_player_by_steam_id($steam_id) {
    return faceit_api_request("players?game=cs2&game_player_id=" . $steam_id);
}

function get_player_stats($player_id) {
    return faceit_api_request("players/" . $player_id . "/stats/cs2");
}

function calculate_winrate($player_id) {
    $stats = faceit_api_request("players/" . $player_id . "/stats/cs2");
    if (!$stats) return "0%";
    return ($stats['lifetime']['Win Rate %'] ?? '0') . '%';
}

function get_steam_cs2_hours($steam_id) {
    if (!$steam_id || !defined('STEAM_API_KEY') || empty(STEAM_API_KEY)) return 0;
    
    $url = "https://api.steampowered.com/IPlayerService/GetOwnedGames/v0001/?key=" . STEAM_API_KEY . "&steamid=" . $steam_id . "&format=json";
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code !== 200 || !$response) {
        return 0;
    }

    $data = json_decode($response, true);
    if (isset($data['response']['games']) && is_array($data['response']['games'])) {
        foreach ($data['response']['games'] as $game) {
            if ($game['appid'] == 730) {
                return round($game['playtime_forever'] / 60);
            }
        }
    }
    return 0;
}

// Internal routing for the proxy (only if called directly as an API)
if (isset($_GET['action']) && basename($_SERVER['PHP_SELF']) == 'api.php') {
    header('Content-Type: application/json');
    $action = $_GET['action'];
    
    switch ($action) {
        case 'fetch_faceit_by_steam':
            $steam_id = $_GET['steam_id'] ?? '';
            if (!$steam_id) die(json_encode(['error' => 'Missing steam_id']));
            echo json_encode(get_player_by_steam_id($steam_id));
            break;
            
        case 'refresh_user':
            $user_id = $_GET['user_id'] ?? '';
            // Logic to update DB with fresh data
            echo json_encode(['success' => true]);
            break;
            
        default:
            echo json_encode(['error' => 'Invalid action']);
            break;
    }
}
?>
