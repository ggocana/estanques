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

try {
    $conn->begin_transaction();

    // 1. Recibir datos básicos
    $id_ciclo = isset($_POST['id_ciclo']) && $_POST['id_ciclo'] !== '' && $_POST['id_ciclo'] !== 'null' ? (int)$_POST['id_ciclo'] : null;
    $id_estanque = isset($_POST['id_estanque']) && $_POST['id_estanque'] !== '' && $_POST['id_estanque'] !== 'null' ? (int)$_POST['id_estanque'] : null;
    $id_usuario = (int)$_POST['id_usuario'];
    $diametro_atarraya = $_POST['diametro_atarraya'] ?? null;
    $pesos_json = $_POST['pesos_json'] ?? '[]';
    $notas = $_POST['notas'] ?? null;

    $pesos = json_decode($pesos_json, true);
    if (!is_array($pesos) || empty($pesos)) {
        throw new Exception("No se recibieron pesos válidos");
    }

    // 2. Calcular resumidos
    $pesos_numericos = [];
    foreach ($pesos as $item) {
        if (isset($item['peso']) && is_numeric($item['peso']) && $item['peso'] > 0) {
            $pesos_numericos[] = (float)$item['peso'];
        }
    }


    $total_muestra = count($pesos_numericos);
    $peso_promedio = $total_muestra > 0 ? round(array_sum($pesos_numericos) / $total_muestra, 2) : null;
    $peso_min = $total_muestra > 0 ? min($pesos_numericos) : null;
    $peso_max = $total_muestra > 0 ? max($pesos_numericos) : null;
    $varianza = $total_muestra > 0 ? array_sum(array_map(function($x) use ($peso_promedio) { return pow($x - $peso_promedio, 2); }, $pesos_numericos)) / $total_muestra : 0;
    $desviacion_estandar = round(sqrt($varianza), 2);

    // 3. Insertar header en Biometrias
    $stmt = $conn->prepare("
        INSERT INTO Biometrias (
            id_ciclo, id_estanque, id_usuario, diametro_atarraya,
            total_muestra, peso_promedio, peso_min, peso_max, desviacion_estandar, notas
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param(
        "iiisidddds",
        $id_ciclo,
        $id_estanque,
        $id_usuario,
        $diametro_atarraya,
        $total_muestra,
        $peso_promedio,
        $peso_min,
        $peso_max,
        $desviacion_estandar,
        $notas
    );
    $stmt->execute();
    $id_biometria = $stmt->insert_id;

    // 4. Insertar detalles (pesos individuales)
    $stmt_detalle = $conn->prepare("
        INSERT INTO Biometrias_Detalle (id_biometria, atarraya, pez, peso)
        VALUES (?, ?, ?, ?)
    ");

    $pez_counter = 1;
    $pesos = json_decode($pesos_json, true);
    foreach ($pesos as $item) {
        $atarraya = (int)$item['atarraya'];
        $peso = (float)$item['peso'];

        $stmt_detalle->bind_param("iiid", $id_biometria, $atarraya, $pez_counter, $peso);
        $stmt_detalle->execute();

        $pez_counter++;
    }

// 5. Procesar múltiples fotos/videos
$fotos_rutas = [];

// Carpeta base por ciclo (o general si no hay ciclo)
if ($id_ciclo) {
    $ciclo_folder = "ciclos/{$id_ciclo}";
} else {
    $ciclo_folder = "general_" . date('Y-m-d');
}

// Subcarpeta por tipo de captura
$subcarpeta = "biometrias/{$id_biometria}/";
$carpeta = "images/{$ciclo_folder}/{$subcarpeta}";

if (!is_dir($carpeta)) {
    mkdir($carpeta, 0755, true);
}

if (isset($_FILES['fotos']) && is_array($_FILES['fotos']['name'])) {
    $files = $_FILES['fotos'];
    for ($i = 0; $i < count($files['name']); $i++) {
        if ($files['error'][$i] === UPLOAD_ERR_OK) {
            $ext = pathinfo($files['name'][$i], PATHINFO_EXTENSION);
            $fecha = date('Y-m-d_H-i-s');
            $nombre_archivo = "bio_{$fecha}_{$id_biometria}_{$i}.{$ext}";
            $ruta_relativa = "{$subcarpeta}{$nombre_archivo}"; // ruta relativa para guardar en BD
            $ruta_absoluta = $carpeta . $nombre_archivo;

            if (move_uploaded_file($files['tmp_name'][$i], $ruta_absoluta)) {
                $fotos_rutas[] = $ruta_relativa; // guardamos ruta relativa
            }
        }
    }
}

// Guardar rutas como JSON
if (!empty($fotos_rutas)) {
    $fotos_json = json_encode($fotos_rutas);
    $stmt_fotos = $conn->prepare("UPDATE Biometrias SET fotos_rutas = ? WHERE id_biometria = ?");
    $stmt_fotos->bind_param("si", $fotos_json, $id_biometria);
    $stmt_fotos->execute();
}


    $conn->commit();
    echo json_encode(['success' => true, 'id_biometria' => $id_biometria]);

} catch (Exception $e) {
    $conn->rollback();
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

$conn->close();
?>