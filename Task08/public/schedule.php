
<?php
require_once __DIR__ . '/../db.php';

$message = '';

$masters = $pdo->query(
    "SELECT master_id, last_name, first_name
     FROM masters
     WHERE dismissal_date IS NULL
     ORDER BY last_name, first_name"
)->fetchAll();

$weekdays = [
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота',
    7 => 'Воскресенье'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $masterId = $_POST['master_id'] ?? '';
    $weekday = $_POST['weekday'] ?? '';
    $startTime = $_POST['start_time'] ?? '';
    $endTime = $_POST['end_time'] ?? '';

    if (
        !ctype_digit((string)$masterId) ||
        !ctype_digit((string)$weekday) ||
        !isset($weekdays[(int)$weekday]) ||
        $startTime === '' ||
        $endTime === '' ||
        $startTime >= $endTime
    ) {
        $message = 'Проверьте введённые данные и время работы.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO master_schedule
                (master_id, weekday, start_time, end_time)
                VALUES (:master_id, :weekday, :start_time, :end_time)
                ON CONFLICT(master_id, weekday)
                DO UPDATE SET
                    start_time = excluded.start_time,
                    end_time = excluded.end_time"
            );

            $stmt->execute([
                ':master_id' => (int)$masterId,
                ':weekday' => (int)$weekday,
                ':start_time' => $startTime,
                ':end_time' => $endTime
            ]);

            $message = 'График работы успешно сохранён!';
        } catch (PDOException $exception) {
            $message = 'Ошибка сохранения графика.';
        }
    }
}

$schedule = $pdo->query(
    "SELECT
        m.last_name,
        m.first_name,
        ms.weekday,
        ms.start_time,
        ms.end_time
     FROM master_schedule ms
     JOIN masters m ON m.master_id = ms.master_id
     ORDER BY m.last_name, ms.weekday"
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>График работы мастеров</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 850px;
            margin: 35px auto;
            padding: 20px;
            background: #f4f6f9;
        }

        form, .list {
            background: white;
            padding: 22px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        label {
            display: block;
            margin-top: 15px;
        }

        select, input {
            display: block;
            width: 100%;
            padding: 9px;
            margin-top: 5px;
            box-sizing: border-box;
        }

        button {
            margin-top: 20px;
            padding: 12px 20px;
            background: #243b55;
            color: white;
            border: none;
            cursor: pointer;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        th, td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: left;
        }

        th {
            background: #e8f0fa;
        }

        .message {
            color: #176b36;
        }
    </style>
</head>
<body>

<h1>График работы мастеров</h1>

<?php if ($message !== ''): ?>
    <p class="message"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<form method="post">
    <label>Мастер:
        <select name="master_id" required>
            <option value="">Выберите мастера</option>
            <?php foreach ($masters as $master): ?>
                <option value="<?= $master['master_id'] ?>">
                    <?= htmlspecialchars($master['last_name'] . ' ' . $master['first_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>День недели:
        <select name="weekday" required>
            <option value="">Выберите день</option>
            <?php foreach ($weekdays as $number => $day): ?>
                <option value="<?= $number ?>">
                    <?= htmlspecialchars($day) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>

    <label>Начало работы:
        <input type="time" name="start_time" required>
    </label>

    <label>Окончание работы:
        <input type="time" name="end_time" required>
    </label>

    <button type="submit">Сохранить график</button>
</form>

<div class="list">
    <h2>Текущий график</h2>

    <table>
        <tr>
            <th>Мастер</th>
            <th>День недели</th>
            <th>Начало</th>
            <th>Окончание</th>
        </tr>

        <?php foreach ($schedule as $item): ?>
            <tr>
                <td><?= htmlspecialchars($item['last_name'] . ' ' . $item['first_name']) ?></td>
                <td><?= htmlspecialchars($weekdays[$item['weekday']]) ?></td>
                <td><?= htmlspecialchars($item['start_time']) ?></td>
                <td><?= htmlspecialchars($item['end_time']) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>

<p><a href="index.php">← На главную</a></p>

</body>
</html>
