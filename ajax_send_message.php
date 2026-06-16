<?php
// ajax_send_message.php
session_start();
require_once 'config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['error' => 'Non authentifié']);
    exit;
}

$database = new Database();
$db = $database->getConnection();
$current_user = $_SESSION['user_id'];
$destinataire = isset($_POST['destinataire_id']) ? intval($_POST['destinataire_id']) : 0;
$message = trim($_POST['contenu'] ?? '');

if (!$destinataire || empty($message)) {
    echo json_encode(['error' => 'Message invalide']);
    exit;
}

// Insert the message
$query = "INSERT INTO messages (id_expediteur, id_destinataire, contenu, date_envoi, lu) 
          VALUES (:exp, :dest, :contenu, NOW(), 0)";
$stmt = $db->prepare($query);
$stmt->bindParam(':exp', $current_user);
$stmt->bindParam(':dest', $destinataire);
$stmt->bindParam(':contenu', $message);
if (!$stmt->execute()) {
    echo json_encode(['error' => 'Erreur base de données']);
    exit;
}

$new_id = $db->lastInsertId();

// Return the newly created message (so the frontend can display it instantly)
$query = "SELECT m.*, 
          u1.nom as exp_nom, u1.prenom as exp_prenom,
          u2.nom as dest_nom, u2.prenom as dest_prenom
          FROM messages m
          JOIN utilisateurs u1 ON m.id_expediteur = u1.id_utilisateur
          JOIN utilisateurs u2 ON m.id_destinataire = u2.id_utilisateur
          WHERE m.id_message = :id";
$stmt = $db->prepare($query);
$stmt->bindParam(':id', $new_id);
$stmt->execute();
$newMsg = $stmt->fetch(PDO::FETCH_ASSOC);

echo json_encode($newMsg);
?>