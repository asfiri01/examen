<?php
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../pdf/report.php';

class AlertMailer
{
    public static function sendCapacityAlert(PDO $pdo, array $event): bool
    {
        $eventId = (int)$event['id'];

        // Anti-doublon: on reserve l'alerte par UPDATE atomique.
        // Si deux inscriptions arrivent en meme temps, une seule requete modifie alert_sent de 0 a 1.
        $lock = $pdo->prepare('UPDATE events SET alert_sent = 1 WHERE id = :id AND alert_sent = 0');
        $lock->execute([':id' => $eventId]);
        if ($lock->rowCount() === 0) {
            return false;
        }

        $registered = (int)($event['registered_count'] ?? 0);
        $capacity = max(1, (int)$event['capacity']);
        $fillPct = (int)round(($registered / $capacity) * 100);
        $available = max(0, $capacity - $registered);
        $reportPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'eventhub_report_' . $eventId . '.pdf';

        try {
            generateReportPDF($pdo, $eventId, 'F', $reportPath);
            $template = file_get_contents(__DIR__ . '/templates/alert.html');
            $html = strtr($template, [
                '{{ORGANIZER_NAME}}' => 'Organisateur',
                '{{EVENT_TITLE}}' => htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'),
                '{{FILL_PCT}}' => (string)$fillPct,
                '{{REGISTERED}}' => (string)$registered,
                '{{CAPACITY}}' => (string)$capacity,
                '{{AVAILABLE}}' => (string)$available,
                '{{DASHBOARD_LINK}}' => APP_BASE_URL . '/#dashboard',
                '{{YEAR}}' => date('Y'),
            ]);

            $mail = createMailer();
            $mail->addAddress($event['organizer_email']);
            $mail->Subject = 'Alerte capacite - ' . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);
            if (is_file($reportPath)) {
                $mail->addAttachment($reportPath, 'rapport_event_' . $eventId . '.pdf');
            }
            $mail->send();
            return true;
        } catch (Throwable $e) {
            // On conserve alert_sent=1: cela evite le spam en environnement mal configure; l'erreur reste auditable.
            logMailError($pdo, 'capacity_alert', $event['organizer_email'], $e->getMessage(), $eventId);
            return false;
        } finally {
            if (is_file($reportPath)) {
                @unlink($reportPath);
            }
        }
    }
}
