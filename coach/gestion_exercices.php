<?php
// coach/gestion_exercices.php
require_once '../config/database.php';
require_once '../include/functions.php';
redirectIfNotRole(['coach', 'admin']);

$database = new Database();
$db = $database->getConnection();

$uploadDir = '../uploads/videos/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

// Helper: vérification MIME des vidéos
function validateVideoFile($file) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    return in_array($mime, ['video/mp4', 'video/webm', 'video/ogg']);
}

// Récupérer l'id_coach
$stmt = $db->prepare("SELECT id_coach FROM coachs WHERE id_utilisateur = :user");
$stmt->bindParam(':user', $_SESSION['user_id']);
$stmt->execute();
$coach = $stmt->fetch(PDO::FETCH_ASSOC);
$coach_id = $coach ? $coach['id_coach'] : 0;

// Récupérer tous les programmes du coach (pour filtres et association)
$programmes = [];
if ($coach_id) {
    $stmt = $db->prepare("SELECT id_programme, titre FROM programmes WHERE id_coach = :coach ORDER BY titre");
    $stmt->bindParam(':coach', $coach_id);
    $stmt->execute();
    $programmes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Récupérer les catégories distinctes pour le filtre
$categories = $db->query("SELECT DISTINCT categorie FROM exercices WHERE categorie IS NOT NULL AND categorie != '' ORDER BY categorie")->fetchAll(PDO::FETCH_COLUMN);

// --- CRUD avec gestion améliorée ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        // AJOUT
        if ($_POST['action'] === 'add') {
            $nom = trim($_POST['nom_exercice']);
            $categorie = trim($_POST['categorie']);
            $description = trim($_POST['description']);
            $niveau = $_POST['niveau_difficulte'];
            $id_programme = !empty($_POST['id_programme']) ? intval($_POST['id_programme']) : null;
            $video_url = '';

            if (isset($_FILES['video_file']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK) {
                if (validateVideoFile($_FILES['video_file'])) {
                    $ext = strtolower(pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION));
                    $newName = uniqid() . '.' . $ext;
                    if (move_uploaded_file($_FILES['video_file']['tmp_name'], $uploadDir . $newName)) {
                        $video_url = 'uploads/videos/' . $newName;
                    } else {
                        $_SESSION['message'] = "Erreur lors de l'upload.";
                        header("Location: gestion_exercices.php");
                        exit();
                    }
                } else {
                    $_SESSION['message'] = "Format vidéo non autorisé (MP4, WebM, OGG uniquement).";
                    header("Location: gestion_exercices.php");
                    exit();
                }
            } elseif (!empty($_POST['video_url'])) {
                $video_url = trim($_POST['video_url']);
            }

            $stmt = $db->prepare("INSERT INTO exercices (nom_exercice, categorie, description, niveau_difficulte, video_url, id_programme) VALUES (:nom, :cat, :desc, :niv, :video, :prog)");
            $stmt->bindParam(':nom', $nom);
            $stmt->bindParam(':cat', $categorie);
            $stmt->bindParam(':desc', $description);
            $stmt->bindParam(':niv', $niveau);
            $stmt->bindParam(':video', $video_url);
            $stmt->bindParam(':prog', $id_programme);
            $stmt->execute();
            $_SESSION['message'] = "Exercice ajouté.";
            header("Location: gestion_exercices.php");
            exit();
        }
        // MODIFICATION
        elseif ($_POST['action'] === 'edit') {
            $id = intval($_POST['id_exercice']);
            $nom = trim($_POST['nom_exercice']);
            $categorie = trim($_POST['categorie']);
            $description = trim($_POST['description']);
            $niveau = $_POST['niveau_difficulte'];
            $id_programme = !empty($_POST['id_programme']) ? intval($_POST['id_programme']) : null;
            $video_url = $_POST['existing_video_url'] ?? '';
            $delete_video = isset($_POST['delete_video']) && $_POST['delete_video'] == 1;

            // Gestion de la suppression de la vidéo existante
            if ($delete_video && !empty($video_url) && strpos($video_url, 'uploads/') === 0) {
                $filePath = '../' . $video_url;
                if (file_exists($filePath)) unlink($filePath);
                $video_url = '';
            }

            // Upload d'une nouvelle vidéo
            if (isset($_FILES['video_file']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK) {
                if (validateVideoFile($_FILES['video_file'])) {
                    $ext = strtolower(pathinfo($_FILES['video_file']['name'], PATHINFO_EXTENSION));
                    $newName = uniqid() . '.' . $ext;
                    if (move_uploaded_file($_FILES['video_file']['tmp_name'], $uploadDir . $newName)) {
                        // Supprimer l'ancienne vidéo si elle existe
                        if (!empty($video_url) && strpos($video_url, 'uploads/') === 0) {
                            $oldFile = '../' . $video_url;
                            if (file_exists($oldFile)) unlink($oldFile);
                        }
                        $video_url = 'uploads/videos/' . $newName;
                    }
                } else {
                    $_SESSION['message'] = "Format vidéo non autorisé.";
                    header("Location: gestion_exercices.php");
                    exit();
                }
            } elseif (!empty($_POST['video_url']) && !$delete_video) {
                // Mise à jour d'une URL externe (YouTube)
                $video_url = trim($_POST['video_url']);
            }

            $stmt = $db->prepare("UPDATE exercices SET nom_exercice=:nom, categorie=:cat, description=:desc, niveau_difficulte=:niv, video_url=:video, id_programme=:prog WHERE id_exercice=:id");
            $stmt->bindParam(':nom', $nom);
            $stmt->bindParam(':cat', $categorie);
            $stmt->bindParam(':desc', $description);
            $stmt->bindParam(':niv', $niveau);
            $stmt->bindParam(':video', $video_url);
            $stmt->bindParam(':prog', $id_programme);
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            $_SESSION['message'] = "Exercice modifié.";
            header("Location: gestion_exercices.php");
            exit();
        }
        // SUPPRESSION
        elseif ($_POST['action'] === 'delete') {
            $id = intval($_POST['id_exercice']);
            $stmt = $db->prepare("SELECT video_url FROM exercices WHERE id_exercice=:id");
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            $exo = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($exo && !empty($exo['video_url']) && strpos($exo['video_url'], 'uploads/') === 0) {
                $filePath = '../' . $exo['video_url'];
                if (file_exists($filePath)) unlink($filePath);
            }
            $stmt = $db->prepare("DELETE FROM exercices WHERE id_exercice=:id");
            $stmt->bindParam(':id', $id);
            $stmt->execute();
            $_SESSION['message'] = "Exercice supprimé.";
            header("Location: gestion_exercices.php");
            exit();
        }
    }
}

