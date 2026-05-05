<?php 
require_once 'includes/config.php'; 
require_once 'includes/db.php';
$partners = $pdo->query("SELECT * FROM partners LIMIT 6")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Elais Finder - Киберспортивная Экосистема №1</title>
    
    <meta name="google-site-verification" content="Ffb3Xbd3kZ5nBldlodvRzrcCHBuDOV-NY8iEcxo5aNw" />
    <meta name="description" content="Elais Finder — элитная скаутская сеть для игроков и команд CS2. Найти тиммейта, вступить в команду или создать свой турнир. Автоматическая статистика из Steam и FACEIT.">
    <meta name="keywords" content="CS2, CS:GO, поиск команды, поиск игроков, скаутская сеть, FACEIT, ESEA, киберспорт, турниры CS2, найти тиммейта, Elais Finder">
    <meta name="author" content="Elais">
    <meta name="robots" content="index, follow, max-image-preview:large">
    
    <!-- Улучшенный Open Graph для мессенджеров (TG/WA) -->
    <meta property="og:site_name" content="ELAIS FINDER">
    <meta property="og:title" content="🚀 Найди команду в CS2 за 1 минуту!">
    <meta property="og:description" content="Единственная платформа с проверкой часов через Steam API. Статистика FACEIT, турниры и поиск тиммейтов. Жми!">
    <meta property="og:image" content="https://elaisfinder.fun/assets/og-image-main.jpg">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Elais Finder - Поиск Игроков CS2">
    <meta name="twitter:description" content="Элитная скаутская сеть для игроков и команд CS2.">
    
    <link rel="canonical" href="<?php echo SITE_URL; ?>/">
    
    <!-- DNS Preconnect для скорости -->
    <link rel="preconnect" href="https://cdnjs.cloudflare.com">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    
    <meta name="theme-color" content="#ff4d00">

    <!-- Critical CSS Inlined (Optimization) -->
    <style>
        <?php echo file_get_contents('assets/style.css'); ?>
    </style>

    <!-- Async FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" media="print" onload="this.media='all'">
    
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebSite",
      "name": "Elais Finder",
      "url": "<?php echo SITE_URL; ?>",
      "description": "Элитная скаутская сеть для поиска игроков и команд CS2."
    }
    </script>
