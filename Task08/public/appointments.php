
<?php
require_once __DIR__ . '/../db.php';

$message = '';

function getAvailableSlots(PDO $pdo, int $masterId, int $serviceId, string $date): array
{
    $serviceStmt = $pdo->prepare(
        "SELECT duration_minutes
         FROM services
         WHERE service_id = :service_id"
    );
    $serviceStmt->execute([':service_id' => $serviceId]);
    $service = $serviceStmt->fetch();

    if (!$service) {
        return [];
    }

    $weekday = (int)date('N', strtotime($date));

    $scheduleStmt = $pdo->prepare(
        "SELECT start_time, end_time
         FROM master_schedule
         WHERE master_id = :master_id AND weekday = :weekday"
    );
    $scheduleStmt->execute([
        ':master_id' => $masterId,
        ':weekday' => $weekday
    ]);
    $schedule = $scheduleStmt->fetch();

    if (!$schedule) {
        return [];
    }

    $busyStmt = $pdo->prepare(
        "SELECT
            a.appointment_datetime,
            COALESCE(SUM(s.duration_minutes), 0) AS duration
         FROM appointments a
         LEFT JOIN appointment_services aps
            ON aps.appointment_id = a.appointment_id
         LEFT JOIN services s
            ON s.service_id = aps.service_id
         WHERE a.master_id = :master_id
           AND DATE(a.appointment_datetime) = :date
           AND a.status != 'Отменена'
         GROUP BY a.appointment_id"
    );

    $busyStmt->execute([
        ':master_id' => $masterId,
        ':date' => $date
    ]);

    $busyIntervals = [];

    foreach ($busyStmt->fetchAll() as $appointment) {
        $start = strtotime($appointment['appointment_datetime']);
        $end = $start + (int)$appointment['duration'] * 60;

        $busyIntervals[] = [$start, $end];
    }

    $duration = (int)$service['duration_minutes'];

    $workStart = strtotime($date . ' ' . $schedule['start_time']);
    $workEnd = strtotime($date . ' ' . $schedule['end_time']);

    $slots = [];

    for ($time = $workStart; $time + $duration * 60 <= $workEnd; $time += 30 * 60) {
        $slotEnd = $time + $duration * 60;
        $available = true;

        foreach ($busyIntervals as [$busyStart, $busyEnd]) {
            if ($time < $busyEnd && $slotEnd > $busyStart) {
                $available = false;
                break;
            }
        }

        if ($date . ' ' . date('H:i', $time) <= date('Y-m-d H:i')) {
            $available = false;
        }

        if ($available) {
            $slots[] = date('H:i', $time);
        }
    }

    return $slots;
}

// AJAX: список мастеров, оказывающих выбранную услугу
if (isset($_GET['action']) && $_GET['action'] === 'masters') {
    header('Content-Type: application/json; charset=utf-8');

    $serviceId = (int)($_GET['service_id'] ?? 0);

    $stmt = $pdo->prepare(
        "SELECT m.master_id, m.last_name, m.first_name
         FROM master_services ms
         JOIN masters m ON m.master_id = ms.master_id
         WHERE ms.service_id = :service_id
           AND m.dismissal_date IS NULL
         ORDER BY m.last_name, m.first_name"
    );

    $stmt->execute([':service_id' => $serviceId]);

    echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    exit;
}

