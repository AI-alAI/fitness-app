<?php
// ajax_get_messages.php
session_start();
require_once 'config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode([]);
    exit;
}

$database = new Database();
$db = $database->getConnection();
$current_user = $_SESSION['user_id'];
$other_id = isset($_GET['other_id']) ? intval($_GET['other_id']) : 0;
$last_id = isset($_GET['last_id']) ? intval($_GET['last_id']) : 0;

if (!$other_id) {
    echo json_encode([]);
    exit;
}

// Fetch messages after last_id between the two users
$query = "SELECT m.*, 
          u1.nom as exp_nom, u1.prenom as exp_prenom,
          u2.nom as dest_nom, u2.prenom as dest_prenom
          FROM messages m
          JOIN utilisateurs u1 ON m.id_expediteur = u1.id_utilisateur
          JOIN utilisateurs u2 ON m.id_destinataire = u2.id_utilisateur
          WHERE ((m.id_expediteur = :user AND m.id_destinataire = :other)
              OR (m.id_expediteur = :other AND m.id_destinataire = :user))
          AND m.id_message > :last_id
          ORDER BY m.date_envoi ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':user', $current_user);
$stmt->bindParam(':other', $other_id);
$stmt->bindParam(':last_id', $last_id, PDO::PARAM_INT);
$stmt->execute();
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Mark incoming messages as read
foreach ($messages as $msg) {
    if ($msg['id_destinataire'] == $current_user && !$msg['lu']) {
        $update = $db->prepare("UPDATE messages SET lu = 1 WHERE id_message = :id");
        $update->bindParam(':id', $msg['id_message']);
        $update->execute();
    }
}

echo json_encode($messages);
?>