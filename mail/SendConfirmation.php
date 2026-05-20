<?php
require_once __DIR__ . '/../config/mailer.php';
require_once __DIR__ . '/../pdf/ticket.php';

class SendConfirmation
{
    public static function send(PDO $pdo, array $event, string $name, string $email, string $token, ?int $registrationId = null): bool
    {
        $template = __DIR__ . '/templates/confirmation.html';
        if (!is_file($template)) {
            logMailError($pdo, 'confirmation', $email, 'Template confirmation introuvable.', (int)$event['id']);
            return false;
        }

        $ticketLink = APP_BASE_URL . '/pdf/ticket.php?registration_id=' . (int)$registrationId . '&token=' . urlencode($token);
        $unsubscribeLink = APP_BASE_URL . '/events/unsubscribe.php?token=' . urlencode($token);
        $eventDate = date('d/m/Y H:i', strtotime($event['event_date']));

        $html = strtr(file_get_contents($template), [
            '{{PARTICIPANT_NAME}}' => htmlspecialchars($name, ENT_QUOTES, 'UTF-8'),
            '{{EVENT_TITLE}}' => htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'),
            '{{EVENT_DATE}}' => htmlspecialchars($eventDate, ENT_QUOTES, 'UTF-8'),
            '{{EVENT_LOCATION}}' => htmlspecialchars($event['location'], ENT_QUOTES, 'UTF-8'),
            '{{UNSUBSCRIBE_LINK}}' => htmlspecialchars($unsubscribeLink, ENT_QUOTES, 'UTF-8'),
            '{{TICKET_LINK}}' => htmlspecialchars($ticketLink, ENT_QUOTES, 'UTF-8'),
            '{{YEAR}}' => date('Y'),
        ]);

        try {
            $mail = createMailer();
            $mail->addAddress($email, $name);
            $mail->Subject = 'Votre inscription - ' . $event['title'];
            $mail->Body = $html;
            $mail->AltBody = strip_tags($html);

            if ($registrationId) {
                $ticketPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ticket_' . $registrationId . '.pdf';
                generateTicketPDF($pdo, $registrationId, $token, 'F', $ticketPath);
                if (is_file($ticketPath)) {
                    $mail->addAttachment($ticketPath, 'ticket_eventhub_' . $registrationId . '.pdf');
                }
            }

            $mail->send();
            return true;
        } catch (Throwable $e) {
            logMailError($pdo, 'confirmation', $email, $e->getMessage(), (int)$event['id']);
            return false;
        } finally {
            if (isset($ticketPath) && is_file($ticketPath)) {
                @unlink($ticketPath);
            }
        }
    }
}
