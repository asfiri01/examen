<?php

if (!defined('APP_BASE_URL')) {
    define('APP_BASE_URL', getenv('EVENTHUB_BASE_URL') ?: 'http://localhost/eventhub_mvp');
}
define('SMTP_HOST',          'smtp.gmail.com');
define('SMTP_PORT',          587);
define('SMTP_USER',          'm.asfiri0150@uca.ac.ma');
define('SMTP_PASS',          'yydd fmre jmgf ucwt');
define('SMTP_FROM_NAME',     'EventHub Pro — ENSA Marrakech');
define('SMTP_ENCRYPTION',    'tls');
define('SMTP_TEST_RECEIVER', 'walid.bouarifi@gmail.com');

$autoload = __DIR__ . '/../vendor/autoload.php';
if (is_file($autoload)) {
    require_once $autoload;
}

$phpMailerBase = __DIR__ . '/../lib/PHPMailer/src';
if (is_file($phpMailerBase . '/PHPMailer.php')) {
    require_once $phpMailerBase . '/PHPMailer.php';
    require_once $phpMailerBase . '/SMTP.php';
    require_once $phpMailerBase . '/Exception.php';
}

function createMailer()
{
    if (!class_exists('\\PHPMailer\\PHPMailer\\PHPMailer')) {
        throw new RuntimeException('PHPMailer introuvable. Ajoutez vendor/autoload.php ou lib/PHPMailer.');
    }
    if (SMTP_HOST === '' || SMTP_USER === '') {
        throw new RuntimeException('Configuration SMTP incomplete.');
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = SMTP_HOST;
    $mail->SMTPAuth = true;
    $mail->Username = SMTP_USER;
    $mail->Password = SMTP_PASS;
    $mail->SMTPSecure = SMTP_ENCRYPTION;
    $mail->Port = SMTP_PORT;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
    if (defined('SMTP_TEST_RECEIVER') && SMTP_TEST_RECEIVER !== '') {
        $mail->addBCC(SMTP_TEST_RECEIVER);
    }
    $mail->isHTML(true);
    return $mail;
}

function logMailError(PDO $pdo, string $type, string $to, string $error, ?int $eventId = null): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO mail_logs (type, recipient, event_id, error_message, created_at)
             VALUES (:type, :recipient, :event_id, :error, NOW())'
        );
        $stmt->execute([
            ':type' => $type,
            ':recipient' => $to,
            ':event_id' => $eventId,
            ':error' => $error,
        ]);
    } catch (Throwable $e) {
        error_log('[EventHub] logMailError failed: ' . $e->getMessage());
    }
}
