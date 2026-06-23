<?php
/**
 * Contact form backend — Hostinger / MySQL
 * Upload this file to the same directory as index.html (public_html/)
 *
 * SETUP:
 *  1. In Hostinger hPanel → Databases → Create MySQL database
 *  2. Fill the constants below with your credentials
 *  3. Visit https://yourdomain.com/submit.php?setup=1  (once, then remove ?setup=1)
 */

// ─── CONFIG ───────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_database_name');   // ← change me
define('DB_USER', 'your_db_username');      // ← change me
define('DB_PASS', 'your_db_password');      // ← change me
define('ALLOWED_ORIGIN', '*');             // or 'https://yourdomain.com'
// ──────────────────────────────────────────────────────────────

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }

// ─── ONE-TIME SETUP ───────────────────────────────────────────
if (isset($_GET['setup']) && $_GET['setup'] === '1') {
    try {
        $pdo = new PDO("mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                       DB_USER, DB_PASS,
                       [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS contact_messages (
                id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name         VARCHAR(160)  NOT NULL,
                email        VARCHAR(255)  NOT NULL,
                project_type VARCHAR(200)  DEFAULT '',
                message      TEXT          NOT NULL,
                ip           VARCHAR(45)   DEFAULT '',
                created_at   DATETIME      DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
        echo json_encode(['success' => true, 'message' => 'Table created. Remove ?setup=1 from URL now.']);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

// ─── HANDLE POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Sanitise
function clean(string $s, int $max = 500): string {
    return mb_substr(trim(strip_tags($s)), 0, $max);
}

$name         = clean($_POST['name']         ?? '', 160);
$email        = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
$project_type = clean($_POST['project_type'] ?? '', 200);
$message      = clean($_POST['message']      ?? '', 3000);
$ip           = $_SERVER['REMOTE_ADDR'] ?? '';

// Validate
$errors = [];
if (mb_strlen($name) < 2)                     $errors[] = 'Name too short.';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email.';
if (mb_strlen($message) < 10)                  $errors[] = 'Message too short.';

if ($errors) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
    exit;
}

// Save to DB
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_EMULATE_PREPARES => false]
    );

    $stmt = $pdo->prepare("
        INSERT INTO contact_messages (name, email, project_type, message, ip)
        VALUES (:name, :email, :project_type, :message, :ip)
    ");
    $stmt->execute([
        ':name'         => $name,
        ':email'        => $email,
        ':project_type' => $project_type,
        ':message'      => $message,
        ':ip'           => $ip,
    ]);

    // Optional: send email notification (uncomment + configure)
    /*
    $to      = 'atulsinghvfx@gmail.com';
    $subject = "New enquiry from $name";
    $body    = "Name: $name\nEmail: $email\nProject: $project_type\n\nMessage:\n$message";
    $headers = "From: noreply@yourdomain.com\r\nReply-To: $email";
    mail($to, $subject, $body, $headers);
    */

    echo json_encode(['success' => true, 'message' => 'Message saved successfully.']);

} catch (PDOException $e) {
    http_response_code(500);
    // Don't expose raw DB errors in production
    error_log('submit.php DB error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error. Please try again later.']);
}
