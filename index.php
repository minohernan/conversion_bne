<?php

// --- Configuración ---
// Define las rutas de los archivos de forma relativa para que el script sea portable.
define('RUTA_SALIDA', 'salida/conversion.txt');
define('RUTA_DNI_FALTANTES', 'salida/dni_faltantes.txt');
define('RUTA_PERSONAL_CSV', 'personal.csv');

// Define constantes para los "números mágicos" para que el código sea más legible.
define('POS_LEGAJO', 11);
define('LEN_LEGAJO', 5);
define('POS_INICIO_UNO', 0);
define('LEN_INICIO_UNO', 16);
define('POS_INICIO_DOS', 17);
define('LEN_INICIO_DOS', 3);
define('VALOR_INICIO_DOS', "4014");
define('POS_INICIO_TRES', 20);
define('LEN_INICIO_TRES', 38);
define('LEN_CUIL_NUEVO', 15);
define('LEN_APELLIDO_FORMATEADO', 29);
define('POS_PERIODO', 106);
define('LEN_PERIODO', 35);


date_default_timezone_set('America/Argentina/Buenos_Aires');

/**
 * Carga los datos del personal desde un archivo CSV.
 *
 * @param string $ruta_csv La ruta al archivo personal.csv.
 * @return array Un array asociativo con el legajo como clave.
 */
function cargar_datos_personal($ruta_csv) {
    if (!file_exists($ruta_csv)) {
        exit("Error: El archivo $ruta_csv no existe.");
    }

    $personal_map = [];
    $lineas = file($ruta_csv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    // Omitir la primera línea (cabecera)
    array_shift($lineas);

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

/**
 * Procesa las líneas del archivo de entrada y genera el contenido de salida.
 *
 * @param array $lineas_datos Las líneas del archivo a procesar.
 * @param array $personal_map El mapa de datos del personal.
 * @return array Un array con el contenido procesado y los legajos sin DNI.
 */
function procesar_lineas($lineas_datos, $personal_map) {
    $contenido_salida = "";
    $legajos_sin_dni = [];

    foreach ($lineas_datos as $fila) {
        $legajo = substr($fila, POS_LEGAJO, LEN_LEGAJO);

        $datos_persona = $personal_map[$legajo] ?? null;

        if (!$datos_persona || empty($datos_persona['dni'])) {
            $legajos_sin_dni[] = $legajo;
        }

        $dni = $datos_persona['dni'] ?? '';
        $apellido = $datos_persona['apellido'] ?? '';
        $cuil = $datos_persona['cuil'] ?? '';

        $inicioUno = substr($fila, POS_INICIO_UNO, LEN_INICIO_UNO);
        $inicioDos = VALOR_INICIO_DOS; // Valor fijo
        $inicioTres = substr($fila, POS_INICIO_TRES, LEN_INICIO_TRES);
        
        $inicioCaracter = $inicioUno . $inicioDos . $inicioTres;
        
        $cuil_nuevo = substr('0800' . $cuil, 0, LEN_CUIL_NUEVO);
        $apellido_nuevo = substr($apellido, 0, 28);
        $apellido_formateado = str_pad($apellido_nuevo, LEN_APELLIDO_FORMATEADO, ' ', STR_PAD_RIGHT);

        $periodo = substr("0" . $fila . ' 0000000000000000000 ', POS_PERIODO, LEN_PERIODO);

        $contenido_salida .= "$inicioCaracter  $cuil_nuevo$apellido_formateado $periodo 0000000000000000000 \r\n";
    }

    return [$contenido_salida, $legajos_sin_dni];
}

/**
 * Genera el encabezado del archivo de salida.
 *
 * @param string $linea0 Primera línea del archivo original.
 * @param string $linea1 Segunda línea del archivo original.
 * @return string El encabezado formateado.
 */
function generar_encabezado($linea0, $linea1) {
    $contenido = "";
    // Procesamiento de la primera línea del encabezado
    $contenido .= rtrim($linea0) . "                                                                                                                                                               \r\n";
    
    // Procesamiento de la segunda línea del encabezado
    $lineaFecha = substr($linea1, 0, 22);
    $cuitEmpresa = "30672394631";
    $inicio2daLinea = $lineaFecha . $cuitEmpresa . "                   11COMPLEMENTARIAS                                                                                            ";
    $contenido .= str_pad($inicio2daLinea . "\r\n", 89, ' ', STR_PAD_RIGHT);

    return $contenido;
}


/**
 * Maneja la descarga del archivo de conversión.
 */
function descargar_archivo() {
    setlocale(LC_TIME, 'Spanish');
    $fecha = strftime("%A-%d-%B-%Y-%H_%M_%S");
    header("Content-type: text/plain");
    header("Content-Disposition: attachment; filename=$fecha.conversion.txt;");
    readfile(RUTA_SALIDA);
}

// --- Flujo Principal ---

if (isset($_GET['foo'])) {
    descargar_archivo();
    exit;
}

if (!isset($_FILES['archivo']['tmp_name']) || $_FILES['archivo']['error'] > 0) {
    exit("Debe enviar el formulario o no subió ningún archivo.");
}

// Asegurarse de que los directorios de salida existan
if (!is_dir('salida')) {
    mkdir('salida', 0755, true);
}

// Limpiar archivos de salida de ejecuciones anteriores
if (file_exists(RUTA_SALIDA)) unlink(RUTA_SALIDA);
if (file_exists(RUTA_DNI_FALTANTES)) unlink(RUTA_DNI_FALTANTES);


$contenido_archivo = file_get_contents($_FILES['archivo']['tmp_name']);
$lineas = explode(chr(10), $contenido_archivo);

$linea0 = array_shift($lineas);
$linea1 = array_shift($lineas);
array_pop($lineas);

$personal_map = cargar_datos_personal(RUTA_PERSONAL_CSV);

$encabezado = generar_encabezado($linea0, $linea1);
list($cuerpo, $legajos_faltantes) = procesar_lineas($lineas, $personal_map);

$contenido_final = $encabezado . $cuerpo;
$cadenaConvertida = iconv('Windows-1252', 'UTF-8', $contenido_final);

file_put_contents(RUTA_SALIDA, $cadenaConvertida);

if (!empty($legajos_faltantes)) {
    $legajos_str = implode("\n", $legajos_faltantes);
    file_put_contents(RUTA_DNI_FALTANTES, $legajos_str);

    echo "
    <pre>
        Falta el DNI de los siguientes legajos:
        $legajos_str

        <button type=\"button\" onclick=\"location.href='index.php?foo=bar'\">¿Continuar de todos modos?</button>
    </pre>
    ";
} else {
    header("Location: index.php?foo=bar");
    exit;
}

?>