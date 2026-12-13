<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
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

// Проверка пароля Django PBKDF2
function verify_django_password($password, $hashed) {
    // Формат: pbkdf2_sha256$iterations$salt$hash
    $parts = explode('$', $hashed);
    if (count($parts) !== 4) {
        return false;
    }
    
    list($algorithm, $iterations, $salt, $hash) = $parts;
    
    if ($algorithm !== 'pbkdf2_sha256') {
        return false;
    }
    
    // Вычисляем хеш
    $computed_hash = hash_pbkdf2('sha256', $password, $salt, (int)$iterations, 32, true);
    $computed_hash = base64_encode($computed_hash);
    
    // Сравниваем
    return hash_equals($hash, $computed_hash);
}

// Получаем данные из запроса
$data = json_decode(file_get_contents('php://input'), true);

if (!$data || !isset($data['username']) || !isset($data['password'])) {
    echo json_encode([
        'success' => false,
        'error' => 'Необходимо указать username и password'
    ]);
    exit;
}

$username = $data['username'];
$password = $data['password'];

// Находим базу данных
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
    $tableCheck = $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='auth_user'");
    if (!$tableCheck->fetch()) {
        echo json_encode([
            'success' => false,
            'error' => 'Таблица auth_user не найдена'
        ]);
        exit;
    }
    
    // Ищем пользователя
    $stmt = $db->prepare("SELECT * FROM auth_user WHERE username = :username");
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        echo json_encode([
            'success' => false,
            'error' => 'Пользователь не найден'
        ]);
        exit;
    }
    
    // Проверяем активен ли пользователь
    if (isset($user['is_active']) && $user['is_active'] != 1) {
        echo json_encode([
            'success' => false,
            'error' => 'Учетная запись отключена'
        ]);
        exit;
    }
    
    // Проверяем пароль
    $passwordValid = verify_django_password($password, $user['password']);
    
    if ($passwordValid) {
        echo json_encode([
            'success' => true,
            'user' => [
                'id' => $user['id'],
                'username' => $user['username'],
                'first_name' => $user['first_name'] ?? '',
                'email' => $user['email'] ?? '',
                'date_joined' => $user['date_joined'] ?? '',
                'is_active' => $user['is_active'] ?? 1,
                'is_staff' => $user['is_staff'] ?? 0,
                'is_superuser' => $user['is_superuser'] ?? 0,
            ]
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'error' => 'Неверный пароль'
        ]);
    }
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Ошибка базы данных: ' . $e->getMessage()
    ]);
}
?>