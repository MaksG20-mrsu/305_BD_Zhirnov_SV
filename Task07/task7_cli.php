
<?php

require_once __DIR__ . '/db.php';

// Получаем список мастеров из базы данных
$masters = $pdo->query(
    "SELECT master_id, last_name, first_name
     FROM masters
     ORDER BY last_name, first_name"
)->fetchAll();

echo "СПИСОК МАСТЕРОВ СТО\n";
echo "-------------------\n";

foreach ($masters as $master) {
    echo $master['master_id'] . " - "
        . $master['last_name'] . " "
        . $master['first_name'] . PHP_EOL;
}

echo PHP_EOL;
echo "Введите номер мастера или нажмите Enter для вывода всех: ";

$input = trim(fgets(STDIN));

$masterId = null;

if ($input !== '') {
    if (!ctype_digit($input)) {
        echo "Ошибка: необходимо ввести целый положительный номер мастера.\n";
        exit(1);
    }

    $masterId = (int)$input;

    $masterExists = false;

    foreach ($masters as $master) {
        if ((int)$master['master_id'] === $masterId) {
            $masterExists = true;
            break;
        }
    }

    if (!$masterExists) {
        echo "Ошибка: мастер с таким номером не найден.\n";
        exit(1);
    }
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

if ($masterId !== null) {
    $sql .= " WHERE m.master_id = :master_id";
}

$sql .= " ORDER BY m.last_name, cs.completion_datetime";

$stmt = $pdo->prepare($sql);

if ($masterId !== null) {
    $stmt->bindValue(':master_id', $masterId, PDO::PARAM_INT);
}

$stmt->execute();

$services = $stmt->fetchAll();

if (empty($services)) {
    echo "\nОказанных услуг не найдено.\n";
    exit(0);
}

// Подготавливаем строки таблицы
$headers = ['№ мастера', 'ФИО', 'Дата работы', 'Услуга', 'Стоимость'];

$rows = [];

foreach ($services as $service) {
    $rows[] = [
        (string)$service['master_id'],
        $service['master_name'],
        $service['completion_datetime'],
        $service['service_name'],
        number_format((float)$service['actual_price'], 2, '.', '') . ' руб.'
    ];
}

// Вычисляем ширину столбцов
$widths = [];

foreach ($headers as $index => $header) {
    $widths[$index] = mb_strlen($header);
}

foreach ($rows as $row) {
    foreach ($row as $index => $value) {
        $widths[$index] = max($widths[$index], mb_strlen($value));
    }
}

// Рисуем псевдографическую таблицу
$border = '+';

foreach ($widths as $width) {
    $border .= str_repeat('-', $width + 2) . '+';
}

echo "\n" . $border . "\n";

echo '|';

foreach ($headers as $index => $header) {
    echo ' ' . str_pad($header, $widths[$index]) . ' |';
}

echo "\n" . $border . "\n";

foreach ($rows as $row) {
    echo '|';

    foreach ($row as $index => $value) {
        echo ' ' . str_pad($value, $widths[$index]) . ' |';
    }

    echo "\n";
}

echo $border . "\n";
