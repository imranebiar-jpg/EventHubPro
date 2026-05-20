<?php
/**
 * EventHub Pro — events/register.php
 * Inscription d'un participant (Parties 2.1, 2.2, 4.1)
 */

header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../mail/SendConfirmation.php';
require_once __DIR__ . '/../mail/AlertMailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

$data    = json_decode(file_get_contents('php://input'), true);
$eventId = isset($data['event_id']) ? (int)$data['event_id'] : 0;
$name    = isset($data['name'])     ? trim($data['name'])     : '';
$email   = isset($data['email'])    ? trim($data['email'])    : '';

if (!$eventId || !$name || !$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Données manquantes ou invalides.']);
    exit;
}

try {
    $pdo = getDB();

    // Récupérer l'événement avec le compteur d'inscrits
    $stmt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered_count
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Événement introuvable.']);
        exit;
    }

    if ($event['registered_count'] >= $event['capacity']) {
        echo json_encode(['success' => false, 'error' => 'Événement complet.', 'full' => true]);
        exit;
    }

    // Vérifier doublon
    $stmt = $pdo->prepare('SELECT id FROM registrations WHERE event_id = :eid AND email = :email');
    $stmt->execute([':eid' => $eventId, ':email' => $email]);
    if ($stmt->fetch()) {
        echo json_encode(['success' => false, 'error' => 'Vous êtes déjà inscrit(e) à cet événement.']);
        exit;
    }

    // ── Insérer l'inscription (Partie 2.1) ────────────────────────────
    $token = bin2hex(random_bytes(32)); // 64 caractères hexadécimaux, cryptographiquement sûr

    $stmt = $pdo->prepare(
        'INSERT INTO registrations (event_id, name, email, token, registered_at)
         VALUES (:eid, :name, :email, :token, NOW())'
    );
    $stmt->execute([
        ':eid'   => $eventId,
        ':name'  => $name,
        ':email' => $email,
        ':token' => $token,
    ]);
    $registrationId = (int)$pdo->lastInsertId();

    // ── Détecter le seuil 80% (Partie 2.2) ───────────────────────────
    $newCount   = $event['registered_count'] + 1;
    $capacityPct = round(($newCount / $event['capacity']) * 100);
    $isFull      = ($newCount >= $event['capacity']);
    $alertSent   = false;

    if ($capacityPct >= 80 && !$event['alert_sent']) {
        // Passer le compteur à jour dans $event avant d'envoyer l'alerte
        $event['registered_count'] = $newCount;
        $alertSent = AlertMailer::sendCapacityAlert($pdo, $event);
    }

    // ── Envoyer l'email de confirmation (Partie 2.1) ──────────────────
    SendConfirmation::send($pdo, $event, $name, $email, $token, $registrationId);

    echo json_encode([
        'success'         => true,
        'registration_id' => $registrationId,
        'token'           => $token,
        'capacity_pct'    => $capacityPct,
        'is_full'         => $isFull,
        'alert_sent'      => $alertSent,
    ]);

} catch (PDOException $e) {
    error_log('[EventHub] register.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}
