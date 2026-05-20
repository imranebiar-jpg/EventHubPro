<?php
/**
 * EventHub Pro — events/unregister.php
 * Désinscription via token unique (Partie 2.1 + bonus 4.1)
 */
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

// Support GET (lien email) et POST JSON (appel JS)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['token'])) {
    $token = htmlspecialchars($_GET['token']);
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data  = json_decode(file_get_contents('php://input'), true);
    $token = $data['token'] ?? '';
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Token manquant.']);
    exit;
}

if (empty($token)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Token invalide.']);
    exit;
}

try {
    $pdo = getDB();

    // Vérifier que le token existe
    $stmt = $pdo->prepare('SELECT id, event_id, name FROM registrations WHERE token = :token');
    $stmt->execute([':token' => $token]);
    $reg = $stmt->fetch();

    if (!$reg) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Token introuvable ou déjà utilisé.']);
        exit;
    }

    // Supprimer l'inscription
    $stmt = $pdo->prepare('DELETE FROM registrations WHERE token = :token');
    $stmt->execute([':token' => $token]);

    echo json_encode([
        'success'  => true,
        'message'  => 'Désinscription effectuée avec succès.',
        'event_id' => $reg['event_id'],
    ]);

} catch (PDOException $e) {
    error_log('[EventHub] unregister.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}
