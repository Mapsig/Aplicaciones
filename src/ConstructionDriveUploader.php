<?php
declare(strict_types=1);

namespace App;

use RuntimeException;
use Throwable;

final class ConstructionDriveUploader
{
    private ?string $accessToken = null;
    private int $accessTokenExpiresAt = 0;
    /** @var array<string, mixed>|null */
    private ?array $serviceAccount = null;
    private ?string $configurationIssueCache = null;

    /**
     * @param array<string, mixed> $driveConfig
     */
    public function __construct(
        private array $driveConfig,
        private ConstructionDailyRepository $constructionDailyRepository
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->configurationIssue() === null;
    }

    public function configurationIssue(): ?string
    {
        if ($this->configurationIssueCache !== null) {
            return $this->configurationIssueCache !== '' ? $this->configurationIssueCache : null;
        }

        if (!$this->enabled()) {
            $this->configurationIssueCache = 'Carga de fotos a Drive deshabilitada (GDRIVE_ENABLED=0).';
            return $this->configurationIssueCache;
        }

        $jsonPath = $this->serviceAccountJsonPath();
        if ($jsonPath === '' || !is_file($jsonPath)) {
            $this->configurationIssueCache = 'No se encontro archivo Service Account para Google Drive.';
            return $this->configurationIssueCache;
        }

        if (!extension_loaded('curl')) {
            $this->configurationIssueCache = 'La extension cURL de PHP es obligatoria para subir fotos a Drive.';
            return $this->configurationIssueCache;
        }

        if (!function_exists('openssl_sign')) {
            $this->configurationIssueCache = 'OpenSSL no esta disponible para autenticar Service Account.';
            return $this->configurationIssueCache;
        }

        if ($this->constructionRootFolderId() === '') {
            $this->configurationIssueCache = 'Falta GDRIVE_CONSTRUCTION_ROOT_FOLDER_ID en la configuracion.';
            return $this->configurationIssueCache;
        }

        try {
            $this->loadServiceAccount();
        } catch (Throwable $exception) {
            $this->configurationIssueCache = $exception->getMessage();
            return $this->configurationIssueCache;
        }

        $this->configurationIssueCache = '';
        return null;
    }

    /**
     * @param array<string, mixed> $project
     * @return array<string, string>
     */
    public function uploadProjectPhoto(array $project, string $localPath, string $originalName, ?string $mimeType = null): array
    {
        $issue = $this->configurationIssue();
        if ($issue !== null) {
            throw new RuntimeException($issue);
        }

        if (!is_file($localPath) || !is_readable($localPath)) {
            throw new RuntimeException('No se pudo leer el archivo de foto temporal.');
        }

        $projectId = (int) ($project['id'] ?? 0);
        if ($projectId <= 0) {
            throw new RuntimeException('Proyecto invalido para crear carpeta en Drive.');
        }

        $folder = $this->ensureProjectFolder($project);
        $safeFilename = $this->safeUploadName($project, $originalName);
        $mime = trim((string) $mimeType);
        if ($mime === '') {
            $mime = 'application/octet-stream';
        }

        $uploaded = $this->uploadFile($folder['drive_folder_id'], $safeFilename, $localPath, $mime);
        $driveFileId = trim((string) ($uploaded['id'] ?? ''));
        $driveUrl = trim((string) ($uploaded['webViewLink'] ?? ''));
        if ($driveUrl === '' && $driveFileId !== '') {
            $driveUrl = 'https://drive.google.com/file/d/' . rawurlencode($driveFileId) . '/view';
        }
        if ($driveUrl === '') {
            throw new RuntimeException('Google Drive no devolvio URL para la foto cargada.');
        }

        return [
            'drive_url' => $driveUrl,
            'drive_file_id' => $driveFileId,
            'drive_folder_id' => (string) ($folder['drive_folder_id'] ?? ''),
            'drive_folder_name' => (string) ($folder['folder_name'] ?? ''),
            'drive_folder_url' => (string) ($folder['drive_folder_web_view_link'] ?? ''),
        ];
    }

    private function enabled(): bool
    {
        $raw = strtolower(trim((string) ($this->driveConfig['enabled'] ?? '0')));
        return in_array($raw, ['1', 'true', 'yes', 'on'], true);
    }

    private function serviceAccountJsonPath(): string
    {
        $path = trim((string) ($this->driveConfig['service_account_json_path'] ?? ''));
        if ($path === '') {
            return '';
        }

        if (str_starts_with($path, '/')) {
            return $path;
        }

        return dirname(__DIR__) . '/' . ltrim($path, '/');
    }

