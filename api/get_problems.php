<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

// Функция для поиска файла базы данных
function findDatabaseFile() {
    $paths = [
        __DIR__ . '/../includes/db.sqlite3',
        __DIR__ . '/../db.sqlite3',
        __DIR__ . '/db.sqlite3',
        $_SERVER['DOCUMENT_ROOT'] . '/includes/db.sqlite3',
        $_SERVER['DOCUMENT_ROOT'] . '/db.sqlite3',
    ];
    
    foreach ($paths as $path) {
        if (file_exists($path)) {
            return $path;
        }
    }
    return null;
}

$dbPath = findDatabaseFile();

if (!$dbPath) {
    echo json_encode([
        'success' => false,
        'error' => 'База данных не найдена'
    ]);
    exit;
}

try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Проверяем существование таблицы
    $tableCheck = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='LIFTEH_problem'");
    if (!$tableCheck->fetch()) {
        echo json_encode([
            'success' => true,
            'data' => [],
            'message' => 'Таблица LIFTEH_problem не найдена'
        ]);
        exit;
    }
    
    // Получаем все проблемы (исключая удаленные, is_completed = 2)
    $query = "SELECT id, name, created_date, is_completed, user_id, priority 
              FROM LIFTEH_problem 
              WHERE is_completed != 2 
              ORDER BY is_completed, priority ASC";
    $stmt = $db->query($query);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'data' => $results,
        'count' => count($results)
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>