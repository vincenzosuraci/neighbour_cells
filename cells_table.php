<?php

// --- 1. Funzione per leggere tutti i file JSON ricorsivamente ---
function readAllJsonFiles($dir) {
    $allData = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    foreach ($iterator as $file) {
        if ($file->isFile() && pathinfo($file, PATHINFO_EXTENSION) === 'json') {
            $jsonContent = file_get_contents($file->getPathname());
            $data = json_decode($jsonContent, true);
            if ($data !== null) {
                $allData = $allData + $data;
            }
        }
    }
    return $allData;
}

function getSystemName() {
    return ucfirst(basename(dirname(__DIR__, 1)));
}

// --- 2. Leggi dati ---
$dataDir = 'cells_data';
$data = readAllJsonFiles($dataDir);
if ($data === null) {
    die("Errore nel parsing del JSON.");
}

// --- Mapping RFCN → speed/band/operator ---
$rfcns_info = [
    "6300" => ["speed" => "Fino a 100 Mbps", "band" => "B20 (800 MHz)", "operator" => "TIM"],
    "1350" => ["speed" => "Fino a 200 Mbps", "band" => "B3 (1800 MHz)", "operator" => "TIM"],
    "275"  => ["speed" => "Fino a 150 Mbps", "band" => "B1 (2100 MHz)", "operator" => "TIM"],
    "3175" => ["speed" => "Fino a 150 Mbps", "band" => "B7 (2600 MHz)", "operator" => "TIM"],
    "6400" => ["speed" => "Fino a 100 Mbps", "band" => "B20 (800 MHz)", "operator" => "Vodafone"],
    "1850" => ["speed" => "Fino a 200 Mbps", "band" => "B3 (1800 MHz)", "operator" => "Vodafone"],
    "525"  => ["speed" => "Fino a 150 Mbps", "band" => "B1 (2100 MHz)", "operator" => "Vodafone"],
    "3025" => ["speed" => "Fino a 150 Mbps", "band" => "B7 (2600 MHz)", "operator" => "Vodafone"],
    "6200" => ["speed" => "Fino a 100 Mbps", "band" => "B20 (800 MHz)", "operator" => "WindTre"],
    "1650" => ["speed" => "Fino a 200 Mbps", "band" => "B3 (1800 MHz)", "operator" => "WindTre"],
    "100"  => ["speed" => "Fino a 200 Mbps", "band" => "B1 (2100 MHz)", "operator" => "WindTre"],
    "3350" => ["speed" => "Fino a 200 Mbps", "band" => "B7 (2600 MHz)", "operator" => "WindTre"],
    "1500" => ["speed" => "Fino a 100 Mbps", "band" => "B3 (1800 MHz)", "operator" => "Iliad"],
    "400"  => ["speed" => "Fino a 100 Mbps", "band" => "B1 (2100 MHz)", "operator" => "Iliad"],
    "2900" => ["speed" => "Fino a 100 Mbps", "band" => "B7 (2600 MHz)", "operator" => "Iliad"]
];

// --- 1. Determina intervallo temporale ---
$timestamps = array_keys($data);
sort($timestamps);
$first = DateTime::createFromFormat('YmdHis', reset($timestamps));
$last  = DateTime::createFromFormat('YmdHis', end($timestamps));
$interval = $first->diff($last);

if ($interval->days < 1) {
    $grouping = 'hour';
} elseif ($interval->days < 31) {
    $grouping = 'day';
} else {
    $grouping = 'month';
}

// --- 2. Raggruppa i dati ---
$periodicData = [];
$rfcns = [];

foreach ($data as $ts => $cells) {
    $dt = DateTime::createFromFormat('YmdHis', $ts);

    if ($grouping === 'hour') {
        $periodKey = $dt->format('d/m/Y H');
    } elseif ($grouping === 'day') {
        $periodKey = $dt->format('d/m/Y');
    } else {
        $periodKey = $dt->format('m/Y');
    }

    if (!isset($periodicData[$periodKey])) {
        $periodicData[$periodKey] = [];
    }

    foreach ($cells as $cell) {
        $id = $cell['PhyCellID'];

        if (!isset($rfcns[$id])) {
            $rfcns[$id] = [];
        }
        $rfcns[$id][] = $cell['RFCN'];

        if (!isset($periodicData[$periodKey][$id])) {
            $periodicData[$periodKey][$id] = [
                'Carrier' => $cell['Carrier'],
                'RSRP_sum' => 0,
                'RSRQ_sum' => 0,
                'count' => 0
            ];
        }
        $periodicData[$periodKey][$id]['RSRP_sum'] += $cell['RSRP'];
        $periodicData[$periodKey][$id]['RSRQ_sum'] += $cell['RSRQ'];
        $periodicData[$periodKey][$id]['count']++;
    }
}

