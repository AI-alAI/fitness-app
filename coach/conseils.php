<?php
// coach/conseils.php – version corrigée
require_once '../config/database.php';
require_once '../include/functions.php';
redirectIfNotRole(['coach', 'admin']);

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

// Récupérer l'id_coach réel
$stmt = $db->prepare("SELECT id_coach FROM coachs WHERE id_utilisateur = :user");
$stmt->bindParam(':user', $user_id);
$stmt->execute();
$coach = $stmt->fetch(PDO::FETCH_ASSOC);
$coach_id = $coach ? $coach['id_coach'] : 0;
if (!$coach_id) {
    die("Erreur : Vous n'êtes pas enregistré comme coach.");
}

// Ajouter un conseil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_conseil'])) {
    $type = $_POST['type'];
    $contenu = trim($_POST['contenu']);
    $destinataire_id = !empty($_POST['user_id']) ? intval($_POST['user_id']) : null;

    $query = "INSERT INTO recommandations (id_utilisateur, id_coach, type, contenu, date_creation) 
              VALUES (:uid, :coach, :type, :contenu, NOW())";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':uid', $destinataire_id);
    $stmt->bindParam(':coach', $coach_id);
    $stmt->bindParam(':type', $type);
    $stmt->bindParam(':contenu', $contenu);
    $stmt->execute();
    $_SESSION['message'] = "Conseil ajouté avec succès.";
    header("Location: conseils.php");
    exit();
}

// Modifier un conseil
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_conseil'])) {
    $id = intval($_POST['id']);
    $type = $_POST['type'];
    $contenu = trim($_POST['contenu']);
    $destinataire_id = !empty($_POST['user_id']) ? intval($_POST['user_id']) : null;

    $query = "UPDATE recommandations SET id_utilisateur = :uid, type = :type, contenu = :contenu 
              WHERE id = :id AND id_coach = :coach";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':uid', $destinataire_id);
    $stmt->bindParam(':type', $type);
    $stmt->bindParam(':contenu', $contenu);
    $stmt->bindParam(':id', $id);
    $stmt->bindParam(':coach', $coach_id);
    $stmt->execute();
    $_SESSION['message'] = "Conseil modifié.";
    header("Location: conseils.php");
    exit();
}

// Supprimer un conseil
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $query = "DELETE FROM recommandations WHERE id = :id AND id_coach = :coach";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $id);
    $stmt->bindParam(':coach', $coach_id);
    $stmt->execute();
    $_SESSION['message'] = "Conseil supprimé.";
    header("Location: conseils.php");
    exit();
}

// --- Filtres et pagination ---
$current_page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$per_page = 10;
$offset = ($current_page - 1) * $per_page;

$filter_type = isset($_GET['type']) ? trim($_GET['type']) : '';
$filter_user = isset($_GET['user']) ? intval($_GET['user']) : 0;

$where = ["r.id_coach = :coach"];
$params = [':coach' => $coach_id];
if (!empty($filter_type)) {
    $where[] = "r.type = :type";
    $params[':type'] = $filter_type;
}
if ($filter_user > 0) {
    $where[] = "r.id_utilisateur = :user";
    $params[':user'] = $filter_user;
}

$whereClause = "WHERE " . implode(" AND ", $where);

$sqlCount = "SELECT COUNT(*) FROM recommandations r $whereClause";
$stmtCount = $db->prepare($sqlCount);
foreach ($params as $k => $v) $stmtCount->bindValue($k, $v);
$stmtCount->execute();
$total_recommendations = $stmtCount->fetchColumn();
$total_pages = ceil($total_recommendations / $per_page);

$sql = "SELECT r.*, u.nom, u.prenom 
        FROM recommandations r
        LEFT JOIN utilisateurs u ON r.id_utilisateur = u.id_utilisateur
        $whereClause
        ORDER BY r.date_creation DESC
        LIMIT :limit OFFSET :offset";
