<?php
require __DIR__ . '/db.php';

$pdo     = getPdo();
$errors  = [];
$success = false;

$masterId = 0;
$workDate = '';
$start    = '';
$end      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $masterId = (int) ($_POST['master_id'] ?? 0);
    $workDate = trim($_POST['work_date'] ?? '');
    $start    = trim($_POST['start_time'] ?? '');
    $end      = trim($_POST['end_time'] ?? '');

    if ($masterId <= 0)          $errors[] = 'Выберите мастера.';
    if ($workDate === '')        $errors[] = 'Укажите дату.';
    if ($start === '' || $end === '') $errors[] = 'Укажите время начала и окончания.';
    if ($start !== '' && $end !== '' && $start >= $end) {
        $errors[] = 'Время окончания должно быть больше времени начала.';
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO master_schedules (master_id, work_date, start_time, end_time)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$masterId, $workDate, $start, $end]);
            $success = true;
        } catch (PDOException $e) {
            $errors[] = 'Ошибка БД: ' . $e->getMessage();
        }
    }
}

$masters = $pdo->query("
    SELECT id, full_name, dismissal_date FROM employees ORDER BY full_name
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>График работы мастера</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <?php include __DIR__ . '/nav.php'; ?>
    <h1>Добавить смену в график мастера</h1>

    <?php if ($success): ?>
        <div class="success">Смена добавлена в график.</div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="error"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endforeach; ?>

    <form method="POST">
        <div class="form-row">
            <label for="master_id">Мастер *</label>
            <select id="master_id" name="master_id" required>
                <option value="">-- Выберите мастера --</option>
                <?php foreach ($masters as $m): ?>
                    <?php $label = $m['full_name'] . ($m['dismissal_date'] ? ' [Уволен]' : ''); ?>
                    <option value="<?= (int) $m['id'] ?>"
                        <?= $masterId === (int) $m['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-row">
            <label for="work_date">Дата смены *</label>
            <input type="date" id="work_date" name="work_date"
                   value="<?= htmlspecialchars($workDate, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div class="form-row">
            <label for="start_time">Начало смены *</label>
            <input type="time" id="start_time" name="start_time"
                   value="<?= htmlspecialchars($start, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div class="form-row">
            <label for="end_time">Окончание смены *</label>
            <input type="time" id="end_time" name="end_time"
                   value="<?= htmlspecialchars($end, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div class="form-actions">
            <button type="submit">Добавить смену</button>
        </div>
    </form>
</div>
</body>
</html>