<?php
header('Content-Type: text/plain');
header('Cache-Control: no-store');

try {
  // Use the same database connection method as rentalapp.php.
  $pdo = new PDO(
    'mysql:host=localhost;dbname=barton;charset=utf8mb4',
    'barton',
    'bartonl411',
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]
  );

  $pdo->query('SELECT 1');

  echo 'RENTALAPP-OK';
} catch(Throwable $e) {
  http_response_code(503);
  echo 'RENTALAPP-FAILED';
}