// --- Filtres et pagination ---
$current_page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 9;
$offset = ($current_page - 1) * $per_page;

$filters = [
    'search' => isset($_GET['search']) ? trim($_GET['search']) : '',
    'categorie' => isset($_GET['categorie']) ? trim($_GET['categorie']) : '',
    'niveau' => isset($_GET['niveau']) ? trim($_GET['niveau']) : '',
    'programme' => isset($_GET['programme']) ? intval($_GET['programme']) : 0
];

// Construction de la requête avec filtres
$where = [];
$params = [];
if ($coach_id) {
    $where[] = "e.id_programme IN (SELECT id_programme FROM programmes WHERE id_coach = :coach) OR e.id_programme IS NULL";
    $params[':coach'] = $coach_id;
}
if (!empty($filters['search'])) {
    $where[] = "(e.nom_exercice LIKE :search OR e.description LIKE :search)";
    $params[':search'] = "%{$filters['search']}%";
}
if (!empty($filters['categorie'])) {
    $where[] = "e.categorie = :categorie";
    $params[':categorie'] = $filters['categorie'];
}
if (!empty($filters['niveau'])) {
    $where[] = "e.niveau_difficulte = :niveau";
    $params[':niveau'] = $filters['niveau'];
}
if (!empty($filters['programme'])) {
    $where[] = "e.id_programme = :programme";
    $params[':programme'] = $filters['programme'];
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sqlTotal = "SELECT COUNT(*) FROM exercices e LEFT JOIN programmes p ON e.id_programme = p.id_programme $whereClause";
$stmtTotal = $db->prepare($sqlTotal);
foreach ($params as $k => $v) $stmtTotal->bindValue($k, $v);
$stmtTotal->execute();
$total_exercices = $stmtTotal->fetchColumn();
$total_pages = ceil($total_exercices / $per_page);

$sql = "SELECT e.*, p.titre as programme_titre 
        FROM exercices e
        LEFT JOIN programmes p ON e.id_programme = p.id_programme
        $whereClause
        ORDER BY e.categorie, e.nom_exercice
        LIMIT :limit OFFSET :offset";
$stmt = $db->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$exercices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistiques (basées sur tous les exercices du coach, sans filtre)
$total_all = $db->prepare("SELECT COUNT(*) FROM exercices e WHERE e.id_programme IN (SELECT id_programme FROM programmes WHERE id_coach = :coach) OR e.id_programme IS NULL");
$total_all->bindParam(':coach', $coach_id);
$total_all->execute();
$total_exercices_all = $total_all->fetchColumn();

$total_videos = $db->prepare("SELECT COUNT(*) FROM exercices e WHERE (e.id_programme IN (SELECT id_programme FROM programmes WHERE id_coach = :coach) OR e.id_programme IS NULL) AND e.video_url IS NOT NULL AND e.video_url != ''");
$total_videos->bindParam(':coach', $coach_id);
$total_videos->execute();
$total_videos = $total_videos->fetchColumn();

$page_title = 'Gestion des exercices';
include '../include/header.php';
?>

<div class="mb-8">
    <h1 class="text-3xl font-bold text-gray-800">Gestion des exercices</h1>
    <p class="text-gray-600">Ajoutez, modifiez ou supprimez des exercices. Formats vidéo acceptés : MP4, WebM, OGG.</p>
</div>

<?php if (isset($_SESSION['message'])): ?>
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded"><?= $_SESSION['message']; unset($_SESSION['message']); ?></div>
<?php endif; ?>

<!-- Cartes statistiques -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8">
    <div class="bg-white rounded-xl shadow-md p-4 text-center"><p class="text-gray-500 text-sm">Total exercices</p><p class="text-2xl font-bold text-purple-600"><?= $total_exercices_all ?></p></div>
    <div class="bg-white rounded-xl shadow-md p-4 text-center"><p class="text-gray-500 text-sm">Avec vidéo</p><p class="text-2xl font-bold text-blue-600"><?= $total_videos ?></p></div>
    <div class="bg-white rounded-xl shadow-md p-4 text-center"><p class="text-gray-500 text-sm">Liés à un programme</p><p class="text-2xl font-bold text-green-600"><?= $total_exercices_all - $total_videos ?></p></div>
</div>

<!-- Barre de filtres -->
<form method="GET" class="bg-white p-4 rounded-xl shadow-sm mb-6 flex flex-wrap gap-3 items-end">
    <div><label class="block text-sm font-medium text-gray-700">Recherche</label><input type="text" name="search" value="<?= htmlspecialchars($filters['search']) ?>" placeholder="Nom ou description" class="border rounded px-3 py-2 w-48"></div>
    <div><label class="block text-sm font-medium text-gray-700">Catégorie</label><select name="categorie" class="border rounded px-3 py-2"><option value="">Toutes</option><?php foreach ($categories as $cat): ?><option value="<?= htmlspecialchars($cat) ?>" <?= $filters['categorie'] == $cat ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option><?php endforeach; ?></select></div>
    <div><label class="block text-sm font-medium text-gray-700">Niveau</label><select name="niveau" class="border rounded px-3 py-2"><option value="">Tous</option><option value="facile" <?= $filters['niveau'] == 'facile' ? 'selected' : '' ?>>Facile</option><option value="moyen" <?= $filters['niveau'] == 'moyen' ? 'selected' : '' ?>>Moyen</option><option value="difficile" <?= $filters['niveau'] == 'difficile' ? 'selected' : '' ?>>Difficile</option></select></div>
    <div><label class="block text-sm font-medium text-gray-700">Programme</label><select name="programme" class="border rounded px-3 py-2"><option value="0">Tous</option><?php foreach ($programmes as $p): ?><option value="<?= $p['id_programme'] ?>" <?= $filters['programme'] == $p['id_programme'] ? 'selected' : '' ?>><?= htmlspecialchars($p['titre']) ?></option><?php endforeach; ?></select></div>
    <div><button type="submit" class="bg-purple-600 text-white px-4 py-2 rounded hover:bg-purple-700">Filtrer</button></div>
    <div><a href="gestion_exercices.php" class="text-purple-600 underline">Réinitialiser</a></div>
</form>

<!-- Bouton Ajouter et résultat pagination -->
<div class="flex flex-wrap justify-between items-center mb-4 gap-4">
    <button onclick="openAddModal()" class="bg-purple-600 text-white px-5 py-2 rounded-lg hover:bg-purple-700 transition"><i class="fas fa-plus mr-2"></i>Ajouter un exercice</button>
    <div class="text-sm text-gray-500"><?= $total_exercices ?> exercice(s) trouvé(s) – Page <?= $current_page ?> sur <?= $total_pages ?></div>
</div>

<!-- Grille des exercices -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php foreach ($exercices as $exo): ?>
        <div class="bg-white rounded-xl shadow-md overflow-hidden hover:shadow-lg transition flex flex-col">
            <div class="p-5">
                <div class="flex justify-between items-start">
                    <h3 class="text-xl font-bold text-gray-800"><?= htmlspecialchars($exo['nom_exercice']) ?></h3>
                    <div class="flex space-x-2">
                        <button onclick='editExercice(<?= json_encode($exo) ?>)' class="text-blue-600 hover:text-blue-800"><i class="fas fa-edit"></i></button>
                        <form method="POST" onsubmit="return confirm('Supprimer définitivement cet exercice ?');" class="inline">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_exercice" value="<?= $exo['id_exercice'] ?>">
                            <button type="submit" class="text-red-600 hover:text-red-800"><i class="fas fa-trash"></i></button>
                        </form>
                    </div>
                </div>
                <?php if ($exo['programme_titre']): ?>
                    <p class="text-xs text-purple-600 mt-1">Programme: <?= htmlspecialchars($exo['programme_titre']) ?></p>
                <?php endif; ?>
                <p class="text-gray-600 text-sm mt-2"><?= nl2br(htmlspecialchars(substr($exo['description'], 0, 120))) ?></p>
                <div class="mt-3 flex flex-wrap gap-2 text-xs">
                    <span class="px-2 py-1 bg-gray-100 rounded"><?= htmlspecialchars($exo['categorie'] ?: 'Général') ?></span>
                    <span class="px-2 py-1 rounded <?= $exo['niveau_difficulte']=='facile'?'bg-green-100':($exo['niveau_difficulte']=='moyen'?'bg-yellow-100':'bg-red-100') ?>">
                        <?= ucfirst($exo['niveau_difficulte']) ?>
                    </span>
                </div>

                <!-- Aperçu vidéo (charge au clic) -->
                <?php if (!empty($exo['video_url'])): ?>
                    <div class="mt-3">
                        <button class="video-preview-btn text-sm bg-gray-200 hover:bg-gray-300 px-3 py-1 rounded" data-video="<?= htmlspecialchars($exo['video_url']) ?>">▶ Aperçu vidéo</button>
                        <div class="video-container hidden mt-2"></div>
                    </div>
                <?php else: ?>
                    <div class="mt-3 text-gray-400 text-sm"><i class="fas fa-video-slash mr-1"></i> Aucune vidéo</div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php if (count($exercices) == 0): ?>
    <div class="text-center py-8 text-gray-500">Aucun exercice correspondant.</div>
<?php endif; ?>

<!-- Pagination -->
<?php if ($total_pages > 1): ?>
    <div class="flex justify-center mt-8 gap-2">
        <?php if ($current_page > 1): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page - 1])) ?>" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">« Précédent</a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $total_pages; $p++): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>" class="px-3 py-1 <?= $p == $current_page ? 'bg-purple-600 text-white' : 'bg-gray-200 hover:bg-gray-300' ?> rounded"><?= $p ?></a>
        <?php endfor; ?>
        <?php if ($current_page < $total_pages): ?>
            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $current_page + 1])) ?>" class="px-3 py-1 bg-gray-200 rounded hover:bg-gray-300">Suivant »</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- Modals (Ajout et Édition) – avec gestion de suppression de vidéo dans l'édition -->
