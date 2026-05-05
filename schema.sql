CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    steam_id VARCHAR(255) UNIQUE DEFAULT NULL,
    faceit_id VARCHAR(255) UNIQUE DEFAULT NULL,
    username VARCHAR(255) NOT NULL,
    avatar VARCHAR(255) DEFAULT NULL,
    faceit_nickname VARCHAR(255) DEFAULT NULL,
    faceit_elo INT DEFAULT 0,
    faceit_level INT DEFAULT 1,
    winrate VARCHAR(10) DEFAULT '0%',
    roles JSON DEFAULT NULL,
    description TEXT DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 0,
    is_admin TINYINT(1) DEFAULT 0,
    contact_info JSON DEFAULT NULL,
    player_stats JSON DEFAULT NULL, -- Stores hours, matches, trophies
    esea_division ENUM('none', 'open', 'intermediate', 'main', 'advanced', 'elite', 'pro') DEFAULT 'none',
    experience_level ENUM('beginner', 'intermediate', 'advanced', 'semi-pro', 'pro') DEFAULT 'beginner',
    prime_time VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Set d3f4ulting as admin (will be handled in code as well via username check for safety)
-- UPDATE users SET is_admin = 1 WHERE username = 'd3f4ulting';

CREATE TABLE IF NOT EXISTS partners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    logo VARCHAR(255) DEFAULT NULL,
    link VARCHAR(255) DEFAULT NULL,
    contact_info TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS teams (
    id INT AUTO_INCREMENT PRIMARY KEY,
    owner_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    logo VARCHAR(255) DEFAULT NULL,
    min_level INT DEFAULT 1,
    max_level INT DEFAULT 10,
    required_roles JSON DEFAULT NULL,
    current_division VARCHAR(255) DEFAULT 'None',
    faceit_link VARCHAR(255) DEFAULT NULL,
    benefits JSON DEFAULT NULL, -- ExitLag, Pracc, Fees, etc.
    ambition ENUM('casual', 'semi-pro', 'pro') DEFAULT 'casual',
    description TEXT DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    team_id INT DEFAULT NULL,
    content TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS tournaments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    image VARCHAR(255) DEFAULT NULL,
    link VARCHAR(255) DEFAULT NULL,
    prize_pool VARCHAR(255) DEFAULT NULL,
    start_date VARCHAR(255) DEFAULT NULL,
    entry_fee VARCHAR(255) DEFAULT '0',
    duration VARCHAR(255) DEFAULT '1 месяц',
    is_internal TINYINT(1) DEFAULT 0,
    bracket_data JSON DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS tournament_applications (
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
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tournament_participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tournament_id INT NOT NULL,
    team_name VARCHAR(255) NOT NULL,
    points INT DEFAULT 0,
    matches_played INT DEFAULT 0,
    wins INT DEFAULT 0,
    losses INT DEFAULT 0,
    logo VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (tournament_id) REFERENCES tournaments(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS site_visits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    visitor_ip VARCHAR(45),
    visit_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
