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
    
    // Текущий месяц
    $currentMonth = (int)date('n');
    $monthColumn = 'M' . $currentMonth;

    // 1. Общее количество объектов в текущем месяце
    $sqlTotal = "SELECT COUNT(*) as total 
                FROM LIFTEH_object o
                WHERE o.$monthColumn IS NOT NULL 
                    AND o.$monthColumn != '' 
                    AND CAST(o.$monthColumn AS TEXT) != '0'";
    
    $stmtTotal = $db->query($sqlTotal);
    $totalResult = $stmtTotal->fetch(PDO::FETCH_ASSOC);
    $totalObjects = (int)$totalResult['total'];

    // 2. Количество объектов с выполненным ТО в текущем месяце
    $sqlCompleted = "SELECT COUNT(DISTINCT s.object_id) as completed 
        FROM LIFTEH_service s
        INNER JOIN LIFTEH_object o ON s.object_id = o.id
        WHERE o.$monthColumn IS NOT NULL 
            AND o.$monthColumn != '' 
            AND CAST(o.$monthColumn AS TEXT) != '0'
            AND strftime('%Y-%m', s.service_date) = strftime('%Y-%m', 'now')";

    $stmtCompleted = $db->query($sqlCompleted);
    $completedResult = $stmtCompleted->fetch(PDO::FETCH_ASSOC);
    $completedObjects = (int)$completedResult['completed'];

    // 3. Статистика по результатам ТО за текущий месяц
    $sqlStats = "SELECT s.result,
                    COUNT(DISTINCT s.object_id) as count
                FROM LIFTEH_service s
                INNER JOIN (SELECT 
                        object_id,
                        MAX(service_date) as max_date
                    FROM LIFTEH_service
                    GROUP BY object_id
                ) last_service ON s.object_id = last_service.object_id 
                    AND s.service_date = last_service.max_date
                INNER JOIN LIFTEH_object o ON s.object_id = o.id
                WHERE o.$monthColumn IS NOT NULL 
                    AND o.$monthColumn != '' 
                    AND CAST(o.$monthColumn AS TEXT) != '0'
                    AND strftime('%Y-%m', s.service_date) = strftime('%Y-%m', 'now')
                GROUP BY s.result";

    $stmtStats = $db->query($sqlStats);
    $statsResult = $stmtStats->fetchAll(PDO::FETCH_ASSOC);

    $statusCounts = ['0' => 0, '1' => 0, '2' => 0];
    foreach ($statsResult as $row) {
        $statusCounts[$row['result']] = $row['count'];
    }

    $workingCount = $statusCounts['0'];
    $remarksCount = $statusCounts['1'];
    $notWorkingCount = $statusCounts['2'];

    // 4. Объекты для отображения на карте
    $sql = "SELECT o.* 
            FROM LIFTEH_object o
            LEFT JOIN LIFTEH_service s ON o.id = s.object_id 
                AND strftime('%Y-%m', s.service_date) = strftime('%Y-%m', 'now')
            WHERE o.$monthColumn IS NOT NULL 
                AND o.$monthColumn != '' 
                AND CAST(o.$monthColumn AS TEXT) != '0'
                AND s.id IS NULL";

    $stmt = $db->query($sql);
    $objects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Подготовка данных для карты
    $mapData = [];
    foreach ($objects as $obj) {
        $lat = $obj['latitude'] ?? null;
        $lng = $obj['longitude'] ?? null;

        if (!empty($lat) && !empty($lng) && trim($lat) !== '' && trim($lng) !== '') {
            $lat = str_replace(',', '.', trim($lat));
            $lng = str_replace(',', '.', trim($lng));

            if (is_numeric($lat) && is_numeric($lng)) {
                $mapData[] = [
                    'id' => (int)$obj['id'],
                    'customer' => $obj['customer'] ?? '',
                    'address' => $obj['address'] ?? '',
                    'model' => $obj['model'] ?? '',
                    'phone' => $obj['phone'] ?? '',
                    'name' => $obj['name'] ?? '',
                    'lat' => (float)$lat,
                    'lng' => (float)$lng,
                    'status' => 0, // По умолчанию "Работает"
                ];
            }
        }
    }

    echo json_encode([
        'success' => true,
        'objects' => $mapData,
        'stats' => [
            'total' => $totalObjects,
            'completed' => $completedObjects,
            'working' => $workingCount,
            'remarks' => $remarksCount,
            'notWorking' => $notWorkingCount,
            'remaining' => $totalObjects - $completedObjects,
        ]
    ]);

} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>