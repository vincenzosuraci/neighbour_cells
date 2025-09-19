<?php

// ora
$now = time();

// anno
$Y = date('Y', $now);
$m = date('m', $now);
$d = date('d', $now);

// directory dei dati
$cells_data_dir = __DIR__ . DIRECTORY_SEPARATOR . 'cells_data';
if ( !is_dir($cells_data_dir) ) { mkdir($cells_data_dir); }

// directory dell'anno
$year_dir = $cells_data_dir . DIRECTORY_SEPARATOR . $Y;
if ( !is_dir($year_dir) ) { mkdir($year_dir); }

// directory del mese
$month_dir = $year_dir . DIRECTORY_SEPARATOR . $m;
if ( !is_dir($month_dir) ) { mkdir($month_dir); }

// percorso del file dove salvare i dati
$filename = $month_dir . DIRECTORY_SEPARATOR . $d . '.json';

// Legge il payload JSON inviato con POST
$input = file_get_contents('php://input');

if (!$input) {
    http_response_code(400);
    echo json_encode(['error' => 'No input received']);
    exit;
}

// Decodifica il JSON
$data = json_decode($input, true);
if ($data === null) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON']);
    exit;
}

// Carica i dati esistenti dal file, se esistono
if (file_exists($filename)) {
    $existingData = json_decode(file_get_contents($filename), true);
    if (!is_array($existingData)) {
        $existingData = [];
    }
} else {
    $existingData = [];
}

// Aggiunge il nuovo payload come elemento dell'array
$existingData[date('YmdHis', $now)] = $data;

// Salva di nuovo sul file JSON
if (file_put_contents($filename, json_encode($existingData, JSON_PRETTY_PRINT))) {
    http_response_code(200);
    echo json_encode(['status' => 'ok']);
} else {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to write file']);
}