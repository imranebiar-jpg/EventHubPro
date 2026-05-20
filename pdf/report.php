<?php
/**
 * EventHub Pro — pdf/report.php
 * Rapport de gestion multi-pages (Partie 3.2)
 *
 * CHOIX : TCPDF (même bibliothèque que ticket.php pour la cohérence)
 * Le graphique en barres est généré avec les primitives TCPDF :
 * Rect(), Line(), Cell(), SetFillColor() — sans JavaScript ni image externe.
 */

require_once __DIR__ . '/../config/db.php';

if (file_exists(__DIR__ . '/../lib/tcpdf/tcpdf.php')) {
    require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
} elseif (file_exists(__DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php')) {
    require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php';
}

/**
 * Génère le rapport PDF complet pour un événement.
 */
function generateReportPDF(PDO $pdo, int $eventId, string $output = 'D', string $filePath = '')
{
    // Données événement
    $stmt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered_count,
                (e.capacity - COUNT(r.id)) AS available_places,
                ROUND(COUNT(r.id)/e.capacity * 100) AS fill_pct
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id GROUP BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();
    if (!$event) die('Événement introuvable.');

    // Liste des inscrits (triée par nom)
    $stmt = $pdo->prepare(
        'SELECT id, name, email, registered_at FROM registrations
         WHERE event_id = :id ORDER BY name ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $registrations = $stmt->fetchAll();

    // Stats par jour — 7 derniers jours
    $stmt = $pdo->prepare(
        'SELECT DATE(registered_at) AS day, COUNT(*) AS count
         FROM registrations
         WHERE event_id = :id AND registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP BY DATE(registered_at) ORDER BY day ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $statsByDay = $stmt->fetchAll();

    // ── Création PDF A4 portrait ──────────────────────────────────────
    $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Rapport — ' . $event['title']);
    $pdf->SetMargins(20, 30, 20);
    $pdf->SetAutoPageBreak(true, 25);

    // En-tête répété sur chaque page
    $pdf->setHeaderCallback(function($pdf) use ($event) {
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->SetTextColor(37, 99, 235);
        $pdf->SetXY(20, 10);
        $pdf->Cell(0, 8, 'EventHub Pro · ' . $event['title'], 0, 0, 'L');
        $pdf->SetDrawColor(37, 99, 235);
        $pdf->Line(20, 20, 190, 20);
    });

    // Pied de page sur chaque page
    $pdf->setFooterCallback(function($pdf) {
        $pdf->SetY(-18);
        $pdf->SetFont('helvetica', 'I', 8);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 5,
            'Généré le ' . date('d/m/Y à H:i') . '  ·  Page ' . $pdf->getAliasNumPage() . ' / ' . $pdf->getAliasNbPages(),
            0, 0, 'C'
        );
    });

    // ════════════════════════════════════════════════════════════════
    // PAGE 1 : Résumé exécutif
    // ════════════════════════════════════════════════════════════════
    $pdf->AddPage();

    $pdf->SetFont('helvetica', 'B', 18);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Ln(5);
    $pdf->MultiCell(0, 10, $event['title'], 0, 'C');
    $pdf->Ln(2);

    $pdf->SetFont('helvetica', '', 11);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->Cell(0, 7, 'RAPPORT DE GESTION — RÉSUMÉ EXÉCUTIF', 0, 1, 'C');
    $pdf->Ln(5);

    // Tableau de résumé
    $pdf->SetFillColor(219, 234, 254);
    $pdf->SetTextColor(15, 31, 61);
    $rowData = [
        ['Date de l\'événement',  date('d/m/Y à H\hi', strtotime($event['event_date']))],
        ['Lieu',                  $event['location']],
        ['Organisateur',          $event['organizer_email']],
        ['Catégorie',             strtoupper($event['category'])],
        ['Capacité totale',       $event['capacity'] . ' places'],
        ['Inscrits',              $event['registered_count'] . ' participants'],
        ['Places disponibles',    $event['available_places'] . ' restantes'],
        ['Taux de remplissage',   $event['fill_pct'] . '%'],
        ['Date du rapport',       date('d/m/Y à H:i')],
    ];

    foreach ($rowData as $i => [$label, $value]) {
        $fill = ($i % 2 === 0);
        if ($fill) $pdf->SetFillColor(241, 245, 249);
        else       $pdf->SetFillColor(255, 255, 255);

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(70, 9, $label, 'B', 0, 'L', true);
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(100, 9, $value, 'B', 1, 'L', true);
    }

    // Barre de progression visuelle
    $pdf->Ln(8);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->Cell(0, 7, 'Taux de remplissage : ' . $event['fill_pct'] . '%', 0, 1, 'L');
    $barW = 170; $barH = 8; $barX = 20; $barY = $pdf->GetY();
    $pdf->SetFillColor(226, 232, 240);
    $pdf->Rect($barX, $barY, $barW, $barH, 'F');
    $fillPct = min(100, (int)$event['fill_pct']);
    $pdf->SetFillColor(37, 99, 235);
    if ($fillPct >= 80) $pdf->SetFillColor(234, 88, 12);
    if ($fillPct >= 100) $pdf->SetFillColor(220, 38, 38);
    $pdf->Rect($barX, $barY, $barW * ($fillPct / 100), $barH, 'F');

    // ════════════════════════════════════════════════════════════════
    // PAGE 2 : Liste des inscrits (tableau paginé)
    // ════════════════════════════════════════════════════════════════
    $pdf->AddPage();
    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 9, 'Liste des participants inscrits', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, count($registrations) . ' participant(s) · Trié par nom alphabétique', 0, 1, 'L');
    $pdf->Ln(3);

    // En-tête du tableau
    $pdf->SetFillColor(37, 99, 235);
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->Cell(12, 8, 'N°',      1, 0, 'C', true);
    $pdf->Cell(60, 8, 'Nom',     1, 0, 'C', true);
    $pdf->Cell(72, 8, 'Email',   1, 0, 'C', true);
    $pdf->Cell(26, 8, 'Date',    1, 1, 'C', true);

    // Lignes du tableau (pagination automatique via SetAutoPageBreak)
    $pdf->SetTextColor(15, 31, 61);
    $pdf->SetFont('helvetica', '', 8);
    foreach ($registrations as $i => $reg) {
        $fill = ($i % 2 === 0);
        $pdf->SetFillColor($fill ? 248 : 255, $fill ? 250 : 255, $fill ? 252 : 255);
        $pdf->Cell(12, 7, $i + 1,                                       1, 0, 'C', true);
        $pdf->Cell(60, 7, $reg['name'],                                  1, 0, 'L', true);
        $pdf->Cell(72, 7, $reg['email'],                                 1, 0, 'L', true);
        $pdf->Cell(26, 7, date('d/m/Y', strtotime($reg['registered_at'])),1, 1, 'C', true);
    }

    if (empty($registrations)) {
        $pdf->SetFont('helvetica', 'I', 10);
        $pdf->Cell(0, 10, 'Aucun inscrit pour le moment.', 1, 1, 'C');
    }

    // ════════════════════════════════════════════════════════════════
    // PAGE 3 : Graphique en barres — DÉFI TECHNIQUE (PHP pur TCPDF)
    // ════════════════════════════════════════════════════════════════
    $pdf->AddPage();
    $pdf->Ln(5);
    $pdf->SetFont('helvetica', 'B', 14);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 9, 'Statistiques — Inscriptions des 7 derniers jours', 0, 1, 'L');
    $pdf->Ln(5);

    if (empty($statsByDay)) {
        $pdf->SetFont('helvetica', 'I', 11);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 10, 'Aucune inscription dans les 7 derniers jours.', 0, 1, 'C');
    } else {
        // Paramètres du graphique
        $maxCount = max(array_column($statsByDay, 'count'));
        $barWidth = 20;   // largeur d'une barre en mm
        $barGap   = 8;    // espace entre barres
        $chartH   = 80;   // hauteur max du graphique en mm
        $originX  = 35;   // marge gauche pour l'axe Y
        $originY  = $pdf->GetY() + $chartH + 10; // base du graphique

        // ── Axe Y : lignes horizontales de référence ─────────────────
        $pdf->SetDrawColor(226, 232, 240);
        $pdf->SetLineWidth(0.2);
        $gridLines = 4;
        for ($g = 0; $g <= $gridLines; $g++) {
            $yPos = $originY - ($chartH * $g / $gridLines);
            $pdf->Line($originX, $yPos, $originX + count($statsByDay) * ($barWidth + $barGap) + 10, $yPos);
            // Label valeur sur axe Y
            $labelVal = round($maxCount * $g / $gridLines);
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetTextColor(100, 116, 139);
            $pdf->SetXY($originX - 12, $yPos - 2.5);
            $pdf->Cell(10, 5, $labelVal, 0, 0, 'R');
        }

        // ── Axe X et axe Y (bordures) ────────────────────────────────
        $pdf->SetDrawColor(37, 99, 235);
        $pdf->SetLineWidth(0.5);
        $pdf->Line($originX, $originY - $chartH - 5, $originX, $originY); // axe Y
        $pdf->Line($originX, $originY, $originX + count($statsByDay) * ($barWidth + $barGap) + 5, $originY); // axe X

        // ── Barres ────────────────────────────────────────────────────
        foreach ($statsByDay as $i => $row) {
            $barH   = ($maxCount > 0) ? ($row['count'] / $maxCount) * $chartH : 0;
            $barX   = $originX + $i * ($barWidth + $barGap) + 5;
            $barTop = $originY - $barH;

            // Couleur dégradée selon remplissage
            $blueIntensity = (int)(37 + (87 - 37) * ($i / max(1, count($statsByDay) - 1)));
            $pdf->SetFillColor(37, $blueIntensity, 235);
            $pdf->Rect($barX, $barTop, $barWidth, $barH, 'F');

            // Valeur au-dessus de la barre
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetTextColor(37, 99, 235);
            $pdf->SetXY($barX, $barTop - 6);
            $pdf->Cell($barWidth, 5, $row['count'], 0, 0, 'C');

            // Label date en dessous de l'axe X
            $pdf->SetFont('helvetica', '', 7);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->SetXY($barX, $originY + 2);
            $pdf->Cell($barWidth, 5, date('d/m', strtotime($row['day'])), 0, 0, 'C');
        }

        // ── Légende ───────────────────────────────────────────────────
        $pdf->SetXY($originX, $originY + 12);
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->SetTextColor(100, 116, 139);
        $pdf->Cell(0, 5, 'Nombre d\'inscriptions par jour (7 derniers jours)', 0, 1, 'C');
    }

    // Sortie
    if ($output === 'F') {
        $pdf->Output($filePath, 'F');
        return $filePath;
    } elseif ($output === 'S') {
        return $pdf->Output('', 'S');
    } else {
        $pdf->Output('rapport_evenement_' . $eventId . '.pdf', 'D');
    }
}

// Point d'entrée GET
if (php_sapi_name() !== 'cli' && isset($_GET['event_id'])) {
    session_start();
    // Vérifier organisateur en production :
    // if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'organizer') { die('Accès refusé.'); }
    $pdo = getDB();
    generateReportPDF($pdo, (int)$_GET['event_id'], 'D');
}
