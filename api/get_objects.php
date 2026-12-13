<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

// Функция для поиска файла базы данных
function findDatabaseFile() {
    // Возможные пути
    $paths = [
        __DIR__ . '/../includes/db.sqlite3',
        __DIR__ . '/../db.sqlite3',
        __DIR__ . '/db.sqlite3',
        $_SERVER['DOCUMENT_ROOT'] . '/includes/db.sqlite3',
        $_SERVER['DOCUMENT_ROOT'] . '/db.sqlite3',
        __DIR__ . '/../../includes/db.sqlite3',
    ];
    
    foreach ($paths as $path) {
        if (file_exists($path)) {
            return $path;
        }
    }
    return null;
}

// Найти базу данных
$dbPath = findDatabaseFile();

if (!$dbPath) {
    echo json_encode([
        'success' => false,
        'error' => 'Файл базы данных не найден. Проверьте путь: ' . __DIR__,
        'searched_paths' => [
            __DIR__ . '/../includes/db.sqlite3',
            __DIR__ . '/../db.sqlite3',
            $_SERVER['DOCUMENT_ROOT'] . '/includes/db.sqlite3'
        ]
    ]);
    exit;
}

try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Проверяем существование таблицы
    $tableCheck = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='LIFTEH_object'");
    if (!$tableCheck->fetch()) {
        echo json_encode([
            'success' => false,
            'error' => 'Таблица LIFTEH_object не найдена в базе данных'
        ]);
        exit;
    }
    
    // Запрос к таблице
    $query = "SELECT customer, address, model FROM LIFTEH_object";
    $stmt = $db->query($query);
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode([
        'success' => true,
        'data' => $results,
        'count' => count($results),
        'db_path' => $dbPath
    ]);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'db_path' => $dbPath
    ]);
}
?>