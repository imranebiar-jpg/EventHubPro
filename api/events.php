<?php
/**
 * EventHub Pro — api/events.php
 * Endpoint AJAX — Liste et recherche des événements (Partie 1.3)
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

$params = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $params = json_decode(file_get_contents('php://input'), true) ?? [];
} else {
    $params = $_GET;
}

$keyword   = isset($params['keyword'])    ? trim($params['keyword'])    : '';
$category  = isset($params['category'])   ? trim($params['category'])   : '';
$dateFrom  = isset($params['date_from'])  ? trim($params['date_from'])  : '';
$dateTo    = isset($params['date_to'])    ? trim($params['date_to'])    : '';
$hasPlaces = isset($params['has_places']) ? (bool)$params['has_places'] : false;
$page      = isset($params['page'])       ? max(1, (int)$params['page']): 1;
$perPage   = 6;

try {
    $pdo    = getDB();
    $result = searchEvents($pdo, $keyword, $category, $dateFrom, $dateTo, $hasPlaces, $page, $perPage);

    echo json_encode([
        'success' => true,
        'data'    => $result['events'],
        'meta'    => [
            'total'    => $result['total'],
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => ceil($result['total'] / $perPage),
        ]
    ]);

} catch (Exception $e) {
    error_log('[EventHub] api/events.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}


/**
 * Recherche des événements avec filtres dynamiques combinables (Partie 1.3)
 *
 * STRATÉGIE CHOISIE : tableau $conditions[] + tableau $bindings[]
 * Justification : Cette approche est la plus lisible et maintenable pour PDO.
 * Chaque filtre actif ajoute une entrée dans $conditions (clause SQL) et une
 * ou plusieurs entrées dans $bindings (valeurs liées). On assemble ensuite
 * avec implode(' AND ', $conditions). Aucune concaténation de valeur utilisateur
 * n'apparaît dans le SQL → zéro risque d'injection.
 *
 * Alternative valide : WHERE 1=1 puis concaténer " AND col = :val"
 * (même sécurité, légèrement moins lisible).
 */
function searchEvents(
    PDO    $pdo,
    string $keyword   = '',
    string $category  = '',
    string $dateFrom  = '',
    string $dateTo    = '',
    bool   $hasPlaces = false,
    int    $page      = 1,
    int    $perPage   = 6
): array {

    $baseSelect = "SELECT e.id,
                          e.title,
                          e.description,
                          e.event_date,
                          e.location,
                          e.capacity,
                          e.category,
                          e.organizer_email,
                          COUNT(r.id)                             AS registered_count,
                          (e.capacity - COUNT(r.id))              AS available_places,
                          ROUND(COUNT(r.id) / e.capacity * 100)   AS fill_percentage
                   FROM   events e
                   LEFT JOIN registrations r ON r.event_id = e.id";

    $conditions = [];
    $bindings   = [];

    // Filtre mot-clé : recherche dans titre ET description
    if ($keyword !== '') {
        $conditions[]       = '(e.title LIKE :keyword OR e.description LIKE :keyword)';
        $bindings[':keyword'] = '%' . $keyword . '%';
    }

    // Filtre catégorie : correspondance exacte
    if ($category !== '') {
        $conditions[]        = 'e.category = :category';
        $bindings[':category'] = $category;
    }

    // Filtre date de début
    if ($dateFrom !== '') {
        $conditions[]         = 'e.event_date >= :date_from';
        $bindings[':date_from'] = $dateFrom . ' 00:00:00';
    }

    // Filtre date de fin
    if ($dateTo !== '') {
        $conditions[]       = 'e.event_date <= :date_to';
        $bindings[':date_to'] = $dateTo . ' 23:59:59';
    }

    // Assemblage de la requête principale
    $sql = $baseSelect;
    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' GROUP BY e.id';

    // Filtre places disponibles : HAVING après GROUP BY (car COUNT calculé dans GROUP)
    if ($hasPlaces) {
        $sql .= ' HAVING available_places > 0';
    }

    $sql .= ' ORDER BY e.event_date ASC';

    // Requête COUNT pour pagination (sans LIMIT/OFFSET)
    $countSql = "SELECT COUNT(*) FROM ($sql) AS sub";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($bindings);
    $total = (int)$countStmt->fetchColumn();

    // Pagination : LIMIT et OFFSET via des entiers (pas de bind nécessaire)
    $offset = ($page - 1) * $perPage;
    $sql   .= " LIMIT $perPage OFFSET $offset";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($bindings);
    $events = $stmt->fetchAll();

    return ['events' => $events, 'total' => $total];
}
