
<?php
require_once __DIR__ . '/../db.php';

$message = '';

$services = $pdo->query(
    "SELECT service_id, service_name FROM services ORDER BY service_name"
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lastName = trim($_POST['last_name'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $hireDate = $_POST['hire_date'] ?? '';
    $salaryPercent = $_POST['salary_percent'] ?? '';
    $selectedServices = $_POST['services'] ?? [];

    if (
        $lastName === '' ||
        $firstName === '' ||
        $hireDate === '' ||
        !is_numeric($salaryPercent) ||
        $salaryPercent < 0 ||
        $salaryPercent > 100 ||
        !is_array($selectedServices) ||
        empty($selectedServices)
    ) {
        $message = 'Заполните все поля и выберите хотя бы одну услугу.';
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO masters
                (last_name, first_name, phone, hire_date, salary_percent)
                VALUES (:last_name, :first_name, :phone, :hire_date, :salary_percent)"
            );

            $stmt->execute([
                ':last_name' => $lastName,
                ':first_name' => $firstName,
                ':phone' => $phone !== '' ? $phone : null,
                ':hire_date' => $hireDate,
                ':salary_percent' => $salaryPercent
            ]);

            $masterId = $pdo->lastInsertId();

            $insertService = $pdo->prepare(
                "INSERT INTO master_services (master_id, service_id)
                 VALUES (:master_id, :service_id)"
            );

            foreach ($selectedServices as $serviceId) {
                $insertService->execute([
                    ':master_id' => $masterId,
                    ':service_id' => (int)$serviceId
                ]);
            }

            $pdo->commit();
            $message = 'Мастер успешно добавлен!';

        } catch (PDOException $exception) {
            $pdo->rollBack();
            $message = 'Ошибка сохранения. Проверьте введённые данные.';
        }
    }
}

$masters = $pdo->query(
    "SELECT master_id, last_name, first_name, phone, hire_date
     FROM masters
     ORDER BY last_name, first_name"
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Добавление мастера</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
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
            margin-top: 12px;
        }

        input {
            padding: 9px;
            width: 100%;
            box-sizing: border-box;
            margin-top: 5px;
        }

        button {
            margin-top: 20px;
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

<h1>Добавление мастера СТО</h1>

<?php if ($message !== ''): ?>
    <p class="message"><?= htmlspecialchars($message) ?></p>
<?php endif; ?>

<form method="post">
    <label>Фамилия:
        <input type="text" name="last_name" required>
    </label>

    <label>Имя:
        <input type="text" name="first_name" required>
    </label>

    <label>Телефон:
        <input type="tel" name="phone">
    </label>

    <label>Дата приёма на работу:
        <input type="date" name="hire_date" required>
    </label>

    <label>Процент от стоимости работ:
        <input type="number" name="salary_percent"
               min="0" max="100" step="0.1" value="40" required>
    </label>

    <h3>Услуги, которые выполняет мастер:</h3>

    <?php foreach ($services as $service): ?>
        <label>
            <input type="checkbox" name="services[]"
                   value="<?= $service['service_id'] ?>"
                   style="width: auto;">
            <?= htmlspecialchars($service['service_name']) ?>
        </label>
    <?php endforeach; ?>

    <button type="submit">Сохранить мастера</button>
</form>

<div class="list">
    <h2>Список мастеров</h2>

    <?php foreach ($masters as $master): ?>
        <p>
            <?= htmlspecialchars($master['last_name'] . ' ' . $master['first_name']) ?>
            — <?= htmlspecialchars($master['phone'] ?? 'Телефон не указан') ?>
        </p>
    <?php endforeach; ?>
</div>

<p><a href="index.php">← На главную</a></p>

</body>
</html>
