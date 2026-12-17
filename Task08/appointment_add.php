<?php
require __DIR__ . '/db.php';

$pdo     = getPdo();
$errors  = [];
$success = ($_GET['success'] ?? '') === '1';

$serviceId = (int) ($_POST['service_id'] ?? 0);
$masterId  = (int) ($_POST['master_id']  ?? 0);
$date      = trim($_POST['date'] ?? '');
$time      = trim($_POST['time'] ?? '');
$clientId  = (int) ($_POST['client_id'] ?? 0);
$isSave    = ($_POST['action'] ?? '') === 'save';


if ($serviceId <= 0) {
    $masterId = 0;
    $date     = '';
    $time     = '';
    $clientId = 0;
}

if ($masterId > 0) {
    $stmt = $pdo->prepare("
        SELECT 1 FROM employees e
        JOIN master_services ms ON ms.master_id = e.id
        WHERE e.id = ? AND ms.service_id = ? AND e.dismissal_date IS NULL
    ");
    $stmt->execute([$masterId, $serviceId]);
    if (!$stmt->fetch()) {
        $masterId = 0;
        $date     = '';
        $time     = '';
        $clientId = 0;
    }
}

if ($date !== '') {
    $stmt = $pdo->prepare("SELECT 1 FROM master_schedules WHERE master_id = ? AND work_date = ?");
    $stmt->execute([$masterId, $date]);
    if (!$stmt->fetch()) {
        $errors[] = "У мастера нет смены на $date. Выберите другую дату.";
        $date     = '';
        $time     = '';
        $clientId = 0;
    }
}

$timeSlots = [];
if ($date !== '' && $masterId > 0 && $serviceId > 0) {
    $timeSlots = computeTimeSlots($pdo, $masterId, $serviceId, $date);
    if ($time !== '' && !in_array($time, $timeSlots, true)) {
        $time     = '';
        $clientId = 0;
    }
}

// --- Сохранение (только по кнопке "Записать") ---
if ($isSave) {
    if ($clientId <= 0) $errors[] = 'Выберите клиента.';

    if (!$errors) {
        $stmt = $pdo->prepare("SELECT price FROM services WHERE id = ?");
        $stmt->execute([$serviceId]);
        $price = $stmt->fetchColumn();

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO appointments (client_id, master_id, appointment_datetime, status)
                VALUES (?, ?, ?, 'planned')
            ");
            $stmt->execute([$clientId, $masterId, "$date $time"]);
            $appId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare("
                INSERT INTO appointment_services (appointment_id, service_id, actual_price)
                VALUES (?, ?, ?)
            ");
            $stmt->execute([$appId, $serviceId, (float) $price]);

            $pdo->commit();

            // PRG: редирект, чтобы обновление страницы не пересоздало запись
            header('Location: appointment_add.php?success=1');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Ошибка БД: ' . $e->getMessage();
        }
    }
}

// --- Данные для отображения ---
$services = $pdo->query("SELECT id, name, duration_minutes, price FROM services ORDER BY name")->fetchAll();

$mastersForService = [];
if ($serviceId > 0) {
    $stmt = $pdo->prepare("
        SELECT e.id, e.full_name FROM employees e
        JOIN master_services ms ON ms.master_id = e.id
        WHERE ms.service_id = ? AND e.dismissal_date IS NULL
        ORDER BY e.full_name
    ");
    $stmt->execute([$serviceId]);
    $mastersForService = $stmt->fetchAll();
}

$clients = $pdo->query("SELECT id, full_name FROM clients ORDER BY full_name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Записать клиента</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <?php include __DIR__ . '/nav.php'; ?>
    <h1>Предварительная запись клиента</h1>

    <?php if ($success): ?>
        <div class="success">Клиент записан.</div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="error"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endforeach; ?>

    <form method="POST" action="appointment_add.php">

        <!-- 1. Услуга -->
        <div class="form-row">
            <label>1. Услуга *</label>
            <select name="service_id" onchange="this.form.submit()">
                <option value="">-- Выберите услугу --</option>
                <?php foreach ($services as $s): ?>
                    <option value="<?= (int) $s['id'] ?>" <?= $serviceId === (int) $s['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars(
                            $s['name'] . ' (' . $s['duration_minutes'] . ' мин, '
                            . number_format((float) $s['price'], 0, '.', ' ') . ' ₽)',
                            ENT_QUOTES, 'UTF-8'
                        ) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <!-- 2. Мастер (только для выбранной услуги) -->
        <?php if ($serviceId > 0): ?>
        <div class="form-row">
            <label>2. Мастер *</label>
            <select name="master_id" onchange="this.form.submit()">
                <option value="">-- Выберите мастера --</option>
                <?php foreach ($mastersForService as $m): ?>
                    <option value="<?= (int) $m['id'] ?>" <?= $masterId === (int) $m['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($m['full_name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($mastersForService)): ?>
                <div class="hint">Нет доступных мастеров для этой услуги.</div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- 3. Дата -->
        <?php if ($masterId > 0): ?>
        <div class="form-row">
            <label>3. Дата *</label>
            <input type="date" name="date"
                   value="<?= htmlspecialchars($date, ENT_QUOTES, 'UTF-8') ?>"
                   onchange="this.form.submit()">
        </div>
        <?php endif; ?>

        <!-- 4. Время (свободные слоты) -->
        <?php if ($date !== '' && $masterId > 0): ?>
        <div class="form-row">
            <label>4. Время *</label>
            <select name="time" onchange="this.form.submit()">
                <option value="">-- Выберите время --</option>
                <?php foreach ($timeSlots as $slot): ?>
                    <option value="<?= htmlspecialchars($slot, ENT_QUOTES, 'UTF-8') ?>"
                        <?= $time === $slot ? 'selected' : '' ?>>
                        <?= htmlspecialchars($slot, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?php if (empty($timeSlots)): ?>
                <div class="hint">Нет свободного времени на эту дату.</div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- 5. Клиент + кнопка сохранения -->
        <?php if ($time !== ''): ?>
        <div class="form-row">
            <label>5. Клиент *</label>
            <select name="client_id">
                <option value="">-- Выберите клиента --</option>
                <?php foreach ($clients as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $clientId === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['full_name'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-actions">
            <button type="submit" name="action" value="save">Записать</button>
            <a href="appointment_add.php" class="reset-btn">Очистить</a>
        </div>
        <?php endif; ?>
    </form>
</div>
</body>
</html>