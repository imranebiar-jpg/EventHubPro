<?php
/**
 * EventHub Pro — api/stats.php
 * Endpoint statistiques temps réel (Partie 4.2)
 */

header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

session_start();

// Vérification organisateur (commenté pour les tests, décommenter en production)
// if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'organizer') {
//     http_response_code(403);
//     echo json_encode(['success' => false, 'error' => 'Accès réservé aux organisateurs.']);
//     exit;
// }

try {
    $pdo = getDB();

    // ── 1. Résumé global (une seule requête optimisée) ────────────────
    $summaryStmt = $pdo->query(
        "SELECT
            COUNT(DISTINCT e.id)                                       AS total_events,
            COUNT(r.id)                                                AS total_registered,
            SUM(CASE WHEN r.registered_at >= NOW() - INTERVAL 24 HOUR
                     THEN 1 ELSE 0 END)                                AS new_last_24h,
            ROUND(AVG(ROUND(sub.cnt / e.capacity * 100)))              AS avg_fill_pct,
            SUM(CASE WHEN ROUND(sub.cnt / e.capacity * 100) >= 80
                     THEN 1 ELSE 0 END)                                AS alert_count
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         LEFT JOIN (
             SELECT event_id, COUNT(*) AS cnt
             FROM registrations
             GROUP BY event_id
         ) sub ON sub.event_id = e.id"
    );
    $summary = $summaryStmt->fetch();

    // ── 2. Top 3 des événements les plus remplis ──────────────────────
    $top3Stmt = $pdo->query(
        "SELECT e.id,
                e.title,
                e.capacity,
                COUNT(r.id)                              AS registered,
                ROUND(COUNT(r.id) / e.capacity * 100)    AS fill_pct
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         GROUP BY e.id
         ORDER BY fill_pct DESC
         LIMIT 3"
    );
    $top3 = $top3Stmt->fetchAll();

    // ── 3. Statistiques par événement ─────────────────────────────────
    $perEventStmt = $pdo->query(
        "SELECT e.id,
                e.title,
                e.capacity,
                e.event_date,
                COUNT(r.id)                              AS registered,
                ROUND(COUNT(r.id) / e.capacity * 100)    AS fill_pct,
                (COUNT(r.id) >= e.capacity)              AS is_full
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         GROUP BY e.id
         ORDER BY e.event_date ASC"
    );
    $perEvent = $perEventStmt->fetchAll();

    // ── 4. Inscriptions par jour — 7 derniers jours ──────────────────
    $byDayStmt = $pdo->query(
        "SELECT DATE(registered_at) AS day,
                COUNT(*)             AS count
         FROM registrations
         WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP BY DATE(registered_at)
         ORDER BY day ASC"
    );
    $byDay = $byDayStmt->fetchAll();

    echo json_encode([
        'success'              => true,
        'generated_at'         => date('Y-m-d H:i:s'),
        'summary'              => $summary,
        'top3'                 => $top3,
        'per_event'            => $perEvent,
        'registrations_by_day' => $byDay,
    ]);

} catch (Exception $e) {
    error_log('[EventHub] api/stats.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}
