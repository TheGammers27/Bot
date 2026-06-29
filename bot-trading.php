<?php
// Configuración
$API_KEY = '9Iulk5dLoqaq9gp2DyS4W0A6nZiAxA0GWWB9Rbkme24eVyD276U3PPCnWOWzrdfv';
$API_SECRET = '0Qf9QiClx9i28M4knprXUI1cDcrb3WQsPAmRk2LnMPMH994c0FS3SgUleeJh6OAb';
$SYMBOL = 'BTCUSDT';

// Función para crear posición REAL
function createPosition($side, $quantity) {
    $params = [
        'symbol' => $GLOBALS['SYMBOL'],
        'side' => $side, // 'BUY' o 'SELL'
        'type' => 'MARKET',
        'quantity' => $quantity,
        'timestamp' => round(microtime(true) * 1000)
    ];
    
    $signature = hash_hmac('sha256', http_build_query($params), $GLOBALS['API_SECRET']);
    
    $ch = curl_init('https://testnet.binancefuture.com/fapi/v1/order');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params) . '&signature=' . $signature);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["X-MBX-APIKEY: {$GLOBALS['API_KEY']}"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
}

// Loop principal
while (true) {
    $signal = getSignal(); // Tu función actual
    
    if ($signal === 'LONG') {
        $order = createPosition('BUY', 0.001); // Cantidad pequeña para test
        file_put_contents('orders.log', date('H:i:s') . " - LONG creado: " . json_encode($order) . "\n", FILE_APPEND);
    }
    
    sleep(300); // Verificar cada 5 minutos
}
?>