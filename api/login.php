<?php
// Forzar salida limpia y tipo JSON
header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');  
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

// Limpiar cualquier buffer accidental (importante en algunos hostings)
while (ob_get_level() > 0) ob_end_clean();
include 'db_conn.php';

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    echo json_encode(["success" => false, "error" => "Método no permitido (era GET o OPTIONS)"]);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!isset($data['email']) || !isset($data['password'])) {
    echo json_encode(["success" => false, "error" => "Faltan datos"]);
    exit;
}

$email = $data['email'];
$password = $data['password'];
$stmt = $conn->prepare("SELECT id_usuario, rol, password_hash FROM Usuarios WHERE email = ? AND activo = 1");
if (!$stmt) {
    echo json_encode(["success" => false, "error" => "Error en prepare: " . $conn->error]);
    exit;
}

$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    $user = $result->fetch_assoc();
    // Comparación temporal en texto plano (para tus pruebas con 123)
    if ($password === $user['password_hash']) {
        echo json_encode([
            "success" => true,
            "id_usuario" => $user['id_usuario'],
            "rol" => $user['rol']
        ]);
    } else {
        echo json_encode(["success" => false, "error" => "Contraseña incorrecta"]);
    }
} else {
    echo json_encode(["success" => false, "error" => "Usuario no encontrado o inactivo"]);
}
$stmt->close();
$conn->close();
?>