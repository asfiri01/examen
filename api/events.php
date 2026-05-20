<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');

require_once __DIR__ . '/../config/db.php';

$params = $_GET;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $params = json_decode(file_get_contents('php://input'), true) ?? [];
}

$keyword = trim((string)($params['keyword'] ?? ''));
$category = trim((string)($params['category'] ?? ($params['cat'] ?? '')));
$dateFrom = trim((string)($params['date_from'] ?? ''));
$dateTo = trim((string)($params['date_to'] ?? ''));
$tab = trim((string)($params['tab'] ?? 'all'));
$hasPlaces = filter_var($params['has_places'] ?? false, FILTER_VALIDATE_BOOLEAN);
$page = max(1, (int)($params['page'] ?? 1));
$perPage = min(24, max(1, (int)($params['per_page'] ?? 6)));

try {
    $result = searchEvents(getDB(), $keyword, $category, $dateFrom, $dateTo, $hasPlaces, $page, $perPage, $tab);
    echo json_encode([
        'success' => true,
        'data' => $result['events'],
        'meta' => [
            'total' => $result['total'],
            'page' => $page,
            'per_page' => $perPage,
            'pages' => (int)ceil($result['total'] / $perPage),
        ],
    ]);
} catch (Throwable $e) {
    error_log('[EventHub] api/events.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}

function searchEvents(
    PDO $pdo,
    string $keyword = '',
    string $category = '',
    string $dateFrom = '',
    string $dateTo = '',
    bool $hasPlaces = false,
    int $page = 1,
    int $perPage = 6,
    string $tab = 'all'
): array {
    $from = ' FROM events e LEFT JOIN registrations r ON r.event_id = e.id ';
    $conditions = [];
    $having = [];
    $bindings = [];

   
    if ($keyword !== '') {
        $conditions[] = '(e.title LIKE :keyword OR e.description LIKE :keyword OR e.location LIKE :keyword)';
        $bindings[':keyword'] = '%' . $keyword . '%';
    }
    if ($category !== '') {
        $conditions[] = 'e.category = :category';
        $bindings[':category'] = $category;
    }
    if ($dateFrom !== '') {
        $conditions[] = 'e.event_date >= :date_from';
        $bindings[':date_from'] = $dateFrom . (strlen($dateFrom) === 10 ? ' 00:00:00' : '');
    }
    if ($dateTo !== '') {
        $conditions[] = 'e.event_date <= :date_to';
        $bindings[':date_to'] = $dateTo . (strlen($dateTo) === 10 ? ' 23:59:59' : '');
    }
    if ($tab === 'upcoming') {
        $conditions[] = 'e.event_date >= NOW()';
    }
    if ($hasPlaces) {
        $having[] = 'available_places > 0';
    }
    if ($tab === 'full') {
        $having[] = 'available_places <= 0';
    }

    $whereSql = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $havingSql = $having ? ' HAVING ' . implode(' AND ', $having) : '';
    $offset = ($page - 1) * $perPage;

    $select = 'SELECT e.id, e.title, e.description, e.event_date, e.location, e.capacity,
                      e.category, e.organizer_email,
                      COUNT(r.id) AS registered_count,
                      (e.capacity - COUNT(r.id)) AS available_places,
                      ROUND(COUNT(r.id) / e.capacity * 100) AS fill_percentage';

    $sql = $select . $from . $whereSql .
           ' GROUP BY e.id, e.title, e.description, e.event_date, e.location, e.capacity, e.category, e.organizer_email' .
           $havingSql . ' ORDER BY e.event_date ASC LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($bindings as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $events = $stmt->fetchAll();

    $countSql = 'SELECT COUNT(*) FROM (
                    SELECT e.id, (e.capacity - COUNT(r.id)) AS available_places
                    ' . $from . $whereSql .
                 ' GROUP BY e.id, e.capacity ' . $havingSql .
                ') filtered_events';
    $countStmt = $pdo->prepare($countSql);
    foreach ($bindings as $key => $value) {
        $countStmt->bindValue($key, $value);
    }
    $countStmt->execute();

    return ['events' => $events, 'total' => (int)$countStmt->fetchColumn()];
}