<!-- [Le contenu des modals est long mais identique à l'original, avec ajout d'une case "Supprimer la vidéo" dans editModal] -->
<!-- Je vous fournis ci-dessous les modals adaptés -->

<!-- Modal Add (identique à l'original, mais avec un spinner) -->
<div id="addModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-[500px] shadow-lg rounded-lg bg-white">
        <div class="flex justify-between mb-4"><h3 class="text-lg font-bold">Nouvel exercice</h3><button onclick="closeAddModal()">&times;</button></div>
        <form id="addForm" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="add">
            <div class="mb-2"><label class="font-semibold">Nom *</label><input type="text" name="nom_exercice" required class="w-full p-2 border rounded"></div>
            <div class="mb-2"><label class="font-semibold">Catégorie</label><input type="text" name="categorie" class="w-full p-2 border rounded"></div>
            <div class="mb-2"><label class="font-semibold">Description</label><textarea name="description" rows="2" class="w-full p-2 border rounded"></textarea></div>
            <div class="mb-2"><label class="font-semibold">Niveau</label><select name="niveau_difficulte" class="w-full p-2 border rounded"><option value="facile">Facile</option><option value="moyen">Moyen</option><option value="difficile">Difficile</option></select></div>
            <div class="mb-2"><label class="font-semibold">Associer à un programme</label><select name="id_programme" class="w-full p-2 border rounded"><option value="">-- Aucun --</option><?php foreach ($programmes as $prog): ?><option value="<?= $prog['id_programme'] ?>"><?= htmlspecialchars($prog['titre']) ?></option><?php endforeach; ?></select></div>
            <div class="mb-2"><label class="font-semibold">Uploader une vidéo (MP4, WebM, OGG)</label><input type="file" name="video_file" accept="video/*" class="w-full p-2 border rounded" id="add_video_file"></div>
            <div class="mb-2"><label class="font-semibold">OU URL vidéo (YouTube)</label><input type="url" name="video_url" class="w-full p-2 border rounded" id="add_video_url" placeholder="https://www.youtube.com/watch?v=..."></div>
            <div class="mb-2" id="add_preview_area"></div>
            <div id="addSpinner" class="hidden text-center py-2">⏳ Upload en cours...</div>
            <button type="submit" class="w-full bg-purple-600 text-white py-2 rounded mt-2">Ajouter</button>
        </form>
    </div>
</div>

<!-- Modal Edit (avec option "Supprimer la vidéo existante") -->
<div id="editModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-[500px] shadow-lg rounded-lg bg-white">
        <div class="flex justify-between mb-4"><h3 class="text-lg font-bold">Modifier exercice</h3><button onclick="closeEditModal()">&times;</button></div>
        <form id="editForm" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id_exercice" id="edit_id">
            <input type="hidden" name="existing_video_url" id="edit_existing_video">
            <div class="mb-2"><label class="font-semibold">Nom</label><input type="text" name="nom_exercice" id="edit_nom" required class="w-full p-2 border rounded"></div>
            <div class="mb-2"><label class="font-semibold">Catégorie</label><input type="text" name="categorie" id="edit_categorie" class="w-full p-2 border rounded"></div>
            <div class="mb-2"><label class="font-semibold">Description</label><textarea name="description" id="edit_description" rows="2" class="w-full p-2 border rounded"></textarea></div>
            <div class="mb-2"><label class="font-semibold">Niveau</label><select name="niveau_difficulte" id="edit_niveau" class="w-full p-2 border rounded"><option value="facile">Facile</option><option value="moyen">Moyen</option><option value="difficile">Difficile</option></select></div>
            <div class="mb-2"><label class="font-semibold">Associer à un programme</label><select name="id_programme" id="edit_programme" class="w-full p-2 border rounded"><option value="">-- Aucun --</option><?php foreach ($programmes as $prog): ?><option value="<?= $prog['id_programme'] ?>"><?= htmlspecialchars($prog['titre']) ?></option><?php endforeach; ?></select></div>
            <div class="mb-2"><label class="font-semibold">Remplacer par une nouvelle vidéo (fichier)</label><input type="file" name="video_file" accept="video/*" class="w-full p-2 border rounded" id="edit_video_file"></div>
            <div class="mb-2"><label class="font-semibold">OU modifier l'URL vidéo existante</label><input type="url" name="video_url" id="edit_video_url" class="w-full p-2 border rounded"></div>
            <div class="mb-2"><label class="font-semibold"><input type="checkbox" name="delete_video" value="1"> Supprimer la vidéo actuelle</label></div>
            <div class="mb-2" id="edit_preview_area"></div>
            <div id="editSpinner" class="hidden text-center py-2">⏳ Mise à jour en cours...</div>
            <button type="submit" class="w-full bg-purple-600 text-white py-2 rounded">Enregistrer</button>
        </form>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
// Gestion des previews (identique)
function updatePreview(fileInput, urlInput, previewDiv) {
    // ... (conservez le code existant)
}
// Pour les boutons "Aperçu vidéo"
document.querySelectorAll('.video-preview-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        let container = this.nextElementSibling;
        let videoUrl = this.dataset.video;
        if (container.classList.contains('hidden')) {
            container.classList.remove('hidden');
            // Déterminer le type de médium
            if (videoUrl.startsWith('uploads/')) {
                container.innerHTML = `<video controls class="w-full rounded"><source src="../${videoUrl}" type="video/mp4"></video>`;
            } else if (videoUrl.includes('youtube.com') || videoUrl.includes('youtu.be')) {
                let embed = getYouTubeEmbedUrl(videoUrl);
                if (embed) container.innerHTML = `<div class="relative pt-[56.25%]"><iframe class="absolute inset-0 w-full h-full" src="${embed}" frameborder="0" allowfullscreen></iframe></div>`;
                else container.innerHTML = `<a href="${escapeHtml(videoUrl)}" target="_blank" class="text-purple-600">Lien externe</a>`;
            } else {
                container.innerHTML = `<a href="${escapeHtml(videoUrl)}" target="_blank" class="text-purple-600">Lien vidéo</a>`;
            }
        } else {
            container.classList.add('hidden');
            container.innerHTML = '';
        }
    });
});

