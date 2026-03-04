<?php
    header('Content-Type: application/json; charset=UTF-8');
    include 'db_conn.php';

    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    if ($id <= 0) {
        echo json_encode(['tiene_rfc' => false]);
        exit;
    }

    $stmt = $conn->prepare("SELECT rfc FROM Clientes WHERE id_cliente = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    echo json_encode([
        'tiene_rfc' => !empty($row['rfc']) && $row['rfc'] !== ''
    ]);

    $stmt->close();
    $conn->close();
?>