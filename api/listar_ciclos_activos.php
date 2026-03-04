<?php
header('Content-Type: text/html; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');
include 'db_conn.php';


$result = $conn->query("
    SELECT 
        c.id_ciclo,
        c.nombre_ciclo,
        e.numero_estanque,
        c.fecha_siembra,
        c.cantidad_organismos_sembrados,
        c.talla_organismos_sembrados,
        c.estado,
        c.origen_organismos,
        p.nombre_corto AS proveedor_nombre
    FROM Ciclos c
    JOIN Estanques e ON c.id_estanque = e.id_estanque
    LEFT JOIN Proveedores p ON c.id_proveedor = p.id_proveedor
    WHERE c.estado = 'activo'
    ORDER BY c.fecha_siembra DESC
");

if (!$result) {
    echo json_encode(['success' => false, 'error' => $conn->error]);
    exit;
}

$ciclos = [];
while ($row = $result->fetch_assoc()) {
    $ciclos[] = $row;
}

echo json_encode($ciclos);

$conn->close();
?>