// Spinner lors de la soumission des formulaires
$('#addForm, #editForm').on('submit', function() {
    $(this).find('button[type="submit"]').prop('disabled', true);
    $(this).find('#addSpinner, #editSpinner').removeClass('hidden');
});

function getYouTubeEmbedUrl(url) {
    let match = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([^&?\/\s]{11})/);
    return match ? 'https://www.youtube.com/embed/' + match[1] : null;
}
function escapeHtml(text) { return $('<div>').text(text).html(); }

// Fonctions open, close, editExercice (gardez celles existantes avec le chargement des données)
function openAddModal() { document.getElementById('addModal').classList.remove('hidden'); }
function closeAddModal() { document.getElementById('addModal').classList.add('hidden'); }
function closeEditModal() { document.getElementById('editModal').classList.add('hidden'); }
function editExercice(exo) {
    document.getElementById('edit_id').value = exo.id_exercice;
    document.getElementById('edit_nom').value = exo.nom_exercice;
    document.getElementById('edit_categorie').value = exo.categorie || '';
    document.getElementById('edit_description').value = exo.description || '';
    document.getElementById('edit_niveau').value = exo.niveau_difficulte;
    document.getElementById('edit_programme').value = exo.id_programme || '';
    document.getElementById('edit_video_url').value = exo.video_url || '';
    document.getElementById('edit_existing_video').value = exo.video_url || '';
    document.getElementById('edit_video_file').value = '';
    document.getElementById('editModal').classList.remove('hidden');
}
</script>

<?php include '../include/footer.php'; ?>