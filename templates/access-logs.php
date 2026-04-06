<?php
$eventLabelsMap = is_array($eventLabels ?? null) ? $eventLabels : [];
$filters = is_array($filters ?? null) ? $filters : [];
$users = is_array($users ?? null) ? $users : [];
$logs = is_array($accessLogs ?? null) ? $accessLogs : [];
$selectedUserId = (int) ($filters['user_id'] ?? 0);
$selectedEvent = trim((string) ($filters['event_key'] ?? ''));
$searchQuery = trim((string) ($filters['query'] ?? ''));
$dateFrom = trim((string) ($filters['date_from'] ?? ''));
$dateTo = trim((string) ($filters['date_to'] ?? ''));
$extraHead = '<link rel="stylesheet" href="assets/vendor/leaflet/leaflet.css?v=1.9.4">';

$eventClassFor = static function (string $eventKey): string {
    $eventClass = 'badge';
    if ($eventKey === 'login_success') {
        return $eventClass . ' badge-log-success';
    }
    if ($eventKey === 'logout') {
        return $eventClass . ' badge-log-logout';
    }
    if ($eventKey === 'login_inactive') {
        return $eventClass . ' badge-log-inactive';
    }
    if ($eventKey === 'login_failed') {
        return $eventClass . ' badge-log-failed';
    }
    return $eventClass;
};

$mapPoints = [];
foreach ($logs as $rowIndex => $log) {
    $latRaw = isset($log['latitude']) ? trim((string) $log['latitude']) : '';
    $lngRaw = isset($log['longitude']) ? trim((string) $log['longitude']) : '';
    if ($latRaw === '' || $lngRaw === '' || !is_numeric($latRaw) || !is_numeric($lngRaw)) {
        continue;
    }

    $logId = (int) ($log['id'] ?? 0);
    if ($logId <= 0) {
        $logId = 900000 + (int) $rowIndex;
    }

    $city = trim((string) ($log['city_name'] ?? ''));
    $region = trim((string) ($log['region_name'] ?? ''));
    $country = trim((string) ($log['country_name'] ?? ''));
    $locationParts = [];
    if ($city !== '') {
        $locationParts[] = $city;
    }
    if ($region !== '') {
        $locationParts[] = $region;
    }
    if ($country !== '') {
        $locationParts[] = $country;
    }
    $locationLabel = $locationParts !== [] ? implode(', ', $locationParts) : '-';

    $eventKey = (string) ($log['event_key'] ?? '-');
    $eventLabel = $eventLabelsMap[$eventKey] ?? $eventKey;
    $userName = trim((string) ($log['user_name'] ?? ''));
    $userEmail = trim((string) ($log['user_email'] ?? $log['email'] ?? ''));
    $avatarSeedValue = avatar_seed(
        $userEmail,
        (int) ($log['user_id'] ?? 0),
        (string) ($log['user_avatar_seed'] ?? '')
    );
    $avatarInitials = avatar_initials($userName, $userEmail);

    $mapPoints[] = [
        'id' => $logId,
        'lat' => (float) $latRaw,
        'lng' => (float) $lngRaw,
        'user' => $userName !== '' ? $userName : '-',
        'email' => $userEmail !== '' ? $userEmail : '-',
        'event' => $eventLabel,
        'ip' => (string) ($log['ip_address'] ?? '-'),
        'location' => $locationLabel,
        'created_at' => (string) ($log['created_at'] ?? '-'),
        'avatar_seed' => $avatarSeedValue,
        'avatar_initials' => $avatarInitials,
    ];
}
$mapJson = json_encode(
    $mapPoints,
    JSON_UNESCAPED_UNICODE
    | JSON_UNESCAPED_SLASHES
    | JSON_HEX_TAG
    | JSON_HEX_AMP
    | JSON_HEX_APOS
    | JSON_HEX_QUOT
);
if (!is_string($mapJson)) {
    $mapJson = '[]';
}
?>
<section class="page-header">
    <h1>Accesos de usuarios</h1>
    <div class="inline-actions">
        <a href="<?= h(url_for('admin_module')) ?>" class="btn">Modulo admin</a>
        <a href="<?= h(url_for('users')) ?>" class="btn">Volver a usuarios</a>
    </div>
</section>

