<?php
require_once __DIR__ . '/SimplePdf.php';

$dir = __DIR__ . '/samples';
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

$ticket = new SimplePdf();
$ticket->addPage([
    'EventHub Pro - Ticket exemple',
    'Participant: Exemple',
    'Evenement: DevFest Marrakech 2026',
    'QR data: 1|1|sample-token',
]);
$ticket->output('F', 'ticket_example.pdf', $dir . '/ticket_example.pdf');

$report = new SimplePdf();
$report->addPage(['Rapport exemple - Page 1', 'Resume executif']);
$report->addPage(['Page 2', 'Liste des inscrits']);
$report->addPage(['Page 3', 'Graphique: ###']);
$report->output('F', 'report_example.pdf', $dir . '/report_example.pdf');

echo "Samples generated\n";
