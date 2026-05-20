<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Methode non autorisee.']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Donnees JSON invalides.']);
    exit;
}

try {
    $clean = validateEventPayload($data);
    $eventId = createEvent(getDB(), $clean);

    echo json_encode([
        'success' => true,
        'event_id' => $eventId,
        'message' => 'Evenement cree avec succes.'
    ]);
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[EventHub] create.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}

function validateEventPayload(array $data): array
{
    $required = ['title', 'description', 'date', 'location', 'capacity', 'category', 'organizer_email'];
    foreach ($required as $field) {
        if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
            throw new InvalidArgumentException("Champ obligatoire manquant: {$field}.");
        }
    }

    $capacity = filter_var($data['capacity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($capacity === false) {
        throw new InvalidArgumentException('La capacite doit etre un entier positif.');
    }

    $email = filter_var(trim((string)$data['organizer_email']), FILTER_VALIDATE_EMAIL);
    if (!$email) {
        throw new InvalidArgumentException('Email organisateur invalide.');
    }

    $date = date_create((string)$data['date']);
    if (!$date) {
        throw new InvalidArgumentException('Date invalide.');
    }

    return [
        'title' => trim((string)$data['title']),
        'description' => trim((string)$data['description']),
        'date' => $date->format('Y-m-d H:i:s'),
        'location' => trim((string)$data['location']),
        'capacity' => $capacity,
        'category' => trim((string)$data['category']),
        'organizer_email' => $email,
        'organizer_id' => isset($data['organizer_id']) && $data['organizer_id'] !== '' ? (int)$data['organizer_id'] : null,
    ];
}

function createEvent(PDO $pdo, array $data): int
{
    $sql = 'INSERT INTO events
            (title, description, event_date, location, capacity, category, organizer_email, organizer_id, created_at)
            VALUES
            (:title, :description, :event_date, :location, :capacity, :category, :organizer_email, :organizer_id, NOW())';

    // Requete preparee: les valeurs ne sont jamais concatenees au SQL, donc pas d'injection.
    $stmt = $pdo->prepare($sql);

    // execute() renvoie le vrai statut d'insertion; en cas d'erreur PDO leve une exception grace a ERRMODE_EXCEPTION.
    $stmt->execute([
        ':title' => $data['title'],
        ':description' => $data['description'],
        ':event_date' => $data['date'],
        ':location' => $data['location'],
        ':capacity' => $data['capacity'],
        ':category' => $data['category'],
        ':organizer_email' => $data['organizer_email'],
        ':organizer_id' => $data['organizer_id'],
    ]);

    // lastInsertId donne une preuve exploitable de l'insertion au lieu d'un true systematique.
    return (int)$pdo->lastInsertId();
}
