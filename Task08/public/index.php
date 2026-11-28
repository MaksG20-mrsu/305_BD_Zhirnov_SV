
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>СТО — Панель управления</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 50px auto;
            padding: 20px;
            background: #f4f6f9;
            color: #333;
        }

        h1 {
            text-align: center;
            color: #243b55;
        }

        .menu {
            display: grid;
            gap: 18px;
            margin-top: 35px;
        }

        .menu a {
            display: block;
            padding: 22px;
            background: white;
            border-radius: 8px;
            color: #243b55;
            text-decoration: none;
            font-size: 19px;
            border: 1px solid #ddd;
        }

        .menu a:hover {
            background: #e8f0fa;
        }
    </style>
</head>
<body>

    <h1>Система управления СТО</h1>

    <div class="menu">
        <a href="masters.php">Добавление мастеров и назначение услуг</a>

        <a href="schedule.php">Настройка графика работы мастеров</a>

        <a href="appointments.php">Предварительная запись на обслуживание</a>
    </div>

</body>
</html>