// AJAX: свободное время выбранного мастера
if (isset($_GET['action']) && $_GET['action'] === 'slots') {
    header('Content-Type: application/json; charset=utf-8');

    $masterId = (int)($_GET['master_id'] ?? 0);
    $serviceId = (int)($_GET['service_id'] ?? 0);
    $date = $_GET['date'] ?? '';

    $validDate = DateTime::createFromFormat('Y-m-d', $date);

    if (!$validDate || $validDate->format('Y-m-d') !== $date) {
        echo json_encode([]);
        exit;
    }

    echo json_encode(
        getAvailableSlots($pdo, $masterId, $serviceId, $date),
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

$services = $pdo->query(
    "SELECT service_id, service_name, duration_minutes, price
     FROM services
     ORDER BY service_name"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $masterId = (int)($_POST['master_id'] ?? 0);
    $date = $_POST['date'] ?? '';
    $time = $_POST['time'] ?? '';
    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');

    $validDate = DateTime::createFromFormat('Y-m-d', $date);
    $validTime = DateTime::createFromFormat('H:i', $time);

    $masterStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM master_services ms
         JOIN masters m ON m.master_id = ms.master_id
         WHERE ms.master_id = :master_id
           AND ms.service_id = :service_id
           AND m.dismissal_date IS NULL"
    );

    $masterStmt->execute([
        ':master_id' => $masterId,
        ':service_id' => $serviceId
    ]);

    $masterIsSuitable = (bool)$masterStmt->fetchColumn();

    if (
        $fullName === '' ||
        $phone === '' ||
        !$validDate ||
        $validDate->format('Y-m-d') !== $date ||
        !$validTime ||
        !$masterIsSuitable
    ) {
        $message = 'Проверьте введённые данные.';
    } else {
        $availableSlots = getAvailableSlots($pdo, $masterId, $serviceId, $date);

        if (!in_array($time, $availableSlots, true)) {
            $message = 'Выбранное время уже недоступно. Обновите список времени.';
        } else {
            try {
                $pdo->beginTransaction();

                $clientStmt = $pdo->prepare(
                    "INSERT INTO clients (full_name, phone)
                     VALUES (:full_name, :phone)
                     ON CONFLICT(phone)
                     DO UPDATE SET full_name = excluded.full_name"
                );

                $clientStmt->execute([
                    ':full_name' => $fullName,
                    ':phone' => $phone
                ]);

                $clientStmt = $pdo->prepare(
                    "SELECT client_id FROM clients WHERE phone = :phone"
                );
                $clientStmt->execute([':phone' => $phone]);
                $clientId = $clientStmt->fetchColumn();

                $serviceStmt = $pdo->prepare(
                    "SELECT price FROM services WHERE service_id = :service_id"
                );
                $serviceStmt->execute([':service_id' => $serviceId]);
                $price = $serviceStmt->fetchColumn();

                $appointmentStmt = $pdo->prepare(
                    "INSERT INTO appointments
                    (client_id, master_id, appointment_datetime, status)
                    VALUES (:client_id, :master_id, :datetime, 'Запланирована')"
                );

                $appointmentStmt->execute([
                    ':client_id' => $clientId,
                    ':master_id' => $masterId,
                    ':datetime' => $date . ' ' . $time
                ]);

                $appointmentId = $pdo->lastInsertId();

                $serviceInsert = $pdo->prepare(
                    "INSERT INTO appointment_services
                    (appointment_id, service_id, price_at_booking)
                    VALUES (:appointment_id, :service_id, :price)"
                );

                $serviceInsert->execute([
                    ':appointment_id' => $appointmentId,
                    ':service_id' => $serviceId,
                    ':price' => $price
                ]);

                $pdo->commit();
                $message = 'Запись успешно создана! Номер записи: ' . $appointmentId;

            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                $message = 'Ошибка сохранения записи. Проверьте данные.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Предварительная запись</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 35px auto;
            padding: 20px;
            background: #f4f6f9;
        }

        form {
            background: white;
            padding: 25px;
            border-radius: 8px;
        }

        label {
            display: block;
            margin-top: 16px;
        }

        input, select {
            display: block;
            width: 100%;
            padding: 10px;
            margin-top: 6px;
            box-sizing: border-box;
        }

        button {
            margin-top: 22px;
            padding: 12px 20px;
            background: #243b55;
            color: white;
            border: none;
            cursor: pointer;
        }

        .message {
            margin: 15px 0;
            color: #176b36;
        }
    </style>
</head>
<body>

<h1>Предварительная запись на обслуживание</h1>

<?php if ($message !== ''): ?>
    <p class="message"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<form method="post">
    <label>Услуга:
        <select name="service_id" id="service" required>
            <option value="">Сначала выберите услугу</option>

            <?php foreach ($services as $service): ?>
                <option value="<?= $service['service_id'] ?>">
                    <?= htmlspecialchars($service['service_name']) ?>
                    (<?= $service['duration_minutes'] ?> мин.)
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>Мастер:
        <select name="master_id" id="master" required disabled>
            <option value="">Сначала выберите услугу</option>
        </select>
    </label>

    <label>Дата:
        <input type="date" name="date" id="date"
               min="<?= date('Y-m-d') ?>" required disabled>
    </label>

    <label>Свободное время:
        <select name="time" id="time" required disabled>
            <option value="">Сначала выберите дату</option>
        </select>
    </label>

    <label>ФИО клиента:
        <input type="text" name="full_name" required>
    </label>

    <label>Телефон клиента:
        <input type="tel" name="phone" required>
    </label>

    <button type="submit">Записаться</button>
</form>

<p><a href="index.php">← На главную</a></p>

<script>
const serviceSelect = document.getElementById('service');
const masterSelect = document.getElementById('master');
const dateInput = document.getElementById('date');
const timeSelect = document.getElementById('time');

serviceSelect.addEventListener('change', async function () {
    masterSelect.innerHTML = '<option value="">Загрузка мастеров...</option>';
    masterSelect.disabled = true;
    dateInput.disabled = true;
    timeSelect.innerHTML = '<option value="">Сначала выберите дату</option>';
    timeSelect.disabled = true;

    if (!this.value) {
        masterSelect.innerHTML = '<option value="">Сначала выберите услугу</option>';
        return;
    }

    const response = await fetch(
        'appointments.php?action=masters&service_id=' + encodeURIComponent(this.value)
    );

    const masters = await response.json();

    masterSelect.innerHTML = '<option value="">Выберите мастера</option>';

    masters.forEach(master => {
        const option = document.createElement('option');
        option.value = master.master_id;
        option.textContent = master.last_name + ' ' + master.first_name;
        masterSelect.appendChild(option);
    });

    masterSelect.disabled = masters.length === 0;
});

masterSelect.addEventListener('change', function () {
    dateInput.disabled = !this.value;
    timeSelect.disabled = true;
    timeSelect.innerHTML = '<option value="">Сначала выберите дату</option>';
});

async function loadSlots() {
    timeSelect.innerHTML = '<option value="">Загрузка времени...</option>';
    timeSelect.disabled = true;

    if (!serviceSelect.value || !masterSelect.value || !dateInput.value) {
        return;
    }

    const params = new URLSearchParams({
        action: 'slots',
        service_id: serviceSelect.value,
        master_id: masterSelect.value,
        date: dateInput.value
    });

    const response = await fetch('appointments.php?' + params.toString());
    const slots = await response.json();

    timeSelect.innerHTML = '<option value="">Выберите время</option>';

    slots.forEach(slot => {
        const option = document.createElement('option');
        option.value = slot;
        option.textContent = slot;
        timeSelect.appendChild(option);
    });

    if (slots.length === 0) {
        timeSelect.innerHTML = '<option value="">Свободного времени нет</option>';
    }

    timeSelect.disabled = slots.length === 0;
}

dateInput.addEventListener('change', loadSlots);
</script>

</body>
</html>
