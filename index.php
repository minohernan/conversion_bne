<?php

// --- Configuración ---
define('RUTA_SALIDA', 'salida/conversion.txt');
define('RUTA_DNI_FALTANTES', 'salida/dni_faltantes.txt');
define('RUTA_PERSONAL_CSV', 'personal.csv');

// Constantes para parseo de archivos
define('POS_LEGAJO', 11);
define('LEN_LEGAJO', 5);
define('POS_INICIO_UNO', 0);
define('LEN_INICIO_UNO', 16);
define('VALOR_INICIO_DOS', "4014");
define('POS_INICIO_TRES', 20);
define('LEN_INICIO_TRES', 38);
define('LEN_CUIL_NUEVO', 15);
define('LEN_APELLIDO_FORMATEADO', 29);
define('POS_PERIODO', 106);
define('LEN_PERIODO', 35);

date_default_timezone_set('America/Argentina/Buenos_Aires');

// --- Funciones de Lógica de Negocio (sin cambios) ---

function cargar_datos_personal($ruta_csv) {
    if (!file_exists($ruta_csv)) {
        throw new Exception("Error: El archivo de personal ($ruta_csv) no existe.");
    }
    $personal_map = [];
    $lineas = file($ruta_csv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    array_shift($lineas); // Omitir cabecera
    foreach ($lineas as $linea) {
        $columnas = explode(";", $linea);
        if (count($columnas) >= 8) {
            $legajo = trim($columnas[2]);
            $personal_map[$legajo] = [
                'dni'      => isset($columnas[3]) ? trim(explode(': ', $columnas[3])[1] ?? '') : '',
                'apellido' => trim($columnas[1]),
                'cuil'     => trim($columnas[7]),
            ];
        }
    }
    return $personal_map;
}

function procesar_lineas($lineas_datos, $personal_map) {
    $contenido_salida = "";
    $legajos_sin_dni = [];
    foreach ($lineas_datos as $fila) {
        $legajo = substr($fila, POS_LEGAJO, LEN_LEGAJO);
        $datos_persona = $personal_map[$legajo] ?? null;
        if (!$datos_persona || empty($datos_persona['dni'])) {
            $legajos_sin_dni[] = $legajo;
        }
        $apellido = $datos_persona['apellido'] ?? '';
        $cuil = $datos_persona['cuil'] ?? '';
        $inicioUno = substr($fila, POS_INICIO_UNO, LEN_INICIO_UNO);
        $inicioDos = VALOR_INICIO_DOS;
        $inicioTres = substr($fila, POS_INICIO_TRES, LEN_INICIO_TRES);
        $inicioCaracter = $inicioUno . $inicioDos . $inicioTres;
        $cuil_nuevo = substr('0800' . $cuil, 0, LEN_CUIL_NUEVO);
        $apellido_nuevo = substr($apellido, 0, 28);
        $apellido_formateado = str_pad($apellido_nuevo, LEN_APELLIDO_FORMATEADO, ' ', STR_PAD_RIGHT);
        $periodo = substr("0" . $fila . ' 0000000000000000000 ', POS_PERIODO, LEN_PERIODO);
        $contenido_salida .= "$inicioCaracter  $cuil_nuevo$apellido_formateado $periodo 0000000000000000000 \r\n";
    }
    return [$contenido_salida, array_unique($legajos_sin_dni)];
}

function generar_encabezado($linea0, $linea1) {
    $contenido = rtrim($linea0) . "                                                                                                                                                               \r\n";
    $lineaFecha = substr($linea1, 0, 22);
    $cuitEmpresa = "30672394631";
    $inicio2daLinea = $lineaFecha . $cuitEmpresa . "                   11COMPLEMENTARIAS                                                                                            ";
    $contenido .= str_pad($inicio2daLinea . "\r\n", 89, ' ', STR_PAD_RIGHT);
    return $contenido;
}

/**
 * Maneja la descarga del archivo de conversión.
 * No devuelve JSON, sino que envía el archivo directamente al navegador.
 */
function manejar_descarga() {
    if (!file_exists(RUTA_SALIDA)) {
        header("HTTP/1.0 404 Not Found");
        echo "El archivo de salida no fue encontrado. Por favor, procese un archivo primero.";
        exit;
    }
    // Usar date() en lugar del obsoleto strftime()
    $fecha = date("Y-m-d_H-i-s");
    header("Content-type: text/plain; charset=utf-8");
    header("Content-Disposition: attachment; filename=$fecha.conversion.txt;");
    readfile(RUTA_SALIDA);
}

// --- Flujo Principal de la API ---

// Si es una solicitud de descarga, la manejamos y salimos.
if (isset($_GET['download'])) {
    manejar_descarga();
    exit;
}

// Para todas las demás solicitudes, respondemos con JSON.
header('Content-Type: application/json');

// Solo aceptamos solicitudes POST para el procesamiento.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Método de solicitud no válido.']);
    exit;
}

if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] > 0) {
    echo json_encode(['success' => false, 'error' => 'Error en la subida del archivo.']);
    exit;
}

try {
    // Preparar directorios y archivos de salida
    if (!is_dir('salida')) mkdir('salida', 0755, true);
    if (file_exists(RUTA_SALIDA)) unlink(RUTA_SALIDA);
    if (file_exists(RUTA_DNI_FALTANTES)) unlink(RUTA_DNI_FALTANTES);

    // Procesar el archivo subido
    $contenido_archivo = file_get_contents($_FILES['archivo']['tmp_name']);
    // Usar una expresión regular para soportar saltos de línea de Windows (\r\n), Mac (\r) y Linux (\n)
    $lineas = preg_split('/\r\n|\r|\n/', $contenido_archivo);

    $linea0 = array_shift($lineas);
    $linea1 = array_shift($lineas);
    array_pop($lineas);

    $personal_map = cargar_datos_personal(RUTA_PERSONAL_CSV);

    $encabezado = generar_encabezado($linea0, $linea1);
    list($cuerpo, $legajos_faltantes) = procesar_lineas($lineas, $personal_map);

    $contenido_final = $encabezado . $cuerpo;
    // La conversión a UTF-8 es importante para que el JSON sea válido.
    $cadenaConvertida = iconv('Windows-1252', 'UTF-8', $contenido_final);

    file_put_contents(RUTA_SALIDA, $cadenaConvertida);

    if (!empty($legajos_faltantes)) {
        file_put_contents(RUTA_DNI_FALTANTES, implode("\n", $legajos_faltantes));
    }

    // Enviar respuesta de éxito en formato JSON
    echo json_encode([
        'success' => true,
        'download_url' => 'index.php?download=true',
        'legajos_faltantes' => $legajos_faltantes
    ]);

} catch (Exception $e) {
    // Capturar cualquier excepción y devolver un error JSON
    header("HTTP/1.1 500 Internal Server Error");
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
