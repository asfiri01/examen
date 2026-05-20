<?php
require_once __DIR__ . '/../config/db.php';

$token = trim((string)($_GET['token'] ?? ''));
if ($token === '') {
    http_response_code(400);
    echo 'Token manquant.';
    exit;
}

try {
    $pdo = getDB();
    $stmt = $pdo->prepare('SELECT event_id FROM registrations WHERE token = :token');
    $stmt->execute([':token' => $token]);
    $registration = $stmt->fetch();
    if (!$registration) {
        http_response_code(404);
        echo 'Inscription introuvable.';
        exit;
    }

    $delete = $pdo->prepare('DELETE FROM registrations WHERE token = :token');
    $delete->execute([':token' => $token]);

    // Une place se libere; l'organisateur pourra recevoir une nouvelle alerte si le seuil est atteint a nouveau plus tard.
    $reset = $pdo->prepare('UPDATE events SET alert_sent = 0 WHERE id = :event_id');
    $reset->execute([':event_id' => $registration['event_id']]);

    echo 'Desinscription confirmee. Une place est maintenant disponible.';
} catch (Throwable $e) {
    error_log('[EventHub] unsubscribe.php: ' . $e->getMessage());
    http_response_code(500);
    echo 'Erreur serveur.';
}
