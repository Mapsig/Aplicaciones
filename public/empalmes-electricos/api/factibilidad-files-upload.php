<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

const EMPALMES_FACTIBILIDAD_MAX_FILE_SIZE = 20 * 1024 * 1024; // 20 MB
const EMPALMES_FACTIBILIDAD_MAX_FILES_PER_REQUEST = 12;

/**
 * @param array<string, mixed> $entry
 * @return array<int, array{name:string,tmp_name:string,error:int,size:int}>
 */
function empalmes_normalize_uploaded_files(array $entry): array
{
    $names = $entry['name'] ?? null;
    $tmpNames = $entry['tmp_name'] ?? null;
    $errors = $entry['error'] ?? null;
    $sizes = $entry['size'] ?? null;

    if (!is_array($names)) {
        return [[
            'name' => is_string($names) ? $names : '',
            'tmp_name' => is_string($tmpNames) ? $tmpNames : '',
            'error' => is_int($errors) ? $errors : UPLOAD_ERR_NO_FILE,
            'size' => is_int($sizes) ? $sizes : 0,
        ]];
    }

    $rows = [];
    $count = count($names);
    for ($index = 0; $index < $count; $index++) {
        $rows[] = [
            'name' => isset($names[$index]) && is_string($names[$index]) ? $names[$index] : '',
            'tmp_name' => isset($tmpNames[$index]) && is_string($tmpNames[$index]) ? $tmpNames[$index] : '',
            'error' => isset($errors[$index]) && is_int($errors[$index]) ? $errors[$index] : UPLOAD_ERR_NO_FILE,
            'size' => isset($sizes[$index]) && is_int($sizes[$index]) ? $sizes[$index] : 0,
        ];
    }

    return $rows;
}

function empalmes_factibilidad_storage_root(): string
{
    $candidates = [
        __DIR__ . '/../../../storage-private/empalmes/factibilidad', // repo/deploy preferred
        __DIR__ . '/../../storage-private/empalmes/factibilidad',
    ];

    foreach ($candidates as $candidate) {
        if (is_dir($candidate) || @mkdir($candidate, 0775, true)) {
            $resolved = realpath($candidate);
            $target = is_string($resolved) ? $resolved : $candidate;
            empalmes_factibilidad_protect_directory($target);
            return $target;
        }
    }

    throw new RuntimeException('No se pudo crear el almacenamiento de cartas de factibilidad.');
}

function empalmes_factibilidad_protect_directory(string $directory): void
{
    $htaccessPath = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.htaccess';
    if (is_file($htaccessPath)) {
        return;
    }

    $rules = "Options -Indexes\n"
        . "<IfModule mod_authz_core.c>\n"
        . "Require all denied\n"
        . "</IfModule>\n"
        . "<IfModule !mod_authz_core.c>\n"
        . "Deny from all\n"
        . "</IfModule>\n";

    @file_put_contents($htaccessPath, $rules);
}

function empalmes_is_valid_case_id(string $caseId): bool
{
    return (bool) preg_match('/^[A-Za-z0-9._:-]{1,120}$/', $caseId);
}

function empalmes_safe_pdf_name(string $name): string
{
    $base = pathinfo($name, PATHINFO_FILENAME);
    if (!is_string($base)) {
        $base = '';
    }

    $base = preg_replace('/[^A-Za-z0-9._-]+/', '_', $base) ?? '';
    $base = trim($base, '._-');
    if ($base === '') {
        $base = 'carta_factibilidad';
    }

    return substr($base, 0, 90) . '.pdf';
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    send_json(['ok' => true], 204);
}

if ($method !== 'POST') {
    send_json([
        'ok' => false,
        'error' => 'Metodo no permitido.',
    ], 405);
}

