const LEGACY_STORAGE_KEY = "empalmes_control_v1";
const LEGACY_WORKFLOW_STORAGE_KEY = "empalmes_workflow_v1";
const LOCAL_CASES_BACKUP_KEY = "empalmes_cases_backup_v1";
const LOCAL_WORKFLOW_BACKUP_KEY = "empalmes_workflow_backup_v1";
const LOCAL_MINUTE_MEETINGS_BACKUP_KEY = "empalmes_minute_meetings_backup_v1";
const SAVE_DEBOUNCE_MS = 250;
const CONFIGURED_API_BASE = String(window.EMPALMES_API_URL || "").trim().replace(/\/+$/, "");
const SAME_PATH_API_BASE = window.location && window.location.origin && window.location.origin !== "null"
  ? `${window.location.origin}${window.location.pathname.replace(/[^/]*$/, "")}api`
  : "";
const API_BASE_PATH = CONFIGURED_API_BASE || SAME_PATH_API_BASE || "/api";

const form = document.querySelector("#case-form");
const casesBody = document.querySelector("#cases-body");
const rowTemplate = document.querySelector("#row-template");
const formTitle = document.querySelector("#form-title");
const saveBtn = document.querySelector("#save-btn");
const cancelEditBtn = document.querySelector("#cancel-edit");
const searchInput = document.querySelector("#search");
const filterEstado = document.querySelector("#filter-estado");
const clearDashboardFiltersBtn = document.querySelector("#clear-dashboard-filters");
const exportCsvBtn = document.querySelector("#export-csv");
const openFormBtn = document.querySelector("#open-form");
const goDashboardBtn = document.querySelector("#go-dashboard");
const checkDbConnectionBtn = document.querySelector("#check-db-connection");
const dbConnectionStatus = document.querySelector("#db-connection-status");
const dbConnectionDot = document.querySelector("#db-connection-dot");
const navButtons = Array.from(document.querySelectorAll(".nav-btn"));
const dashboardView = document.querySelector("#view-dashboard");
const seguimientoView = document.querySelector("#view-seguimiento");
const calendarioView = document.querySelector("#view-calendario");
const minutaView = document.querySelector("#view-minuta");
const ingresoView = document.querySelector("#view-ingreso");
const statusHistoryBody = document.querySelector("#status-history-body");
const statusMovesBody = document.querySelector("#status-moves-body");
const refreshStatusMovesBtn = document.querySelector("#refresh-status-moves");
const showTransitionsOnlyToggle = document.querySelector("#show-transitions-only");
const alertsBody = document.querySelector("#alerts-body");
const exportAlertsBtn = document.querySelector("#export-alerts");
const exportExecutivePdfBtn = document.querySelector("#export-executive-pdf");
const calendarMonthLabel = document.querySelector("#calendar-month-label");
const calendarPrevMonthBtn = document.querySelector("#calendar-prev-month");
const calendarNextMonthBtn = document.querySelector("#calendar-next-month");
const calendarTodayBtn = document.querySelector("#calendar-today");
const calendarStateFilter = document.querySelector("#calendar-state-filter");
const calendarGrid = document.querySelector("#calendar-grid");
const calendarUnscheduledBody = document.querySelector("#calendar-unscheduled-body");
const workflowBody = document.querySelector("#workflow-body");
const addWorkflowRowBtn = document.querySelector("#add-workflow-row");
const saveWorkflowBtn = document.querySelector("#save-workflow");
const resetWorkflowBtn = document.querySelector("#reset-workflow");
const inicioPlanificadoInput = document.querySelector("#inicioPlanificado");
const finPlanificadoInput = document.querySelector("#finPlanificado");
const regionSelect = document.querySelector("#region");
const comunaSelect = document.querySelector("#comunaCiudad");
const observacionesHistory = document.querySelector("#observaciones-historial");
const factibilidadPdfInput = document.querySelector("#factibilidadPdfFiles");
const factibilidadFilesList = document.querySelector("#factibilidad-files-list");
const minuteForm = document.querySelector("#minute-form");
const minuteBody = document.querySelector("#minute-body");
const minuteMeetingDateInput = document.querySelector("#minute-meeting-date");
const minuteMeetingClientInput = document.querySelector("#minute-meeting-client");
const minuteMeetingTitleInput = document.querySelector("#minute-meeting-title");
const minuteAttendeesInput = document.querySelector("#minute-attendees");
const minuteSummaryInput = document.querySelector("#minute-summary");
const minuteOtherAgreementsInput = document.querySelector("#minute-other-agreements");
const minuteGeneralCommitmentsInput = document.querySelector("#minute-general-commitments");
const minuteClearBtn = document.querySelector("#minute-clear-btn");
const minuteSearchInput = document.querySelector("#minute-search");
const minuteFilterEstado = document.querySelector("#minute-filter-estado");
const minuteHistoryBody = document.querySelector("#minute-history-body");
const minuteExportPdfBtn = document.querySelector("#minute-export-pdf");
const minuteNewBtn = document.querySelector("#minute-new-btn");

const chartResumen = document.querySelector("#chart-resumen");
const chartEstados = document.querySelector("#chart-estados");
const pillCiclo = document.querySelector("#pill-ciclo");
const pillSla = document.querySelector("#pill-sla");

const FACTIBILIDAD_MAX_FILE_SIZE_BYTES = 20 * 1024 * 1024;

const DEFAULT_WORKFLOW_RULES = [
  { from: "En proceso de Ingreso", to: "Ingresado", maxDias: 5 },
  { from: "Ingresado", to: "Factibilidad", maxDias: 10 },
  { from: "Factibilidad", to: "Presupuesto", maxDias: 5 },
  { from: "Presupuesto", to: "En cordinacion", maxDias: 3 },
  { from: "En cordinacion", to: "Conectado", maxDias: 10 }
];

const LEGACY_ESTADOS = [
  "En proceso de Ingreso",
  "Ingresado",
  "Revisión",
  "Observado",
  "Factibilidad",
  "Presupuesto",
  "En cordinacion",
  "Conectado"
];

const SYSTEM_EXTRA_STATES = ["Observado"];

const ESTADO_INICIAL = DEFAULT_WORKFLOW_RULES[0].from;
const VIEW_NAMES = ["dashboard", "seguimiento", "calendario", "minuta", "ingreso"];
const VIEW_SCOPE_MAP = {
  dashboard: "dashboard",
  seguimiento: "seguimiento",
  calendario: "calendario",
  minuta: "reportes",
  ingreso: "ingreso",
};
const REGION_COMUNAS = Array.isArray(window.CHILE_REGIONES_COMUNAS) ? window.CHILE_REGIONES_COMUNAS : [];
const REGION_INDEX = REGION_COMUNAS.map((entry) => ({
  region: String(entry.region || "").trim(),
  comunas: Array.isArray(entry.comunas) ? entry.comunas.map((comuna) => String(comuna || "").trim()).filter(Boolean) : []
})).filter((entry) => entry.region);

const REGION_BY_KEY = new Map(
  REGION_INDEX.map((entry) => [normalizeText(entry.region), entry.region])
);

const COMUNA_BY_REGION_KEY = new Map(
  REGION_INDEX.map((entry) => [
    entry.region,
    new Map(entry.comunas.map((comuna) => [normalizeText(comuna), comuna]))
  ])
);

let state = {
  cases: [],
  workflowRules: [],
  minuteMeetings: [],
  minuteDraft: null,
  editingId: null,
  currentView: "dashboard",
  lastSyncError: ""
};

let calendarMonthCursor = getMonthStart();

let syncTimers = {
  cases: null,
  workflow: null
};

let accessPolicy = null;

function clearLegacyStorage() {
  try {
    localStorage.removeItem(LEGACY_STORAGE_KEY);
    localStorage.removeItem(LEGACY_WORKFLOW_STORAGE_KEY);
  } catch (error) {
    console.warn("No se pudieron limpiar llaves legacy de localStorage", error);
  }
}

function readLocalArray(key) {
  try {
    const raw = localStorage.getItem(key);
    if (!raw) return [];
    const parsed = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed : [];
  } catch (error) {
    console.warn(`No se pudo leer respaldo local (${key})`, error);
    return [];
  }
}

function writeLocalArray(key, value) {
  try {
    localStorage.setItem(key, JSON.stringify(Array.isArray(value) ? value : []));
  } catch (error) {
    console.warn(`No se pudo guardar respaldo local (${key})`, error);
  }
}

function readLocalBackup() {
  return {
    cases: readLocalArray(LOCAL_CASES_BACKUP_KEY),
    workflowRules: readLocalArray(LOCAL_WORKFLOW_BACKUP_KEY),
    minuteMeetings: readLocalArray(LOCAL_MINUTE_MEETINGS_BACKUP_KEY)
  };
}

function writeLocalBackup(next = {}) {
  if (Object.prototype.hasOwnProperty.call(next, "cases")) {
    writeLocalArray(LOCAL_CASES_BACKUP_KEY, next.cases);
  }
  if (Object.prototype.hasOwnProperty.call(next, "workflowRules")) {
    writeLocalArray(LOCAL_WORKFLOW_BACKUP_KEY, next.workflowRules);
  }
  if (Object.prototype.hasOwnProperty.call(next, "minuteMeetings")) {
    writeLocalArray(LOCAL_MINUTE_MEETINGS_BACKUP_KEY, next.minuteMeetings);
  }
}

function getScopePermission(scopeKey) {
  if (!accessPolicy || typeof accessPolicy !== "object") return null;
  const scopes = accessPolicy.scopes && typeof accessPolicy.scopes === "object" ? accessPolicy.scopes : {};
  const normalizedScope = String(scopeKey || "").trim();
  if (normalizedScope && scopes[normalizedScope] && typeof scopes[normalizedScope] === "object") {
    return scopes[normalizedScope];
  }
  if (scopes.module && typeof scopes.module === "object") {
    return scopes.module;
  }
  return null;
}

function canUseScope(scopeKey, ability = "view") {
  if (!accessPolicy) return true;
  const permission = getScopePermission(scopeKey);
  if (!permission) return false;
  if (ability === "edit") return Boolean(permission.can_edit);
  return Boolean(permission.can_view);
}

function scopeByPath(path, method = "GET") {
  const safePath = String(path || "");
  const safeMethod = String(method || "GET").toUpperCase();
  if (safePath.startsWith("/state/workflow")) return "workflow";
  if (safePath.startsWith("/state/minute")) return "reportes";
  if (safePath.startsWith("/state/cases")) return safeMethod === "GET" ? "dashboard" : "ingreso";
  if (safePath.startsWith("/report/executive")) return "reportes";
  if (safePath.startsWith("/health")) return "module";
  if (safePath.startsWith("/state")) {
    return VIEW_SCOPE_MAP[state.currentView] || "dashboard";
  }
  return "module";
}

async function loadAccessPolicy() {
  const response = await fetch(buildApiUrl("/policy"), { method: "GET" });
  const contentType = String(response.headers.get("content-type") || "");
  const payload = contentType.includes("application/json") ? await response.json() : null;

  if (!response.ok) {
    const message = payload?.error || payload?.detail || `${response.status} ${response.statusText}`;
    throw new Error(message);
  }

  if (!payload || typeof payload !== "object" || !payload.ok) {
    throw new Error("No se pudo cargar politica de permisos.");
  }

  accessPolicy = payload;
  return payload;
}

async function apiRequest(path, options = {}) {
  const hasBody = typeof options.body !== "undefined";
  const method = String(options.method || "GET").toUpperCase();
  const scopeKey = scopeByPath(path, method);
  const skipPolicyCheck = options.skipPolicyCheck === true;

  if (!skipPolicyCheck) {
    const ability = method === "GET" ? "view" : "edit";
    if (!canUseScope(scopeKey, ability)) {
      const abilityLabel = ability === "edit" ? "edicion" : "visualizacion";
      throw new Error(`Sin permiso de ${abilityLabel} para ${scopeKey}.`);
    }
  }

  const headers = hasBody
    ? { "Content-Type": "application/json", "X-App-Scope": scopeKey, ...(options.headers || {}) }
    : { "X-App-Scope": scopeKey, ...(options.headers || {}) };
  const response = await fetch(buildApiUrl(path), { ...options, headers });
  const contentType = String(response.headers.get("content-type") || "");
  const payload = contentType.includes("application/json")
    ? await response.json()
    : null;

  if (!response.ok) {
    const message = payload?.error || payload?.detail || `${response.status} ${response.statusText}`;
    throw new Error(message);
  }

  return payload;
}

function buildApiUrl(path) {
  const safePath = String(path || "");
  const normalizedPath = safePath.startsWith("/") ? safePath : `/${safePath}`;
  return `${API_BASE_PATH}${normalizedPath}`;
}

function setDbConnectionStatus(message, level = "idle") {
  if (!dbConnectionStatus) return;
  dbConnectionStatus.textContent = message;
  dbConnectionStatus.classList.remove(
    "db-connection-status--idle",
    "db-connection-status--checking",
    "db-connection-status--ok",
    "db-connection-status--error"
  );
  dbConnectionStatus.classList.add(`db-connection-status--${level}`);

  if (!dbConnectionDot) return;
  dbConnectionDot.classList.remove(
    "db-connection-dot--idle",
    "db-connection-dot--checking",
    "db-connection-dot--ok",
    "db-connection-dot--error"
  );
  dbConnectionDot.classList.add(`db-connection-dot--${level}`);
}

async function checkDatabaseConnection() {
  if (!checkDbConnectionBtn) return;

  const previousLabel = checkDbConnectionBtn.textContent;
  checkDbConnectionBtn.disabled = true;
  checkDbConnectionBtn.textContent = "Verificando...";
  setDbConnectionStatus("Verificando conexion con base de datos...", "checking");

  try {
    const payload = await apiRequest("/health", { method: "GET" });
    if (!payload?.ok) {
      throw new Error(payload?.error || "Respuesta de salud inválida.");
    }

    const dbName = payload.database || "empalmes";
    const when = payload.timestamp
      ? new Date(payload.timestamp).toLocaleString("es-CL")
      : "";
    setDbConnectionStatus(`Conexión OK (${dbName})${when ? ` | ${when}` : ""}`, "ok");
    clearSyncError();
  } catch (error) {
    setDbConnectionStatus(`Sin conexión: ${error?.message || error}`, "error");
  } finally {
    checkDbConnectionBtn.disabled = false;
    checkDbConnectionBtn.textContent = previousLabel;
  }
}

function showSyncErrorOnce(context, error) {
  const message = `${context}: ${error?.message || error}`;
  console.error(context, error);
  if (state.lastSyncError === message) return;
  state.lastSyncError = message;
  window.alert(`${context}. Revisa la conexion con la base de datos.`);
}

function clearSyncError() {
  state.lastSyncError = "";
}

function setView(view) {
  const safeView = VIEW_NAMES.includes(view) ? view : "dashboard";
  const safeScope = VIEW_SCOPE_MAP[safeView] || "dashboard";
  if (!canUseScope(safeScope, "view")) {
    const firstAllowed = VIEW_NAMES.find((candidate) => canUseScope(VIEW_SCOPE_MAP[candidate], "view"));
    if (!firstAllowed) {
      window.alert("Tu usuario no tiene permisos de visualizacion para este modulo.");
      return;
    }
    return setView(firstAllowed);
  }

  state.currentView = safeView;

  if (dashboardView) dashboardView.hidden = safeView !== "dashboard";
  if (seguimientoView) seguimientoView.hidden = safeView !== "seguimiento";
  if (calendarioView) calendarioView.hidden = safeView !== "calendario";
  if (minutaView) minutaView.hidden = safeView !== "minuta";
  if (ingresoView) ingresoView.hidden = safeView !== "ingreso";

  navButtons.forEach((button) => {
    button.classList.toggle("is-active", button.dataset.navView === safeView);
  });

  if (safeView === "calendario") {
    renderCalendar();
  }
}

function applyPolicyToNavigation() {
  navButtons.forEach((button) => {
    const view = button.dataset.navView || "";
    const scope = VIEW_SCOPE_MAP[view] || "dashboard";
    const allowed = canUseScope(scope, "view");
    button.hidden = !allowed;
    button.disabled = !allowed;
  });
}

function localDateForInput(date = new Date()) {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
  return local.toISOString().slice(0, 10);
}

function localDateTimeForInput(date = new Date()) {
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
  return local.toISOString().slice(0, 16);
}

function getMonthStart(date = new Date()) {
  const safeDate = date instanceof Date && !Number.isNaN(date.getTime()) ? date : new Date();
  return new Date(safeDate.getFullYear(), safeDate.getMonth(), 1);
}

function parseDateOnly(value) {
  if (!value) return null;
  const [year, month, day] = value.split("-").map(Number);
  if (!year || !month || !day) return null;
  return new Date(year, month - 1, day, 0, 0, 0, 0);
}

function parseDateTime(value) {
  if (!value) return null;
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return null;
  return date;
}

function dateToInputValue(date) {
  if (!(date instanceof Date) || Number.isNaN(date.getTime())) return "";
  const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000);
  return local.toISOString().slice(0, 10);
}

function normalizeText(value) {
  return String(value || "")
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .trim();
}

function resolveRegionName(value) {
  const key = normalizeText(value);
  return REGION_BY_KEY.get(key) || "";
}