$periods = array_keys($periodicData);
sort($periods);

// --- 3. Elenco PhyCellID unici ---
$phyCellIDs = [];
foreach ($periodicData as $cells) {
    foreach ($cells as $id => $values) {
        $phyCellIDs[$id] = 0;
    }
}
$phyCellIDs = array_keys($phyCellIDs);
sort($phyCellIDs);

// --- 4. RFCN più frequente ---
$rfcns_most_common = [];
foreach ($rfcns as $id => $list) {
    $counts = array_count_values($list);
    arsort($counts);
    $rfcns_most_common[$id] = array_key_first($counts);
}

// --- 5. Prepara dati per tabella ---
$presenceCount = array_fill_keys($phyCellIDs, 0);
$totalPeriods = count($periods);
$tableData = [];

foreach ($phyCellIDs as $phyID) {
    $RFCN = $rfcns_most_common[$phyID] ?? '-';
    $info = $rfcns_info[$RFCN] ?? ["speed" => "-", "band" => "-", "operator" => "-"];

    $row = [
        'PhyCellID' => $phyID,
        'RFCN' => $RFCN,
        'Velocità' => $info['speed'],
        'Banda' => $info['band'],
        'Operatore' => $info['operator'],
        'cells' => [],
        'RSRP_sum_total' => 0,
        'RSRQ_sum_total' => 0,
        'count_total' => 0
    ];

    foreach ($periods as $period) {
        if (isset($periodicData[$period][$phyID])) {
            $presenceCount[$phyID]++;
            $c = $periodicData[$period][$phyID];
            $avgRSRP = $c['RSRP_sum'] / $c['count'];
            $avgRSRQ = $c['RSRQ_sum'] / $c['count'];

            $row['RSRP_sum_total'] += $c['RSRP_sum'];
            $row['RSRQ_sum_total'] += $c['RSRQ_sum'];
            $row['count_total'] += $c['count'];

            if ($c['Carrier'] == 1) {
                $color = '#FF9999';
            } elseif ($c['Carrier'] > 1) {
                $color = '#FFFF99';
            } else {
                $color = '#99CCFF';
            }

            $content = 'RSRP: ' . number_format($avgRSRP, 1) . '<br>RSRQ: ' . number_format($avgRSRQ, 1);
            $row['cells'][] = ['color' => $color, 'content' => $content];
        } else {
            $row['cells'][] = ['color' => '', 'content' => ''];
        }
    }

    $row['percent'] = ($presenceCount[$phyID] / $totalPeriods) * 100;
    $row['RSRP_avg_total'] = $row['count_total'] > 0 ? $row['RSRP_sum_total'] / $row['count_total'] : null;
    $row['RSRQ_avg_total'] = $row['count_total'] > 0 ? $row['RSRQ_sum_total'] / $row['count_total'] : null;

    $tableData[] = $row;
}

// --- 6. Ordina per presenza decrescente ---
usort($tableData, fn($a, $b) => $b['percent'] <=> $a['percent']);

echo '<title>Celle - ' . getSystemName() . '</title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>📶</text></svg>">';

