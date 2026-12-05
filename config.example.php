<?php
$dsn = getenv('MYSCENT_DB_DSN');
$user = getenv('MYSCENT_DB_USER');
$password = getenv('MYSCENT_DB_PASSWORD');
if ($dsn===false || $user===false || $password===false) {
    throw new RuntimeException('Настройте подключение к MySQL.');
}
return [$dsn,$user,$password,[PDO::ATTR_EMULATE_PREPARES=>false]];
