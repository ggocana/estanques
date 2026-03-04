<?php
header('Content-Type: text/html; charset=UTF-8');
header('Access-Control-Allow-Origin: *');  // Permite cualquier origen (para pruebas)
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

$servername = "localhost";                         // Tu host (localhost o IP)
$username = "tintalmx_tintal_db";                  // Ej. tintalmx_user
$password = "MzRr^x-)Hf#Nq_P}";
$dbname = "tintalmx_acuicultura_tintal";

$conn = new mysqli($servername, $username, $password, $dbname);
$conn->set_charset("utf8mb4");

if ($conn->connect_error) {
    die(json_encode(["error" => "Conexion fallida: " . $conn->connect_error]));
}

// Para seguridad: Usa prepared statements en todos los PHP para evitar SQL injection
?>