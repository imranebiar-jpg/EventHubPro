<?php
/**
 * EventHub Pro — events/create.php
 * Création d'un événement — CORRIGÉ (Partie 1.2)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Données JSON invalides.']);
    exit;
}

// Validation des champs obligatoires
$required = ['title', 'description', 'date', 'location', 'capacity', 'category', 'organizer_email'];
foreach ($required as $field) {
    if (empty($data[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Champ manquant : $field"]);
        exit;
    }
}

// Validation email
if (!filter_var($data['organizer_email'], FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Email organisateur invalide.']);
    exit;
}

// Validation capacité
$capacity = (int)$data['capacity'];
if ($capacity <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Capacité invalide.']);
    exit;
}

try {
    $pdo    = getDB();
    $result = createEvent($pdo, $data);

    echo json_encode([
        'success'  => true,
        'event_id' => $result,
        'message'  => 'Événement créé avec succès.'
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

/**
 * Insère un nouvel événement — VERSION CORRIGÉE (Partie 1.2)
 *
 * CORRECTIONS APPORTÉES :
 *   1. Injection SQL → requête préparée avec placeholders nommés (:title, etc.)
 *      La concaténation directe permettait : title = "x', 'y'); DROP TABLE events;--"
 *   2. query() → prepare() + execute()
 *      query() exécute sans liaison de paramètres, donc vulnérable.
 *   3. return true → return (int)$pdo->lastInsertId()
 *      Retourner toujours true masquait les échecs silencieux.
 *      lastInsertId() retourne 0 si l'insertion a échoué.
 *   4. Ajout de PDOException : si l'INSERT échoue (contrainte, DB down…),
 *      l'exception remonte jusqu'au catch du point d'entrée.
 *
 * @param  PDO   $pdo
 * @param  array $data  Données issues du formulaire (déjà validées)
 * @return int          ID de l'événement créé (> 0)
 * @throws PDOException si l'insertion échoue
 */
function createEvent(PDO $pdo, array $data): int
{
    // CORRECTION 1+2 : requête préparée, zéro concaténation
    $sql = "INSERT INTO events
                (title, description, event_date, location, capacity, category, organizer_email, created_at)
            VALUES
                (:title, :description, :event_date, :location, :capacity, :category, :organizer_email, NOW())";

    $stmt = $pdo->prepare($sql); // CORRECTION 2 : prepare() instead of query()

    $stmt->execute([
        ':title'           => trim($data['title']),
        ':description'     => trim($data['description']),
        ':event_date'      => $data['date'],
        ':location'        => trim($data['location']),
        ':capacity'        => (int)$data['capacity'],   // cast entier = sécurité supplémentaire
        ':category'        => trim($data['category']),
        ':organizer_email' => trim($data['organizer_email']),
    ]);

    // CORRECTION 3 : retourner l'ID réel (0 si échec)
    return (int)$pdo->lastInsertId();
}
