<?php
// Limpiar buffers y headers obligatorios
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

// 1. Recibir datos básicos de FormData
$id_estanque = (int) $_POST['id_estanque'];
$id_ciclo = isset($_POST['id_ciclo']) ? (int) $_POST['id_ciclo'] : null;
$fecha_medicion = $_POST['fecha_medicion'];
$id_usuario = (int) $_POST['id_usuario'];
$id_variable = (int) $_POST['id_variable'];
$tipo_dato = $_POST['tipo_dato'];
$valor = $_POST['valor'];
$notas = $_POST['notas'];

// Convertir valor según tipo_dato
$valor_decimal = $valor_integer = $valor_text = $valor_boolean = null;

switch ($tipo_dato) {
    case 'decimal':
        $valor_decimal = (float) $valor;
        break;
    case 'integer':
        $valor_integer = (int) $valor;
        break;
    case 'text':
        $valor_text = (string) $valor;
        break;
    case 'boolean':
        $valor_boolean = (bool) $valor;
        break;
    default:
        echo json_encode(['success' => false, 'error' => 'Tipo de dato inválido']);
        exit;
}

$conn->begin_transaction();

try {
    // 2. Insertar movimiento
    $stmt = $conn->prepare("
        INSERT INTO Movimientos (
            id_estanque, id_ciclo, fecha_medicion, id_usuario, id_variable,
            valor_decimal, valor_integer, valor_text, valor_boolean, notas
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "iisiiddsss",
        $id_estanque,
        $id_ciclo,
        $fecha_medicion,
        $id_usuario,
        $id_variable,
        $valor_decimal,
        $valor_integer,
        $valor_text,
        $valor_boolean,
        $notas
    );

    $stmt->execute();
    $id_movimiento = $stmt->insert_id;

    // 3. Procesar múltiples archivos y guardarlos en carpeta por ciclo
    $fotos_rutas = [];

    // Carpeta base por ciclo (o general si no hay ciclo)
    if ($id_ciclo) {
        // Preferimos usar nombre_ciclo si lo tienes disponible
        $nombre_ciclo = null;
        if ($id_ciclo) {
            $stmt_ciclo = $conn->prepare("SELECT nombre_ciclo FROM Ciclos WHERE id_ciclo = ?");
            $stmt_ciclo->bind_param("i", $id_ciclo);
            $stmt_ciclo->execute();
            $result = $stmt_ciclo->get_result();
            if ($row = $result->fetch_assoc()) {
                $nombre_ciclo = $row['nombre_ciclo'];
            }
            $stmt_ciclo->close();
        }

        $ciclo_folder = $nombre_ciclo ? $nombre_ciclo : "ciclo_{$id_ciclo}";
    } else {
        $ciclo_folder = "general_" . date('Y-m-d');
    }

    // Subcarpeta por tipo de captura y movimiento
    $subcarpeta = "variables/{$id_movimiento}/";
    $carpeta = "images/ciclos/{$ciclo_folder}/{$subcarpeta}";

    if (!is_dir($carpeta)) {
        mkdir($carpeta, 0755, true);
    }

    if (isset($_FILES['fotos']) && is_array($_FILES['fotos']['name'])) {
        $files = $_FILES['fotos'];
        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $ext = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
                $fecha = date('Y-m-d_H-i-s');
                $nombre_archivo = "var_{$fecha}_{$id_movimiento}_{$i}.{$ext}";
                $ruta_absoluta = $carpeta . $nombre_archivo;
                $ruta_relativa = "{$subcarpeta}{$nombre_archivo}"; // para guardar en BD

                if (move_uploaded_file($files['tmp_name'][$i], $ruta_absoluta)) {
                    $fotos_rutas[] = $ruta_relativa;
                }
            }
        }
    }

    // 4. Guardar rutas como JSON en BD
    if (!empty($fotos_rutas)) {
        $fotos_json = json_encode($fotos_rutas);
        $stmt2 = $conn->prepare("UPDATE Movimientos SET fotos_rutas = ? WHERE id_movimiento = ?");
        $stmt2->bind_param("si", $fotos_json, $id_movimiento);
        $stmt2->execute();
    }

    $conn->commit();
    echo json_encode(['success' => true, 'id_movimiento' => $id_movimiento]);
} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$stmt->close();
$conn->close();
?>