    private function constructionRootFolderId(): string
    {
        return trim((string) ($this->driveConfig['construction_root_folder_id'] ?? ''));
    }

    private function sharedDriveId(): string
    {
        return trim((string) ($this->driveConfig['shared_drive_id'] ?? ''));
    }

    private function timeoutSeconds(): int
    {
        $timeout = (int) ($this->driveConfig['timeout_seconds'] ?? 35);
        if ($timeout < 10) {
            $timeout = 10;
        }
        if ($timeout > 120) {
            $timeout = 120;
        }

        return $timeout;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadServiceAccount(): array
    {
        if (is_array($this->serviceAccount)) {
            return $this->serviceAccount;
        }

        $path = $this->serviceAccountJsonPath();
        if ($path === '' || !is_file($path)) {
            throw new RuntimeException('No se encontro archivo Service Account para Google Drive.');
        }

        $raw = file_get_contents($path);
        if (!is_string($raw) || trim($raw) === '') {
            throw new RuntimeException('No se pudo leer el Service Account de Google Drive.');
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('El Service Account de Google Drive no tiene JSON valido.');
        }

        $clientEmail = trim((string) ($decoded['client_email'] ?? ''));
        $privateKey = trim((string) ($decoded['private_key'] ?? ''));
        $tokenUri = trim((string) ($decoded['token_uri'] ?? 'https://oauth2.googleapis.com/token'));
        if ($clientEmail === '' || $privateKey === '') {
            throw new RuntimeException('Service Account incompleto: faltan client_email/private_key.');
        }
        if ($tokenUri === '') {
            $tokenUri = 'https://oauth2.googleapis.com/token';
        }

        $this->serviceAccount = [
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => $tokenUri,
        ];

        return $this->serviceAccount;
    }

    private function accessToken(): string
    {
        $now = time();
        if ($this->accessToken !== null && $this->accessTokenExpiresAt > ($now + 60)) {
            return $this->accessToken;
        }

        $account = $this->loadServiceAccount();
        $tokenUri = (string) ($account['token_uri'] ?? 'https://oauth2.googleapis.com/token');

        $jwt = $this->createSignedJwt(
            (string) ($account['client_email'] ?? ''),
            (string) ($account['private_key'] ?? ''),
            $tokenUri
        );

        $body = http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]);

