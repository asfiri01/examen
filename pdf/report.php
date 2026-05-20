<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/SimplePdf.php';

function generateReportPDF(PDO $pdo, int $eventId, string $output = 'D', string $filePath = '')
{
    $stmt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered_count,
                (e.capacity - COUNT(r.id)) AS available_places,
                ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();
    if (!$event) {
        http_response_code(404);
        die('Evenement introuvable.');
    }

    $stmt = $pdo->prepare('SELECT id, name, email, registered_at FROM registrations WHERE event_id = :id ORDER BY name ASC');
    $stmt->execute([':id' => $eventId]);
    $registrations = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        'SELECT DATE(registered_at) AS day, COUNT(*) AS count
         FROM registrations
         WHERE event_id = :id AND registered_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
         GROUP BY DATE(registered_at)
         ORDER BY day ASC'
    );
    $stmt->execute([':id' => $eventId]);
    $stats = $stmt->fetchAll();

    $tcpdfPath = __DIR__ . '/../lib/tcpdf/tcpdf.php';
    if (is_file($tcpdfPath)) {
        require_once $tcpdfPath;
    }

    if (class_exists('TCPDF')) {
        $tcpdfClass = 'TCPDF';
        $pdf = new $tcpdfClass('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->SetCreator('EventHub Pro');
        $pdf->SetTitle('Rapport - ' . $event['title']);
        $pdf->SetMargins(15, 18, 15);

        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 20);
        $pdf->Cell(0, 12, 'Rapport organisateur', 0, 1);
        $pdf->SetFont('helvetica', '', 12);
        foreach ([
            'Evenement: ' . $event['title'],
            'Date: ' . date('d/m/Y H:i', strtotime($event['event_date'])),
            'Lieu: ' . $event['location'],
            'Inscrits: ' . $event['registered_count'] . '/' . $event['capacity'],
            'Places disponibles: ' . $event['available_places'],
            'Taux de remplissage: ' . $event['fill_pct'] . '%',
            'Genere le: ' . date('d/m/Y H:i'),
        ] as $line) {
            $pdf->Cell(0, 8, $line, 0, 1);
        }

        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Liste des inscrits', 0, 1);
        $pdf->SetFont('helvetica', '', 10);
        foreach ($registrations as $r) {
            $pdf->Cell(12, 7, $r['id'], 1);
            $pdf->Cell(55, 7, $r['name'], 1);
            $pdf->Cell(78, 7, $r['email'], 1);
            $pdf->Cell(35, 7, date('d/m/Y', strtotime($r['registered_at'])), 1, 1);
        }

        $pdf->AddPage();
        $pdf->SetFont('helvetica', 'B', 16);
        $pdf->Cell(0, 10, 'Inscriptions par jour', 0, 1);
        $originX = 25; $originY = 180; $chartH = 90; $barW = 18;
        $max = max(1, ...array_map(fn($r) => (int)$r['count'], $stats ?: [['count' => 0]]));
        $pdf->Line($originX, $originY, 190, $originY);
        $pdf->Line($originX, $originY, $originX, $originY - $chartH);
        foreach ($stats as $i => $row) {
            $barH = ((int)$row['count'] / $max) * $chartH;
            $x = $originX + 8 + $i * ($barW + 5);
            $y = $originY - $barH;
            $pdf->SetFillColor(37, 99, 235);
            $pdf->Rect($x, $y, $barW, $barH, 'F');
            $pdf->SetXY($x, $y - 6);
            $pdf->Cell($barW, 5, (string)$row['count'], 0, 0, 'C');
            $pdf->SetXY($x, $originY + 2);
            $pdf->Cell($barW, 5, date('d/m', strtotime($row['day'])), 0, 0, 'C');
        }
        return $pdf->Output($filePath ?: 'rapport_' . $eventId . '.pdf', $output);
    }

    $pdf = new SimplePdf();
    $pdf->addPage([
        'Rapport organisateur - EventHub Pro',
        'Evenement: ' . $event['title'],
        'Date: ' . date('d/m/Y H:i', strtotime($event['event_date'])),
        'Lieu: ' . $event['location'],
        'Inscrits: ' . $event['registered_count'] . '/' . $event['capacity'],
        'Places disponibles: ' . $event['available_places'],
        'Taux de remplissage: ' . $event['fill_pct'] . '%',
        'Genere le: ' . date('d/m/Y H:i'),
    ]);
    $lines = ['Liste des inscrits'];
    foreach ($registrations as $r) {
        $lines[] = '#' . $r['id'] . ' - ' . $r['name'] . ' - ' . $r['email'] . ' - ' . date('d/m/Y H:i', strtotime($r['registered_at']));
    }
    $pdf->addPage($lines);
    $chart = ['Graphique inscriptions par jour (barres textuelles)'];
    foreach ($stats as $row) {
        $chart[] = date('d/m', strtotime($row['day'])) . ' | ' . str_repeat('#', (int)$row['count']) . ' (' . $row['count'] . ')';
    }
    $pdf->addPage($chart);
    return $pdf->output($output, 'rapport_' . $eventId . '.pdf', $filePath);
}

if (php_sapi_name() !== 'cli' && isset($_GET['event_id'])) {
    generateReportPDF(getDB(), (int)$_GET['event_id'], 'D');
}