function resolveComunaName(regionValue, comunaValue) {
  const regionName = resolveRegionName(regionValue);
  if (!regionName) return "";
  const key = normalizeText(comunaValue);
  return COMUNA_BY_REGION_KEY.get(regionName)?.get(key) || "";
}

function inferRegionByComuna(comunaValue) {
  const key = normalizeText(comunaValue);
  if (!key) return "";
  for (const entry of REGION_INDEX) {
    if (COMUNA_BY_REGION_KEY.get(entry.region)?.has(key)) {
      return entry.region;
    }
  }
  return "";
}

function parseLegacyAddress(direccion) {
  const raw = String(direccion || "").trim();
  if (!raw) {
    return {
      calle: "",
      numero: "",
      comunaCiudad: "",
      region: ""
    };
  }

  const parts = raw.split(",").map((part) => part.trim()).filter(Boolean);
  if (!parts.length) {
    return {
      calle: raw,
      numero: "",
      comunaCiudad: "",
      region: ""
    };
  }

  const [first = "", second = "", ...tail] = parts;
  return {
    calle: first,
    numero: second,
    comunaCiudad: tail.join(", "),
    region: ""
  };
}

function composeAddress(record) {
  const street = [record.calle, record.numero].filter(Boolean).join(" ").trim();
  return [street, record.comunaCiudad, record.region].filter(Boolean).join(", ");
}

function cloneWorkflowRules(rules = DEFAULT_WORKFLOW_RULES) {
  return rules.map((rule) => ({
    from: String(rule.from || "").trim(),
    to: String(rule.to || "").trim(),
    maxDias: Number(rule.maxDias || 0)
  }));
}

function sanitizeWorkflowRule(rule) {
  const from = String(rule?.from || "").trim();
  const to = String(rule?.to || "").trim();
  const maxDias = Number(rule?.maxDias);
  if (!from || !to || !Number.isFinite(maxDias) || maxDias <= 0) return null;
  return {
    from,
    to,
    maxDias: Math.round(maxDias)
  };
}

function collectStatesFromRules(rules) {
  const states = [];
  rules.forEach((rule) => {
    const from = String(rule.from || "").trim();
    const to = String(rule.to || "").trim();
    if (from && !states.includes(from)) states.push(from);
    if (to && !states.includes(to)) states.push(to);
  });
  return states;
}

function getConfiguredRules() {
  if (Array.isArray(state.workflowRules) && state.workflowRules.length) {
    return state.workflowRules;
  }
  return cloneWorkflowRules(DEFAULT_WORKFLOW_RULES);
}

function getConfiguredStates(includeCaseStatuses = false) {
  const states = collectStatesFromRules(getConfiguredRules());
  if (includeCaseStatuses) {
    state.cases.forEach((record) => {
      const status = String(record.estado || "").trim();
      if (status && !states.includes(status)) states.push(status);
    });
  }
  SYSTEM_EXTRA_STATES.forEach((status) => {
    if (states.includes(status)) return;
    const closedIndex = states.findIndex((item) => item === "Conectado");
    if (closedIndex >= 0) {
      states.splice(closedIndex, 0, status);
      return;
    }
    states.push(status);
  });
  if (!states.length) states.push(ESTADO_INICIAL);
  return states;
}

function getInitialStatus() {
  return getConfiguredStates()[0] || ESTADO_INICIAL;
}

function getClosedStatus() {
  const states = getConfiguredStates();
  if (states.includes("Conectado")) return "Conectado";
  return states[states.length - 1] || "Conectado";
}

function getWorkflowRuleByFrom(status) {
  const target = String(status || "").trim();
  if (!target) return null;
  return getConfiguredRules().find((rule) => rule.from === target) || null;
}

function getAllowedNextStatuses(currentStatus) {
  const normalized = normalizeEstado(currentStatus, { allowUnknown: true });
  const observedStatus = "Observado";
  const closedStatus = getClosedStatus();
  if (normalized === closedStatus) {
    return [];
  }

  const options = [];
  const rule = getWorkflowRuleByFrom(normalized);
  const nextFromRule = rule ? String(rule.to || "").trim() : "";
  if (nextFromRule) options.push(nextFromRule);

  if (normalized !== observedStatus && !options.includes(observedStatus)) {
    options.push(observedStatus);
  }

  if (normalized === observedStatus && options.length === 0) {
    const fallback = getConfiguredStates(true).find(
      (status) => status !== observedStatus && status !== closedStatus
    ) || getInitialStatus();
    if (fallback && fallback !== normalized) options.push(fallback);
  }

  return options;
}

function loadWorkflowRules(source = []) {
  const rules = Array.isArray(source)
    ? source.map(sanitizeWorkflowRule).filter(Boolean)
    : [];
  return rules.length ? rules : cloneWorkflowRules(DEFAULT_WORKFLOW_RULES);
}

async function saveWorkflowRulesNow() {
  try {
    await apiRequest("/state/workflow", {
      method: "PUT",
      body: JSON.stringify({ workflowRules: state.workflowRules })
    });
    writeLocalBackup({ workflowRules: state.workflowRules });
    clearSyncError();
  } catch (error) {
    writeLocalBackup({ workflowRules: state.workflowRules });
    showSyncErrorOnce("No se pudo guardar la configuracion de estados", error);
  }
}

function saveWorkflowRules() {
  writeLocalBackup({ workflowRules: state.workflowRules });
  if (syncTimers.workflow) clearTimeout(syncTimers.workflow);
  syncTimers.workflow = setTimeout(() => {
    syncTimers.workflow = null;
    saveWorkflowRulesNow();
  }, SAVE_DEBOUNCE_MS);
}

function renderEstadoOptions() {
  const statuses = getConfiguredStates(true);
  const currentFilter = filterEstado?.value || "";
  const currentFormStatus = form?.estado?.value || "";

  if (filterEstado) {
    filterEstado.innerHTML = "";
    const allOption = document.createElement("option");
    allOption.value = "";
    allOption.textContent = "Todos los estados";
    filterEstado.appendChild(allOption);
    statuses.forEach((status) => {
      const option = document.createElement("option");
      option.value = status;
      option.textContent = status;
      filterEstado.appendChild(option);
    });
    filterEstado.value = statuses.includes(currentFilter) ? currentFilter : "";
  }

  if (form?.estado) {
    form.estado.innerHTML = "";
    statuses.forEach((status) => {
      const option = document.createElement("option");
      option.value = status;
      option.textContent = status;
      form.estado.appendChild(option);
    });
    const fallback = getInitialStatus();
    form.estado.value = statuses.includes(currentFormStatus) ? currentFormStatus : fallback;
  }
}

function createWorkflowRow(rule = { from: "", to: "", maxDias: 5 }) {
  const tr = document.createElement("tr");
  tr.className = "row-item workflow-row";

  const tdFrom = document.createElement("td");
  const inputFrom = document.createElement("input");
  inputFrom.type = "text";
  inputFrom.maxLength = 80;
  inputFrom.value = String(rule.from || "");
  inputFrom.dataset.field = "from";
  tdFrom.appendChild(inputFrom);
  tr.appendChild(tdFrom);

  const tdTo = document.createElement("td");
  const inputTo = document.createElement("input");
  inputTo.type = "text";
  inputTo.maxLength = 80;
  inputTo.value = String(rule.to || "");
  inputTo.dataset.field = "to";
  tdTo.appendChild(inputTo);
  tr.appendChild(tdTo);

  const tdDias = document.createElement("td");
  const inputDias = document.createElement("input");
  inputDias.type = "number";
  inputDias.min = "1";
  inputDias.max = "365";
  inputDias.step = "1";
  inputDias.value = String(Number(rule.maxDias || 5));
  inputDias.dataset.field = "maxDias";
  tdDias.appendChild(inputDias);
  tr.appendChild(tdDias);

  const tdAction = document.createElement("td");
  const removeBtn = document.createElement("button");
  removeBtn.type = "button";
  removeBtn.className = "btn btn-mini";
  removeBtn.dataset.action = "remove-workflow-row";
  removeBtn.textContent = "Quitar";
  tdAction.appendChild(removeBtn);
  tr.appendChild(tdAction);

  return tr;
}

function renderWorkflowTable() {
  if (!workflowBody) return;
  workflowBody.innerHTML = "";
  const rules = getConfiguredRules();
  if (!rules.length) {
    workflowBody.appendChild(createWorkflowRow());
    return;
  }
  rules.forEach((rule) => {
    workflowBody.appendChild(createWorkflowRow(rule));
  });
}

function readWorkflowRulesFromTable() {
  if (!workflowBody) return [];
  const rows = Array.from(workflowBody.querySelectorAll("tr.workflow-row"));
  const rules = rows.map((row) => sanitizeWorkflowRule({
    from: row.querySelector('input[data-field="from"]')?.value || "",
    to: row.querySelector('input[data-field="to"]')?.value || "",
    maxDias: row.querySelector('input[data-field="maxDias"]')?.value || ""
  }));
  return rules.filter(Boolean);
}

function hasInvalidWorkflowRows() {
  if (!workflowBody) return false;
  const rows = Array.from(workflowBody.querySelectorAll("tr.workflow-row"));
  return rows.some((row) => {
    const from = String(row.querySelector('input[data-field="from"]')?.value || "").trim();
    const to = String(row.querySelector('input[data-field="to"]')?.value || "").trim();
    const maxDias = Number(row.querySelector('input[data-field="maxDias"]')?.value || "");
    return !from || !to || !Number.isFinite(maxDias) || maxDias <= 0;
  });
}

function refreshRegionOptions(selectedRegion = "", selectedComuna = "") {
  if (!regionSelect) return;
  const normalizedRegion = resolveRegionName(selectedRegion);
  regionSelect.innerHTML = "";

  const placeholder = document.createElement("option");
  placeholder.value = "";
  placeholder.textContent = "Seleccionar region";
  regionSelect.appendChild(placeholder);

  REGION_INDEX.forEach((entry) => {
    const option = document.createElement("option");
    option.value = entry.region;
    option.textContent = entry.region;
    regionSelect.appendChild(option);
  });

  regionSelect.value = normalizedRegion;
  refreshComunaOptions(normalizedRegion, selectedComuna);
}

function refreshComunaOptions(regionValue, selectedComuna = "") {
  if (!comunaSelect) return;
  const regionName = resolveRegionName(regionValue);
  const comunas = regionName
    ? (REGION_INDEX.find((entry) => entry.region === regionName)?.comunas || [])
    : [];

  comunaSelect.innerHTML = "";
  const placeholder = document.createElement("option");
  placeholder.value = "";
  placeholder.textContent = regionName ? "Seleccionar comuna" : "Seleccionar region primero";
  comunaSelect.appendChild(placeholder);

  comunas.forEach((comuna) => {
    const option = document.createElement("option");
    option.value = comuna;
    option.textContent = comuna;
    comunaSelect.appendChild(option);
  });

  comunaSelect.disabled = !regionName;
  if (!regionName) {
    comunaSelect.value = "";
    return;
  }

  const normalizedComuna = resolveComunaName(regionName, selectedComuna);
  comunaSelect.value = normalizedComuna || "";
}

function derivePlanDates(fechaSolicitud, plazoDias) {
  const start = parseDateOnly(fechaSolicitud);
  if (!start) {
    return {
      inicioPlanificado: "",
      finPlanificado: ""
    };
  }
  const days = Number(plazoDias);
  const safeDays = Number.isFinite(days) ? days : 0;
  const end = new Date(start.getTime());
  end.setDate(end.getDate() + safeDays);
  return {
    inicioPlanificado: dateToInputValue(start),
    finPlanificado: dateToInputValue(end)
  };
}

function formatDate(value) {
  const date = parseDateOnly(value) || parseDateTime(value);
  return date ? date.toLocaleDateString("es-CL") : "-";
}

function formatDateTime(value) {
  const date = parseDateTime(value);
  return date ? date.toLocaleString("es-CL") : "-";
}

function formatBytes(value) {
  const bytes = Number(value);
  if (!Number.isFinite(bytes) || bytes <= 0) return "0 B";
  const units = ["B", "KB", "MB", "GB"];
  const exponent = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);
  const amount = bytes / (1024 ** exponent);
  return `${amount.toFixed(exponent === 0 ? 0 : 1)} ${units[exponent]}`;
}

function normalizeFactibilidadPdfs(source) {
  if (!Array.isArray(source)) return [];
  return source
    .map((item) => {
      const id = String(item?.id || "").trim();
      if (!id) return null;
      const name = String(item?.name || `carta_${id}.pdf`).trim() || `carta_${id}.pdf`;
      const size = Number(item?.size || 0);
      const mime = String(item?.mime || "application/pdf").trim() || "application/pdf";
      const uploadedAt = parseDateTime(item?.uploadedAt)?.toISOString() || new Date().toISOString();
      return {
        id,
        name: name.toLowerCase().endsWith(".pdf") ? name : `${name}.pdf`,
        size: Number.isFinite(size) && size > 0 ? Math.round(size) : 0,
        mime,
        uploadedAt,
      };
    })
    .filter(Boolean);
}

function mergeFactibilidadPdfs(current, next) {
  const merged = new Map();
  normalizeFactibilidadPdfs(current).forEach((item) => {
    merged.set(item.id, item);
  });
  normalizeFactibilidadPdfs(next).forEach((item) => {
    merged.set(item.id, item);
  });
  return Array.from(merged.values())
    .sort((a, b) => new Date(b.uploadedAt).getTime() - new Date(a.uploadedAt).getTime());
}

function buildFactibilidadDownloadUrl(caseId, fileId) {
  const params = new URLSearchParams({
    case_id: String(caseId || "").trim(),
    file_id: String(fileId || "").trim(),
  });
  return buildApiUrl(`/files/factibilidad/download?${params.toString()}`);
}

function renderFactibilidadFiles(record = null) {
  if (!factibilidadFilesList) return;
  factibilidadFilesList.innerHTML = "";

  const caseId = String(record?.id || "").trim();
  const files = normalizeFactibilidadPdfs(record?.factibilidadPdfs || []);
  if (!caseId || files.length === 0) {
    const empty = document.createElement("div");
    empty.className = "factibilidad-files-empty";
    empty.textContent = "Sin cartas cargadas para este caso.";
    factibilidadFilesList.appendChild(empty);
    return;
  }

  files.forEach((file) => {
    const item = document.createElement("div");
    item.className = "factibilidad-file-item";

    const link = document.createElement("a");
    link.className = "factibilidad-file-link";
    link.href = buildFactibilidadDownloadUrl(caseId, file.id);
    link.target = "_blank";
    link.rel = "noopener noreferrer";
    link.textContent = file.name;
    item.appendChild(link);

    const meta = document.createElement("span");
    meta.className = "factibilidad-file-meta";
    meta.textContent = `${formatBytes(file.size)}${file.uploadedAt ? ` | ${formatDateTime(file.uploadedAt)}` : ""}`;
    item.appendChild(meta);

    factibilidadFilesList.appendChild(item);
  });
}

function openFactibilidadDownloads(record) {
  const caseId = String(record?.id || "").trim();
  const codigo = String(record?.codigo || "").trim();
  const cliente = String(record?.cliente || "").trim();
  const estado = String(record?.estado || "").trim();
  const files = normalizeFactibilidadPdfs(record?.factibilidadPdfs || []);

  if (!caseId) return;
  if (files.length === 0) {
    window.alert("Este caso no tiene cartas de factibilidad cargadas.");
    return;
  }

  const popup = window.open("", "_blank");
  if (!popup) {
    window.alert("El navegador bloqueo la ventana para descargar archivos. Permite popups e intenta nuevamente.");
    return;
  }

  try {
    popup.opener = null;
  } catch (_) {
    // no-op
  }

  const doc = popup.document;
  const title = `Cartas de factibilidad${codigo ? ` - ${codigo}` : ""}`;
  doc.title = title;
  doc.body.innerHTML = "";
  doc.body.style.margin = "0";
  doc.body.style.fontFamily = "system-ui, -apple-system, Segoe UI, Roboto, Arial, sans-serif";
  doc.body.style.background = "#f6f8fb";
  doc.body.style.color = "#122033";

  const wrap = doc.createElement("div");
  wrap.style.maxWidth = "860px";
  wrap.style.margin = "0 auto";
  wrap.style.padding = "24px";

  const card = doc.createElement("div");
  card.style.background = "#ffffff";
  card.style.border = "1px solid #d8e0ea";
  card.style.borderRadius = "14px";
  card.style.padding = "18px 18px 12px";
  card.style.boxShadow = "0 10px 30px rgba(18, 29, 45, 0.08)";

  const h1 = doc.createElement("h1");
  h1.textContent = "Cartas de factibilidad (PDF)";
  h1.style.margin = "0 0 6px";
  h1.style.fontSize = "18px";
  card.appendChild(h1);

  const subtitleParts = [];
  if (codigo) subtitleParts.push(codigo);
  if (cliente) subtitleParts.push(cliente);
  if (estado) subtitleParts.push(estado);
  const subtitle = doc.createElement("p");
  subtitle.textContent = subtitleParts.join(" · ");
  subtitle.style.margin = "0 0 14px";
  subtitle.style.color = "#486071";
  subtitle.style.fontSize = "13px";
  card.appendChild(subtitle);

  const list = doc.createElement("div");
  list.style.borderTop = "1px solid #edf1f6";
  files.forEach((file) => {
    const item = doc.createElement("div");
    item.style.display = "flex";
    item.style.flexWrap = "wrap";
    item.style.columnGap = "12px";
    item.style.rowGap = "4px";
    item.style.alignItems = "baseline";
    item.style.padding = "10px 0";
    item.style.borderBottom = "1px solid #edf1f6";

    const link = doc.createElement("a");
    link.href = buildFactibilidadDownloadUrl(caseId, file.id);
    link.textContent = file.name;
    link.style.fontWeight = "650";
    link.style.color = "#2f73c8";
    link.style.textDecoration = "none";
    link.download = file.name || "carta_factibilidad.pdf";
    link.addEventListener("mouseover", () => {
      link.style.textDecoration = "underline";
    });
    link.addEventListener("mouseout", () => {
      link.style.textDecoration = "none";
    });
    item.appendChild(link);

    const meta = doc.createElement("span");
    meta.textContent = `${formatBytes(file.size)}${file.uploadedAt ? ` · ${formatDateTime(file.uploadedAt)}` : ""}`;
    meta.style.color = "#60717f";
    meta.style.fontSize = "12px";
    item.appendChild(meta);

    list.appendChild(item);
  });
  card.appendChild(list);

  const hint = doc.createElement("p");
  hint.textContent = "Consejo: si el navegador no descarga, haz clic derecho y usa 'Guardar enlace como...'.";
  hint.style.margin = "12px 0 0";
  hint.style.color = "#60717f";
  hint.style.fontSize = "12px";
  card.appendChild(hint);

  wrap.appendChild(card);
  doc.body.appendChild(wrap);
}

