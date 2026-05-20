<?php
/**
 * EventHub Pro — mail/SendConfirmation.php
 * Email de confirmation d'inscription (Partie 2.1)
 */

require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../config/db.php';

class SendConfirmation
{
    /**
     * Envoie l'email de confirmation d'inscription.
     *
     * @param  PDO    $pdo
     * @param  array  $event          Données de l'événement
     * @param  string $name           Nom du participant
     * @param  string $email          Email du participant
     * @param  string $token          Token unique de désinscription
     * @param  int    $registrationId ID de l'inscription (pour le ticket PDF)
     * @return bool
     */
    public static function send(
        PDO    $pdo,
        array  $event,
        string $name,
        string $email,
        string $token,
        int    $registrationId = 0
    ): bool {
        // Charger le template HTML
        $templatePath = __DIR__ . '/templates/confirmation.html';
        if (!file_exists($templatePath)) {
            error_log('[EventHub] Template confirmation.html introuvable.');
            return false;
        }
        $html = file_get_contents($templatePath);

        // Construire l'URL de base
        $baseUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http')
                 . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');

        // Lien de désinscription unique basé sur le token
        $unsubLink = $baseUrl . '/events/unregister.php?token=' . urlencode($token);

        // Lien de téléchargement du ticket PDF
        $ticketLink = $baseUrl . '/pdf/ticket.php?registration_id='
                    . $registrationId . '&token=' . urlencode($token);

        // Remplacer les placeholders (méthode str_replace : simple et sans dépendance)
        $replacements = [
            '{{PARTICIPANT_NAME}}' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            '{{EVENT_TITLE}}'     => htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'),
            '{{EVENT_DATE}}'      => self::formatDateFr($event['event_date']),
            '{{EVENT_LOCATION}}'  => htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8'),
            '{{UNSUBSCRIBE_LINK}}' => $unsubLink,
            '{{TICKET_LINK}}'     => $ticketLink,
            '{{YEAR}}'            => date('Y'),
        ];

        $html = str_replace(
            array_keys($replacements),
            array_values($replacements),
            $html
        );

        try {
            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->Subject = '✅ Votre inscription — ' . $event['title'];
            $mail->Body    = $html;
            $mail->AltBody = "Bonjour $name,\n\n"
                           . "Votre inscription à « {$event['title']} » est confirmée.\n"
                           . "Date : " . self::formatDateFr($event['event_date']) . "\n"
                           . "Lieu : {$event['location']}\n\n"
                           . "Désinscription : $unsubLink";

            // Attacher le ticket PDF si disponible
            if ($registrationId > 0) {
                $tempPdf = sys_get_temp_dir() . "/ticket_{$registrationId}.pdf";
                if (file_exists($tempPdf)) {
                    $mail->addAttachment($tempPdf, "ticket_evenement.pdf");
                }
            }

            $mail->send();

            // Enregistrer l'envoi réussi en base (optionnel)
            try {
                $stmt = $pdo->prepare(
                    "INSERT INTO mail_logs (type, recipient, event_id, created_at)
                     VALUES ('confirmation', :email, :eid, NOW())"
                );
                $stmt->execute([':email' => $email, ':eid' => $event['id']]);
            } catch (PDOException $e) {
                error_log('[EventHub] mail_logs insert failed: ' . $e->getMessage());
            }

            return true;

        } catch (\PHPMailer\PHPMailer\Exception $e) {
            // Logger l'erreur PHPMailer en base de données
            logMailError($pdo, 'confirmation', $email, $e->getMessage());
            return false;
        }
    }

    /** Formate une date MySQL en français lisible */
    private static function formatDateFr(string $dateStr): string
    {
        $ts = strtotime($dateStr);
        if (!$ts) return $dateStr;
        $jours = ['dimanche','lundi','mardi','mercredi','jeudi','vendredi','samedi'];
        $mois  = ['','janvier','février','mars','avril','mai','juin',
                  'juillet','août','septembre','octobre','novembre','décembre'];
        return $jours[date('w', $ts)] . ' '
             . date('j', $ts) . ' '
             . $mois[(int)date('n', $ts)] . ' '
             . date('Y', $ts) . ' à '
             . date('H\hi', $ts);
    }
}
