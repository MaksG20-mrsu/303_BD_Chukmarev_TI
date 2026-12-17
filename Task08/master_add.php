<?php
require __DIR__ . '/db.php';

$pdo        = getPdo();
$errors     = [];
$success    = false;

// Значения для восстановления формы после ошибки
$fullName      = '';
$position      = 'Мастер-приемщик/Механик';
$hireDate      = '';
$dismissalDate = '';
$revenueShare  = '';
$selectedServices = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName      = trim($_POST['full_name'] ?? '');
    $position      = trim($_POST['position'] ?? 'Мастер-приемщик/Механик');
    $hireDate      = trim($_POST['hire_date'] ?? '');
    $dismissalDate = trim($_POST['dismissal_date'] ?? '');
    $revenueShare  = trim($_POST['revenue_share_percent'] ?? '');
    $selectedServices = array_map('intval', $_POST['services'] ?? []);

    if ($fullName === '')                $errors[] = 'Укажите ФИО мастера.';
    if ($hireDate === '')                $errors[] = 'Укажите дату приёма на работу.';
    if (!is_numeric($revenueShare)
        || $revenueShare <= 0
        || $revenueShare > 100)          $errors[] = 'Доля выручки должна быть числом от 0 до 100.';
    if (empty($selectedServices))        $errors[] = 'Выберите хотя бы одну услугу.';

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                INSERT INTO employees (full_name, position, hire_date, dismissal_date, revenue_share_percent)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $fullName,
                $position ?: 'Мастер-приемщик/Механик',
                $hireDate,
                $dismissalDate !== '' ? $dismissalDate : null,
                (float) $revenueShare,
            ]);
            $masterId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare("INSERT INTO master_services (master_id, service_id) VALUES (?, ?)");
            foreach ($selectedServices as $sid) {
                $stmt->execute([$masterId, $sid]);
            }

            $pdo->commit();
            $success = true;

            // Сброс формы
            $fullName = $position = $hireDate = $dismissalDate = $revenueShare = '';
            $selectedServices = [];
        } catch (PDOException $e) {
            $pdo->rollBack();
            $errors[] = 'Ошибка БД: ' . $e->getMessage();
        }
    }
}

$allServices = $pdo->query("SELECT id, name FROM services ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Добавить мастера</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
    <?php include __DIR__ . '/nav.php'; ?>
    <h1>Добавить мастера</h1>

    <?php if ($success): ?>
        <div class="success">Мастер успешно добавлен.</div>
    <?php endif; ?>

    <?php foreach ($errors as $err): ?>
        <div class="error"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endforeach; ?>

    <form method="POST">
        <div class="form-row">
            <label for="full_name">ФИО мастера *</label>
            <input type="text" id="full_name" name="full_name"
                   value="<?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div class="form-row">
            <label for="position">Должность</label>
            <input type="text" id="position" name="position"
                   value="<?= htmlspecialchars($position, ENT_QUOTES, 'UTF-8') ?>">
        </div>

        <div class="form-row">
            <label for="hire_date">Дата приёма *</label>
            <input type="date" id="hire_date" name="hire_date"
                   value="<?= htmlspecialchars($hireDate, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div class="form-row">
            <label for="dismissal_date">Дата увольнения</label>
            <input type="date" id="dismissal_date" name="dismissal_date"
                   value="<?= htmlspecialchars($dismissalDate, ENT_QUOTES, 'UTF-8') ?>">
            <div class="hint">Оставьте пустым, если сотрудник работает.</div>
        </div>

        <div class="form-row">
            <label for="revenue_share_percent">Доля выручки, % *</label>
            <input type="number" id="revenue_share_percent" name="revenue_share_percent"
                   min="0.01" max="100" step="0.01"
                   value="<?= htmlspecialchars($revenueShare, ENT_QUOTES, 'UTF-8') ?>" required>
        </div>

        <div class="form-row">
            <label>Услуги, которые умеет выполнять мастер *</label>
            <div class="checkbox-list">
                <?php foreach ($allServices as $s): ?>
                    <label>
                        <input type="checkbox" name="services[]" value="<?= (int) $s['id'] ?>"
                            <?= in_array((int) $s['id'], $selectedServices, true) ? 'checked' : '' ?>>
                        <?= htmlspecialchars($s['name'], ENT_QUOTES, 'UTF-8') ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit">Сохранить мастера</button>
        </div>
    </form>
</div>
</body>
</html>