async function uploadFactibilidadPdfs(caseId, files) {
  const safeCaseId = String(caseId || "").trim();
  if (!safeCaseId || !Array.isArray(files) || files.length === 0) {
    return { uploaded: [], rejected: [] };
  }

  const payload = new FormData();
  payload.append("case_id", safeCaseId);
  files.forEach((file) => {
    payload.append("files[]", file, file.name);
  });

  const response = await fetch(buildApiUrl("/files/factibilidad/upload"), {
    method: "POST",
    headers: { "X-App-Scope": "ingreso" },
    body: payload,
  });

  const contentType = String(response.headers.get("content-type") || "");
  const result = contentType.includes("application/json")
    ? await response.json()
    : null;

  if (!response.ok) {
    const message = result?.error || result?.detail || `${response.status} ${response.statusText}`;
    throw new Error(message);
  }

  return {
    uploaded: normalizeFactibilidadPdfs(result?.uploaded || []),
    rejected: Array.isArray(result?.rejected) ? result.rejected : [],
  };
}

function uid() {
  if (window.crypto && window.crypto.randomUUID) {
    return window.crypto.randomUUID();
  }
  return `c-${Date.now()}-${Math.random().toString(16).slice(2, 9)}`;
}

function getDueDate(record) {
  const plannedEnd = parseDateOnly(record.finPlanificado);
  if (plannedEnd) return plannedEnd;
  const start = parseDateOnly(record.fechaSolicitud);
  const days = Number(record.plazoDias);
  if (!start || !Number.isFinite(days)) return null;
  const due = new Date(start.getTime());
  due.setDate(due.getDate() + days);
  return due;
}

function getCalendarFilterMode() {
  const mode = String(calendarStateFilter?.value || "all").trim().toLowerCase();
  if (mode === "open" || mode === "closed") return mode;
  return "all";
}

function calendarCaseInFilterMode(record, mode = getCalendarFilterMode()) {
  if (mode === "open") return !isClosed(record);
  if (mode === "closed") return isClosed(record);
  return true;
}

function getCalendarMonthLabel(date = calendarMonthCursor) {
  const month = getMonthStart(date);
  return new Intl.DateTimeFormat("es-CL", { month: "long", year: "numeric" }).format(month);
}

function getCalendarMonthTitle(date = calendarMonthCursor) {
  const label = getCalendarMonthLabel(date);
  return `${label.charAt(0).toUpperCase()}${label.slice(1)}`;
}

function setCalendarMonth(date) {
  calendarMonthCursor = getMonthStart(date);
}

function moveCalendarMonth(delta) {
  const next = getMonthStart(calendarMonthCursor);
  next.setMonth(next.getMonth() + delta);
  setCalendarMonth(next);
  renderCalendar();
}

function getCalendarCasesByDueDate(records = state.cases) {
  const result = new Map();
  records
    .filter((record) => calendarCaseInFilterMode(record))
    .forEach((record) => {
      const due = getDueDate(record);
      if (!due) return;
      const key = dateToInputValue(due);
      const current = result.get(key) || [];
      current.push(record);
      result.set(key, current);
    });

  result.forEach((value) => {
    value.sort((a, b) => String(a.codigo).localeCompare(String(b.codigo)));
  });

  return result;
}

function getRemainingDays(record) {
  const due = getDueDate(record);
  if (!due) return null;
  const today = parseDateOnly(localDateForInput());
  const diffMs = due.getTime() - today.getTime();
  return Math.ceil(diffMs / (24 * 60 * 60 * 1000));
}

function normalizeEstado(value, options = {}) {
  const allowUnknown = Boolean(options.allowUnknown);
  const raw = String(value || "").trim();
  const allowed = getConfiguredStates(true);
  if (!raw) return getInitialStatus();
  if (allowed.includes(raw) || LEGACY_ESTADOS.includes(raw)) return raw;

  const legacyMap = {
    Pendiente: "En proceso de Ingreso",
    "En ejecucion": "En cordinacion",
    "En revision": "Factibilidad",
    Aprobado: "Factibilidad",
    "Factibilidade OK": "Factibilidad",
    "Factibilidade NOK": "Factibilidad",
    Cerrado: "Conectado",
    Terminado: "Conectado",
    "En coordinación": "En cordinacion",
    Observación: "Observado",
    Observacion: "Observado"
  };

  const mapped = legacyMap[raw] || raw;
  if (allowed.includes(mapped) || LEGACY_ESTADOS.includes(mapped)) return mapped;
  if (allowUnknown) return mapped;
  return getInitialStatus();
}

function getYearFromDateValue(value) {
  const parsed = parseDateOnly(value);
  if (parsed) return parsed.getFullYear();
  return new Date().getFullYear();
}

function parseCodigo(value) {
  const match = String(value || "").trim().toUpperCase().match(/^EMP-(\d{4})-(\d{4,})$/);
  if (!match) return null;
  return {
    year: Number(match[1]),
    seq: Number(match[2])
  };
}

function generateNextCodigo(year, excludeId = null) {
  const used = new Set();
  let maxSeq = 0;

  state.cases.forEach((record) => {
    if (excludeId && record.id === excludeId) return;
    const code = String(record.codigo || "").trim().toUpperCase();
    if (!code) return;
    used.add(code);
    const parsed = parseCodigo(code);
    if (parsed && parsed.year === year && parsed.seq > maxSeq) {
      maxSeq = parsed.seq;
    }
  });

  let seq = maxSeq + 1;
  let candidate = "";
  do {
    candidate = `EMP-${year}-${String(seq).padStart(4, "0")}`;
    seq += 1;
  } while (used.has(candidate));

  return candidate;
}

function refreshAutoCodigo(force = false) {
  if (state.editingId) return;
  const current = String(form.codigo.value || "").trim();
  if (!force && current) return;
  const year = getYearFromDateValue(form.fechaSolicitud.value);
  form.codigo.value = generateNextCodigo(year);
}

function refreshPlanFields() {
  const { inicioPlanificado, finPlanificado } = derivePlanDates(
    form.fechaSolicitud.value,
    Number(form.plazoDias.value || 0)
  );
  if (inicioPlanificadoInput) inicioPlanificadoInput.value = inicioPlanificado;
  if (finPlanificadoInput) finPlanificadoInput.value = finPlanificado;
}

function isClosed(record) {
  return String(record.estado || "").trim() === getClosedStatus();
}

function isOverdue(record) {
  const remaining = getRemainingDays(record);
  if (remaining === null) return false;
  return remaining < 0 && !isClosed(record);
}

function getOpenSession(record) {
  return (record.sesiones || []).find((s) => !s.end);
}

function totalTrackedMinutes(record) {
  return (record.sesiones || []).reduce((acc, session) => {
    const start = parseDateTime(session.start);
    const end = parseDateTime(session.end) || new Date();
    if (!start || !end) return acc;
    const diff = (end.getTime() - start.getTime()) / 60000;
    return diff > 0 ? acc + diff : acc;
  }, 0);
}

function cycleMinutes(record) {
  const start = parseDateTime(record.inicioReal);
  if (!start) return null;
  const end = parseDateTime(record.finReal) || new Date();
  const diff = (end.getTime() - start.getTime()) / 60000;
  return diff > 0 ? diff : null;
}

function formatMinutes(value) {
  if (!Number.isFinite(value) || value < 0) return "-";
  const rounded = Math.round(value);
  const hours = Math.floor(rounded / 60);
  const minutes = rounded % 60;
  if (hours === 0) return `${minutes} min`;
  return `${hours} h ${minutes} min`;
}

