<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/SimplePdf.php';

if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', getenv('EVENTHUB_BASE_URL') ?: 'http://localhost/eventhub_mvp');
}

function generateTicketPDF(PDO $pdo, int $registrationId, string $token, string $output = 'D', string $filePath = '')
{
    $stmt = $pdo->prepare(
        'SELECT r.id, r.event_id, r.name, r.email, r.registered_at, r.token,
                e.title, e.event_date, e.location, e.category
         FROM registrations r
         JOIN events e ON e.id = r.event_id
         WHERE r.id = :id AND r.token = :token'
    );
    $stmt->execute([':id' => $registrationId, ':token' => $token]);
    $row = $stmt->fetch();

    if (!$row) {
        http_response_code(404);
        die('Inscription introuvable ou token invalide.');
    }

    // Choix: TCPDF est privilegie quand il est installe car il gere nativement le dessin et les QR codes.
    // Fallback: SimplePdf produit un PDF valide sans dependance externe pour garder le MVP testable.
    $tcpdfPath = __DIR__ . '/../lib/tcpdf/tcpdf.php';
    if (is_file($tcpdfPath)) {
        require_once $tcpdfPath;
    }

    if (class_exists('TCPDF')) {
        $tcpdfClass = 'TCPDF';
        $pdf = new $tcpdfClass('L', 'mm', 'A5', true, 'UTF-8');
        $pdf->SetCreator('EventHub Pro');
        $pdf->SetTitle('Ticket - ' . $row['title']);
        $pdf->SetMargins(10, 10, 10);
        $pdf->AddPage();
        $pdf->SetFillColor(37, 99, 235);
        $pdf->Rect(0, 0, 210, 12, 'F');
        $pdf->SetFont('helvetica', 'B', 20);
        $pdf->SetTextColor(15, 31, 61);
        $pdf->Cell(0, 14, 'EventHub Pro - Ticket #' . $row['id'], 0, 1);
        $pdf->SetFont('helvetica', '', 12);
        $pdf->Cell(0, 8, 'Evenement: ' . $row['title'], 0, 1);
        $pdf->Cell(0, 8, 'Date: ' . date('d/m/Y H:i', strtotime($row['event_date'])), 0, 1);
        $pdf->Cell(0, 8, 'Lieu: ' . $row['location'], 0, 1);
        $pdf->Ln(5);
        $pdf->Cell(0, 8, 'Participant: ' . $row['name'], 0, 1);
        $pdf->Cell(0, 8, 'Email: ' . $row['email'], 0, 1);
        $pdf->write2DBarcode($row['event_id'] . '|' . $row['id'] . '|' . $row['token'], 'QRCODE,M', 158, 42, 34, 34);
        $pdf->SetY(118);
        $pdf->SetFont('helvetica', 'I', 9);
        $pdf->Cell(0, 6, 'QR: eventId|registrationId|token - Couleur dynamique categorie ' . $row['category'], 0, 1, 'C');
        return $pdf->Output($filePath ?: 'ticket_' . $registrationId . '.pdf', $output);
    }

    $pdf = new SimplePdf();
    $pdf->addPage([
        'EventHub Pro - TICKET #' . $row['id'],
        'Categorie: ' . $row['category'],
        'Evenement: ' . $row['title'],
        'Date: ' . date('d/m/Y H:i', strtotime($row['event_date'])),
        'Lieu: ' . $row['location'],
        'Participant: ' . $row['name'],
        'Email: ' . $row['email'],
        'Inscrit le: ' . date('d/m/Y H:i', strtotime($row['registered_at'])),
        'QR data: ' . $row['event_id'] . '|' . $row['id'] . '|' . $row['token'],
        'Desinscription: ' . APP_BASE_URL . '/events/unsubscribe.php?token=' . $row['token'],
    ]);
    return $pdf->output($output, 'ticket_' . $registrationId . '.pdf', $filePath);
}

if (php_sapi_name() !== 'cli' && isset($_GET['registration_id'], $_GET['token'])) {
    generateTicketPDF(getDB(), (int)$_GET['registration_id'], (string)$_GET['token'], 'D');
}
