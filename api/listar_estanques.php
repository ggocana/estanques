<?php
header('Content-Type: text/html; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');
include 'db_conn.php';

$stmt = $conn->prepare("SELECT e.id_estanque, e.numero_estanque, c.id_ciclo, c.nombre_ciclo 
                        FROM Estanques e 
                        LEFT JOIN Ciclos c ON e.id_estanque = c.id_estanque AND c.fecha_cosecha IS NULL");  // Solo ciclos abiertos
$stmt->execute();
$result = $stmt->get_result();

$estanques = [];
while ($row = $result->fetch_assoc()) {
    $estanques[] = $row;
}
echo json_encode($estanques);

$stmt->close();
$conn->close();
?>