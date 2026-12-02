
<?php
require_once __DIR__ . '/db.php';

// Получаем список мастеров для раскрывающегося списка
$masters = $pdo->query(
    "SELECT master_id, last_name, first_name
     FROM masters
     ORDER BY last_name, first_name"
)->fetchAll();

// Получаем выбранный номер мастера
$masterId = $_GET['master_id'] ?? '';

if ($masterId !== '' && !ctype_digit($masterId)) {
    $masterId = '';
}

// Формируем запрос оказанных услуг
$sql = "
    SELECT
        m.master_id,
        m.last_name || ' ' || m.first_name AS master_name,
        cs.completion_datetime,
        s.service_name,
        cs.actual_price
    FROM completed_services cs
    JOIN masters m ON m.master_id = cs.master_id
    JOIN services s ON s.service_id = cs.service_id
";

if ($masterId !== '') {
    $sql .= " WHERE m.master_id = :master_id";
}

$sql .= " ORDER BY m.last_name, cs.completion_datetime";

$stmt = $pdo->prepare($sql);

if ($masterId !== '') {
    $stmt->bindValue(':master_id', (int)$masterId, PDO::PARAM_INT);
}

$stmt->execute();
$services = $stmt->fetchAll();

function escape($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Оказанные услуги СТО</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 40px;
            background: #f4f6f9;
            color: #333;
        }

        h1 {
            color: #263b55;
        }

        form {
            margin: 20px 0;
            padding: 20px;
            background: white;
            border-radius: 8px;
        }

        select, button {
            padding: 9px;
            margin-left: 8px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 12px;
            text-align: left;
        }

        th {
            background: #263b55;
            color: white;
        }

        tr:nth-child(even) {
            background: #f0f3f7;
        }
    </style>
</head>
<body>

    <h1>Список оказанных услуг СТО</h1>

    <form method="get" action="index.php">
        <label for="master_id">Выберите мастера:</label>

        <select name="master_id" id="master_id">
            <option value="">Все мастера</option>

            <?php foreach ($masters as $master): ?>
                <option
                    value="<?= escape($master['master_id']) ?>"
                    <?= (string)$masterId === (string)$master['master_id'] ? 'selected' : '' ?>
                >
                    <?= escape($master['last_name'] . ' ' . $master['first_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <button type="submit">Показать</button>
    </form>

    <?php if (count($services) > 0): ?>

        <table>
            <thead>
                <tr>
                    <th>№ мастера</th>
                    <th>ФИО</th>
                    <th>Дата работы</th>
                    <th>Услуга</th>
                    <th>Стоимость</th>
                </tr>
            </thead>

            <tbody>
                <?php foreach ($services as $service): ?>
                    <tr>
                        <td><?= escape($service['master_id']) ?></td>
                        <td><?= escape($service['master_name']) ?></td>
                        <td><?= escape($service['completion_datetime']) ?></td>
                        <td><?= escape($service['service_name']) ?></td>
                        <td><?= number_format((float)$service['actual_price'], 2, '.', ' ') ?> руб.</td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php else: ?>

        <p>Оказанных услуг не найдено.</p>

    <?php endif; ?>

</body>
</html>
