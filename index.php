<?php

if (substr_count($_SERVER['REQUEST_URI'], '/thumb/') > 1 || substr_count($_SERVER['REQUEST_URI'], '/galery/') > 1) {
    http_response_code(404);
    exit('Invalid path depth');
}

// Définit les répertoires source et de destination pour les miniatures.
$sourceDirectory = 'galery';
$thumbDirectory = 'thumb';

// Définit la largeur souhaitée pour les miniatures. La hauteur sera calculée proportionnellement.
$thumbWidth = 200;

/**
 * Crée une miniature à partir d'une image source.
 *
 * @param string $src           Le chemin vers l'image source.
 * @param string $dest          Le chemin où sauvegarder la miniature.
 * @param int    $desired_width La largeur souhaitée pour la miniature.
 */
function make_thumb(string $src, string $dest, int $desired_width): void
{
    // Optimisation : ne pas régénérer si la miniature existe déjà
    if (file_exists($dest)) {
        return;
    }
    
    // Feedback visuel : on envoie du JS pour mettre à jour le texte de chargement
    echo '<script>document.getElementById("loading-text").textContent = "Génération : ' . addslashes(basename($src)) . '";</script>';
    flush();

    // Détermine le type de l'image et utilise la fonction de création appropriée.
    $extension = strtolower(pathinfo($src, PATHINFO_EXTENSION));
    switch ($extension) {
        case 'jpeg':
        case 'jpg':
            $source_image = imagecreatefromjpeg($src);
            break;
        case 'png':
            $source_image = imagecreatefrompng($src);
            break;
        case 'gif':
            $source_image = imagecreatefromgif($src);
            break;
        default:
            return; // Type de fichier non supporté
    }

    if (!$source_image) {
        // echo "Erreur: Impossible de créer l'image à partir de $src";
        return;
    }

    // Récupère les dimensions de l'image source.
    $width = imagesx($source_image);
    $height = imagesy($source_image);

    // Calcule la hauteur de la miniature pour conserver les proportions.
    $desired_height = floor($height * ($desired_width / $width));

    // Crée une nouvelle image virtuelle pour la miniature.
    $virtual_image = imagecreatetruecolor($desired_width, $desired_height);

    // Copie et redimensionne l'image source dans l'image virtuelle.
    imagecopyresampled($virtual_image, $source_image, 0, 0, 0, 0, $desired_width, $desired_height, $width, $height);

    // Sauvegarde la miniature sur le disque.
    switch ($extension) {
        case 'jpeg':
        case 'jpg':
            imagejpeg($virtual_image, $dest);
            break;
        case 'png':
            imagepng($virtual_image, $dest);
            break;
        case 'gif':
            imagegif($virtual_image, $dest);
            break;
    }

    // Libère la mémoire.
    imagedestroy($source_image);
    imagedestroy($virtual_image);
}

/**
 * Génère les miniatures du répertoire courant uniquement (à la demande).
 * Les sous-dossiers sont traités plus tard, quand on y entre.
 */
function createThumbnailsForDir(string $sourceDir, string $thumbDir, int $thumbWidth): void
{
    $dir = opendir($sourceDir);
    if (!$dir) {
        return;
    }
    if (!is_dir($thumbDir)) {
        mkdir($thumbDir, 0755, true);
    }
    while (false !== ($file = readdir($dir))) {
        if ($file === '.' || $file === '..') {
            continue;
        }
        $sourcePath = $sourceDir . '/' . $file;
        if (is_dir($sourcePath)) {
            continue;
        }
        $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
        if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
            make_thumb($sourcePath, $thumbDir . '/' . $file, $thumbWidth);
        }
    }
    closedir($dir);
}

/**
 * Cherche la première image d'un dossier (récursivement) pour servir de
 * couverture. Renvoie son chemin relatif au dossier source ou null.
 */
