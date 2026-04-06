<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function empalmes_factibilidad_storage_root(): string
{
    $candidates = [
        __DIR__ . '/../../../storage-private/empalmes/factibilidad',
        __DIR__ . '/../../storage-private/empalmes/factibilidad',
    ];

    foreach ($candidates as $candidate) {
        if (is_dir($candidate)) {
            $resolved = realpath($candidate);
            return is_string($resolved) ? $resolved : $candidate;
        }
    }

    throw new RuntimeException('No existe almacenamiento de cartas de factibilidad.');
}

function empalmes_is_valid_case_id(string $caseId): bool
{
    return (bool) preg_match('/^[A-Za-z0-9._:-]{1,120}$/', $caseId);
}

function empalmes_is_valid_file_id(string $fileId): bool
{
    return (bool) preg_match('/^[a-f0-9]{16}$/', $fileId);
}

function empalmes_safe_download_name(string $storedFilename): string
{
    $filename = basename($storedFilename);
    $parts = explode('__', $filename, 2);
    $candidate = $parts[1] ?? $filename;
    $candidate = preg_replace('/[^A-Za-z0-9._-]+/', '_', $candidate) ?? 'carta_factibilidad.pdf';
    if (!str_ends_with(strtolower($candidate), '.pdf')) {
        $candidate .= '.pdf';
    }
    return $candidate;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

if ($method !== 'GET' && $method !== 'HEAD') {
    send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
}

try {
    $pdo = empalmes_pdo();
    empalmes_require_any_scope(
        $pdo,
        ['module', 'dashboard', 'seguimiento', 'calendario', 'ingreso'],
        'view'
    );

    $caseId = trim((string) ($_GET['case_id'] ?? ''));
    $fileId = trim((string) ($_GET['file_id'] ?? ''));

    if (!empalmes_is_valid_case_id($caseId) || !empalmes_is_valid_file_id($fileId)) {
        send_json([
            'ok' => false,
            'error' => 'Parametros invalidos.',
        ], 400);
    }

    $storageRoot = empalmes_factibilidad_storage_root();
    $caseDirectory = $storageRoot . DIRECTORY_SEPARATOR . $caseId;
    if (!is_dir($caseDirectory)) {
        send_json([
            'ok' => false,
            'error' => 'No se encontraron archivos para este caso.',
        ], 404);
    }

    $matches = glob($caseDirectory . DIRECTORY_SEPARATOR . $fileId . '__*.pdf');
    if (!is_array($matches) || $matches === []) {
        send_json([
            'ok' => false,
            'error' => 'Archivo no encontrado.',
        ], 404);
    }

    $filePath = $matches[0];
    if (!is_file($filePath) || !is_readable($filePath)) {
        send_json([
            'ok' => false,
            'error' => 'Archivo no disponible.',
        ], 404);
    }

    $downloadName = empalmes_safe_download_name($filePath);
    $size = filesize($filePath);
    if (!is_int($size) || $size < 0) {
        $size = 0;
    }

    header('Content-Type: application/pdf');
    header('Content-Length: ' . $size);
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('Cache-Control: private, max-age=0, no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');
    if ($method !== 'HEAD') {
        readfile($filePath);
    }
    exit;
} catch (Throwable $exception) {
    $errorMessage = $exception->getMessage();
    $errorLower = strtolower($errorMessage);
    $statusCode = (
        str_contains($errorLower, 'permiso')
        || str_contains($errorLower, 'sesion')
        || str_contains($errorLower, 'iniciar sesion')
        || str_contains($errorLower, 'usuario')
    ) ? 403 : 500;
    send_json([
        'ok' => false,
        'error' => $errorMessage,
    ], $statusCode);
}