try {
    $pdo = empalmes_pdo();
    empalmes_require_scope($pdo, 'ingreso', 'edit');

    $caseId = trim((string) ($_POST['case_id'] ?? ''));
    if ($caseId === '' || !empalmes_is_valid_case_id($caseId)) {
        send_json([
            'ok' => false,
            'error' => 'case_id invalido.',
        ], 400);
    }

    if (!isset($_FILES['files']) || !is_array($_FILES['files'])) {
        send_json([
            'ok' => false,
            'error' => 'No se recibieron archivos para cargar.',
        ], 400);
    }

    $files = empalmes_normalize_uploaded_files($_FILES['files']);
    if ($files === []) {
        send_json([
            'ok' => false,
            'error' => 'No se recibieron archivos validos.',
        ], 400);
    }

    if (count($files) > EMPALMES_FACTIBILIDAD_MAX_FILES_PER_REQUEST) {
        send_json([
            'ok' => false,
            'error' => 'Demasiados archivos en una sola carga.',
            'limit' => EMPALMES_FACTIBILIDAD_MAX_FILES_PER_REQUEST,
        ], 400);
    }

    $storageRoot = empalmes_factibilidad_storage_root();
    $caseDirectory = $storageRoot . DIRECTORY_SEPARATOR . $caseId;
    if (!is_dir($caseDirectory) && !mkdir($caseDirectory, 0775, true) && !is_dir($caseDirectory)) {
        throw new RuntimeException('No se pudo crear carpeta para el caso.');
    }
    empalmes_factibilidad_protect_directory($caseDirectory);

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $uploaded = [];
    $rejected = [];

    foreach ($files as $file) {
        $originalName = trim((string) ($file['name'] ?? ''));
        $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        $size = (int) ($file['size'] ?? 0);
        $tmpName = (string) ($file['tmp_name'] ?? '');

        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($errorCode !== UPLOAD_ERR_OK) {
            $rejected[] = [
                'name' => $originalName !== '' ? $originalName : 'archivo',
                'reason' => 'Error de carga en servidor.',
                'code' => $errorCode,
            ];
            continue;
        }

        if ($size <= 0 || $size > EMPALMES_FACTIBILIDAD_MAX_FILE_SIZE) {
            $rejected[] = [
                'name' => $originalName !== '' ? $originalName : 'archivo',
                'reason' => 'Tamano invalido (maximo 20 MB).',
                'code' => 'invalid_size',
            ];
            continue;
        }

        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            $rejected[] = [
                'name' => $originalName !== '' ? $originalName : 'archivo',
                'reason' => 'Archivo temporal invalido.',
                'code' => 'invalid_tmp',
            ];
            continue;
        }

        $mime = (string) $finfo->file($tmpName);
        $extension = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        if ($mime !== 'application/pdf' && $extension !== 'pdf') {
            $rejected[] = [
                'name' => $originalName !== '' ? $originalName : 'archivo',
                'reason' => 'Solo se permiten archivos PDF.',
                'code' => 'invalid_type',
            ];
            continue;
        }

        $safeName = empalmes_safe_pdf_name($originalName);
        $fileId = bin2hex(random_bytes(8));
        $targetName = $fileId . '__' . $safeName;
        $targetPath = $caseDirectory . DIRECTORY_SEPARATOR . $targetName;

        if (!move_uploaded_file($tmpName, $targetPath)) {
            $rejected[] = [
                'name' => $originalName !== '' ? $originalName : $safeName,
                'reason' => 'No se pudo mover el archivo al almacenamiento.',
                'code' => 'store_failed',
            ];
            continue;
        }

        @chmod($targetPath, 0644);
        $uploadedAt = gmdate('c');
        $uploaded[] = [
            'id' => $fileId,
            'name' => $safeName,
            'size' => $size,
            'mime' => 'application/pdf',
            'uploadedAt' => $uploadedAt,
            'downloadUrl' => '/aplicaciones/empalmes-electricos/api/files/factibilidad/download?case_id='
                . rawurlencode($caseId)
                . '&file_id='
                . rawurlencode($fileId),
        ];
    }

    $statusCode = $uploaded !== [] ? 200 : 422;
    send_json([
        'ok' => $uploaded !== [],
        'caseId' => $caseId,
        'uploaded' => $uploaded,
        'rejected' => $rejected,
    ], $statusCode);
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