function findFirstImage(string $dir, string $prefix = ''): ?string
{
    $items = @scandir($dir);
    if ($items === false) {
        return null;
    }
    sort($items, SORT_NATURAL | SORT_FLAG_CASE);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        $rel = $prefix === '' ? $item : $prefix . '/' . $item;
        if (is_dir($path)) {
            $found = findFirstImage($path, $rel);
            if ($found !== null) {
                return $found;
            }
        } else {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
                return $rel;
            }
        }
    }
    return null;
}

/**
 * Compte les images d'un dossier récursivement (pour l'aperçu des dossiers).
 */
function countImages(string $dir): int
{
    $items = @scandir($dir);
    if ($items === false) {
        return 0;
    }
    $count = 0;
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            $count += countImages($path);
        } else {
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
                $count++;
            }
        }
    }
    return $count;
}

?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Filethumb</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Ccircle cx='50' cy='50' r='48' fill='%23375a7f'/%3E%3Ctext x='50' y='68' font-size='56' font-family='sans-serif' font-weight='bold' fill='%23fff' text-anchor='middle'%3EF%3C/text%3E%3C/svg%3E">
    <!-- JS Libraries for Masonry Layout -->
    <script src="https://unpkg.com/masonry-layout@4/dist/masonry.pkgd.min.js"></script>
    <script src="https://unpkg.com/imagesloaded@5/imagesloaded.pkgd.min.js"></script>
    <!-- Fancybox for Lightbox -->
    <script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.umd.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.css" />
    <style>
        @font-face {
            font-family: 'FredokaOne';
            src: url('asset/font/FredokaOne-Regular.ttf') format('truetype');
            font-weight: normal;
            font-style: normal;
        }
        @font-face {
            font-family: 'Roboto';
            src: url('asset/font/Roboto-Regular-webfont.ttf') format('truetype');
            font-weight: normal;
            font-style: normal;
        }
        :root {
            --app-font-header: 'FredokaOne';
            --app-font-body: 'Roboto';
            --bs-primary: #375a7f;
            --bs-secondary: #444444;
            --bs-body-bg: #222222;
            --bs-card-bg: #303030;
            --bs-body-color: #ffffff;
            --bs-border-color: #444444;
            --thumb-size: 220px;
        }
        [data-theme="light"] {
            --bs-primary: #375a7f;
            --bs-secondary: #444444;
            --bs-body-bg: #f8f9fa;
            --bs-card-bg: #ffffff;
            --bs-body-color: #212529;
            --bs-border-color: #dee2e6;
        }
        * { box-sizing: border-box; }
        body { font-family: var(--app-font-body), -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; padding: 20px; background-color: var(--bs-body-bg); color: var(--bs-body-color); margin: 0; transition: background-color 0.2s, color 0.2s; }
        h1, h2, h3, h4, h5, h6 { font-family: var(--app-font-header), sans-serif; color: var(--bs-body-color); }
        .nav { margin-bottom: 15px; padding: 10px 15px; background: var(--bs-card-bg); border: 1px solid var(--bs-border-color); border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.3); display: flex; align-items: center; justify-content: space-between; gap: 15px; flex-wrap: wrap; }
        .nav a { text-decoration: none; color: var(--bs-primary); font-weight: bold; }
        .nav a:hover { text-decoration: underline; color: var(--bs-body-color); }
        .breadcrumb { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .breadcrumb .sep { opacity: 0.5; }
        .breadcrumb .current { font-weight: bold; }
        .toolbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .toolbar input[type="search"], .toolbar select { background: var(--bs-body-bg); color: var(--bs-body-color); border: 1px solid var(--bs-border-color); border-radius: 5px; padding: 5px 8px; font-family: inherit; font-size: 0.9em; }
        .toolbar input[type="search"] { width: 180px; }
        .toolbar button, .toolbar .size-btn { background: transparent; color: var(--bs-body-color); border: 1px solid var(--bs-border-color); border-radius: 5px; padding: 5px 10px; cursor: pointer; font-family: inherit; font-size: 0.85em; }
        .toolbar button:hover, .toolbar .size-btn:hover, .toolbar .size-btn.active { background: var(--bs-primary); border-color: var(--bs-primary); color: #fff; }
        .summary { margin: 0 0 12px 2px; font-size: 0.85em; opacity: 0.75; }

        /* Masonry grid styles */
        .grid { margin: 0 auto; visibility: hidden; }
        .grid.ready { visibility: visible; }
        .grid-item { width: var(--thumb-size); margin-bottom: 15px; }

        .card { 
            background: var(--bs-card-bg); 
            border: 1px solid var(--bs-border-color);
            border-radius: 8px; 
            box-shadow: 0 2px 8px rgba(0,0,0,0.3); 
            text-align: center; 
            word-wrap: break-word;
            overflow: hidden;
            transition: transform 0.2s ease-out, box-shadow 0.2s ease-out;
            height: 100%;
        }
        [data-theme="light"] .card { box-shadow: 0 2px 8px rgba(0,0,0,0.09); }
        [data-theme="light"] .card:hover { box-shadow: 0 5px 15px rgba(0,0,0,0.12); }
        .card:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(0,0,0,0.4); }
        .card a { display: block; padding: 15px; text-decoration: none; color: inherit; }
        .card small { display: block; }
        .card img { max-width: 100%; height: auto; border-radius: 4px; margin-bottom: 10px; display: block; }
        .card .thumb-wrap { position: relative; background: var(--bs-body-bg); border-radius: 4px; overflow: hidden; margin-bottom: 0; min-height: 60px; }
        .card .thumb-wrap img { margin-bottom: 0; width: 100%; height: auto; }
        .folder-cover { width: 100%; display: block; }
        .folder-card .card { display: flex; }
        .folder-card .card a { width: 100%; }
        .folder-card .folder-icon { font-size: 50px; display: block; margin-bottom: 10px; color: var(--bs-primary); }
        .folder-card .count { display: inline-block; margin-top: 4px; font-size: 0.78em; opacity: 0.7; }
        .card small { margin-top: 8px; padding: 0 2px; }
        body.hide-titles .card small { display: none; }

        /* Loading Overlay Styles */
        #loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(34,34,34,0.95); z-index: 10000; display: flex; flex-direction: column; justify-content: center; align-items: center; transition: opacity 0.5s; }
        [data-theme="light"] #loading-overlay { background: rgba(248,249,250,0.95); }
        .spinner { width: 50px; height: 50px; border: 5px solid var(--bs-card-bg); border-top: 5px solid var(--bs-primary); border-radius: 50%; animation: spin 1s linear infinite; margin-bottom: 20px; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        #loading-text { font-size: 1.2em; color: var(--bs-body-color); }
        #loading-percent { font-size: 1.1em; margin-top: 8px; opacity: 0.8; color: var(--bs-body-color); }

        @media (max-width: 768px) {
            .grid-item { width: var(--thumb-size); }
            .toolbar input[type="search"] { width: 130px; }
        }
    </style>
</head>
<body>

<script>
    // Applique le thème mémorisé avant le rendu pour éviter un flash.
    (function () {
        var saved = localStorage.getItem('filethumb-theme') || 'dark';
        document.documentElement.setAttribute('data-theme', saved);
        var size = localStorage.getItem('filethumb-size');
        if (size) {
            document.documentElement.style.setProperty('--thumb-size', size + 'px');
        }
        if (localStorage.getItem('filethumb-titles') === '0') {
            document.body.classList.add('hide-titles');
        }
    })();
</script>

<div id="loading-overlay">
    <div class="spinner"></div>
    <div id="loading-text">Analyse des fichiers...</div>
    <div id="loading-percent"></div>
</div>

<?php
// Force le flush du buffer pour envoyer le HTML au navigateur immédiatement
if (function_exists('apache_setenv')) { @apache_setenv('no-gzip', 1); }
@ini_set('zlib.output_compression', 0);
@ini_set('implicit_flush', 1);
while (ob_get_level() > 0) { ob_end_flush(); }
flush();

// Récupération du dossier courant via l'URL (paramètre 'dir')
$requestDir = isset($_GET['dir']) ? $_GET['dir'] : '';

// Sécurisation : empêche de remonter dans l'arborescence (Directory Traversal)
$requestDir = str_replace(['..', '//'], '', $requestDir);
$requestDir = trim($requestDir, '/');

// Chemins complets pour l'affichage
$currentSourceDir = $sourceDirectory . ($requestDir ? '/' . $requestDir : '');
$currentThumbDir = $thumbDirectory . ($requestDir ? '/' . $requestDir : '');

if (!is_dir($currentSourceDir)) {
    http_response_code(404);
    die("Répertoire introuvable.");
}

// Miniatures du dossier courant uniquement : la page reste rapide même si
// galery/ contient des milliers d'images dans les sous-dossiers.
createThumbnailsForDir($currentSourceDir, $currentThumbDir, $thumbWidth);

// Scan du dossier courant pour l'affichage
$items = scandir($currentSourceDir);
$folders = [];
$images = [];

foreach ($items as $item) {
    if ($item === '.' || $item === '..') continue;
    
    $path = $currentSourceDir . '/' . $item;
    $rel = $requestDir ? $requestDir . '/' . $item : $item;
    $mtime = @filemtime($path) ?: 0;
    
    if (is_dir($path)) {
        $first = findFirstImage($path, $rel);
        $coverThumb = null;
        if ($first !== null) {
            $coverSource = $sourceDirectory . '/' . $first;
            $coverThumbPath = $thumbDirectory . '/' . $first;
            $coverThumbDir = dirname($coverThumbPath);
            if (!is_dir($coverThumbDir)) {
                @mkdir($coverThumbDir, 0755, true);
            }
            make_thumb($coverSource, $coverThumbPath, $thumbWidth);
            if (file_exists($coverThumbPath)) {
                $coverThumb = $coverThumbPath;
            }
        }
        $folders[] = [
            'name' => $item,
            'rel' => $rel,
            'cover' => $coverThumb,
            'count' => countImages($path),
            'mtime' => $mtime,
        ];
    } else {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
            $images[] = [
                'name' => $item,
                'src' => $currentSourceDir . '/' . $item,
                'thumb' => $currentThumbDir . '/' . $item,
                'mtime' => $mtime,
            ];
        }
    }
}
?>

<div class="nav">
    <div class="breadcrumb">
        <a href="?">🏠 Accueil</a>
        <?php
        if ($requestDir) {
            $parts = explode('/', $requestDir);
            $path = '';
            $last = count($parts) - 1;
            foreach ($parts as $i => $part) {
                $path .= ($path ? '/' : '') . $part;
                echo '<span class="sep">/</span>';
                if ($i === $last) {
                    echo '<span class="current">' . htmlspecialchars($part) . '</span>';
                } else {
                    echo '<a href="?dir=' . urlencode($path) . '">' . htmlspecialchars($part) . '</a>';
                }
            }
        }
        ?>
    </div>
    <div class="toolbar">
        <input type="search" id="filter" placeholder="Filtrer…" aria-label="Filtrer les éléments">
        <select id="sort" aria-label="Trier">
            <option value="name-asc">Nom A → Z</option>
            <option value="name-desc">Nom Z → A</option>
            <option value="recent">Plus récent</option>
        </select>
        <button type="button" class="size-btn" data-size="160" title="Petites vignettes">S</button>
        <button type="button" class="size-btn" data-size="220" title="Vignettes moyennes">M</button>
        <button type="button" class="size-btn" data-size="320" title="Grandes vignettes">L</button>
        <button type="button" id="titles-toggle" title="Afficher/masquer les titres">🏷️</button>
        <button type="button" id="theme-toggle" title="Changer de thème">🌙</button>
    </div>
</div>

<p class="summary" id="summary">
    <?php echo count($folders); ?> dossier(s) · <?php echo count($images); ?> image(s)
</p>

<div class="grid" id="gallery-grid">
    <?php foreach ($folders as $folder): ?>
        <div class="grid-item folder-card" data-kind="folder" data-name="<?php echo htmlspecialchars(strtolower($folder['name'])); ?>" data-mtime="<?php echo (int)$folder['mtime']; ?>">
            <div class="card">
                <a href="?dir=<?php echo urlencode($folder['rel']); ?>">
                    <div class="thumb-wrap">
                        <?php if ($folder['cover'] !== null): ?>
                            <img src="<?php echo htmlspecialchars($folder['cover']); ?>" alt="<?php echo htmlspecialchars($folder['name']); ?>" class="folder-cover" decoding="async">
                        <?php else: ?>
                            <span class="folder-icon">📁</span>
                        <?php endif; ?>
                    </div>
                    <strong><?php echo htmlspecialchars($folder['name']); ?></strong>
                    <span class="count"><?php echo (int)$folder['count']; ?> image(s)</span>
                </a>
            </div>
        </div>
    <?php endforeach; ?>

    <?php foreach ($images as $image): ?>
        <div class="grid-item image-card" data-kind="image" data-name="<?php echo htmlspecialchars(strtolower($image['name'])); ?>" data-mtime="<?php echo (int)$image['mtime']; ?>">
            <div class="card">
                <a href="<?php echo htmlspecialchars($image['src']); ?>" data-fancybox="gallery" data-caption="<?php echo htmlspecialchars($image['name']); ?>">
                    <div class="thumb-wrap">
                        <img src="<?php echo htmlspecialchars($image['thumb']); ?>" alt="<?php echo htmlspecialchars($image['name']); ?>" decoding="async">
                    </div>
                    <small><?php echo htmlspecialchars($image['name']); ?></small>
                </a>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
    (function () {
        var grid = document.querySelector('#gallery-grid');
        var msnry = null;
        var items = Array.prototype.slice.call(grid.querySelectorAll('.grid-item'));
        var filter = document.getElementById('filter');
        var sort = document.getElementById('sort');
        var summary = document.getElementById('summary');

        function sortAndFilter() {
            var q = filter.value.trim().toLowerCase();
            var mode = sort.value;
            var visible = 0;

            items.sort(function (a, b) {
                // Dossiers d'abord, puis tri choisi.
                if (a.dataset.kind !== b.dataset.kind) {
                    return a.dataset.kind === 'folder' ? -1 : 1;
                }
                if (mode === 'recent') {
                    return parseInt(b.dataset.mtime, 10) - parseInt(a.dataset.mtime, 10);
                }
                var cmp = a.dataset.name.localeCompare(b.dataset.name, 'fr', { numeric: true });
                return mode === 'name-desc' ? -cmp : cmp;
            });

            items.forEach(function (item) {
                grid.appendChild(item);
                var match = q === '' || item.dataset.name.indexOf(q) !== -1;
                item.style.display = match ? '' : 'none';
                if (match) visible++;
            });

            var folders = grid.querySelectorAll('.grid-item[data-kind="folder"]:not([style*="display: none"])').length;
            var images = visible - folders;
            summary.textContent = folders + ' dossier(s) · ' + images + ' image(s)' + (q ? ' (filtré)' : '');
        }

        // Chargement des vignettes avec pourcentage, grille masquée tant que
        // Masonry n'est pas posé : pas d'affichage en une colonne intermédiaire.
        var overlay = document.getElementById('loading-overlay');
        var loadingText = document.getElementById('loading-text');
        var loadingPercent = document.getElementById('loading-percent');
        var gridImages = Array.prototype.slice.call(grid.querySelectorAll('img'));
        var total = gridImages.length;
        var done = 0;
        var finished = false;

        function updateProgress() {
            var pct = total > 0 ? Math.round(done / total * 100) : 100;
            loadingText.textContent = 'Chargement des vignettes…';
            loadingPercent.textContent = total > 0 ? pct + ' %' : '';
        }

        function currentThumbSize() {
            return parseInt(getComputedStyle(document.documentElement).getPropertyValue('--thumb-size'), 10) || 220;
        }

        // columnWidth : largeur réelle d'un élément (elle peut être réduite par
        // la fenêtre) et non --thumb-size, sinon Masonry déborde sur mobile.
        function layoutOptions() {
            var size = currentThumbSize();
            // Largeur disponible = celle du parent (body), pas celle de la grille :
            // Masonry fixe lui-même la largeur de #gallery-grid quand fitWidth est
            // actif, la relire figeait la grille sur son ancienne largeur.
            var parent = grid.parentElement;
            var available = (parent && parent.clientWidth) || (window.innerWidth - 40);
            return {
                itemSelector: '.grid-item',
                columnWidth: Math.max(80, Math.min(size, available)),
                gutter: 15,
                fitWidth: true
            };
        }

        // rebuild : Masonry mémorise la largeur de colonne et la largeur de la
        // grille à la construction ; pour changer de taille de vignette ou de
        // viewport, le plus sûr est de le détruire et de le recréer.
        function rebuildMasonry() {
            if (msnry) {
                msnry.destroy();
                msnry = null;
            }
            msnry = new Masonry(grid, layoutOptions());
        }

        function finishLoading() {
            if (finished) return;
            finished = true;
            sortAndFilter();
            msnry = new Masonry(grid, layoutOptions());
            grid.classList.add('ready');
            overlay.style.opacity = '0';
            setTimeout(function () { overlay.style.display = 'none'; }, 500);
        }

        function imageDone() {
            done++;
            updateProgress();
            if (done >= total) finishLoading();
        }

        if (total === 0) {
            sortAndFilter();
            finishLoading();
        } else {
            updateProgress();
            gridImages.forEach(function (img) {
                if (img.complete) {
                    imageDone();
                } else {
                    img.addEventListener('load', imageDone, { once: true });
                    img.addEventListener('error', imageDone, { once: true });
                }
            });
        }

        // Fancybox
        Fancybox.bind("[data-fancybox]", {});

        // Affichage des titres
        var titlesToggle = document.getElementById('titles-toggle');
        function syncTitlesButton() {
            var hidden = document.body.classList.contains('hide-titles');
            titlesToggle.classList.toggle('active', !hidden);
            titlesToggle.title = hidden ? 'Afficher les titres' : 'Masquer les titres';
        }
        syncTitlesButton();
        titlesToggle.addEventListener('click', function () {
            var hidden = document.body.classList.toggle('hide-titles');
            localStorage.setItem('filethumb-titles', hidden ? '0' : '1');
            syncTitlesButton();
            if (msnry) {
                msnry.reloadItems();
                msnry.layout();
            }
        });

        // Thème clair/sombre
        var toggle = document.getElementById('theme-toggle');
        function syncThemeIcon() {
            toggle.textContent = document.documentElement.getAttribute('data-theme') === 'light' ? '☀️' : '🌙';
        }
        syncThemeIcon();
        toggle.addEventListener('click', function () {
            var next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            document.documentElement.setAttribute('data-theme', next);
            localStorage.setItem('filethumb-theme', next);
            syncThemeIcon();
        });

        // Taille des vignettes
        var sizeButtons = document.querySelectorAll('.size-btn');
        function syncSizeButtons() {
            var current = parseInt(getComputedStyle(document.documentElement).getPropertyValue('--thumb-size'), 10) || 220;
            sizeButtons.forEach(function (btn) {
                btn.classList.toggle('active', parseInt(btn.dataset.size, 10) === current);
            });
        }
        syncSizeButtons();
        sizeButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var size = parseInt(btn.dataset.size, 10);
                document.documentElement.style.setProperty('--thumb-size', size + 'px');
                localStorage.setItem('filethumb-size', size);
                syncSizeButtons();
                if (msnry) {
                    rebuildMasonry();
                }
            });
        });

        // Filtre et tri
        function apply() {
            sortAndFilter();
            if (msnry) {
                msnry.reloadItems();
                msnry.layout();
            }
        }

        filter.addEventListener('input', apply);
        sort.addEventListener('change', apply);

        // Redimensionnement / rotation : Masonry ne recalcule pas seul, la grille
        // finissait coincée à l'ancienne largeur. On relit le nombre de colonnes.
        var resizeTimer = null;
        window.addEventListener('resize', function () {
            if (!msnry) return;
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(function () {
                rebuildMasonry();
            }, 120);
        });
    })();
</script>

</body>
</html>
