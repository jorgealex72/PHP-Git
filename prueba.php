<?php

// Configurar los encabezados para la respuesta JSON
header('Content-Type: application/json');

// --- Configuración de la base de datos ---
$db_host = 'localhost';
$db_name = 'test'; // Reemplaza con el nombre de tu base de datos
$db_user = 'root';       // Reemplaza con tu usuario de MySQL
$db_pass = 'root';   // Reemplaza con tu contraseña de MySQL

// Directorio donde se guardarán los archivos subidos.
// Asegúrate de que este directorio exista y tenga permisos de escritura.
$upload_dir = 'uploads/';

// Crear el directorio de subidas si no existe
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

// --- Conexión a la base de datos ---
try {
    $pdo = new PDO("mysql:host=$db_host;dbname=$db_name", $db_user, $db_pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Error de conexión a la base de datos: ' . $e->getMessage()]);
    exit;
}

// --- Procesamiento de la solicitud POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verificar si se ha enviado el manifiesto de datos y al menos un archivo
    if (!isset($_POST['uploadManifest']) || !isset($_FILES['filename'])) {
        http_response_code(400);
        echo json_encode(['error' => 'Datos o archivos faltantes en la solicitud.']);
        exit;
    }

    try {
        // Iniciar una transacción de base de datos
        // Esto asegura que si algo falla, no se guardarán datos a medias.
        $pdo->beginTransaction();

        // Decodificar el JSON del manifiesto para obtener los datos del personal
        $manifest = json_decode($_POST['uploadManifest'], true);
        // --- CAMBIO AQUÍ: Leer los datos desde el objeto "input" ---
        $input_data = $manifest['input'] ?? null;
        if (!$input_data || !isset($input_data['dni']) || !isset($input_data['nombre']) || !isset($input_data['edad'])) {
            throw new Exception('Formato de manifiesto de subida incorrecto. Se requiere DNI, Nombre y Edad dentro del objeto "input".');
        }


        $dni = $input_data['dni'];
        $nombre = $input_data['nombre'];
        $edad = $input_data['edad'];

        // --- 1. Insertar datos en la tabla `personal` ---
        $sql_personal = "INSERT INTO personal (dni, nombre, edad) VALUES (?, ?, ?)";
        $stmt_personal = $pdo->prepare($sql_personal);
        $stmt_personal->execute([$dni, $nombre, $edad]);

        // --- 2. Procesar y subir archivos a la tabla `archivos` ---
        $uploaded_files_count = count($_FILES['filename']['name']);
        for ($i = 0; $i < $uploaded_files_count; $i++) {
            $file_name = $_FILES['filename']['name'][$i];
            $file_tmp_name = $_FILES['filename']['tmp_name'][$i];
            
            // Sanitizar el nombre del archivo para evitar problemas de seguridad
            $safe_file_name = basename($file_name);
            $file_path = $upload_dir . $dni . '_' . uniqid() . '_' . $safe_file_name;

            // Mover el archivo subido al directorio de destino
            if (move_uploaded_file($file_tmp_name, $file_path)) {
                // Insertar el registro del archivo en la tabla `archivos`
                $sql_archivos = "INSERT INTO archivos (NombreArchivo, RutaArchivo, DNI_Personal) VALUES (?, ?, ?)";
                $stmt_archivos = $pdo->prepare($sql_archivos);
                $stmt_archivos->execute([$safe_file_name, $file_path, $dni]);
            } else {
                throw new Exception("No se pudo mover el archivo: " . $safe_file_name);
            }
        }

        // Si todo fue exitoso, confirmar la transacción
        $pdo->commit();

        // Enviar respuesta de éxito
        http_response_code(201);
        echo json_encode([
            'status' => 'success',
            'message' => 'Datos de personal y archivos guardados exitosamente.'
        ]);

    } catch (Exception $e) {
        // Si algo falla, revertir la transacción
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode([
            'status' => 'error',
            'message' => 'Error: ' . $e->getMessage()
        ]);
    }

} else {
    // Si la solicitud no es POST, devolver un error
    http_response_code(405);
    echo json_encode(['error' => 'Método no permitido.']);
}

?>
