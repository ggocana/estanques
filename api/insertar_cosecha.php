<?php
while (ob_get_level() > 0) ob_end_clean();
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit; 
}

include 'db_conn.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'M矇todo no permitido']);
    exit;
}

try {
    $conn->begin_transaction();

    // Datos comunes
    
    $fecha = $_POST['fecha'];
    $id_cliente = (int)$_POST['id_cliente'];
    $producto_tipo = $_POST['producto_tipo'];
    $notas = $_POST['notas'] ?? null;


    $con_factura = $_POST['con_factura'] === 'si';
    $transporte = $_POST['transporte'] ?? null;
    $factura_sat = $_POST['factura_sat'] ?? null;
    $carta_porte = $_POST['carta_porte'] ?? null;
    
    
    $totalGastos = (float)$_POST['totalGastos'];
    $totalKilos = (float)$_POST['totalKilos'];
    $montoTotal = (float)$_POST['montoTotal'];
    

// Insertar header
    $stmt = $conn->prepare("
        INSERT INTO Cosechas (
            fecha_inicio, id_cliente, producto_tipo, notas, kilos_total, monto_total, gasto_total
        ) VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param("sissddd", $fecha, $id_cliente, $producto_tipo, $notas, $totalKilos, $montoTotal, $totalGastos);
    $stmt->execute();
    $id_cosecha = $stmt->insert_id;


    $stmt_update = $conn->prepare("UPDATE Cosechas SET con_factura= ?, transporte = ?, factura_sat = ?, carta_porte = ? WHERE id_cosecha = ?");
    $stmt_update->bind_param("ssssi", $con_factura, $transporte, $factura_sat, $carta_porte, $id_cosecha);
    $stmt_update->execute();


    // Fotos
    $fotos_rutas = [];
    $ciclo_folder = $id_ciclo ? "ciclos/{$id_ciclo}" : "general_" . date('Y-m-d');
    $carpeta = "images/{$ciclo_folder}/cosechas/{$id_cosecha}/";
    if (!is_dir($carpeta)) mkdir($carpeta, 0755, true);

    if (isset($_FILES['fotos']) && is_array($_FILES['fotos']['name'])) {
        $files = $_FILES['fotos'];
        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $ext = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
                $fecha_arch = date('Y-m-d_H-i-s');
                $nombre = "cos_{$fecha_arch}_{$id_cosecha}_{$i}.{$ext}";
                $ruta = $carpeta . $nombre;
                $ruta_rel = "cosechas/{$id_cosecha}/{$nombre}";
                if (move_uploaded_file($files['tmp_name'][$i], $ruta)) {
                    $fotos_rutas[] = $ruta_rel;
                }
            }
        }
    }

    if (!empty($fotos_rutas)) {
        $fotos_json = json_encode($fotos_rutas);
        $stmt_fotos = $conn->prepare("UPDATE Cosechas SET fotos_rutas = ? WHERE id_cosecha = ?");
        $stmt_fotos->bind_param("si", $fotos_json, $id_cosecha);
        $stmt_fotos->execute();
    }



// Clasificación
    $clasificacion = json_decode($_POST['clasificacion_json'] ?? '[]', true);
    if (!empty($clasificacion)) {
        $stmt_clasif = $conn->prepare("
            INSERT INTO Cosechas_Clasificacion (id_cosecha, categoria, min_gramos, max_gramos, precio_unitario, kilos)
            VALUES (?, ?, ?, ?, ?, ?)
        ");





// Primero calculamos totalsPorCat desde ciclos_json
        $ciclos = json_decode($_POST['ciclos_json'] ?? '[]', true);
        $totalsPorCat = [];
        foreach ($ciclos as $ciclo) {
            foreach ($ciclo['kilosPorCategoria'] ?? [] as $cat => $kilos) {
                $totalsPorCat[$cat] = ($totalsPorCat[$cat] ?? 0) + $kilos;
            }
        }




        foreach ($clasificacion as $c) {
            $cat = $c['categoria'];
            $kilosCat = $totalsPorCat[$cat] ?? 0;
            $stmt_clasif->bind_param(
                "isiddi",
                $id_cosecha,
                $cat,
                $c['min_gramos'],
                $c['max_gramos'],
                $c['precio'],
                $kilosCat
            );
            $stmt_clasif->execute();
        }


/*
        foreach ($clasificacion as $c) {
            $stmt_clasif->bind_param("isidd", $id_cosecha, $c['categoria'], $c['min_gramos'], $c['max_gramos'], $c['precio']);
            $stmt_clasif->execute();
        }
*/

    }



// Ciclos involucrados
    $ciclos = json_decode($_POST['ciclos_json'] ?? '[]', true);
    if (!empty($ciclos)) {
        $stmt_det = $conn->prepare("
            INSERT INTO Cosechas_Detalle (id_cosecha, id_ciclo, kilos_cosechados)
            VALUES (?, ?, ?)
        ");
        foreach ($ciclos as $ciclo) {
            $kilos = array_sum($ciclo['kilosPorCategoria']);
            $stmt_det->bind_param("iid", $id_cosecha, $ciclo['id_ciclo'],  $kilos);
            $stmt_det->execute();
        }
    }


// Gastos   
    $gastos = json_decode($_POST['gastos_json'] ?? '[]', true);
    if (!empty($gastos)) {
        $stmt_gasto = $conn->prepare("
            INSERT INTO Cosechas_Gastos (id_cosecha, concepto, unidad, cantidad, importe_unitario, total)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        foreach ($gastos as $g) {
            $total = $g['cantidad'] * $g['importeUnitario'];
            $stmt_gasto->bind_param("sssddd", $id_cosecha, $g['concepto'], $g['unidad'], $g['cantidad'], $g['importeUnitario'], $total);
            $stmt_gasto->execute();
        }
    }


    $conn->commit();
    echo json_encode(['success' => true, 'id_cosecha' => $id_cosecha]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$conn->close();
?>