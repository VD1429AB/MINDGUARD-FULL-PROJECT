<?php

require_once __DIR__ . '/../utils/Env.php';

class Database {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        Env::load();
        
        // Try Railway environment variables first, then fallback to .env
        $host = $_ENV['MYSQLHOST'] ?? Env::get('DB_HOST', 'localhost');
        $port = $_ENV['MYSQLPORT'] ?? Env::get('DB_PORT', '3306');
        $dbname = $_ENV['MYSQLDATABASE'] ?? Env::get('DB_NAME', 'mindguard_db');
        $username = $_ENV['MYSQLUSER'] ?? Env::get('DB_USER', 'root');
        $password = $_ENV['MYSQLPASSWORD'] ?? Env::get('DB_PASS', '');
        
        try {
            // First try to connect to the specific database
            $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4";
            $this->connection = new PDO($dsn, $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]);
        } catch (PDOException $e) {
            // If database doesn't exist, connect without database and create it
            if (strpos($e->getMessage(), 'Unknown database') !== false) {
                try {
                    $dsn = "mysql:host=$host;port=$port;charset=utf8mb4";
                    $this->connection = new PDO($dsn, $username, $password, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ]);
                    
                    // Create the database
                    $this->connection->exec("CREATE DATABASE IF NOT EXISTS `$dbname` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $this->connection->exec("USE `$dbname`");
                    
                } catch (PDOException $e2) {
                    throw new Exception("Database connection failed: " . $e2->getMessage());
                }
            } else {
                throw new Exception("Database connection failed: " . $e->getMessage());
            }
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
    
    public function query($sql, $params = []) {
        $stmt = $this->connection->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }
    
    public function fetch($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->fetch();
    }
    
    public function fetchAll($sql, $params = []) {
        $stmt = $this->query($sql, $params);
        return $stmt->fetchAll();
    }
    
    public function lastInsertId() {
        return $this->connection->lastInsertId();
    }
}
?>