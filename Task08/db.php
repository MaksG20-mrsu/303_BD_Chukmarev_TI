<?php
function getPdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dbPath = __DIR__ . '/database.db';
        $pdo = new PDO("sqlite:$dbPath", null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

// db.php — добавить в конец файла
function computeTimeSlots(PDO $pdo, int $masterId, int $serviceId, string $date): array
{
    $stmt = $pdo->prepare("SELECT duration_minutes FROM services WHERE id = ?");
    $stmt->execute([$serviceId]);
    $duration = (int) $stmt->fetchColumn();
    if ($duration <= 0) return [];

    $stmt = $pdo->prepare("
        SELECT start_time, end_time FROM master_schedules
        WHERE master_id = ? AND work_date = ?
    ");
    $stmt->execute([$masterId, $date]);
    $schedules = $stmt->fetchAll();
    if (!$schedules) return [];

    $stmt = $pdo->prepare("
        SELECT a.appointment_datetime,
               COALESCE(SUM(s.duration_minutes), 0) AS total_duration
        FROM appointments a
        LEFT JOIN appointment_services asv ON asv.appointment_id = a.id
        LEFT JOIN services s ON s.id = asv.service_id
        WHERE a.master_id = ?
          AND date(a.appointment_datetime) = ?
          AND a.status != 'cancelled'
        GROUP BY a.id
    ");
    $stmt->execute([$masterId, $date]);

    $busy = [];
    foreach ($stmt->fetchAll() as $ap) {
        $bStart = strtotime($ap['appointment_datetime']);
        $bEnd   = $bStart + (int) $ap['total_duration'] * 60;
        $busy[] = [$bStart, $bEnd];
    }

    $times = [];
    $step  = 30 * 60;
    foreach ($schedules as $sch) {
        $ws = strtotime("$date {$sch['start_time']}");
        $we = strtotime("$date {$sch['end_time']}");
        for ($t = $ws; $t + $duration * 60 <= $we; $t += $step) {
            $slotEnd  = $t + $duration * 60;
            $conflict = false;
            foreach ($busy as [$bStart, $bEnd]) {
                if ($t < $bEnd && $slotEnd > $bStart) {
                    $conflict = true;
                    break;
                }
            }
            if (!$conflict) $times[] = date('H:i', $t);
        }
    }
    return array_values(array_unique($times));
}