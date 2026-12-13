<?php
// modules/map/map.php
require_once __DIR__ . '/../../modules/auth/auth.php';
checkAuth();

$currentUser = getCurrentUser();

// Очистить буфер и отправить заголовки
if (ob_get_length()) ob_end_clean();
header('Content-Type: text/html; charset=utf-8');

// ===== ВЫБОР МЕСЯЦА =====
$months = [
    1 => 'январь', 2 => 'февраль', 3 => 'март',
    4 => 'апрель', 5 => 'май', 6 => 'июнь',
    7 => 'июль', 8 => 'август', 9 => 'сентябрь',
    10 => 'октябрь', 11 => 'ноябрь', 12 => 'декабрь'
];

$selectedMonth = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');
$selectedMonth = max(1, min(12, $selectedMonth));

$currentMonth = (int)date('n');
$monthColumn = 'M' . $selectedMonth;              // колонка выбранного месяца
$currentMonthColumn = 'M' . $currentMonth;        // колонка текущего месяца

$selectedMonthName = $months[$selectedMonth] ?? '';
$isCurrentMonth = ($selectedMonth === $currentMonth);

try {
    $pdo = new PDO("sqlite:" . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $activeDogovorFilter = "NOT EXISTS (
        SELECT 1
        FROM LIFTEH_dogovor inactive_dogovor
        WHERE inactive_dogovor.id = o.dogovor_id
          AND inactive_dogovor.is_active = 0
    )";

    // ===== 1. Всего объектов, активных в выбранном месяце =====
    $sqlTotal = "SELECT COUNT(*) as total 
                FROM LIFTEH_object o
                WHERE $activeDogovorFilter
                    AND o.$monthColumn IS NOT NULL
                    AND o.$monthColumn != '' 
                    AND CAST(o.$monthColumn AS TEXT) != '0' ";
    $totalObjects = (int)$pdo->query($sqlTotal)->fetchColumn();

    // ===== 2. Выполнено ТО в выбранном месяце =====
    $sqlCompleted = "SELECT COUNT(DISTINCT s.object_id) as completed 
        FROM LIFTEH_service s
        INNER JOIN LIFTEH_object o ON s.object_id = o.id
        WHERE $activeDogovorFilter
            AND o.$monthColumn IS NOT NULL
            AND o.$monthColumn != '' 
            AND CAST(o.$monthColumn AS TEXT) != '0'
            AND strftime('%Y-%m', s.service_date) = strftime('%Y-%m', :targetDate)";
    $stmt = $pdo->prepare($sqlCompleted);
    $stmt->execute([':targetDate' => sprintf('%04d-%02d-01', date('Y'), $selectedMonth)]);
    $completedObjects = (int)$stmt->fetchColumn();

    // ===== 3. Статистика результатов ТО за выбранный месяц =====
    $sqlStats = "SELECT s.result,
                    COUNT(DISTINCT s.object_id) as count
                FROM LIFTEH_service s
                INNER JOIN (SELECT 
                        object_id,
                        MAX(service_date) as max_date
                    FROM LIFTEH_service
                    WHERE service_date <= :targetDate
                    GROUP BY object_id
                ) last_service ON s.object_id = last_service.object_id 
                    AND s.service_date = last_service.max_date
                INNER JOIN LIFTEH_object o ON s.object_id = o.id
                WHERE $activeDogovorFilter
                    AND o.$monthColumn IS NOT NULL
                    AND o.$monthColumn != '' 
                    AND CAST(o.$monthColumn AS TEXT) != '0'
                    AND strftime('%Y-%m', s.service_date) = strftime('%Y-%m', :targetDate)
                GROUP BY s.result";
    $stmt = $pdo->prepare($sqlStats);
    $stmt->execute([':targetDate' => sprintf('%04d-%02d-01', date('Y'), $selectedMonth)]);
    $statsResult = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $statusCounts = ['0' => 0, '1' => 0, '2' => 0];
    foreach ($statsResult as $row) {
        $statusCounts[$row['result']] = $row['count'];
    }
    $workingCount    = $statusCounts['0'];
    $remarksCount    = $statusCounts['1'];
    $notWorkingCount = $statusCounts['2'];

    // ===== 4. Объекты для карты: активные в выбранном месяце БЕЗ ТО в этом месяце =====
    $sql = "SELECT o.* 
            FROM LIFTEH_object o
            LEFT JOIN LIFTEH_service s ON o.id = s.object_id 
                AND strftime('%Y-%m', s.service_date) = strftime('%Y-%m', :targetDate)
            WHERE $activeDogovorFilter
                AND o.$monthColumn IS NOT NULL
                AND o.$monthColumn != '' 
                AND CAST(o.$monthColumn AS TEXT) != '0'
                AND s.id IS NULL ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':targetDate' => sprintf('%04d-%02d-01', date('Y'), $selectedMonth)]);
    $objects = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die('<div class="error">Ошибка базы данных: ' . $e->getMessage() . '</div>');
}

