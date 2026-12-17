<?php
// Принудительно включаем UTF-8 для консоли Windows
if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
    system('chcp 65001 > nul');
}

$dbPath = __DIR__ . '/database.db';

try {
    $pdo = new PDO("sqlite:$dbPath", null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage() . "\n");
}

// 1. Получаем список всех мастеров для отображения и валидации
$mastersStmt = $pdo->query("SELECT id, full_name, dismissal_date FROM employees ORDER BY full_name");
$masters = $mastersStmt->fetchAll();

echo "=== СПИСОК МАСТЕРОВ СТО ===\n";
$validMasterIds = [];
foreach ($masters as $master) {
    $status = $master['dismissal_date'] ? " (уволен: {$master['dismissal_date']})" : " (работает)";
    echo "[ID: {$master['id']}] {$master['full_name']}{$status}\n";
    $validMasterIds[] = (string)$master['id'];
}
echo "----------------------------------------\n";

// 2. Ввод и валидация номера мастера с клавиатуры
$selectedMasterId = null;
while (true) {
    echo "Введите ID мастера для фильтрации (или нажмите Enter для вывода всех, q для выхода): ";
    $input = trim(fgets(STDIN));
    $selectedMasterId = null;

    if($input === 'q') {
        break;
    }

    if (in_array($input, $validMasterIds, true)) {
        $selectedMasterId = (int)$input;
    }
    else if($input !== '') {
        echo "Ошибка: мастера с ID '$input' не существует. Пожалуйста, выберите ID из списка выше.\n\n";
        continue;
    }


    // 3. Формирование SQL-запроса с учетом фильтра
    $sql = "
        SELECT 
            e.id AS master_id,
            e.full_name AS master_name,
            a.appointment_datetime,
            s.name AS service_name,
            asv.actual_price
        FROM appointments a
        JOIN employees e ON a.master_id = e.id
        JOIN appointment_services asv ON a.id = asv.appointment_id
        JOIN services s ON asv.service_id = s.id
    ";

    $params = [];
    if ($selectedMasterId !== null) {
        $sql .= " WHERE e.id = ?";
        $params[] = $selectedMasterId;
    }

    $sql .= " ORDER BY e.full_name ASC, a.appointment_datetime ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    if (empty($rows)) {
        echo "\n[Информация] Записей по заданным критериям не найдено.\n";
        exit;
    }

    // 4. Подготовка данных для псевдографической таблицы
    $tableData = [];
    foreach ($rows as $row) {
        $tableData[] = [
            'id'       => (string)$row['master_id'],
            'name'     => (string)$row['master_name'],
            'date'     => (string)$row['appointment_datetime'],
            'service'  => (string)$row['service_name'],
            'price'    => number_format((float)$row['actual_price'], 2, '.', ' ') . ' руб.'
        ];
    }

    $headers = [
        'id'      => 'ID',
        'name'    => 'ФИО мастера',
        'date'    => 'Дата и время работы',
        'service' => 'Услуга',
        'price'   => 'Стоимость'
    ];

    $widths = [];
    foreach ($headers as $key => $title) {
        $widths[$key] = mb_strwidth($title, 'UTF-8');
    }

    foreach ($tableData as $row) {
        foreach ($headers as $key => $title) {
            $len = mb_strwidth($row[$key], 'UTF-8');
            if ($len > $widths[$key]) {
                $widths[$key] = $len;
            }
        }
    }

    // Функция генерации горизонтальной линии с учетом ширины полей
    $printBorder = function($widths) {
        $line = '+';
        foreach ($widths as $w) {
            $line .= str_repeat('-', $w + 2) . '+';
        }
        echo $line . "\n";
    };

    $mb_str_pad = function($string, $pad_length, $pad_string = ' ', $pad_type = STR_PAD_RIGHT) {
        $diff = $pad_length - mb_strwidth($string, 'UTF-8');
        if ($diff <= 0) {
            return $string;
        }
        $pad = str_repeat($pad_string, $diff);
        return $pad_type === STR_PAD_LEFT ? $pad . $string : $string . $pad;
    };

    // 5. Вывод таблицы с помощью псевдографики
    echo "\nОТЧЕТ ПО ВЫПОЛНЕННЫМ УСЛУГАМ МАСТЕРОВ:\n";
    $printBorder($widths);

    // Вывод заголовков
    $headerRow = '|';
    foreach ($headers as $key => $title) {
        $headerRow .= ' ' . $mb_str_pad($title, $widths[$key], ' ', STR_PAD_RIGHT) . ' |';
    }
    echo $headerRow . "\n";
    $printBorder($widths);

    // Вывод строк данных
    foreach ($tableData as $row) {
        $dataRow = '|';
        foreach ($headers as $key => $title) {
            $dataRow .= ' ' . $mb_str_pad($row[$key], $widths[$key], ' ', STR_PAD_RIGHT) . ' |';
        }
        echo $dataRow . "\n";
    }
    $printBorder($widths);
    echo "Всего записей: " . count($tableData) . "\n";
}