        [$status, $responseBody] = $this->request(
            'POST',
            $tokenUri,
            [
                'Content-Type: application/x-www-form-urlencoded',
            ],
            $body
        );

        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('Google OAuth rechazo la autenticacion del Service Account.');
        }

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Respuesta invalida al solicitar token OAuth de Google.');
        }

        $token = trim((string) ($decoded['access_token'] ?? ''));
        if ($token === '') {
            throw new RuntimeException('Google OAuth no devolvio access_token.');
        }

        $expiresIn = (int) ($decoded['expires_in'] ?? 3600);
        if ($expiresIn <= 0) {
            $expiresIn = 3600;
        }

        $this->accessToken = $token;
        $this->accessTokenExpiresAt = $now + $expiresIn;

        return $this->accessToken;
    }

    private function createSignedJwt(string $clientEmail, string $privateKey, string $tokenUri): string
    {
        if ($clientEmail === '' || $privateKey === '' || $tokenUri === '') {
            throw new RuntimeException('No fue posible construir JWT para Google OAuth.');
        }

        $iat = time();
        $exp = $iat + 3600;
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = $this->base64UrlEncode(json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/drive',
            'aud' => $tokenUri,
            'iat' => $iat,
            'exp' => $exp,
        ]));

        $signingInput = $header . '.' . $payload;
        $signature = '';
        $ok = openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new RuntimeException('No fue posible firmar JWT con la clave privada del Service Account.');
        }

        return $signingInput . '.' . $this->base64UrlEncode($signature);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function driveFileMeta(string $fileId): ?array
    {
        $safeId = trim($fileId);
        if ($safeId === '') {
            return null;
        }

        $endpoint = 'https://www.googleapis.com/drive/v3/files/' . rawurlencode($safeId)
            . '?supportsAllDrives=true&fields=id,name,webViewLink,trashed';

        try {
            $response = $this->apiRequest('GET', $endpoint);
            if (!is_array($response) || !isset($response['id'])) {
                return null;
            }
            if (!empty($response['trashed'])) {
                return null;
            }
            return $response;
        } catch (Throwable $exception) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $project
     * @return array<string, mixed>
     */
    private function ensureProjectFolder(array $project): array
    {
        $projectId = (int) ($project['id'] ?? 0);
        if ($projectId <= 0) {
            throw new RuntimeException('Proyecto invalido para asegurar carpeta de Drive.');
        }

        $known = $this->constructionDailyRepository->projectDriveFolderByProjectId($projectId);
        if (is_array($known)) {
            $knownFolderId = trim((string) ($known['drive_folder_id'] ?? ''));
            if ($knownFolderId !== '') {
                $remote = $this->driveFileMeta($knownFolderId);
                if (is_array($remote)) {
                    $folderName = trim((string) ($remote['name'] ?? $known['folder_name'] ?? ''));
                    if ($folderName === '') {
                        $folderName = $this->projectFolderName($project);
                    }
                    $folderLink = trim((string) ($remote['webViewLink'] ?? $known['drive_folder_web_view_link'] ?? ''));
                    $this->constructionDailyRepository->upsertProjectDriveFolder([
                        'project_id' => $projectId,
                        'project_code' => (string) ($project['project_code'] ?? ''),
                        'project_name' => (string) ($project['project_name'] ?? ''),
                        'folder_name' => $folderName,
                        'drive_folder_id' => $knownFolderId,
                        'drive_folder_web_view_link' => $folderLink,
                        'last_verified_at' => gmdate('Y-m-d H:i:s'),
                    ]);

                    return [
                        'drive_folder_id' => $knownFolderId,
                        'folder_name' => $folderName,
                        'drive_folder_web_view_link' => $folderLink,
                    ];
                }
            }
        }

        $folder = $this->createProjectFolder($project);
        $this->constructionDailyRepository->upsertProjectDriveFolder([
            'project_id' => $projectId,
            'project_code' => (string) ($project['project_code'] ?? ''),
            'project_name' => (string) ($project['project_name'] ?? ''),
            'folder_name' => (string) ($folder['name'] ?? $this->projectFolderName($project)),
            'drive_folder_id' => (string) ($folder['id'] ?? ''),
            'drive_folder_web_view_link' => (string) ($folder['webViewLink'] ?? ''),
            'last_verified_at' => gmdate('Y-m-d H:i:s'),
        ]);

        return [
            'drive_folder_id' => (string) ($folder['id'] ?? ''),
            'folder_name' => (string) ($folder['name'] ?? ''),
            'drive_folder_web_view_link' => (string) ($folder['webViewLink'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $project
     * @return array<string, mixed>
     */
    private function createProjectFolder(array $project): array
    {
        $parentId = $this->constructionRootFolderId();
        if ($parentId === '') {
            throw new RuntimeException('No hay carpeta raiz de Construccion configurada en Drive.');
        }

        $payload = [
            'name' => $this->projectFolderName($project),
            'mimeType' => 'application/vnd.google-apps.folder',
            'parents' => [$parentId],
        ];

        $endpoint = 'https://www.googleapis.com/drive/v3/files'
            . '?supportsAllDrives=true&fields=id,name,webViewLink';

        $response = $this->apiRequest('POST', $endpoint, $payload);
        if (!is_array($response) || trim((string) ($response['id'] ?? '')) === '') {
            throw new RuntimeException('Google Drive no devolvio carpeta valida para el proyecto.');
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $project
     */
    private function projectFolderName(array $project): string
    {
        $projectId = (int) ($project['id'] ?? 0);
        $projectCode = trim((string) ($project['project_code'] ?? ''));
        $projectName = trim((string) ($project['project_name'] ?? ''));

        $pieces = [];
        if ($projectCode !== '') {
            $pieces[] = $projectCode;
        } else {
            $pieces[] = 'PRJ-' . $projectId;
        }
        if ($projectName !== '') {
            $pieces[] = $projectName;
        }
        $raw = implode(' - ', $pieces);
        $raw = preg_replace('/[\\x00-\\x1F\\x7F]/', '', $raw) ?? '';
        $raw = trim($raw);
        if ($raw === '') {
            $raw = 'Proyecto-' . max(1, $projectId);
        }
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($raw, 'UTF-8') > 200) {
                $raw = mb_substr($raw, 0, 200, 'UTF-8');
            }
        } elseif (strlen($raw) > 200) {
            $raw = substr($raw, 0, 200);
        }

        return $raw;
    }

    /**
     * @param array<string, mixed> $project
     */
    private function safeUploadName(array $project, string $originalName): string
    {
        $baseName = trim(pathinfo($originalName, PATHINFO_FILENAME));
        $extension = strtolower(trim(pathinfo($originalName, PATHINFO_EXTENSION)));
        $baseName = preg_replace('/[^A-Za-z0-9._ -]/', '-', $baseName) ?? '';
        $baseName = trim($baseName, " .-\t\r\n");
        if ($baseName === '') {
            $baseName = 'foto';
        }
        if (strlen($baseName) > 80) {
            $baseName = substr($baseName, 0, 80);
        }

        $projectCode = trim((string) ($project['project_code'] ?? ''));
        if ($projectCode === '') {
            $projectCode = 'PRJ-' . (int) ($project['id'] ?? 0);
        }
        $projectCode = preg_replace('/[^A-Za-z0-9._-]/', '-', $projectCode) ?? 'PRJ';
        if ($projectCode === '') {
            $projectCode = 'PRJ';
        }

        $suffix = gmdate('Ymd_His') . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
        $filename = $projectCode . '_' . $suffix . '_' . $baseName;
        if ($extension !== '') {
            $filename .= '.' . preg_replace('/[^a-z0-9]/', '', $extension);
        }

        if (strlen($filename) > 180) {
            $filename = substr($filename, 0, 180);
        }

        return $filename;
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadFile(string $folderId, string $fileName, string $localPath, string $mimeType): array
    {
        $binary = file_get_contents($localPath);
        if (!is_string($binary)) {
            throw new RuntimeException('No fue posible leer binario de la foto para subir a Drive.');
        }

        $boundary = '----mapsig-drive-' . bin2hex(random_bytes(8));
        $metadata = json_encode([
            'name' => $fileName,
            'parents' => [$folderId],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($metadata)) {
            throw new RuntimeException('No fue posible serializar metadatos para Google Drive.');
        }

        $body = '';
        $body .= '--' . $boundary . "\r\n";
        $body .= "Content-Type: application/json; charset=UTF-8\r\n\r\n";
        $body .= $metadata . "\r\n";
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Type: ' . $mimeType . "\r\n\r\n";
        $body .= $binary . "\r\n";
        $body .= '--' . $boundary . "--";

        $endpoint = 'https://www.googleapis.com/upload/drive/v3/files'
            . '?uploadType=multipart&supportsAllDrives=true&fields=id,name,webViewLink,mimeType,size';

        $response = $this->apiRequest(
            'POST',
            $endpoint,
            $body,
            [
                'Content-Type: multipart/related; boundary=' . $boundary,
            ],
            false
        );

        if (!is_array($response) || trim((string) ($response['id'] ?? '')) === '') {
            throw new RuntimeException('Google Drive no devolvio ID de archivo tras la carga.');
        }

        return $response;
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * @param array<int, string> $extraHeaders
     * @return array<string, mixed>
     */
    private function apiRequest(
        string $method,
        string $url,
        array|string|null $body = null,
        array $extraHeaders = [],
        bool $jsonBody = true
    ): array {
        $headers = [
            'Authorization: Bearer ' . $this->accessToken(),
            'Accept: application/json',
        ];
        $payload = null;
        if ($body !== null) {
            if (is_array($body)) {
                $payload = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (!is_string($payload)) {
                    throw new RuntimeException('No fue posible serializar payload JSON para Drive.');
                }
            } else {
                $payload = $body;
            }

            if ($jsonBody) {
                $headers[] = 'Content-Type: application/json; charset=UTF-8';
            }
        }
        if ($extraHeaders !== []) {
            foreach ($extraHeaders as $header) {
                $headers[] = $header;
            }
        }

        [$status, $responseBody] = $this->request($method, $url, $headers, $payload);
        if ($status < 200 || $status >= 300) {
            $decoded = json_decode($responseBody, true);
            $googleMessage = '';
            if (is_array($decoded)) {
                $googleMessage = trim((string) ($decoded['error']['message'] ?? ''));
            }
            if ($googleMessage === '') {
                $googleMessage = 'HTTP ' . $status . ' al comunicarse con Google Drive.';
            }
            throw new RuntimeException($googleMessage);
        }

        $decoded = json_decode($responseBody, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Respuesta invalida de Google Drive.');
        }

        return $decoded;
    }

    /**
     * @param array<int, string> $headers
     * @return array{0:int,1:string}
     */
    private function request(string $method, string $url, array $headers, ?string $body = null): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('No fue posible iniciar cURL para Google Drive.');
        }

        $timeout = $this->timeoutSeconds();
        $options = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => max(10, (int) floor($timeout / 2)),
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $options);

        $responseBody = curl_exec($ch);
        $curlError = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($responseBody === false) {
            throw new RuntimeException('Fallo de red al conectar con Google Drive: ' . $curlError);
        }

        return [$status, (string) $responseBody];
    }
}
