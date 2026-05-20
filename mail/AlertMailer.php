<?php
/**
 * EventHub Pro — mail/AlertMailer.php
 * Email d'alerte organisateur seuil 80% (Partie 2.2)
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../pdf/report.php';

class AlertMailer
{
    /**
     * Envoie l'email d'alerte de capacité à l'organisateur.
     *
     * SOLUTION ANTI-DOUBLON CHOISIE : colonne events.alert_sent (Approche 1)
     * Justification : La colonne alert_sent est atomique côté base de données.
     * On utilise UPDATE ... WHERE id = :id AND alert_sent = 0, ce qui garantit
     * qu'un seul processus concurrent réussira à passer le flag à 1 même en cas
     * d'inscriptions simultanées (grâce au verrouillage InnoDB de la ligne).
     * C'est la solution la plus robuste et la plus simple : pas de fichier lock
     * (risque de zombie), pas de requête SELECT supplémentaire sur mail_logs.
     *
     * @param  PDO   $pdo
     * @param  array $event  Données complètes de l'événement (avec registered_count)
     * @return bool
     */
    public static function sendCapacityAlert(PDO $pdo, array $event): bool
    {
        // Vérification anti-doublon : tenter de passer alert_sent de 0 à 1
        // Si alert_sent = 1 déjà, rowCount() = 0 → on n'envoie pas
        $stmt = $pdo->prepare(
            'UPDATE events SET alert_sent = 1
             WHERE id = :id AND alert_sent = 0'
        );
        $stmt->execute([':id' => $event['id']]);

        if ($stmt->rowCount() === 0) {
            // Alerte déjà envoyée pour cet événement → ne rien faire
            return false;
        }

        // Générer le rapport PDF en fichier temporaire
        $tempPdf = sys_get_temp_dir() . '/report_event_' . $event['id'] . '.pdf';
        try {
            generateReportPDF($pdo, (int)$event['id'], 'F', $tempPdf);
        } catch (Exception $e) {
            error_log('[EventHub] generateReportPDF failed: ' . $e->getMessage());
            $tempPdf = null; // continuer sans PDF plutôt que bloquer l'alerte
        }

        // Charger et remplir le template
        $templatePath = __DIR__ . '/templates/alert.html';
        $html = file_exists($templatePath)
            ? file_get_contents($templatePath)
            : self::defaultTemplate();

        $fillPct    = round(($event['registered_count'] / $event['capacity']) * 100);
        $baseUrl    = (isset($_SERVER['HTTPS']) ? 'https' : 'http')
                    . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

        $replacements = [
            '{{ORGANIZER_NAME}}' => htmlspecialchars($event['organizer_email'], ENT_QUOTES, 'UTF-8'),
            '{{EVENT_TITLE}}'    => htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'),
            '{{FILL_PCT}}'       => $fillPct,
            '{{REGISTERED}}'     => $event['registered_count'],
            '{{CAPACITY}}'       => $event['capacity'],
            '{{DASHBOARD_LINK}}' => $baseUrl . '/dashboard.php',
        ];
        $html = str_replace(array_keys($replacements), array_values($replacements), $html);

        try {
            $mail = createMailer();
            $mail->addAddress($event['organizer_email']);
            $mail->Subject = '⚠️ Alerte capacité ' . $fillPct . '% — ' . $event['title'];
            $mail->Body    = $html;
            $mail->AltBody = "Alerte : l'événement \"{$event['title']}\" est rempli à {$fillPct}%.\n"
                           . "Inscrits : {$event['registered_count']} / {$event['capacity']}.";

            // Attacher le rapport PDF si généré
            if ($tempPdf && file_exists($tempPdf)) {
                $mail->addAttachment($tempPdf, 'rapport_' . $event['id'] . '.pdf');
            }

            $mail->send();

            // Logger l'envoi réussi
            $stmt = $pdo->prepare(
                "INSERT INTO mail_logs (type, recipient, event_id, created_at)
                 VALUES ('capacity_alert', :email, :eid, NOW())"
            );
            $stmt->execute([':email' => $event['organizer_email'], ':eid' => $event['id']]);

            // Nettoyer le PDF temporaire
            if ($tempPdf && file_exists($tempPdf)) {
                @unlink($tempPdf);
            }

            return true;

        } catch (\PHPMailer\PHPMailer\Exception $e) {
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage());
            // Rollback du flag alert_sent pour permettre un nouvel essai
            $pdo->prepare('UPDATE events SET alert_sent = 0 WHERE id = :id')
                ->execute([':id' => $event['id']]);
            return false;
        }
    }

    private static function defaultTemplate(): string
    {
        return '<h2>⚠️ Alerte capacité — {{EVENT_TITLE}}</h2>
                <p>L\'événement <strong>{{EVENT_TITLE}}</strong> est rempli à <strong>{{FILL_PCT}}%</strong>.</p>
                <p>Inscrits : {{REGISTERED}} / {{CAPACITY}}</p>
                <p><a href="{{DASHBOARD_LINK}}">Voir le dashboard</a></p>';
    }
}