// Подготовка данных для JavaScript с отладкой
$mapData = [];
$withCoords = 0;
$withoutCoords = 0;
$activeRepairsCount = 0;

foreach ($objects as $obj) {
    // Берем координаты
    $lat = $obj['latitude'] ?? null;
    $lng = $obj['longitude'] ?? null;
    
    // Проверяем, что координаты не пустые
    if (!empty($lat) && !empty($lng) && trim($lat) !== '' && trim($lng) !== '') {
        // Нормализуем координаты (на всякий случай)
        $lat = str_replace(',', '.', trim($lat));
        $lng = str_replace(',', '.', trim($lng));
        
        // Проверяем, что это числа
        if (is_numeric($lat) && is_numeric($lng)) {
            $problemsCount = (int)($obj['active_problems_count'] ?? 0);
            // Если есть активная проблема (ремонт) - увеличиваем счетчик
            if ($problemsCount > 0) {
                $activeRepairsCount++;
            }
            $mapData[] = [
                // 'id' => $obj['id'] ?? null,
                'id' => (int)$obj['id'],
                'customer' => $obj['customer'] ?? '',
                'address' => $obj['address'] ?? '',
                'model' => $obj['model'] ?? '',
                'phone' => $obj['phone'] ?? '',
                'name' => $obj['name'] ?? '',
                'lat' => (float)$lat,
                'lng' => (float)$lng,
                'active_problems_count' => $problemsCount
            ];
            $withCoords++;
        } else {
            $withoutCoords++;
        }
    } else {
        $withoutCoords++;
    }
}

