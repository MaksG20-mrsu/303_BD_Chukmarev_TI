<?php

$dbPath = __DIR__ . '/database.db';

$errorMessage = '';
$masters = [];
$rows = [];
$selectedMasterId = '';

try {
    $pdo = new PDO("sqlite:$dbPath", null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Список мастеров для выпадающего списка
    $mastersStmt = $pdo->query(
        "SELECT id, full_name, dismissal_date
           FROM employees
          ORDER BY full_name"
    );
    $masters = $mastersStmt->fetchAll();

    // Фильтр по мастеру (GET)
    if (isset($_GET['master_id']) && $_GET['master_id'] !== '') {
        $selectedMasterId = trim($_GET['master_id']);
    }

    // Основной запрос
    $sql = "
        SELECT
            e.id                   AS master_id,
            e.full_name            AS master_name,
            a.appointment_datetime,
            s.name                 AS service_name,
            asv.actual_price
        FROM appointments a
        JOIN employees e            ON a.master_id = e.id
        JOIN appointment_services asv ON a.id = asv.appointment_id
        JOIN services s             ON asv.service_id = s.id
    ";

    $params = [];
    if ($selectedMasterId !== '') {
        $sql .= " WHERE e.id = ?";
        $params[] = (int) $selectedMasterId;
    }

    $sql .= " ORDER BY e.full_name ASC, a.appointment_datetime ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    $errorMessage = "Ошибка базы данных: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Учет оказанных услуг СТО</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<div class="container">
    <?php include __DIR__ . '/nav.php'; ?>
    <h1>Станция технического обслуживания — Учет услуг</h1>

    <?php if ($errorMessage !== ''): ?>
        <div class="error"><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <!-- Форма фильтрации -->
    <form method="GET" action="" class="filter-form">
        <div>
            <label for="master_id">Фильтр по мастеру:</label>
        </div>
        <div>
            <select name="master_id" id="master_id">
                <option value="">-- Все мастера (работающие и уволенные) --</option>
                <?php foreach ($masters as $master): ?>
                    <?php
                        $statusLabel = $master['dismissal_date'] ? ' [Уволен]' : '';
                        $isSelected  = ($selectedMasterId !== '' && (int) $selectedMasterId === (int) $master['id'])
                            ? 'selected'
                            : '';
                        $optionLabel = htmlspecialchars($master['full_name'] . $statusLabel, ENT_QUOTES, 'UTF-8');
                    ?>
                    <option value="<?= (int) $master['id'] ?>" <?= $isSelected ?>><?= $optionLabel ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <button type="submit">Применить</button>
            <?php if ($selectedMasterId !== ''): ?>
                <a href="index.php" class="reset-btn">Сбросить</a>
            <?php endif; ?>
        </div>
    </form>

    <!-- Таблица результатов -->
    <table>
        <thead>
            <tr>
                <th>№ мастера</th>
                <th>ФИО мастера</th>
                <th>Дата и время работы</th>
                <th>Услуга</th>
                <th>Стоимость</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="5" class="no-data">Нет данных для отображения.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= (int) $row['master_id'] ?></td>
                        <td><?= htmlspecialchars($row['master_name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['appointment_datetime'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars($row['service_name'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= number_format((float) $row['actual_price'], 2, '.', ' ') ?> руб.</td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

</body>
</html>