$stmt = $db->prepare($sql);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':limit', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$conseils = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Récupérer les utilisateurs assignés (pour la liste déroulante)
$stmt = $db->prepare("SELECT DISTINCT u.id_utilisateur, u.nom, u.prenom 
                      FROM utilisateurs u
                      JOIN assignations a ON u.id_utilisateur = a.id_utilisateur
                      JOIN programmes p ON a.id_programme = p.id_programme
                      WHERE p.id_coach = :coach
                      ORDER BY u.nom");
$stmt->bindParam(':coach', $coach_id);
$stmt->execute();
$assigned_users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistiques avec valeurs par défaut pour éviter les warnings
$total_all = $db->prepare("SELECT COUNT(*) FROM recommandations WHERE id_coach = :coach");
$total_all->bindParam(':coach', $coach_id);
$total_all->execute();
$stats_total = $total_all->fetchColumn();

$stats_by_type = $db->prepare("SELECT type, COUNT(*) as count FROM recommandations WHERE id_coach = :coach GROUP BY type");
$stats_by_type->bindParam(':coach', $coach_id);
$stats_by_type->execute();
$type_counts_raw = $stats_by_type->fetchAll(PDO::FETCH_KEY_PAIR);

// Définir les valeurs par défaut pour les 4 types
$default_types = ['nutrition' => 0, 'entrainement' => 0, 'motivation' => 0, 'recuperation' => 0];
$type_counts = array_merge($default_types, $type_counts_raw);

$page_title = 'Conseils personnalisés';
include '../include/header.php';
?>

<div class="mb-8">
    <h1 class="text-3xl font-bold text-gray-800">Conseils & Recommandations</h1>
    <p class="text-gray-600 mt-2">Envoyez des conseils personnalisés à vos utilisateurs.</p>
</div>

<?php if (isset($_SESSION['message'])): ?>
    <div class="bg-green-100 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded shadow-sm">
        <?= htmlspecialchars($_SESSION['message']); unset($_SESSION['message']); ?>
    </div>
<?php endif; ?>

<!-- Cartes statistiques (corrigées) -->
<div class="grid grid-cols-1 sm:grid-cols-4 gap-4 mb-8">
    <div class="bg-white rounded-xl shadow p-4 text-center">
        <p class="text-gray-500 text-sm">Total conseils</p>
        <p class="text-2xl font-bold text-purple-600"><?= (int)$stats_total ?></p>
    </div>
    <?php
    $icons = ['nutrition' => '🍎', 'entrainement' => '🏋️', 'motivation' => '💪', 'recuperation' => '🧘'];
    foreach ($icons as $type => $icon):
        $count = $type_counts[$type] ?? 0;
        $colorClass = $count > 0 ? 'text-blue-600' : 'text-gray-400';
    ?>
        <div class="bg-white rounded-xl shadow p-4 text-center">
            <p class="text-gray-500 text-sm"><?= $icon ?> <?= ucfirst($type) ?></p>
            <p class="text-2xl font-bold <?= $colorClass ?>"><?= $count ?></p>
        </div>
    <?php endforeach; ?>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Formulaire d'ajout -->
    <div class="bg-white rounded-xl shadow-md p-6">
        <h2 class="text-xl font-bold mb-4">📝 Nouveau conseil</h2>
        <form method="POST">
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Type</label>
                <select name="type" class="w-full border rounded-lg px-3 py-2 focus:ring-purple-500 focus:border-purple-500">
                    <option value="nutrition">🍎 Nutrition</option>
                    <option value="entrainement">🏋️ Entraînement</option>
                    <option value="motivation">💪 Motivation</option>
                    <option value="recuperation">🧘 Récupération</option>
                </select>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Destinataire</label>
                <select name="user_id" class="w-full border rounded-lg px-3 py-2">
                    <option value="">📢 Tous mes utilisateurs</option>
                    <?php foreach ($assigned_users as $u): ?>
                        <option value="<?= $u['id_utilisateur'] ?>">👤 <?= htmlspecialchars($u['prenom'] . ' ' . $u['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="text-xs text-gray-400 mt-1">Sélectionnez un utilisateur pour un conseil privé.</p>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 mb-1">Message / Conseil</label>
                <textarea name="contenu" rows="4" required class="w-full border rounded-lg px-3 py-2" placeholder="Ex: Pensez à bien vous hydrater avant chaque séance..."></textarea>
            </div>
            <button type="submit" name="add_conseil" class="w-full bg-purple-600 text-white py-2 rounded-lg hover:bg-purple-700 transition shadow">
                ✨ Publier le conseil
            </button>
        </form>
    </div>

    <!-- Liste des conseils envoyés -->
    <div class="lg:col-span-2 bg-white rounded-xl shadow-md p-6">
        <div class="flex flex-wrap justify-between items-center mb-4 gap-3">
            <h2 class="text-xl font-bold">📋 Mes conseils envoyés</h2>
            <form method="GET" class="flex gap-2 flex-wrap">
                <select name="type" class="border rounded px-2 py-1 text-sm">
                    <option value="">Tous types</option>
                    <option value="nutrition" <?= $filter_type == 'nutrition' ? 'selected' : '' ?>>Nutrition</option>
                    <option value="entrainement" <?= $filter_type == 'entrainement' ? 'selected' : '' ?>>Entraînement</option>
                    <option value="motivation" <?= $filter_type == 'motivation' ? 'selected' : '' ?>>Motivation</option>
                    <option value="recuperation" <?= $filter_type == 'recuperation' ? 'selected' : '' ?>>Récupération</option>
                </select>
                <select name="user" class="border rounded px-2 py-1 text-sm">
                    <option value="0">Tous destinataires</option>
                    <?php foreach ($assigned_users as $u): ?>
                        <option value="<?= $u['id_utilisateur'] ?>" <?= $filter_user == $u['id_utilisateur'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($u['prenom'] . ' ' . $u['nom']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="bg-gray-200 px-3 py-1 rounded text-sm">Filtrer</button>
                <a href="conseils.php" class="text-purple-600 text-sm underline self-center">Réinitialiser</a>
            </form>
        </div>

        <?php if (count($conseils) > 0): ?>
            <div class="space-y-4 max-h-[600px] overflow-y-auto pr-2">
                <?php foreach ($conseils as $c): ?>
                    <div class="border rounded-lg p-4 hover:shadow-md transition bg-gray-50">
                        <div class="flex justify-between items-start">
                            <div class="flex-1">
                                <div class="flex flex-wrap gap-2 items-center mb-1">
                                    <span class="px-2 py-1 text-xs rounded-full bg-purple-100 text-purple-800">
                                        <?= ucfirst($c['type']) ?>
                                    </span>
                                    <span class="text-sm text-gray-500"><?= date('d/m/Y H:i', strtotime($c['date_creation'])) ?></span>
                                </div>
                                <p class="text-gray-700 mt-1"><?= nl2br(htmlspecialchars($c['contenu'])) ?></p>
                                <p class="text-xs text-gray-400 mt-2">
                                    Pour : <?= $c['id_utilisateur'] ? htmlspecialchars($c['prenom'] . ' ' . $c['nom']) : '<span class="text-purple-600">Tous mes clients</span>' ?>
                                </p>
                            </div>
                            <div class="flex gap-2 ml-3">
                                <button onclick='editConseil(<?= htmlspecialchars(json_encode($c)) ?>);' class="text-blue-500 hover:text-blue-700">
                                    <i class="fas fa-edit"></i>
                                </button>
                                <a href="?delete=<?= $c['id'] ?>&<?= http_build_query(['type' => $filter_type, 'user' => $filter_user, 'page' => $current_page]) ?>" 
                                   onclick="return confirm('Supprimer ce conseil ?')" 
                                   class="text-red-500 hover:text-red-700">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($total_pages > 1): ?>
                <div class="flex justify-center mt-6 gap-2">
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
        <?php else: ?>
            <p class="text-gray-500 text-center py-8">Aucun conseil envoyé pour le moment.</p>
        <?php endif; ?>
    </div>
</div>

<!-- Modal d'édition -->
<div id="editModal" class="fixed inset-0 bg-gray-600 bg-opacity-50 hidden overflow-y-auto h-full w-full z-50">
    <div class="relative top-20 mx-auto p-5 border w-96 shadow-lg rounded-lg bg-white">
        <div class="flex justify-between items-center mb-4">
            <h3 class="text-lg font-bold">✏️ Modifier le conseil</h3>
            <button onclick="closeEditModal()" class="text-gray-400 hover:text-gray-600">&times;</button>
        </div>
        <form id="editForm" method="POST">
            <input type="hidden" name="id" id="edit_id">
            <div class="mb-4">
                <label class="block text-sm font-bold mb-1">Type</label>
                <select name="type" id="edit_type" class="w-full border rounded px-3 py-2">
                    <option value="nutrition">Nutrition</option>
                    <option value="entrainement">Entraînement</option>
                    <option value="motivation">Motivation</option>
                    <option value="recuperation">Récupération</option>
                </select>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-bold mb-1">Destinataire</label>
                <select name="user_id" id="edit_user_id" class="w-full border rounded px-3 py-2">
                    <option value="">Tous mes utilisateurs</option>
                    <?php foreach ($assigned_users as $u): ?>
                        <option value="<?= $u['id_utilisateur'] ?>"><?= htmlspecialchars($u['prenom'] . ' ' . $u['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="mb-4">
                <label class="block text-sm font-bold mb-1">Contenu</label>
                <textarea name="contenu" id="edit_contenu" rows="4" required class="w-full border rounded px-3 py-2"></textarea>
            </div>
            <button type="submit" name="edit_conseil" class="w-full bg-purple-600 text-white py-2 rounded hover:bg-purple-700">💾 Enregistrer</button>
        </form>
    </div>
</div>

<script>
function editConseil(conseil) {
    document.getElementById('edit_id').value = conseil.id;
    document.getElementById('edit_type').value = conseil.type;
    document.getElementById('edit_user_id').value = conseil.id_utilisateur || '';
    document.getElementById('edit_contenu').value = conseil.contenu;
    document.getElementById('editModal').classList.remove('hidden');
}
function closeEditModal() {
    document.getElementById('editModal').classList.add('hidden');
}
</script>

<?php include '../include/footer.php'; ?>