$mapDataJson = json_encode($mapData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
if ($mapDataJson === false) {
    $mapDataJson = '[]';
}
?>



<!DOCTYPE html>
<html lang="ru">
<?php $pageTitle = 'Карта объектов'; include __DIR__ . '/../../includes/header.php'; ?>
<body>

    <?php include __DIR__ . '/../../modules/service/service-modal.php'; ?>
    <?php include __DIR__ . '/../../modules/service/foto-modal.php'; ?>

    <!-- Карта -->
    <div id="map"></div>

    <!-- Панель управления -->
    <div class="map-controls">
        <a href="/index.php" class="control-button back-button">
            <i class="fas fa-table"></i>
        </a>
    </div>

    <!-- СЕЛЕКТОР МЕСЯЦА ВНУТРИ map-controls -->
    <div class="month-selector-map">
        <select id="monthSelectMap" class="month-select">
            <?php foreach ($months as $num => $name): ?>
                <option value="<?php echo $num; ?>" <?php echo $selectedMonth == $num ? 'selected' : ''; ?>>
                    <?php echo $name; ?>
                </option>
            <?php endforeach; ?>
        </select>
        <?php if (!$isCurrentMonth): ?>
            <span class="warning-badge" style="font-weight:bold;color:red;margin-left:8px;">
                <i class="fas fa-info-circle"></i> (не текущий месяц)
            </span>
        <?php endif; ?>
    </div>


    <!-- Прогресс-бар внизу страницы -->
    <div class="progress-container" id="progressContainer">
        <div class="progress-header">
            
            <!-- <div class="progress-title">Прогресс за <?php echo date('F Y'); ?></div> -->
            <div class="progress-title">
                Прогресс за <?php echo $isCurrentMonth ? date('F Y') : ($selectedMonthName . ' ' . date('Y')); ?>
            </div> 

            <div class="progress-percentage" id="progressPercentage">
                <?php 
                if ($totalObjects > 0) {
                    $percentage = round(($completedObjects / $totalObjects) * 100, 1);
                    echo $percentage . '%';
                } else { echo '0%'; }
                ?>
            </div>
        </div>
        <div class="progress-bar">
            <div class="progress-fill" id="progressFill" style="width: 
                <?php 
                if ($totalObjects > 0) {
                    echo round(($completedObjects / $totalObjects) * 100, 1);
                } else { echo 0; }
                ?>%">
                <div class="progress-text" id="progressText">
                    <?php 
                    if ($totalObjects > 0) {
                        echo $completedObjects . ' / ' . $totalObjects;
                    } else { echo '0 / 0'; }
                    ?>
                </div>
            </div>
        </div>
        
        <div class="progress-stats">
            <div class="progress-stat">
                <span class="stat-label">Всего</span>
                <span class="stat-value status-total"><?php echo $totalObjects; ?></span>
            </div>
            <div class="progress-stat">
                <span class="stat-label">Выполнено</span>
                <span class="stat-value status-working"><?php echo $completedObjects; ?></span>
            </div>
            <div class="progress-stat">
            <span class="stat-label">Статусы</span>
                <div class="stat-values">
                    <span class="stat-value status-working" id="statWorking"><?php echo $workingCount; ?></span>
                    <span class="stat-separator">/</span>
                    <span class="stat-value status-remarks" id="statRemarks"><?php echo $remarksCount; ?></span>
                    <span class="stat-separator">/</span>
                    <span class="stat-value status-not-working" id="statNotWorking"><?php echo $notWorkingCount; ?></span>
                </div>
            </div>
            <div class="progress-stat">
                <span class="stat-label">Ремонты</span>
                <span class="stat-value" style="color: #f44336; font-weight: bold;"><?php echo $activeRepairsCount; ?></span>
            </div>
            <div class="progress-stat">
                <span class="stat-label">Осталось</span>
                <span class="stat-value status-remaining"><?php echo $totalObjects - $completedObjects; ?></span>
            </div>
        </div>
    </div>

    <!-- Индикатор загрузки -->
    <div class="loading" id="loading">
        Загрузка карты...
    </div>

<script>
    // Данные объектов из PHP
    const objectsData = <?php echo $mapDataJson; ?>;

    // Переменные для прогресс-бара
    const totalObjects = <?php echo $totalObjects; ?>;
    const completedObjects = <?php echo $completedObjects; ?>;
    const currentPercentage = <?php echo ($totalObjects > 0) ? round(($completedObjects / $totalObjects) * 100, 1) : 0; ?>;

    // Статистика по результатам ТО
    const statusStats = {
        '0': <?php echo $workingCount; ?>,   // Работают
        '1': <?php echo $remarksCount; ?>,   // Замечания
        '2': <?php echo $notWorkingCount; ?> // Не работают
    };
</script>

<!-- Подключаем JavaScript файлы -->
<script src="/assets/js/balloon-template.js"></script>
<script src="/assets/js/service-history-functions.js"></script>
<script src="/assets/js/foto-modal.js"></script>
<script src="/assets/js/map.js"></script>


<script>
document.addEventListener('DOMContentLoaded', function() {
    const monthSelectMap = document.getElementById('monthSelectMap');
    if (monthSelectMap) {
        monthSelectMap.addEventListener('change', function() {
            const url = new URL(window.location.href);
            url.searchParams.set('month', this.value);
            window.location.href = url.toString();
        });
    }
});
</script>


</body>
</html>