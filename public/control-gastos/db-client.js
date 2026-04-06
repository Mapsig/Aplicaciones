(function initControlGastosDbClient() {
  const STORAGE_KEY = "control_gastos_proyectos_v4";
  const CACHE_BUSTER_KEY = "_cgts";
  const LOCAL_API_BASE = "http://127.0.0.1:8080/api";
  const SCAN_PORTS = [8080, 8081, 8082, 8083, 8084, 8085, 8086, 8087, 8088, 8089];
  const hostName = (window.location && window.location.hostname ? String(window.location.hostname) : "").toLowerCase();
  const isLocalHost = hostName === "localhost" || hostName === "127.0.0.1";
  const isFileLikeOrigin = !window.location || window.location.origin === "null" || window.location.protocol === "file:";
  const SAME_PATH_API_BASE =
    window.location.origin && window.location.origin !== "null"
      ? `${window.location.origin}${window.location.pathname.replace(/[^/]*$/, "")}api`
      : "";
  const SAME_ORIGIN_API_BASE =
    window.location.origin && window.location.origin !== "null" ? `${window.location.origin}/api` : "";

  const configuredBase = String(window.CONTROL_GASTOS_API_URL || "").trim().replace(/\/+$/, "");
  const CURRENT_SCOPE_KEY = String(window.CONTROL_GASTOS_SCOPE_KEY || "").trim() || "operaciones";

  const candidateBases = [];

  function addCandidateBase(base) {
    if (!base) return;
    const normalized = String(base).trim().replace(/\/+$/, "");
    if (!normalized) return;
    if (!candidateBases.includes(normalized)) candidateBases.push(normalized);
  }

  addCandidateBase(configuredBase);
  addCandidateBase(SAME_PATH_API_BASE);
  addCandidateBase(SAME_ORIGIN_API_BASE);
  if (isLocalHost || isFileLikeOrigin) {
    addCandidateBase(LOCAL_API_BASE);
    SCAN_PORTS.forEach((port) => addCandidateBase(`http://127.0.0.1:${port}/api`));
  }

  let apiBase = candidateBases[0] || LOCAL_API_BASE;

  let mode = "local";
  let stateVersion = "";
  let saveQueue = Promise.resolve();
  let accessPolicy = null;
  let policyLoadPromise = null;

  const ID_KEYS = ["id", "_id", "key"];
  const ARRAY_FIELDS_WITH_ID = ["clients", "projects", "expenses", "incomes", "incomePlans", "expensePlans"];
  const ARRAY_FIELDS_BY_VALUE = ["categories", "projectTypeCatalog"];

  function normalizeArray(value) {
    return Array.isArray(value) ? value : [];
  }

  function normalizeObject(value) {
    return value && typeof value === "object" && !Array.isArray(value) ? value : {};
  }

  function isPlainObject(value) {
    return value && typeof value === "object" && !Array.isArray(value);
  }

  function clone(value) {
    return JSON.parse(JSON.stringify(value || {}));
  }

  function normalizeVersion(value) {
    const raw = String(value || "").trim();
    if (!raw) return "";
    return raw.replace(/^"+|"+$/g, "");
  }

  function updateStateVersion(payload) {
    if (!payload || typeof payload !== "object" || Array.isArray(payload)) return stateVersion;
    const nextVersion = normalizeVersion(payload.version);
    if (nextVersion) {
      stateVersion = nextVersion;
    }
    return stateVersion;
  }

  function versionHeaders() {
    if (!stateVersion) return {};
    return {
      "If-Match": stateVersion,
      "X-Control-Gastos-Version": stateVersion,
    };
  }

  function normalizeRemoteState(remoteState) {
    if (isPlainObject(remoteState)) return remoteState;
    if (typeof remoteState === "string") {
      try {
        const parsed = JSON.parse(remoteState);
        return isPlainObject(parsed) ? parsed : null;
      } catch {
        return null;
      }
    }
    return null;
  }

  function getRecordId(record) {
    if (!record || typeof record !== "object" || Array.isArray(record)) return "";
    for (const key of ID_KEYS) {
      const candidate = record[key];
      if (candidate !== undefined && candidate !== null && String(candidate).trim() !== "") {
        return String(candidate);
      }
    }
    return "";
  }

  function uniqueStringArray(value) {
    return [...new Set(normalizeArray(value).map((item) => String(item || "").trim()).filter(Boolean))];
  }

  function mergeArrayById(remoteRecords, localRecords) {
    const remote = normalizeArray(remoteRecords).filter((record) => record !== undefined && record !== null);
    const local = normalizeArray(localRecords).filter((record) => record !== undefined && record !== null);
    const mergedById = new Map();
    const baseOrder = [];

    remote.forEach((record) => {
      const id = getRecordId(record);
      if (!id || !isPlainObject(record)) {
        baseOrder.push(clone(record));
        return;
      }
      mergedById.set(id, clone(record));
      baseOrder.push({ __id: id });
    });

    local.forEach((record) => {
      const id = getRecordId(record);
      if (!id || !isPlainObject(record)) return;
      const existing = mergedById.get(id);
      mergedById.set(id, existing ? { ...existing, ...record } : clone(record));
      if (!baseOrder.some((entry) => entry && entry.__id === id)) {
        baseOrder.push({ __id: id });
      }
    });

    const merged = [];
    const used = new Set();
    baseOrder.forEach((entry) => {
      if (entry && entry.__id) {
        const id = entry.__id;
        if (used.has(id)) return;
        used.add(id);
        merged.push(mergedById.get(id));
      } else {
        if (entry && isPlainObject(entry) && Object.keys(entry).length > 0) {
          merged.push(clone(entry));
          return;
        }
        if (!used.has(entry)) {
          used.add(entry);
          merged.push(clone(entry));
        }
      }
    });

    mergedById.forEach((record, id) => {
      if (!used.has(id)) {
        merged.push(record);
      }
    });

    return merged;
  }

  function mergeCategoryArrays(remoteValues, localValues) {
    const merged = uniqueStringArray([...remoteValues, ...localValues]);
    merged.sort((a, b) => a.localeCompare(b, "es", { sensitivity: "base" }));
    return merged;
  }

  function mergeSubcategoryCatalog(remoteSubcategories, localSubcategories) {
    const remote = normalizeObject(remoteSubcategories);
    const local = normalizeObject(localSubcategories);
    const keys = new Set([...Object.keys(remote), ...Object.keys(local)]);
    const merged = {};
    keys.forEach((key) => {
      merged[key] = mergeCategoryArrays(remote[key], local[key]);
    });
    return merged;
  }

  function mergeStatePayload(remoteState, localState) {
    const remote = normalizeObject(remoteState);
    const local = normalizeObject(localState);
    const merged = clone(remote);

    ARRAY_FIELDS_WITH_ID.forEach((field) => {
      merged[field] = mergeArrayById(remote[field], local[field]);
    });

    ARRAY_FIELDS_BY_VALUE.forEach((field) => {
      merged[field] = mergeCategoryArrays(remote[field], local[field]);
    });

    merged.subcategoriesByCategory = mergeSubcategoryCatalog(remote.subcategoriesByCategory, local.subcategoriesByCategory);

    Object.keys(local).forEach((key) => {
      if (merged[key] === undefined || merged[key] === null) {
        merged[key] = clone(local[key]);
        return;
      }

      if (Array.isArray(local[key]) && !Array.isArray(remote[key])) {
        merged[key] = clone(local[key]);
        return;
      }

      if (isPlainObject(local[key]) && !isPlainObject(remote[key])) {
        merged[key] = clone(local[key]);
        return;
      }
    });

    return merged;
  }

  function samePayload(left, right) {
    return JSON.stringify(left || {}) === JSON.stringify(right || {});
  }

  function readLocalState() {
    if (accessPolicy && !canViewCurrentScope()) {
      return {};
    }

    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return {};
      const parsed = JSON.parse(raw);
      return parsed && typeof parsed === "object" && !Array.isArray(parsed) ? parsed : {};
    } catch {
      return {};
    }
  }

  function writeLocalState(payload) {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(payload || {}));
  }

  function getScopePermission(policy, scopeKey) {
    const safePolicy = policy && typeof policy === "object" ? policy : null;
    if (!safePolicy) return null;
    const scopes = safePolicy.scopes && typeof safePolicy.scopes === "object" ? safePolicy.scopes : {};
    const requestedScope = String(scopeKey || "").trim();
    if (requestedScope && scopes[requestedScope] && typeof scopes[requestedScope] === "object") {
      return scopes[requestedScope];
    }
    if (scopes.module && typeof scopes.module === "object") {
      return scopes.module;
    }
    return null;
  }

  function canViewCurrentScope() {
    if (!accessPolicy) return true;
    const permission = getScopePermission(accessPolicy, CURRENT_SCOPE_KEY);
    return Boolean(permission && permission.can_view);
  }

  function canEditCurrentScope() {
    if (!accessPolicy) return true;
    const permission = getScopePermission(accessPolicy, CURRENT_SCOPE_KEY);
    return Boolean(permission && permission.can_edit);
  }

  function ensureViewPermission() {
    if (canViewCurrentScope()) return;
    try {
      localStorage.removeItem(STORAGE_KEY);
    } catch {
      // ignore
    }
    throw new Error(`Sin permiso de visualizacion para la seccion "${CURRENT_SCOPE_KEY}".`);
  }

  function ensureEditPermission() {
    if (canEditCurrentScope()) return;
    throw new Error(`Sin permiso de edicion para la seccion "${CURRENT_SCOPE_KEY}".`);
  }

  async function request(base, path, options = {}) {
    const timeoutMs = Number.isFinite(options.timeoutMs) ? Number(options.timeoutMs) : 2000;
    const method = String(options.method || "GET").toUpperCase();
    let requestPath = path;
    if (method === "GET") {
      const sep = requestPath.includes("?") ? "&" : "?";
      requestPath = `${requestPath}${sep}${CACHE_BUSTER_KEY}=${Date.now()}`;
    }

    const controller = new AbortController();
    const timeout = setTimeout(() => {
      controller.abort();
    }, timeoutMs);

    let response;
    try {
      response = await fetch(`${base}${requestPath}`, {
        method,
        headers: {
          "X-App-Scope": CURRENT_SCOPE_KEY,
          "Content-Type": "application/json",
          ...(options.headers || {}),
        },
        body: options.body,
        cache: "no-store",
        signal: options.signal || controller.signal,
      });
    } finally {
      clearTimeout(timeout);
    }

    if (!response.ok) {
      const text = await response.text().catch(() => "");
      let payload = null;
      if (text) {
        try {
          payload = JSON.parse(text);
        } catch {
          payload = null;
        }
      }

      const errorMessage =
        payload && typeof payload === "object" && payload.error
          ? String(payload.error)
          : text || `HTTP ${response.status}`;
      const error = new Error(errorMessage);
      error.status = response.status;
      error.payload = payload;
      throw error;
    }

    const text = await response.text();
    try {
      return text ? JSON.parse(text) : {};
    } catch {
      throw new Error("Respuesta JSON invalida del API.");
    }
  }

  async function requestAny(path, options = {}) {
    let lastError = null;
    const tried = [];
    for (const base of [apiBase, ...candidateBases.filter((candidate) => candidate !== apiBase)]) {
      if (!base || tried.includes(base)) continue;
      tried.push(base);
      try {
        const result = await request(base, path, options);
        if (options.expectStateEnvelope) {
          const isObjectResult = result && typeof result === "object" && !Array.isArray(result);
          if (!isObjectResult || !Object.prototype.hasOwnProperty.call(result, "state")) {
            throw new Error("Respuesta no corresponde a API de estado.");
          }
        }
        updateStateVersion(result);
        apiBase = base;
        mode = "remote";
        return result;
      } catch (error) {
        lastError = error;
      }
    }
    mode = "local";
    throw lastError || new Error("No se pudo conectar al API.");
  }

  async function loadPolicy() {
    try {
      const payload = await requestAny("/policy");
      if (payload && typeof payload === "object" && payload.ok) {
        accessPolicy = payload;
      }
      return accessPolicy;
    } catch {
      // Compatibilidad hacia atras: si el endpoint policy no existe, no bloquear.
      accessPolicy = null;
      return null;
    }
  }

  async function ensurePolicyLoaded() {
    if (accessPolicy) {
      return accessPolicy;
    }

    if (policyLoadPromise) {
      return policyLoadPromise;
    }

    policyLoadPromise = loadPolicy()
      .catch(() => null)
      .finally(() => {
        policyLoadPromise = null;
      });
    return policyLoadPromise;
  }

  async function putStateToApi(nextState, localSourceState = nextState) {
    const safePayload = isPlainObject(nextState) ? nextState : {};
    try {
      const result = await requestAny("/state", {
        method: "PUT",
        headers: {
          ...versionHeaders(),
        },
        body: JSON.stringify(safePayload),
      });
      updateStateVersion(result);
      return safePayload;
    } catch (error) {
      if (Number(error?.status) !== 409) {
        throw error;
      }

      const remote = await requestAny("/state", { expectStateEnvelope: true });
      const remoteState = normalizeRemoteState(remote?.state);
      const mergeBase = isPlainObject(localSourceState) ? localSourceState : {};
      const mergedState = remoteState ? mergeStatePayload(remoteState, mergeBase) : mergeStatePayload({}, mergeBase);

      const retryResult = await requestAny("/state", {
        method: "PUT",
        headers: {
          ...versionHeaders(),
        },
        body: JSON.stringify(mergedState),
      });
      updateStateVersion(retryResult);
      return mergedState;
    }
  }

  async function uploadLocalStateToApi() {
    await ensurePolicyLoaded();
    ensureEditPermission();

    const localState = readLocalState();
    const remote = await requestAny("/state", { expectStateEnvelope: true });
    const remoteState = normalizeRemoteState(remote?.state);
    const mergedState = remoteState
      ? mergeStatePayload(remoteState, localState)
      : mergeStatePayload({}, localState);

    const savedState = await putStateToApi(mergedState, localState);
    writeLocalState(savedState);
    return savedState;
  }

  async function syncState() {
    await ensurePolicyLoaded();
    ensureViewPermission();

    const localState = readLocalState();
    try {
      const remote = await requestAny("/state", { expectStateEnvelope: true });
      const remoteState = normalizeRemoteState(remote?.state);
      if (remoteState) {
        const mergedState = mergeStatePayload(remoteState, localState);
        if (!samePayload(mergedState, remoteState)) {
          try {
            const savedState = await putStateToApi(mergedState, localState);
            writeLocalState(savedState);
            return savedState;
          } catch {
            // fallback: keep merged snapshot locally if PUT fails
          }
        }
        writeLocalState(mergedState);
        return mergedState;
      }

      if (Object.keys(localState).length) {
        const mergedState = mergeStatePayload({}, localState);
        const savedState = await putStateToApi(mergedState, localState);
        writeLocalState(savedState);
        return savedState;
      }

      return localState;
    } catch {
      return localState;
    }
  }

  function saveState(payload) {
    if (!payload || typeof payload !== "object" || Array.isArray(payload)) {
      return Promise.resolve(false);
    }
    writeLocalState(payload);

    const snapshot = JSON.parse(JSON.stringify(payload));
    saveQueue = saveQueue
      .catch(() => undefined)
      .then(async () => {
        try {
          await ensurePolicyLoaded();
          ensureEditPermission();
          const savedState = await putStateToApi(snapshot, snapshot);
          if (!samePayload(savedState, snapshot)) {
            writeLocalState(savedState);
          }
          mode = "remote";
          return true;
        } catch {
          mode = "local";
          return false;
        }
      });
    return saveQueue;
  }

  const ready = syncState();

  window.controlGastosDb = {
    STORAGE_KEY,
    API_BASE: apiBase,
    ready,
    syncState,
    syncStateFromBrowser: uploadLocalStateToApi,
    saveState,
    readLocalState,
    getPolicy() {
      return accessPolicy;
    },
    canViewCurrentScope,
    canEditCurrentScope,
    getScopeKey() {
      return CURRENT_SCOPE_KEY;
    },
    getApiBase() {
      return apiBase;
    },
    getMode() {
      return mode;
    },
  };
})();
