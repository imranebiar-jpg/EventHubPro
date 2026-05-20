<?php
/**
 * EventHub Pro — pdf/ticket.php
 * Génération du ticket PDF (Partie 3.1)
 *
 * CHOIX : TCPDF
 * Justification : TCPDF offre un contrôle pixel-perfect sur la mise en page
 * via ses primitives de dessin (Rect, Line, SetFillColor, Image) sans dépendre
 * d'un moteur de rendu HTML. Pour un ticket avec QR code, bandes colorées et
 * mise en page structurée, les primitives TCPDF sont plus fiables que le HTML/CSS
 * de Dompdf (notamment pour les float, les images inline et les polices).
 */

require_once __DIR__ . '/../config/db.php';

// TCPDF — adapter le chemin à votre installation
if (file_exists(__DIR__ . '/../lib/tcpdf/tcpdf.php')) {
    require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';
} elseif (file_exists(__DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php')) {
    require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php';
}

// phpqrcode — lib QR Code
if (file_exists(__DIR__ . '/../lib/phpqrcode/qrlib.php')) {
    require_once __DIR__ . '/../lib/phpqrcode/qrlib.php';
}

/**
 * Génère le ticket PDF pour une inscription.
 *
 * @param  PDO    $pdo
 * @param  int    $registrationId
 * @param  string $token
 * @param  string $output    'D'=download  'F'=fichier  'S'=string
 * @param  string $filePath  Chemin si output='F'
 * @return string|void
 */
function generateTicketPDF(
    PDO    $pdo,
    int    $registrationId,
    string $token,
    string $output   = 'D',
    string $filePath = ''
) {
    // Récupérer les données de l'inscription
    $stmt = $pdo->prepare(
        'SELECT r.id, r.name, r.email, r.registered_at,
                e.id AS event_id, e.title, e.event_date, e.location,
                e.category, e.capacity,
                COUNT(reg2.id) AS registered_count
         FROM   registrations r
         JOIN   events e          ON e.id = r.event_id
         LEFT JOIN registrations reg2 ON reg2.event_id = e.id
         WHERE  r.id = :rid AND r.token = :token
         GROUP  BY r.id'
    );
    $stmt->execute([':rid' => $registrationId, ':token' => $token]);
    $data = $stmt->fetch();

    if (!$data) {
        http_response_code(404);
        die('Inscription introuvable ou token invalide.');
    }

    // Couleurs par catégorie
    $categoryColors = [
        'tech'     => ['r' => 37,  'g' => 99,  'b' => 235,  'lr' => 219, 'lg' => 234, 'lb' => 254],
        'design'   => ['r' => 124, 'g' => 58,  'b' => 237,  'lr' => 237, 'lg' => 233, 'lb' => 254],
        'business' => ['r' => 234, 'g' => 88,  'b' => 12,   'lr' => 254, 'lg' => 243, 'lb' => 199],
        'science'  => ['r' => 22,  'g' => 163, 'b' => 74,   'lr' => 220, 'lg' => 252, 'lb' => 231],
    ];
    $c = $categoryColors[$data['category']] ?? ['r'=>15,'g'=>31,'b'=>61,'lr'=>248,'lg'=>250,'lb'=>252];

    // Générer le QR Code PNG temporaire
    $qrData     = $data['event_id'] . '|' . $registrationId . '|' . $token;
    $qrTempFile = sys_get_temp_dir() . '/qr_' . $registrationId . '.png';
    if (class_exists('QRcode')) {
        \QRcode::png($qrData, $qrTempFile, QR_ECLEVEL_M, 5);
    }

    // ── Création du PDF (A5 paysage) ──────────────────────────────────
    $pdf = new TCPDF('L', 'mm', 'A5', true, 'UTF-8', false);
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('ENSA Marrakech');
    $pdf->SetTitle('Ticket — ' . $data['title']);
    $pdf->SetPrintHeader(false);
    $pdf->SetPrintFooter(false);
    $pdf->SetMargins(0, 0, 0);
    $pdf->SetAutoPageBreak(false);
    $pdf->AddPage();

    $W = 210; // largeur A5 paysage
    $H = 148; // hauteur A5 paysage

    // ── DÉFI CRÉATIF : Bandeau coloré en haut ─────────────────────────
    $pdf->SetFillColor($c['r'], $c['g'], $c['b']);
    $pdf->Rect(0, 0, $W, 12, 'F');

    // Titre dans le bandeau
    $pdf->SetTextColor(255, 255, 255);
    $pdf->SetFont('helvetica', 'B', 11);
    $pdf->SetXY(10, 2);
    $pdf->Cell($W - 20, 8, strtoupper($data['category']) . ' · EventHub Pro', 0, 0, 'L');

    // Numéro de ticket
    $pdf->SetXY(10, 2);
    $pdf->Cell($W - 20, 8, 'TICKET N° ' . str_pad($registrationId, 5, '0', STR_PAD_LEFT), 0, 0, 'R');

    // ── Zone fond clair ───────────────────────────────────────────────
    $pdf->SetFillColor($c['lr'], $c['lg'], $c['lb']);
    $pdf->Rect(0, 12, $W, $H - 12, 'F');

    // ── Logo (si disponible) ──────────────────────────────────────────
    $logoPath = __DIR__ . '/../assets/img/logo.png';
    if (file_exists($logoPath)) {
        $pdf->Image($logoPath, 10, 16, 35, 0, 'PNG');
    } else {
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor($c['r'], $c['g'], $c['b']);
        $pdf->SetXY(10, 16);
        $pdf->Cell(50, 10, 'EventHub Pro', 0, 0, 'L');
    }

    // ── Titre de l'événement ──────────────────────────────────────────
    $pdf->SetTextColor(15, 31, 61);
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetXY(10, 32);
    $pdf->MultiCell(130, 8, $data['title'], 0, 'L');

    // ── Date et lieu ──────────────────────────────────────────────────
    $pdf->SetFont('helvetica', '', 10);
    $pdf->SetTextColor(71, 85, 105);
    $pdf->SetXY(10, 52);
    $pdf->Cell(130, 6, '📅  ' . date('d/m/Y à H\hi', strtotime($data['event_date'])), 0, 2, 'L');
    $pdf->SetXY(10, 58);
    $pdf->Cell(130, 6, '📍  ' . $data['location'], 0, 0, 'L');

    // ── Séparateur ────────────────────────────────────────────────────
    $pdf->SetDrawColor($c['r'], $c['g'], $c['b']);
    $pdf->SetLineWidth(0.5);
    $pdf->Line(10, 68, 150, 68);

    // ── Informations participant ──────────────────────────────────────
    $pdf->SetTextColor(15, 31, 61);
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetXY(10, 72);
    $pdf->Cell(35, 6, 'Participant :', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(80, 6, $data['name'], 0, 2, 'L');

    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetXY(10, 79);
    $pdf->Cell(35, 6, 'Email :', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(80, 6, $data['email'], 0, 2, 'L');

    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetXY(10, 86);
    $pdf->Cell(35, 6, 'Inscrit le :', 0, 0, 'L');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(80, 6, date('d/m/Y à H:i', strtotime($data['registered_at'])), 0, 0, 'L');

    // ── Lien désinscription ───────────────────────────────────────────
    $pdf->SetFont('helvetica', 'I', 7);
    $pdf->SetTextColor(148, 163, 184);
    $pdf->SetXY(10, $H - 16);
    $baseUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $pdf->Cell($W - 20, 5, 'Désinscription : ' . $baseUrl . '/events/unregister.php?token=' . $token, 0, 0, 'L');

    // ── QR CODE ───────────────────────────────────────────────────────
    if (file_exists($qrTempFile)) {
        $pdf->Image($qrTempFile, $W - 52, 18, 42, 42, 'PNG');
        @unlink($qrTempFile);
    } else {
        // Fallback : texte du QR data
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(100, 100, 100);
        $pdf->SetXY($W - 55, 18);
        $pdf->MultiCell(45, 5, 'QR: ' . $qrData, 0, 'C');
    }

    // ── Barre de progression capacité (DÉFI CRÉATIF) ─────────────────
    $fillPct = round($data['registered_count'] / $data['capacity'] * 100);
    $barX = 10; $barY = $H - 22; $barW = 130; $barH = 4;
    $pdf->SetFillColor(226, 232, 240); // fond gris clair
    $pdf->Rect($barX, $barY, $barW, $barH, 'F');
    $pdf->SetFillColor($c['r'], $c['g'], $c['b']);
    $pdf->Rect($barX, $barY, $barW * ($fillPct / 100), $barH, 'F');
    $pdf->SetFont('helvetica', '', 7);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->SetXY($barX, $barY - 5);
    $pdf->Cell($barW, 4, "Taux de remplissage : {$fillPct}% ({$data['registered_count']}/{$data['capacity']})", 0, 0, 'L');

    // ── Filigrane catégorie (DÉFI CRÉATIF) ───────────────────────────
    $pdf->SetFont('helvetica', 'B', 60);
    $pdf->SetTextColor($c['lr'], $c['lg'], $c['lb']);
    $pdf->StartTransform();
    $pdf->Rotate(30, $W / 2, $H / 2);
    $pdf->SetXY(30, 50);
    $pdf->Cell($W - 60, 30, strtoupper($data['category']), 0, 0, 'C');
    $pdf->StopTransform();

    // Sortie
    if ($output === 'F') {
        $pdf->Output($filePath, 'F');
        return $filePath;
    } elseif ($output === 'S') {
        return $pdf->Output('', 'S');
    } else {
        $pdf->Output('ticket_' . $registrationId . '.pdf', 'D');
    }
}

// Point d'entrée GET
if (php_sapi_name() !== 'cli' && isset($_GET['registration_id'], $_GET['token'])) {
    $pdo = getDB();
    generateTicketPDF(
        $pdo,
        (int)$_GET['registration_id'],
        htmlspecialchars($_GET['token']),
        'D'
    );
}