// --- 7. Stile tabella ---
echo '<style>
table { border-collapse: collapse; width: 100%; font-family: Arial, sans-serif; margin-top: 20px; }
th, td { border: 2px solid #444; padding: 6px; text-align: center; font-size: 14px; }
th { background-color: #ddd; cursor: pointer; }
tr:nth-child(even) { background-color: #f9f9f9; }
td small { font-size: 11px; display: block; }
td { min-width: 70px; }
</style>';

// --- 8. Stampa tabella ---
echo '<table id="cellsTable">';
echo '<thead>';
echo '<tr>
        <th onclick="sortTable(0)">PhyCellID</th>
        <th onclick="sortTable(1)">RFCN</th>
        <th onclick="sortTable(2)">Presenza %</th>
        <th onclick="sortTable(3)">Media RSRP</th>
        <th onclick="sortTable(4)">Media RSRQ</th>
        <th onclick="sortTable(5)">Velocità</th>
        <th onclick="sortTable(6)">Banda</th>
        <th onclick="sortTable(7)">Operatore</th>';

$colIndex = 8;
foreach ($periods as $period) {
    echo '<th onclick="sortTable(' . $colIndex++ . ')">' . $period . '</th>';
}
echo '</tr>';
echo '</thead>';

echo '</tbody>';
foreach ($tableData as $row) {
    echo '<tr>';
    echo '<td>' . $row['PhyCellID'] . '</td>';
    echo '<td>' . $row['RFCN'] . '</td>';
    echo '<td>' . number_format($row['percent'], 1) . '%</td>';
    echo '<td>' . ($row['RSRP_avg_total'] !== null ? number_format($row['RSRP_avg_total'], 1) : '-') . '</td>';
    echo '<td>' . ($row['RSRQ_avg_total'] !== null ? number_format($row['RSRQ_avg_total'], 1) : '-') . '</td>';
    echo '<td>' . $row['Velocità'] . '</td>';
    echo '<td>' . $row['Banda'] . '</td>';
    echo '<td>' . $row['Operatore'] . '</td>';
    foreach ($row['cells'] as $cell) {
        if ($cell['color']) {
            echo '<td style="background-color:' . $cell['color'] . '"><small>' . $cell['content'] . '</small></td>';
        } else {
            echo '<td>&nbsp;</td>';
        }
    }
    echo '</tr>';
}
echo '</tbody>';
echo '<tfoot>';
echo '</tfoot>';
echo '</table>';

echo '<small><i>Ultimo aggiornamento: ' . date('d/m/Y H:i:s') . '</i></small>';

// --- 9. Script JS ordinamento con indicatore ---
echo <<<HTML
<script>
function sortTable(n, remember=true) {
  var table = document.getElementById("cellsTable");
  var rows = Array.from(table.tBodies[0].rows); // usa tbody
  var asc = table.getAttribute("data-sort-col") == n && table.getAttribute("data-sort-order") == "asc" ? false : true;

  rows.sort(function(a, b) {
    var A = a.cells[n].innerText.trim().replace('%','');
    var B = b.cells[n].innerText.trim().replace('%','');

    var numA = parseFloat(A);
    var numB = parseFloat(B);
    if (!isNaN(numA) && !isNaN(numB)) {
      return asc ? numA - numB : numB - numA;
    }
    return asc ? A.localeCompare(B) : B.localeCompare(A);
  });

  rows.forEach(row => table.tBodies[0].appendChild(row));
  table.setAttribute("data-sort-col", n);
  table.setAttribute("data-sort-order", asc ? "asc" : "desc");

  // Aggiorna le frecce sugli header
  Array.from(table.tHead.rows[0].cells).forEach((th, index) => {
    if(index === n){
      th.innerHTML = th.innerText.replace(/[\u25B2\u25BC]/g,'') + (asc ? ' ▲' : ' ▼');
    } else {
      th.innerHTML = th.innerText.replace(/[\u25B2\u25BC]/g,'');
    }
  });

  // Salva ordinamento in localStorage
  if(remember) {
    localStorage.setItem('cellsTableSortCol', n);
    localStorage.setItem('cellsTableSortOrder', asc ? 'asc' : 'desc');
  }
}

// --- Ripristina ordinamento precedente al caricamento ---
window.addEventListener('DOMContentLoaded', () => {
  var col = localStorage.getItem('cellsTableSortCol');
  var order = localStorage.getItem('cellsTableSortOrder');
  if(col !== null && order !== null) {
    col = parseInt(col);
    // Forza l'ordinamento usando l'ordine salvato
    sortTable(col, false);
    // Se l'ordine salvato è discendente ma sortTable l'ha invertito, richiama ancora una volta
    var table = document.getElementById("cellsTable");
    if(table.getAttribute("data-sort-order") !== order) {
      sortTable(col, false);
    }
  }
});

// --- Aggiornamento automatico ogni 2 minuti ---
setTimeout(() => {
  location.reload();
}, 120000); // 120000 ms = 2 minuti
</script>
HTML;