function statusClass(status) {
  return String(status || "")
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

function createObservacionEntry(value, createdAt = new Date().toISOString()) {
  const texto = String(value || "").trim();
  if (!texto) return null;
  const safeDate = parseDateTime(createdAt)?.toISOString() || new Date().toISOString();
  return {
    id: uid(),
    texto,
    createdAt: safeDate
  };
}

function normalizeObservaciones(source, fallbackDate = "") {
  const fallback = parseDateTime(fallbackDate)?.toISOString() || new Date().toISOString();
  if (!Array.isArray(source)) {
    const single = createObservacionEntry(source, fallback);
    return single ? [single] : [];
  }

  const result = source.map((entry) => {
    if (typeof entry === "string") return createObservacionEntry(entry, fallback);
    const texto = String(entry?.texto || entry?.text || entry?.observacion || "").trim();
    const createdAt = parseDateTime(entry?.createdAt || entry?.fecha)?.toISOString() || fallback;
    return createObservacionEntry(texto, createdAt);
  })
    .filter(Boolean)
    .sort((a, b) => new Date(a.createdAt).getTime() - new Date(b.createdAt).getTime());

  return result;
}

function mergeObservaciones(source, nextTexto) {
  const cleaned = String(nextTexto || "").trim();
  const existing = Array.isArray(source) ? [...source] : [];
  const candidate = createObservacionEntry(cleaned);
  if (!candidate) return existing;

  const latest = existing[existing.length - 1];
  if (!latest || latest.texto !== candidate.texto) {
    return [...existing, candidate];
  }
  return existing;
}

function createStatusEntry(to, from = "", changedAt = new Date().toISOString()) {
  return {
    id: uid(),
    from: from || "",
    to: normalizeEstado(to, { allowUnknown: true }),
    changedAt
  };
}

function normalizeStatusHistory(history, fallbackStatus, fallbackDate) {
  if (!Array.isArray(history) || !history.length) {
    return [createStatusEntry(fallbackStatus, "", fallbackDate)];
  }

  const normalized = history
    .map((entry) => ({
      id: entry.id || uid(),
      from: entry.from ? normalizeEstado(entry.from, { allowUnknown: true }) : "",
      to: normalizeEstado(entry.to || fallbackStatus, { allowUnknown: true }),
      changedAt: parseDateTime(entry.changedAt)?.toISOString() || fallbackDate
    }))
    .sort((a, b) => new Date(a.changedAt).getTime() - new Date(b.changedAt).getTime());

  if (!normalized.length) {
    return [createStatusEntry(fallbackStatus, "", fallbackDate)];
  }

  const latest = normalized[normalized.length - 1];
  if (latest.to !== normalizeEstado(fallbackStatus, { allowUnknown: true })) {
    normalized.push(createStatusEntry(fallbackStatus, latest.to, fallbackDate));
  }

  return normalized;
}

function escapeCsv(value) {
  const text = value == null ? "" : String(value);
  if (text.includes(",") || text.includes("\"") || text.includes("\n")) {
    return `"${text.replace(/"/g, "\"\"")}"`;
  }
  return text;
}

function loadCases(source = []) {
  if (!Array.isArray(source)) return [];
  return source.map((item) => {
    const normalizedStatus = normalizeEstado(item.estado, { allowUnknown: true });
    const plan = derivePlanDates(item.fechaSolicitud, item.plazoDias);
    const fallbackDate = parseDateTime(item.updatedAt)?.toISOString()
      || parseDateTime(item.createdAt)?.toISOString()
      || new Date().toISOString();
    const legacyAddress = parseLegacyAddress(item.direccion);
    const comunaFromSource = item.comunaCiudad || item.comuna || item.ciudad || legacyAddress.comunaCiudad || "";
    const regionFromSource = item.region || legacyAddress.region || "";
    const region = resolveRegionName(regionFromSource) || inferRegionByComuna(comunaFromSource);
    const comunaCiudad = resolveComunaName(region, comunaFromSource) || String(comunaFromSource || "").trim();
    const calle = String(item.calle || legacyAddress.calle || "").trim();
    const numero = String(item.numero || legacyAddress.numero || "").trim();

    return {
      ...item,
      numeroSolicitud: item.numeroSolicitud || item.numeroIngreso || "",
      numeroCliente: item.numeroCliente || "",
      calle,
      numero,
      region,
      comunaCiudad,
      direccion: composeAddress({ calle, numero, comunaCiudad, region }) || String(item.direccion || "").trim(),
      fechaNecesitadaCliente: item.fechaNecesitadaCliente || "",
      t4Requerido: String(item.t4Requerido || item.t4_required || "").trim(),
      inicioPlanificado: plan.inicioPlanificado,
      finPlanificado: plan.finPlanificado,
      estado: normalizedStatus,
      minutaFechaReunion: String(item.minutaFechaReunion || "").trim(),
      minutaEstadoInformado: String(item.minutaEstadoInformado || "").trim(),
      minutaAccion: String(item.minutaAccion || "").trim(),
      minutaComentario: String(item.minutaComentario || "").trim(),
      minutaFechaCompromiso: String(item.minutaFechaCompromiso || "").trim(),
      minutaResponsable: String(item.minutaResponsable || "").trim(),
      observaciones: normalizeObservaciones(item.observaciones, fallbackDate),
      sesiones: Array.isArray(item.sesiones) ? item.sesiones : [],
      factibilidadPdfs: normalizeFactibilidadPdfs(item.factibilidadPdfs),
      statusHistory: normalizeStatusHistory(item.statusHistory, normalizedStatus, fallbackDate)
    };
  });
}

async function saveCasesNow() {
  try {
    await apiRequest("/state/cases", {
      method: "PUT",
      body: JSON.stringify({ cases: state.cases })
    });
    writeLocalBackup({ cases: state.cases });
    clearSyncError();
    return true;
  } catch (error) {
    writeLocalBackup({ cases: state.cases });
    showSyncErrorOnce("No se pudieron guardar los casos", error);
    return false;
  }
}

function saveCases() {
  writeLocalBackup({ cases: state.cases });
  if (syncTimers.cases) clearTimeout(syncTimers.cases);
  syncTimers.cases = setTimeout(() => {
    syncTimers.cases = null;
    saveCasesNow();
  }, SAVE_DEBOUNCE_MS);
}

async function loadRemoteState() {
  const payload = await apiRequest("/state", { method: "GET" });
  return {
    cases: Array.isArray(payload?.cases) ? payload.cases : [],
    workflowRules: Array.isArray(payload?.workflowRules) ? payload.workflowRules : [],
    minuteMeetings: Array.isArray(payload?.minuteMeetings) ? payload.minuteMeetings : []
  };
}

function clearForm() {
  form.reset();
  refreshRegionOptions("", "");
  renderEstadoOptions();
  form.fechaSolicitud.value = localDateForInput();
  form.plazoDias.value = "15";
  form.estado.value = getInitialStatus();
  form.codigo.readOnly = true;
  state.editingId = null;
  formTitle.textContent = "Nuevo caso";
  saveBtn.textContent = "Guardar caso";
  cancelEditBtn.hidden = true;
  refreshPlanFields();
  refreshAutoCodigo(true);
  renderObservacionesHistory([]);
  if (factibilidadPdfInput) {
    factibilidadPdfInput.value = "";
  }
  renderFactibilidadFiles(null);
}

function renderObservacionesHistory(items) {
  if (!observacionesHistory) return;
  observacionesHistory.innerHTML = "";
  const normalized = normalizeObservaciones(items);

  if (!normalized.length) {
    observacionesHistory.classList.add("observations-empty");
    observacionesHistory.textContent = "Sin historial para este caso.";
    return;
  }

  observacionesHistory.classList.remove("observations-empty");
  const list = document.createElement("ul");
  list.className = "observations-history-list";
  normalized
    .slice()
    .sort((a, b) => new Date(b.createdAt).getTime() - new Date(a.createdAt).getTime())
    .forEach((entry) => {
      const item = document.createElement("li");
      const header = document.createElement("span");
      header.className = "observation-meta";
      header.textContent = new Date(entry.createdAt).toLocaleString("es-CL");
      const text = document.createElement("span");
      text.className = "observation-text";
      text.textContent = entry.texto;
      item.appendChild(header);
      item.appendChild(text);
      list.appendChild(item);
    });
  observacionesHistory.appendChild(list);
}

function getFilteredCases() {
  const q = searchInput.value.trim().toLowerCase();
      const filter = filterEstado.value;
  return state.cases
    .filter((record) => (filter ? record.estado === filter : true))
    .filter((record) => {
      if (!q) return true;
      const obs = normalizeObservaciones(record.observaciones)
        .map((entry) => entry.texto)
        .join(" ");
      const bag = `${record.codigo} ${record.numeroSolicitud || ""} ${record.numeroCliente || ""} ${record.cliente} ${record.empresaElectrica || ""} ${record.responsable} ${record.calle || ""} ${record.numero || ""} ${record.comunaCiudad || ""} ${record.region || ""} ${record.fechaNecesitadaCliente || ""} ${record.t4Requerido || ""} ${obs}`.toLowerCase();
      return bag.includes(q);
    })
    .sort((a, b) => {
      const dueA = getDueDate(a)?.getTime() || Number.MAX_SAFE_INTEGER;
      const dueB = getDueDate(b)?.getTime() || Number.MAX_SAFE_INTEGER;
      return dueA - dueB;
    });
}

function getMinuteFilteredCases() {
  const q = String(minuteSearchInput?.value || "").trim().toLowerCase();
  const filter = String(minuteFilterEstado?.value || "").trim();
  return state.cases
    .filter((record) => String(record.estado || "").trim() !== "Conectado")
    .filter((record) => (filter ? record.estado === filter : true))
    .filter((record) => {
      if (!q) return true;
      const bag = [
        record.codigo,
        record.numeroSolicitud,
        record.numeroCliente,
        record.cliente,
        record.empresaElectrica,
        record.responsable,
        record.estado,
      ]
        .map((value) => String(value || "").toLowerCase())
        .join(" ");
      return bag.includes(q);
    })
    .sort((a, b) => {
      const codeA = String(a.codigo || "");
      const codeB = String(b.codigo || "");
      return codeA.localeCompare(codeB, "es", { numeric: true, sensitivity: "base" });
    });
}

function normalizeMinuteActions(source = []) {
  if (!Array.isArray(source)) return [];
  return source
    .filter((row) => row && typeof row === "object")
    .map((row) => ({
      caseId: String(row.caseId || "").trim(),
      codigo: String(row.codigo || "").trim(),
      numeroSolicitud: String(row.numeroSolicitud || "").trim(),
      cliente: String(row.cliente || "").trim(),
      estadoActual: String(row.estadoActual || row.estado || "").trim(),
      reportedStatus: String(row.reportedStatus || "").trim(),
      action: String(row.action || "").trim(),
      commitmentDate: String(row.commitmentDate || "").trim(),
      owner: String(row.owner || "").trim(),
      comment: String(row.comment || "").trim(),
      include: row.include !== false,
    }));
}

function loadMinuteMeetings(source = []) {
  if (!Array.isArray(source)) return [];
  return source
    .filter((item) => item && typeof item === "object")
    .map((item) => {
      const attendees = Array.isArray(item.attendees)
        ? item.attendees.map((row) => String(row || "").trim()).filter(Boolean)
        : String(item.attendees || "")
            .split(/[\n,;]+/)
            .map((row) => row.trim())
            .filter(Boolean);
      return {
        id: String(item.id || "").trim(),
        meetingDate: String(item.meetingDate || "").trim() || localDateForInput(),
        meetingClient: String(item.meetingClient || "").trim(),
        meetingTitle: String(item.meetingTitle || "").trim() || "Reunion de seguimiento con cliente",
        attendees,
        summary: String(item.summary || "").trim(),
        otherAgreements: String(item.otherAgreements || "").trim(),
        generalCommitments: String(item.generalCommitments || item.commitments || "").trim(),
        actions: normalizeMinuteActions(item.actions),
        createdAt: String(item.createdAt || "").trim(),
        updatedAt: String(item.updatedAt || "").trim(),
      };
    })
    .sort((a, b) => {
      const dateA = String(a.meetingDate || "");
      const dateB = String(b.meetingDate || "");
      if (dateA !== dateB) return dateB.localeCompare(dateA);
      return String(b.updatedAt || "").localeCompare(String(a.updatedAt || ""));
    });
}

function createMinuteDraft(seed = {}) {
  const actions = normalizeMinuteActions(seed.actions);
  const actionsByCase = {};
  actions.forEach((row) => {
    const caseId = String(row.caseId || "").trim();
    if (!caseId) return;
    actionsByCase[caseId] = {
      include: row.include !== false,
      reportedStatus: String(row.reportedStatus || "").trim(),
      action: String(row.action || "").trim(),
      commitmentDate: String(row.commitmentDate || "").trim(),
      owner: String(row.owner || "").trim(),
      comment: String(row.comment || "").trim(),
    };
  });

  const attendeesText = Array.isArray(seed.attendees)
    ? seed.attendees.map((row) => String(row || "").trim()).filter(Boolean).join("\n")
    : String(seed.attendees || "").trim();

  return {
    id: String(seed.id || "").trim(),
    meetingDate: String(seed.meetingDate || "").trim() || localDateForInput(),
    meetingClient: String(seed.meetingClient || "").trim(),
    meetingTitle: String(seed.meetingTitle || "").trim() || "Reunion de seguimiento con cliente",
    attendeesText,
    summary: String(seed.summary || "").trim(),
    otherAgreements: String(seed.otherAgreements || "").trim(),
    generalCommitments: String(seed.generalCommitments || seed.commitments || "").trim(),
    actionsByCase,
  };
}

function ensureMinuteDraft() {
  if (!state.minuteDraft || typeof state.minuteDraft !== "object") {
    state.minuteDraft = createMinuteDraft();
  }
}

function parseMinuteAttendees(text = "") {
  return String(text || "")
    .split(/[\n,;]+/)
    .map((row) => row.trim())
    .filter(Boolean);
}

function readMinuteDraftFromHeaderInputs() {
  ensureMinuteDraft();
  state.minuteDraft.meetingDate = String(minuteMeetingDateInput?.value || "").trim() || localDateForInput();
  state.minuteDraft.meetingClient = String(minuteMeetingClientInput?.value || "").trim();
  state.minuteDraft.meetingTitle = String(minuteMeetingTitleInput?.value || "").trim() || "Reunion de seguimiento con cliente";
  state.minuteDraft.attendeesText = String(minuteAttendeesInput?.value || "").trim();
  state.minuteDraft.summary = String(minuteSummaryInput?.value || "").trim();
  state.minuteDraft.otherAgreements = String(minuteOtherAgreementsInput?.value || "").trim();
  state.minuteDraft.generalCommitments = String(minuteGeneralCommitmentsInput?.value || "").trim();
}

function writeMinuteDraftToHeaderInputs() {
  ensureMinuteDraft();
  if (minuteMeetingDateInput) minuteMeetingDateInput.value = state.minuteDraft.meetingDate || localDateForInput();
  if (minuteMeetingClientInput) minuteMeetingClientInput.value = state.minuteDraft.meetingClient || "";
  if (minuteMeetingTitleInput) minuteMeetingTitleInput.value = state.minuteDraft.meetingTitle || "Reunion de seguimiento con cliente";
  if (minuteAttendeesInput) minuteAttendeesInput.value = state.minuteDraft.attendeesText || "";
  if (minuteSummaryInput) minuteSummaryInput.value = state.minuteDraft.summary || "";
  if (minuteOtherAgreementsInput) minuteOtherAgreementsInput.value = state.minuteDraft.otherAgreements || "";
  if (minuteGeneralCommitmentsInput) minuteGeneralCommitmentsInput.value = state.minuteDraft.generalCommitments || "";
}

function getMinuteActionValues(record) {
  ensureMinuteDraft();
  const caseId = String(record?.id || "").trim();
  const byCase = caseId && state.minuteDraft.actionsByCase
    ? state.minuteDraft.actionsByCase[caseId] || {}
    : {};

  const include = Object.prototype.hasOwnProperty.call(byCase, "include")
    ? Boolean(byCase.include)
    : true;

  return {
    include,
    reportedStatus: String(byCase.reportedStatus || record.minutaEstadoInformado || record.estado || "").trim(),
    action: String(byCase.action || record.minutaAccion || getRequiredMinuteAction(record)).trim(),
    commitmentDate: String(byCase.commitmentDate || record.minutaFechaCompromiso || getSuggestedCommitmentDate(record)).trim(),
    owner: String(byCase.owner || record.minutaResponsable || record.responsable || "").trim(),
    comment: String(byCase.comment || record.minutaComentario || "").trim(),
  };
}

function renderMinuteRows() {
  if (!minuteBody) return;
  ensureMinuteDraft();
  writeMinuteDraftToHeaderInputs();

  const rows = getMinuteFilteredCases();
  if (!rows.length) {
    minuteBody.innerHTML = rowEmpty(10, "No hay ampliaciones abiertas para la minuta.");
    return;
  }

  minuteBody.innerHTML = rows
    .map((record) => {
      const caseId = String(record.id || "");
      const values = getMinuteActionValues(record);
      return `
        <tr data-case-id="${escapeHtml(caseId)}">
          <td><input type="checkbox" class="minute-include" data-minute-field="include" ${values.include ? "checked" : ""}></td>
          <td><span class="mono">${escapeHtml(record.codigo || "-")}</span></td>
          <td><span class="mono">${escapeHtml(record.numeroSolicitud || "-")}</span></td>
          <td>${escapeHtml(record.cliente || "-")}</td>
          <td>${escapeHtml(record.estado || "-")}</td>
          <td><input type="text" data-minute-field="reportedStatus" value="${escapeHtml(values.reportedStatus)}" maxlength="120" placeholder="Estado informado"></td>
          <td><textarea data-minute-field="action" rows="2" maxlength="500" placeholder="Accion comprometida">${escapeHtml(values.action)}</textarea></td>
          <td><input type="date" data-minute-field="commitmentDate" value="${escapeHtml(values.commitmentDate)}"></td>
          <td><input type="text" data-minute-field="owner" value="${escapeHtml(values.owner)}" maxlength="120" placeholder="Responsable"></td>
          <td><textarea data-minute-field="comment" rows="2" maxlength="500" placeholder="Comentario">${escapeHtml(values.comment)}</textarea></td>
        </tr>
      `;
    })
    .join("");
}

function collectMinuteActionsFromRows() {
  ensureMinuteDraft();
  const rows = minuteBody ? Array.from(minuteBody.querySelectorAll("tr[data-case-id]")) : [];
  const caseById = new Map(state.cases.map((record) => [String(record.id || ""), record]));
  const actions = [];

  rows.forEach((row) => {
    const caseId = String(row.getAttribute("data-case-id") || "").trim();
    if (!caseId) return;

    const include = Boolean(row.querySelector('[data-minute-field="include"]')?.checked);
    const reportedStatus = String(row.querySelector('[data-minute-field="reportedStatus"]')?.value || "").trim();
    const action = String(row.querySelector('[data-minute-field="action"]')?.value || "").trim();
    const commitmentDate = String(row.querySelector('[data-minute-field="commitmentDate"]')?.value || "").trim();
    const owner = String(row.querySelector('[data-minute-field="owner"]')?.value || "").trim();
    const comment = String(row.querySelector('[data-minute-field="comment"]')?.value || "").trim();

    state.minuteDraft.actionsByCase[caseId] = { include, reportedStatus, action, commitmentDate, owner, comment };

    const record = caseById.get(caseId) || {};
    actions.push({
      caseId,
      codigo: record.codigo || "",
      numeroSolicitud: record.numeroSolicitud || "",
      cliente: record.cliente || "",
      estadoActual: record.estado || "",
      reportedStatus,
      action,
      commitmentDate,
      owner,
      comment,
      include,
    });
  });

  return actions;
}

function buildMinuteMeetingPayload() {
  readMinuteDraftFromHeaderInputs();
  const actions = collectMinuteActionsFromRows();
  return {
    id: String(state.minuteDraft.id || "").trim(),
    meetingDate: String(state.minuteDraft.meetingDate || "").trim() || localDateForInput(),
    meetingClient: String(state.minuteDraft.meetingClient || "").trim(),
    meetingTitle: String(state.minuteDraft.meetingTitle || "").trim() || "Reunion de seguimiento con cliente",
    attendees: parseMinuteAttendees(state.minuteDraft.attendeesText || ""),
    summary: String(state.minuteDraft.summary || "").trim(),
    otherAgreements: String(state.minuteDraft.otherAgreements || "").trim(),
    generalCommitments: String(state.minuteDraft.generalCommitments || "").trim(),
    openCasesCount: state.cases.filter((record) => String(record.estado || "").trim() !== "Conectado").length,
    actions,
  };
}

function renderMinuteMeetingsHistory() {
  if (!minuteHistoryBody) return;
  const rows = Array.isArray(state.minuteMeetings) ? state.minuteMeetings : [];
  if (!rows.length) {
    minuteHistoryBody.innerHTML = rowEmpty(7, "Sin reuniones registradas.");
    return;
  }

  minuteHistoryBody.innerHTML = rows
    .map((meeting) => {
      const actions = normalizeMinuteActions(meeting.actions);
      const actionCount = actions.filter((row) => row.include !== false).length;
      const agreements = String(meeting.otherAgreements || meeting.generalCommitments || "").trim();
      const agreementsSummary = agreements
        ? (agreements.length > 90 ? `${agreements.slice(0, 87)}...` : agreements)
        : "-";

      return `
        <tr>
          <td>${escapeHtml(formatDate(meeting.meetingDate))}</td>
          <td>${escapeHtml(meeting.meetingClient || "-")}</td>
          <td>${escapeHtml(meeting.meetingTitle || "-")}</td>
          <td><span class="minute-chip">${escapeHtml(String((meeting.attendees || []).length || 0))}</span></td>
          <td><span class="minute-chip">${escapeHtml(String(actionCount))}</span></td>
          <td title="${escapeHtml(agreements || "-")}">${escapeHtml(agreementsSummary)}</td>
          <td>
            <div class="minute-history-actions">
              <button type="button" class="btn btn-mini btn-ghost" data-action="minute-meeting-edit" data-id="${escapeHtml(meeting.id || "")}">Editar</button>
              <button type="button" class="btn btn-mini btn-ghost" data-action="minute-meeting-pdf" data-id="${escapeHtml(meeting.id || "")}">PDF</button>
            </div>
          </td>
        </tr>
      `;
    })
    .join("");
}

function clearMinuteForm() {
  if (minuteForm) {
    minuteForm.reset();
  }
  if (minuteSearchInput) minuteSearchInput.value = "";
  if (minuteFilterEstado) minuteFilterEstado.value = "";
  state.minuteDraft = createMinuteDraft();
  renderMinuteRows();
}

function setMinuteDraftFromMeeting(meeting) {
  if (minuteSearchInput) minuteSearchInput.value = "";
  if (minuteFilterEstado) minuteFilterEstado.value = "";
  state.minuteDraft = createMinuteDraft(meeting || {});
  renderMinuteRows();
}

function getRequiredMinuteAction(record) {
  const estado = String(record?.estado || "").trim();
  const byStatus = {
    "En proceso de Ingreso": "Completar antecedentes y regularizar documentos para ingreso formal.",
    Ingresado: "Solicitar revisión de factibilidad con la empresa eléctrica y confirmar tiempos.",
    Observado: "Levantar observaciones pendientes y enviar respuesta técnica.",
    Factibilidad: "Gestionar carta de factibilidad y validar condiciones técnicas.",
    Presupuesto: "Emitir y validar presupuesto con cliente para aprobación.",
    "En cordinacion": "Coordinar programación de ejecución y fecha de intervención.",
    Conectado: "Cerrar minuta con evidencia de conexión y conformidad del cliente.",
  };
  return byStatus[estado] || "Definir siguiente acción con responsable y fecha de compromiso.";
}

function getSuggestedCommitmentDate(record) {
  const fromT4 = String(record?.t4Requerido || "").trim();
  if (fromT4) return fromT4;
  const fromNeed = String(record?.fechaNecesitadaCliente || "").trim();
  if (fromNeed) return fromNeed;
  const fromPlan = String(record?.finPlanificado || "").trim();
  if (fromPlan) return fromPlan;
  return localDateForInput();
}

function openMinuteActionFromDashboard(record) {
  if (!record) return;
  const caseId = String(record.id || "").trim();
  const draft = createMinuteDraft({
    meetingDate: localDateForInput(),
    meetingClient: record.cliente || "",
    meetingTitle: `Seguimiento ampliacion ${record.codigo || ""}`.trim(),
  });
  draft.actionsByCase[caseId] = {
    include: true,
    reportedStatus: String(record.minutaEstadoInformado || record.estado || "").trim(),
    action: String(record.minutaAccion || getRequiredMinuteAction(record)).trim(),
    commitmentDate: String(record.minutaFechaCompromiso || getSuggestedCommitmentDate(record)).trim(),
    owner: String(record.minutaResponsable || record.responsable || "").trim(),
    comment: String(record.minutaComentario || "").trim(),
  };
  state.minuteDraft = draft;

  if (minuteSearchInput) {
    minuteSearchInput.value = String(record.codigo || "").trim();
  }

  setView("minuta");
  renderMinuteRows();
  window.scrollTo({ top: 0, behavior: "smooth" });
  const targetRow = minuteBody
    ? Array.from(minuteBody.querySelectorAll("tr[data-case-id]")).find((row) => String(row.getAttribute("data-case-id") || "") === caseId)
    : null;
  const actionInput = targetRow?.querySelector('textarea[data-minute-field="action"]');
  if (actionInput instanceof HTMLElement) {
    actionInput.focus();
  }
}

function resetDashboardFilters() {
  if (searchInput) searchInput.value = "";
  if (filterEstado) filterEstado.value = "";
}

function getStatusColor(status) {
  const palette = {
    "En proceso de Ingreso": "#d64d4d",
    Ingresado: "#f08a1e",
    "Revisión": "#e0b70a",
    Revision: "#e0b70a",
    Observado: "#cc4233",
    Factibilidad: "#2da44e",
    Presupuesto: "#3ea35e",
    "En cordinacion": "#2b9f57",
    "En coordinación": "#2b9f57",
    Conectado: "#1b8747"
  };
  return palette[status] || "#5a6f86";
}

function renderRectGroupChart(container, rows) {
  if (!container) return;
  container.innerHTML = "";

  const safeRows = rows
    .map((row) => ({
      ...row,
      value: Number(row.value) || 0
    }))
    .filter((row) => row.label);

  if (!safeRows.length) {
    const empty = document.createElement("p");
    empty.className = "chart-empty";
    empty.textContent = "Sin datos para mostrar.";
    container.appendChild(empty);
    return;
  }

  const totalValue = safeRows.reduce((sum, row) => sum + row.value, 0);
  const denominator = totalValue > 0 ? totalValue : 1;
  const maxValue = Math.max(...safeRows.map((row) => row.value), 0) || 1;

  safeRows.forEach((row) => {
    const barRow = document.createElement("article");
    barRow.className = "vbar-item";
    if (row.value <= 0) barRow.classList.add("is-zero");
    const ratio = row.value / denominator;
    const heightByMax = row.value > 0 ? Math.max(6, Math.round((row.value / maxValue) * 100)) : 0;

    const value = document.createElement("span");
    value.className = "vbar-value";
    value.textContent = row.valueLabel || String(row.value);
    barRow.appendChild(value);

    const track = document.createElement("div");
    track.className = "vbar-track";
    const fill = document.createElement("span");
    fill.className = "vbar-fill";
    fill.style.height = `${heightByMax}%`;
    fill.style.background = row.color || "#3f76b6";
    track.appendChild(fill);
    barRow.appendChild(track);

    const label = document.createElement("span");
    label.className = "vbar-label";
    label.textContent = row.label;
    barRow.appendChild(label);

    const share = document.createElement("span");
    share.className = "vbar-share";
    share.textContent = `${Math.round(ratio * 100)}% del total`;

    barRow.appendChild(share);
    container.appendChild(barRow);
  });
}

function computeDashboardMetrics(cases = state.cases) {
  const total = cases.length;
  const activos = cases.filter((r) => !isClosed(r)).length;
  const vencidos = cases.filter((r) => isOverdue(r)).length;

  const cycleDurationsDays = cases
    .map((record) => cycleMinutes(record))
    .filter((minutes) => Number.isFinite(minutes) && minutes > 0)
    .map((minutes) => minutes / (60 * 24));
  const promedioDias = cycleDurationsDays.length
    ? cycleDurationsDays.reduce((sum, days) => sum + days, 0) / cycleDurationsDays.length
    : 0;

  const closedCases = cases.filter((r) => isClosed(r));
  const cerradosEnPlazo = closedCases.filter((record) => {
    const due = getDueDate(record);
    const close = parseDateTime(record.finReal) || parseDateTime(record.updatedAt);
    if (!due || !close) return false;
    const closeDay = new Date(close.getFullYear(), close.getMonth(), close.getDate());
    return closeDay.getTime() <= due.getTime();
  }).length;
  const sla = closedCases.length ? (cerradosEnPlazo / closedCases.length) * 100 : 0;
  const allAlerts = getDateAlerts(cases);
  const casosConAlerta = new Set(allAlerts.map((alert) => alert.caseId)).size;
  const casosConAlertaAlta = new Set(
    allAlerts
      .filter((alert) => alert.nivel === "Alta")
      .map((alert) => alert.caseId)
  ).size;

  return {
    total,
    activos,
    vencidos,
    promedioDias,
    sla,
    casosConAlerta,
    casosConAlertaAlta,
    allAlerts
  };
}

function renderKpis() {
  const metrics = computeDashboardMetrics(state.cases);

  if (pillCiclo) pillCiclo.textContent = `Ciclo promedio: ${metrics.promedioDias.toFixed(1)} dias`;
  if (pillSla) pillSla.textContent = `SLA: ${Math.round(metrics.sla)}%`;

  renderRectGroupChart(chartResumen, [
    { label: "Total casos", value: metrics.total, color: "#2f73c8" },
    { label: "Activos", value: metrics.activos, color: "#f08a1e" },
    { label: "Vencidos", value: metrics.vencidos, color: "#de4d2a" },
    { label: "Alerta activa", value: metrics.casosConAlerta, color: "#9d5fe6" },
    { label: "Alerta alta", value: metrics.casosConAlertaAlta, color: "#b63522" }
  ]);

  const stateCounts = getConfiguredStates(true).map((status) => ({
    label: status,
    value: state.cases.filter((record) => record.estado === status).length,
    color: getStatusColor(status)
  }));
  renderRectGroupChart(chartEstados, stateCounts);
}

function renderRows() {
  const filtered = getFilteredCases();
  casesBody.innerHTML = "";

  if (!filtered.length) {
    const emptyRow = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 10;
    cell.className = "empty";
    cell.textContent = "No hay casos para mostrar con los filtros actuales.";
    emptyRow.appendChild(cell);
    casesBody.appendChild(emptyRow);
    return;
  }

  filtered.forEach((record) => {
    const row = rowTemplate.content.firstElementChild.cloneNode(true);
    row.classList.add("row-item", `status-${statusClass(record.estado)}`);

    const codeCell = row.querySelector('[data-col="codigo"]');
    const codeText = document.createElement("span");
    codeText.className = "mono";
    codeText.textContent = record.codigo;
    codeCell.appendChild(codeText);

    const solicitudCell = row.querySelector('[data-col="numeroSolicitud"]');
    const solicitudText = document.createElement("span");
    solicitudText.className = "mono";
    solicitudText.textContent = record.numeroSolicitud || "-";
    solicitudCell.appendChild(solicitudText);

    row.querySelector('[data-col="numeroCliente"]').textContent = record.numeroCliente || "-";

    const clientCell = row.querySelector('[data-col="cliente"]');
    clientCell.textContent = record.cliente || "-";
    const direccion = composeAddress(record);
    if (direccion) {
      const sub = document.createElement("div");
      sub.style.color = "#60717f";
      sub.style.fontSize = "0.78rem";
      sub.textContent = direccion;
      clientCell.appendChild(sub);
    }

    row.querySelector('[data-col="empresaElectrica"]').textContent = record.empresaElectrica || "-";
    row.querySelector('[data-col="tipo"]').textContent = record.tipo || "-";

    const statusCell = row.querySelector('[data-col="estado"]');
    const statusTag = document.createElement("span");
    statusTag.className = `tag ${statusClass(record.estado)}`;
    statusTag.textContent = record.estado;
    statusCell.appendChild(statusTag);

    row.querySelector('[data-col="t4Requerido"]').textContent = formatDate(record.t4Requerido);
    row.querySelector('[data-col="responsable"]').textContent = record.responsable || "-";

    const actionsCell = row.querySelector('[data-col="acciones"]');
    const actions = document.createElement("div");
    actions.className = "cell-actions";

    const viewBtn = document.createElement("button");
    viewBtn.type = "button";
    viewBtn.className = "btn btn-mini";
    viewBtn.dataset.action = "view";
    viewBtn.dataset.id = record.id;
    viewBtn.textContent = "Ver";
    actions.appendChild(viewBtn);

    const minuteBtn = document.createElement("button");
    minuteBtn.type = "button";
    minuteBtn.className = "btn btn-mini btn-ghost";
    minuteBtn.dataset.action = "minute-action";
    minuteBtn.dataset.id = record.id;
    minuteBtn.textContent = "Accion";
    actions.appendChild(minuteBtn);

    const factibilidadCount = normalizeFactibilidadPdfs(record.factibilidadPdfs).length;
    const downloadBtn = document.createElement("button");
    downloadBtn.type = "button";
    downloadBtn.className = "btn btn-mini btn-ghost";
    downloadBtn.dataset.action = "download-files";
    downloadBtn.dataset.id = record.id;
    downloadBtn.textContent = "Bajar archivos";
    downloadBtn.disabled = factibilidadCount === 0;
    downloadBtn.title = factibilidadCount
      ? `${factibilidadCount} PDF(s) disponible(s)`
      : "Sin cartas de factibilidad para este caso.";
    actions.appendChild(downloadBtn);

    actionsCell.appendChild(actions);
    casesBody.appendChild(row);
  });
}

function addDaysToDateTime(value, days) {
  const date = parseDateTime(value);
  const safeDays = Number(days);
  if (!date || !Number.isFinite(safeDays)) return "";
  const result = new Date(date.getTime());
  result.setDate(result.getDate() + safeDays);
  return result.toISOString();
}

function diffCalendarDays(startValue, endValue) {
  const start = parseDateTime(startValue);
  const end = parseDateTime(endValue);
  if (!start || !end) return null;
  const startDay = new Date(start.getFullYear(), start.getMonth(), start.getDate());
  const endDay = new Date(end.getFullYear(), end.getMonth(), end.getDate());
  const diffMs = endDay.getTime() - startDay.getTime();
  return Math.ceil(diffMs / (24 * 60 * 60 * 1000));
}

function getDaysToDateTime(value) {
  const target = parseDateTime(value);
  if (!target) return null;
  const targetDay = new Date(target.getFullYear(), target.getMonth(), target.getDate());
  const today = parseDateOnly(localDateForInput());
  const diffMs = targetDay.getTime() - today.getTime();
  return Math.ceil(diffMs / (24 * 60 * 60 * 1000));
}

function buildWorkflowSequenceFromHistory(history = [], fallbackDate = "") {
  const sequence = [];
  const seenConsecutive = (status, at = "") => {
    if (!status) return;
    const lastStatus = sequence[sequence.length - 1]?.status;
    if (!sequence.length || lastStatus !== status) {
      sequence.push({ status, date: at || fallbackDate });
    }
  };
  const safeFallback = parseDateTime(fallbackDate)?.toISOString() || new Date().toISOString();

  history
    .map((entry) => ({
      from: normalizeEstado(entry.from || "", { allowUnknown: true }),
      to: normalizeEstado(entry.to || "", { allowUnknown: true }),
      changedAt: entry.changedAt
    }))
    .forEach((entry) => {
      const at = parseDateTime(entry.changedAt)?.toISOString() || safeFallback;
      seenConsecutive(entry.from, safeFallback);
      seenConsecutive(entry.to, at);
    });

  return sequence;
}

function buildWorkflowDisplaySequence(history = [], fallbackDate = "", currentStatus = "") {
  const configuredStates = getConfiguredStates(true);
  const stateIndex = new Map(configuredStates.map((status, index) => [status, index]));
  const timeline = buildWorkflowSequenceFromHistory(history, fallbackDate);
  const normalizedCurrent = normalizeEstado(currentStatus, { allowUnknown: true }) || "";

  const timelineSet = new Set();
  let maxCompletedIndex = -1;
  timeline.forEach((step) => {
    if (!step.status) return;
    const index = stateIndex.get(step.status);
    timelineSet.add(step.status);
    if (Number.isInteger(index)) {
      maxCompletedIndex = Math.max(maxCompletedIndex, index);
    }
  });

  const used = new Set();
  const display = timeline.map((step) => ({
    status: String(step.status || ""),
    date: String(step.date || ""),
    state: "done",
    isCurrent: Boolean(normalizedCurrent && normalizeEstado(step.status, { allowUnknown: true }) === normalizedCurrent)
  })).filter((step) => {
    if (!step.status) return false;
    if (used.has(step.status)) return false;
    used.add(step.status);
    return true;
  });

  if (normalizedCurrent && !timelineSet.has(normalizedCurrent) && normalizedCurrent !== "") {
    const currentEntry = {
      status: normalizedCurrent,
      date: timeline.length ? timeline[timeline.length - 1]?.date : fallbackDate,
      state: "done",
      isCurrent: true
    };
    display.push(currentEntry);
    used.add(normalizedCurrent);
  }

  const future = configuredStates
    .filter((status, index) => index > maxCompletedIndex)
    .filter((status) => status && !used.has(status))
    .map((status) => ({
      status,
      date: "",
      state: "pending",
      isCurrent: false
    }));

  return [...display, ...future];
}

function createWorkflowCellElement(sequence = []) {
  const wrapper = document.createElement("div");
  wrapper.className = "workflow-sequence workflow-sequence--diagram";
  if (!sequence.length) {
    const empty = document.createElement("span");
    empty.className = "workflow-sequence-empty";
    empty.textContent = "Sin transiciones";
    wrapper.appendChild(empty);
    return wrapper;
  }

  sequence.forEach((stepData, index) => {
    const status = typeof stepData === "string" ? stepData : stepData?.status || "";
    const date = typeof stepData === "object" ? stepData?.date : "";
    const state = typeof stepData === "object" ? stepData?.state : "done";
    const isCurrent = typeof stepData === "object" && stepData?.isCurrent;

    const stepWrap = document.createElement("span");
    stepWrap.className = "workflow-seq-step";
    stepWrap.classList.add(`workflow-seq-step-${state}`);
    if (isCurrent) stepWrap.classList.add("workflow-seq-step--active");

    const step = document.createElement("span");
    const progressClass = state === "pending" ? "workflow-seq-chip--pending" : "workflow-seq-chip--done";
    step.className = `tag workflow-seq-chip ${statusClass(status)} ${progressClass}`;
    step.textContent = status;
    stepWrap.appendChild(step);

    if (date) {
      const dateNode = document.createElement("span");
      dateNode.className = "workflow-seq-date";
      dateNode.textContent = formatDate(date);
      stepWrap.appendChild(dateNode);
    }

    wrapper.appendChild(stepWrap);

    if (index < sequence.length - 1) {
      const connector = document.createElement("span");
      connector.className = "workflow-seq-connector";
      connector.innerHTML = "<span class=\"connector-line\"></span><span class=\"connector-arrow\">→</span>";
      wrapper.appendChild(connector);
    }
  });

  return wrapper;
}

function renderStatusHistory() {
  if (!statusHistoryBody) return;
  const q = searchInput.value.trim().toLowerCase();
  const filter = filterEstado.value;
  statusHistoryBody.innerHTML = "";

  const historyRows = state.cases
    .map((record) => {
      const history = Array.isArray(record.statusHistory) ? [...record.statusHistory] : [];
      history.sort((a, b) => new Date(a.changedAt).getTime() - new Date(b.changedAt).getTime());

      const normalizedHistory = history.map((entry) => ({
        ...entry,
        from: normalizeEstado(entry.from || "", { allowUnknown: true }),
        to: normalizeEstado(entry.to || "", { allowUnknown: true })
      }));

      const latestEntry = normalizedHistory[normalizedHistory.length - 1] || {};
      const fallbackDate = record.updatedAt || record.createdAt || new Date().toISOString();
      const workflowSequence = buildWorkflowSequenceFromHistory(normalizedHistory, fallbackDate);
      const workflowStates = workflowSequence.map((entry) => entry.status || entry);
      const currentStatus = workflowStates[workflowStates.length - 1]
        || normalizeEstado(record.estado || getInitialStatus(), { allowUnknown: true })
        || getInitialStatus();
      const displayWorkflowSequence = buildWorkflowDisplaySequence(normalizedHistory, fallbackDate, currentStatus);
      const previousStatus = workflowStates.length >= 2
        ? workflowStates[workflowStates.length - 2]
        : "-";

      const changedAt = latestEntry.changedAt || fallbackDate;
      const rule = getWorkflowRuleByFrom(currentStatus);
      const expectedNextStatus = rule ? rule.to : "-";
      const expectedChangeAt = rule ? addDaysToDateTime(changedAt, rule.maxDias) : "";

      let cumplimiento = "-";
      if (rule && expectedChangeAt) {
        const remaining = getDaysToDateTime(expectedChangeAt);
        if (remaining == null) {
          cumplimiento = "-";
        } else if (remaining < 0) {
          cumplimiento = `Vencido ${Math.abs(remaining)} dia(s)`;
        } else {
          cumplimiento = `Pendiente (${remaining} dia(s))`;
        }
      }

      return {
        codigo: record.codigo || "-",
        numeroSolicitud: record.numeroSolicitud || "-",
        cliente: record.cliente || "-",
        from: previousStatus || "-",
        to: currentStatus,
        changedAt,
        expectedNextStatus,
        expectedChangeAt,
        cumplimiento,
        workflowSequence: displayWorkflowSequence
      };
    })
    .filter((entry) => {
      if (filter && entry.to !== filter) return false;
      if (!q) return true;
      const workflowText = (entry.workflowSequence || [])
        .map((step) => step.status || step)
        .join(" ");
      const bag = `${entry.codigo} ${entry.numeroSolicitud} ${entry.cliente} ${entry.from} ${entry.to} ${entry.expectedNextStatus} ${entry.cumplimiento} ${workflowText}`.toLowerCase();
      return bag.includes(q);
    })
    .sort((a, b) => new Date(b.changedAt).getTime() - new Date(a.changedAt).getTime());

  if (!historyRows.length) {
    const emptyRow = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 10;
    cell.className = "empty";
    cell.textContent = "No hay cambios de estado para mostrar con los filtros actuales.";
    emptyRow.appendChild(cell);
    statusHistoryBody.appendChild(emptyRow);
    return;
  }

  historyRows.forEach((entry) => {
    const tr = document.createElement("tr");
    tr.className = "row-item";

    const tdFecha = document.createElement("td");
    tdFecha.textContent = formatDateTime(entry.changedAt);
    tr.appendChild(tdFecha);

    const tdCodigo = document.createElement("td");
    const code = document.createElement("span");
    code.className = "mono";
    code.textContent = entry.codigo;
    tdCodigo.appendChild(code);
    tr.appendChild(tdCodigo);

    const tdSolicitud = document.createElement("td");
    const solicitud = document.createElement("span");
    solicitud.className = "mono";
    solicitud.textContent = entry.numeroSolicitud;
    tdSolicitud.appendChild(solicitud);
    tr.appendChild(tdSolicitud);

    const tdCliente = document.createElement("td");
    tdCliente.textContent = entry.cliente;
    tr.appendChild(tdCliente);

    const tdFrom = document.createElement("td");
    tdFrom.textContent = entry.from;
    tr.appendChild(tdFrom);

    const tdTo = document.createElement("td");
    const tag = document.createElement("span");
    tag.className = `tag ${statusClass(entry.to)}`;
    tag.textContent = entry.to;
    tdTo.appendChild(tag);
    tr.appendChild(tdTo);

    const tdWorkflow = document.createElement("td");
    tdWorkflow.appendChild(createWorkflowCellElement(entry.workflowSequence || []));
    tr.appendChild(tdWorkflow);

    const tdExpectedStatus = document.createElement("td");
    if (entry.expectedNextStatus === "-") {
      tdExpectedStatus.textContent = "-";
    } else {
      const nextTag = document.createElement("span");
      nextTag.className = `tag ${statusClass(entry.expectedNextStatus)}`;
      nextTag.textContent = entry.expectedNextStatus;
      tdExpectedStatus.appendChild(nextTag);
    }
    tr.appendChild(tdExpectedStatus);

    const tdExpectedDate = document.createElement("td");
    tdExpectedDate.textContent = entry.expectedChangeAt ? formatDate(entry.expectedChangeAt) : "-";
    tr.appendChild(tdExpectedDate);

    const tdCumplimiento = document.createElement("td");
    tdCumplimiento.textContent = entry.cumplimiento;
    tr.appendChild(tdCumplimiento);

    statusHistoryBody.appendChild(tr);
  });
}

function applyStatusTransition(caseId, nextStatus) {
  const record = state.cases.find((item) => item.id === caseId);
  if (!record) return false;

  const previousStatus = normalizeEstado(record.estado, { allowUnknown: true });
  const normalizedNext = normalizeEstado(nextStatus, { allowUnknown: true });

  if (!normalizedNext || normalizedNext === previousStatus) {
    return false;
  }

  const allowed = getAllowedNextStatuses(previousStatus);
  if (!allowed.includes(normalizedNext)) {
    alert(`Transición no permitida de "${previousStatus}" a "${normalizedNext}".`);
    return false;
  }

  const nowIso = new Date().toISOString();
  const history = Array.isArray(record.statusHistory) ? [...record.statusHistory] : [];
  history.push(createStatusEntry(normalizedNext, previousStatus, nowIso));

  const updates = {
    estado: normalizedNext,
    statusHistory: history,
    updatedAt: nowIso
  };

  if (normalizedNext === getClosedStatus() && !record.finReal) {
    updates.finReal = localDateTimeForInput();
  }

  state.cases = state.cases.map((item) => (
    item.id === caseId ? { ...item, ...updates } : item
  ));

  saveCases();
  return true;
}

function renderStatusTransitions() {
  if (!statusMovesBody) return;
  statusMovesBody.innerHTML = "";

  const showOnlyWithTransitions = !!showTransitionsOnlyToggle?.checked;
  let moves = state.cases
    .map((record) => {
      const status = normalizeEstado(record.estado, { allowUnknown: true });
      const nextOptions = getAllowedNextStatuses(status);
      const hasTransition = nextOptions.length > 0;
      return {
        id: record.id,
        codigo: record.codigo || "-",
        numeroSolicitud: record.numeroSolicitud || "-",
        cliente: record.cliente || "-",
        estado: status,
        nextOptions,
        hasTransition
      };
    });
  if (showOnlyWithTransitions) {
    moves = moves.filter((entry) => entry.hasTransition);
  }

  if (!moves.length) {
    const emptyRow = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 6;
    cell.className = "empty";
    cell.textContent = showOnlyWithTransitions
      ? "No hay casos con transición disponible."
      : "No hay casos para mostrar.";
    emptyRow.appendChild(cell);
    statusMovesBody.appendChild(emptyRow);
    return;
  }

  moves.forEach((entry) => {
    const tr = document.createElement("tr");
    tr.className = "row-item";

    const tdCodigo = document.createElement("td");
    const code = document.createElement("span");
    code.className = "mono";
    code.textContent = entry.codigo;
    tdCodigo.appendChild(code);
    tr.appendChild(tdCodigo);

    const tdSolicitud = document.createElement("td");
    const solicitud = document.createElement("span");
    solicitud.className = "mono";
    solicitud.textContent = entry.numeroSolicitud;
    tdSolicitud.appendChild(solicitud);
    tr.appendChild(tdSolicitud);

    const tdCliente = document.createElement("td");
    tdCliente.textContent = entry.cliente;
    tr.appendChild(tdCliente);

    const tdCurrent = document.createElement("td");
    const currentBadge = document.createElement("span");
    currentBadge.className = `tag ${statusClass(entry.estado)}`;
    currentBadge.textContent = entry.estado;
    tdCurrent.appendChild(currentBadge);
    tr.appendChild(tdCurrent);

    const tdSelect = document.createElement("td");
    const select = document.createElement("select");
    select.className = "status-move-select";
    select.dataset.action = "move-to";
    select.dataset.id = entry.id;
    if (!entry.hasTransition) {
      const option = document.createElement("option");
      option.value = "";
      option.textContent = "Sin transición configurada";
      select.appendChild(option);
      select.disabled = true;
    } else {
      entry.nextOptions.forEach((status) => {
        const option = document.createElement("option");
        option.value = status;
        option.textContent = status;
        select.appendChild(option);
      });
      select.value = entry.nextOptions[0];
    }
    tdSelect.appendChild(select);
    tr.appendChild(tdSelect);

    const tdAction = document.createElement("td");
    const actionBtn = document.createElement("button");
    actionBtn.type = "button";
    actionBtn.className = "btn btn-mini";
    actionBtn.textContent = "Actualizar";
    actionBtn.dataset.action = "apply-status-move";
    actionBtn.dataset.id = entry.id;
    if (!entry.hasTransition) {
      actionBtn.disabled = true;
    }
    tdAction.appendChild(actionBtn);
    tr.appendChild(tdAction);

    statusMovesBody.appendChild(tr);
  });
}

function getDaysToDate(dateValue) {
  const target = parseDateOnly(dateValue);
  if (!target) return null;
  const today = parseDateOnly(localDateForInput());
  const diffMs = target.getTime() - today.getTime();
  return Math.ceil(diffMs / (24 * 60 * 60 * 1000));
}

function getCurrentStatusStart(record) {
  const history = Array.isArray(record.statusHistory) ? [...record.statusHistory] : [];
  if (!history.length) {
    return record.updatedAt || record.createdAt || "";
  }
  history.sort((a, b) => new Date(a.changedAt).getTime() - new Date(b.changedAt).getTime());
  const latest = history[history.length - 1];
  return latest.changedAt || record.updatedAt || record.createdAt || "";
}

function getElapsedDaysFromDateTime(value) {
  const start = parseDateTime(value);
  if (!start) return null;
  const startDay = new Date(start.getFullYear(), start.getMonth(), start.getDate());
  const today = parseDateOnly(localDateForInput());
  const diffMs = today.getTime() - startDay.getTime();
  return Math.max(0, Math.ceil(diffMs / (24 * 60 * 60 * 1000)));
}

function buildStatusKpiAlertsForCase(record) {
  const rule = getWorkflowRuleByFrom(record.estado);
  if (!rule) return [];

  const statusStart = getCurrentStatusStart(record);
  const elapsed = getElapsedDaysFromDateTime(statusStart);
  if (elapsed == null) return [];

  const remaining = rule.maxDias - elapsed;
  if (remaining < 0) {
    return [{
      nivel: "Alta",
      tipo: `SLA estado ${rule.from} -> ${rule.to}`,
      detalle: `Atraso de ${Math.abs(remaining)} dia(s). Limite: ${rule.maxDias} dia(s)`
    }];
  }

  if (remaining <= 1) {
    return [{
      nivel: "Media",
      tipo: `SLA estado ${rule.from} -> ${rule.to}`,
      detalle: remaining === 0
        ? `Limite hoy (${rule.maxDias} dia(s))`
        : `Limite en ${remaining} dia(s) (max ${rule.maxDias})`
    }];
  }

  return [];
}

function buildDateAlertsForCase(record) {
  const alerts = [];
  const closed = isClosed(record);
  const dueDays = getRemainingDays(record);
  const dueDate = getDueDate(record);
  const neededDays = getDaysToDate(record.fechaNecesitadaCliente);
  const neededDate = parseDateOnly(record.fechaNecesitadaCliente);

  if (!closed && dueDays !== null) {
    if (dueDays < 0) {
      alerts.push({
        nivel: "Alta",
        tipo: "Fin planificado vencido",
        detalle: `Atraso de ${Math.abs(dueDays)} dia(s)`
      });
    } else if (dueDays <= 2) {
      alerts.push({
        nivel: "Media",
        tipo: "Fin planificado proximo",
        detalle: dueDays === 0 ? "Vence hoy" : `Vence en ${dueDays} dia(s)`
      });
    }
  }

  if (!closed && neededDays !== null) {
    if (neededDays < 0) {
      alerts.push({
        nivel: "Alta",
        tipo: "Fecha necesitada vencida",
        detalle: `Compromiso cliente vencido hace ${Math.abs(neededDays)} dia(s)`
      });
    } else if (neededDays <= 2) {
      alerts.push({
        nivel: "Media",
        tipo: "Fecha necesitada proxima",
        detalle: neededDays === 0 ? "Fecha cliente hoy" : `Fecha cliente en ${neededDays} dia(s)`
      });
    }
  }

  if (!closed && dueDate && neededDate && neededDate.getTime() < dueDate.getTime()) {
    alerts.push({
      nivel: "Alta",
      tipo: "Brecha plan vs cliente",
      detalle: "La fecha cliente es anterior al fin planificado"
    });
  }

  return alerts;
}

function getDateAlerts(records = getFilteredCases()) {
  const priority = { Alta: 0, Media: 1, Baja: 2 };
  return records
    .flatMap((record) => {
      const allAlertsForCase = [
        ...buildDateAlertsForCase(record),
        ...buildStatusKpiAlertsForCase(record)
      ];
      return allAlertsForCase.map((alert) => ({
        ...alert,
        caseId: record.id,
        codigo: record.codigo || "-",
        numeroSolicitud: record.numeroSolicitud || "-",
        cliente: record.cliente || "-",
        estado: record.estado || "-",
        finPlanificado: record.finPlanificado || "",
        fechaNecesitadaCliente: record.fechaNecesitadaCliente || ""
      }));
    })
    .sort((a, b) => {
      const pa = priority[a.nivel] ?? 9;
      const pb = priority[b.nivel] ?? 9;
      if (pa !== pb) return pa - pb;
      return a.codigo.localeCompare(b.codigo);
    });
}

function createCalendarEventItem(record) {
  const due = getDueDate(record);
  const eventItem = document.createElement("article");
  eventItem.className = "calendar-event";

  const header = document.createElement("div");
  header.className = "calendar-event-header";

  const code = document.createElement("span");
  code.className = "calendar-event-code";
  code.textContent = record.codigo || "-";
  header.appendChild(code);

  const dueLabel = document.createElement("span");
  dueLabel.className = "calendar-event-date";
  dueLabel.textContent = due ? due.toLocaleDateString("es-CL") : "-";
  header.appendChild(dueLabel);

  eventItem.appendChild(header);

  const title = document.createElement("div");
  title.className = "calendar-event-client";
  title.textContent = `${record.cliente || "-"} (${record.numeroSolicitud || "-"})`;
  eventItem.appendChild(title);

  const footer = document.createElement("div");
  footer.className = "calendar-event-footer";

  const statusTag = document.createElement("span");
  statusTag.className = `tag ${statusClass(record.estado)}`;
  statusTag.textContent = record.estado || "-";
  footer.appendChild(statusTag);

  if (record.empresaElectrica) {
    const supplier = document.createElement("span");
    supplier.className = "calendar-event-company";
    supplier.textContent = record.empresaElectrica;
    footer.appendChild(supplier);
  }

  eventItem.appendChild(footer);

  return eventItem;
}

function renderCalendar() {
  if (!calendarGrid || !calendarMonthLabel || !calendarUnscheduledBody) return;

  calendarGrid.innerHTML = "";
  const monthStart = getMonthStart(calendarMonthCursor);
  const eventsByDue = getCalendarCasesByDueDate(state.cases);
  const mode = getCalendarFilterMode();
  const mondayStart = (new Date(monthStart.getFullYear(), monthStart.getMonth(), 1).getDay() + 6) % 7;
  const firstCellDate = new Date(monthStart);
  firstCellDate.setDate(1 - mondayStart);
  const today = localDateForInput();

  calendarMonthLabel.textContent = getCalendarMonthTitle(monthStart);

  for (let offset = 0; offset < 42; offset += 1) {
    const currentDate = new Date(
      firstCellDate.getFullYear(),
      firstCellDate.getMonth(),
      firstCellDate.getDate() + offset
    );
    const key = dateToInputValue(currentDate);
    const events = eventsByDue.get(key) || [];
    const inMonth = currentDate.getMonth() === monthStart.getMonth()
      && currentDate.getFullYear() === monthStart.getFullYear();
    const isToday = key === today;

    const dayCell = document.createElement("div");
    dayCell.className = "calendar-day";
    if (!inMonth) dayCell.classList.add("calendar-day--outside");
    if (isToday) dayCell.classList.add("calendar-day--today");

    const dayNumber = document.createElement("span");
    dayNumber.className = "calendar-day-number";
    dayNumber.textContent = String(currentDate.getDate());
    dayCell.appendChild(dayNumber);

    const eventsByDay = events.filter((record) => calendarCaseInFilterMode(record, mode));
    if (!eventsByDay.length) {
      const empty = document.createElement("p");
      empty.className = "calendar-day-empty";
      empty.textContent = "Sin entrega";
      dayCell.appendChild(empty);
    } else {
      const eventStack = document.createElement("div");
      eventStack.className = "calendar-events";

      eventsByDay.slice(0, 3).forEach((record) => {
        eventStack.appendChild(createCalendarEventItem(record));
      });

      if (eventsByDay.length > 3) {
        const more = document.createElement("div");
        more.className = "calendar-event-more";
        more.textContent = `+ ${eventsByDay.length - 3} más`;
        eventStack.appendChild(more);
      }

      dayCell.appendChild(eventStack);
    }

    calendarGrid.appendChild(dayCell);
  }

  const pendingCases = state.cases.filter((record) => {
    const due = getDueDate(record);
    if (due) return false;
    if (!calendarCaseInFilterMode(record, mode)) return false;
    return true;
  }).sort((a, b) => {
    const aDate = parseDateOnly(a.fechaSolicitud);
    const bDate = parseDateOnly(b.fechaSolicitud);
    if (!aDate && !bDate) return 0;
    if (!aDate) return 1;
    if (!bDate) return -1;
    return aDate.getTime() - bDate.getTime();
  });

  calendarUnscheduledBody.innerHTML = "";
  if (!pendingCases.length) {
    const empty = document.createElement("tr");
    const cell = document.createElement("td");
    cell.className = "empty";
    cell.colSpan = 7;
    cell.textContent = "No hay casos sin fecha de entrega con los filtros actuales.";
    empty.appendChild(cell);
    calendarUnscheduledBody.appendChild(empty);
    return;
  }

  pendingCases.forEach((record) => {
    const tr = document.createElement("tr");
    tr.className = "row-item";

    const tdCode = document.createElement("td");
    const code = document.createElement("span");
    code.className = "mono";
    code.textContent = record.codigo || "-";
    tdCode.appendChild(code);
    tr.appendChild(tdCode);

    const tdSolicitud = document.createElement("td");
    tdSolicitud.textContent = record.numeroSolicitud || "-";
    tr.appendChild(tdSolicitud);

    const tdCliente = document.createElement("td");
    tdCliente.textContent = record.cliente || "-";
    tr.appendChild(tdCliente);

    const tdSupplier = document.createElement("td");
    tdSupplier.textContent = record.empresaElectrica || "-";
    tr.appendChild(tdSupplier);

    const tdStatus = document.createElement("td");
    const status = document.createElement("span");
    status.className = `tag ${statusClass(record.estado)}`;
    status.textContent = record.estado || "-";
    tdStatus.appendChild(status);
    tr.appendChild(tdStatus);

    const tdRequestDate = document.createElement("td");
    tdRequestDate.textContent = formatDate(record.fechaSolicitud);
    tr.appendChild(tdRequestDate);

    const tdPlazo = document.createElement("td");
    tdPlazo.textContent = Number.isFinite(Number(record.plazoDias)) ? String(record.plazoDias) : "-";
    tr.appendChild(tdPlazo);

    calendarUnscheduledBody.appendChild(tr);
  });
}

function renderDateAlerts() {
  if (!alertsBody) return;
  alertsBody.innerHTML = "";
  const alerts = getDateAlerts(getFilteredCases());

  if (!alerts.length) {
    const emptyRow = document.createElement("tr");
    const cell = document.createElement("td");
    cell.colSpan = 6;
    cell.className = "empty";
    cell.textContent = "No hay alertas para mostrar con los filtros actuales.";
    emptyRow.appendChild(cell);
    alertsBody.appendChild(emptyRow);
    return;
  }

  alerts.forEach((alert) => {
    const tr = document.createElement("tr");
    tr.className = `row-item alert-row alert-${alert.nivel.toLowerCase()}`;

    const tdNivel = document.createElement("td");
    const badge = document.createElement("span");
    badge.className = `alert-badge alert-${alert.nivel.toLowerCase()}`;
    badge.textContent = alert.nivel;
    tdNivel.appendChild(badge);
    tr.appendChild(tdNivel);

    const tdTipo = document.createElement("td");
    tdTipo.textContent = alert.tipo;
    tr.appendChild(tdTipo);

    const tdCodigo = document.createElement("td");
    const code = document.createElement("span");
    code.className = "mono";
    code.textContent = alert.codigo;
    tdCodigo.appendChild(code);
    tr.appendChild(tdCodigo);

    const tdSolicitud = document.createElement("td");
    const solicitud = document.createElement("span");
    solicitud.className = "mono";
    solicitud.textContent = alert.numeroSolicitud;
    tdSolicitud.appendChild(solicitud);
    tr.appendChild(tdSolicitud);

    const tdCliente = document.createElement("td");
    tdCliente.textContent = alert.cliente;
    tr.appendChild(tdCliente);

    const tdEstado = document.createElement("td");
    const estadoTag = document.createElement("span");
    estadoTag.className = `tag ${statusClass(alert.estado)}`;
    estadoTag.textContent = alert.estado;
    tdEstado.appendChild(estadoTag);
    tr.appendChild(tdEstado);

    alertsBody.appendChild(tr);
  });
}

function exportDateAlertsCsv() {
  const alerts = getDateAlerts(getFilteredCases());
  const headers = [
    "Nivel",
    "Alerta",
    "Codigo",
    "Numero solicitud",
    "Cliente",
    "Estado",
    "Fin planificado",
    "Fecha necesitada cliente",
    "Detalle"
  ];

  const rows = alerts.map((alert) => [
    alert.nivel,
    alert.tipo,
    alert.codigo,
    alert.numeroSolicitud,
    alert.cliente,
    alert.estado,
    formatDate(alert.finPlanificado),
    formatDate(alert.fechaNecesitadaCliente),
    alert.detalle
  ].map(escapeCsv));

  const csv = [headers.join(","), ...rows.map((row) => row.join(","))].join("\n");
  const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = `alertas_fechas_kpi_${localDateForInput().replaceAll("-", "")}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

function escapeHtml(value) {
  return String(value ?? "")
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll("\"", "&quot;")
    .replaceAll("'", "&#39;");
}

function buildUrgentCasesForExecutiveReport(alerts) {
  const urgentAlerts = alerts.filter((alert) => alert.nivel === "Alta");
  const caseById = new Map(state.cases.map((record) => [record.id, record]));
  const grouped = new Map();

  urgentAlerts.forEach((alert) => {
    const key = alert.caseId || `${alert.codigo}-${alert.numeroSolicitud}`;
    const existing = grouped.get(key);
    if (!existing) {
      grouped.set(key, {
        caseId: alert.caseId || "",
        codigo: alert.codigo || "-",
        numeroSolicitud: alert.numeroSolicitud || "-",
        cliente: alert.cliente || "-",
        estado: alert.estado || "-",
        finPlanificado: alert.finPlanificado || "",
        fechaNecesitadaCliente: alert.fechaNecesitadaCliente || "",
        tipos: [alert.tipo],
        detalles: [alert.detalle]
      });
      return;
    }
    if (alert.tipo && !existing.tipos.includes(alert.tipo)) {
      existing.tipos.push(alert.tipo);
    }
    if (alert.detalle && !existing.detalles.includes(alert.detalle)) {
      existing.detalles.push(alert.detalle);
    }
  });

  return Array.from(grouped.values())
    .map((item) => {
      const source = caseById.get(item.caseId);
      return {
        ...item,
        responsable: source?.responsable || "-",
        direccion: source ? composeAddress(source) : "-"
      };
    })
    .sort((a, b) => String(a.codigo).localeCompare(String(b.codigo)));
}

function exportExecutiveReportPdf() {
  if (!canUseScope("reportes", "view")) {
    window.alert("Tu usuario no tiene permiso para generar reportes.");
    return;
  }

  const metrics = computeDashboardMetrics(state.cases);
  const urgentCases = buildUrgentCasesForExecutiveReport(metrics.allAlerts);

  const payload = {
    generatedAt: new Date().toLocaleString("es-CL"),
    kpis: {
      total: Number(metrics.total || 0),
      activos: Number(metrics.activos || 0),
      vencidos: Number(metrics.vencidos || 0),
      casosConAlerta: Number(metrics.casosConAlerta || 0),
      casosConAlertaAlta: Number(metrics.casosConAlertaAlta || 0),
      sla: Math.round(Number(metrics.sla || 0)),
      promedioDias: Number(metrics.promedioDias || 0),
      casosUrgentes: Number(urgentCases.length || 0)
    },
    stateSummary: getConfiguredStates(true).map((status) => ({
      estado: status,
      cantidad: state.cases.filter((record) => record.estado === status).length
    })),
    urgentCases: urgentCases.map((item) => ({
      codigo: item.codigo || "-",
      numeroSolicitud: item.numeroSolicitud || "-",
      cliente: item.cliente || "-",
      estado: item.estado || "-",
      alertas: item.tipos?.join(" | ") || "-",
      detalles: item.detalles?.join(" | ") || "-",
      finPlanificado: formatDate(item.finPlanificado),
      fechaNecesitadaCliente: formatDate(item.fechaNecesitadaCliente),
      responsable: item.responsable || "-"
    }))
  };

  fetch(buildApiUrl("/report/executive"), {
    method: "POST",
    headers: {
      "Content-Type": "application/json",
      "X-App-Scope": "reportes",
    },
    body: JSON.stringify(payload)
  })
    .then(async (response) => {
      if (!response.ok) {
        const err = await response.text();
        throw new Error(err || `Error ${response.status}`);
      }
      return response.blob();
    })
    .then((blob) => {
      const filename = `reporte_ejecutivo_${new Date().toISOString().slice(0, 10).replaceAll("-", "")}.pdf`;
      const url = URL.createObjectURL(blob);
      const a = document.createElement("a");
      a.href = url;
      a.download = filename;
      a.click();
      URL.revokeObjectURL(url);
    })
    .catch((error) => {
      console.error("No se pudo descargar el reporte ejecutivo", error);
      alert("No se pudo generar el reporte PDF. Intenta nuevamente.");
    });
}

function render() {
  renderKpis();
  renderRows();
  renderStatusHistory();
  renderStatusTransitions();
  renderDateAlerts();
  renderCalendar();
  renderMinuteRows();
  renderMinuteMeetingsHistory();
}

function upsertCase(payload) {
  const wasEditing = Boolean(state.editingId);
  let affectedCaseId = null;
  const nowIso = new Date().toISOString();
  const plan = derivePlanDates(payload.fechaSolicitud, payload.plazoDias);
  const region = resolveRegionName(payload.region || "");
  const comunaCiudad = resolveComunaName(region, payload.comunaCiudad || "") || String(payload.comunaCiudad || "").trim();
  const calle = String(payload.calle || "").trim();
  const numero = String(payload.numero || "").trim();
  const newObservation = String(payload.observaciones || "").trim();
  const normalizedPayload = {
    ...payload,
    calle,
    numero,
    region,
    comunaCiudad,
    direccion: composeAddress({ calle, numero, comunaCiudad, region }),
    ...plan,
    estado: normalizeEstado(payload.estado)
  };
  delete normalizedPayload.observaciones;

  if (!state.editingId) {
    const year = getYearFromDateValue(normalizedPayload.fechaSolicitud);
    normalizedPayload.codigo = generateNextCodigo(year);
  }

  if (state.editingId) {
    state.cases = state.cases.map((record) => {
      if (record.id !== state.editingId) return record;
      affectedCaseId = record.id;
      const prevStatus = normalizeEstado(record.estado, { allowUnknown: true });
      const nextStatus = normalizedPayload.estado;
      const history = Array.isArray(record.statusHistory) ? [...record.statusHistory] : [];
      const observations = mergeObservaciones(
        normalizeObservaciones(record.observaciones, record.createdAt || nowIso),
        newObservation
      );
      if (prevStatus !== nextStatus) {
        history.push(createStatusEntry(nextStatus, prevStatus, nowIso));
      }
      return {
        ...record,
        ...normalizedPayload,
        factibilidadPdfs: normalizeFactibilidadPdfs(record.factibilidadPdfs),
        statusHistory: history,
        observaciones: observations,
        updatedAt: nowIso
      };
    });
  } else {
    const initialStatus = normalizedPayload.estado;
    const shouldAutoStart = !isClosed({ estado: initialStatus });
    if (shouldAutoStart && !normalizedPayload.inicioReal) {
      normalizedPayload.inicioReal = localDateTimeForInput();
    }
    const autoSessionStart = parseDateTime(normalizedPayload.inicioReal)?.toISOString() || nowIso;
    const autoSessions = shouldAutoStart && !normalizedPayload.finReal
      ? [{
        start: autoSessionStart,
        end: null
      }]
      : [];
    const newCase = {
      id: uid(),
      ...normalizedPayload,
      observaciones: mergeObservaciones([], newObservation),
      sesiones: autoSessions,
      factibilidadPdfs: [],
      statusHistory: [createStatusEntry(initialStatus, "", nowIso)],
      createdAt: nowIso,
      updatedAt: nowIso
    };
    state.cases.push(newCase);
    affectedCaseId = newCase.id;
  }
  saveCases();
  clearForm();
  render();
  if (wasEditing) {
    setView("dashboard");
  }
  return {
    caseId: affectedCaseId,
    wasEditing,
  };
}

function setFormFromRecord(record) {
  const plan = derivePlanDates(record.fechaSolicitud, record.plazoDias);
  renderEstadoOptions();
  form.codigo.value = record.codigo || "";
  form.numeroSolicitud.value = record.numeroSolicitud || "";
  form.numeroCliente.value = record.numeroCliente || "";
  form.tipo.value = record.tipo || "";
  form.cliente.value = record.cliente || "";
  form.empresaElectrica.value = record.empresaElectrica || "";
  form.responsable.value = record.responsable || "";
  form.calle.value = record.calle || "";
  form.numero.value = record.numero || "";
  const region = resolveRegionName(record.region || "") || inferRegionByComuna(record.comunaCiudad || "");
  refreshRegionOptions(region, record.comunaCiudad || "");
  form.fechaSolicitud.value = record.fechaSolicitud || "";
  form.plazoDias.value = String(record.plazoDias || "15");
  form.fechaNecesitadaCliente.value = record.fechaNecesitadaCliente || "";
  form.t4Requerido.value = record.t4Requerido || "";
  form.inicioPlanificado.value = record.inicioPlanificado || plan.inicioPlanificado;
  form.finPlanificado.value = record.finPlanificado || plan.finPlanificado;
  form.estado.value = normalizeEstado(record.estado || getInitialStatus(), { allowUnknown: true });
  form.inicioReal.value = record.inicioReal || "";
  form.finReal.value = record.finReal || "";
  form.observaciones.value = "";
  renderObservacionesHistory(record.observaciones || []);
  if (factibilidadPdfInput) {
    factibilidadPdfInput.value = "";
  }
  renderFactibilidadFiles(record);
  form.codigo.readOnly = true;
}

function startTimer(id) {
  const record = state.cases.find((item) => item.id === id);
  if (!record || getOpenSession(record)) return;
  if (isClosed(record)) return;
  if (!record.inicioReal) {
    record.inicioReal = localDateTimeForInput();
  }
  record.sesiones.push({
    start: new Date().toISOString(),
    end: null
  });
  record.updatedAt = new Date().toISOString();
  saveCases();
  render();
}

function stopTimer(id) {
  const record = state.cases.find((item) => item.id === id);
  if (!record) return;
  const session = getOpenSession(record);
  if (!session) return;
  session.end = new Date().toISOString();
  record.updatedAt = new Date().toISOString();
  saveCases();
  render();
}

function deleteCase(id) {
  state.cases = state.cases.filter((item) => item.id !== id);
  saveCases();
  if (state.editingId === id) {
    clearForm();
  }
  render();
}

function exportCsv() {
  const headers = [
    "Codigo",
    "Numero solicitud",
    "Numero cliente",
    "Cliente",
    "Empresa electrica",
    "Tipo",
    "Estado",
    "Fecha solicitud",
    "Plazo dias",
    "Inicio planificado",
    "Fin planificado",
    "Fecha necesitada cliente",
    "T4 requerido",
    "Horas trabajadas",
    "Inicio real",
    "Fin real",
    "Responsable",
    "Calle",
    "Numero",
    "Comuna/Ciudad",
    "Region",
    "Direccion",
    "Estado informado (minuta)",
    "Accion comprometida (minuta)",
    "Fecha compromiso (minuta)",
    "Responsable (minuta)",
    "Comentario ejecutivo (minuta)",
    "Observaciones"
  ];

  const rows = state.cases.map((record) => {
    const dueDate = getDueDate(record);
    const observations = normalizeObservaciones(record.observaciones)
      .map((entry) => `${entry.texto} (${formatDateTime(entry.createdAt)})`)
      .join(" | ");
    return [
      record.codigo,
      record.numeroSolicitud || "",
      record.numeroCliente || "",
      record.cliente,
      record.empresaElectrica || "",
      record.tipo,
      record.estado,
      formatDate(record.fechaSolicitud),
      record.plazoDias,
      formatDate(record.inicioPlanificado),
      formatDate(record.finPlanificado || dateToInputValue(dueDate)),
      formatDate(record.fechaNecesitadaCliente),
      formatDate(record.t4Requerido),
      (totalTrackedMinutes(record) / 60).toFixed(2),
      formatDateTime(record.inicioReal),
      formatDateTime(record.finReal),
      record.responsable || "",
      record.calle || "",
      record.numero || "",
      record.comunaCiudad || "",
      record.region || "",
      composeAddress(record),
      record.minutaEstadoInformado || "",
      record.minutaAccion || "",
      formatDate(record.minutaFechaCompromiso),
      record.minutaResponsable || "",
      record.minutaComentario || "",
      observations
    ].map(escapeCsv);
  });

  const csv = [headers.join(","), ...rows.map((row) => row.join(","))].join("\n");
  const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = `control_empalmes_${localDateForInput().replaceAll("-", "")}.csv`;
  a.click();
  URL.revokeObjectURL(url);
}

async function saveMinuteFromForm() {
  if (!canUseScope("reportes", "edit")) {
    window.alert("Tu usuario no tiene permiso para editar la minuta.");
    return false;
  }

  const meetingPayload = buildMinuteMeetingPayload();
  const includedActions = meetingPayload.actions.filter((row) => row.include !== false);
  if (!meetingPayload.meetingClient) {
    window.alert("Completa el campo Cliente / Contraparte para guardar la reunión.");
    return false;
  }
  if (!meetingPayload.meetingDate) {
    window.alert("Completa la fecha de reunión.");
    return false;
  }
  if (!includedActions.length && !meetingPayload.summary && !meetingPayload.otherAgreements && !meetingPayload.generalCommitments) {
    window.alert("Agrega al menos una acción, un resumen o acuerdos para guardar la reunión.");
    return false;
  }

  try {
    const response = await apiRequest("/state/minute", {
      method: "PUT",
      body: JSON.stringify({
        meeting: meetingPayload,
        actions: meetingPayload.actions,
      }),
    });

    if (Array.isArray(response?.cases)) {
      state.cases = loadCases(response.cases);
    }
    if (Array.isArray(response?.minuteMeetings)) {
      state.minuteMeetings = loadMinuteMeetings(response.minuteMeetings);
    }
    state.minuteDraft = createMinuteDraft(response?.meeting || meetingPayload);

    writeLocalBackup({
      cases: state.cases,
      workflowRules: state.workflowRules,
      minuteMeetings: state.minuteMeetings,
    });
    clearSyncError();
    render();
    window.alert(`Reunión guardada. Acciones actualizadas: ${includedActions.length}.`);
    return true;
  } catch (error) {
    showSyncErrorOnce("No se pudo guardar la minuta de reunión", error);
    window.alert("No se pudo guardar la minuta en servidor. Revisa permisos o conexión.");
    return false;
  }
}

async function exportMinuteMeetingPdf(meetingSource = null) {
  if (!canUseScope("reportes", "view")) {
    window.alert("Tu usuario no tiene permiso para generar PDF de minuta.");
    return;
  }

  let meetingPayload;
  if (meetingSource && typeof meetingSource === "object") {
    meetingPayload = {
      id: String(meetingSource.id || "").trim(),
      meetingDate: String(meetingSource.meetingDate || "").trim() || localDateForInput(),
      meetingClient: String(meetingSource.meetingClient || "").trim(),
      meetingTitle: String(meetingSource.meetingTitle || "").trim(),
      attendees: Array.isArray(meetingSource.attendees) ? meetingSource.attendees : [],
      summary: String(meetingSource.summary || "").trim(),
      otherAgreements: String(meetingSource.otherAgreements || "").trim(),
      generalCommitments: String(meetingSource.generalCommitments || "").trim(),
      actions: normalizeMinuteActions(meetingSource.actions),
    };
  } else {
    meetingPayload = buildMinuteMeetingPayload();
  }

  if (!meetingPayload.meetingClient) {
    window.alert("Completa Cliente / Contraparte antes de generar el PDF.");
    return;
  }

  const payload = {
    reportType: "meeting-minute",
    generatedAt: new Date().toLocaleString("es-CL"),
    meeting: meetingPayload,
  };

  try {
    const response = await fetch(buildApiUrl("/report/executive"), {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        "X-App-Scope": "reportes",
      },
      body: JSON.stringify(payload),
    });
    if (!response.ok) {
      const err = await response.text();
      throw new Error(err || `Error ${response.status}`);
    }

    const blob = await response.blob();
    const fallbackName = `minuta_reunion_cliente_${localDateForInput().replaceAll("-", "")}.pdf`;
    const header = response.headers.get("Content-Disposition") || "";
    const match = header.match(/filename=\"?([^\";]+)\"?/i);
    const filename = match?.[1] ? String(match[1]).trim() : fallbackName;
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement("a");
    anchor.href = url;
    anchor.download = filename || fallbackName;
    anchor.click();
    URL.revokeObjectURL(url);
  } catch (error) {
    console.error("No se pudo generar el PDF de la minuta", error);
    window.alert("No se pudo generar el PDF de la minuta. Intenta nuevamente.");
  }
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  const formData = new FormData(form);
  const selectedFactibilidadFiles = factibilidadPdfInput
    ? Array.from(factibilidadPdfInput.files || [])
    : [];

  const invalidFile = selectedFactibilidadFiles.find((file) => {
    const fileName = String(file?.name || "").toLowerCase();
    const isPdf = file.type === "application/pdf" || fileName.endsWith(".pdf");
    return !isPdf || file.size > FACTIBILIDAD_MAX_FILE_SIZE_BYTES;
  });
  if (invalidFile) {
    alert("Solo se permiten PDF de hasta 20 MB por archivo.");
    return;
  }

  const payload = {
    codigo: String(formData.get("codigo") || "").trim(),
    numeroSolicitud: String(formData.get("numeroSolicitud") || "").trim(),
    numeroCliente: String(formData.get("numeroCliente") || "").trim(),
    tipo: String(formData.get("tipo") || "").trim(),
    cliente: String(formData.get("cliente") || "").trim(),
    empresaElectrica: String(formData.get("empresaElectrica") || "").trim(),
    responsable: String(formData.get("responsable") || "").trim(),
    calle: String(formData.get("calle") || "").trim(),
    numero: String(formData.get("numero") || "").trim(),
    region: String(formData.get("region") || "").trim(),
    comunaCiudad: String(formData.get("comunaCiudad") || "").trim(),
    fechaSolicitud: String(formData.get("fechaSolicitud") || ""),
    plazoDias: Number(formData.get("plazoDias") || 15),
    fechaNecesitadaCliente: String(formData.get("fechaNecesitadaCliente") || ""),
    t4Requerido: String(formData.get("t4Requerido") || ""),
    estado: String(formData.get("estado") || getInitialStatus()),
    inicioReal: String(formData.get("inicioReal") || ""),
    finReal: String(formData.get("finReal") || ""),
    observaciones: String(formData.get("observaciones") || "").trim()
  };

  if (payload.inicioReal && payload.finReal) {
    const start = parseDateTime(payload.inicioReal);
    const end = parseDateTime(payload.finReal);
    if (!start || !end || end.getTime() < start.getTime()) {
      alert("La fecha fin real debe ser mayor o igual al inicio real.");
      return;
    }
  }

  if (payload.estado === getClosedStatus() && !payload.finReal) {
    payload.finReal = localDateTimeForInput();
  }

  const upsertResult = upsertCase(payload);
  if (!selectedFactibilidadFiles.length || !upsertResult?.caseId) {
    return;
  }

  try {
    await saveCasesNow();
    const uploadResult = await uploadFactibilidadPdfs(upsertResult.caseId, selectedFactibilidadFiles);
    const currentCase = state.cases.find((record) => record.id === upsertResult.caseId);
    if (currentCase && uploadResult.uploaded.length) {
      currentCase.factibilidadPdfs = mergeFactibilidadPdfs(currentCase.factibilidadPdfs, uploadResult.uploaded);
      saveCases();
      render();
    }

    if (uploadResult.rejected.length) {
      alert(`Algunos archivos no se pudieron cargar (${uploadResult.rejected.length}).`);
      return;
    }

    alert(`Carta(s) cargada(s): ${uploadResult.uploaded.length}.`);
  } catch (error) {
    console.error("No se pudieron cargar las cartas de factibilidad", error);
    alert(`El caso se guardo, pero no se pudieron cargar los PDF: ${error?.message || error}`);
  }
});

cancelEditBtn.addEventListener("click", clearForm);
searchInput.addEventListener("input", () => {
  renderRows();
  renderStatusHistory();
  renderDateAlerts();
  renderCalendar();
});
filterEstado.addEventListener("change", () => {
  renderRows();
  renderStatusHistory();
  renderDateAlerts();
  renderCalendar();
});
if (minuteSearchInput) {
  minuteSearchInput.addEventListener("input", () => {
    renderMinuteRows();
  });
}
if (minuteFilterEstado) {
  minuteFilterEstado.addEventListener("change", () => {
    renderMinuteRows();
  });
}
[
  minuteMeetingDateInput,
  minuteMeetingClientInput,
  minuteMeetingTitleInput,
  minuteAttendeesInput,
  minuteSummaryInput,
  minuteOtherAgreementsInput,
  minuteGeneralCommitmentsInput,
].forEach((input) => {
  if (!input) return;
  input.addEventListener("input", () => {
    readMinuteDraftFromHeaderInputs();
  });
  input.addEventListener("change", () => {
    readMinuteDraftFromHeaderInputs();
  });
});
if (minuteForm) {
  minuteForm.addEventListener("submit", async (event) => {
    event.preventDefault();
    await saveMinuteFromForm();
  });
}
if (minuteClearBtn) {
  minuteClearBtn.addEventListener("click", () => {
    clearMinuteForm();
  });
}
if (minuteBody) {
  minuteBody.addEventListener("input", () => {
    collectMinuteActionsFromRows();
  });
  minuteBody.addEventListener("change", () => {
    collectMinuteActionsFromRows();
  });
}
if (minuteExportPdfBtn) {
  minuteExportPdfBtn.addEventListener("click", () => {
    exportMinuteMeetingPdf();
  });
}
if (minuteNewBtn) {
  minuteNewBtn.addEventListener("click", () => {
    clearMinuteForm();
  });
}
if (minuteHistoryBody) {
  minuteHistoryBody.addEventListener("click", (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    const action = String(target.dataset.action || "").trim();
    const id = String(target.dataset.id || "").trim();
    if (!action || !id) return;
    const meeting = state.minuteMeetings.find((item) => String(item.id || "") === id);
    if (!meeting) return;

    if (action === "minute-meeting-edit") {
      setMinuteDraftFromMeeting(meeting);
      setView("minuta");
      window.scrollTo({ top: 0, behavior: "smooth" });
      return;
    }
    if (action === "minute-meeting-pdf") {
      exportMinuteMeetingPdf(meeting);
    }
  });
}
if (calendarPrevMonthBtn) {
  calendarPrevMonthBtn.addEventListener("click", () => {
    moveCalendarMonth(-1);
  });
}
if (calendarNextMonthBtn) {
  calendarNextMonthBtn.addEventListener("click", () => {
    moveCalendarMonth(1);
  });
}
if (calendarTodayBtn) {
  calendarTodayBtn.addEventListener("click", () => {
    setCalendarMonth(getMonthStart(new Date()));
    renderCalendar();
  });
}
if (calendarStateFilter) {
  calendarStateFilter.addEventListener("change", () => {
    renderCalendar();
  });
}
exportCsvBtn.addEventListener("click", exportCsv);
form.fechaSolicitud.addEventListener("change", () => {
  refreshPlanFields();
  refreshAutoCodigo(true);
});
form.plazoDias.addEventListener("input", refreshPlanFields);
form.plazoDias.addEventListener("change", refreshPlanFields);
if (regionSelect) {
  regionSelect.addEventListener("change", () => {
    refreshComunaOptions(regionSelect.value, "");
  });
}
if (exportAlertsBtn) {
  exportAlertsBtn.addEventListener("click", exportDateAlertsCsv);
}
if (exportExecutivePdfBtn) {
  exportExecutivePdfBtn.addEventListener("click", exportExecutiveReportPdf);
}
if (refreshStatusMovesBtn) {
  refreshStatusMovesBtn.addEventListener("click", renderStatusTransitions);
}
if (showTransitionsOnlyToggle) {
  showTransitionsOnlyToggle.addEventListener("change", renderStatusTransitions);
}
if (checkDbConnectionBtn) {
  checkDbConnectionBtn.addEventListener("click", checkDatabaseConnection);
}
if (addWorkflowRowBtn) {
  addWorkflowRowBtn.addEventListener("click", () => {
    if (!workflowBody) return;
    workflowBody.appendChild(createWorkflowRow());
  });
}
if (workflowBody) {
  workflowBody.addEventListener("click", (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    if (target.dataset.action !== "remove-workflow-row") return;
    const row = target.closest("tr.workflow-row");
    if (!row) return;
    row.remove();
    const remaining = workflowBody.querySelectorAll("tr.workflow-row").length;
    if (!remaining) {
      workflowBody.appendChild(createWorkflowRow());
    }
  });
}
if (saveWorkflowBtn) {
  saveWorkflowBtn.addEventListener("click", () => {
    if (hasInvalidWorkflowRows()) {
      alert("Completa Estado actual, Proximo estado y Plazo (dias) en todas las filas.");
      return;
    }
    const nextRules = readWorkflowRulesFromTable();
    if (!nextRules.length) {
      alert("Debes configurar al menos un tramo de estado.");
      return;
    }
    state.workflowRules = cloneWorkflowRules(nextRules);
    saveWorkflowRules();
    renderWorkflowTable();
    renderEstadoOptions();
    state.cases = state.cases.map((record) => {
      const fallbackDate = parseDateTime(record.updatedAt)?.toISOString()
        || parseDateTime(record.createdAt)?.toISOString()
        || new Date().toISOString();
      const normalizedStatus = normalizeEstado(record.estado, { allowUnknown: true });
      return {
        ...record,
        estado: normalizedStatus,
        statusHistory: normalizeStatusHistory(record.statusHistory, normalizedStatus, fallbackDate)
      };
    });
    saveCases();
    render();
  });
}
if (resetWorkflowBtn) {
  resetWorkflowBtn.addEventListener("click", () => {
    const ok = window.confirm("Se restablecera la configuracion base de estados y plazos. Continuar?");
    if (!ok) return;
    state.workflowRules = cloneWorkflowRules(DEFAULT_WORKFLOW_RULES);
    saveWorkflowRules();
    renderWorkflowTable();
    renderEstadoOptions();
    render();
  });
}

casesBody.addEventListener("click", (event) => {
  const target = event.target;
  if (!(target instanceof HTMLElement)) return;
  const action = target.dataset.action;
  const id = target.dataset.id;
  if (!action || !id) return;

  if (action === "view") {
    const record = state.cases.find((item) => item.id === id);
    if (!record) return;
    state.editingId = id;
    setFormFromRecord(record);
    formTitle.textContent = `Caso ${record.codigo}`;
    saveBtn.textContent = "Actualizar caso";
    cancelEditBtn.hidden = false;
    setView("ingreso");
    window.scrollTo({ top: 0, behavior: "smooth" });
    return;
  }
  if (action === "minute-action") {
    const record = state.cases.find((item) => item.id === id);
    if (!record) return;
    openMinuteActionFromDashboard(record);
    return;
  }
  if (action === "download-files") {
    const record = state.cases.find((item) => item.id === id);
    if (!record) return;
    openFactibilidadDownloads(record);
  }
});

if (statusMovesBody) {
  statusMovesBody.addEventListener("click", (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) return;
    const action = target.dataset.action;
    const id = target.dataset.id;
    if (!action || !id || action !== "apply-status-move") return;

    const row = target.closest("tr");
    if (!row) return;
    const select = row.querySelector('select[data-action="move-to"]');
    if (!select) return;
    const nextStatus = select.value;
    const ok = applyStatusTransition(id, nextStatus);
    if (ok) {
      render();
    }
  });
}

navButtons.forEach((button) => {
  button.addEventListener("click", () => {
    const view = button.dataset.navView || "dashboard";
    setView(view);
  });
});

if (openFormBtn) {
  openFormBtn.addEventListener("click", () => {
    setView("ingreso");
    form.numeroSolicitud.focus();
  });
}

if (goDashboardBtn) {
  goDashboardBtn.addEventListener("click", () => {
    setView("dashboard");
  });
}

if (clearDashboardFiltersBtn) {
  clearDashboardFiltersBtn.addEventListener("click", () => {
    resetDashboardFilters();
    render();
  });
}

async function init() {
  const localBackup = readLocalBackup();

  try {
    await loadAccessPolicy();
    applyPolicyToNavigation();
  } catch (error) {
    setDbConnectionStatus(`Permisos: ${error?.message || error}`, "error");
    window.alert(`No se pudo validar permisos del usuario: ${error?.message || error}`);
    return;
  }

  try {
    const remoteState = await loadRemoteState();
    const remoteCases = Array.isArray(remoteState.cases) ? remoteState.cases : [];
    const remoteWorkflow = Array.isArray(remoteState.workflowRules) ? remoteState.workflowRules : [];
    const remoteMinuteMeetings = Array.isArray(remoteState.minuteMeetings) ? remoteState.minuteMeetings : [];
    setDbConnectionStatus("Conexion con base de datos OK", "ok");

    if (!remoteCases.length && localBackup.cases.length) {
      const restore = window.confirm(
        `La base de datos esta vacia y existe respaldo local con ${localBackup.cases.length} caso(s). Deseas restaurarlo?`
      );
      if (restore) {
        state.cases = loadCases(localBackup.cases);
        state.workflowRules = loadWorkflowRules(localBackup.workflowRules);
        state.minuteMeetings = loadMinuteMeetings(localBackup.minuteMeetings);
        await Promise.all([saveCasesNow(), saveWorkflowRulesNow()]);
      } else {
        state.cases = loadCases(remoteCases);
        state.workflowRules = loadWorkflowRules(remoteWorkflow);
        state.minuteMeetings = loadMinuteMeetings(remoteMinuteMeetings);
      }
    } else {
      state.workflowRules = loadWorkflowRules(remoteWorkflow);
      state.cases = loadCases(remoteCases);
      state.minuteMeetings = loadMinuteMeetings(remoteMinuteMeetings);
    }

    writeLocalBackup({
      cases: state.cases,
      workflowRules: state.workflowRules,
      minuteMeetings: state.minuteMeetings,
    });
    clearSyncError();
  } catch (error) {
    const hasBackup = localBackup.cases.length || localBackup.workflowRules.length || localBackup.minuteMeetings.length;
    if (hasBackup) {
      state.workflowRules = loadWorkflowRules(localBackup.workflowRules);
      state.cases = loadCases(localBackup.cases);
      state.minuteMeetings = loadMinuteMeetings(localBackup.minuteMeetings);
      window.alert("Sin conexion a base de datos. Se cargo respaldo local temporal.");
      setDbConnectionStatus(`Sin conexion a base de datos: ${error?.message || error}`, "error");
    } else {
      state.workflowRules = cloneWorkflowRules(DEFAULT_WORKFLOW_RULES);
      state.cases = [];
      state.minuteMeetings = [];
      setDbConnectionStatus(`Sin conexion a base de datos: ${error?.message || error}`, "error");
    }
    showSyncErrorOnce("No se pudieron cargar datos desde la base de datos", error);
  }

  renderWorkflowTable();
  renderEstadoOptions();
  resetDashboardFilters();
  clearForm();
  state.minuteDraft = createMinuteDraft();
  clearMinuteForm();
  setView("dashboard");
  render();

  setInterval(() => {
    const hasActive = state.cases.some((record) => getOpenSession(record));
    if (hasActive) {
      renderRows();
      renderKpis();
    }
  }, 30000);
}

init();
