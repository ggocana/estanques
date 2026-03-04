<?php
header('Content-Type: text/html; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');
include 'db_conn.php';

$result = $conn->query("
    SELECT id_proveedor, nombre_corto, contacto_nombre, telefono 
    FROM Proveedores 
    WHERE tipo_proveedor = 'alevines'
    ORDER BY nombre_corto ASC
");

if (!$result) {
    echo json_encode([]);
    exit;
}

$proveedores = [];
while ($row = $result->fetch_assoc()) {
    $proveedores[] = $row;
}

echo json_encode($proveedores);

$conn->close();
?>