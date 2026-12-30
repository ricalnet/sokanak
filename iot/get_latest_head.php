
<?php
require_once '../config/database.php';
check_login();

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

function getLatestHeadFromMQTT()
{
    $output = null;
    $return_var = null;

    $command = 'mosquitto_sub -h 192.168.0.50 -p 1883 -t "iot/head" -u as5600 -P changeme -i sokanak-lk -C 1 -W 3 2>&1';

    exec($command, $output, $return_var);

    if ($return_var === 0 && !empty($output)) {
        $latestData = trim(end($output));

        if (is_numeric($latestData)) {
            $head = floatval($latestData);

            if ($head >= 25 && $head <= 60) {
                return round($head, 2);
            } else {
                error_log("Data MQTT lingkar kepala di luar rentang normal: " . $head . " cm");
                return null;
            }
        }
    }

    return null;
}

try {
    $head = getLatestHeadFromMQTT();

    if ($head !== null) {
        echo json_encode([
            'success' => true,
            'head' => $head,
            'unit' => 'cm',
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Tidak dapat membaca data lingkar kepala dari sensor. Pastikan sensor aktif dan terhubung.'
        ]);
    }
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
