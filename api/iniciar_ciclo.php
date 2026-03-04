<?php
// Limpiar cualquier salida accidental
while (ob_get_level() > 0) ob_end_clean();

// Mostrar TODOS los errores PHP
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

include 'db_conn.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método no permitido']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);

if (!$data) {
    echo json_encode(['success' => false, 'error' => 'JSON inválido o vacío']);
    exit;
}

// Log para debug (verás esto en error_log del servidor)
error_log("Datos recibidos en iniciar_ciclo.php: " . print_r($data, true));

// Campos obligatorios
if (!isset(
    $data['id_estanque'],
    $data['fecha_siembra'],
    $data['cantidad_organismos_sembrados'],
    $data['talla_organismos_sembrados'],
    $data['origen_organismos']
)) {
    echo json_encode(['success' => false, 'error' => 'Faltan campos requeridos']);
    exit;
}

// Conversión segura
$id_estanque     = (int) $data['id_estanque'];
$fecha_siembra   = $data['fecha_siembra'];
$cantidad_organismos_sembrados = (int) $data['cantidad_organismos_sembrados'];
$talla_organismos_sembrados = (float) $data['talla_organismos_sembrados'];
$origen_organismos = $data['origen_organismos'];
$notas           = $data['notas'] ?? null;
$id_proveedor    = isset($data['id_proveedor']) && $origen_organismos === 'comprado' ? (int)$data['id_proveedor'] : null;
$estado          = 'activo';

// Generar nombre_ciclo (como acordamos)
$numero_estanque = $conn->query("SELECT numero_estanque FROM Estanques WHERE id_estanque = $id_estanque")->fetch_assoc()['numero_estanque'] ?? 'XX';
$fechaObj = new DateTime($fecha_siembra);
$mesCorto = strtolower($fechaObj->format('M')); // feb, mar, etc.
$añoCompleto = $fechaObj->format('Y');
$nombre_ciclo = "{$numero_estanque}-{$mesCorto}{$añoCompleto}";

$conn->begin_transaction();

try {
    $stmt = $conn->prepare("
        INSERT INTO Ciclos (
            id_estanque, nombre_ciclo, fecha_siembra, cantidad_organismos_sembrados,
            talla_organismos_sembrados, origen_organismos, notas, estado, id_proveedor
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        "issidsssi",
        $id_estanque, $nombre_ciclo, $fecha_siembra, $cantidad_organismos_sembrados,
        $talla_organismos_sembrados, $origen_organismos, $notas, $estado, $id_proveedor
    );

    $stmt->execute();
    $id_ciclo = $stmt->insert_id;

    $stmt2 = $conn->prepare("UPDATE Estanques SET id_ciclo = ? WHERE id_estanque = ?");
    $stmt2->bind_param("ii", $id_ciclo, $id_estanque);
    $stmt2->execute();

    $conn->commit();

    echo json_encode([
        'success' => true,
        'id_ciclo' => $id_ciclo,
        'nombre_ciclo' => $nombre_ciclo
    ]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$stmt->close();
$stmt2->close();
$conn->close();
?>