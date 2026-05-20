<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../mail/SendConfirmation.php';
require_once __DIR__ . '/../mail/AlertMailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Methode non autorisee.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true) ?? [];
$eventId = (int)($data['event_id'] ?? $data['eventId'] ?? 0);
$name = trim((string)($data['name'] ?? ''));
$email = trim((string)($data['email'] ?? ''));

if ($eventId <= 0 || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Donnees manquantes ou invalides.']);
    exit;
}

try {
    $pdo = getDB();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT e.*, COUNT(r.id) AS registered_count
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         WHERE e.id = :id
         GROUP BY e.id
         FOR UPDATE'
    );
    $stmt->execute([':id' => $eventId]);
    $event = $stmt->fetch();

    if (!$event) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Evenement introuvable.']);
        exit;
    }

    if ((int)$event['registered_count'] >= (int)$event['capacity']) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'Evenement complet.', 'full' => true]);
        exit;
    }

    $stmt = $pdo->prepare('SELECT id FROM registrations WHERE event_id = :event_id AND email = :email');
    $stmt->execute([':event_id' => $eventId, ':email' => $email]);
    if ($stmt->fetch()) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'error' => 'Vous etes deja inscrit(e) a cet evenement.']);
        exit;
    }

    $token = bin2hex(random_bytes(32));
    $stmt = $pdo->prepare(
        'INSERT INTO registrations (event_id, name, email, token, registered_at)
         VALUES (:event_id, :name, :email, :token, NOW())'
    );
    $stmt->execute([
        ':event_id' => $eventId,
        ':name' => $name,
        ':email' => $email,
        ':token' => $token,
    ]);
    $registrationId = (int)$pdo->lastInsertId();

    $newCount = (int)$event['registered_count'] + 1;
    $pct = (int)round(($newCount / (int)$event['capacity']) * 100);
    $isFull = $newCount >= (int)$event['capacity'];
    $event['registered_count'] = $newCount;

    $pdo->commit();

    $confirmationSent = SendConfirmation::send($pdo, $event, $name, $email, $token, $registrationId);
    $alertSent = false;
    if ($pct >= 80) {
        $alertSent = AlertMailer::sendCapacityAlert($pdo, $event);
    }

    echo json_encode([
        'success' => true,
        'registration_id' => $registrationId,
        'token' => $token,
        'registered_count' => $newCount,
        'capacity' => (int)$event['capacity'],
        'capacity_pct' => $pct,
        'available_places' => max(0, (int)$event['capacity'] - $newCount),
        'is_full' => $isFull,
        'alert_sent' => $alertSent,
        'confirmation_sent' => $confirmationSent,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[EventHub] register.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}
