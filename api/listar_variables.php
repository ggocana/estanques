<?php
header('Content-Type: text/html; charset=UTF-8');
header('Access-Control-Allow-Origin: *');  // Permite cualquier origen (para pruebas)
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');
include 'db_conn.php';

$stmt = $conn->prepare("SELECT id_variable, codigo, nombre_corto, tipo_dato, unidades
    FROM Variables
    WHERE activa = 1");

$stmt->execute();

$result = $stmt->get_result();

$variables = [];
while ($row = $result->fetch_assoc()) {
    $variables[] = $row;

}

echo json_encode($variables);

$stmt->close();
$conn->close();
?>

