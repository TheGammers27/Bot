<?php
header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Mon, 26 Jul 1997 05:00:00 GMT');

if (file_exists('bot-status.json')) {
    echo file_get_contents('bot-status.json');
} else {
    echo json_encode([
        "bot_running" => false,
        "signal" => "NEUTRAL",
        "position" => "SIN POSICION",
        "current_price" => 0,
        "pnl" => 0.00,
        "pnl_percent" => 0.00,
        "last_update" => date('H:i:s')
    ]);
}
?>