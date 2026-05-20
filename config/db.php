<?php

define('DB_HOST', '127.0.0.1;port=3307');
define('DB_NAME', 'eventhub_db');   
define('DB_USER', 'root');          
define('DB_PASS', '');             
define('DB_CHARSET', 'utf8mb4');
define('port', 3307);              

/**

 * @return PDO
 * @throws PDOException si la connexion échoue
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            port,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // En production : logger l'erreur, ne jamais l'afficher
            error_log('[EventHub] DB Connection failed: ' . $e->getMessage());
            http_response_code(500);
            die(json_encode([
                'success' => false,
                'error'   => 'Erreur de connexion à la base de données.'
            ]));
        }
    }

    return $pdo;
}
