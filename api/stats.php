<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

try {
    $pdo = getDB();

    $perEventSql = 'SELECT e.id, e.title, e.capacity, e.alert_sent,
                           COUNT(r.id) AS registered,
                           ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct,
                           CASE WHEN COUNT(r.id) >= e.capacity THEN 1 ELSE 0 END AS is_full
                    FROM events e
                    LEFT JOIN registrations r ON r.event_id = e.id
                    GROUP BY e.id, e.title, e.capacity, e.alert_sent
                    ORDER BY e.event_date ASC';
    $perEvent = $pdo->query($perEventSql)->fetchAll();

    $summaryStmt = $pdo->query(
        'SELECT
            (SELECT COUNT(*) FROM events) AS total_events,
            (SELECT COUNT(*) FROM registrations) AS total_registered,
            (SELECT COUNT(*) FROM registrations WHERE registered_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS new_last_24h,
            COALESCE(ROUND(AVG(fill_pct)), 0) AS avg_fill_pct,
            SUM(CASE WHEN fill_pct >= 80 THEN 1 ELSE 0 END) AS alert_count
         FROM (
            SELECT ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct
            FROM events e
            LEFT JOIN registrations r ON r.event_id = e.id
            GROUP BY e.id, e.capacity
         ) x'
    );
    $summary = $summaryStmt->fetch();

    $top3 = $pdo->query(
        'SELECT e.id, e.title, COUNT(r.id) AS reg,
                ROUND(COUNT(r.id) / e.capacity * 100) AS fill_pct
         FROM events e
         LEFT JOIN registrations r ON r.event_id = e.id
         GROUP BY e.id, e.title, e.capacity
         ORDER BY fill_pct DESC, reg DESC
         LIMIT 3'
    )->fetchAll();

    $days = $pdo->query(
        'SELECT DATE(registered_at) AS day, COUNT(*) AS count
         FROM registrations
         WHERE registered_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
         GROUP BY DATE(registered_at)
         ORDER BY day ASC'
    )->fetchAll();

    echo json_encode([
        'success' => true,
        'generated_at' => date('Y-m-d H:i:s'),
        'summary' => [
            'total_events' => (int)$summary['total_events'],
            'total_registered' => (int)$summary['total_registered'],
            'new_last_24h' => (int)$summary['new_last_24h'],
            'avg_fill_pct' => (int)$summary['avg_fill_pct'],
            'alert_count' => (int)$summary['alert_count'],
        ],
        'top3' => array_map(fn($r) => [
            'id' => (int)$r['id'],
            'title' => $r['title'],
            'fill_pct' => (int)$r['fill_pct'],
            'reg' => (int)$r['reg'],
        ], $top3),
        'per_event' => array_map(fn($r) => [
            'id' => (int)$r['id'],
            'title' => $r['title'],
            'capacity' => (int)$r['capacity'],
            'registered' => (int)$r['registered'],
            'fill_pct' => (int)$r['fill_pct'],
            'is_full' => (bool)$r['is_full'],
            'alert_sent' => (bool)$r['alert_sent'],
        ], $perEvent),
        'registrations_by_day' => array_map(fn($r) => [
            'day' => $r['day'],
            'count' => (int)$r['count'],
        ], $days),
    ]);
} catch (Throwable $e) {
    error_log('[EventHub] api/stats.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}
