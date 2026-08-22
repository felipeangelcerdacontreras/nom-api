<?php
namespace App;

use PDO;
use PDOException;

class Database {
    // Eliminamos el indicador de tipo "?PDO" para compatibilidad con PHP 7.2
    private static $instance = null;

    public static function getConnection() {
        if (self::$instance === null) {
           $typeService = $_ENV['TYPE_SERVICE'] ?? 0;

            if ($typeService == 1) {
                // 🔴 Conexión Producción
                $host = $_ENV['DB_HOST_PRD'] ?? '127.0.0.1';
                $db   = $_ENV['DB_NAME_PRD'] ?? 'nom';
                $user = $_ENV['DB_USER_PRD'] ?? 'root';
                $pass = $_ENV['DB_PASS_PRD'] ?? '';
                $port = $_ENV['DB_PORT_PRD'] ?? '3306';
            } else {
                // 🔵 Conexión Local
                $host = $_ENV['DB_HOST_LOCAL'] ?? '127.0.0.1';
                $db   = $_ENV['DB_NAME_LOCAL'] ?? 'nom';
                $user = $_ENV['DB_USER_LOCAL'] ?? 'root';
                $pass = $_ENV['DB_PASS_LOCAL'] ?? '';
                $port = $_ENV['DB_PORT_LOCAL'] ?? '3306';
            }

            $dsn = "mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4";

            try {
                self::$instance = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (PDOException $e) {
                die("Error de conexión a BD: " . $e->getMessage());
            }
        }
        return self::$instance;
    }
}