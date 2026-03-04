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
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

try {
    $conn->begin_transaction();

    // Datos comunes
    $con_factura = $_POST['con_factura'] === 'si';
    $producto_tipo = $_POST['producto_tipo'];
    $id_cliente = (int)$_POST['id_cliente'];
    $fecha = $_POST['fecha'];
    $notas = $_POST['notas'] ?? null;






    // Insertar header
    $stmt = $conn->prepare("
        INSERT INTO Cosechas (
            fecha_inicio, tipo, id_cliente, estado, notas
        ) VALUES (?, ?, ?, 'completada', ?)
    ");
    $tipo = $con_factura ? 'grande' : 'pequena';
    $stmt->bind_param("ssis", $fecha, $tipo, $id_cliente, $notas);
    $stmt->execute();
    $id_cosecha = $stmt->insert_id;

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

    if (!$con_factura) {
        // Cosecha pequeña
        $kilos = (float)$_POST['kilos'];
        $precio = (float)$_POST['precio_unitario'];
        $cierre = (int)$_POST['cierre'];

        $stmt_peq = $conn->prepare("
            INSERT INTO Cosechas_Detalle (id_cosecha, id_ciclo, id_estanque, kilos_cosechados, cerrado)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt_peq->bind_param("iiidi", $id_cosecha, $id_ciclo, $id_estanque, $kilos, $cierre);
        $stmt_peq->execute();

        if ($cierre && $id_ciclo) {
            $stmt_cierre = $conn->prepare("UPDATE Ciclos SET estado = 'cerrado', fecha_cosecha = NOW() WHERE id_ciclo = ?");
            $stmt_cierre->bind_param("i", $id_ciclo);
            $stmt_cierre->execute();
        }
    } else {
        // Cosecha grande
        $transporte = $_POST['transporte'] ?? null;
        $factura_sat = $_POST['factura_sat'] ?? null;
        $carta_porte = $_POST['carta_porte'] ?? null;

        $stmt_update = $conn->prepare("UPDATE Cosechas SET transporte = ?, factura_sat = ?, carta_porte = ? WHERE id_cosecha = ?");
        $stmt_update->bind_param("sssi", $transporte, $factura_sat, $carta_porte, $id_cosecha);
        $stmt_update->execute();

// Clasificación
        $clasificacion = json_decode($_POST['clasificacion_json'] ?? '[]', true);
        if (!empty($clasificacion)) {
            $stmt_clasif = $conn->prepare("
                INSERT INTO Cosechas_Clasificacion (id_cosecha, categoria, min_gramos, max_gramos, precio_unitario)
                VALUES (?, ?, ?, ?, ?)
            ");
            foreach ($clasificacion as $c) {
                $stmt_clasif->bind_param("isidd", $id_cosecha, $c['categoria'], $c['min_gramos'], $c['max_gramos'], $c['precio']);
                $stmt_clasif->execute();
            }
        }

// Ciclos involucrados
        $ciclos = json_decode($_POST['ciclos_json'] ?? '[]', true);
        if (!empty($ciclos)) {
            $stmt_det = $conn->prepare("
                INSERT INTO Cosechas_Detalle (id_cosecha, id_ciclo, id_estanque, kilos_cosechados, cerrado, secado)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            foreach ($ciclos as $ciclo) {
                $kilos = array_sum($ciclo['kilosPorCategoria']);
                $cerrar = $ciclo['cerrarCiclo'];
                $secar = $ciclo['secarEstanque'];
                $stmt_det->bind_param("iiidii", $id_cosecha, $ciclo['id_ciclo'], $ciclo['id_estanque'], $kilos, $cerrar, $secar);
                $stmt_det->execute();

                if ($cerrar && $ciclo['id_ciclo']) {
                    $stmt_cierre = $conn->prepare("UPDATE Ciclos SET estado = 'cerrado', fecha_cosecha = NOW() WHERE id_ciclo = ?");
                    $stmt_cierre->bind_param("i", $ciclo['id_ciclo']);
                    $stmt_cierre->execute();
                }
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
    }

    $conn->commit();
    echo json_encode(['success' => true, 'id_cosecha' => $id_cosecha]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$conn->close();
?>