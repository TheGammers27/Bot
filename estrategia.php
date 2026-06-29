<?php
// Funciones de cálculo matemático para indicadores básicos

function calcularEMA($precios, $periodo) {
    $n = count($precios);
    if ($n < $periodo) return 0;
    
    $k = 2 / ($periodo + 1);
    $ema = array_sum(array_slice($precios, 0, $periodo)) / $periodo;
    
    for ($i = $periodo; $i < $n; $i++) {
        $ema = ($precios[$i] * $k) + ($ema * (1 - $k));
    }
    return $ema;
}

function calcularRSI($precios, $periodo = 14) {
    $n = count($precios);
    if ($n <= $periodo) return 50;
    
    $ganancias = [];
    $perdidas = [];
    
    for ($i = 1; $i < $n; $i++) {
        $diff = $precios[$i] - $precios[$i - 1];
        $ganancias[] = $diff > 0 ? $diff : 0;
        $perdidas[] = $diff < 0 ? abs($diff) : 0;
    }
    
    $avgGain = array_sum(array_slice($ganancias, 0, $periodo)) / $periodo;
    $avgLoss = array_sum(array_slice($perdidas, 0, $periodo)) / $periodo;
    
    for ($i = $periodo; $i < count($ganancias); $i++) {
        $avgGain = (($avgGain * ($periodo - 1)) + $ganancias[$i]) / $periodo;
        $avgLoss = (($avgLoss * ($periodo - 1)) + $perdidas[$i]) / $periodo;
    }
    
    if ($avgLoss == 0) return 100;
    $rs = $avgGain / $avgLoss;
    return 100 - (100 / (1 + $rs));
}

function calcularATR($velas, $periodo = 14) {
    $n = count($velas);
    if ($n <= $periodo) return 0;
    
    $trArr = [];
    for ($i = 1; $i < $n; $i++) {
        $h = $velas[$i]['high'];
        $l = $velas[$i]['low'];
        $pc = $velas[$i-1]['close'];
        
        $tr = max($h - $l, abs($h - $pc), abs($l - $pc));
        $trArr[] = $tr;
    }
    
    $atr = array_sum(array_slice($trArr, 0, $periodo)) / $periodo;
    for ($i = $periodo; $i < count($trArr); $i++) {
        $atr = (($atr * ($periodo - 1)) + $trArr[$i]) / $periodo;
    }
    return $atr;
}

function calcularADX($velas, $periodo = 14) {
    $n = count($velas);
    if ($n <= $periodo * 2) return 20; 
    
    $plusDM = [];
    $minusDM = [];
    $trArr = [];
    
    for ($i = 1; $i < $n; $i++) {
        $h = $velas[$i]['high'];
        $l = $velas[$i]['low'];
        $ph = $velas[$i-1]['high'];
        $pl = $velas[$i-1]['low'];
        $pc = $velas[$i-1]['close'];
        
        $tr = max($h - $l, abs($h - $pc), abs($l - $pc));
        $trArr[] = $tr;
        
        $upMove = $h - $ph;
        $downMove = $pl - $l;
        
        $plusDM[] = ($upMove > $downMove && $upMove > 0) ? $upMove : 0;
        $minusDM[] = ($downMove > $upMove && $downMove > 0) ? $downMove : 0;
    }
    
    $trSmoothed = array_sum(array_slice($trArr, 0, $periodo));
    $plusDMSmoothed = array_sum(array_slice($plusDM, 0, $periodo));
    $minusDMSmoothed = array_sum(array_slice($minusDM, 0, $periodo));
    
    $dxArr = [];
    
    for ($i = $periodo; $i < count($trArr); $i++) {
        $trSmoothed = $trSmoothed - ($trSmoothed / $periodo) + $trArr[$i];
        $plusDMSmoothed = $plusDMSmoothed - ($plusDMSmoothed / $periodo) + $plusDM[$i];
        $minusDMSmoothed = $minusDMSmoothed - ($minusDMSmoothed / $periodo) + $minusDM[$i];
        
        $diPlus = $trSmoothed > 0 ? ($plusDMSmoothed / $trSmoothed) * 100 : 0;
        $diMinus = $trSmoothed > 0 ? ($minusDMSmoothed / $trSmoothed) * 100 : 0;
        
        $sum = $diPlus + $diMinus;
        $diff = abs($diPlus - $diMinus);
        $dxArr[] = $sum > 0 ? ($diff / $sum) * 100 : 0;
    }
    
    $adx = array_sum(array_slice($dxArr, 0, $periodo)) / $periodo;
    for ($i = $periodo; $i < count($dxArr); $i++) {
        $adx = (($adx * ($periodo - 1)) + $dxArr[$i]) / $periodo;
    }
    
    return $adx;
}

// ESTRATEGIA ALTA EFECTIVIDAD RECALIBRADA
function obtenerEstrategiaData($symbol, $interval = '5m') {
    $url = "https://fapi.binance.com/fapi/v1/klines?symbol={$symbol}&interval={$interval}&limit=250";
    $res = @file_get_contents($url);
    if (!$res) return null;
    
    $data = json_decode($res, true);
    $closes = [];
    $velas = [];
    
    foreach ($data as $k) {
        $closes[] = (float)$k[4];
        $velas[] = [
            'open'  => (float)$k[1],
            'high'  => (float)$k[2],
            'low'   => (float)$k[3],
            'close' => (float)$k[4]
        ];
    }
    
    $ema9   = calcularEMA($closes, 9);
    $ema21  = calcularEMA($closes, 21);
    $ema200 = calcularEMA($closes, 200); 
    $rsi    = calcularRSI($closes, 14);
    $atr    = calcularATR($velas, 14);
    $adx    = calcularADX($velas, 14);
    
    $precio_actual = end($closes);
    $signal = "NEUTRAL";
    
    // ⚡ FILTRO MODERADO DE VOLATILIDAD (Mercado activo y tradeable)
    if ($adx > 18) {
        
        // 📈 CONDICIONES GANADORAS PARA LONG
        // Tendencia alcista macro (Precio > EMA200) + Impulso rápido (EMA9 > EMA21) + RSI sano con fuerza de compra (>50 y sin llegar a sobrecompra extrema)
        if ($precio_actual > $ema200 && $ema9 > $ema21 && $rsi > 50 && $rsi < 70) {
            $signal = "LONG";
        }
        
        // 📉 CONDICIONES GANADORAS PARA SHORT
        // Tendencia bajista macro (Precio < EMA200) + Impulso rápido (EMA9 < EMA21) + RSI confirmando presión de venta (<50 y con margen de caída)
        elseif ($precio_actual < $ema200 && $ema9 < $ema21 && $rsi < 50 && $rsi > 30) {
            $signal = "SHORT";
        }
    }
    
    return [
        'signal' => $signal,
        'price'  => $precio_actual,
        'ema9'   => $ema9,
        'ema21'  => $ema21,
        'rsi'    => $rsi,
        'adx'    => $adx,
        'atr'    => $atr
    ];
}
?>