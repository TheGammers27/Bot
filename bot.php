<?php
include 'estrategia.php';

// CONFIGURACIÓN CENTRAL
$API_KEY      = '9Iulk5dLoqaq9gp2DyS4W0A6nZiAxA0GWWB9Rbkme24eVyD276U3PPCnWOWzrdfv';
$API_SECRET   = '0Qf9QiClx9i28M4knprXUI1cDcrb3WQsPAmRk2LnMPMH994c0FS3SgUleeJh6OAb';
$SYMBOL       = 'BTCUSDT';
$LEVERAGE     = 20;
$RIESGO_PERC  = 0.03; 
$BASE_URL     = 'https://demo-fapi.binance.com'; // Cambiar a https://fapi.binance.com para REAL

function queryBinance($path, $method = 'GET', $params = []) {
    global $API_KEY, $API_SECRET, $BASE_URL;
    $params['timestamp'] = round(microtime(true) * 1000);
    $query = http_build_query($params);
    $signature = hash_hmac('sha256', $query, $API_SECRET);
    $url = $BASE_URL . $path . '?' . $query . '&signature=' . $signature;
    
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
    } elseif ($method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "X-MBX-APIKEY: {$API_KEY}",
        "Content-Type: application/x-www-form-urlencoded"
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

// 1. Obtener posición abierta real en Modo Hedge
function obtenerPosicionReal() {
    global $SYMBOL;
    $positions = queryBinance('/fapi/v2/positionRisk', 'GET');
    if (!is_array($positions)) {
        return ['side' => 'SIN POSICION', 'amount' => 0, 'pnl' => 0, 'pnl_perc' => 0, 'entryPrice' => 0];
    }
    foreach ($positions as $pos) {
        if ($pos['symbol'] === $SYMBOL && (float)$pos['positionAmt'] != 0) {
            $amt = (float)$pos['positionAmt'];
            return [
                'side' => $pos['positionSide'], 
                'amount' => abs($amt),
                'pnl' => (float)$pos['unrealizedProfit'],
                'pnl_perc' => (float)$pos['unrealizedProfit'],
                'entryPrice' => (float)$pos['entryPrice']
            ];
        }
    }
    return ['side' => 'SIN POSICION', 'amount' => 0, 'pnl' => 0, 'pnl_perc' => 0, 'entryPrice' => 0];
}

// 2. Obtener balance de la cuenta
function obtenerBalance() {
    $account = queryBinance('/fapi/v2/balance', 'GET');
    if (!is_array($account)) return 0;
    foreach ($account as $wallet) {
        if ($wallet['asset'] === 'USDT') {
            return (float)$wallet['balance'];
        }
    }
    return 0;
}

// 3. Cancelar una orden específica por ID
function cancelarOrdenEspecifica($orderId) {
    global $SYMBOL;
    queryBinance('/fapi/v1/order', 'DELETE', ['symbol' => $SYMBOL, 'orderId' => $orderId]);
}

// 4. Enviar orden de entrada LÍMITE (Modo HEDGE)
function abrirOrdenLimite($side, $qty, $price, $positionSide) {
    global $SYMBOL;
    return queryBinance('/fapi/v1/order', 'POST', [
        'symbol' => $SYMBOL,
        'side' => $side,             
        'type' => 'LIMIT',
        'quantity' => $qty,
        'price' => round($price, 1), 
        'positionSide' => $positionSide, 
        'timeInForce' => 'GTC'
    ]);
}

// 5. Colocar TP dinámico a 125 dólares (Modo HEDGE sin reduceOnly)
function colocarSalidas125($side, $entryPrice, $qty) {
    global $SYMBOL;
    $closeSide = $side === 'LONG' ? 'SELL' : 'BUY';
    $tpPrecio = $side === 'LONG' ? ($entryPrice + 125.0) : ($entryPrice - 125.0);
    
    return queryBinance('/fapi/v1/order', 'POST', [
        'symbol' => $SYMBOL,
        'side' => $closeSide,
        'type' => 'LIMIT',
        'price' => round($tpPrecio, 1),
        'quantity' => $qty,
        'positionSide' => $side, 
        'timeInForce' => 'GTC'
    ]);
}

// 6. HISTORIAL / CANCELADOR DE ÓRDENES ANTIGUAS
function gestionarOrdenesAntiguas() {
    global $SYMBOL;
    $openOrders = queryBinance('/fapi/v1/openOrders', 'GET', ['symbol' => $SYMBOL]);
    
    if (is_array($openOrders) && !isset($openOrders['code'])) {
        $ahoraMiliseconds = round(microtime(true) * 1000);
        foreach ($openOrders as $orden) {
            if (isset($orden['side']) && isset($orden['positionSide']) && 
               (($orden['positionSide'] == 'LONG' && $orden['side'] == 'SELL') || 
                ($orden['positionSide'] == 'SHORT' && $orden['side'] == 'BUY'))) {
                continue;
            }
            
            $tiempoCreado = $orden['time'];
            $diferenciaMinutos = ($ahoraMiliseconds - $tiempoCreado) / 1000 / 60;
            
            if ($diferenciaMinutos >= 2.0 && isset($orden['orderId'])) {
                cancelarOrdenEspecifica($orden['orderId']);
                file_put_contents('orders.log', date('Y-m-d H:i:s') . " - 🗑️ ORDEN CANCELADA POR TIEMPO -> ID: " . $orden['orderId'] . "\n", FILE_APPEND);
            }
        }
    }
}

// --- EJECUCIÓN SÍNCRONA ---
session_start();
queryBinance('/fapi/v1/leverage', 'POST', ['symbol' => $SYMBOL, 'leverage' => $LEVERAGE]);

$est = obtenerEstrategiaData($SYMBOL);
if (!$est) die("Error obteniendo datos de mercado.");

$posActual = obtenerPosicionReal();
gestionarOrdenesAntiguas();

// 🔥 DETECCIÓN AUTOMÁTICA DE CIERRE DE POSICIÓN PARA EL ACUMULADO
$archivoAcumulado = 'acumulado.txt';
if (!file_exists($archivoAcumulado)) file_put_contents($archivoAcumulado, '0.00');

if (!isset($_SESSION['prev_position_side'])) {
    $_SESSION['prev_position_side'] = $posActual['side'];
}

// Si antes teníamos posición (LONG o SHORT) y ahora estamos en SIN POSICION -> Se cerró un trade
if ($_SESSION['prev_position_side'] !== 'SIN POSICION' && $posActual['side'] === 'SIN POSICION') {
    // Consultamos los últimos trades del usuario en Binance para sacar el PNL neto real cerrado
    $trades = queryBinance('/fapi/v1/userTrades', 'GET', ['symbol' => $SYMBOL, 'limit' => 5]);
    if (is_array($trades) && !empty($trades)) {
        // Obtenemos el PNL realizado del último trade de cierre
        $ultimoTrade = end($trades);
        $pnlRealizado = (float)($ultimoTrade['realizedPnl'] ?? 0.00);
        
        if ($pnlRealizado != 0.00) {
            $acumuladoActual = (float)file_get_contents($archivoAcumulado);
            $nuevoAcumulado = $acumuladoActual + $pnlRealizado;
            file_put_contents($archivoAcumulado, number_format($nuevoAcumulado, 2, '.', ''));
            
            file_put_contents('orders.log', date('Y-m-d H:i:s') . " - 💰 TRADE CERRADO AUTOMÁTICAMENTE. PNL: $pnlRealizado USDT. Nuevo Acumulado: $nuevoAcumulado USDT.\n", FILE_APPEND);
        }
    }
}
// Guardamos el estado actual para la siguiente vuelta
$_SESSION['prev_position_side'] = $posActual['side'];

$pnl_acumulado_total = (float)file_get_contents($archivoAcumulado);

// --- LÓGICA DE APERTURA / PROTECCIÓN ---
$pnl_usdt = 0.00;
$pnl_porcentaje = 0.00;

if ($posActual['side'] === 'SIN POSICION') {
    if ($est['signal'] === 'LONG' || $est['signal'] === 'SHORT') {
        $ordenesActivas = queryBinance('/fapi/v1/openOrders', 'GET', ['symbol' => $SYMBOL]);
        $yaExiste = false;
        if (is_array($ordenesActivas) && !isset($ordenesActivas['code'])) {
            foreach ($ordenesActivas as $o) {
                if (isset($o['side']) && isset($o['positionSide']) && 
                   (($o['positionSide'] == 'LONG' && $o['side'] == 'BUY') || 
                    ($o['positionSide'] == 'SHORT' && $o['side'] == 'SELL'))) {
                    $yaExiste = true;
                }
            }
        }
        
        if (!$yaExiste) {
            $balance = obtenerBalance();
            $balance = $balance < 10 ? 50 : $balance; 
            $riesgo = $balance * $RIESGO_PERC;
            $qty = ($riesgo * $LEVERAGE) / $est['price'];
            $qty = round($qty, 3); 
            
            if ($qty > 0.001) {
                $sideOrder = $est['signal'] === 'LONG' ? 'BUY' : 'SELL';
                $posSideTarget = $est['signal']; 
                $resOrder = abrirOrdenLimite($sideOrder, $qty, $est['price'], $posSideTarget);
                
                if (isset($resOrder['orderId'])) {
                    file_put_contents('orders.log', date('Y-m-d H:i:s') . " - ✅ HEDGE LÍMITE CREADA [{$est['signal']}]: $qty BTC @ \${$est['price']}\n", FILE_APPEND);
                }
            }
        }
    }
} else {
    // Calcular PNL en vivo de la posición abierta
    $pnl_usdt = (float)($posActual['pnl'] ?? 0.00);
    if ($pnl_usdt == 0.00 && $posActual['amount'] > 0) {
        if ($posActual['side'] === 'SHORT') {
            $pnl_usdt = $posActual['amount'] * ($posActual['entryPrice'] - $est['price']);
        } else {
            $pnl_usdt = $posActual['amount'] * ($est['price'] - $posActual['entryPrice']);
        }
    }
    
    if ($posActual['entryPrice'] > 0) {
        if ($posActual['side'] === 'SHORT') {
            $pnl_porcentaje = (($posActual['entryPrice'] - $est['price']) / $posActual['entryPrice']) * 100 * $LEVERAGE;
        } else {
            $pnl_porcentaje = (($est['price'] - $posActual['entryPrice']) / $posActual['entryPrice']) * 100 * $LEVERAGE;
        }
    }

    // Colocar el TP si no existe orden de cierre
    $ordenesActivas = queryBinance('/fapi/v1/openOrders', 'GET', ['symbol' => $SYMBOL]);
    $tieneCierreAbierto = false;
    if (is_array($ordenesActivas) && !isset($ordenesActivas['code'])) {
        foreach ($ordenesActivas as $o) {
            if (isset($o['positionSide']) && $o['positionSide'] === $posActual['side']) {
                $closeSideExpected = $posActual['side'] === 'LONG' ? 'SELL' : 'BUY';
                if (isset($o['side']) && $o['side'] === $closeSideExpected) $tieneCierreAbierto = true;
            }
        }
    }
    
    if (!$tieneCierreAbierto) {
        $resTp = colocarSalidas125($posActual['side'], $posActual['entryPrice'], $posActual['amount']);
        file_put_contents('orders.log', date('Y-m-d H:i:s') . " - 🛡️ PROTECCIÓN TP HEDGE 125 ENVIADA: " . json_encode($resTp) . "\n", FILE_APPEND);
    }
}

// ACTUALIZAR EL ARCHIVO JSON PARA OBS OVERLAY
$nuevoEstado = [
    'bot_running'     => true,
    'signal'          => $est['signal'],
    'position'        => $posActual['side'],
    'current_price'   => $est['price'],
    'pnl'             => round($pnl_usdt, 2),
    'pnl_percent'     => round($pnl_porcentaje, 2),
    'pnl_acumulado'   => round($pnl_acumulado_total, 2), 
    'last_update'     => date('H:i:s')
];

file_put_contents('bot-status.json', json_encode($nuevoEstado, JSON_PRETTY_PRINT));
echo json_encode(["status" => "success", "message" => "Análisis ejecutado."]);
?>