<section class="card">
    <form method="get">
        <input type="hidden" name="action" value="access_logs">
        <div class="access-filters-grid">
            <div>
                <label for="user_id">Usuario</label>
                <select id="user_id" name="user_id">
                    <option value="0">Todos</option>
                    <?php foreach ($users as $user): ?>
                        <?php $userId = (int) ($user['id'] ?? 0); ?>
                        <option value="<?= h((string) $userId) ?>" <?= $selectedUserId === $userId ? 'selected' : '' ?>>
                            <?= h((string) ($user['name'] ?? 'Usuario')) ?> (<?= h((string) ($user['email'] ?? '-')) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="event_key">Evento</label>
                <select id="event_key" name="event_key">
                    <option value="">Todos</option>
                    <?php foreach ($eventLabelsMap as $eventKey => $eventLabel): ?>
                        <option value="<?= h((string) $eventKey) ?>" <?= $selectedEvent === (string) $eventKey ? 'selected' : '' ?>>
                            <?= h((string) $eventLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="q">Buscar</label>
                <input
                    id="q"
                    name="q"
                    value="<?= h($searchQuery) ?>"
                    placeholder="usuario, correo, ip, pais, ciudad"
                >
            </div>
            <div>
                <label for="date_from">Desde</label>
                <input id="date_from" name="date_from" type="date" value="<?= h($dateFrom) ?>">
            </div>
            <div>
                <label for="date_to">Hasta</label>
                <input id="date_to" name="date_to" type="date" value="<?= h($dateTo) ?>">
            </div>
            <div>
                <label for="limit">Limite</label>
                <select id="limit" name="limit">
                    <?php foreach ([100, 300, 500, 1000, 2000] as $option): ?>
                        <option value="<?= h((string) $option) ?>" <?= (int) ($limit ?? 0) === $option ? 'selected' : '' ?>>
                            <?= h((string) $option) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="inline-actions">
            <button type="submit" class="btn btn-primary">Filtrar</button>
            <a href="<?= h(url_for('access_logs')) ?>" class="btn">Limpiar</a>
        </div>
    </form>
</section>

<section class="card">
    <h2>Mapa de georreferencias</h2>
    <?php if ($mapPoints === []): ?>
        <p class="helper">No hay accesos con coordenadas para mostrar en el mapa con los filtros actuales.</p>
    <?php else: ?>
        <p class="helper">Mostrando <?= h((string) count($mapPoints)) ?> accesos georreferenciados.</p>
        <div id="access-log-map" class="access-map"></div>
        <script id="access-map-data" type="application/json"><?= $mapJson ?></script>
    <?php endif; ?>
</section>

<section class="card table-wrap">
    <?php if ($logs === []): ?>
        <p>No hay accesos registrados para los filtros indicados.</p>
    <?php else: ?>
        <table class="access-log-table">
            <thead>
            <tr>
                <th>Fecha</th>
                <th>Usuario</th>
                <th>Correo</th>
                <th>Evento</th>
                <th>IP</th>
                <th>Navegador</th>
                <th>Sistema</th>
                <th>Dispositivo</th>
                <th>Ubicacion fisica</th>
                <th>ISP</th>
                <th>Coordenadas</th>
                <th>Mapa</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($logs as $rowIndex => $log): ?>
                <?php
                $eventKey = (string) ($log['event_key'] ?? '-');
                $eventLabel = $eventLabelsMap[$eventKey] ?? $eventKey;
                $userName = trim((string) ($log['user_name'] ?? ''));
                $userEmail = trim((string) ($log['user_email'] ?? $log['email'] ?? ''));
                $avatarSeedValue = avatar_seed(
                    $userEmail,
                    (int) ($log['user_id'] ?? 0),
                    (string) ($log['user_avatar_seed'] ?? '')
                );
                $avatarInitials = avatar_initials($userName, $userEmail);
                $locationParts = [];
                $city = trim((string) ($log['city_name'] ?? ''));
                $region = trim((string) ($log['region_name'] ?? ''));
                $country = trim((string) ($log['country_name'] ?? ''));
                if ($city !== '') {
                    $locationParts[] = $city;
                }
                if ($region !== '') {
                    $locationParts[] = $region;
                }
                if ($country !== '') {
                    $locationParts[] = $country;
                }
                $locationLabel = $locationParts !== [] ? implode(', ', $locationParts) : '-';
                $latRaw = isset($log['latitude']) ? trim((string) $log['latitude']) : '';
                $lngRaw = isset($log['longitude']) ? trim((string) $log['longitude']) : '';
                $hasCoords = $latRaw !== '' && $lngRaw !== '' && is_numeric($latRaw) && is_numeric($lngRaw);
                $coords = '-';
                $mapId = (int) ($log['id'] ?? 0);
                if ($mapId <= 0) {
                    $mapId = 900000 + (int) $rowIndex;
                }
                $openStreetMapUrl = '';
                if ($hasCoords) {
                    $latValue = (string) ((float) $latRaw);
                    $lngValue = (string) ((float) $lngRaw);
                    $coords = $latValue . ', ' . $lngValue;
                    $openStreetMapUrl = 'https://www.openstreetmap.org/?mlat=' . rawurlencode($latValue)
                        . '&mlon=' . rawurlencode($lngValue)
                        . '#map=13/' . rawurlencode($latValue) . '/' . rawurlencode($lngValue);
                }
                ?>
                <tr>
                    <td><?= h((string) ($log['created_at'] ?? '-')) ?></td>
                    <td>
                        <div class="user-inline">
                            <span class="user-avatar user-avatar-sm" style="<?= h(avatar_style($avatarSeedValue)) ?>">
                                <?= h($avatarInitials) ?>
                            </span>
                            <span><?= h($userName !== '' ? $userName : '-') ?></span>
                        </div>
                    </td>
                    <td><?= h($userEmail !== '' ? $userEmail : '-') ?></td>
                    <td><span class="<?= h($eventClassFor($eventKey)) ?>"><?= h($eventLabel) ?></span></td>
                    <td><code><?= h((string) ($log['ip_address'] ?? '-')) ?></code></td>
                    <td><?= h((string) ($log['browser_name'] ?? '-')) ?></td>
                    <td><?= h((string) ($log['os_name'] ?? '-')) ?></td>
                    <td><?= h((string) ($log['device_type'] ?? '-')) ?></td>
                    <td><?= h($locationLabel) ?></td>
                    <td><?= h((string) ($log['isp_name'] ?? '-')) ?></td>
                    <td><code><?= h($coords) ?></code></td>
                    <td>
                        <?php if ($hasCoords): ?>
                            <div class="access-map-actions">
                                <button type="button" class="btn btn-map-focus" data-map-id="<?= h((string) $mapId) ?>">Ver</button>
                                <a class="btn" href="<?= h($openStreetMapUrl) ?>" target="_blank" rel="noopener noreferrer">OSM</a>
                            </div>
                        <?php else: ?>
                            <span class="helper">Sin geo</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</section>

<?php if ($mapPoints !== []): ?>
    <script src="assets/vendor/leaflet/leaflet.js?v=1.9.4"></script>
    <script>
    (() => {
      const mapDataElement = document.getElementById("access-map-data");
      const mapElement = document.getElementById("access-log-map");
      const showMapMessage = (message) => {
        if (!mapElement) return;
        mapElement.innerHTML = `<div class="access-map-error">${message}</div>`;
      };

      if (!mapDataElement || !mapElement) {
        return;
      }
      if (typeof window.L === "undefined") {
        showMapMessage("No se pudo cargar libreria de mapa. Recarga la pagina.");
        return;
      }

      let points = [];
      try {
        points = JSON.parse(mapDataElement.textContent || "[]");
      } catch (error) {
        showMapMessage("No se pudo leer datos georreferenciados.");
        return;
      }
      if (!Array.isArray(points) || points.length === 0) {
        showMapMessage("No hay puntos georreferenciados para mostrar.");
        return;
      }

      const escapeHtml = (value) =>
        String(value ?? "")
          .replace(/&/g, "&amp;")
          .replace(/</g, "&lt;")
          .replace(/>/g, "&gt;")
          .replace(/\"/g, "&quot;")
          .replace(/'/g, "&#039;");

      const colorFromSeed = (seedValue) => {
        const seed = String(seedValue || "user");
        let hash = 0;
        for (let i = 0; i < seed.length; i += 1) {
          hash = ((hash << 5) - hash + seed.charCodeAt(i)) | 0;
        }
        const normalized = Math.abs(hash);
        const hue = normalized % 360;
        const saturation = 68 + ((Math.floor(normalized / 7)) % 10);
        const lightness = 42 + ((Math.floor(normalized / 13)) % 10);
        return `hsl(${hue}, ${saturation}%, ${lightness}%)`;
      };

      const map = L.map(mapElement, {
        scrollWheelZoom: true,
      });

      L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: "&copy; OpenStreetMap",
      }).addTo(map);

      const bounds = L.latLngBounds([]);
      const markerById = new Map();

      points.forEach((point) => {
        const latitude = Number(point.lat);
        const longitude = Number(point.lng);
        if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
          return;
        }

        const avatarColor = colorFromSeed(point.avatar_seed);
        const initials = String(point.avatar_initials || "U").slice(0, 2).toUpperCase();
        const marker = L.marker([latitude, longitude], {
          icon: L.divIcon({
            className: "access-map-marker-wrap",
            html: `<span class="access-map-marker" style="background:${escapeHtml(avatarColor)}">${escapeHtml(initials)}</span>`,
            iconSize: [30, 30],
            iconAnchor: [15, 15],
            popupAnchor: [0, -16],
          }),
        }).addTo(map);

        const popup = `
          <div class="access-map-popup">
            <strong>${escapeHtml(point.user)}</strong><br>
            ${escapeHtml(point.email)}<br>
            ${escapeHtml(point.event)}<br>
            IP: ${escapeHtml(point.ip)}<br>
            ${escapeHtml(point.location)}<br>
            ${escapeHtml(point.created_at)}
          </div>
        `;
        marker.bindPopup(popup);
        markerById.set(String(point.id), marker);
        bounds.extend([latitude, longitude]);
      });

      if (!bounds.isValid()) {
        showMapMessage("Los puntos disponibles no tienen coordenadas validas.");
        return;
      }

      map.fitBounds(bounds.pad(0.2));

      document.querySelectorAll(".btn-map-focus").forEach((button) => {
        button.addEventListener("click", () => {
          const mapId = button.getAttribute("data-map-id") || "";
          const marker = markerById.get(mapId);
          if (!marker) {
            return;
          }
          const currentZoom = map.getZoom();
          map.setView(marker.getLatLng(), currentZoom < 13 ? 13 : currentZoom, { animate: true });
          marker.openPopup();
          mapElement.scrollIntoView({ behavior: "smooth", block: "center" });
        });
      });
    })();
    </script>
<?php endif; ?>