</head>
<body>
    <div class="container">
        <section class="hero">
            <div class="security-badge"><i class="fa-solid fa-trophy" aria-hidden="true"></i> НОМЕР 1 ДЛЯ ПОИСКА ИГРОКОВ</div>
            <h1>Элитная Скаутская<br>Сеть для CS2.</h1>
            <p>Объединяем профессиональных игроков и амбициозные организации. Создано для нового поколения киберспорта.</p>
            
            <div style="display: flex; gap: 16px; justify-content: center; margin-bottom: 80px;">
                <a href="finder.php?type=players" class="glass-button primary" aria-label="Найти таланты">Найти Таланты</a>
                <a href="auth_handler.php?type=steam" class="glass-button" aria-label="Присоединиться через Steam">Присоединиться</a>
            </div>

            <div class="hero-category-grid">
                <a href="finder.php?type=players" class="category-card glass-panel" aria-label="Раздел для игроков">
                    <i class="fa-solid fa-user-vneck" aria-hidden="true"></i>
                    <h3>Игрокам</h3>
                    <p style="font-size: 0.9rem; color: var(--text-secondary);">Стройте карьеру, демонстрируйте статистику и вступайте в элитные составы.</p>
                </a>
                <a href="finder.php?type=teams" class="category-card glass-panel" aria-label="Раздел для команд">
                    <i class="fa-solid fa-shield-pentaloop" aria-hidden="true"></i>
                    <h3>Командам</h3>
                    <p style="font-size: 0.9rem; color: var(--text-secondary);">Найдите идеального пятого игрока, используя продвинутую аналитику.</p>
                </a>
                <a href="finder.php?type=tournaments" class="category-card glass-panel" style="grid-column: span 2; min-height: 180px;" aria-label="Раздел турниров">
                    <i class="fa-solid fa-trophy-star" style="color: var(--accent);" aria-hidden="true"></i>
                    <h3 style="display: flex; align-items: center; gap: 15px;">Турниры <span class="lvl-box" style="background: var(--accent); color: #000; font-size: 0.6rem; padding: 2px 8px;">AD</span></h3>
                    <p style="font-size: 0.9rem; color: var(--text-secondary);">Участвуйте в топовых событиях или разместите свой турнир.</p>
                </a>
            </div>

            <div class="login-card glass-panel" style="margin-top: 60px; padding: 40px; border-color: var(--accent); max-width: 600px; margin-left: auto; margin-right: auto;">
                <h4 style="margin-bottom: 15px; color: var(--accent); font-weight: 800; letter-spacing: 1px;">РЕКЛАМА ВАШЕГО ТУРНИРА</h4>
                <p style="margin-bottom: 25px; font-size: 0.9rem; color: var(--text-secondary);">Размещение в категории «Турниры» всего за <b style="color: #fff; font-size: 1.1rem;">199₽</b></p>
                <div style="display: flex; gap: 15px; justify-content: center; margin-bottom: 30px;">
                    <a href="https://t.me/d3f4ulting" target="_blank" class="glass-button" aria-label="Связаться в Telegram"><i class="fa-brands fa-telegram" aria-hidden="true"></i> @d3f4ulting</a>
                    <button class="glass-button" onclick="alert('Discord: d3f4ulting')" aria-label="Скопировать Discord"><i class="fa-brands fa-discord" aria-hidden="true"></i> d3f4ulting</button>
                </div>
                <div class="auth-buttons" style="border-top: 1px solid var(--border); margin-top: 20px; padding-top: 25px;">
                    <a href="auth_handler.php?type=steam" class="glass-button primary" style="width: 100%; padding: 18px; font-size: 1rem;" aria-label="Войти через Steam"><i class="fa-brands fa-steam" style="margin-right: 12px;" aria-hidden="true"></i> ВОЙТИ ЧЕРЕЗ STEAM</a>
                </div>
            </div>

            <div class="partners-section" style="margin-top: 100px; width: 100%;">
                <div class="partners-grid">
                    <?php foreach($partners as $p): ?>
                        <a href="<?php echo $p['link']; ?>" target="_blank" class="partner-item" aria-label="Партнер <?php echo htmlspecialchars($p['name']); ?>">
                            <img src="<?php echo $p['logo']; ?>" alt="Логотип партнера <?php echo htmlspecialchars($p['name']); ?>" style="max-height: 40px;" loading="lazy">
                        </a>
                    <?php endforeach; ?>
                    <?php if(empty($partners)): ?>
                        <div class="partner-item" style="font-weight: 800; font-size: 1.5rem;">ELais ORG</div>
                        <div class="partner-item" style="font-weight: 800; font-size: 1.5rem;">FACEIT</div>
                        <div class="partner-item" style="font-weight: 800; font-size: 1.5rem;">STEAM</div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- FAQ Section for SEO -->
            <div class="glass-panel" style="margin-top: 100px; padding: 60px; text-align: left;">
                <h2 style="margin-bottom: 40px; text-align: center; color: var(--accent);">ЧАСТЫЕ ВОПРОСЫ (FAQ)</h2>
                <div style="display: grid; gap: 30px;">
                    <div class="faq-item">
                        <h4 style="color: #fff; margin-bottom: 10px;">Как найти команду в CS2?</h4>
                        <p style="font-size: 0.9rem; color: var(--text-secondary);">Перейдите в раздел «Команды», используйте фильтры по уровню FACEIT и амбициям. Вы можете написать владельцу команды напрямую через нашу систему сообщений.</p>
                    </div>
                    <div class="faq-item">
                        <h4 style="color: #fff; margin-bottom: 10px;">Откуда берутся данные о часах и ELO?</h4>
                        <p style="font-size: 0.9rem; color: var(--text-secondary);">Мы используем официальные API Steam и FACEIT. Данные обновляются автоматически при каждом входе пользователя на сайт, что исключает подделку статистики.</p>
                    </div>
                    <div class="faq-item">
                        <h4 style="color: #fff; margin-bottom: 10px;">Как попасть в ТОП игроков?</h4>
                        <p style="font-size: 0.9rem; color: var(--text-secondary);">В рейтинг попадают игроки с самым высоким показателем FACEIT ELO. Поддерживайте высокую активность и побеждайте в матчах, чтобы занять место в пятерке лучших.</p>
                    </div>
                </div>
                
                <!-- FAQ Schema Markup -->
                <script type="application/ld+json">
                {
                  "@context": "https://schema.org",
                  "@type": "FAQPage",
                  "mainEntity": [{
                    "@type": "Question",
                    "name": "Как найти команду в CS2?",
                    "acceptedAnswer": {
                      "@type": "Answer",
                      "text": "Перейдите в раздел «Команды», используйте фильтры по уровню FACEIT и амбициям. Вы можете написать владельцу команды напрямую через нашу систему сообщений."
                    }
                  }, {
                    "@type": "Question",
                    "name": "Откуда берутся данные о часах и ELO?",
                    "acceptedAnswer": {
                      "@type": "Answer",
                      "text": "Мы используем официальные API Steam и FACEIT. Данные обновляются автоматически при каждом входе пользователя на сайт."
                    }
                  }]
                }
                </script>
            </div>
        </section>
    </div>
    <footer class="footer">
        <p>&copy; 2026 Elais Finder. Экосистема №1 для киберспорта.</p>
    </footer>
</body>
</html>
