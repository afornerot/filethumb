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
 * Scanne un répertoire de manière récursive, crée une arborescence miroir
 * et génère des miniatures pour les images trouvées.
 *
 * @param string $sourceDir Le répertoire source à scanner.
 * @param string $thumbDir  Le répertoire de destination pour les miniatures.
 * @param int    $thumbWidth La largeur des miniatures à générer.
 */
function createThumbnails(string $sourceDir, string $thumbDir, int $thumbWidth): void
{
    // Ouvre le répertoire source.
    $dir = opendir($sourceDir);
    if (!$dir) {
        // echo "Erreur: Impossible d'ouvrir le répertoire $sourceDir";
        return;
    }

    // Crée le répertoire de destination s'il n'existe pas.
    if (!is_dir($thumbDir)) {
        mkdir($thumbDir, 0755, true);
    }

    // Parcourt le contenu du répertoire.
    while (false !== ($file = readdir($dir))) {
        if (($file != '.') && ($file != '..')) {
            $sourcePath = $sourceDir . '/' . $file;
            $thumbPath = $thumbDir . '/' . $file;

            // Si l'élément est un répertoire, on appelle la fonction récursivement.
            if (is_dir($sourcePath)) {
                createThumbnails($sourcePath, $thumbPath, $thumbWidth);
            } else {
                // Récupère les informations sur le fichier.
                $pathinfo = pathinfo($sourcePath);
                $extension = strtolower($pathinfo['extension']);

                // Vérifie si le fichier est une image supportée.
                if (in_array($extension, ['jpg', 'jpeg', 'png', 'gif'])) {
                    // Crée la miniature.
                    make_thumb($sourcePath, $thumbPath, $thumbWidth);
                }
            }
        }
    }

    // Ferme le répertoire.
    closedir($dir);
}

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

    // echo "Miniature créée pour : $dest <br>";
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Galerie PHP</title>
    <!-- JS Libraries for Masonry Layout -->
    <script src="https://unpkg.com/masonry-layout@4/dist/masonry.pkgd.min.js"></script>
    <script src="https://unpkg.com/imagesloaded@5/imagesloaded.pkgd.min.js"></script>
    <!-- Fancybox for Lightbox -->
    <script src="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.umd.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fancyapps/ui@5.0/dist/fancybox/fancybox.css" />
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; padding: 20px; background-color: #f0f2f5; color: #333; }
        .nav { margin-bottom: 20px; padding: 10px; background: white; border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .nav a { text-decoration: none; color: #007bff; font-weight: bold; }
        .nav a:hover { text-decoration: underline; }

        /* Masonry grid styles */
        .grid { margin: 0 auto; } /* Centered by masonry fitWidth */
        .grid-item { width: 220px; margin-bottom: 15px; }

        .card { 
            background: white; 
            border-radius: 8px; 
            box-shadow: 0 2px 8px rgba(0,0,0,0.09); 
            text-align: center; 
            word-wrap: break-word;
            overflow: hidden; /* Ensures content respects border-radius */
            transition: transform 0.2s ease-out, box-shadow 0.2s ease-out;
        }
        .card:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(0,0,0,0.12); }
        .card a { display: block; padding: 15px; text-decoration: none; color: inherit; }
        .card img { max-width: 100%; height: auto; border-radius: 4px; margin-bottom: 10px; }
        .folder-icon { font-size: 50px; display: block; margin-bottom: 10px; color: #5dade2; }

        /* Loading Overlay Styles */
        #loading-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255,255,255,0.95); z-index: 10000; display: flex; flex-direction: column; justify-content: center; align-items: center; transition: opacity 0.5s; }
        .spinner { width: 50px; height: 50px; border: 5px solid #f3f3f3; border-top: 5px solid #3498db; border-radius: 50%; animation: spin 1s linear infinite; margin-bottom: 20px; }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
        #loading-text { font-size: 1.2em; color: #555; }
    </style>
</head>
<body>

<div id="loading-overlay">
    <div class="spinner"></div>
    <div id="loading-text">Analyse des fichiers...</div>
</div>

<?php
// Force le flush du buffer pour envoyer le HTML au navigateur immédiatement
if (function_exists('apache_setenv')) { @apache_setenv('no-gzip', 1); }
@ini_set('zlib.output_compression', 0);
@ini_set('implicit_flush', 1);
while (ob_get_level() > 0) { ob_end_flush(); }
flush();

// Lance le processus de création des miniatures.
createThumbnails($sourceDirectory, $thumbDirectory, $thumbWidth);

// Masque l'overlay une fois le traitement PHP terminé
echo '<script>document.getElementById("loading-overlay").style.opacity = "0"; setTimeout(function(){ document.getElementById("loading-overlay").style.display = "none"; }, 500);</script>';

// Récupération du dossier courant via l'URL (paramètre 'dir')
$requestDir = isset($_GET['dir']) ? $_GET['dir'] : '';

// Sécurisation : empêche de remonter dans l'arborescence (Directory Traversal)
$requestDir = str_replace(['..', '//'], '', $requestDir);
$requestDir = trim($requestDir, '/');

// Chemins complets pour l'affichage
$currentSourceDir = $sourceDirectory . ($requestDir ? '/' . $requestDir : '');
$currentThumbDir = $thumbDirectory . ($requestDir ? '/' . $requestDir : '');

if (!is_dir($currentSourceDir)) {
    die("Répertoire introuvable.");
}

// Scan du dossier courant pour l'affichage
$items = scandir($currentSourceDir);
$folders = [];
$images = [];

foreach ($items as $item) {
    if ($item === '.' || $item === '..') continue;
    
    $path = $currentSourceDir . '/' . $item;
    
    if (is_dir($path)) {
        $folders[] = $item;
    } else {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])) {
            $images[] = $item;
        }
    }
}
?>

<div class="nav">
    <a href="?">🏠 Accueil</a>
    <?php
    if ($requestDir) {
        $parts = explode('/', $requestDir);
        $path = '';
        foreach ($parts as $part) {
            $path .= ($path ? '/' : '') . $part;
            echo ' / <a href="?dir=' . urlencode($path) . '">' . htmlspecialchars($part) . '</a>';
        }
    }
    ?>
</div>

<div class="grid" id="gallery-grid">
    <?php foreach ($folders as $folder): ?>
        <div class="grid-item">
            <div class="card">
                <a href="?dir=<?php echo urlencode(($requestDir ? $requestDir . '/' : '') . $folder); ?>">
                    <span class="folder-icon">📁</span>
                    <span><?php echo htmlspecialchars($folder); ?></span>
                </a>
            </div>
        </div>
    <?php endforeach; ?>

    <?php foreach ($images as $image): ?>
        <div class="grid-item">
            <div class="card">
                <a href="<?php echo $currentSourceDir . '/' . $image; ?>" data-fancybox="gallery" data-caption="<?php echo htmlspecialchars($image); ?>">
                    <img src="<?php echo $currentThumbDir . '/' . $image; ?>" alt="<?php echo htmlspecialchars($image); ?>">
                    <small><?php echo htmlspecialchars($image); ?></small>
                </a>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<script>
    // Initialize Masonry
    var grid = document.querySelector('#gallery-grid');
    
    imagesLoaded(grid, function() {
      // init Masonry after all images have loaded
      var msnry = new Masonry(grid, {
        itemSelector: '.grid-item',
        columnWidth: 220,
        gutter: 15,
        fitWidth: true
      });
    });

    // Initialize Fancybox
    Fancybox.bind("[data-fancybox]", {});
</script>

</body>
</html>
