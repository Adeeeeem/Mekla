<?php
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

require_once 'config/database.php';

$lang = $_GET['lang'] ?? $_COOKIE['lang'] ?? 'tn';

if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'fr', 'ar', 'tn'])) {
    setcookie('lang', $_GET['lang'], time() + (86400 * 30), '/');
}
$langFile = __DIR__ . '/lang/' . $lang . '.json';
$labels = file_exists($langFile) ? json_decode(file_get_contents($langFile), true) : [];
$defaultLabels = json_decode(file_get_contents(__DIR__ . '/lang/en.json'), true);
$l = array_merge($defaultLabels, $labels);

$governorates = [];
$categories = [];
$dietary = [];
$restaurants = [];

try {
    $db = new Database();
    $conn = $db->getConnection();

    $stmt = $conn->query("SELECT id, name FROM gouvernorats ORDER BY id");
    $governorates = $stmt->fetchAll();

    $stmt = $conn->query("SELECT id, category_key FROM restaurant_categories ORDER BY category_key");
    $categories = $stmt->fetchAll();
    
    $stmt = $conn->query("SELECT id, dietary_key FROM restaurant_dietary_options ORDER BY id");
    $dietary = $stmt->fetchAll();

    $stmt = $conn->query("
        SELECT r.id, r.name, r.average_rating, p.name as place, g.name as governorate,
               COALESCE(gp.name, g.name) as region, r.address,
               STRING_AGG(DISTINCT rc.category_key, ',') as categories,
               STRING_AGG(DISTINCT rd.dietary_key, ',') as dietary
        FROM restaurants r
        JOIN places p ON r.place_id = p.id
        JOIN gouvernorats g ON p.gouvernorat_id = g.id
        LEFT JOIN gouvernorats gp ON g.parent_id = gp.id
        LEFT JOIN restaurant_categories_junction rcj ON r.id = rcj.restaurant_id
        LEFT JOIN restaurant_categories rc ON rcj.category_id = rc.id
        LEFT JOIN restaurant_dietary_junction rdj ON r.id = rdj.restaurant_id
        LEFT JOIN restaurant_dietary_options rd ON rdj.dietary_id = rd.id
        GROUP BY r.id, r.name, r.average_rating, p.name, g.name, gp.name
        ORDER BY r.name
    ");
    $restaurants = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($l['title']) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Playfair+Display:wght@700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --orange: #FF6B35;
            --orange-dark: #E8551F;
            --orange-light: #FFA26B;
            --amber: #FFB800;
            --ink: #2C1E16;
            --muted: #8A6F5E;
            --cream: #FFF6EE;
            --card: #FFFFFF;
            --shadow: 0 10px 30px rgba(255, 107, 53, 0.12);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: var(--cream);
            color: var(--ink);
            min-height: 100vh; display: flex; flex-direction: column;
        }
        h1, h2, .display { font-family: 'Playfair Display', Georgia, serif; }

        /* ===== HERO ===== */
        .hero {
            position: relative; overflow: hidden;
            background: linear-gradient(135deg, var(--orange) 0%, var(--orange-light) 100%);
            color: #fff; text-align: center;
            padding: 56px 20px 70px;
            border-bottom-left-radius: 34px; border-bottom-right-radius: 34px;
            box-shadow: 0 12px 40px rgba(255, 107, 53, 0.35);
        }
        .hero::before {
            content: '🥘'; position: absolute; top: -30px; left: -20px;
            font-size: 160px; opacity: 0.18; transform: rotate(-20deg);
        }
        .hero::after {
            content: '🍔'; position: absolute; bottom: -45px; right: -25px;
            font-size: 170px; opacity: 0.18; transform: rotate(15deg);
        }
        .hero .emojis { font-size: 52px; letter-spacing: 8px; margin-bottom: 8px; filter: drop-shadow(0 6px 12px rgba(0,0,0,0.15)); }
        .hero h1 { font-size: clamp(2rem, 6vw, 3.4rem); font-weight: 800; letter-spacing: 0.5px; }
        .hero h1 span { display: block; font-size: clamp(1rem, 3vw, 1.25rem); font-weight: 400; font-family: 'Poppins', sans-serif; opacity: 0.95; margin-top: 10px; }

        .container { width: 94%; max-width: none; margin: -34px auto 0; padding: 0 3% 40px; flex: 1; position: relative; z-index: 2; }

        .app-layout { display: grid; grid-template-columns: 24% 1fr; gap: 28px; align-items: start; margin-top: 26px; }
        .filters { position: sticky; top: 20px; align-self: start; display: flex; flex-direction: column; gap: 10px; max-height: calc(100vh - 40px); overflow-y: auto; padding-right: 4px; }
        .filters .filter-group { min-width: 0; }
        .results { min-width: 0; }
        .results .count { margin-top: 4px; }

        /* ===== SEARCH ===== */
        .search-box {
            display: flex; gap: 10px; padding: 10px; background: #fff;
            border-radius: 60px; box-shadow: var(--shadow);
        }
        .search-box input {
            flex: 1; padding: 14px 22px; font-size: 16px; color: var(--ink);
            border: none; outline: none; background: transparent; font-family: inherit;
        }
        .search-box button {
            padding: 14px 34px; font-size: 16px; font-weight: 700; color: #fff;
            background: linear-gradient(135deg, var(--orange), var(--orange-dark));
            border: none; border-radius: 50px; cursor: pointer; transition: transform 0.15s, box-shadow 0.15s;
            box-shadow: 0 6px 18px rgba(255, 107, 53, 0.4); font-family: inherit;
        }
        .search-box button:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(255, 107, 53, 0.5); }

        /* ===== FILTERS ===== */
        .filters { display: flex; flex-direction: column; gap: 10px; }
        .filter-group { margin-bottom: 8px; background: #fff; border-radius: 14px; padding: 12px 16px; box-shadow: 0 2px 8px rgba(60,30,10,0.06); }
        .filter-group.collapsed .filter-options { display: none; }
        .filter-group .filter-options { transition: opacity 0.15s; }
        .filter-group.collapsed .filter-options { opacity: 0; }
        .filter-label {
            display: flex; align-items: center; cursor: pointer; user-select: none;
            font-weight: 600; color: var(--ink); font-size: 0.95rem; text-transform: uppercase; letter-spacing: 0.5px;
        }
        .filter-label::before { content: ''; width: 8px; height: 8px; border-radius: 50%; background: var(--orange); box-shadow: 0 0 0 4px rgba(255,107,53,0.18); flex: 0 0 auto; margin-inline-end: 12px; }
        .chev { margin-left: auto; transition: transform 0.2s; color: var(--muted); font-size: 1.1rem; }
        .filter-group.collapsed .chev { transform: rotate(-90deg); }
        .filter-group .filter-options { margin-top: 12px; }
        .filter-options { display: flex; flex-wrap: wrap; gap: 10px; }
        .filter-option { display: none; }
        .filter-option + label {
            padding: 10px 18px; background: #fff; border: 1.5px solid #F0D9C6; border-radius: 40px;
            cursor: pointer; font-size: 14px; font-weight: 500; color: var(--ink);
            transition: all 0.18s; box-shadow: 0 2px 6px rgba(0,0,0,0.03);
        }
        .filter-option + label:hover { border-color: var(--orange); transform: translateY(-1px); }
        .filter-option:checked + label {
            background: linear-gradient(135deg, var(--orange), var(--orange-dark));
            border-color: var(--orange-dark); color: #fff; font-weight: 600;
            box-shadow: 0 6px 16px rgba(255,107,53,0.35);
        }

        /* ===== COUNT ===== */
        .count { color: var(--muted); margin: 6px 0 18px; font-size: 0.95rem; font-weight: 500; }
        .count::first-letter { text-transform: uppercase; }

        /* ===== GRID & CARDS ===== */
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 24px; }

        .card {
            background: var(--card); border-radius: 22px; overflow: hidden; cursor: pointer;
            box-shadow: 0 4px 16px rgba(60, 30, 10, 0.08);
            transition: transform 0.22s, box-shadow 0.22s; display: flex; flex-direction: column;
        }
        .card:hover { transform: translateY(-6px); box-shadow: 0 16px 40px rgba(255, 107, 53, 0.2); }
        .card-art {
            height: 150px; display: flex; align-items: center; justify-content: center;
            font-size: 74px; position: relative; overflow: hidden;
        }
        .card-art::after {
            content: ''; position: absolute; inset: 0;
            background: linear-gradient(180deg, rgba(0,0,0,0) 55%, rgba(0,0,0,0.28) 100%);
        }
        .card-art span { position: relative; z-index: 1; filter: drop-shadow(0 8px 14px rgba(0,0,0,0.22)); }
        .card-body { padding: 18px 20px 20px; display: flex; flex-direction: column; flex: 1; }
        .card-name { font-size: 1.3rem; font-weight: 700; line-height: 1.25; font-family: 'Playfair Display', serif; }
        .card-place { color: var(--muted); font-size: 0.9rem; margin-top: 2px; display: flex; align-items: center; gap: 5px; }
        .card-tags { display: flex; flex-wrap: wrap; gap: 6px; margin: 12px 0; }
        .card-tag {
            font-size: 0.72rem; font-weight: 600; padding: 4px 10px; border-radius: 20px;
            background: var(--cream); color: var(--orange-dark); border: 1px solid #F3D8C4;
        }
        .card-footer { display: flex; align-items: center; justify-content: space-between; margin-top: auto; padding-top: 12px; border-top: 1px solid #F4E4D6; }
        .card-rating { background: #FFF4DF; color: #B57600; font-weight: 700; font-size: 0.9rem; padding: 5px 12px; border-radius: 20px; display: inline-flex; align-items: center; gap: 5px; }
        .card-address { margin-top: 12px; font-size: 0.8rem; word-break: break-all; }
        .card-address a { color: var(--orange); text-decoration: none; font-weight: 600; }
        .card-address a:hover { text-decoration: underline; }

        .empty { text-align: center; padding: 70px 20px; color: var(--muted); font-size: 1.1rem; }
        .empty .big { font-size: 64px; display: block; margin-bottom: 12px; }
        .error { background: #fff0f0; color: #c00; padding: 18px 22px; border-radius: 14px; margin: 20px 0; border-left: 5px solid #c00; }

        /* ===== FOOTER ===== */
        .footer {
            text-align: center; padding: 24px 16px;
            background: linear-gradient(135deg, var(--ink), #4a2f20); color: #E8D5C5; margin-top: 30px; font-size: 14px;
        }
        .lang-switch { margin-bottom: 10px; }
        .lang-switch a { color: #E8D5C5; text-decoration: none; margin: 0 10px; font-weight: 500; transition: color 0.15s; }
        .lang-switch a:hover { color: #fff; }
        .lang-switch a.active { color: var(--amber); font-weight: 700; }

        @media (max-width: 900px) {
            .app-layout { grid-template-columns: 26% 1fr; gap: 16px; }
            .card-art { height: 110px; font-size: 56px; }
        }
        @media (max-width: 768px) {
            .app-layout { grid-template-columns: 1fr; gap: 12px; }
            .filters { position: static; max-height: none; overflow: visible; padding-right: 0; flex-direction: row; flex-wrap: wrap; gap: 8px; }
            .filter-group { flex: 1 1 45%; min-width: 0; padding: 10px 12px; margin-bottom: 0; }
            .filter-label { font-size: 0.8rem; letter-spacing: 0.3px; }
            .filter-label::before { width: 6px; height: 6px; box-shadow: 0 0 0 3px rgba(255,107,53,0.18); margin-inline-end: 8px; }
            .filter-group .filter-options { margin-top: 8px; gap: 6px; }
            .filter-option + label { padding: 7px 12px; font-size: 0.75rem; border-radius: 20px; }
            .search-box button { padding: 14px 20px; font-size: 14px; }
        }
        @media (max-width: 480px) {
            .hero { padding: 36px 16px 50px; }
            .hero .emojis { font-size: 36px; letter-spacing: 4px; }
            .container { width: 96%; padding: 0 2% 30px; margin-top: -24px; }
            .filters { flex-direction: column; gap: 6px; }
            .filter-group { flex: 1 1 100%; padding: 8px 10px; }
            .filter-options { gap: 4px; }
            .filter-option + label { padding: 6px 10px; font-size: 0.7rem; }
            .grid { grid-template-columns: 1fr; gap: 16px; }
            .card-art { height: 100px; font-size: 48px; }
            .card-name { font-size: 1.1rem; }
            .card-tags { gap: 4px; }
            .card-tag { font-size: 0.65rem; padding: 3px 8px; }
        }
    </style>
</head>
<body dir="<?= in_array($lang, ['ar', 'tn']) ? 'rtl' : 'ltr' ?>">
    <header class="hero">
        <div class="emojis">🍕🍔🥙🌮</div>
        <h1><?= htmlspecialchars($l['title']) ?><span><?= htmlspecialchars($l['subtitle']) ?></span></h1>
    </header>
    <div class="container">
        <?php if (isset($error)): ?>
            <div class="error">Database Error: <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <div class="search-box">
            <input type="text" id="search" placeholder="<?= htmlspecialchars($l['search']) ?>">
            <button onclick="filterData()"><?= htmlspecialchars($l['search_btn']) ?></button>
        </div>
        
        <div class="app-layout">
        <aside class="filters">
            <div class="filter-group collapsed">
                <span class="filter-label"><?= htmlspecialchars($l['governorate']) ?><span class="chev">▾</span></span>
                <div class="filter-options" id="governorateFilters">
                    <input type="checkbox" class="filter-option" id="gov_all" value="" checked>
                    <label for="gov_all"><?= htmlspecialchars($l['all'] ?? 'All') ?></label>
                    <?php foreach ($governorates as $g): ?>
                        <?php $catLabel = isset($l['governorates'][$g['name']]) ? $l['governorates'][$g['name']] : $g['name']; ?>
                        <input type="checkbox" class="filter-option" id="gov_<?= htmlspecialchars($g['name']) ?>" value="<?= htmlspecialchars($g['name']) ?>">
                        <label for="gov_<?= htmlspecialchars($g['name']) ?>"><?= htmlspecialchars($catLabel) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="filter-group collapsed">
                <span class="filter-label"><?= htmlspecialchars($l['category']) ?><span class="chev">▾</span></span>
                <div class="filter-options" id="categoryFilters">
                    <input type="checkbox" class="filter-option" id="cat_all" value="" checked>
                    <label for="cat_all"><?= htmlspecialchars($l['all'] ?? 'All') ?></label>
                    <?php foreach ($categories as $c): 
                        $catKey = $c['category_key'];
                        $catLabel = isset($l['categories'][$catKey]) ? $l['categories'][$catKey] : ucfirst($catKey);
                    ?>
                        <input type="checkbox" class="filter-option" id="cat_<?= htmlspecialchars($catKey) ?>" value="<?= htmlspecialchars($catKey) ?>">
                        <label for="cat_<?= htmlspecialchars($catKey) ?>"><?= htmlspecialchars($catLabel) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
            
            <?php if (!empty($dietary)): ?>
            <div class="filter-group collapsed">
                <span class="filter-label"><?= htmlspecialchars($l['dietary'] ?? 'Dietary') ?><span class="chev">▾</span></span>
                <div class="filter-options" id="dietaryFilters">
                    <input type="checkbox" class="filter-option" id="dietary_all" value="" checked>
                    <label for="dietary_all"><?= htmlspecialchars($l['all'] ?? 'All') ?></label>
                    <?php foreach ($dietary as $d): 
                        $dietKey = $d['dietary_key'];
                        $dietLabel = isset($l['dietary_options'][$dietKey]) ? $l['dietary_options'][$dietKey] : ucfirst(str_replace('_', ' ', $dietKey));
                    ?>
                        <input type="checkbox" class="filter-option" id="dietary_<?= htmlspecialchars($dietKey) ?>" value="<?= htmlspecialchars($dietKey) ?>">
                        <label for="dietary_<?= htmlspecialchars($dietKey) ?>"><?= htmlspecialchars($dietLabel) ?></label>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="filter-group collapsed">
                <span class="filter-label"><?= htmlspecialchars($l['rating'] ?? 'Rating') ?><span class="chev">▾</span></span>
                <div class="filter-options" id="ratingFilters">
                    <input type="checkbox" class="filter-option" id="rating_all" value="" checked>
                    <label for="rating_all"><?= htmlspecialchars($l['all'] ?? 'All') ?></label>
                    <input type="checkbox" class="filter-option" id="rating_5" value="5">
                    <label for="rating_5">5 ★</label>
                    <input type="checkbox" class="filter-option" id="rating_6" value="6">
                    <label for="rating_6">6 ★</label>
                    <input type="checkbox" class="filter-option" id="rating_7" value="7">
                    <label for="rating_7">7 ★</label>
                    <input type="checkbox" class="filter-option" id="rating_8" value="8">
                    <label for="rating_8">8 ★</label>
                    <input type="checkbox" class="filter-option" id="rating_9" value="9">
                    <label for="rating_9">9 ★</label>
                </div>
            </div>
        </aside>
        
        <section class="results">
            <p class="count" id="count"></p>
            <div class="grid" id="grid"></div>
        </section>
        </div>
    </div>

    <footer class="footer">
        <div class="lang-switch">
            <a href="#" onclick="setLang('en'); return false;" <?= $lang === 'en' ? 'class="active"' : '' ?>>English</a> | 
            <a href="#" onclick="setLang('fr'); return false;" <?= $lang === 'fr' ? 'class="active"' : '' ?>>Français</a> |
            <a href="#" onclick="setLang('tn'); return false;" <?= $lang === 'tn' ? 'class="active"' : '' ?>>التونسية</a> |
            <a href="#" onclick="setLang('ar'); return false;" <?= $lang === 'ar' ? 'class="active"' : '' ?>>العربية</a>
        </div>
        <p><?= htmlspecialchars($l['footer']) ?></p>
    </footer>

    <script>
        const restaurants = <?= json_encode($restaurants) ?>;
        const labels = <?= json_encode($l) ?>;
        
        function setLang(lang) {
            localStorage.setItem('lang', lang);
            window.location.href = 'index.php?lang=' + lang;
        }
        
        const art = {
            pasta: '🍝', pizza: '🍕', burger: '🍔', malawi: '🫓', chapati: '🫓',
            malfouf: '🥙', fricasse: '🥐', brik: '🥟', tajine: '🥘', couscous: '🥘',
            ojja: '🍳', lablabi: '🍲', chakchouka: '🍅', kafteji: '🍳', traditional: '🍖',
            spicy: '🌶️', seafood: '🦐', fish: '🐟', merguez: '🌭', grill: '🍢',
            dessert: '🍰', drink: '🥤', cafe: '☕', juice: '🧃'
        };
        const artBg = [
            'linear-gradient(135deg,#FF6B35,#FFA26B)',
            'linear-gradient(135deg,#F59E0B,#FDE047)',
            'linear-gradient(135deg,#EF4444,#F97316)',
            'linear-gradient(135deg,#F43F5E,#FB7185)',
            'linear-gradient(135deg,#10B981,#34D399)',
            'linear-gradient(135deg,#3B82F6,#60A5FA)',
            'linear-gradient(135deg,#8B5CF6,#A78BFA)',
            'linear-gradient(135deg,#14B8A6,#2DD4BF)'
        ];
        function cardArt(r) {
            const cat = r.categories ? r.categories.split(',')[0] : '';
            const emoji = art[cat] || '🍽️';
            const bg = artBg[(r.id || 0) % artBg.length];
            return '<div class="card-art" style="background:' + bg + '"><span>' + emoji + '</span></div>';
        }
        function cardTags(r) {
            if (!r.categories) return '';
            return r.categories.split(',').map(c => {
                const t = (labels.categories && labels.categories[c]) ? labels.categories[c] : c;
                return '<span class="card-tag">' + t + '</span>';
            }).join('');
        }

        function render(data) {
            const grid = document.getElementById('grid');
            document.getElementById('count').textContent = data.length + ' ' + labels.restaurants;
            
            if (data.length === 0) {
                grid.innerHTML = '<div class="empty"><span class="big">🍽️</span>' + labels.no_results + '</div>';
                return;
            }

            grid.innerHTML = data.map(r => {
                const mapsUrl = r.address && r.address.startsWith('http') ? r.address : null;
                const addressBlock = mapsUrl
                    ? `<div class="card-address"><a href="${mapsUrl}" target="_blank" rel="noopener">📍 ${r.address}</a></div>`
                    : '';
                return `
                    <div class="card">
                        ${cardArt(r)}
                        <div class="card-body">
                            <div class="card-name">${r.name}</div>
                            <div class="card-place">📍 ${r.place}, ${r.governorate}</div>
                            <div class="card-tags">${cardTags(r)}</div>
                            <div class="card-footer">
                                <span class="card-rating">★ ${parseFloat(r.average_rating).toFixed(1)}</span>
                            </div>
                            ${addressBlock}
                        </div>
                    </div>
                `;
            }).join('');
        }

        function filterData() {
            const q = document.getElementById('search').value.toLowerCase();
            
            const govAll = document.getElementById('gov_all').checked;
            const catAll = document.getElementById('cat_all').checked;
            const dietaryAll = document.getElementById('dietary_all')?.checked ?? true;
            
            const govFilters = Array.from(document.querySelectorAll('#governorateFilters input:checked'))
                .map(cb => cb.value).filter(v => v !== '');
            const catFilters = Array.from(document.querySelectorAll('#categoryFilters input:checked'))
                .map(cb => cb.value).filter(v => v !== '');
            const dietaryFilters = Array.from(document.querySelectorAll('#dietaryFilters input:checked'))
                .map(cb => cb.value).filter(v => v !== '');
            const ratingAll = document.getElementById('rating_all').checked;
            const ratingFilters = Array.from(document.querySelectorAll('#ratingFilters input:checked'))
                .map(cb => cb.value).filter(v => v !== '');
            const minRating = (ratingAll || ratingFilters.length === 0) ? 0 : Math.max(...ratingFilters.map(Number));
            
            const filtered = restaurants.filter(r => {
                const matchSearch = !q || r.name.toLowerCase().includes(q) || (r.place && r.place.toLowerCase().includes(q)) || (r.governorate && r.governorate.toLowerCase().includes(q)) || (r.categories && r.categories.includes(q));
                const matchGov = govAll || govFilters.length === 0 || govFilters.some(g => g === r.governorate || g === r.region);
                const matchCat = catAll || catFilters.length === 0 || (r.categories && catFilters.some(cat => r.categories.includes(cat)));
                const matchDietary = dietaryAll || dietaryFilters.length === 0 || (r.dietary && dietaryFilters.some(d => r.dietary.includes(d)));
                const matchRating = parseFloat(r.average_rating) >= minRating;
                return matchSearch && matchGov && matchCat && matchDietary && matchRating;
            });
            render(filtered);
        }

        document.getElementById('search').addEventListener('input', filterData);
        
        function ensureAllSelected(containerId, allId) {
            const any = document.querySelectorAll('#' + containerId + ' .filter-option:not(#' + allId + ')');
            const noneSelected = Array.from(any).every(c => !c.checked);
            if (noneSelected) document.getElementById(allId).checked = true;
        }

        document.querySelectorAll('#governorateFilters .filter-option').forEach(cb => {
            cb.addEventListener('change', function() {
                if (this.id === 'gov_all' && this.checked) {
                    document.querySelectorAll('#governorateFilters .filter-option:not(#gov_all)').forEach(c => c.checked = false);
                } else if (this.id !== 'gov_all' && this.checked) {
                    document.getElementById('gov_all').checked = false;
                }
                ensureAllSelected('governorateFilters', 'gov_all');
                filterData();
            });
        });
        
        document.querySelectorAll('#categoryFilters .filter-option').forEach(cb => {
            cb.addEventListener('change', function() {
                if (this.id === 'cat_all' && this.checked) {
                    document.querySelectorAll('#categoryFilters .filter-option:not(#cat_all)').forEach(c => c.checked = false);
                } else if (this.id !== 'cat_all' && this.checked) {
                    document.getElementById('cat_all').checked = false;
                }
                ensureAllSelected('categoryFilters', 'cat_all');
                filterData();
            });
        });
        
        document.querySelectorAll('#dietaryFilters .filter-option').forEach(cb => {
            cb.addEventListener('change', function() {
                if (this.id === 'dietary_all' && this.checked) {
                    document.querySelectorAll('#dietaryFilters .filter-option:not(#dietary_all)').forEach(c => c.checked = false);
                } else if (this.id !== 'dietary_all' && this.checked) {
                    document.getElementById('dietary_all').checked = false;
                }
                ensureAllSelected('dietaryFilters', 'dietary_all');
                filterData();
            });
        });

        document.querySelectorAll('#ratingFilters .filter-option').forEach(cb => {
            cb.addEventListener('change', function() {
                if (this.id === 'rating_all' && this.checked) {
                    document.querySelectorAll('#ratingFilters .filter-option:not(#rating_all)').forEach(c => c.checked = false);
                } else if (this.id !== 'rating_all' && this.checked) {
                    document.getElementById('rating_all').checked = false;
                }
                ensureAllSelected('ratingFilters', 'rating_all');
                filterData();
            });
        });
        
        render(restaurants);

        // Collapsible filter groups
        document.querySelectorAll('.filter-group').forEach(group => {
            const label = group.querySelector('.filter-label');
            label.addEventListener('click', () => group.classList.toggle('collapsed'));
        });
    </script>
</body>
</html>