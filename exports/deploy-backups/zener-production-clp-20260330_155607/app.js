const state = {
  projects: [],
  activities: [],
  materials: [],
  moMaster: [],
  stageDefaults: { materials: [], labor: [] },
  workTariffs: [],
  receptions: [],
  stages: [],
  crews: [],
  monday: {
    matrixData: null,
    scope: { project_id: "", from: "", to: "" },
    laneFilter: "",
    search: "",
    manualLaneByProject: {},
    draggingProjectKey: "",
  },
  predictions: {
    scope: {},
    stages: [],
    materials: [],
    finalWorkMo: [],
  },
  dbStatus: null,
  authPolicy: null,
  currentView: "projects",
  projectPbBySpecCache: {},
};

const ZENER_VIEW_SCOPE_MAP = {
  projects: "projects",
  catalogs: "catalogs",
  "master-materials": "master_materials",
  "master-mo": "master_mo",
  materials: "materials",
  "stage-progress": "stage_progress",
  "final-work": "final_work",
  reports: "reports",
};
const CURRENT_BASE_PATH =
  window.location && window.location.origin && window.location.origin !== "null"
    ? `${window.location.origin}${window.location.pathname.replace(/[^/]*$/, "")}`
    : "";
const CONFIGURED_ZENER_API_BASE = String(window.ZENER_API_URL || "").trim().replace(/\/+$/, "");
const ZENER_API_BASE = CONFIGURED_ZENER_API_BASE || (CURRENT_BASE_PATH ? `${CURRENT_BASE_PATH}api` : "/api");
const ZENER_ASSET_BASE = CURRENT_BASE_PATH || "/";
const FIXED_CLIENT_NAME = "Zener Austral";
const OTHER_COMMUNE_VALUE = "__OTRA_COMUNA__";
const OTHER_CREW_SPECIALTY_VALUE = "__OTRA_ESPECIALIDAD__";
let REGION_COMMUNES = {};
let editingProjectId = null;
let editingActivityId = null;
let editingStageId = null;
let editingStageMaterialDefaultId = null;
let editingStageLaborDefaultId = null;
let editingReceptionDoc = null;
let editingProgressRecordId = null;
let editingFinalWorkAddressId = 0;
let html2CanvasLoaderPromise = null;

const STATUS_LABEL = {
  PLANIFICADO: "Planificado",
  EN_EJECUCION: "En ejecucion",
  EN_DOCUMENTACION: "En documentacion",
  PAUSADO: "Pausado",
  CERRADO: "Cerrado",
};

const MONDAY_LANES = [
  { key: "risk", title: "En Riesgo" },
  { key: "progress", title: "En Progreso" },
  { key: "done", title: "Completado" },
  { key: "pending", title: "Sin Avance" },
];

const MONDAY_LANE_LABEL = Object.fromEntries(MONDAY_LANES.map((lane) => [lane.key, lane.title]));

function $(id) {
  return document.getElementById(id);
}

function resolveSessionUserKey() {
  const fromWindow = [
    window.FTTH_USER_KEY,
    window.FTTH_USER,
    window.APP_USER_KEY,
    typeof window.APP_USER === "string" ? window.APP_USER : window.APP_USER?.username,
    typeof window.currentUser === "string" ? window.currentUser : window.currentUser?.username,
  ]
    .map((value) => String(value ?? "").trim())
    .find((value) => value.length > 0);
  if (fromWindow) return fromWindow.slice(0, 120);

  try {
    const fromStorage = [
      localStorage.getItem("ftth.pmo.user"),
      localStorage.getItem("ftth_user"),
      localStorage.getItem("app_user"),
      localStorage.getItem("username"),
    ]
      .map((value) => String(value ?? "").trim())
      .find((value) => value.length > 0);
    if (fromStorage) return fromStorage.slice(0, 120);
  } catch {
    // Ignora bloqueo de localStorage en contextos restringidos.
  }
  return "local-user";
}

const SESSION_USER_KEY = resolveSessionUserKey();

function esc(value) {
  return String(value ?? "")
    .replaceAll("&", "&amp;")
    .replaceAll("<", "&lt;")
    .replaceAll(">", "&gt;")
    .replaceAll('"', "&quot;")
    .replaceAll("'", "&#39;");
}

function fmtNum(value, digits = 2) {
  const n = Number(value || 0);
  return n.toLocaleString("es-CL", {
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  });
}

function fmtCurrencyClp(value) {
  const n = Number(value || 0);
  return n.toLocaleString("es-CL", {
    style: "currency",
    currency: "CLP",
    minimumFractionDigits: 0,
    maximumFractionDigits: 0,
  });
}

function renderFinalWorkSummaryExcel(container, items, emptyMessage = "Sin datos") {
  if (!container) return;
  const pairs = (Array.isArray(items) ? items : [])
    .map((entry) => {
      const label = Array.isArray(entry) ? entry[0] : "";
      const value = Array.isArray(entry) ? entry[1] : "";
      return [String(label || "").trim(), String(value ?? "").trim()];
    })
    .filter(([label]) => label.length > 0);

  if (!pairs.length) {
    container.innerHTML = `
      <div class="table-wrap finalwork-summary-wrap">
        <table class="finalwork-summary-table">
          <tbody>
            <tr><td class="finalwork-summary-empty">${esc(emptyMessage)}</td></tr>
          </tbody>
        </table>
      </div>
    `;
    return;
  }

  const headers = pairs.map(([label]) => `<th>${esc(label)}</th>`).join("");
  const values = pairs.map(([, value]) => `<td>${esc(value || "-")}</td>`).join("");
  container.innerHTML = `
    <div class="table-wrap finalwork-summary-wrap">
      <table class="finalwork-summary-table">
        <thead>
          <tr>${headers}</tr>
        </thead>
        <tbody>
          <tr>${values}</tr>
        </tbody>
      </table>
    </div>
  `;
}

function shortLabel(value, maxLen = 14) {
  const text = String(value ?? "").trim();
  if (!text) return "-";
  if (text.length <= maxLen) return text;
  return `${text.slice(0, Math.max(3, maxLen - 3))}...`;
}

function todayIso() {
  const now = new Date();
  const t = new Date(now.getTime() - now.getTimezoneOffset() * 60000);
  return t.toISOString().slice(0, 10);
}

function fileTimestamp() {
  const now = new Date();
  const yyyy = String(now.getFullYear());
  const mm = String(now.getMonth() + 1).padStart(2, "0");
  const dd = String(now.getDate()).padStart(2, "0");
  const hh = String(now.getHours()).padStart(2, "0");
  const mi = String(now.getMinutes()).padStart(2, "0");
  return `${yyyy}${mm}${dd}_${hh}${mi}`;
}

function safeFileToken(value, fallback = "Listado") {
  const token = String(value || "")
    .trim()
    .replace(/[^A-Za-z0-9_-]+/g, "_")
    .replace(/^_+|_+$/g, "");
  return token || fallback;
}

function downloadBlob(blob, filename) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  a.rel = "noopener";
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 4000);
}

function collectDocumentCssText() {
  let cssText = "";
  const sheets = Array.from(document.styleSheets || []);
  sheets.forEach((sheet) => {
    try {
      const rules = Array.from(sheet.cssRules || []);
      rules.forEach((rule) => {
        cssText += `${rule.cssText}\n`;
      });
    } catch {
      // Ignora hojas bloqueadas por CORS.
    }
  });
  return cssText;
}

function syncCloneFormValues(sourceRoot, cloneRoot) {
  const sourceFields = Array.from(sourceRoot.querySelectorAll("input, textarea, select"));
  const cloneFields = Array.from(cloneRoot.querySelectorAll("input, textarea, select"));
  sourceFields.forEach((sourceField, index) => {
    const cloneField = cloneFields[index];
    if (!cloneField) return;
    const tag = String(sourceField.tagName || "").toUpperCase();
    if (tag === "INPUT") {
      const sourceInput = sourceField;
      const cloneInput = cloneField;
      cloneInput.value = sourceInput.value || "";
      cloneInput.setAttribute("value", sourceInput.value || "");
      const inputType = String(sourceInput.type || "").toLowerCase();
      if (inputType === "checkbox" || inputType === "radio") {
        cloneInput.checked = Boolean(sourceInput.checked);
        if (sourceInput.checked) {
          cloneInput.setAttribute("checked", "checked");
        } else {
          cloneInput.removeAttribute("checked");
        }
      }
    } else if (tag === "TEXTAREA") {
      const sourceTextArea = sourceField;
      const cloneTextArea = cloneField;
      cloneTextArea.value = sourceTextArea.value || "";
      cloneTextArea.textContent = sourceTextArea.value || "";
    } else if (tag === "SELECT") {
      const sourceSelect = sourceField;
      const cloneSelect = cloneField;
      cloneSelect.value = sourceSelect.value || "";
      const cloneOptions = Array.from(cloneSelect.options || []);
      cloneOptions.forEach((option) => {
        if (option.value === sourceSelect.value) {
          option.selected = true;
          option.setAttribute("selected", "selected");
        } else {
          option.selected = false;
          option.removeAttribute("selected");
        }
      });
    }
  });
}

async function loadHtml2Canvas() {
  if (window.html2canvas) return window.html2canvas;
  if (html2CanvasLoaderPromise) return html2CanvasLoaderPromise;
  html2CanvasLoaderPromise = new Promise((resolve, reject) => {
    const script = document.createElement("script");
    script.src = "https://cdn.jsdelivr.net/npm/html2canvas@1.4.1/dist/html2canvas.min.js";
    script.async = true;
    script.onload = () => resolve(window.html2canvas);
    script.onerror = () => reject(new Error("No se pudo cargar libreria de captura"));
    document.head.appendChild(script);
  });
  return html2CanvasLoaderPromise;
}

async function renderElementPngFallback(element, { background = "#f4f6fb", scale = 2 } = {}) {
  const width = Math.max(
    1,
    Math.ceil(Math.max(element.scrollWidth, element.getBoundingClientRect().width))
  );
  const height = Math.max(
    1,
    Math.ceil(Math.max(element.scrollHeight, element.getBoundingClientRect().height))
  );

  const clone = element.cloneNode(true);
  syncCloneFormValues(element, clone);
  const cssText = collectDocumentCssText().replaceAll("</style>", "<\\/style>");
  const serialized = new XMLSerializer().serializeToString(clone);
  const svg = `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" viewBox="0 0 ${width} ${height}">
  <foreignObject x="0" y="0" width="${width}" height="${height}">
    <div xmlns="http://www.w3.org/1999/xhtml" style="width:${width}px;height:${height}px;background:${background};">
      <style>${cssText}</style>
      ${serialized}
    </div>
  </foreignObject>
</svg>`;

  const svgBlob = new Blob([svg], { type: "image/svg+xml;charset=utf-8" });
  const objectUrl = URL.createObjectURL(svgBlob);
  try {
    const img = await new Promise((resolve, reject) => {
      const image = new Image();
      image.onload = () => resolve(image);
      image.onerror = () => reject(new Error("No se pudo renderizar captura de Obra Final"));
      image.src = objectUrl;
    });
    const canvas = document.createElement("canvas");
    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));
    const ctx = canvas.getContext("2d");
    if (!ctx) {
      throw new Error("No se pudo inicializar canvas para captura");
    }
    ctx.fillStyle = background;
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.setTransform(scale, 0, 0, scale, 0, 0);
    ctx.drawImage(img, 0, 0, width, height);
    const blob = await new Promise((resolve, reject) => {
      canvas.toBlob((pngBlob) => {
        if (pngBlob) resolve(pngBlob);
        else reject(new Error("No se pudo generar PNG de la captura"));
      }, "image/png");
    });
    return blob;
  } finally {
    URL.revokeObjectURL(objectUrl);
  }
}

async function exportFinalWorkImage() {
  const panel = $("view-final-work");
  if (!panel) {
    throw new Error("No se encontró la vista de Obra Final");
  }

  const projectSelect = $("finalwork-project");
  const selectedOption = projectSelect?.selectedOptions?.[0] || null;
  const selectedText = String(selectedOption?.textContent || "").trim();
  const projectCode = selectedText.split("-")[0]?.trim() || "Proyecto";
  const filename = `Obra_Final_${safeFileToken(projectCode, "Proyecto")}_${fileTimestamp()}.png`;

  await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));

  const width = Math.max(
    1,
    Math.ceil(Math.max(panel.scrollWidth, panel.getBoundingClientRect().width))
  );
  const height = Math.max(
    1,
    Math.ceil(Math.max(panel.scrollHeight, panel.getBoundingClientRect().height))
  );
  const scale = Math.max(2, Math.min(3, window.devicePixelRatio || 2));

  let blob;
  try {
    const html2canvas = await loadHtml2Canvas();
    const canvas = await html2canvas(panel, {
      backgroundColor: "#f4f6fb",
      useCORS: true,
      logging: false,
      width,
      height,
      windowWidth: width,
      windowHeight: height,
      scrollX: 0,
      scrollY: 0,
      scale,
    });
    blob = await new Promise((resolve, reject) => {
      canvas.toBlob((pngBlob) => {
        if (pngBlob) resolve(pngBlob);
        else reject(new Error("No se pudo generar la imagen de Obra Final"));
      }, "image/png");
    });
  } catch {
    blob = await renderElementPngFallback(panel, { background: "#f4f6fb", scale });
  }

  downloadBlob(blob, filename);
}

function setStatus(message, isError = false) {
  const el = $("status");
  if (!el) return;
  el.classList.toggle("error", isError);
  el.textContent = message;
}

function renderDbStatus(info) {
  const badge = $("db-connection");
  if (!badge) return;

  if (!info) {
    badge.className = "db-indicator pending";
    badge.textContent = "DB: verificando...";
    badge.title = "";
    return;
  }

  const providerNames = { postgres: "PostgreSQL", sqlite: "SQLite", mysql: "MySQL" };
  const providerLabel = providerNames[String(info.provider || "").toLowerCase()] || String(info.provider || "DB");
  const requestedLabel = providerNames[String(info.requested_provider || "").toLowerCase()] || String(info.requested_provider || "DB");
  const isFallback = info.fallback_reason && info.requested_provider !== info.provider;
  const scope = info.database ? ` (${info.database})` : "";
  const stateLabel = isFallback ? "Fallback" : info.ok ? "Conectado" : "Error";
  badge.className = `db-indicator ${info.ok ? "ok" : "error"}`;
  badge.textContent = isFallback
    ? `${providerLabel}${scope}: ${stateLabel} (solicitado ${requestedLabel})`
    : `${providerLabel}${scope}: ${stateLabel}`;
  badge.title = info.message || info.fallback_reason || "";
}

function withApiBase(path) {
  const raw = String(path || "").trim();
  if (!raw) return ZENER_API_BASE;
  if (/^https?:\/\//i.test(raw)) return raw;
  let normalized = raw.startsWith("/") ? raw : `/${raw}`;
  normalized = normalized.replace(/^\/api(?=\/|$)/, "");
  return `${ZENER_API_BASE}${normalized}`;
}

function withAssetBase(path) {
  const raw = String(path || "").trim();
  if (!raw) return ZENER_ASSET_BASE;
  if (/^https?:\/\//i.test(raw)) return raw;
  const normalized = raw.replace(/^\/+/, "");
  return `${ZENER_ASSET_BASE}${normalized}`;
}

async function api(path, options = {}) {
  const method = String(options.method || "GET").toUpperCase();
  const scopeKey = inferScopeFromApiPath(path);
  if (path !== "/api/policy") {
    if (method === "GET" || method === "HEAD") {
      if (!canViewScope(scopeKey)) {
        throw new Error(`Sin permiso de visualizacion para ${scopeKey}.`);
      }
    } else if (!canEditScope(scopeKey)) {
      throw new Error(`Sin permiso de edicion para ${scopeKey}.`);
    }
  }

  const config = {
    method,
    headers: {
      "X-User": SESSION_USER_KEY,
      "X-App-Scope": scopeKey,
      ...(options.headers || {}),
    },
  };

  if (options.body !== undefined) {
    config.headers["Content-Type"] = "application/json";
    config.body = JSON.stringify(options.body);
  }

  const response = await fetch(withApiBase(path), config);
  let payload = null;
  try {
    payload = await response.json();
  } catch {
    payload = null;
  }

  if (!response.ok) {
    const message = payload && payload.error ? payload.error : `Error HTTP ${response.status}`;
    throw new Error(message);
  }

  return payload;
}

async function loadGeoCatalog() {
  const response = await fetch(withAssetBase("chile_geo.json"));
  if (!response.ok) {
    throw new Error("No se pudo cargar catalogo de regiones/comunas");
  }
  const payload = await response.json();
  if (!payload || typeof payload !== "object") {
    throw new Error("Catalogo de regiones/comunas invalido");
  }
  REGION_COMMUNES = payload;
}

function policyScopePermission(scopeKey) {
  const policy = state.authPolicy;
  if (!policy || typeof policy !== "object") return null;
  const scopes = policy.scopes && typeof policy.scopes === "object" ? policy.scopes : {};
  const normalizedScope = String(scopeKey || "").trim();
  if (normalizedScope && scopes[normalizedScope] && typeof scopes[normalizedScope] === "object") {
    return scopes[normalizedScope];
  }
  if (scopes.module && typeof scopes.module === "object") {
    return scopes.module;
  }
  return null;
}

function canViewScope(scopeKey) {
  if (!state.authPolicy) return true;
  const permission = policyScopePermission(scopeKey);
  return Boolean(permission && permission.can_view);
}

function canEditScope(scopeKey) {
  if (!state.authPolicy) return true;
  const permission = policyScopePermission(scopeKey);
  return Boolean(permission && permission.can_edit);
}

function scopeForView(view) {
  return ZENER_VIEW_SCOPE_MAP[String(view || "").trim()] || "module";
}

function firstAllowedView() {
  return Object.keys(ZENER_VIEW_SCOPE_MAP).find((view) => canViewScope(scopeForView(view))) || null;
}

function applyPolicyToTabs() {
  document.querySelectorAll(".tab").forEach((tab) => {
    const view = tab.dataset.view || "";
    const allowed = canViewScope(scopeForView(view));
    tab.hidden = !allowed;
    tab.disabled = !allowed;
  });
}

function inferScopeFromApiPath(path) {
  const safePath = String(path || "");
  if (safePath === "/api/policy") return "module";
  if (/^\/api\/projects\/\d+\/addresses(?:\/\d+)?$/.test(safePath)) return "final_work";
  if (safePath.startsWith("/api/projects")) return "projects";
  if (safePath.startsWith("/api/work-tariffs") || safePath.startsWith("/api/stages") || safePath.startsWith("/api/crews")) return "catalogs";
  if (safePath.startsWith("/api/materials/master")) return "master_materials";
  if (safePath.startsWith("/api/mo/master")) return "master_mo";
  if (
    safePath.startsWith("/api/activities")
    || safePath.startsWith("/api/materials/receptions")
    || safePath.startsWith("/api/materials/stock")
    || safePath.startsWith("/api/stage-defaults")
  ) {
    return "materials";
  }
  if (safePath.startsWith("/api/reports/stage-progress") || safePath.startsWith("/api/reports/summary") || safePath.startsWith("/api/reports/daily-progress")) {
    return "stage_progress";
  }
  if (safePath.startsWith("/api/monday/layout")) return "monday";
  if (safePath.startsWith("/api/reports/final-work") || safePath.startsWith("/api/final-work/rows") || safePath.startsWith("/api/predictions/final-work-mo")) return "final_work";
  if (safePath.startsWith("/api/reports/")) return "reports";
  if (safePath.startsWith("/api/predictions/most-used")) return "projects";
  return "module";
}

function setTab(view) {
  const safeView = Object.prototype.hasOwnProperty.call(ZENER_VIEW_SCOPE_MAP, view) ? view : "projects";
  const scopeKey = scopeForView(safeView);
  if (!canViewScope(scopeKey)) {
    const fallback = firstAllowedView();
    if (!fallback) {
      throw new Error("Tu usuario no tiene permisos de visualizacion para Zener FTTH PMO.");
    }
    if (fallback !== safeView) {
      return setTab(fallback);
    }
  }

  state.currentView = safeView;
  document.querySelectorAll(".tab").forEach((tab) => {
    tab.classList.toggle("active", tab.dataset.view === safeView);
  });
  document.querySelectorAll(".view").forEach((panel) => {
    panel.classList.toggle("active", panel.id === `view-${safeView}`);
  });
  refreshFinalWorkUiState();
}

function setProjectOptions(select, { includeAll = false, required = false } = {}) {
  if (!select) return;
  const current = select.value;
  const options = [];
  if (includeAll) {
    options.push(`<option value="">Todos</option>`);
  } else if (!required) {
    options.push(`<option value="">Selecciona</option>`);
  }
  options.push(
    ...state.projects.map(
      (p) => `<option value="${p.id}">${esc(p.project_code)} - ${esc(p.project_name)}</option>`
    )
  );
  select.innerHTML = options.join("");
  if (current && Array.from(select.options).some((op) => op.value === current)) {
    select.value = current;
  }
}

function setSupervisorFilterOptions(select) {
  if (!select) return;
  const current = String(select.value || "").trim();
  const values = Array.from(new Set(
    state.projects
      .map((p) => String(p?.supervisor_zener || "").trim())
      .filter(Boolean)
  ));
  values.sort((left, right) => left.localeCompare(right, "es", { sensitivity: "base" }));
  const options = ['<option value="">Todos los supervisores</option>'];
  values.forEach((value) => {
    options.push(`<option value="${esc(value)}">${esc(value)}</option>`);
  });
  select.innerHTML = options.join("");
  if (current && values.includes(current)) {
    select.value = current;
  }
}

function materialOptionHtml(material) {
  const code = String(material.cod ?? material.material_code ?? "").trim().toUpperCase();
  const uo = String(material.uo ?? material.description ?? "").trim();
  const label = uo ? `${code} - ${uo}` : code;
  return `<option value="${esc(code)}" label="${esc(label)}"></option>`;
}

function setMaterialsDatalist() {
  const datalist = $("materials-datalist");
  if (!datalist) return;
  datalist.innerHTML = state.materials.map((m) => materialOptionHtml(m)).join("");
}

function moOptionHtml(mo) {
  const code = String(mo.cod ?? mo.mo_code ?? "").trim().toUpperCase();
  const desc = String(mo.mo ?? mo.description ?? "").trim();
  const label = desc ? `${code} - ${desc}` : code;
  return `<option value="${esc(code)}" label="${esc(label)}"></option>`;
}

function setMoDatalist() {
  const datalist = $("mo-datalist");
  if (!datalist) return;
  datalist.innerHTML = state.moMaster.map((m) => moOptionHtml(m)).join("");
}

function normalizeMaterialCode(rawValue) {
  const raw = String(rawValue ?? "").trim().toUpperCase();
  if (!raw) return "";

  for (const material of state.materials) {
    const code = String(material.cod ?? material.material_code ?? "").trim().toUpperCase();
    if (!code) continue;
    if (raw === code || raw.startsWith(`${code} - `)) {
      return code;
    }
  }

  const splitIndex = raw.indexOf(" - ");
  if (splitIndex > 0) {
    return raw.slice(0, splitIndex).trim();
  }
  return raw;
}

function normalizeMoCode(rawValue) {
  const raw = String(rawValue ?? "").trim().toUpperCase();
  if (!raw) return "";
  for (const item of state.moMaster) {
    const code = String(item.cod ?? item.mo_code ?? "").trim().toUpperCase();
    if (!code) continue;
    if (raw === code || raw.startsWith(`${code} - `)) {
      return code;
    }
  }
  const splitIndex = raw.indexOf(" - ");
  if (splitIndex > 0) {
    return raw.slice(0, splitIndex).trim();
  }
  return raw;
}

function findMaterialByCode(code) {
  const target = String(code ?? "").trim().toUpperCase();
  if (!target) return null;
  return (
    state.materials.find((m) => String(m.cod ?? m.material_code ?? "").trim().toUpperCase() === target)
    || null
  );
}

function findMoByCode(code) {
  const target = String(code ?? "").trim().toUpperCase();
  if (!target) return null;
  return state.moMaster.find((m) => String(m.cod ?? m.mo_code ?? "").trim().toUpperCase() === target) || null;
}

function codeWithDescription(code, description) {
  const rawCode = String(code ?? "").trim();
  const rawDesc = String(description ?? "").trim();
  if (!rawCode && !rawDesc) return "-";
  if (!rawCode) return rawDesc;
  if (!rawDesc) return rawCode;
  return `${rawCode} - ${rawDesc}`;
}

function codeOnly(code) {
  const raw = String(code ?? "").trim();
  return raw || "-";
}

function normalizeStageName(value) {
  const raw = String(value ?? "").trim();
  if (!raw) return "";
  const exact = state.stages.find((s) => String(s.stage_name || "").trim() === raw);
  if (exact) return exact.stage_name;
  const lower = raw.toLowerCase();
  const insensitive = state.stages.find((s) => String(s.stage_name || "").trim().toLowerCase() === lower);
  return insensitive ? insensitive.stage_name : raw;
}

function normalizeStageKey(value) {
  return String(value ?? "").trim().toLowerCase().replace(/\s+/g, " ");
}

function suggestedStageSortOrder() {
  const used = new Set();
  (Array.isArray(state.stages) ? state.stages : []).forEach((row) => {
    const active = Number(row?.active ?? 1);
    if (active === 0) return;
    const order = Number(row?.sort_order || 0);
    if (!Number.isFinite(order) || order < 1 || order > 9) return;
    used.add(order);
  });

  for (let order = 1; order <= 9; order += 1) {
    if (!used.has(order)) return order;
  }
  return 100;
}

function stageOptionsMarkup(selected = "") {
  const normalized = normalizeStageName(selected);
  const options = ['<option value="">Selecciona etapa</option>'];
  state.stages.forEach((s) => {
    const stageName = String(s.stage_name || "").trim();
    const isSel = normalized && stageName === normalized ? " selected" : "";
    options.push(`<option value="${esc(stageName)}"${isSel}>${esc(stageName)}</option>`);
  });
  return options.join("");
}

function stageSelectHtml(selected = "") {
  return `<select class="planned-stage">${stageOptionsMarkup(selected)}</select>`;
}

function buildProjectActualByStageMap(projectId = editingProjectId) {
  const pid = Number(projectId || 0);
  if (pid <= 0) return {};
  const map = {};
  state.activities.forEach((item) => {
    if (Number(item?.project_id || 0) !== pid) return;
    const key = normalizeStageKey(item?.stage || "");
    if (!key) return;
    const qty = Number(item?.executed_qty || 0);
    if (!Number.isFinite(qty)) return;
    map[key] = (map[key] || 0) + qty;
  });
  return map;
}

function updateActivityMaterialRowUo(row) {
  if (!row) return;
  const codeRaw = row.querySelector(".activity-mat-code")?.value || "";
  const code = normalizeMaterialCode(codeRaw);
  const material = findMaterialByCode(code);
  const uo = String(material?.uo ?? material?.description ?? "").trim();
  const uoInput = row.querySelector(".activity-mat-uo");
  if (uoInput) {
    uoInput.value = uo;
    uoInput.title = uo;
  }
}

function newActivityMaterialRow(initial = {}) {
  const row = document.createElement("div");
  row.className = "activity-mat-row";
  row.innerHTML = `
    <input class="activity-mat-code" list="materials-datalist" placeholder="COD (escribe para buscar)" />
    <input class="activity-mat-uo" placeholder="UO" readonly />
    <input class="activity-mat-qty" type="number" min="0" step="0.001" placeholder="Cantidad" />
    <input class="activity-mat-notes" placeholder="Observacion (opcional)" />
    <button type="button" class="secondary remove activity-mat-remove">Quitar</button>
  `;
  row.querySelector(".activity-mat-code").value = normalizeMaterialCode(initial.material_code || "");
  row.querySelector(".activity-mat-qty").value = initial.quantity ?? "";
  row.querySelector(".activity-mat-notes").value = initial.notes || "";
  updateActivityMaterialRowUo(row);
  return row;
}

function resetActivityMaterialRows() {
  const box = $("activity-material-rows");
  if (!box) return;
  box.innerHTML = "";
  box.appendChild(newActivityMaterialRow());
}

function collectActivityMaterials() {
  const box = $("activity-material-rows");
  if (!box) return [];
  const out = [];
  box.querySelectorAll(".activity-mat-row").forEach((row) => {
    const materialCodeRaw = row.querySelector(".activity-mat-code")?.value || "";
    const materialCode = normalizeMaterialCode(materialCodeRaw);
    const qtyRaw = row.querySelector(".activity-mat-qty")?.value ?? "";
    const notes = row.querySelector(".activity-mat-notes")?.value?.trim() || "";
    if (!materialCode && !qtyRaw && !notes) return;
    out.push({
      material_code: materialCode,
      quantity: qtyRaw === "" ? null : Number(qtyRaw),
      notes,
    });
  });
  return out;
}

function syncActivityMaterialRows() {
  const box = $("activity-material-rows");
  if (!box) return;
  box.querySelectorAll(".activity-mat-row").forEach((row) => {
    updateActivityMaterialRowUo(row);
  });
}

function updateActivityLaborRowTotals(row) {
  if (!row) return;
  const codeRaw = row.querySelector(".activity-labor-code")?.value || "";
  const code = normalizeMoCode(codeRaw);
  const qty = Number(row.querySelector(".activity-labor-qty")?.value || 0);
  const mo = findMoByCode(code);
  const moDesc = String(mo?.mo ?? mo?.description ?? "").trim();
  const pb = Number(mo?.pb || 0);
  const total = qty > 0 ? qty * pb : 0;
  const moInput = row.querySelector(".activity-labor-mo");
  const pbInput = row.querySelector(".activity-labor-pb");
  const totalInput = row.querySelector(".activity-labor-total");
  if (moInput) {
    moInput.value = moDesc;
    moInput.title = moDesc;
  }
  if (pbInput) pbInput.value = pb ? fmtNum(pb, 3) : "";
  if (totalInput) totalInput.value = total ? fmtNum(total, 3) : "";
}

function newActivityLaborRow(initial = {}) {
  const row = document.createElement("div");
  row.className = "activity-labor-row";
  row.innerHTML = `
    <input class="activity-labor-code" list="mo-datalist" placeholder="Codigo MO" />
    <input class="activity-labor-mo" placeholder="MO" readonly />
    <input class="activity-labor-qty" type="number" min="0" step="0.001" placeholder="Cantidad" />
    <input class="activity-labor-pb" placeholder="PB" readonly />
    <input class="activity-labor-total" placeholder="Total PB" readonly />
    <input class="activity-labor-notes" placeholder="Observacion (opcional)" />
    <button type="button" class="secondary remove activity-labor-remove">Quitar</button>
  `;
  row.querySelector(".activity-labor-code").value = initial.mo_code || "";
  row.querySelector(".activity-labor-qty").value = initial.quantity ?? "";
  row.querySelector(".activity-labor-notes").value = initial.notes || "";
  updateActivityLaborRowTotals(row);
  return row;
}

function resetActivityLaborRows() {
  const box = $("activity-labor-rows");
  if (!box) return;
  box.innerHTML = "";
  box.appendChild(newActivityLaborRow());
}

function collectActivityLaborItems() {
  const box = $("activity-labor-rows");
  if (!box) return [];
  const out = [];
  box.querySelectorAll(".activity-labor-row").forEach((row) => {
    const codeRaw = row.querySelector(".activity-labor-code")?.value || "";
    const moCode = normalizeMoCode(codeRaw);
    const qtyRaw = row.querySelector(".activity-labor-qty")?.value ?? "";
    const notes = row.querySelector(".activity-labor-notes")?.value?.trim() || "";
    if (!moCode && !qtyRaw && !notes) return;
    out.push({
      mo_code: moCode,
      quantity: qtyRaw === "" ? null : Number(qtyRaw),
      notes,
    });
  });
  return out;
}

function syncActivityLaborRows() {
  const box = $("activity-labor-rows");
  if (!box) return;
  box.querySelectorAll(".activity-labor-row").forEach((row) => {
    updateActivityLaborRowTotals(row);
  });
}

function isActivityMaterialRowsUntouched() {
  const box = $("activity-material-rows");
  if (!box) return true;
  const rows = Array.from(box.querySelectorAll(".activity-mat-row"));
  if (!rows.length) return true;
  return rows.every((row) => {
    const codeRaw = row.querySelector(".activity-mat-code")?.value || "";
    const code = normalizeMaterialCode(codeRaw);
    const qtyRaw = row.querySelector(".activity-mat-qty")?.value ?? "";
    const notes = row.querySelector(".activity-mat-notes")?.value?.trim() || "";
    return !code && String(qtyRaw).trim() === "" && !notes;
  });
}

function isActivityLaborRowsUntouched() {
  const box = $("activity-labor-rows");
  if (!box) return true;
  const rows = Array.from(box.querySelectorAll(".activity-labor-row"));
  if (!rows.length) return true;
  return rows.every((row) => {
    const codeRaw = row.querySelector(".activity-labor-code")?.value || "";
    const code = normalizeMoCode(codeRaw);
    const qtyRaw = row.querySelector(".activity-labor-qty")?.value ?? "";
    const notes = row.querySelector(".activity-labor-notes")?.value?.trim() || "";
    return !code && String(qtyRaw).trim() === "" && !notes;
  });
}

function populateActivityRowsFromStageDefaults(defaults, { force = false } = {}) {
  const materials = Array.isArray(defaults?.materials) ? defaults.materials : [];
  const laborItems = Array.isArray(defaults?.labor) ? defaults.labor : [];
  const canApplyMaterials = force || isActivityMaterialRowsUntouched();
  const canApplyLabor = force || isActivityLaborRowsUntouched();

  let appliedMaterials = 0;
  let appliedLabor = 0;

  if (canApplyMaterials) {
    const matsBox = $("activity-material-rows");
    if (matsBox) {
      matsBox.innerHTML = "";
      if (materials.length) {
        materials.forEach((item) => {
          const qty = Number(item.default_qty || 0);
          matsBox.appendChild(newActivityMaterialRow({
            material_code: item.material_code,
            quantity: qty > 0 ? qty : "",
            notes: item.notes || "",
          }));
        });
        appliedMaterials = materials.length;
      } else {
        matsBox.appendChild(newActivityMaterialRow());
      }
    }
  }

  if (canApplyLabor) {
    const laborBox = $("activity-labor-rows");
    if (laborBox) {
      laborBox.innerHTML = "";
      if (laborItems.length) {
        laborItems.forEach((item) => {
          const qty = Number(item.default_qty || 0);
          laborBox.appendChild(newActivityLaborRow({
            mo_code: item.mo_code,
            quantity: qty > 0 ? qty : "",
            notes: item.notes || "",
          }));
        });
        appliedLabor = laborItems.length;
      } else {
        laborBox.appendChild(newActivityLaborRow());
      }
    }
  }

  syncActivityMaterialRows();
  syncActivityLaborRows();

  return {
    appliedMaterials,
    appliedLabor,
    canApplyMaterials,
    canApplyLabor,
  };
}

async function applyStageDefaultsToActivity({ force = false, silent = false } = {}) {
  const stage = normalizeStageName($("activity-stage")?.value || "");
  if (!stage) return;
  if (editingActivityId !== null && !force) return;

  const query = new URLSearchParams();
  query.set("stage_name", stage);
  const defaults = await api(`/api/stage-defaults?${query.toString()}`);
  const result = populateActivityRowsFromStageDefaults(defaults, { force });

  if (silent) return;
  if (!force && !result.canApplyMaterials && !result.canApplyLabor) {
    return;
  }

  if (result.appliedMaterials > 0 || result.appliedLabor > 0) {
    setStatus(
      `Predefinidos cargados (${result.appliedMaterials} materiales, ${result.appliedLabor} MO) para etapa ${stage}`
    );
    return;
  }

  if (force) {
    setStatus(`Etapa ${stage} sin predefinidos cargados`);
  }
}

function updateStageDefaultMaterialMeta() {
  const codeInput = $("stage-default-material-code");
  const uoInput = $("stage-default-material-uo");
  const umInput = $("stage-default-material-um");
  if (!codeInput || !uoInput || !umInput) return;
  const code = normalizeMaterialCode(codeInput.value || "");
  const material = findMaterialByCode(code);
  uoInput.value = String(material?.uo ?? material?.description ?? "").trim();
  umInput.value = String(material?.um ?? material?.unit ?? "").trim();
}

function updateStageDefaultLaborMeta() {
  const codeInput = $("stage-default-labor-code");
  const descInput = $("stage-default-labor-desc");
  const pbInput = $("stage-default-labor-pb");
  if (!codeInput || !descInput || !pbInput) return;
  const code = normalizeMoCode(codeInput.value || "");
  const mo = findMoByCode(code);
  descInput.value = String(mo?.mo ?? mo?.description ?? "").trim();
  const pb = Number(mo?.pb || 0);
  pbInput.value = Number.isFinite(pb) && pb > 0 ? fmtNum(pb, 3) : "";
}

function updateStageDefaultMaterialFormMode() {
  const title = $("stage-default-material-title");
  const submit = $("stage-default-material-submit");
  const cancel = $("stage-default-material-cancel");
  const isEditing = editingStageMaterialDefaultId !== null;
  if (title) title.textContent = isEditing ? "Editar material predefinido" : "Materiales predefinidos";
  if (submit) submit.textContent = isEditing ? "Guardar cambios" : "Agregar material";
  if (cancel) cancel.classList.toggle("hidden", !isEditing);
}

function updateStageDefaultLaborFormMode() {
  const title = $("stage-default-labor-title");
  const submit = $("stage-default-labor-submit");
  const cancel = $("stage-default-labor-cancel");
  const isEditing = editingStageLaborDefaultId !== null;
  if (title) title.textContent = isEditing ? "Editar MO predefinida" : "MO predefinida";
  if (submit) submit.textContent = isEditing ? "Guardar cambios" : "Agregar MO";
  if (cancel) cancel.classList.toggle("hidden", !isEditing);
}

function resetStageDefaultMaterialForm({ keepStage = "" } = {}) {
  const form = $("stage-default-material-form");
  if (!form) return;
  form.reset();
  const stageSelect = $("stage-default-material-stage");
  if (stageSelect && keepStage) {
    stageSelect.value = keepStage;
  }
  const qtyInput = form.querySelector('input[name="default_qty"]');
  if (qtyInput && !qtyInput.value) qtyInput.value = "0";
  editingStageMaterialDefaultId = null;
  updateStageDefaultMaterialMeta();
  updateStageDefaultMaterialFormMode();
}

function resetStageDefaultLaborForm({ keepStage = "" } = {}) {
  const form = $("stage-default-labor-form");
  if (!form) return;
  form.reset();
  const stageSelect = $("stage-default-labor-stage");
  if (stageSelect && keepStage) {
    stageSelect.value = keepStage;
  }
  const qtyInput = form.querySelector('input[name="default_qty"]');
  if (qtyInput && !qtyInput.value) qtyInput.value = "0";
  editingStageLaborDefaultId = null;
  updateStageDefaultLaborMeta();
  updateStageDefaultLaborFormMode();
  renderStageLaborDefaults(state.stageDefaults.labor);
}

function startStageMaterialDefaultEdit(defaultId) {
  const item = state.stageDefaults.materials.find((r) => Number(r.id) === Number(defaultId));
  const form = $("stage-default-material-form");
  if (!item || !form) return;
  editingStageMaterialDefaultId = Number(item.id);
  form.querySelector('select[name="stage_name"]').value = item.stage_name || "";
  form.querySelector('input[name="material_code"]').value = item.material_code || "";
  form.querySelector('input[name="default_qty"]').value = String(item.default_qty ?? 0);
  form.querySelector('input[name="notes"]').value = item.notes || "";
  updateStageDefaultMaterialMeta();
  updateStageDefaultMaterialFormMode();
  setTab("stage-defaults");
  setStatus(`Editando material predefinido #${item.id}`);
}

function startStageLaborDefaultEdit(defaultId) {
  const item = state.stageDefaults.labor.find((r) => Number(r.id) === Number(defaultId));
  const form = $("stage-default-labor-form");
  if (!item || !form) return;
  editingStageLaborDefaultId = Number(item.id);
  form.querySelector('select[name="stage_name"]').value = item.stage_name || "";
  form.querySelector('input[name="mo_code"]').value = item.mo_code || "";
  form.querySelector('input[name="default_qty"]').value = String(item.default_qty ?? 0);
  form.querySelector('input[name="notes"]').value = item.notes || "";
  updateStageDefaultLaborMeta();
  updateStageDefaultLaborFormMode();
  renderStageLaborDefaults(state.stageDefaults.labor);
  setTab("stage-defaults");
  setStatus(`Editando MO predefinida #${item.id}`);
}

function updateProjectPlannedRowMeta(row, actualByStage = null) {
  if (!row) return;
  const select = row.querySelector(".planned-stage");
  const qtyInput = row.querySelector(".planned-qty");
  const progressBadge = row.querySelector(".planned-progress-chip");
  const progressFill = row.querySelector(".planned-progress-fill");
  const progressValue = row.querySelector(".planned-progress-value");
  const realDateInput = row.querySelector(".planned-real-date");
  const realSaveBtn = row.querySelector(".planned-real-save");
  let selected = "";
  if (select) {
    selected = normalizeStageName(select.value || "");
    select.innerHTML = stageOptionsMarkup(selected);
    if (selected) {
      select.value = selected;
    }
  }
  const stageKey = normalizeStageKey(selected);
  const plannedQty = Number(qtyInput?.value || 0);
  const fallbackActual = Number(row.dataset.actualQty || 0);
  const stageActualMap = actualByStage || buildProjectActualByStageMap(editingProjectId);
  const actualQty = stageKey && Object.prototype.hasOwnProperty.call(stageActualMap, stageKey)
    ? Number(stageActualMap[stageKey] || 0)
    : fallbackActual;
  const completionPct = plannedQty > 0 ? (actualQty / plannedQty) * 100 : 0;
  row.dataset.actualQty = String(Number.isFinite(actualQty) ? actualQty : 0);
  row.dataset.completionPct = String(Number.isFinite(completionPct) ? completionPct : 0);
  if (progressBadge) {
    const safePct = Number.isFinite(completionPct) ? completionPct : 0;
    const widthPct = Math.max(0, Math.min(100, safePct));
    progressBadge.className = `planned-progress-chip ${progressBandClass(safePct)}`;
    if (progressFill) progressFill.style.width = `${widthPct}%`;
    if (progressValue) progressValue.textContent = `${fmtNum(safePct, 1)}%`;
    progressBadge.title = `Avance real: ${fmtNum(actualQty, 3)} / ${fmtNum(plannedQty, 3)}`;
  }
  if (realDateInput && !realDateInput.value) {
    realDateInput.value = todayIso();
  }
  if (realSaveBtn) {
    const canRegister = editingProjectId !== null;
    realSaveBtn.disabled = !canRegister;
    realSaveBtn.title = canRegister
      ? "Registrar avance real diario en bitácora"
      : "Guarda el proyecto para registrar avance real";
  }
}

function newProjectPlannedRow(initial = {}) {
  const row = document.createElement("div");
  row.className = "planned-activity-row";
  row.innerHTML = `
    ${stageSelectHtml(initial.stage_name || initial.stage || "")}
    <input class="planned-qty" type="number" min="0" step="0.001" placeholder="Cantidad ingeniería" />
    <span class="planned-progress-chip progress-none">
      <span class="planned-progress-track"><span class="planned-progress-fill"></span></span>
      <span class="planned-progress-value">0,0%</span>
    </span>
    <input class="planned-real-date" type="date" />
    <input class="planned-real-qty" type="number" min="0" step="0.001" placeholder="Avance real día" />
    <input class="planned-real-note" placeholder="Descripción avance real" />
    <button type="button" class="secondary planned-real-save">Registrar avance</button>
    <button type="button" class="secondary planned-move planned-move-up" title="Subir etapa">&uarr;</button>
    <button type="button" class="secondary planned-move planned-move-down" title="Bajar etapa">&darr;</button>
    <button type="button" class="secondary remove planned-remove">Quitar</button>
  `;
  row.querySelector(".planned-qty").value = initial.planned_qty ?? "";
  if (Number.isFinite(Number(initial.actual_qty))) {
    row.dataset.actualQty = String(Number(initial.actual_qty || 0));
  }
  if (Number.isFinite(Number(initial.completion_pct))) {
    row.dataset.completionPct = String(Number(initial.completion_pct || 0));
  }
  row.querySelector(".planned-real-date").value = todayIso();
  updateProjectPlannedRowMeta(row);
  return row;
}

async function registerPlannedRowProgress(row) {
  const projectId = Number(editingProjectId || 0);
  if (!row) return;
  if (projectId <= 0) {
    throw new Error("Guarda el proyecto antes de registrar avance real");
  }
  const stageName = normalizeStageName(row.querySelector(".planned-stage")?.value || "");
  if (!stageName) {
    throw new Error("Selecciona una etapa planificada");
  }
  const qtyInput = row.querySelector(".planned-real-qty");
  const qty = Number(qtyInput?.value || 0);
  if (!Number.isFinite(qty) || qty <= 0) {
    throw new Error("Ingresa una cantidad de avance real mayor a 0");
  }
  const dateInput = row.querySelector(".planned-real-date");
  const noteInput = row.querySelector(".planned-real-note");
  const activityDate = (dateInput?.value || "").trim() || todayIso();
  const description = (noteInput?.value || "").trim() || `Avance real etapa ${stageName}`;
  await api("/api/activities", {
    method: "POST",
    body: {
      project_id: projectId,
      activity_date: activityDate,
      stage: stageName,
      executed_qty: qty,
      description,
      hours_worked: 0,
      notes: "Registro independiente desde actividades planificadas",
      materials: [],
      labor_items: [],
    },
  });
  if (qtyInput) qtyInput.value = "";
  if (noteInput) noteInput.value = "";
  return {
    stageName,
    qty,
    activityDate,
  };
}

function resetProjectPlannedRows() {
  const box = $("project-planned-rows");
  if (!box) return;
  box.innerHTML = "";
  box.appendChild(newProjectPlannedRow());
}

function collectProjectPlannedActivities() {
  const box = $("project-planned-rows");
  if (!box) return [];
  const out = [];
  box.querySelectorAll(".planned-activity-row").forEach((row, idx) => {
    const stageName = normalizeStageName(row.querySelector(".planned-stage")?.value || "");
    const qtyRaw = String(row.querySelector(".planned-qty")?.value ?? "").trim();
    const rowLabel = `Etapa planificada ${idx + 1}`;
    if (!stageName && !qtyRaw) return;
    if (!stageName && qtyRaw) {
      throw new Error(`${rowLabel}: selecciona una etapa`);
    }
    if (stageName && !qtyRaw) {
      throw new Error(`${rowLabel}: la cantidad es requerida`);
    }
    const qty = Number(qtyRaw);
    if (!Number.isFinite(qty) || qty <= 0) {
      throw new Error(`${rowLabel}: la cantidad debe ser mayor a 0`);
    }
    out.push({
      stage_name: stageName,
      planned_qty: qty,
    });
  });
  return out;
}

function syncProjectPlannedRows() {
  const box = $("project-planned-rows");
  if (!box) return;
  const actualByStage = buildProjectActualByStageMap(editingProjectId);
  box.querySelectorAll(".planned-activity-row").forEach((row) => {
    updateProjectPlannedRowMeta(row, actualByStage);
  });
}

function updateFinalWorkMoRowMeta(row) {
  if (!row) return;
  const codeInput = row.querySelector(".finalwork-mo-code");
  const descInput = row.querySelector(".finalwork-mo-desc");
  const especInput = row.querySelector(".finalwork-mo-espec");
  const pbInput = row.querySelector(".finalwork-mo-pb");
  const qtyInput = row.querySelector(".finalwork-mo-qty");
  const totalInput = row.querySelector(".finalwork-mo-total");
  const code = normalizeMoCode(codeInput?.value || "");
  const mo = findMoByCode(code);
  const pb = Number(mo?.pb || 0);
  const qty = Number(qtyInput?.value || 0);
  const total = qty > 0 && pb > 0 ? qty * pb : 0;

  if (descInput) descInput.value = String(mo?.mo ?? mo?.description ?? "").trim();
  if (especInput) especInput.value = String(mo?.espec ?? "").trim();
  if (pbInput) pbInput.value = pb > 0 ? fmtNum(pb, 3) : "";
  if (totalInput) totalInput.value = total > 0 ? fmtNum(total, 3) : "";
  row.dataset.pbTotal = String(total > 0 ? total : 0);
}

function newFinalWorkMoRow(initial = {}) {
  const row = document.createElement("div");
  row.className = "project-mo-row finalwork-mo-row";
  row.innerHTML = `
    <input class="finalwork-mo-code" list="mo-datalist" placeholder="Codigo MO" />
    <input class="finalwork-mo-desc" placeholder="MO" readonly />
    <input class="finalwork-mo-espec" placeholder="ESPEC" readonly />
    <input class="finalwork-mo-pb" placeholder="PB" readonly />
    <input class="finalwork-mo-qty" type="number" min="0" step="0.001" placeholder="Cantidad" />
    <input class="finalwork-mo-total" placeholder="Total PB" readonly />
    <input class="finalwork-mo-notes" placeholder="Observación (opcional)" />
    <button type="button" class="secondary table-action finalwork-mo-save">Guardar</button>
    <button type="button" class="secondary remove finalwork-mo-remove">Quitar</button>
  `;
  row.querySelector(".finalwork-mo-code").value = normalizeMoCode(initial.mo_code || initial.cod || "");
  row.querySelector(".finalwork-mo-qty").value = initial.quantity ?? initial.mo_qty ?? "";
  row.querySelector(".finalwork-mo-notes").value = initial.notes || "";
  updateFinalWorkMoRowMeta(row);
  return row;
}

function resetFinalWorkRows() {
  const box = $("finalwork-form-rows");
  if (!box) return;
  box.innerHTML = "";
  box.appendChild(newFinalWorkMoRow());
  refreshFinalWorkUiState();
}

function syncFinalWorkRows() {
  const box = $("finalwork-form-rows");
  if (!box) return;
  box.querySelectorAll(".finalwork-mo-row").forEach((row) => {
    updateFinalWorkMoRowMeta(row);
  });
  refreshFinalWorkUiState();
}

function collectFinalWorkItems() {
  const box = $("finalwork-form-rows");
  if (!box) return [];
  const out = [];
  box.querySelectorAll(".finalwork-mo-row").forEach((row, idx) => {
    const codeRaw = row.querySelector(".finalwork-mo-code")?.value || "";
    const moCode = normalizeMoCode(codeRaw);
    const qtyRaw = String(row.querySelector(".finalwork-mo-qty")?.value ?? "").trim();
    const notes = String(row.querySelector(".finalwork-mo-notes")?.value || "").trim();
    if (!moCode && !qtyRaw && !notes) return;
    if (!moCode) {
      throw new Error(`Fila MO ${idx + 1}: código MO requerido`);
    }
    if (!qtyRaw) {
      throw new Error(`Fila MO ${idx + 1}: cantidad requerida`);
    }
    const qty = Number(qtyRaw.replace(",", "."));
    if (!Number.isFinite(qty) || qty <= 0) {
      throw new Error(`Fila MO ${idx + 1}: cantidad debe ser mayor a 0`);
    }
    out.push({
      mo_code: moCode,
      quantity: qty,
      notes,
    });
  });
  return out;
}

function isFinalWorkRowsUntouched() {
  const box = $("finalwork-form-rows");
  if (!box) return true;
  const rows = Array.from(box.querySelectorAll(".finalwork-mo-row"));
  if (!rows.length) return true;
  return rows.every((row) => {
    const moCode = normalizeMoCode(row.querySelector(".finalwork-mo-code")?.value || "");
    const qtyRaw = String(row.querySelector(".finalwork-mo-qty")?.value ?? "").trim();
    const notes = String(row.querySelector(".finalwork-mo-notes")?.value || "").trim();
    return !moCode && !qtyRaw && !notes;
  });
}

function finalWorkCatalogActivities() {
  const rows = Array.isArray(state.stages) ? state.stages : [];
  const sorted = rows.slice().sort((left, right) => {
    const orderCompare = Number(left?.sort_order || 0) - Number(right?.sort_order || 0);
    if (orderCompare !== 0) return orderCompare;
    const idCompare = Number(left?.id || 0) - Number(right?.id || 0);
    if (idCompare !== 0) return idCompare;
    return String(left?.stage_name || "").localeCompare(String(right?.stage_name || ""), "es");
  });

  const allActiveUnique = [];
  const seenAll = new Set();
  const byOrderMap = new Map();
  sorted.forEach((row) => {
    const stageName = normalizeStageName(row?.stage_name || "");
    const sortOrder = Number(row?.sort_order || 0);
    const active = Number(row?.active ?? 1);
    if (!stageName) return;
    if (active === 0) return;
    const key = normalizeStageKey(stageName);
    if (!key || seenAll.has(key)) return;

    seenAll.add(key);
    allActiveUnique.push(stageName);

    if (
      Number.isFinite(sortOrder)
      && sortOrder >= 1
      && sortOrder <= 9
      && !byOrderMap.has(sortOrder)
    ) {
      byOrderMap.set(sortOrder, stageName);
    }
  });

  const ordered = Array.from(byOrderMap.entries())
    .sort((left, right) => left[0] - right[0])
    .map(([, stageName]) => stageName);

  if (ordered.length >= 9) {
    return ordered.slice(0, 9);
  }

  const usedOrdered = new Set(ordered.map((name) => normalizeStageKey(name)));
  allActiveUnique.forEach((stageName) => {
    if (ordered.length >= 9) return;
    const key = normalizeStageKey(stageName);
    if (!key || usedOrdered.has(key)) return;
    usedOrdered.add(key);
    ordered.push(stageName);
  });

  return ordered.slice(0, 9);
}

function setFinalWorkActivityOptions(select, { selected = "", includeLegacy = [] } = {}) {
  if (!select) return;
  const previous = String(select.value || "").trim();
  const stageOptions = finalWorkCatalogActivities();
  const extra = Array.isArray(includeLegacy) ? includeLegacy : [];
  const entries = [];
  const used = new Set();

  const pushValue = (value) => {
    const label = String(value || "").trim();
    if (!label) return;
    const key = normalizeStageKey(label);
    if (!key || used.has(key)) return;
    used.add(key);
    entries.push(label);
  };

  stageOptions.forEach(pushValue);
  extra.forEach(pushValue);
  pushValue(selected);
  pushValue(previous);

  const options = ['<option value="">Selecciona actividad</option>'];
  options.push(...entries.map((name) => `<option value="${esc(name)}">${esc(name)}</option>`));
  select.innerHTML = options.join("");

  const candidate = String(selected || "").trim() || previous;
  if (candidate && Array.from(select.options).some((option) => option.value === candidate)) {
    select.value = candidate;
  }
  refreshFinalWorkUiState();
}

function syncFinalWorkAddressEditorFromSelected({ preserveLocationWhenEmpty = false } = {}) {
  const select = $("finalwork-address");
  const activitySelect = $("finalwork-activity");
  const locationInput = $("finalwork-location");
  if (!select) return;

  const option = select.selectedOptions?.[0] || null;
  const activity = String(option?.dataset?.activity || "").trim();
  const location = String(option?.dataset?.location || "").trim();
  if (activitySelect) {
    setFinalWorkActivityOptions(activitySelect, {
      selected: activity,
      includeLegacy: activity ? [activity] : [],
    });
  }
  if (locationInput) {
    if (location) {
      locationInput.value = location;
    } else if (!preserveLocationWhenEmpty) {
      locationInput.value = "";
    }
  }
  refreshFinalWorkUiState();
}

function startNewFinalWorkAddressDraft() {
  editingFinalWorkAddressId = 0;
  const addressSelect = $("finalwork-address");
  if (addressSelect) {
    addressSelect.value = "";
  }
  const activitySelect = $("finalwork-activity");
  if (activitySelect) {
    setFinalWorkActivityOptions(activitySelect, { selected: "" });
  }
  const locationInput = $("finalwork-location");
  if (locationInput) {
    locationInput.value = "";
  }
  resetFinalWorkRows();
  refreshFinalWorkUiState();
}

function buildFinalWorkPredictionScope() {
  const activitySelect = $("finalwork-activity");
  const addressSelect = $("finalwork-address");
  const selectedActivity = String(addressSelect?.selectedOptions?.[0]?.dataset?.activity || "").trim();
  const typedActivity = String(activitySelect?.value || "").trim();
  const activityName = typedActivity || selectedActivity;
  return {
    history_scope: "global",
    activity_name: activityName,
    limit: 8,
  };
}

async function loadFinalWorkMoPredictions({ limit = 8, scope = null } = {}) {
  const safeScope = scope && typeof scope === "object" ? scope : buildFinalWorkPredictionScope();
  const query = new URLSearchParams();
  if (safeScope.history_scope) query.set("history_scope", String(safeScope.history_scope));
  if (safeScope.activity_name) query.set("activity_name", String(safeScope.activity_name));
  query.set("limit", String(Math.max(1, Math.min(25, Number(limit) || 8))));
  const payload = await api(`/api/predictions/final-work-mo?${query.toString()}`);
  const items = Array.isArray(payload?.project_mo) ? payload.project_mo : [];
  state.predictions.finalWorkMo = items;
  return items;
}

async function suggestFinalWorkMoRows({ auto = false } = {}) {
  const box = $("finalwork-form-rows");
  if (!box) return;
  const scope = buildFinalWorkPredictionScope();
  if (!scope.activity_name) {
    if (!auto) {
      setStatus("Selecciona una actividad para sugerir MO histórica global", true);
    }
    return;
  }
  if (!isFinalWorkRowsUntouched() && !auto) {
    const ok = window.confirm("Esto reemplazará la MO actual de la actividad/ubicación. ¿Continuar?");
    if (!ok) return;
  }
  if (!isFinalWorkRowsUntouched() && auto) {
    return;
  }
  const items = await loadFinalWorkMoPredictions({ limit: 8, scope });
  if (!items.length) {
    if (!auto) {
      setStatus("Sin sugerencias históricas globales de MO para esta actividad");
    }
    return;
  }
  box.innerHTML = "";
  items.forEach((item) => {
    box.appendChild(
      newFinalWorkMoRow({
        mo_code: item.mo_code,
        quantity: predictionQty(item.suggested_qty),
        notes: "",
      })
    );
  });
  syncFinalWorkRows();
  if (!auto) {
    setStatus(`Sugerida MO histórica global para actividad (${items.length} ítems)`);
  }
}

function finalWorkSelection() {
  const projectId = Number($("finalwork-project")?.value || 0);
  const addressId = Number($("finalwork-address")?.value || 0);
  if (projectId <= 0) throw new Error("Selecciona un proyecto");
  if (addressId <= 0) throw new Error("Selecciona un registro de actividad/ubicación");
  return { projectId, addressId };
}

function hasFinalWorkSelection() {
  const projectId = Number($("finalwork-project")?.value || 0);
  const addressId = Number($("finalwork-address")?.value || 0);
  return projectId > 0 && addressId > 0;
}

function finalWorkHasValidItems() {
  try {
    return collectFinalWorkItems().length > 0;
  } catch {
    return false;
  }
}

function setFinalWorkStepState(stepId, { active = false, done = false } = {}) {
  const step = $(stepId);
  if (!step) return;
  step.classList.toggle("is-active", Boolean(active));
  step.classList.toggle("is-done", Boolean(done));
}

function setFinalWorkButtonEnabled(buttonId, enabled, disabledHint = "") {
  const button = $(buttonId);
  if (!button) return;
  const hint = String(disabledHint || "").trim();
  button.disabled = !enabled;
  if (enabled || !hint) {
    if (button.dataset.disabledHint) delete button.dataset.disabledHint;
    if (button.dataset.autoDisabledTitle === "1") {
      button.title = "";
      delete button.dataset.autoDisabledTitle;
    }
    return;
  }
  button.dataset.disabledHint = hint;
  if (!button.title || button.dataset.autoDisabledTitle === "1") {
    button.title = hint;
    button.dataset.autoDisabledTitle = "1";
  }
}

function refreshFinalWorkUiState() {
  const projectSelect = $("finalwork-project");
  if (!projectSelect) return;

  const projectId = Number(projectSelect.value || 0);
  const hasProject = projectId > 0;
  const activity = String($("finalwork-activity")?.value || "").trim();
  const hasActivity = Boolean(activity);
  const location = String($("finalwork-location")?.value || "").trim();
  const hasLocation = Boolean(location);
  const addressSelect = $("finalwork-address");
  const addressId = Number(addressSelect?.value || 0);
  const hasAddress = addressId > 0;
  const isAddressEditing = Number(editingFinalWorkAddressId || 0) > 0;
  const hasDraftRows = !isFinalWorkRowsUntouched();
  const hasValidItems = finalWorkHasValidItems();
  const canSaveAddress = hasProject && hasActivity && hasLocation && (isAddressEditing || !hasAddress);
  const canEditAddress = hasAddress || isAddressEditing;
  const canWorkMo = hasProject && hasAddress && !isAddressEditing;
  const canSaveAll = canWorkMo && hasValidItems;
  const lockAddressInputs = hasAddress && !isAddressEditing;

  const step2Block = $("finalwork-step2-block");
  if (step2Block) {
    step2Block.disabled = !hasProject;
  }
  const step3Block = $("finalwork-step3-block");
  if (step3Block) {
    step3Block.disabled = !canWorkMo;
  }

  const activitySelect = $("finalwork-activity");
  if (activitySelect) {
    activitySelect.disabled = !hasProject || lockAddressInputs;
    activitySelect.classList.toggle("finalwork-input-locked", lockAddressInputs);
  }

  const locationInput = $("finalwork-location");
  if (locationInput) {
    locationInput.disabled = !hasProject;
    locationInput.readOnly = lockAddressInputs;
    locationInput.classList.toggle("finalwork-input-locked", lockAddressInputs);
  }

  if (addressSelect) {
    addressSelect.disabled = !hasProject || isAddressEditing;
    addressSelect.classList.toggle("finalwork-input-locked", isAddressEditing);
  }

  const saveAddressBtn = $("finalwork-add-address");
  if (saveAddressBtn) {
    saveAddressBtn.textContent = isAddressEditing
      ? "Actualizar Actividad/Ubicación"
      : "Guardar Actividad/Ubicación";
  }

  const editAddressBtn = $("finalwork-edit-address");
  if (editAddressBtn) {
    editAddressBtn.textContent = isAddressEditing
      ? "Cancelar edición"
      : "Editar selección";
  }

  setFinalWorkButtonEnabled("finalwork-load", hasProject, "Selecciona un proyecto.");
  setFinalWorkButtonEnabled("finalwork-export", hasProject, "Selecciona un proyecto.");
  setFinalWorkButtonEnabled("finalwork-export-image", hasProject, "Selecciona un proyecto.");
  setFinalWorkButtonEnabled(
    "finalwork-new-address",
    hasProject,
    "Selecciona un proyecto para crear una nueva actividad/ubicación."
  );
  setFinalWorkButtonEnabled(
    "finalwork-add-address",
    canSaveAddress,
    "Selecciona actividad/ubicación y guarda."
  );
  setFinalWorkButtonEnabled(
    "finalwork-edit-address",
    canEditAddress,
    "Selecciona un registro guardado para editar."
  );
  setFinalWorkButtonEnabled(
    "finalwork-delete-address",
    hasAddress,
    "Selecciona un registro guardado para eliminar."
  );
  setFinalWorkButtonEnabled(
    "finalwork-row-add",
    canWorkMo,
    "Primero crea o selecciona una actividad/ubicación."
  );
  setFinalWorkButtonEnabled(
    "finalwork-row-suggest",
    canWorkMo && hasActivity,
    "Primero crea o selecciona una actividad/ubicación."
  );
  setFinalWorkButtonEnabled("finalwork-row-clear", hasDraftRows, "No hay líneas para limpiar.");
  setFinalWorkButtonEnabled(
    "finalwork-save",
    canSaveAll,
    "Primero crea/selecciona actividad y ubicación, luego agrega MO válida."
  );

  document.querySelectorAll(".finalwork-mo-save").forEach((button) => {
    const saveButton = button;
    saveButton.disabled = !canSaveAll;
    if (canSaveAll) {
      if (saveButton.dataset.autoDisabledTitle === "1") {
        saveButton.title = "";
        delete saveButton.dataset.autoDisabledTitle;
      }
      return;
    }
    if (!saveButton.title || saveButton.dataset.autoDisabledTitle === "1") {
      saveButton.title = "Completa el contexto para guardar.";
      saveButton.dataset.autoDisabledTitle = "1";
    }
  });

  setFinalWorkStepState("finalwork-step-project", {
    active: !hasProject,
    done: hasProject,
  });
  setFinalWorkStepState("finalwork-step-address", {
    active: hasProject && (!hasAddress || isAddressEditing),
    done: hasAddress && !isAddressEditing,
  });
  setFinalWorkStepState("finalwork-step-mo", {
    active: canWorkMo,
    done: canWorkMo && hasValidItems,
  });

  const guide = $("finalwork-guide-message");
  if (guide) {
    if (!hasProject) {
      guide.textContent = "Paso 1: selecciona un proyecto para habilitar el formulario.";
    } else if (!hasAddress && !hasActivity && !hasLocation) {
      guide.textContent = "Paso 2: selecciona actividad y ubicación, luego guarda.";
    } else if (isAddressEditing) {
      guide.textContent = "Paso 2 en edición: actualiza actividad/ubicación para continuar al Paso 3.";
    } else if (!hasActivity) {
      guide.textContent = "Paso 2: selecciona la actividad (etapa 1-9).";
    } else if (!hasLocation) {
      guide.textContent = "Paso 2: ingresa la ubicación o recinto.";
    } else if (!hasAddress) {
      guide.textContent = isAddressEditing
        ? "Paso 2: actualiza la actividad/ubicación para continuar."
        : "Paso 2: crea la actividad/ubicación para continuar.";
    } else if (!hasDraftRows) {
      guide.textContent = "Paso 3: agrega al menos una línea MO.";
    } else if (!hasValidItems) {
      guide.textContent = "Paso 3: corrige códigos MO y cantidades antes de guardar.";
    } else {
      guide.textContent = "Listo para guardar el registro completo.";
    }
  }

  const context = $("finalwork-context");
  if (context) {
    const projectLabel = String(projectSelect.selectedOptions?.[0]?.textContent || "").trim();
    const selectedOption = addressSelect?.selectedOptions?.[0] || null;
    const selectedActivity = String(selectedOption?.dataset?.activity || "").trim();
    const selectedLocation = String(selectedOption?.dataset?.location || "").trim();
    if (!hasProject) {
      context.textContent = "Sin proyecto seleccionado.";
    } else if (isAddressEditing) {
      context.textContent = `Proyecto: ${projectLabel} | Modo: editando registro #${editingFinalWorkAddressId || addressId}`;
    } else if (hasAddress) {
      context.textContent = `Proyecto: ${projectLabel} | Actividad: ${selectedActivity || activity || "-"} | Ubicación: ${selectedLocation || location || "-"} | Registro #${addressId} | Para nuevo registro selecciona "Selecciona registro guardado"`;
    } else {
      context.textContent = `Proyecto: ${projectLabel} | Actividad: ${activity || "pendiente"} | Ubicación: ${location || "pendiente"} | Registro sin guardar`;
    }
  }
}

async function ensureFinalWorkAddressForSave() {
  const projectId = Number($("finalwork-project")?.value || 0);
  if (projectId <= 0) {
    throw new Error("Selecciona un proyecto");
  }
  const selectedAddressId = Number($("finalwork-address")?.value || 0);
  if (selectedAddressId > 0) {
    return { projectId, addressId: selectedAddressId };
  }
  throw new Error("Primero crea o selecciona una actividad/ubicación.");
}

async function saveFinalWorkDraft({
  statusMessage = "Formulario de obra final guardado",
  refreshReport = true,
  clearFormAfterSave = false,
} = {}) {
  const items = collectFinalWorkItems();
  if (!items.length) {
    throw new Error("Debes agregar al menos una línea MO para guardar");
  }
  const { projectId, addressId } = await ensureFinalWorkAddressForSave();
  await api("/api/final-work/rows", {
    method: "POST",
    body: {
      project_id: projectId,
      address_id: addressId,
      items,
    },
  });
  await loadFinalWorkRowsForSelection();
  if (refreshReport) {
    await loadFinalWorkReport();
  }
  if (clearFormAfterSave) {
    resetFinalWorkRows();
  }
  setStatus(statusMessage);
}

async function updateFinalWorkLine(rowId, payload = {}) {
  const id = Number(rowId || 0);
  if (id <= 0) {
    throw new Error("Línea MO inválida");
  }
  return api(`/api/final-work/rows/${id}`, {
    method: "PATCH",
    body: payload,
  });
}

async function deleteFinalWorkLine(rowId) {
  const id = Number(rowId || 0);
  if (id <= 0) {
    throw new Error("Línea MO inválida");
  }
  return api(`/api/final-work/rows/${id}`, {
    method: "DELETE",
  });
}

async function deleteFinalWorkAddress(projectId, addressId) {
  const pid = Number(projectId || 0);
  const aid = Number(addressId || 0);
  if (pid <= 0 || aid <= 0) {
    throw new Error("Actividad/ubicación inválida");
  }
  return api(`/api/projects/${pid}/addresses/${aid}`, {
    method: "DELETE",
  });
}

function setFinalWorkAddressOptions(rows, selectedValue = "") {
  const select = $("finalwork-address");
  if (!select) return;
  const items = Array.isArray(rows) ? rows : [];
  const options = ['<option value="">Selecciona registro guardado</option>'];
  options.push(
    ...items.map((item) => {
      const activity = String(item.activity_name || item.stage_name || "").trim();
      const address = String(item.location_name || item.address || "").trim() || "SIN UBICACION";
      const commune = String(item.commune || "").trim();
      const baseLabel = activity ? `${activity} · ${address}` : address;
      const label = commune ? `${baseLabel} (${commune})` : baseLabel;
      return `<option value="${Number(item.id || 0)}" data-activity="${esc(activity)}" data-location="${esc(address)}">${esc(label)}</option>`;
    })
  );
  select.innerHTML = options.join("");
  const candidate = String(selectedValue || "").trim();
  if (candidate && Array.from(select.options).some((op) => op.value === candidate)) {
    select.value = candidate;
  }
  refreshFinalWorkUiState();
}

async function loadFinalWorkAddresses(projectId, { selectedAddressId = "", loadRows = true } = {}) {
  const pid = Number(projectId || 0);
  const activitySelect = $("finalwork-activity");
  if (pid <= 0) {
    editingFinalWorkAddressId = 0;
    setFinalWorkActivityOptions(activitySelect, { selected: "" });
    setFinalWorkAddressOptions([], "");
    const locationInput = $("finalwork-location");
    if (locationInput) locationInput.value = "";
    resetFinalWorkRows();
    refreshFinalWorkUiState();
    return [];
  }
  const rows = await api(`/api/projects/${pid}/addresses`);
  const legacyActivities = (Array.isArray(rows) ? rows : [])
    .map((row) => String(row?.activity_name || row?.stage_name || "").trim())
    .filter(Boolean);
  setFinalWorkActivityOptions(activitySelect, { includeLegacy: legacyActivities });
  const selected =
    selectedAddressId
    || (Array.isArray(rows) && rows.length ? String(rows[0].id) : "");
  setFinalWorkAddressOptions(rows, selected);
  syncFinalWorkAddressEditorFromSelected({ preserveLocationWhenEmpty: true });
  if (loadRows) {
    await loadFinalWorkRowsForSelection();
  }
  refreshFinalWorkUiState();
  return rows;
}

async function loadFinalWorkRowsForSelection() {
  const projectId = Number($("finalwork-project")?.value || 0);
  const addressId = Number($("finalwork-address")?.value || 0);
  if (projectId <= 0 || addressId <= 0) {
    resetFinalWorkRows();
    refreshFinalWorkUiState();
    return;
  }
  const query = new URLSearchParams();
  query.set("project_id", String(projectId));
  query.set("address_id", String(addressId));
  const rows = await api(`/api/final-work/rows?${query.toString()}`);
  const box = $("finalwork-form-rows");
  if (!box) return;
  box.innerHTML = "";
  if (Array.isArray(rows) && rows.length) {
    rows.forEach((item) => {
      box.appendChild(
        newFinalWorkMoRow({
          mo_code: item.mo_code,
          quantity: item.quantity,
          notes: item.notes,
        })
      );
    });
  } else {
    box.appendChild(newFinalWorkMoRow());
  }
  syncFinalWorkRows();
  refreshFinalWorkUiState();
}

function newReceptionItemRow(initial = {}) {
  const row = document.createElement("div");
  row.className = "reception-item-row";
  row.innerHTML = `
    <input class="reception-item-code" list="materials-datalist" placeholder="Codigo material" />
    <input class="reception-item-uo" placeholder="UO" readonly />
    <input class="reception-item-qty" type="number" min="0" step="0.001" placeholder="Cantidad" />
    <input class="reception-item-notes" placeholder="Observacion (opcional)" />
    <button type="button" class="secondary remove reception-item-remove">Quitar</button>
  `;
  row.querySelector(".reception-item-code").value = normalizeMaterialCode(initial.material_code || "");
  row.querySelector(".reception-item-qty").value = initial.quantity ?? "";
  row.querySelector(".reception-item-notes").value = initial.notes || "";
  updateReceptionItemRowUo(row);
  return row;
}

function updateReceptionItemRowUo(row) {
  if (!row) return;
  const codeRaw = row.querySelector(".reception-item-code")?.value || "";
  const code = normalizeMaterialCode(codeRaw);
  const material = findMaterialByCode(code);
  const uo = String(material?.uo ?? material?.description ?? "").trim();
  const uoInput = row.querySelector(".reception-item-uo");
  if (uoInput) {
    uoInput.value = uo;
    uoInput.title = uo;
  }
}

function resetReceptionItemRows() {
  const box = $("reception-item-rows");
  if (!box) return;
  box.innerHTML = "";
  box.appendChild(newReceptionItemRow());
}

function syncReceptionItemRows() {
  const box = $("reception-item-rows");
  if (!box) return;
  box.querySelectorAll(".reception-item-row").forEach((row) => {
    updateReceptionItemRowUo(row);
  });
}

function collectReceptionItems() {
  const box = $("reception-item-rows");
  if (!box) return [];
  const out = [];
  box.querySelectorAll(".reception-item-row").forEach((row) => {
    const codeRaw = row.querySelector(".reception-item-code")?.value || "";
    const materialCode = normalizeMaterialCode(codeRaw);
    const qtyRaw = row.querySelector(".reception-item-qty")?.value ?? "";
    const notes = row.querySelector(".reception-item-notes")?.value?.trim() || "";
    if (!materialCode && !qtyRaw && !notes) return;
    out.push({
      material_code: materialCode,
      quantity: qtyRaw === "" ? null : Number(qtyRaw),
      notes,
    });
  });
  return out;
}

function predictionQty(value) {
  const qty = Number(value || 0);
  if (!Number.isFinite(qty) || qty <= 0) return "";
  return Number(qty.toFixed(3));
}

function selectedProjectFormCommune() {
  const form = $("project-form");
  const communeSelect = form?.querySelector('select[name="commune"]');
  const customInput = $("project-commune-custom");
  const communeValue = String(communeSelect?.value || "").trim();
  if (communeValue === OTHER_COMMUNE_VALUE) {
    return String(customInput?.value || "").trim();
  }
  return communeValue;
}

function buildProjectPredictionScope() {
  const form = $("project-form");
  const regionSelect = form?.querySelector('select[name="region"]');
  const workTypeSelect = form?.querySelector('select[name="work_type"]');
  const stageSelect = $("project-prediction-stage");
  return {
    project_id: editingProjectId !== null ? String(editingProjectId) : "",
    region: String(regionSelect?.value || "").trim(),
    commune: selectedProjectFormCommune(),
    work_type: String(workTypeSelect?.value || "").trim(),
    stage: String(stageSelect?.value || "").trim(),
  };
}

function buildReceptionPredictionScope() {
  const projectId = String($("reception-project")?.value || "").trim();
  const stage = String($("reception-prediction-stage")?.value || "").trim();
  const project = state.projects.find((item) => String(item.id || "") === projectId);
  return {
    project_id: projectId,
    region: String(project?.region || "").trim(),
    commune: String(project?.commune || "").trim(),
    work_type: String(project?.work_type || "").trim(),
    stage,
  };
}

async function loadMostUsedPredictions({ scope = null, limit = 6 } = {}) {
  const baseScope = scope || buildProjectPredictionScope();
  const query = new URLSearchParams();
  if (baseScope.project_id) query.set("project_id", baseScope.project_id);
  if (baseScope.region) query.set("region", baseScope.region);
  if (baseScope.commune) query.set("commune", baseScope.commune);
  if (baseScope.work_type) query.set("work_type", baseScope.work_type);
  if (baseScope.stage) query.set("stage", baseScope.stage);
  query.set("limit", String(Math.max(1, Math.min(25, Number(limit) || 6))));
  const path = `/api/predictions/most-used?${query.toString()}`;
  const payload = await api(path);
  state.predictions = {
    scope: payload?.scope || {},
    stages: Array.isArray(payload?.stages) ? payload.stages : [],
    materials: Array.isArray(payload?.materials) ? payload.materials : [],
    finalWorkMo: Array.isArray(state.predictions?.finalWorkMo) ? state.predictions.finalWorkMo : [],
  };
  return state.predictions;
}

function isProjectPlannedRowsUntouched() {
  const box = $("project-planned-rows");
  if (!box) return true;
  const rows = Array.from(box.querySelectorAll(".planned-activity-row"));
  if (!rows.length) return true;
  return rows.every((row) => {
    const stage = normalizeStageName(row.querySelector(".planned-stage")?.value || "");
    const qtyRaw = String(row.querySelector(".planned-qty")?.value ?? "").trim();
    return !stage && !qtyRaw;
  });
}

function isReceptionRowsUntouched() {
  const box = $("reception-item-rows");
  if (!box) return true;
  const rows = Array.from(box.querySelectorAll(".reception-item-row"));
  if (!rows.length) return true;
  return rows.every((row) => {
    const materialCode = normalizeMaterialCode(row.querySelector(".reception-item-code")?.value || "");
    const qtyRaw = String(row.querySelector(".reception-item-qty")?.value ?? "").trim();
    const notes = String(row.querySelector(".reception-item-notes")?.value || "").trim();
    return !materialCode && !qtyRaw && !notes;
  });
}

async function suggestProjectPlannedStages() {
  const box = $("project-planned-rows");
  if (!box) return;
  if (!isProjectPlannedRowsUntouched()) {
    const ok = window.confirm("Esto reemplazará las etapas planificadas actuales. ¿Continuar?");
    if (!ok) return;
  }
  const scope = buildProjectPredictionScope();
  scope.stage = "";
  const predictions = await loadMostUsedPredictions({ scope, limit: 6 });
  const items = Array.isArray(predictions.stages) ? predictions.stages : [];
  if (!items.length) {
    setStatus("Sin sugerencias históricas de etapas para este contexto");
    return;
  }
  box.innerHTML = "";
  items.forEach((item) => {
    box.appendChild(newProjectPlannedRow({
      stage_name: item.stage_name,
      planned_qty: predictionQty(item.suggested_qty),
    }));
  });
  syncProjectPlannedRows();
  setStatus(`Sugeridas ${items.length} etapas por uso histórico`);
}

async function suggestReceptionMaterials() {
  const box = $("reception-item-rows");
  if (!box) return;
  if (!isReceptionRowsUntouched()) {
    const ok = window.confirm("Esto reemplazará los materiales actuales del documento. ¿Continuar?");
    if (!ok) return;
  }
  const scope = buildReceptionPredictionScope();
  const predictions = await loadMostUsedPredictions({ scope, limit: 8 });
  const items = Array.isArray(predictions.materials) ? predictions.materials : [];
  if (!items.length) {
    setStatus(
      scope.stage
        ? `Sin sugerencias históricas de materiales para la etapa ${scope.stage}`
        : "Sin sugerencias históricas de materiales para este contexto"
    );
    return;
  }
  box.innerHTML = "";
  items.forEach((item) => {
    box.appendChild(newReceptionItemRow({
      material_code: item.material_code,
      quantity: predictionQty(item.suggested_qty),
      notes: "",
    }));
  });
  syncReceptionItemRows();
  setStatus(
    scope.stage
      ? `Sugeridos materiales históricos para etapa ${scope.stage} (${items.length} ítems)`
      : `Sugeridos materiales históricos (${items.length} ítems)`
  );
}

function setStageOptions(select, { includeBlank = false, blankLabel = "Sin etapa" } = {}) {
  if (!select) return;
  const current = select.value;
  const options = [];
  if (includeBlank) {
    options.push(`<option value="">${esc(blankLabel)}</option>`);
  }
  options.push(...state.stages.map((s) => `<option value="${esc(s.stage_name)}">${esc(s.stage_name)}</option>`));
  select.innerHTML = options.join("");
  if (current && Array.from(select.options).some((op) => op.value === current)) {
    select.value = current;
  }
}

function setCrewOptions(select) {
  if (!select) return;
  const current = select.value;
  const options = ['<option value="">Sin cuadrilla</option>'];
  options.push(
    ...state.crews.map((c) => {
      const specialty = String(c.specialty || "").trim();
      const label = specialty ? `${c.crew_name} (${specialty})` : c.crew_name;
      return `<option value="${c.id}">${esc(label)}</option>`;
    })
  );
  select.innerHTML = options.join("");
  if (current && Array.from(select.options).some((op) => op.value === current)) {
    select.value = current;
  }
}

function setRegionOptions(select) {
  if (!select) return;
  const current = select.value;
  const regions = Object.keys(REGION_COMMUNES).sort((a, b) => a.localeCompare(b, "es"));
  const options = ['<option value="">Selecciona region</option>'];
  options.push(...regions.map((r) => `<option value="${esc(r)}">${esc(r)}</option>`));
  select.innerHTML = options.join("");
  if (current && Array.from(select.options).some((op) => op.value === current)) {
    select.value = current;
  }
}

function setCommuneOptions(regionValue, select) {
  if (!select) return;
  const current = select.value;
  const communes = REGION_COMMUNES[regionValue] || [];
  const options = ['<option value="">Selecciona comuna</option>'];
  options.push(...communes.map((c) => `<option value="${esc(c)}">${esc(c)}</option>`));
  options.push('<option value="__OTRA_COMUNA__">Otra comuna</option>');
  select.innerHTML = options.join("");
  if (current && Array.from(select.options).some((op) => op.value === current)) {
    select.value = current;
  }
}

function normalizeForMatch(value) {
  return String(value ?? "")
    .trim()
    .toLowerCase()
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .replace(/\s+/g, " ");
}

function normalizeRegionTariffKey(region) {
  const key = normalizeForMatch(region);
  if (!key) return "";
  if (key.includes("valparaiso")) return "valparaiso";
  if (key.includes("metropolitana") || key.includes("santiago")) return "metropolitana";
  return "";
}

function setWorkTypeOptions(select, { includeBlank = true } = {}) {
  if (!select) return;
  const current = select.value;
  const options = [];
  if (includeBlank) {
    options.push('<option value="">Selecciona trabajo</option>');
  }
  options.push(
    ...state.workTariffs.map((item) => {
      const workName = String(item.work_name || "");
      return `<option value="${esc(workName)}">${esc(workName.toUpperCase())}</option>`;
    })
  );
  select.innerHTML = options.join("");
  if (current && Array.from(select.options).some((op) => op.value === current)) {
    select.value = current;
  }
}

function findSuggestedWorkTariff(workType, region) {
  const work = String(workType ?? "").trim();
  if (!work) return null;
  const row = state.workTariffs.find((item) => String(item.work_name || "").trim() === work);
  if (!row) return null;
  const regionKey = normalizeRegionTariffKey(region);
  if (regionKey === "valparaiso") return Number(row.valparaiso_tariff || 0);
  if (regionKey === "metropolitana") return Number(row.metropolitana_tariff || 0);
  return null;
}

function applyProjectWorkTariffSuggestion({ force = false } = {}) {
  const form = $("project-form");
  if (!form) return;
  const workInput = form.querySelector('select[name="work_type"]');
  const regionInput = form.querySelector('select[name="region"]');
  if (!workInput || !regionInput) return;
  const suggested = findSuggestedWorkTariff(workInput.value, regionInput.value);
  if (suggested === null || !Number.isFinite(suggested)) return;
  [
    'input[name="pb_dn_tariff_clp"]',
    'input[name="pb_dc_tariff_clp"]',
    'input[name="pb_ff_tariff_clp"]',
    'input[name="pb_dl_tariff_clp"]',
  ].forEach((selector) => {
    const input = form.querySelector(selector);
    if (!input) return;
    const val = Number(input.value || 0);
    if (force || val <= 0) {
      input.value = String(Math.round(suggested));
    }
  });
  updateProjectPbTotalPreview();
}

function normalizeSpecCode(especRaw = "", espRaw = "") {
  const espec = String(especRaw || "").trim().toUpperCase();
  if (espec === "D-N" || espec === "D-C" || espec === "F-F" || espec === "D-L") {
    return espec;
  }
  const esp = normalizeForMatch(espRaw || "");
  if (esp === "cables") return "D-N";
  if (esp === "canalizacion") return "D-C";
  if (esp === "fibra optica" || esp === "fibraoptica") return "F-F";
  if (esp === "lineas") return "D-L";
  return "";
}

async function refreshProjectPbBySpecFromFinalWork(projectId) {
  const safeProjectId = Number(projectId || 0);
  if (!Number.isFinite(safeProjectId) || safeProjectId <= 0) return;
  const totals = {
    "D-N": 0,
    "D-C": 0,
    "F-F": 0,
    "D-L": 0,
  };

  try {
    const report = await api(`/api/reports/final-work?project_id=${safeProjectId}`);
    const rows = Array.isArray(report?.rows) ? report.rows : [];
    rows.forEach((row) => {
      if (Number(row?.project_id || 0) !== safeProjectId) return;
      const spec = normalizeSpecCode(row?.mo_espec || row?.espec || "", row?.mo_esp || row?.esp || "");
      if (!spec) return;
      const totalPbRaw = Number(row?.total_pb ?? 0);
      const fallbackPb = Number(row?.mo_pb ?? row?.pb ?? 0);
      const fallbackQty = Number(row?.mo_qty ?? row?.quantity ?? 0);
      const totalPb =
        Number.isFinite(totalPbRaw) && totalPbRaw > 0
          ? totalPbRaw
          : (Number.isFinite(fallbackPb) && Number.isFinite(fallbackQty) ? fallbackPb * fallbackQty : 0);
      if (!Number.isFinite(totalPb) || totalPb <= 0) return;
      totals[spec] += totalPb;
    });
  } catch (error) {
    // No bloquea la edición de proyectos si el usuario no puede abrir Obra Final.
  }

  state.projectPbBySpecCache[String(safeProjectId)] = totals;
}

function computeProjectPbQtyBySpec() {
  const totals = {
    "D-N": 0,
    "D-C": 0,
    "F-F": 0,
    "D-L": 0,
  };
  const editId = Number(editingProjectId || 0);
  const cached = editId > 0 ? state.projectPbBySpecCache[String(editId)] : null;
  if (cached && typeof cached === "object") {
    return {
      "D-N": Number(cached["D-N"] || 0),
      "D-C": Number(cached["D-C"] || 0),
      "F-F": Number(cached["F-F"] || 0),
      "D-L": Number(cached["D-L"] || 0),
    };
  }
  return totals;
}

function updateProjectPbTotalsBySpec() {
  const form = $("project-form");
  if (!form) return;
  const bySpec = computeProjectPbQtyBySpec();
  const pbDnQty = Number(bySpec["D-N"] || 0);
  const pbDcQty = Number(bySpec["D-C"] || 0);
  const pbFfQty = Number(bySpec["F-F"] || 0);
  const pbDlQty = Number(bySpec["D-L"] || 0);
  const dnQtyInput = $("project-pb-dn-qty");
  const dcQtyInput = $("project-pb-dc-qty");
  const ffQtyInput = $("project-pb-ff-qty");
  const dlQtyInput = $("project-pb-dl-qty");
  if (dnQtyInput) dnQtyInput.value = fmtNum(pbDnQty, 3);
  if (dcQtyInput) dcQtyInput.value = fmtNum(pbDcQty, 3);
  if (ffQtyInput) ffQtyInput.value = fmtNum(pbFfQty, 3);
  if (dlQtyInput) dlQtyInput.value = fmtNum(pbDlQty, 3);

  const dnTariff = Number(form.querySelector('input[name="pb_dn_tariff_clp"]')?.value || 0);
  const dcTariff = Number(form.querySelector('input[name="pb_dc_tariff_clp"]')?.value || 0);
  const ffTariff = Number(form.querySelector('input[name="pb_ff_tariff_clp"]')?.value || 0);
  const dlTariff = Number(form.querySelector('input[name="pb_dl_tariff_clp"]')?.value || 0);
  const totalDn = pbDnQty * dnTariff;
  const totalDc = pbDcQty * dcTariff;
  const totalFf = pbFfQty * ffTariff;
  const totalDl = pbDlQty * dlTariff;
  const totalDnInput = $("project-pb-dn-total");
  const totalDcInput = $("project-pb-dc-total");
  const totalFfInput = $("project-pb-ff-total");
  const totalDlInput = $("project-pb-dl-total");
  if (totalDnInput) totalDnInput.value = fmtCurrencyClp(totalDn);
  if (totalDcInput) totalDcInput.value = fmtCurrencyClp(totalDc);
  if (totalFfInput) totalFfInput.value = fmtCurrencyClp(totalFf);
  if (totalDlInput) totalDlInput.value = fmtCurrencyClp(totalDl);
  const totalInput = $("project-pb-specs-total");
  if (totalInput) {
    totalInput.value = fmtCurrencyClp(totalDn + totalDc + totalFf + totalDl);
  }
}

function rowEmpty(colspan, text = "Sin registros") {
  return `<tr><td colspan="${colspan}" class="empty">${esc(text)}</td></tr>`;
}

function projectStatusPresentation(project) {
  const totalPctRaw = project?.completion_pct_total;
  const hasTotalPct = totalPctRaw !== null && totalPctRaw !== undefined && totalPctRaw !== "";
  const totalPct = Number(totalPctRaw);
  const validTotalPct = hasTotalPct && Number.isFinite(totalPct);
  const progressLabel = validTotalPct ? `${fmtNum(totalPct, 0)}%` : "";
  const progressClass = validTotalPct ? progressBandClass(totalPct) : "";
  const stageStatus = String(project?.status_stage_name || "").trim();
  if (stageStatus) {
    return {
      className: validTotalPct ? `status-progress ${progressClass}` : "danger",
      label: progressLabel ? `${stageStatus} · ${progressLabel}` : stageStatus,
      title: "Estado por etapa pendiente y avance total acumulado",
    };
  }
  const status = String(project?.status || "").trim();
  const className = status === "CERRADO"
    ? "ok"
    : (status === "PAUSADO" || status === "EN_DOCUMENTACION")
      ? "warn"
      : "danger";
  return {
    className: validTotalPct ? `status-progress ${progressClass}` : className,
    label: progressLabel
      ? `${STATUS_LABEL[status] || status || "-"} · ${progressLabel}`
      : (STATUS_LABEL[status] || status || "-"),
    title: progressLabel ? "Estado y avance total acumulado" : "",
  };
}

function renderProjects(projects) {
  const tbody = $("projects-tbody");
  if (!tbody) return;
  if (!projects.length) {
    tbody.innerHTML = rowEmpty(10, "No hay proyectos cargados");
    return;
  }

  tbody.innerHTML = projects
    .map((p) => {
      const statusMeta = projectStatusPresentation(p);
      const projectRef = String(p.custom_id || "").trim() || `#${Number(p.id || 0)}`;
      const supervisor = String(p.supervisor_zener || "").trim() || "-";
      const rawAssigned = String(p.assigned_genoxx ?? "").trim().toLowerCase();
      const isAssigned = rawAssigned === "1" || rawAssigned === "si" || rawAssigned === "true" || rawAssigned === "yes";
      const assignedLabel = isAssigned ? "SI" : "NO";
      const finalWorkPbTotal = fmtNum(p.final_work_pb_total || 0, 3);
      const productionReportClp = fmtCurrencyClp(p.production_report_clp || 0);
      return `
        <tr>
          <td class="cell-code"><span class="code-txt">${esc(codeOnly(p.project_code))}</span></td>
          <td>${esc(projectRef)}</td>
          <td>${esc(p.region || "-")}</td>
          <td>${esc(p.commune || "-")}</td>
          <td>${esc(supervisor)}</td>
          <td>${assignedLabel}</td>
          <td>${finalWorkPbTotal}</td>
          <td>${esc(productionReportClp)}</td>
          <td><span class="status-pill ${statusMeta.className}" title="${esc(statusMeta.title)}">${esc(statusMeta.label)}</span></td>
          <td><button type="button" class="secondary table-action project-edit-btn" data-id="${p.id}">Editar</button></td>
        </tr>
      `;
    })
    .join("");
}

function renderActivities(rows) {
  const tbody = $("activities-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(13, "Sin actividades registradas");
    return;
  }
  const crewValue = (row) => row.crew_name || row.crew || "-";
  const materialSummary = (row) => {
    const items = Array.isArray(row.materials) ? row.materials : [];
    if (!items.length) return row.materials_summary || "-";
    return items
      .map((m) => `${codeOnly(m.material_code)} x ${fmtNum(m.quantity, 3)}`)
      .join(", ");
  };
  const materialSummaryTitle = (row) => {
    const items = Array.isArray(row.materials) ? row.materials : [];
    if (!items.length) return row.materials_summary || "-";
    return items
      .map((m) => `${codeWithDescription(m.material_code, m.material_uo)} x ${fmtNum(m.quantity, 3)}`)
      .join(", ");
  };
  const laborSummary = (row) => {
    const items = Array.isArray(row.labor_items) ? row.labor_items : [];
    if (!items.length) return row.labor_summary || "-";
    return items
      .map((x) => `${codeOnly(x.mo_code)} x ${fmtNum(x.quantity, 3)}`)
      .join(", ");
  };
  const laborSummaryTitle = (row) => {
    const items = Array.isArray(row.labor_items) ? row.labor_items : [];
    if (!items.length) return row.labor_summary || "-";
    return items
      .map((x) => `${codeWithDescription(x.mo_code, x.mo_description)} x ${fmtNum(x.quantity, 3)}`)
      .join(", ");
  };
  tbody.innerHTML = rows
    .map((r) => {
      const isEditing = Number(editingProgressRecordId || 0) === Number(r.id || 0);
      const qtyValue = Number.isFinite(Number(r.executed_qty)) ? Number(r.executed_qty) : 0;
      const dateCell = isEditing
        ? `<input type="date" class="progress-inline-input activity-progress-date-input" value="${esc(r.activity_date || todayIso())}" />`
        : esc(r.activity_date);
      const qtyCell = isEditing
        ? `<input type="number" min="0" step="0.001" class="progress-inline-input progress-inline-qty activity-progress-qty-input" value="${esc(String(qtyValue))}" />`
        : fmtNum(r.executed_qty, 3);
      const descriptionCell = isEditing
        ? `<input type="text" class="progress-inline-input activity-progress-desc-input" value="${esc(r.description || "")}" />`
        : esc(r.description);
      const actions = isEditing
        ? `
          <div class="table-action-group">
            <button type="button" class="secondary table-action activity-progress-save-btn" data-id="${r.id}">Guardar</button>
            <button type="button" class="secondary table-action activity-progress-cancel-btn" data-id="${r.id}">Cancelar</button>
          </div>
        `
        : `
          <div class="table-action-group">
            <button type="button" class="secondary table-action activity-progress-edit-btn" data-id="${r.id}">Editar</button>
            <button type="button" class="secondary table-action activity-progress-delete-btn" data-id="${r.id}">Eliminar</button>
          </div>
        `;
      return `
        <tr>
          <td>${dateCell}</td>
          <td>${esc(r.project_code)} - ${esc(r.project_name)}</td>
          <td>${esc(r.stage)}</td>
          <td>${qtyCell}</td>
          <td>${descriptionCell}</td>
          <td>${esc(crewValue(r))}</td>
          <td title="${esc(materialSummaryTitle(r))}">${esc(materialSummary(r))}</td>
          <td title="${esc(laborSummaryTitle(r))}">${esc(laborSummary(r))}</td>
          <td>${fmtNum(r.labor_total_pb, 3)}</td>
          <td>${fmtNum(r.progress_pct, 1)}%</td>
          <td>${fmtNum(r.hours_worked, 1)}</td>
          <td><span class="muted-note">Etapa planificada</span></td>
          <td>${actions}</td>
        </tr>
      `;
    })
    .join("");
}

function renderProjectPlannedProgressLog(rows = state.activities) {
  const tbody = $("project-planned-log-tbody");
  if (!tbody) return;
  const projectId = Number(editingProjectId || 0);
  if (projectId <= 0) {
    tbody.innerHTML = rowEmpty(6, "Selecciona un proyecto para ver/registrar avances diarios");
    return;
  }
  const filtered = (Array.isArray(rows) ? rows : [])
    .filter((r) => Number(r.project_id || 0) === projectId)
    .sort((a, b) => {
      const da = String(a.activity_date || "");
      const db = String(b.activity_date || "");
      if (db !== da) return db.localeCompare(da, "es");
      return Number(b.id || 0) - Number(a.id || 0);
    });

  if (!filtered.length) {
    tbody.innerHTML = rowEmpty(6, "Sin avances diarios registrados para este proyecto");
    return;
  }

  tbody.innerHTML = filtered
    .map((r) => {
      const isEditing = Number(editingProgressRecordId || 0) === Number(r.id || 0);
      const qtyValue = Number.isFinite(Number(r.executed_qty)) ? Number(r.executed_qty) : 0;
      const dateCell = isEditing
        ? `<input type="date" class="progress-inline-input activity-progress-date-input" value="${esc(r.activity_date || todayIso())}" />`
        : esc(r.activity_date || "-");
      const qtyCell = isEditing
        ? `<input type="number" min="0" step="0.001" class="progress-inline-input progress-inline-qty activity-progress-qty-input" value="${esc(String(qtyValue))}" />`
        : fmtNum(r.executed_qty || 0, 3);
      const descriptionCell = isEditing
        ? `<input type="text" class="progress-inline-input activity-progress-desc-input" value="${esc(r.description || "")}" />`
        : esc(r.description || "-");
      const actions = isEditing
        ? `
          <div class="table-action-group">
            <button type="button" class="secondary table-action activity-progress-save-btn" data-id="${r.id}">Guardar</button>
            <button type="button" class="secondary table-action activity-progress-cancel-btn" data-id="${r.id}">Cancelar</button>
          </div>
        `
        : `
          <div class="table-action-group">
            <button type="button" class="secondary table-action activity-progress-edit-btn" data-id="${r.id}">Editar</button>
            <button type="button" class="secondary table-action activity-progress-delete-btn" data-id="${r.id}">Eliminar</button>
          </div>
        `;
      return `
        <tr>
          <td>${dateCell}</td>
          <td>${esc(r.stage || "-")}</td>
          <td>${qtyCell}</td>
          <td>${descriptionCell}</td>
          <td>${fmtNum(r.progress_pct || 0, 1)}%</td>
          <td>${actions}</td>
        </tr>
      `;
    })
    .join("");
}

function findActivityById(activityId) {
  return state.activities.find((item) => Number(item.id) === Number(activityId)) || null;
}

function setEditingProgressRecord(activityId = null) {
  editingProgressRecordId = activityId ? Number(activityId) : null;
  renderActivities(state.activities);
  renderProjectPlannedProgressLog(state.activities);
}

function collectProgressRowPayload(row) {
  if (!row) {
    throw new Error("Fila de edición no encontrada");
  }
  const dateValue = String(row.querySelector(".activity-progress-date-input")?.value || "").trim();
  const qtyRaw = String(row.querySelector(".activity-progress-qty-input")?.value || "").trim();
  const descriptionValue = String(row.querySelector(".activity-progress-desc-input")?.value || "").trim();
  const executedQty = Number(qtyRaw.replace(",", "."));
  if (!dateValue) {
    throw new Error("La fecha es obligatoria");
  }
  if (!Number.isFinite(executedQty) || executedQty < 0) {
    throw new Error("La cantidad ejecutada debe ser numérica y no negativa");
  }
  if (!descriptionValue) {
    throw new Error("La descripción es obligatoria");
  }
  return {
    activity_date: dateValue,
    executed_qty: executedQty,
    description: descriptionValue,
  };
}

async function saveProgressRecord(activityId, row) {
  const target = findActivityById(activityId);
  if (!target) {
    throw new Error("Registro de avance no encontrado");
  }
  const payload = collectProgressRowPayload(row);
  await api(`/api/activities/${activityId}`, {
    method: "PATCH",
    body: payload,
  });
  return payload;
}

async function deleteProgressRecord(activityId) {
  const target = findActivityById(activityId);
  if (!target) {
    throw new Error("Registro de avance no encontrado");
  }
  const ok = window.confirm(
    `¿Eliminar registro del ${target.activity_date} en etapa "${target.stage}" (${fmtNum(target.executed_qty || 0, 3)})?`
  );
  if (!ok) return false;
  await api(`/api/activities/${activityId}`, { method: "DELETE" });
  return true;
}

async function deleteStage(stageId) {
  const target = state.stages.find((item) => Number(item.id) === Number(stageId));
  if (!target) {
    throw new Error("Etapa no encontrada");
  }
  const ok = window.confirm(
    `¿Eliminar etapa "${target.stage_name}"? Se quitará también de la planificación, además de sus materiales y MO predefinidos.`
  );
  if (!ok) return false;
  await api(`/api/stages/${stageId}`, { method: "DELETE" });
  return true;
}

function renderMaterialsMaster(rows) {
  const tbody = $("materials-master-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(3, "No hay materiales importados");
    return;
  }

  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td class="cell-code" title="${esc(codeWithDescription(r.cod || r.material_code || "-", r.uo || r.description || ""))}"><span class="code-txt">${esc(codeOnly(r.cod || r.material_code || "-"))}</span></td>
        <td>${esc(r.uo || r.description || "-")}</td>
        <td>${esc(r.um || r.unit || "-")}</td>
      </tr>
    `
    )
    .join("");
}

function renderMoMaster(rows) {
  const allRows = Array.isArray(rows) ? rows : [];
  const codeFilter = String($("mo-master-filter-code")?.value || "").trim().toUpperCase();
  const textFilter = normalizeForMatch($("mo-master-filter-text")?.value || "");
  const espFilter = String($("mo-master-filter-esp")?.value || "").trim().toUpperCase();
  const especFilter = String($("mo-master-filter-espec")?.value || "").trim().toUpperCase();
  const filtered = allRows.filter((r) => {
    const cod = String(r.cod || r.mo_code || "").trim().toUpperCase();
    const mo = String(r.mo || r.description || "").trim();
    const esp = String(r.esp || "").trim().toUpperCase();
    const espec = String(r.espec || "").trim().toUpperCase();
    if (codeFilter && !cod.includes(codeFilter)) return false;
    if (textFilter && !normalizeForMatch(mo).includes(textFilter)) return false;
    if (espFilter && esp !== espFilter) return false;
    if (especFilter && espec !== especFilter) return false;
    return true;
  });
  const tbody = $("mo-master-tbody");
  if (!tbody) return;
  if (!filtered.length) {
    tbody.innerHTML = rowEmpty(6, allRows.length ? "Sin coincidencias para los filtros" : "No hay MO importada");
    return;
  }

  tbody.innerHTML = filtered
    .map(
      (r) => `
      <tr>
        <td class="cell-code" title="${esc(codeWithDescription(r.cod || r.mo_code || "-", r.mo || r.description || ""))}"><span class="code-txt">${esc(codeOnly(r.cod || r.mo_code || "-"))}</span></td>
        <td>${esc(r.mo || r.description || "-")}</td>
        <td>${esc(r.um || "-")}</td>
        <td>${esc(r.esp || "-")}</td>
        <td>${fmtNum(r.pb, 3)}</td>
        <td>${esc(r.espec || "-")}</td>
      </tr>
    `
    )
    .join("");
}

function setMoMasterFilterOptions(rows) {
  const espSelect = $("mo-master-filter-esp");
  const especSelect = $("mo-master-filter-espec");
  if (!espSelect || !especSelect) return;

  const allRows = Array.isArray(rows) ? rows : [];
  const espValues = Array.from(
    new Set(
      allRows
        .map((r) => String(r.esp || "").trim().toUpperCase())
        .filter(Boolean)
    )
  ).sort((a, b) => a.localeCompare(b, "es"));
  const especValues = Array.from(
    new Set(
      allRows
        .map((r) => String(r.espec || "").trim().toUpperCase())
        .filter(Boolean)
    )
  ).sort((a, b) => a.localeCompare(b, "es"));

  const currentEsp = String(espSelect.value || "");
  const currentEspec = String(especSelect.value || "");
  espSelect.innerHTML = ['<option value="">ESP: Todos</option>']
    .concat(espValues.map((value) => `<option value="${esc(value)}">${esc(value)}</option>`))
    .join("");
  especSelect.innerHTML = ['<option value="">ESPEC: Todos</option>']
    .concat(especValues.map((value) => `<option value="${esc(value)}">${esc(value)}</option>`))
    .join("");

  if (currentEsp && espValues.includes(currentEsp)) {
    espSelect.value = currentEsp;
  }
  if (currentEspec && especValues.includes(currentEspec)) {
    especSelect.value = currentEspec;
  }
}

function groupReceptionDocuments(rows) {
  const groupedMap = new Map();
  (Array.isArray(rows) ? rows : []).forEach((r) => {
    const projectId = Number(r.project_id || 0);
    const receptionDate = String(r.reception_date || "");
    const reference = String(r.reference || "").trim();
    const key = `${projectId}|${receptionDate}|${reference}`;
    const current = groupedMap.get(key) || {
      key,
      project_id: projectId,
      reception_date: receptionDate,
      project_code: r.project_code || "",
      project_name: r.project_name || "",
      reference: reference || "-",
      notes: "",
      items_count: 0,
      total_qty: 0,
      material_lines: [],
      material_titles: [],
      items: [],
    };
    current.items_count += 1;
    current.total_qty += Number(r.quantity || 0);
    const code = codeOnly(r.cod || r.material_code || "-");
    const qty = fmtNum(r.quantity, 3);
    current.material_lines.push(`${code} x ${qty}`);
    current.material_titles.push(`${codeWithDescription(r.cod || r.material_code || "-", r.uo || r.description || "")} x ${qty}`);
    current.items.push({
      material_code: normalizeMaterialCode(r.material_code || r.cod || ""),
      quantity: Number(r.quantity || 0),
      notes: r.notes || "",
    });
    if (!current.notes && r.notes) {
      current.notes = r.notes;
    }
    groupedMap.set(key, current);
  });

  return Array.from(groupedMap.values()).sort((a, b) => {
    if (a.reception_date === b.reception_date) {
      return String(a.reference).localeCompare(String(b.reference), "es");
    }
    return String(b.reception_date).localeCompare(String(a.reception_date), "es");
  });
}

function renderReceptions(rows) {
  const tbody = $("receptions-tbody");
  if (!tbody) return;

  const grouped = groupReceptionDocuments(rows);

  if (!grouped.length) {
    tbody.innerHTML = rowEmpty(7, "Sin recepciones");
    return;
  }

  tbody.innerHTML = grouped
    .map(
      (r) => `
      <tr>
        <td>${esc(r.reception_date)}</td>
        <td>${esc(r.project_code)} - ${esc(r.project_name)}</td>
        <td>${esc(r.reference || "-")}</td>
        <td>${fmtNum(r.items_count, 0)}</td>
        <td>${fmtNum(r.total_qty, 3)}</td>
        <td title="${esc((r.material_titles || r.material_lines).join(", "))}">${esc(r.material_lines.slice(0, 3).join(", "))}${r.material_lines.length > 3 ? "..." : ""}</td>
        <td>
          <button
            type="button"
            class="secondary table-action reception-edit-btn"
            data-project-id="${Number(r.project_id || 0)}"
            data-reception-date="${esc(r.reception_date || "")}"
            data-reference="${esc(r.reference || "")}"
          >
            Editar
          </button>
        </td>
      </tr>
    `
    )
    .join("");
}

function renderStock(rows) {
  const tbody = $("stock-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(7, "No hay stock para mostrar");
    return;
  }

  tbody.innerHTML = rows
    .map((r) => {
      const cls = r.alert !== "OK" ? "danger" : "ok";
      return `
        <tr>
          <td class="cell-code" title="${esc(codeWithDescription(r.cod || r.material_code || "-", r.uo || ""))}"><span class="code-txt">${esc(codeOnly(r.cod || r.material_code || "-"))}</span></td>
          <td>${esc(r.uo || "-")}</td>
          <td>${esc(r.um || "-")}</td>
          <td>${fmtNum(r.received_qty, 3)} ${esc(r.um || "")}</td>
          <td>${fmtNum(r.used_qty, 3)} ${esc(r.um || "")}</td>
          <td>${fmtNum(r.balance, 3)} ${esc(r.um || "")}</td>
          <td><span class="status-pill ${cls}">${esc(r.alert)}</span></td>
        </tr>
      `;
    })
    .join("");
}

function renderPbCalculator(data) {
  const summary = data?.summary || {};
  const projectTotals = Array.isArray(data?.project_totals) ? data.project_totals : [];
  const defaultSpecialties = [
    { name: "CABLES", espec: "D-N" },
    { name: "CANALIZACION", espec: "D-C" },
    { name: "FIBRA OPTICA", espec: "F-F" },
    { name: "LINEAS", espec: "D-L" },
  ];
  const specialtyColumns = Array.isArray(data?.specialty_columns) && data.specialty_columns.length
    ? data.specialty_columns
    : defaultSpecialties;
  const summaryPbBySpecialty =
    summary?.pb_by_specialty && typeof summary.pb_by_specialty === "object" ? summary.pb_by_specialty : {};

  const kpi = $("pbcalc-kpis");
  if (kpi) {
    const items = [
      ["Proyectos", fmtNum(summary.projects_count || 0, 0)],
      ["Líneas cálculo", fmtNum(summary.rows_count || 0, 0)],
      ["Cant MO obra final", fmtNum(summary.mo_qty_total || 0, 3)],
      ["PB obra final", fmtNum(summary.pb_total || 0, 3)],
      ["Ubicaciones OF", fmtNum(summary.locations_count || 0, 0)],
      ["Proyectos sin OF", fmtNum(summary.missing_stage_mappings || 0, 0)],
    ];
    kpi.innerHTML = items
      .map(
        ([label, value]) => `
        <article class="kpi">
          <div class="label">${esc(label)}</div>
          <div class="value">${esc(value)}</div>
        </article>
      `
      )
      .join("");
  }

  const espHead = $("pbcalc-esp-head");
  const espBody = $("pbcalc-esp-body");
  if (espHead && espBody) {
    espHead.innerHTML = `
      <th>Métrica</th>
      ${specialtyColumns.map((col) => `<th>${esc(col.name)} (${esc(col.espec || "-")})</th>`).join("")}
      <th>Total</th>
    `;
    espBody.innerHTML = `
      <tr>
        <td>PB Obra Final</td>
        ${specialtyColumns.map((col) => `<td>${fmtNum(summaryPbBySpecialty[col.name] || 0, 3)}</td>`).join("")}
        <td>${fmtNum(summary.pb_total || 0, 3)}</td>
      </tr>
    `;
  }

  const totalsHead = $("pbcalc-project-totals-head");
  if (totalsHead) {
    totalsHead.innerHTML = `
      <th class="cell-code">Proyecto</th>
      <th>ID Propia</th>
      <th>Nombre</th>
      <th>Ubicaciones OF</th>
      <th>Cant MO OF</th>
      <th>PB OF</th>
      ${specialtyColumns.map((col) => `<th title="PB ${esc(col.name)}">PB ${esc(col.name)} (${esc(col.espec || "-")})</th>`).join("")}
      <th>Sin OF</th>
    `;
  }

  const totalCols = 7 + specialtyColumns.length;
  const totalsBody = $("pbcalc-project-totals-tbody");
  if (totalsBody) {
    if (!projectTotals.length) {
      totalsBody.innerHTML = rowEmpty(totalCols, "Sin datos de Obra Final para calcular PB");
    } else {
      totalsBody.innerHTML = projectTotals
        .map((r) => {
          const pbBySpecialty =
            r?.pb_by_specialty && typeof r.pb_by_specialty === "object" ? r.pb_by_specialty : {};
          const specialtyCells = specialtyColumns
            .map((col) => `<td>${fmtNum(pbBySpecialty[col.name] || 0, 3)}</td>`)
            .join("");
          return `
          <tr>
            <td class="cell-code"><span class="code-txt">${esc(codeOnly(r.project_code || "-"))}</span></td>
            <td>${esc(r.custom_id || "-")}</td>
            <td>${esc(r.project_name || "-")}</td>
            <td>${fmtNum(r.planned_stages_count || 0, 0)}</td>
            <td>${fmtNum(r.mo_qty_total || 0, 3)}</td>
            <td>${fmtNum(r.pb_total || 0, 3)}</td>
            ${specialtyCells}
            <td>${fmtNum(r.missing_stage_mappings || 0, 0)}</td>
          </tr>
        `;
        })
        .join("");
    }
  }

}

function renderFinalWorkReport(data) {
  const summary = data?.summary || {};
  const rows = Array.isArray(data?.rows) ? data.rows : [];
  const projectTotals = Array.isArray(data?.project_totals) ? data.project_totals : [];
  const project = data?.project && typeof data.project === "object" ? data.project : null;
  const scopeProjectId = Number(data?.scope?.project_id || 0);
  const hasProjectSelection = scopeProjectId > 0;

  if (!hasProjectSelection) {
    const kpi = $("finalwork-kpis");
    if (kpi) {
      renderFinalWorkSummaryExcel(kpi, [["Proyecto", "Selecciona un proyecto"]], "Selecciona un proyecto");
    }
    const info = $("finalwork-project-info");
    if (info) {
      renderFinalWorkSummaryExcel(
        info,
        [["Resumen", "Selecciona un proyecto para ver resumen y detalle del formulario."]],
        "Selecciona un proyecto"
      );
    }
    const tbody = $("finalwork-tbody");
    if (tbody) {
      tbody.innerHTML = rowEmpty(11, "Selecciona un proyecto para ver el detalle MO");
    }
    const projectBody = $("finalwork-project-tbody");
    if (projectBody) {
      projectBody.innerHTML = rowEmpty(8, "Selecciona un proyecto para ver los totales");
    }
    return;
  }

  const aggregateMap = {};
  projectTotals.forEach((item) => {
    const pid = Number(item.project_id || 0);
    const key = pid > 0
      ? `pid:${pid}`
      : `code:${String(item.project_code || "").trim().toUpperCase()}|name:${String(item.project_name || "").trim().toUpperCase()}`;
    if (!aggregateMap[key]) {
      aggregateMap[key] = {
        project_id: pid || null,
        project_code: item.project_code || "",
        custom_id: item.custom_id || "",
        project_name: item.project_name || "",
        building: item.building || "",
        region: item.region || "",
        commune: item.commune || "",
        status: item.status || "",
        pb_tariff_clp: Number(item.pb_tariff_clp || 0),
        pb_dn_tariff_clp: Number(item.pb_dn_tariff_clp || 0),
        pb_dc_tariff_clp: Number(item.pb_dc_tariff_clp || 0),
        pb_ff_tariff_clp: Number(item.pb_ff_tariff_clp || 0),
        pb_dl_tariff_clp: Number(item.pb_dl_tariff_clp || 0),
        mo_rows_count: 0,
        mo_qty_total: 0,
        pb_total: 0,
        total_clp_reference: 0,
        _contexts: new Set(),
      };
    }
    const aggregate = aggregateMap[key];
    const activity = String(item.activity_name || "").trim() || "SIN ACTIVIDAD";
    const location = String(item.location_name || item.address || "").trim() || "SIN UBICACION";
    aggregate._contexts.add(`${normalizeStageKey(activity)}|${location.trim().toLowerCase()}`);
    aggregate.mo_rows_count += Number(item.mo_rows_count || 0);
    aggregate.mo_qty_total += Number(item.mo_qty_total || 0);
    aggregate.pb_total += Number(item.pb_total || 0);
    aggregate.total_clp_reference += Number(item.total_clp_reference || 0);
  });

  const projectAggregates = Object.values(aggregateMap)
    .map((item) => ({
      ...item,
      locations_count: item._contexts instanceof Set ? item._contexts.size : 0,
    }))
    .sort((a, b) => String(a.project_code || "").localeCompare(String(b.project_code || ""), "es"));
  const selectedProjectAggregate =
    scopeProjectId > 0
      ? projectAggregates.find((item) => Number(item.project_id || 0) === scopeProjectId) || null
      : null;
  const summaryAggregate = selectedProjectAggregate || (projectAggregates.length === 1 ? projectAggregates[0] : null);
  const totalPbAll = projectAggregates.reduce((acc, item) => acc + Number(item.pb_total || 0), 0);
  const totalClpAll = projectAggregates.reduce((acc, item) => acc + Number(item.total_clp_reference || 0), 0);
  const totalRowsAll = rows.length || Number(summary.rows_count || 0);
  const totalLocationsAll = projectTotals.length;
  const projectsCountAll = projectAggregates.length || Number(summary.projects_count || 0);

  const kpi = $("finalwork-kpis");
  if (kpi) {
    const pbLabel = summaryAggregate ? "PB Total Proyecto" : "PB Total";
    const clpLabel = summaryAggregate ? "CLP Total Proyecto" : "Total CLP Ref.";
    const items = [
      ["Proyectos", fmtNum(projectsCountAll, 0)],
      ["Actividades/Ubicaciones", fmtNum(summaryAggregate ? summaryAggregate.locations_count : totalLocationsAll, 0)],
      ["Líneas MO", fmtNum(summaryAggregate ? summaryAggregate.mo_rows_count : totalRowsAll, 0)],
      [pbLabel, fmtNum(summaryAggregate ? summaryAggregate.pb_total : (totalPbAll || summary.pb_total || 0), 3)],
      [clpLabel, fmtCurrencyClp(summaryAggregate ? summaryAggregate.total_clp_reference : (totalClpAll || summary.total_clp_reference || 0))],
    ];
    renderFinalWorkSummaryExcel(kpi, items, "Sin resumen");
  }

  const info = $("finalwork-project-info");
  if (info) {
    const metaProject = selectedProjectAggregate || (projectAggregates.length === 1 ? projectAggregates[0] : null) || project;
    if (!metaProject) {
      renderFinalWorkSummaryExcel(
        info,
        [["Resumen Proyecto", "Selecciona un proyecto para ver ubicación/recinto y tarifas PB de referencia."]],
        "Sin resumen de proyecto"
      );
    } else {
      const statusLabel = STATUS_LABEL[metaProject.status] || metaProject.status || "-";
      const meta = [
        ["Código", metaProject.project_code || "-"],
        ["ID Propia", metaProject.custom_id || "-"],
        ["Proyecto", metaProject.project_name || "-"],
        ["Actividades/Ubicaciones", fmtNum(metaProject.locations_count || 1, 0)],
        ["Comuna / Región", `${metaProject.commune || "-"} / ${metaProject.region || "-"}`],
        ["Estado", statusLabel || "-"],
        ["PB Total Proyecto", fmtNum(metaProject.pb_total || 0, 3)],
        ["CLP Total Proyecto", fmtCurrencyClp(metaProject.total_clp_reference || 0)],
        ["Tarifa D-N", fmtCurrencyClp(metaProject.pb_dn_tariff_clp || 0)],
        ["Tarifa D-C", fmtCurrencyClp(metaProject.pb_dc_tariff_clp || 0)],
        ["Tarifa F-F", fmtCurrencyClp(metaProject.pb_ff_tariff_clp || 0)],
        ["Tarifa D-L", fmtCurrencyClp(metaProject.pb_dl_tariff_clp || 0)],
      ];
      renderFinalWorkSummaryExcel(info, meta, "Sin resumen de proyecto");
    }
  }

  const tbody = $("finalwork-tbody");
  if (tbody) {
    if (!rows.length) {
      tbody.innerHTML = rowEmpty(11, "Sin líneas MO para el formulario final");
    } else {
      const sortedRows = rows.slice().sort((a, b) => {
        const actA = String(a.activity_name || "SIN ACTIVIDAD").trim().toUpperCase();
        const actB = String(b.activity_name || "SIN ACTIVIDAD").trim().toUpperCase();
        if (actA !== actB) return actA.localeCompare(actB, "es");
        const locA = String(a.location_name || a.address || "SIN UBICACION").trim().toUpperCase();
        const locB = String(b.location_name || b.address || "SIN UBICACION").trim().toUpperCase();
        if (locA !== locB) return locA.localeCompare(locB, "es");
        const codeA = String(a.project_code || "").trim().toUpperCase();
        const codeB = String(b.project_code || "").trim().toUpperCase();
        if (codeA !== codeB) return codeA.localeCompare(codeB, "es");
        const moA = String(a.mo_code || "").trim().toUpperCase();
        const moB = String(b.mo_code || "").trim().toUpperCase();
        return moA.localeCompare(moB, "es");
      });

      const html = [];
      let currentActivity = "";
      let currentLocation = "";
      let currentProjectKey = "";
      sortedRows.forEach((r) => {
        const activity = String(r.activity_name || "").trim() || "SIN ACTIVIDAD";
        const location = String(r.location_name || r.address || "").trim() || "SIN UBICACION";
        const projectKey = String(r.project_id || r.project_code || "").trim();
        if (activity !== currentActivity) {
          currentActivity = activity;
          currentLocation = "";
          currentProjectKey = "";
          html.push(`
            <tr class="group-row">
              <td colspan="11">
                <span class="group-chip">ACTIVIDAD</span>
                <strong>${esc(activity)}</strong>
              </td>
            </tr>
          `);
        }
        if (location !== currentLocation) {
          currentLocation = location;
          currentProjectKey = "";
          html.push(`
            <tr class="group-subrow">
              <td colspan="11">
                <span class="group-chip">UBICACIÓN/RECINTO</span>
                <strong>${esc(location)}</strong>
              </td>
            </tr>
          `);
        }
        if (projectKey !== currentProjectKey) {
          currentProjectKey = projectKey;
          html.push(`
            <tr class="group-subrow">
              <td colspan="11">
                <span class="group-chip soft">PROYECTO</span>
                ${esc(codeOnly(r.project_code || "-"))} - ${esc(r.project_name || "-")}
                <span class="group-meta">ID: ${esc(r.custom_id || "-")} | Comuna/Región: ${esc(r.commune || "-")} / ${esc(r.region || "-")}</span>
              </td>
            </tr>
          `);
        }
        html.push(`
          <tr>
            <td class="cell-code" title="${esc(codeWithDescription(r.mo_code || "-", r.mo_description || ""))}"><span class="code-txt">${esc(codeOnly(r.mo_code || "-"))}</span></td>
            <td>${esc(r.mo_description || "-")}</td>
            <td>${esc(r.mo_um || "-")}</td>
            <td>${esc(r.mo_esp || "-")}</td>
            <td>${esc(r.mo_espec_code || r.mo_espec || "-")}</td>
            <td>${fmtNum(r.mo_pb || 0, 3)}</td>
            <td>${fmtNum(r.mo_qty || 0, 3)}</td>
            <td>${fmtNum(r.total_pb || 0, 3)}</td>
            <td>${fmtCurrencyClp(r.tariff_clp || 0)}</td>
            <td>${fmtCurrencyClp(r.total_clp_reference || 0)}</td>
            <td>
              <button
                type="button"
                class="secondary table-action finalwork-line-edit-btn"
                data-id="${Number(r.id || 0)}"
                data-address-id="${Number(r.address_id || 0)}"
                data-mo-code="${esc(r.mo_code || "")}"
                data-qty="${Number(r.mo_qty || r.quantity || 0)}"
                data-notes="${esc(r.notes || "")}"
              >
                Editar
              </button>
              <button
                type="button"
                class="secondary table-action remove finalwork-line-delete-btn"
                data-id="${Number(r.id || 0)}"
                data-address-id="${Number(r.address_id || 0)}"
              >
                Eliminar
              </button>
            </td>
          </tr>
        `);
      });
      tbody.innerHTML = html.join("");
    }
  }

  const projectBody = $("finalwork-project-tbody");
  if (projectBody) {
    if (!projectTotals.length) {
      projectBody.innerHTML = rowEmpty(8, "Sin totales por proyecto");
    } else {
      const groupedByActivity = {};
      projectTotals.forEach((item) => {
        const activity = String(item.activity_name || "").trim() || "SIN ACTIVIDAD";
        const location = String(item.location_name || item.address || "").trim() || "SIN UBICACION";
        if (!groupedByActivity[activity]) {
          groupedByActivity[activity] = {
            activity,
            projects: [],
            pb_total: 0,
            clp_total: 0,
          };
        }
        groupedByActivity[activity].projects.push({
          ...item,
          _location_name: location,
        });
        groupedByActivity[activity].pb_total += Number(item.pb_total || 0);
        groupedByActivity[activity].clp_total += Number(item.total_clp_reference || 0);
      });

      const groups = Object.values(groupedByActivity).sort((a, b) => a.activity.localeCompare(b.activity, "es"));
      projectBody.innerHTML = groups
        .map((group) => {
          const head = `
            <tr class="group-row">
              <td colspan="8">
                <span class="group-chip">ACTIVIDAD</span>
                <strong>${esc(group.activity)}</strong>
                <span class="group-meta">
                  Proyectos: ${fmtNum(group.projects.length, 0)} |
                  PB: ${fmtNum(group.pb_total, 3)} |
                  CLP: ${fmtCurrencyClp(group.clp_total)}
                </span>
              </td>
            </tr>
          `;
          const lines = group.projects
            .slice()
            .sort((a, b) => {
              const locationA = String(a._location_name || "").trim().toUpperCase();
              const locationB = String(b._location_name || "").trim().toUpperCase();
              if (locationA !== locationB) return locationA.localeCompare(locationB, "es");
              return String(a.project_code || "").localeCompare(String(b.project_code || ""), "es");
            })
            .map(
              (r) => `
              <tr>
                <td class="cell-code"><span class="code-txt">${esc(codeOnly(r.project_code || "-"))}</span></td>
                <td>${esc(r.custom_id || "-")}</td>
                <td>${esc(r.project_name || "-")}</td>
                <td>${esc(r.activity_name || "-")}</td>
                <td>${esc(r._location_name || "-")}</td>
                <td>${fmtNum(r.pb_total || 0, 3)}</td>
                <td>${fmtCurrencyClp(r.total_clp_reference || 0)}</td>
                <td>
                  <button
                    type="button"
                    class="secondary table-action finalwork-activity-edit-btn"
                    data-project-id="${Number(r.project_id || 0)}"
                    data-address-id="${Number(r.address_id || 0)}"
                  >
                    Editar
                  </button>
                  <button
                    type="button"
                    class="secondary table-action remove finalwork-activity-delete-btn"
                    data-project-id="${Number(r.project_id || 0)}"
                    data-address-id="${Number(r.address_id || 0)}"
                  >
                    Eliminar
                  </button>
                </td>
              </tr>
            `
            )
            .join("");
          return `${head}${lines}`;
        })
        .join("");
    }
  }
}

function renderKpis(kpis) {
  const grid = $("kpi-grid");
  if (!grid) return;
  const items = [
    ["Proyectos", fmtNum(kpis.projects_count, 0)],
    ["Actividades", fmtNum(kpis.activity_count, 0)],
    ["Horas", fmtNum(kpis.total_hours, 1)],
    ["Progreso Prom.", `${fmtNum(kpis.avg_progress, 1)}%`],
    ["Material Recepcionado", fmtNum(kpis.material_received_qty ?? kpis.material_in_qty, 2)],
    ["Material Utilizado", fmtNum(kpis.material_used_qty ?? kpis.material_out_qty, 2)],
    ["Cobro MO (PB)", fmtNum(kpis.labor_total_pb, 3)],
    ["Producción Reportada", fmtCurrencyClp(kpis.production_report_total_clp || 0)],
    ["Alertas", fmtNum(kpis.critical_alerts, 0)],
  ];

  grid.innerHTML = items
    .map(
      ([label, value]) => `
      <article class="kpi">
        <div class="label">${esc(label)}</div>
        <div class="value">${esc(value)}</div>
      </article>
    `
    )
    .join("");
}

function semaforoTone(value, goodMin, warnMin = null) {
  const num = Number(value);
  if (!Number.isFinite(num)) return "yellow";
  if (warnMin === null) {
    return num >= goodMin ? "green" : "red";
  }
  if (num >= goodMin) return "green";
  if (num >= warnMin) return "yellow";
  return "red";
}

function renderSemaforoGrid(kpis, dailySummary = {}) {
  const box = $("report-semaforo-grid");
  if (!box) return;
  const completion = Number(dailySummary.completion_pct ?? kpis.avg_progress ?? 0);
  const plannedTotal = Number(dailySummary.planned_total_qty || 0);
  const varianceQty = Number(dailySummary.variance_qty || 0);
  const variancePct = plannedTotal > 0 ? Math.abs((varianceQty / plannedTotal) * 100) : 0;
  const alerts = Number(kpis.critical_alerts || 0);
  const received = Number(kpis.material_received_qty ?? kpis.material_in_qty ?? 0);
  const used = Number(kpis.material_used_qty ?? kpis.material_out_qty ?? 0);
  const balance = received - used;
  const consumptionPct = received > 0 ? (used / received) * 100 : (used > 0 ? 999 : 0);

  let materialTone = "green";
  if (balance < 0) materialTone = "red";
  else if (consumptionPct > 90) materialTone = "yellow";

  const cards = [
    {
      label: "Cumplimiento Global",
      value: `${fmtNum(completion, 0)}%`,
      hint: `Plan ${fmtNum(plannedTotal, 2)} / Var ${fmtNum(varianceQty, 2)}`,
      tone: semaforoTone(completion, 85, 60),
    },
    {
      label: "Desviación Plan",
      value: `${fmtNum(variancePct, 1)}%`,
      hint: "Brecha vs planificado",
      tone: variancePct <= 10 ? "green" : variancePct <= 25 ? "yellow" : "red",
    },
    {
      label: "Alertas de Stock",
      value: fmtNum(alerts, 0),
      hint: alerts === 0 ? "Sin riesgos críticos" : "Requiere seguimiento",
      tone: alerts <= 0 ? "green" : alerts <= 3 ? "yellow" : "red",
    },
    {
      label: "Balance Material",
      value: fmtNum(balance, 2),
      hint: `${fmtNum(consumptionPct, 0)}% consumido`,
      tone: materialTone,
    },
  ];

  box.innerHTML = cards
    .map(
      (card) => `
      <article class="semaforo-card">
        <div class="head">
          <span class="semaforo-dot ${esc(card.tone)}"></span>
          <div class="label">${esc(card.label)}</div>
        </div>
        <div class="value">${esc(card.value)}</div>
        <div class="hint">${esc(card.hint)}</div>
      </article>
    `
    )
    .join("");
}

function renderVerticalBars(
  containerId,
  items,
  { maxValue = null, digits = 1, percent = false, fallbackTone = "blue", labelMaxLen = 14 } = {}
) {
  const box = $(containerId);
  if (!box) return;
  if (!Array.isArray(items) || !items.length) {
    box.innerHTML = '<div class="vbar-empty">Sin datos para el periodo seleccionado</div>';
    return;
  }

  const baseMax = Number(maxValue) > 0
    ? Number(maxValue)
    : Math.max(...items.map((i) => Number(i.value || 0)), 1);
  const safeMax = baseMax > 0 ? baseMax : 1;

  box.innerHTML = `
    <div class="vbar-scroll">
      ${items
        .map((item) => {
          const rawValue = Number(item.value || 0);
          const height = Math.max(0, Math.min(100, (Math.max(0, rawValue) / safeMax) * 100));
          const tone = item.tone || fallbackTone;
          const label = item.label || "-";
          const valueText = item.valueText
            || (percent ? `${fmtNum(rawValue, 0)}%` : fmtNum(rawValue, digits));
          const meta = item.meta || "";
          const floatLabel = String(item.floatLabel || "").trim();
          return `
            <article class="vbar-item">
              <div class="vbar-col">
                <div class="vbar-fill ${esc(tone)}" style="height:${height}%;"></div>
                ${floatLabel ? `<div class="vbar-float" title="${esc(floatLabel)}">${esc(shortLabel(floatLabel, 34))}</div>` : ""}
              </div>
              <div class="vbar-value">${esc(valueText)}</div>
              <div class="vbar-label" title="${esc(label)}">${esc(shortLabel(label, labelMaxLen))}</div>
              <div class="vbar-meta">${esc(meta)}</div>
            </article>
          `;
        })
        .join("")}
    </div>
  `;
}

function renderStageProgressBars(rows) {
  const items = (Array.isArray(rows) ? rows : [])
    .map((r) => {
      const planned = Number(r.planned_qty || 0);
      const actual = Number(r.actual_qty || 0);
      const completion = Number(r.completion_pct || 0);
      let tone = "red";
      if (completion >= 90 && completion <= 100) tone = "green";
      else if (completion >= 60 && completion < 90) tone = "yellow";
      else if (completion > 100) tone = "red";
      return {
        label: r.stage_name || "-",
        value: Math.max(0, Math.min(100, completion)),
        valueText: `${fmtNum(completion, 0)}%`,
        meta: `${fmtNum(actual, 1)} / ${fmtNum(planned, 1)}`,
        tone,
      };
    })
    .slice(0, 12);
  renderVerticalBars("report-stage-bars", items, { maxValue: 100, percent: true, labelMaxLen: 12 });
}

function renderTopMaterialBars(rows) {
  const items = (Array.isArray(rows) ? rows : [])
    .map((r) => ({
      label: codeWithDescription(r.cod || r.material_code || "", r.uo || r.description || ""),
      value: Number(r.qty_used || r.qty_out || 0),
      valueText: fmtNum(r.qty_used || r.qty_out || 0, 2),
      meta: shortLabel(r.um || r.unit || "", 8),
      tone: "blue",
    }))
    .slice(0, 12);
  renderVerticalBars("report-material-bars", items, { digits: 2, fallbackTone: "blue", labelMaxLen: 10 });
}

function renderDailyTrendBars(rows) {
  const sorted = (Array.isArray(rows) ? rows : [])
    .slice()
    .sort((a, b) => String(a.activity_date || "").localeCompare(String(b.activity_date || ""), "es"))
    .slice(-12);
  const items = sorted.map((r) => {
    const fullDate = String(r.activity_date || "");
    const label = fullDate.length >= 10 ? fullDate.slice(5) : fullDate || "-";
    return {
      label,
      value: Number(r.total_hours || 0),
      valueText: fmtNum(r.total_hours || 0, 1),
      meta: `${fmtNum(r.total_activities || 0, 0)} act.`,
      tone: "orange",
    };
  });
  renderVerticalBars("report-trend-bars", items, { digits: 1, fallbackTone: "orange", labelMaxLen: 8 });
}

function projectClpTotal(project) {
  const direct = Number(project?.pb_specs_total_clp_calc ?? project?.pb_specs_total_clp);
  if (Number.isFinite(direct)) return Math.max(0, direct);

  const parts = [
    Number(project?.pb_dn_total_clp_calc ?? project?.pb_dn_total_clp ?? 0),
    Number(project?.pb_dc_total_clp_calc ?? project?.pb_dc_total_clp ?? 0),
    Number(project?.pb_ff_total_clp_calc ?? project?.pb_ff_total_clp ?? 0),
    Number(project?.pb_dl_total_clp_calc ?? project?.pb_dl_total_clp ?? 0),
  ];
  const total = parts.reduce((sum, value) => sum + (Number.isFinite(value) ? value : 0), 0);
  return Number.isFinite(total) ? Math.max(0, total) : 0;
}

function projectInitialEstimateClp(project) {
  const direct = Number(project?.pb_specs_total_clp);
  if (Number.isFinite(direct)) return Math.max(0, direct);

  const parts = [
    Number(project?.pb_dn_qty || 0) * Number(project?.pb_dn_tariff_clp || 0),
    Number(project?.pb_dc_qty || 0) * Number(project?.pb_dc_tariff_clp || 0),
    Number(project?.pb_ff_qty || 0) * Number(project?.pb_ff_tariff_clp || 0),
    Number(project?.pb_dl_qty || 0) * Number(project?.pb_dl_tariff_clp || 0),
  ];
  const total = parts.reduce((sum, value) => sum + (Number.isFinite(value) ? value : 0), 0);
  if (Number.isFinite(total) && total > 0) return Math.max(0, total);

  const legacy = Number(
    project?.pb_estimated_total_clp
    ?? (Number(project?.pb_estimated_qty || 0) * Number(project?.pb_tariff_clp || 0))
  );
  return Number.isFinite(legacy) ? Math.max(0, legacy) : 0;
}

function projectProductionReportClp(project) {
  const value = Number(project?.production_report_clp ?? 0);
  return Number.isFinite(value) ? Math.max(0, value) : 0;
}

function renderProjectProductionVerticalBars(rows, { projectId = "" } = {}) {
  const normalizedProjectId = String(projectId || "").trim();
  const filteredRows = (Array.isArray(rows) ? rows : []).filter((project) => {
    if (!normalizedProjectId) return true;
    return String(project?.id ?? "") === normalizedProjectId;
  });

  const grandTotal = filteredRows.reduce((sum, project) => sum + projectProductionReportClp(project), 0);
  const totalBox = $("report-production-total");
  if (totalBox) {
    totalBox.innerHTML = `<span>Total Informe Producción</span><span class="value">${esc(fmtCurrencyClp(grandTotal))}</span>`;
    totalBox.title = `${filteredRows.length} proyecto(s) con filtro aplicado`;
  }

  const items = filteredRows
    .map((project) => {
      const code = codeOnly(project?.project_code || `PRJ-${project?.id || "-"}`);
      const name = String(project?.project_name || project?.building || "Proyecto");
      const scope = [String(project?.region || "").trim(), String(project?.commune || "").trim()]
        .filter(Boolean)
        .join(" / ");
      const statusLabel = STATUS_LABEL[String(project?.status || "").trim()] || String(project?.status || "").trim();
      const clpTotal = projectProductionReportClp(project);
      const details = [name, scope, statusLabel].filter(Boolean).join(" | ");
      return {
        label: code,
        value: clpTotal,
        valueText: fmtCurrencyClp(clpTotal),
        meta: clpTotal > 0 ? "Informe cargado" : "Sin carga",
        floatLabel: details,
        tone: "blue",
      };
    })
    .sort((a, b) => Number(b.value || 0) - Number(a.value || 0));

  renderVerticalBars("report-production-bars", items, {
    digits: 0,
    fallbackTone: "blue",
    labelMaxLen: 10,
  });
}

function renderProjectClpVerticalBars(rows, { projectId = "" } = {}) {
  const normalizedProjectId = String(projectId || "").trim();
  const filteredRows = (Array.isArray(rows) ? rows : []).filter((project) => {
    if (!normalizedProjectId) return true;
    return String(project?.id ?? "") === normalizedProjectId;
  });
  const grandTotal = filteredRows.reduce((sum, project) => sum + projectClpTotal(project), 0);
  const totalBox = $("report-project-clp-total");
  if (totalBox) {
    totalBox.innerHTML = `<span>Gran Total CLP</span><span class="value">${esc(fmtCurrencyClp(grandTotal))}</span>`;
    totalBox.title = `${filteredRows.length} proyecto(s) en el filtro`;
  }

  const items = filteredRows
    .map((project) => {
      const code = codeOnly(project?.project_code || `PRJ-${project?.id || "-"}`);
      const name = String(project?.project_name || project?.building || "Proyecto");
      const scope = [String(project?.region || "").trim(), String(project?.commune || "").trim()]
        .filter(Boolean)
        .join(" / ");
      const statusLabel = STATUS_LABEL[String(project?.status || "").trim()] || String(project?.status || "").trim();
      const clpTotal = projectClpTotal(project);
      const details = [name, scope, statusLabel].filter(Boolean).join(" | ");
      return {
        label: code,
        value: clpTotal,
        valueText: fmtCurrencyClp(clpTotal),
        meta: "",
        floatLabel: details,
        tone: "green",
      };
    })
    .sort((a, b) => Number(b.value || 0) - Number(a.value || 0));

  renderVerticalBars("report-project-clp-bars", items, {
    digits: 0,
    fallbackTone: "green",
    labelMaxLen: 10,
  });
}

function renderProjectComparisonVerticalBars(
  containerId,
  rows,
  { labelMaxLen = 10 } = {}
) {
  const box = $(containerId);
  if (!box) return;
  if (!Array.isArray(rows) || !rows.length) {
    box.innerHTML = '<div class="vbar-empty">Sin datos para el periodo seleccionado</div>';
    return;
  }

  const baseMax = Math.max(
    ...rows.map((item) => Math.max(Number(item.finalValue || 0), Number(item.estimatedValue || 0))),
    1
  );

  box.innerHTML = `
    <div class="vbar-legend">
      <span class="vbar-legend-item"><i class="vbar-legend-dot blue"></i> Obra Final</span>
      <span class="vbar-legend-item"><i class="vbar-legend-dot green"></i> Estimación Inicial</span>
    </div>
    <div class="vbar-scroll vbar-scroll-compare">
      ${rows
        .map((item) => {
          const finalValue = Math.max(0, Number(item.finalValue || 0));
          const estimatedValue = Math.max(0, Number(item.estimatedValue || 0));
          const finalHeight = Math.max(3, Math.round((finalValue / baseMax) * 100));
          const estimatedHeight = Math.max(3, Math.round((estimatedValue / baseMax) * 100));
          const delta = finalValue - estimatedValue;
          const deltaText = `${delta >= 0 ? "+" : ""}${fmtCurrencyClp(delta)}`;
          const floatLabel = String(item.floatLabel || "").trim();
          return `
            <article class="vbar-item vbar-item-compare">
              <div class="vbar-col vbar-col-compare">
                ${floatLabel ? `<div class="vbar-float" title="${esc(floatLabel)}">${esc(floatLabel)}</div>` : ""}
                <div class="vbar-pair">
                  <div class="vbar-pair-col" title="Obra Final: ${esc(fmtCurrencyClp(finalValue))}">
                    <div class="vbar-fill blue" style="height:${finalHeight}%;"></div>
                    <div class="vbar-pair-tag">OF</div>
                  </div>
                  <div class="vbar-pair-col" title="Estimación Inicial: ${esc(fmtCurrencyClp(estimatedValue))}">
                    <div class="vbar-fill green" style="height:${estimatedHeight}%;"></div>
                    <div class="vbar-pair-tag">EST</div>
                  </div>
                </div>
              </div>
              <div class="vbar-value">${esc(fmtCurrencyClp(finalValue))}</div>
              <div class="vbar-meta">EST ${esc(fmtCurrencyClp(estimatedValue))}</div>
              <div class="vbar-meta">${esc(`Δ ${deltaText}`)}</div>
              <div class="vbar-label" title="${esc(item.label)}">${esc(shortLabel(item.label, labelMaxLen))}</div>
            </article>
          `;
        })
        .join("")}
    </div>
  `;
}

function renderFinalWorkDashboardBars(finalWorkReport, { projectId = "", projects = [] } = {}) {
  const totals = Array.isArray(finalWorkReport?.project_totals) ? finalWorkReport.project_totals : [];
  const normalizedProjectId = String(projectId || "").trim();
  const filteredTotals = totals.filter((item) => {
    if (!normalizedProjectId) return true;
    return String(item?.project_id ?? "") === normalizedProjectId;
  });

  const byProject = new Map();
  filteredTotals.forEach((item) => {
    const projectIdNum = Number(item?.project_id || 0);
    const projectCode = String(item?.project_code || "").trim() || `PRJ-${projectIdNum || "-"}`;
    const key = projectIdNum > 0 ? `id:${projectIdNum}` : `code:${projectCode.toUpperCase()}`;
    const current = byProject.get(key) || {
      project_id: projectIdNum || null,
      project_code: projectCode,
      project_name: String(item?.project_name || "").trim(),
      region: String(item?.region || "").trim(),
      commune: String(item?.commune || "").trim(),
      status: String(item?.status || "").trim(),
      final_pb_total: 0,
      final_clp_total: 0,
      contexts: new Set(),
    };
    current.final_pb_total += Number(item?.pb_total || 0);
    current.final_clp_total += Number(item?.total_clp_reference || 0);
    const activity = String(item?.activity_name || "").trim() || "SIN ACTIVIDAD";
    const location = String(item?.location_name || item?.address || "").trim() || "SIN UBICACION";
    current.contexts.add(`${normalizeStageKey(activity)}|${location.trim().toLowerCase()}`);
    byProject.set(key, current);
  });

  const filteredProjects = (Array.isArray(projects) ? projects : []).filter((project) => {
    if (!normalizedProjectId) return true;
    return String(project?.id ?? "") === normalizedProjectId;
  });

  const projectRows = [];
  const seenKeys = new Set();

  filteredProjects.forEach((project) => {
    const projectIdNum = Number(project?.id || 0);
    const projectCode = String(project?.project_code || "").trim() || `PRJ-${projectIdNum || "-"}`;
    const key = projectIdNum > 0 ? `id:${projectIdNum}` : `code:${projectCode.toUpperCase()}`;
    seenKeys.add(key);
    const finalData = byProject.get(key) || null;
    const finalClp = Number(finalData?.final_clp_total || 0);
    const estimatedClp = projectInitialEstimateClp(project);
    const statusLabel = STATUS_LABEL[String(project?.status || "").trim()] || String(project?.status || "").trim();
    const scope = [String(project?.region || "").trim(), String(project?.commune || "").trim()]
      .filter(Boolean)
      .join(" / ");
    const locationCount = finalData?.contexts instanceof Set ? finalData.contexts.size : 0;
    const floatLabel = [
      String(project?.project_name || project?.building || "Proyecto").trim(),
      scope,
      statusLabel,
      `Act./Ubic.: ${fmtNum(locationCount, 0)}`,
    ]
      .filter(Boolean)
      .join(" | ");
    projectRows.push({
      label: codeOnly(projectCode),
      finalValue: finalClp,
      estimatedValue: estimatedClp,
      floatLabel,
    });
  });

  byProject.forEach((finalData, key) => {
    if (seenKeys.has(key)) return;
    const projectCode = codeOnly(finalData.project_code || "-");
    const scope = [String(finalData.region || "").trim(), String(finalData.commune || "").trim()]
      .filter(Boolean)
      .join(" / ");
    const statusLabel = STATUS_LABEL[String(finalData.status || "").trim()] || String(finalData.status || "").trim();
    const locationCount = finalData.contexts instanceof Set ? finalData.contexts.size : 0;
    const floatLabel = [
      String(finalData.project_name || "Proyecto").trim(),
      scope,
      statusLabel,
      `Act./Ubic.: ${fmtNum(locationCount, 0)}`,
    ]
      .filter(Boolean)
      .join(" | ");
    projectRows.push({
      label: projectCode,
      finalValue: Number(finalData.final_clp_total || 0),
      estimatedValue: 0,
      floatLabel,
    });
  });

  projectRows.sort(
    (a, b) => Math.max(Number(b.finalValue || 0), Number(b.estimatedValue || 0))
      - Math.max(Number(a.finalValue || 0), Number(a.estimatedValue || 0))
  );

  const totalFinalClp = projectRows.reduce((sum, item) => sum + Number(item.finalValue || 0), 0);
  const totalEstimatedClp = projectRows.reduce((sum, item) => sum + Number(item.estimatedValue || 0), 0);
  const totalDeltaClp = totalFinalClp - totalEstimatedClp;
  const totalBox = $("report-finalwork-total");
  if (totalBox) {
    totalBox.innerHTML = `
      <div class="report-total-compare-grid">
        <span><strong>Obra Final:</strong> ${esc(fmtCurrencyClp(totalFinalClp))}</span>
        <span><strong>Estimación Inicial:</strong> ${esc(fmtCurrencyClp(totalEstimatedClp))}</span>
        <span><strong>Desviación:</strong> ${esc(`${totalDeltaClp >= 0 ? "+" : ""}${fmtCurrencyClp(totalDeltaClp)}`)}</span>
      </div>
      <span class="value">${esc(fmtNum(projectRows.length, 0))} proyectos</span>
    `;
    totalBox.title = "Comparación CLP: Obra Final vs Estimación Inicial";
  }

  renderProjectComparisonVerticalBars("report-finalwork-bars", projectRows.slice(0, 18), {
    labelMaxLen: 10,
  });
}

function progressBandClass(value) {
  const pct = Number(value);
  if (!Number.isFinite(pct) || pct <= 0) return "progress-none";
  if (pct < 25) return "progress-low";
  if (pct < 50) return "progress-midlow";
  if (pct < 75) return "progress-mid";
  if (pct < 100) return "progress-high";
  if (pct <= 100.0001) return "progress-complete";
  return "progress-over";
}

function progressCellHtml(value) {
  if (value === null || value === undefined || value === "") {
    return '<td class="progress-cell progress-na">No Aplica</td>';
  }
  const pct = Number(value);
  if (!Number.isFinite(pct)) {
    return '<td class="progress-cell progress-na">No Aplica</td>';
  }
  return `<td class="progress-cell ${progressBandClass(pct)}">${fmtNum(pct, 0)}%</td>`;
}

function renderProjectStageMatrix(
  matrixData,
  { headId = "stage-project-stage-head", tbodyId = "stage-project-stage-tbody" } = {}
) {
  const head = $(headId);
  const tbody = $(tbodyId);
  if (!head || !tbody) return;

  const columns = Array.isArray(matrixData?.columns) ? matrixData.columns : [];
  const rows = Array.isArray(matrixData?.project_rows) ? matrixData.project_rows : [];

  const headCells = ['<th class="cell-code">ID Propia</th>', '<th>Proyecto</th>', '<th>Supervisor Zener</th>'];
  columns.forEach((stageName) => {
    headCells.push(`<th>${esc(stageName)}</th>`);
  });
  head.innerHTML = `<tr>${headCells.join("")}</tr>`;

  if (!rows.length) {
    tbody.innerHTML = rowEmpty(columns.length + 3, "Sin datos de avance por proyecto");
    return;
  }

  tbody.innerHTML = rows
    .map((r) => {
      const label = r.project_name || r.building || "Proyecto";
      const customId = r.custom_id || "-";
      const supervisor = String(r.supervisor_zener || "").trim() || "-";
      const stageValues = r.stage_values || {};
      const stageCells = columns
        .map((stageName) => progressCellHtml(stageValues[stageName]))
        .join("");
      return `
        <tr>
          <td class="cell-code"><span class="code-txt">${esc(customId)}</span></td>
          <td>${esc(label)}</td>
          <td>${esc(supervisor)}</td>
          ${stageCells}
        </tr>
      `;
    })
    .join("");
}

function mondayLaneKey(columns, stageValues) {
  const values = (Array.isArray(columns) ? columns : [])
    .map((stageName) => stageValues?.[stageName])
    .filter((value) => value !== null && value !== undefined && Number.isFinite(Number(value)))
    .map((value) => Number(value));
  if (!values.length) return "pending";
  const nonZero = values.filter((value) => value > 0);
  if (!nonZero.length) return "pending";
  if (values.every((value) => value >= 100)) return "done";
  const avg = values.reduce((sum, value) => sum + value, 0) / values.length;
  if (values.some((value) => value > 100) || avg < 35) return "risk";
  return "progress";
}

function mondayStageTone(pct) {
  const num = Number(pct);
  if (!Number.isFinite(num) || num <= 0) return "none";
  if (num > 100) return "over";
  if (num >= 100) return "complete";
  if (num >= 75) return "high";
  if (num >= 40) return "mid";
  return "low";
}

function mondayProjectKey(row) {
  return String(row?.project_id ?? row?.id ?? row?.project_code ?? "").trim();
}

function mondayNormalizeText(value) {
  return String(value ?? "").trim().toLowerCase();
}

function mondayPassesSearch(row, search) {
  if (!search) return true;
  const tokens = [
    row?.project_code,
    row?.custom_id,
    row?.project_name,
    row?.project_label,
    row?.supervisor_zener,
    row?.building,
    row?.region,
    row?.commune,
  ]
    .map(mondayNormalizeText)
    .filter(Boolean);
  return tokens.some((text) => text.includes(search));
}

function mondayClearDropTargets() {
  document.querySelectorAll("#monday-board .monday-cards.drop-target").forEach((el) => {
    el.classList.remove("drop-target");
  });
}

function mondayHandleDragStart(event) {
  const card = event.target.closest(".monday-card[draggable='true']");
  if (!card) return;
  const projectKey = String(card.dataset.projectKey || "").trim();
  if (!projectKey) return;
  state.monday.draggingProjectKey = projectKey;
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", projectKey);
  }
  card.classList.add("dragging");
}

function mondayHandleDragOver(event) {
  const lane = event.target.closest(".monday-cards[data-lane]");
  if (!lane || !state.monday.draggingProjectKey) return;
  event.preventDefault();
  if (event.dataTransfer) {
    event.dataTransfer.dropEffect = "move";
  }
  mondayClearDropTargets();
  lane.classList.add("drop-target");
}

function mondayHandleDragLeave(event) {
  const lane = event.target.closest(".monday-cards[data-lane]");
  if (!lane) return;
  if (lane.contains(event.relatedTarget)) return;
  lane.classList.remove("drop-target");
}

function mondayHandleDrop(event) {
  const lane = event.target.closest(".monday-cards[data-lane]");
  if (!lane) return;
  event.preventDefault();
  const targetLane = String(lane.dataset.lane || "").trim();
  const projectKey = String(
    state.monday.draggingProjectKey
      || event.dataTransfer?.getData("text/plain")
      || ""
  ).trim();
  mondayClearDropTargets();
  if (!targetLane || !projectKey) return;
  const columns = Array.isArray(state.monday.matrixData?.columns) ? state.monday.matrixData.columns : [];
  const rows = Array.isArray(state.monday.matrixData?.project_rows) ? state.monday.matrixData.project_rows : [];
  const sourceRow = rows.find((row) => mondayProjectKey(row) === projectKey);
  const calculatedLane = sourceRow ? mondayLaneKey(columns, sourceRow.stage_values || {}) : "";
  if (calculatedLane && targetLane === calculatedLane) {
    delete state.monday.manualLaneByProject[projectKey];
  } else {
    state.monday.manualLaneByProject[projectKey] = targetLane;
  }
  state.monday.draggingProjectKey = "";
  renderMondayBoard(state.monday.matrixData || {});
  setStatus(`Proyecto movido a ${MONDAY_LANE_LABEL[targetLane] || targetLane}`);
  saveMondayLayout().catch((error) => {
    setStatus(`No se pudo guardar layout Monday: ${error.message}`, true);
  });
}

function mondayHandleDragEnd() {
  state.monday.draggingProjectKey = "";
  mondayClearDropTargets();
  document.querySelectorAll("#monday-board .monday-card.dragging").forEach((card) => {
    card.classList.remove("dragging");
  });
}

function renderMondayBoard(matrixData) {
  const box = $("monday-board");
  if (!box) return;
  const payload = matrixData || state.monday.matrixData || {};
  const columns = Array.isArray(payload?.columns) ? payload.columns : [];
  const rawRows = Array.isArray(payload?.project_rows) ? payload.project_rows : [];
  if (!rawRows.length || !columns.length) {
    box.innerHTML = '<div class="vbar-empty">Sin datos de avance para el filtro seleccionado</div>';
    return;
  }

  const normalizedSearch = mondayNormalizeText(state.monday.search || "");
  const laneFilter = String(state.monday.laneFilter || "").trim();
  const rows = rawRows.filter((row) => mondayPassesSearch(row, normalizedSearch));
  const visibleLanes = laneFilter
    ? MONDAY_LANES.filter((lane) => lane.key === laneFilter)
    : MONDAY_LANES.slice();
  if (!rows.length || !visibleLanes.length) {
    box.innerHTML = '<div class="vbar-empty">No hay proyectos para el filtro seleccionado</div>';
    return;
  }

  const laneMap = {
    risk: [],
    progress: [],
    done: [],
    pending: [],
  };

  rows.forEach((row) => {
    const projectKey = mondayProjectKey(row);
    if (!projectKey) return;
    const stageValues = row.stage_values || {};
    const calculatedLane = mondayLaneKey(columns, stageValues);
    const manualLane = state.monday.manualLaneByProject[projectKey];
    const laneKey = MONDAY_LANE_LABEL[manualLane] ? manualLane : calculatedLane;
    laneMap[laneKey].push({
      ...row,
      __project_key: projectKey,
      __lane_key: laneKey,
      __calculated_lane: calculatedLane,
      __is_manual_lane: laneKey !== calculatedLane,
    });
  });

  box.innerHTML = `
    <div class="monday-lanes">
      ${visibleLanes
        .map((lane) => {
          const cards = laneMap[lane.key] || [];
          return `
            <section class="monday-lane ${lane.key}">
              <div class="monday-lane-head">
                <h3>${esc(lane.title)}</h3>
                <span class="count">${fmtNum(cards.length, 0)}</span>
              </div>
              <div class="monday-cards" data-lane="${esc(lane.key)}">
                ${
  cards.length
    ? cards
      .map((row) => {
        const code = codeOnly(row.project_code || `PRJ-${row.project_id || "-"}`);
        const label = row.project_label || row.project_name || row.building || "Proyecto";
        const totalPct = Number(row.completion_pct_total);
        const totalText = Number.isFinite(totalPct) ? `${fmtNum(totalPct, 0)}%` : "N/A";
        const manualTag = row.__is_manual_lane
          ? `<span class="monday-manual-tag" title="Reubicación manual en tablero">Manual</span>`
          : "";
        const stageRows = columns
          .map((stageName) => {
            const value = row.stage_values?.[stageName];
            if (value === null || value === undefined || value === "") {
              return `
                <div class="monday-stage na">
                  <span class="stage-name" title="${esc(stageName)}">${esc(shortLabel(stageName, 18))}</span>
                  <span class="stage-track na"></span>
                  <span class="stage-pct">N/A</span>
                </div>
              `;
            }
            const pct = Number(value);
            const safePct = Number.isFinite(pct) ? pct : 0;
            const width = Math.max(0, Math.min(100, safePct));
            const tone = mondayStageTone(safePct);
            return `
              <div class="monday-stage ${tone}">
                <span class="stage-name" title="${esc(stageName)}">${esc(shortLabel(stageName, 18))}</span>
                <span class="stage-track"><span class="stage-fill ${tone}" style="width:${width}%;"></span></span>
                <span class="stage-pct">${esc(`${fmtNum(safePct, 0)}%`)}</span>
              </div>
            `;
          })
          .join("");
        return `
          <article
            class="monday-card"
            draggable="true"
            data-project-key="${esc(row.__project_key)}"
            data-lane="${esc(row.__lane_key)}"
          >
            <div class="monday-card-head">
              <div class="project-code-wrap">
                <div class="project-code">${esc(code)}</div>
                ${manualTag}
              </div>
              <div class="project-total">${esc(totalText)}</div>
            </div>
            <div class="project-name" title="${esc(label)}">${esc(shortLabel(label, 34))}</div>
            <div class="monday-stage-list">${stageRows}</div>
          </article>
        `;
      })
      .join("")
    : '<div class="monday-empty">Sin proyectos en esta columna</div>'
}
              </div>
            </section>
          `;
        })
        .join("")}
    </div>
  `;
}

function renderMaterialsReport(rows) {
  const tbody = $("report-materials-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(4, "Sin consumo en el periodo");
    return;
  }

  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td class="cell-code" title="${esc(codeWithDescription(r.cod || r.material_code || "-", r.uo || r.description || ""))}"><span class="code-txt">${esc(codeOnly(r.cod || r.material_code || "-"))}</span></td>
        <td>${esc(r.uo || r.description || "-")}</td>
        <td>${esc(r.um || r.unit || "-")}</td>
        <td>${fmtNum(r.qty_used || r.qty_out, 2)}</td>
      </tr>
    `
    )
    .join("");
}

function renderDailyProgressByActivity(rows) {
  const tbody = $("report-daily-activity-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(4, "Sin planificaciones o avances por etapa para el periodo");
    return;
  }
  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td>${esc(r.stage_name || "-")}</td>
        <td>${fmtNum(r.planned_qty, 3)}</td>
        <td>${fmtNum(r.actual_qty, 3)}</td>
        <td>${fmtNum(r.completion_pct, 2)}%</td>
      </tr>
    `
    )
    .join("");
}

function renderDailyProgressByDay(rows) {
  const tbody = $("report-daily-detail-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(7, "Sin avances diarios por etapa para el periodo");
    return;
  }
  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td>${esc(r.activity_date || "-")}</td>
        <td>${esc(r.stage_name || "-")}</td>
        <td>${fmtNum(r.daily_qty, 3)}</td>
        <td>${fmtNum(r.cumulative_qty, 3)}</td>
        <td>${fmtNum(r.planned_qty, 3)}</td>
        <td>${fmtNum(r.daily_completion_pct, 2)}%</td>
        <td>${fmtNum(r.cumulative_completion_pct, 2)}%</td>
      </tr>
    `
    )
    .join("");
}

function renderStages(rows) {
  const tbody = $("stages-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(4, "Sin etapas configuradas");
    return;
  }
  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td>${fmtNum(r.id, 0)}</td>
        <td>${esc(r.stage_name)}</td>
        <td>${fmtNum(r.sort_order, 0)}</td>
        <td>
          <div class="table-action-group">
            <button type="button" class="secondary table-action stage-edit-btn" data-id="${r.id}">Editar</button>
            <button type="button" class="secondary table-action stage-delete-btn" data-id="${r.id}">Eliminar</button>
          </div>
        </td>
      </tr>
    `
    )
    .join("");
}

function renderCrews(rows) {
  const tbody = $("crews-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(5, "Sin cuadrillas registradas");
    return;
  }
  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td>${fmtNum(r.id, 0)}</td>
        <td>${esc(r.crew_name)}</td>
        <td>${esc(r.specialty || "-")}</td>
        <td>${esc(r.responsible || "-")}</td>
        <td>${esc(r.phone || "-")}</td>
      </tr>
    `
    )
    .join("");
}

function renderWorkTariffs(rows) {
  const tbody = $("work-tariffs-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(4, "Sin tarifas configuradas");
    return;
  }
  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td>${esc(String(r.work_name || "-").toUpperCase())}</td>
        <td>${esc(r.labor_description || "-")}</td>
        <td>${fmtCurrencyClp(r.valparaiso_tariff || 0)}</td>
        <td>${fmtCurrencyClp(r.metropolitana_tariff || 0)}</td>
      </tr>
    `
    )
    .join("");
}

function renderStageMaterialDefaults(rows) {
  const tbody = $("stage-default-materials-tbody");
  if (!tbody) return;
  if (!rows.length) {
    tbody.innerHTML = rowEmpty(7, "Sin materiales predefinidos");
    return;
  }
  tbody.innerHTML = rows
    .map(
      (r) => `
      <tr>
        <td>${esc(r.stage_name || "-")}</td>
        <td class="cell-code" title="${esc(codeWithDescription(r.material_code || r.cod || "-", r.material_description || r.uo || ""))}"><span class="code-txt">${esc(codeOnly(r.material_code || r.cod || "-"))}</span></td>
        <td>${esc(r.material_description || r.uo || "-")}</td>
        <td>${esc(r.material_unit || r.um || "-")}</td>
        <td>${fmtNum(r.default_qty, 3)}</td>
        <td>${esc(r.notes || "-")}</td>
        <td><button type="button" class="secondary table-action stage-default-material-edit-btn" data-id="${r.id}">Editar</button></td>
      </tr>
    `
    )
    .join("");
}

function renderStageLaborDefaults(rows) {
  const tbody = $("stage-default-labor-tbody");
  const stageSelect = $("stage-default-labor-stage");
  const detailTitle = $("stage-default-labor-detail-title");
  if (!tbody) return;
  const selectedStage = normalizeStageName(stageSelect?.value || "");
  if (detailTitle) {
    detailTitle.textContent = selectedStage || "Selecciona una etapa";
  }
  if (!selectedStage) {
    tbody.innerHTML = rowEmpty(7, "Selecciona una etapa para ver su detalle MO");
    return;
  }
  const filteredRows = rows.filter((r) => normalizeStageName(r.stage_name || r.stage || "") === selectedStage);
  if (!filteredRows.length) {
    tbody.innerHTML = rowEmpty(7, "Sin MO predefinida para esta etapa");
    return;
  }
  tbody.innerHTML = filteredRows
    .map(
      (r) => `
      <tr>
        <td class="cell-code" title="${esc(codeWithDescription(r.mo_code || r.cod || "-", r.mo_description || r.mo || ""))}"><span class="code-txt">${esc(codeOnly(r.mo_code || r.cod || "-"))}</span></td>
        <td>${esc(r.mo_description || r.mo || "-")}</td>
        <td>${esc(r.espec || "-")}</td>
        <td>${fmtNum(r.pb, 3)}</td>
        <td>${fmtNum(r.default_qty, 3)}</td>
        <td>${esc(r.notes || "-")}</td>
        <td><button type="button" class="secondary table-action stage-default-labor-edit-btn" data-id="${r.id}">Editar</button></td>
      </tr>
    `
    )
    .join("");
}

async function loadProjects(search = "") {
  const query = new URLSearchParams();
  if (search) query.set("q", search);
  const path = query.toString() ? `/api/projects?${query.toString()}` : "/api/projects";
  const rows = await api(path);
  state.projects = rows;
  renderProjects(rows);
  setProjectOptions($("activity-project"), { required: true });
  setProjectOptions($("reception-project"), { required: true });
  setProjectOptions($("report-project"), { includeAll: true });
  setProjectOptions($("stage-report-project"), { includeAll: true });
  setSupervisorFilterOptions($("stage-report-supervisor"));
  setProjectOptions($("finalwork-project"));
  editingFinalWorkAddressId = 0;
  const finalWorkProjectId = String($("finalwork-project")?.value || "").trim();
  if (finalWorkProjectId) {
    await loadFinalWorkAddresses(finalWorkProjectId, { loadRows: false });
  } else {
    setFinalWorkAddressOptions([], "");
    resetFinalWorkRows();
  }
  refreshFinalWorkUiState();
}

async function loadMaterials() {
  const rows = await api("/api/materials/master");
  state.materials = rows;
  setMaterialsDatalist();
  syncActivityMaterialRows();
  syncReceptionItemRows();
  updateStageDefaultMaterialMeta();
  renderMaterialsMaster(rows);
}

async function loadMoMaster() {
  const rows = await api("/api/mo/master");
  state.moMaster = rows;
  setMoDatalist();
  syncActivityLaborRows();
  updateStageDefaultLaborMeta();
  setMoMasterFilterOptions(rows);
  renderMoMaster(rows);
}

async function loadWorkTariffs() {
  const rows = await api("/api/work-tariffs");
  state.workTariffs = Array.isArray(rows) ? rows : [];
  setWorkTypeOptions($("project-work-type"));
  renderWorkTariffs(state.workTariffs);
  applyProjectWorkTariffSuggestion({ force: false });
}

async function loadStages() {
  const rows = await api("/api/stages");
  state.stages = rows;
  setStageOptions($("activity-stage"));
  setStageOptions($("project-prediction-stage"), { includeBlank: true, blankLabel: "Todas las etapas" });
  setStageOptions($("reception-prediction-stage"), { includeBlank: true, blankLabel: "Todas las etapas" });
  setFinalWorkActivityOptions($("finalwork-activity"), {
    selected: String($("finalwork-activity")?.value || "").trim(),
  });
  syncProjectPlannedRows();
  renderStages(rows);
}

async function loadCrews() {
  const rows = await api("/api/crews");
  state.crews = rows;
  setCrewOptions($("activity-crew"));
  renderCrews(rows);
}

async function loadActivities() {
  const rows = await api("/api/activities");
  if (
    editingProgressRecordId !== null
    && !rows.some((item) => Number(item.id || 0) === Number(editingProgressRecordId))
  ) {
    editingProgressRecordId = null;
  }
  state.activities = rows;
  renderActivities(rows);
  renderProjectPlannedProgressLog(rows);
}

async function loadReceptions() {
  const rows = await api("/api/materials/receptions");
  state.receptions = rows;
  renderReceptions(rows);
}

async function loadStock() {
  const rows = await api("/api/materials/stock");
  renderStock(rows);
}

async function loadStageDefaults() {
  const payload = await api("/api/stage-defaults");
  const materials = Array.isArray(payload?.materials) ? payload.materials : [];
  const labor = Array.isArray(payload?.labor) ? payload.labor : [];
  state.stageDefaults = { materials, labor };
  renderStageMaterialDefaults(materials);
  renderStageLaborDefaults(labor);
  syncProjectPlannedRows();
}

function buildReportQueryParams({ requireProject = false } = {}) {
  const query = new URLSearchParams();
  const project = $("report-project")?.value || "";
  const from = $("report-from")?.value || "";
  const to = $("report-to")?.value || "";
  if (requireProject && !project) {
    throw new Error("Debes seleccionar un proyecto para exportar el Excel por etapas");
  }
  if (project) query.set("project_id", project);
  if (from) query.set("from", from);
  if (to) query.set("to", to);
  return query;
}

async function loadReport() {
  const query = buildReportQueryParams();
  const reportProjectId = $("report-project")?.value || "";
  const finalWorkQuery = new URLSearchParams();
  if (reportProjectId) finalWorkQuery.set("project_id", reportProjectId);

  const summaryPath = query.toString() ? `/api/reports/summary?${query.toString()}` : "/api/reports/summary";
  const dailyPath = query.toString() ? `/api/reports/daily-progress?${query.toString()}` : "/api/reports/daily-progress";
  const finalWorkPath = finalWorkQuery.toString() ? `/api/reports/final-work?${finalWorkQuery.toString()}` : "/api/reports/final-work";
  const [data, dailyData, projectsData, finalWorkData] = await Promise.all([
    api(summaryPath),
    api(dailyPath),
    api("/api/projects"),
    api(finalWorkPath),
  ]);
  renderKpis(data.kpis || {});
  renderSemaforoGrid(data.kpis || {}, dailyData.summary || {});
  renderProjectClpVerticalBars(projectsData || [], { projectId: reportProjectId });
  renderProjectProductionVerticalBars(projectsData || [], { projectId: reportProjectId });
  renderFinalWorkDashboardBars(finalWorkData || {}, { projectId: reportProjectId, projects: projectsData || [] });
  renderStageProgressBars(dailyData.by_stage || dailyData.by_activity || []);
  renderTopMaterialBars(data.top_materials || []);
  renderDailyTrendBars(data.daily_trend || []);
  renderDailyProgressByActivity(dailyData.by_stage || dailyData.by_activity || []);
}

function buildStageReportQueryParams({ requireProject = false } = {}) {
  const query = new URLSearchParams();
  const project = $("stage-report-project")?.value || "";
  const supervisor = $("stage-report-supervisor")?.value || "";
  const from = $("stage-report-from")?.value || "";
  const to = $("stage-report-to")?.value || "";
  if (requireProject && !project) {
    throw new Error("Debes seleccionar un proyecto para exportar el Excel por etapas");
  }
  if (project) query.set("project_id", project);
  if (supervisor) query.set("supervisor_zener", supervisor);
  if (from) query.set("from", from);
  if (to) query.set("to", to);
  return query;
}

async function loadStageProgressReport() {
  const query = buildStageReportQueryParams();
  const matrixPath = query.toString() ? `/api/reports/stage-progress?${query.toString()}` : "/api/reports/stage-progress";
  const matrixData = await api(matrixPath);
  renderProjectStageMatrix(matrixData || {});
}

function buildMondayScope() {
  return {
    project_id: $("monday-project")?.value || "",
    from: $("monday-from")?.value || "",
    to: $("monday-to")?.value || "",
  };
}

function buildMondayQueryParams(scope = null) {
  const currentScope = scope || buildMondayScope();
  const query = new URLSearchParams();
  if (currentScope.project_id) query.set("project_id", currentScope.project_id);
  if (currentScope.from) query.set("from", currentScope.from);
  if (currentScope.to) query.set("to", currentScope.to);
  return query;
}

function normalizeMondayManualMap(rawMap) {
  const normalized = {};
  if (!rawMap || typeof rawMap !== "object") return normalized;
  Object.entries(rawMap).forEach(([projectKeyRaw, laneKeyRaw]) => {
    const projectKey = String(projectKeyRaw || "").trim();
    const laneKey = String(laneKeyRaw || "").trim();
    if (!projectKey || !MONDAY_LANE_LABEL[laneKey]) return;
    normalized[projectKey] = laneKey;
  });
  return normalized;
}

async function loadMondayLayout(scope = null) {
  const currentScope = scope || buildMondayScope();
  const query = buildMondayQueryParams(currentScope);
  const path = query.toString() ? `/api/monday/layout?${query.toString()}` : "/api/monday/layout";
  const payload = await api(path);
  const manualMap = normalizeMondayManualMap(payload?.manual_lane_by_project);
  state.monday.scope = {
    project_id: String(currentScope.project_id || ""),
    from: String(currentScope.from || ""),
    to: String(currentScope.to || ""),
  };
  state.monday.manualLaneByProject = manualMap;
  return payload || {};
}

async function saveMondayLayout() {
  const scope = state.monday.scope || buildMondayScope();
  const payload = {
    project_id: scope.project_id || "",
    from: scope.from || "",
    to: scope.to || "",
    manual_lane_by_project: normalizeMondayManualMap(state.monday.manualLaneByProject),
  };
  const saved = await api("/api/monday/layout", {
    method: "PUT",
    body: payload,
  });
  state.monday.manualLaneByProject = normalizeMondayManualMap(saved?.manual_lane_by_project);
  return saved || {};
}

async function loadMondayBoard() {
  const scope = buildMondayScope();
  const query = buildMondayQueryParams(scope);
  const path = query.toString() ? `/api/reports/stage-progress?${query.toString()}` : "/api/reports/stage-progress";
  const [matrixData] = await Promise.all([
    api(path),
    loadMondayLayout(scope),
  ]);
  const payload = matrixData || {};
  const rows = Array.isArray(payload?.project_rows) ? payload.project_rows : [];
  const validKeys = new Set(rows.map((row) => mondayProjectKey(row)).filter(Boolean));
  Object.keys(state.monday.manualLaneByProject).forEach((projectKey) => {
    if (!validKeys.has(projectKey)) {
      delete state.monday.manualLaneByProject[projectKey];
    }
  });
  state.monday.matrixData = payload;
  renderMondayBoard(payload);
}

function buildPbCalcQueryParams() {
  const query = new URLSearchParams();
  const project = $("pbcalc-project")?.value || "";
  if (project) query.set("project_id", project);
  return query;
}

async function loadPbCalculatorReport() {
  const query = buildPbCalcQueryParams();
  const path = query.toString() ? `/api/reports/pb-calculator?${query.toString()}` : "/api/reports/pb-calculator";
  const data = await api(path);
  renderPbCalculator(data || {});
}

function buildFinalWorkQueryParams() {
  const query = new URLSearchParams();
  const project = $("finalwork-project")?.value || "";
  if (project) query.set("project_id", project);
  return query;
}

async function loadFinalWorkReport() {
  const query = buildFinalWorkQueryParams();
  if (!query.get("project_id")) {
    renderFinalWorkReport({
      scope: { project_id: null, address_id: null },
      summary: {},
      rows: [],
      project_totals: [],
      project: null,
    });
    return;
  }
  const path = query.toString() ? `/api/reports/final-work?${query.toString()}` : "/api/reports/final-work";
  const data = await api(path);
  renderFinalWorkReport(data || {});
}

async function loadDbStatus() {
  const info = await api("/api/db/status");
  state.dbStatus = info;
  renderDbStatus(info);
}

async function loadAccessPolicy() {
  const payload = await api("/api/policy");
  if (!payload || typeof payload !== "object" || !payload.ok) {
    throw new Error("No se pudo cargar politica de permisos.");
  }

  state.authPolicy = payload;
  applyPolicyToTabs();
  return payload;
}

async function refreshAll() {
  const search = $("project-search")?.value?.trim() || "";
  const firstBatch = [loadDbStatus()];

  if (canViewScope("projects")) firstBatch.push(loadProjects(search));
  if (canViewScope("catalogs")) firstBatch.push(loadWorkTariffs(), loadStages(), loadCrews());
  if (canViewScope("master_materials")) firstBatch.push(loadMaterials());
  if (canViewScope("master_mo")) firstBatch.push(loadMoMaster());
  await Promise.all(firstBatch);

  const secondBatch = [];
  if (canViewScope("materials")) secondBatch.push(loadActivities(), loadReceptions(), loadStock());
  if (secondBatch.length) {
    await Promise.all(secondBatch);
  }

  const reportBatch = [];
  if (canViewScope("stage_progress") && canViewScope("projects") && canViewScope("final_work")) {
    reportBatch.push(loadReport());
  }
  if (canViewScope("stage_progress")) {
    reportBatch.push(loadStageProgressReport());
  }
  if (canViewScope("final_work")) {
    reportBatch.push(loadFinalWorkReport());
  }

  if (reportBatch.length) {
    await Promise.all(reportBatch);
  }
}

function debounce(fn, wait = 350) {
  let timer = null;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => fn(...args), wait);
  };
}

function formDataToObject(form) {
  return Object.fromEntries(new FormData(form).entries());
}

function setupProjectGeoControls() {
  const regionSelect = $("project-region");
  const communeSelect = $("project-commune");
  const customWrap = $("project-commune-custom-wrap");
  const customInput = $("project-commune-custom");
  const cityInput = document.querySelector('input[name="city"]');
  if (!regionSelect || !communeSelect || !customWrap || !customInput || !cityInput) return;

  const updateCityFromCommune = () => {
    const isOther = communeSelect.value === OTHER_COMMUNE_VALUE;
    customWrap.classList.toggle("hidden", !isOther);
    if (isOther) {
      cityInput.value = customInput.value.trim();
    } else {
      customInput.value = "";
      cityInput.value = communeSelect.value || "";
    }
  };

  setRegionOptions(regionSelect);
  setCommuneOptions(regionSelect.value, communeSelect);

  if (regionSelect.dataset.geoReady !== "1") {
    regionSelect.addEventListener("change", () => {
      setCommuneOptions(regionSelect.value, communeSelect);
      updateCityFromCommune();
      applyProjectWorkTariffSuggestion({ force: true });
    });
    communeSelect.addEventListener("change", updateCityFromCommune);
    customInput.addEventListener("input", updateCityFromCommune);
    regionSelect.dataset.geoReady = "1";
  }

  updateCityFromCommune();
  applyProjectWorkTariffSuggestion({ force: false });
}

function normalizeProjectGeoPayload(form, payload) {
  const communeSelect = form.querySelector('select[name="commune"]');
  const regionSelect = form.querySelector('select[name="region"]');
  const customInput = $("project-commune-custom");
  const cityInput = form.querySelector('input[name="city"]');

  payload.region = regionSelect ? regionSelect.value : payload.region;
  if (communeSelect && communeSelect.value === OTHER_COMMUNE_VALUE) {
    payload.commune = (customInput?.value || "").trim();
    payload.city = payload.commune;
  } else {
    payload.commune = communeSelect ? communeSelect.value : payload.commune;
    payload.city = cityInput ? cityInput.value.trim() : payload.city;
  }
}

function updateProjectPbTotalPreview() {
  const form = $("project-form");
  if (!form) return;
  const qtyInput = form.querySelector('input[name="pb_estimated_qty"]');
  const tariffInput = form.querySelector('input[name="pb_tariff_clp"]');
  const totalInput = $("project-pb-total");
  if (qtyInput && tariffInput && totalInput) {
    const qty = Number(qtyInput.value || 0);
    const tariff = Number(tariffInput.value || 0);
    const total = qty * tariff;
    totalInput.value = fmtCurrencyClp(total);
  }
  updateProjectPbTotalsBySpec();
}

function setupCrewSpecialtyControls() {
  const specialtySelect = $("crew-specialty");
  const customWrap = $("crew-specialty-custom-wrap");
  const customInput = $("crew-specialty-custom");
  if (!specialtySelect || !customWrap || !customInput) return;

  const toggleCustom = () => {
    const isOther = specialtySelect.value === OTHER_CREW_SPECIALTY_VALUE;
    customWrap.classList.toggle("hidden", !isOther);
    if (!isOther) {
      customInput.value = "";
    }
  };

  if (specialtySelect.dataset.ready !== "1") {
    specialtySelect.addEventListener("change", toggleCustom);
    specialtySelect.dataset.ready = "1";
  }

  if (!specialtySelect.value) {
    specialtySelect.value = "Lineas";
  }
  toggleCustom();
}

function normalizeCrewPayload(form, payload) {
  const specialtySelect = form.querySelector('select[name="specialty"]');
  const customInput = $("crew-specialty-custom");
  if (!specialtySelect) {
    payload.specialty = "";
    return;
  }
  if (specialtySelect.value === OTHER_CREW_SPECIALTY_VALUE) {
    payload.specialty = (customInput?.value || "").trim();
  } else {
    payload.specialty = specialtySelect.value;
  }
}

function updateProjectFormMode() {
  const title = $("project-form-title");
  const submit = $("project-submit");
  const clear = $("project-clear");
  const isEditing = editingProjectId !== null;
  if (title) title.textContent = isEditing ? "Editar Proyecto" : "Nuevo Proyecto";
  if (submit) submit.textContent = isEditing ? "Actualizar Proyecto" : "Guardar Proyecto";
  if (clear) clear.textContent = isEditing ? "Cancelar Edición" : "Limpiar";
}

function updateActivityFormMode() {
  const title = $("activity-form-title");
  const submit = $("activity-submit");
  const cancel = $("activity-cancel");
  const isEditing = editingActivityId !== null;
  if (title) title.textContent = isEditing ? "Editar Actividad" : "Registro Diario";
  if (submit) submit.textContent = isEditing ? "Actualizar Actividad" : "Guardar Actividad";
  if (cancel) cancel.classList.toggle("hidden", !isEditing);
}

function updateStageFormMode() {
  const title = $("stage-form-title");
  const submit = $("stage-submit");
  const cancel = $("stage-cancel");
  const isEditing = editingStageId !== null;
  if (title) title.textContent = isEditing ? "Editar Etapa" : "Catalogo de Etapas";
  if (submit) submit.textContent = isEditing ? "Guardar cambios" : "Agregar etapa";
  if (cancel) cancel.classList.toggle("hidden", !isEditing);
}

function updateReceptionFormMode() {
  const title = $("reception-form-title");
  const submit = $("reception-submit");
  const cancel = $("reception-cancel");
  const isEditing = editingReceptionDoc !== null;
  if (title) title.textContent = isEditing ? "Editar Recepción de Materiales" : "Recepción de Materiales";
  if (submit) submit.textContent = isEditing ? "Guardar Cambios Recepción" : "Registrar Recepción";
  if (cancel) cancel.classList.toggle("hidden", !isEditing);
}

function resetProjectForm() {
  const form = $("project-form");
  if (!form) return;
  form.reset();
  setWorkTypeOptions(form.querySelector('select[name="work_type"]'));
  form.querySelector('select[name="status"]').value = "PLANIFICADO";
  const clientInput = form.querySelector('input[name="client_name"]');
  if (clientInput) clientInput.value = FIXED_CLIENT_NAME;
  editingProjectId = null;
  editingProgressRecordId = null;
  state.projectPbBySpecCache = {};
  updateProjectFormMode();
  setupProjectGeoControls();
  resetProjectPlannedRows();
  renderProjectPlannedProgressLog([]);
  applyProjectWorkTariffSuggestion({ force: false });
  updateProjectPbTotalPreview();
}

function resetActivityForm({ keepProject = "", keepStage = "", keepCrew = "" } = {}) {
  const form = $("activity-form");
  if (!form) return;
  form.reset();
  form.querySelector('input[name="activity_date"]').value = todayIso();
  form.querySelector('input[name="executed_qty"]').value = "0";
  form.querySelector('input[name="progress_pct"]').value = "0";
  form.querySelector('input[name="hours_worked"]').value = "0";
  if (keepProject) form.querySelector('select[name="project_id"]').value = String(keepProject);
  if (keepStage) form.querySelector('select[name="stage"]').value = String(keepStage);
  form.querySelector('select[name="crew_id"]').value = keepCrew ? String(keepCrew) : "";
  resetActivityMaterialRows();
  resetActivityLaborRows();
  editingActivityId = null;
  updateActivityFormMode();
}

function resetStageForm() {
  const form = $("stage-form");
  if (!form) return;
  form.reset();
  const sortOrder = form.querySelector('input[name="sort_order"]');
  if (sortOrder) sortOrder.value = String(suggestedStageSortOrder());
  editingStageId = null;
  updateStageFormMode();
}

function resetReceptionForm({ keepProject = "" } = {}) {
  const form = $("reception-form");
  if (!form) return;
  form.reset();
  const receptionDate = form.querySelector('input[name="reception_date"]');
  if (receptionDate) {
    receptionDate.value = todayIso();
  }
  if (keepProject) {
    form.querySelector('select[name="project_id"]').value = String(keepProject);
  }
  editingReceptionDoc = null;
  resetReceptionItemRows();
  updateReceptionFormMode();
}

async function startProjectEdit(projectId) {
  const project = state.projects.find((p) => Number(p.id) === Number(projectId));
  const form = $("project-form");
  if (!project || !form) return;

  editingProjectId = Number(project.id);
  editingProgressRecordId = null;
  updateProjectFormMode();

  form.querySelector('input[name="project_name"]').value = project.project_name || "";
  form.querySelector('input[name="custom_id"]').value = project.custom_id || "";
  form.querySelector('input[name="building"]').value = project.building || "";
  form.querySelector('input[name="address"]').value = project.address || "";
  form.querySelector('input[name="city"]').value = project.city || "";
  form.querySelector('input[name="supervisor_zener"]').value = project.supervisor_zener || "";
  const productionInput = form.querySelector('input[name="production_report_clp"]');
  if (productionInput) productionInput.value = String(project.production_report_clp ?? 0);
  const assignedSelect = form.querySelector('select[name="assigned_genoxx"]');
  if (assignedSelect) {
    const rawAssigned = String(project.assigned_genoxx ?? "").trim().toLowerCase();
    const isAssigned = rawAssigned === "1" || rawAssigned === "si" || rawAssigned === "true" || rawAssigned === "yes";
    assignedSelect.value = isAssigned ? "1" : "0";
  }
  form.querySelector('select[name="status"]').value = project.status || "PLANIFICADO";
  setWorkTypeOptions(form.querySelector('select[name="work_type"]'));
  form.querySelector('select[name="work_type"]').value = project.work_type || "";
  const legacyPbQtyInput = form.querySelector('input[name="pb_estimated_qty"]');
  const legacyPbTariffInput = form.querySelector('input[name="pb_tariff_clp"]');
  if (legacyPbQtyInput) legacyPbQtyInput.value = String(project.pb_estimated_qty ?? 0);
  if (legacyPbTariffInput) legacyPbTariffInput.value = String(project.pb_tariff_clp ?? 0);
  const pbDnTariffInput = form.querySelector('input[name="pb_dn_tariff_clp"]');
  const pbDcTariffInput = form.querySelector('input[name="pb_dc_tariff_clp"]');
  const pbFfTariffInput = form.querySelector('input[name="pb_ff_tariff_clp"]');
  const pbDlTariffInput = form.querySelector('input[name="pb_dl_tariff_clp"]');
  if (pbDnTariffInput) pbDnTariffInput.value = String(project.pb_dn_tariff_clp ?? 0);
  if (pbDcTariffInput) pbDcTariffInput.value = String(project.pb_dc_tariff_clp ?? 0);
  if (pbFfTariffInput) pbFfTariffInput.value = String(project.pb_ff_tariff_clp ?? 0);
  if (pbDlTariffInput) pbDlTariffInput.value = String(project.pb_dl_tariff_clp ?? 0);
  form.querySelector('input[name="planned_start"]').value = project.planned_start || "";
  form.querySelector('input[name="planned_end"]').value = project.planned_end || "";

  const regionSelect = $("project-region");
  const communeSelect = $("project-commune");
  const customInput = $("project-commune-custom");
  const region = String(project.region || "");
  const commune = String(project.commune || "");

  if (regionSelect) {
    setRegionOptions(regionSelect);
    regionSelect.value = region;
  }
  if (communeSelect) {
    setCommuneOptions(region, communeSelect);
    const hasCommune = Array.from(communeSelect.options).some((op) => op.value === commune);
    if (commune && hasCommune) {
      communeSelect.value = commune;
      if (customInput) customInput.value = "";
    } else if (commune) {
      communeSelect.value = OTHER_COMMUNE_VALUE;
      if (customInput) customInput.value = commune;
    } else {
      communeSelect.value = "";
      if (customInput) customInput.value = "";
    }
  }

  setupProjectGeoControls();
  applyProjectWorkTariffSuggestion({ force: false });
  updateProjectPbTotalPreview();
  const plannedBox = $("project-planned-rows");
  if (plannedBox) {
    plannedBox.innerHTML = "";
    const plannedRows = await api(`/api/projects/${project.id}/planned-stages`);
    if (Array.isArray(plannedRows) && plannedRows.length) {
      plannedRows.forEach((item) => {
        plannedBox.appendChild(newProjectPlannedRow({
          stage_name: item.stage_name,
          planned_qty: item.planned_qty,
          actual_qty: item.actual_qty,
          completion_pct: item.completion_pct,
        }));
      });
    } else {
      plannedBox.appendChild(newProjectPlannedRow());
    }
    syncProjectPlannedRows();
  }
  state.projectPbBySpecCache[String(project.id)] = {
    "D-N": Number(project.pb_dn_qty || 0),
    "D-C": Number(project.pb_dc_qty || 0),
    "F-F": Number(project.pb_ff_qty || 0),
    "D-L": Number(project.pb_dl_qty || 0),
  };
  await refreshProjectPbBySpecFromFinalWork(project.id);
  updateProjectPbTotalsBySpec();
  renderProjectPlannedProgressLog();
  setTab("projects");
  setStatus(`Editando proyecto ${project.project_code}`);
}

function startActivityEdit(activityId) {
  const activity = state.activities.find((a) => Number(a.id) === Number(activityId));
  const form = $("activity-form");
  if (!activity || !form) return;

  editingActivityId = Number(activity.id);
  updateActivityFormMode();

  form.querySelector('select[name="project_id"]').value = String(activity.project_id || "");
  form.querySelector('input[name="activity_date"]').value = activity.activity_date || "";
  form.querySelector('select[name="stage"]').value = activity.stage || "";
  form.querySelector('select[name="crew_id"]').value = activity.crew_id ? String(activity.crew_id) : "";
  form.querySelector('input[name="zone"]').value = activity.zone || "";
  form.querySelector('input[name="progress_pct"]').value = String(activity.progress_pct ?? 0);
  form.querySelector('input[name="hours_worked"]').value = String(activity.hours_worked ?? 0);
  form.querySelector('input[name="executed_qty"]').value = String(activity.executed_qty ?? 0);
  form.querySelector('input[name="description"]').value = activity.description || "";
  form.querySelector('textarea[name="notes"]').value = activity.notes || "";

  const matsBox = $("activity-material-rows");
  if (matsBox) {
    matsBox.innerHTML = "";
    const mats = Array.isArray(activity.materials) ? activity.materials : [];
    if (mats.length) {
      mats.forEach((m) => matsBox.appendChild(newActivityMaterialRow({
        material_code: m.material_code,
        quantity: m.quantity,
        notes: m.notes,
      })));
    } else {
      matsBox.appendChild(newActivityMaterialRow());
    }
  }

  const laborBox = $("activity-labor-rows");
  if (laborBox) {
    laborBox.innerHTML = "";
    const labor = Array.isArray(activity.labor_items) ? activity.labor_items : [];
    if (labor.length) {
      labor.forEach((item) => laborBox.appendChild(newActivityLaborRow({
        mo_code: item.mo_code,
        quantity: item.quantity,
        notes: item.notes,
      })));
    } else {
      laborBox.appendChild(newActivityLaborRow());
    }
  }

  syncActivityMaterialRows();
  syncActivityLaborRows();
  setTab("activities");
  setStatus(`Editando actividad #${activity.id}`);
}

function startStageEdit(stageId) {
  const stage = state.stages.find((s) => Number(s.id) === Number(stageId));
  const form = $("stage-form");
  if (!stage || !form) return;
  editingStageId = Number(stage.id);
  updateStageFormMode();
  form.querySelector('input[name="stage_name"]').value = stage.stage_name || "";
  form.querySelector('input[name="sort_order"]').value = String(stage.sort_order ?? 100);
  setTab("catalogs");
  setStatus(`Editando etapa: ${stage.stage_name}`);
}

function startReceptionEdit(projectId, receptionDate, reference) {
  const groups = groupReceptionDocuments(state.receptions);
  const target = groups.find(
    (g) => Number(g.project_id) === Number(projectId)
      && String(g.reception_date || "") === String(receptionDate || "")
      && String(g.reference || "") === String(reference || "")
  );
  const form = $("reception-form");
  if (!target || !form) return;

  editingReceptionDoc = {
    project_id: Number(target.project_id || 0),
    reception_date: String(target.reception_date || ""),
    reference: String(target.reference || ""),
  };
  updateReceptionFormMode();

  form.querySelector('select[name="project_id"]').value = String(target.project_id || "");
  form.querySelector('input[name="reception_date"]').value = target.reception_date || "";
  form.querySelector('input[name="reference"]').value = target.reference || "";
  form.querySelector('input[name="notes"]').value = target.notes || "";

  const box = $("reception-item-rows");
  if (box) {
    box.innerHTML = "";
    const items = Array.isArray(target.items) ? target.items : [];
    if (items.length) {
      items.forEach((item) => {
        box.appendChild(newReceptionItemRow({
          material_code: item.material_code,
          quantity: item.quantity,
          notes: item.notes,
        }));
      });
    } else {
      box.appendChild(newReceptionItemRow());
    }
  }
  syncReceptionItemRows();

  setTab("materials");
  setStatus(`Editando recepción ${target.reference}`);
}

function bindEvents() {
  document.querySelectorAll(".tab").forEach((tab) => {
    tab.addEventListener("click", () => {
      try {
        setTab(tab.dataset.view);
      } catch (error) {
        setStatus(error.message, true);
      }
    });
  });

  $("projects-tbody")?.addEventListener("click", (event) => {
    const btn = event.target.closest(".project-edit-btn");
    if (!btn) return;
    const projectId = Number(btn.dataset.id || 0);
    if (projectId <= 0) return;
    startProjectEdit(projectId).catch((error) => setStatus(error.message, true));
  });

  const handleActivityRecordAction = async (event) => {
    const editBtn = event.target.closest(".activity-progress-edit-btn");
    const saveBtn = event.target.closest(".activity-progress-save-btn");
    const cancelBtn = event.target.closest(".activity-progress-cancel-btn");
    const deleteBtn = event.target.closest(".activity-progress-delete-btn");
    if (!editBtn && !saveBtn && !cancelBtn && !deleteBtn) return;
    const activityId = Number((editBtn || saveBtn || cancelBtn || deleteBtn)?.dataset.id || 0);
    if (activityId <= 0) return;
    try {
      const search = $("project-search")?.value?.trim() || "";
      if (editBtn) {
        setEditingProgressRecord(activityId);
        setStatus(`Editando registro de avance #${activityId}`);
        return;
      }
      if (cancelBtn) {
        setEditingProgressRecord(null);
        setStatus("Edición de avance cancelada");
        return;
      }
      if (saveBtn) {
        const row = event.target.closest("tr");
        const payload = await saveProgressRecord(activityId, row);
        setEditingProgressRecord(null);
        await Promise.all([loadActivities(), loadReport(), loadStageProgressReport(), loadProjects(search)]);
        setStatus(`Registro de avance actualizado (${payload.activity_date})`);
        return;
      }
      const removed = await deleteProgressRecord(activityId);
      if (!removed) return;
      if (Number(editingProgressRecordId || 0) === activityId) {
        setEditingProgressRecord(null);
      }
      await Promise.all([loadActivities(), loadReport(), loadStageProgressReport(), loadProjects(search)]);
      setStatus(`Registro de avance #${activityId} eliminado`);
    } catch (error) {
      setStatus(error.message, true);
    }
  };

  $("activities-tbody")?.addEventListener("click", handleActivityRecordAction);
  $("project-planned-log-tbody")?.addEventListener("click", handleActivityRecordAction);

  $("receptions-tbody")?.addEventListener("click", (event) => {
    const btn = event.target.closest(".reception-edit-btn");
    if (!btn) return;
    const projectId = Number(btn.dataset.projectId || 0);
    const receptionDate = String(btn.dataset.receptionDate || "");
    const reference = String(btn.dataset.reference || "");
    if (projectId <= 0 || !receptionDate || !reference) return;
    startReceptionEdit(projectId, receptionDate, reference);
  });

  $("stages-tbody")?.addEventListener("click", async (event) => {
    const editBtn = event.target.closest(".stage-edit-btn");
    const deleteBtn = event.target.closest(".stage-delete-btn");
    if (!editBtn && !deleteBtn) return;
    const stageId = Number((editBtn || deleteBtn)?.dataset.id || 0);
    if (stageId <= 0) return;
    if (editBtn) {
      startStageEdit(stageId);
      return;
    }
    try {
      const removed = await deleteStage(stageId);
      if (!removed) return;
      if (Number(editingStageId || 0) === stageId) {
        resetStageForm();
      }
      await loadStages();
      if (canViewScope("materials")) {
        await loadStageDefaults();
      }
      setStatus("Etapa eliminada");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("stage-default-materials-tbody")?.addEventListener("click", (event) => {
    const btn = event.target.closest(".stage-default-material-edit-btn");
    if (!btn) return;
    const defaultId = Number(btn.dataset.id || 0);
    if (defaultId <= 0) return;
    startStageMaterialDefaultEdit(defaultId);
  });

  $("stage-default-labor-tbody")?.addEventListener("click", (event) => {
    const btn = event.target.closest(".stage-default-labor-edit-btn");
    if (!btn) return;
    const defaultId = Number(btn.dataset.id || 0);
    if (defaultId <= 0) return;
    startStageLaborDefaultEdit(defaultId);
  });

  const projectForm = $("project-form");
  projectForm?.querySelector('input[name="pb_estimated_qty"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_tariff_clp"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_dn_qty"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_dn_tariff_clp"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_dc_qty"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_dc_tariff_clp"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_ff_qty"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_ff_tariff_clp"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_dl_qty"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('input[name="pb_dl_tariff_clp"]')?.addEventListener("input", updateProjectPbTotalPreview);
  projectForm?.querySelector('select[name="work_type"]')?.addEventListener("change", () => {
    applyProjectWorkTariffSuggestion({ force: true });
  });

  $("project-planned-add")?.addEventListener("click", () => {
    const box = $("project-planned-rows");
    if (!box) return;
    const row = newProjectPlannedRow();
    box.appendChild(row);
    updateProjectPlannedRowMeta(row);
  });

  $("project-planned-suggest")?.addEventListener("click", async () => {
    try {
      await suggestProjectPlannedStages();
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("project-planned-rows")?.addEventListener("click", async (event) => {
    const row = event.target.closest(".planned-activity-row");
    if (!row) return;
    const box = $("project-planned-rows");
    if (!box) return;
    const saveBtn = event.target.closest(".planned-real-save");
    if (saveBtn) {
      try {
        saveBtn.disabled = true;
        const saved = await registerPlannedRowProgress(row);
        const search = $("project-search")?.value?.trim() || "";
        await Promise.all([loadActivities(), loadReport(), loadStageProgressReport(), loadProjects(search)]);
        setStatus(`Avance real registrado en ${saved.stageName || "etapa"} (${fmtNum(saved.qty, 3)})`);
      } catch (error) {
        setStatus(error.message, true);
      } finally {
        syncProjectPlannedRows();
      }
      return;
    }
    const moveUpBtn = event.target.closest(".planned-move-up");
    if (moveUpBtn) {
      const prev = row.previousElementSibling;
      if (prev) {
        box.insertBefore(row, prev);
      }
      return;
    }
    const moveDownBtn = event.target.closest(".planned-move-down");
    if (moveDownBtn) {
      const next = row.nextElementSibling;
      if (next) {
        box.insertBefore(next, row);
      }
      return;
    }
    const removeBtn = event.target.closest(".planned-remove");
    if (!removeBtn) return;
    row.remove();
    if (!box.querySelector(".planned-activity-row")) {
      box.appendChild(newProjectPlannedRow());
    }
    syncProjectPlannedRows();
  });

  $("project-planned-rows")?.addEventListener("change", (event) => {
    const row = event.target.closest(".planned-activity-row");
    if (!row) return;
    if (
      event.target.classList.contains("planned-stage")
      || event.target.classList.contains("planned-qty")
    ) {
      updateProjectPlannedRowMeta(row);
    }
  });

  $("project-planned-rows")?.addEventListener("input", (event) => {
    const row = event.target.closest(".planned-activity-row");
    if (!row) return;
    if (
      event.target.classList.contains("planned-stage")
      || event.target.classList.contains("planned-qty")
    ) {
      updateProjectPlannedRowMeta(row);
    }
  });

  $("finalwork-row-add")?.addEventListener("click", () => {
    const box = $("finalwork-form-rows");
    if (!box) return;
    box.appendChild(newFinalWorkMoRow());
    syncFinalWorkRows();
  });

  $("finalwork-row-clear")?.addEventListener("click", () => {
    resetFinalWorkRows();
  });

  $("finalwork-row-suggest")?.addEventListener("click", async () => {
    try {
      await suggestFinalWorkMoRows({ auto: false });
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-form-rows")?.addEventListener("click", (event) => {
    const box = $("finalwork-form-rows");
    const row = event.target.closest(".finalwork-mo-row");
    if (!box || !row) return;

    const saveBtn = event.target.closest(".finalwork-mo-save");
    if (saveBtn) {
      saveFinalWorkDraft({
        statusMessage: "Línea MO guardada",
        refreshReport: true,
      }).catch((error) => setStatus(error.message, true));
      return;
    }

    const removeBtn = event.target.closest(".finalwork-mo-remove");
    if (!removeBtn) return;
    const ok = window.confirm("¿Eliminar esta línea MO de la actividad/ubicación?");
    if (!ok) return;
    row.remove();
    if (!box.querySelector(".finalwork-mo-row")) {
      box.appendChild(newFinalWorkMoRow());
    }
    syncFinalWorkRows();
    setStatus("Línea quitada del borrador. Presiona \"Guardar Registro Completo\" para confirmar.");
  });

  $("finalwork-form-rows")?.addEventListener("change", (event) => {
    const row = event.target.closest(".finalwork-mo-row");
    if (!row) return;
    if (
      event.target.classList.contains("finalwork-mo-code")
      || event.target.classList.contains("finalwork-mo-qty")
    ) {
      updateFinalWorkMoRowMeta(row);
    }
  });

  $("finalwork-form-rows")?.addEventListener("input", (event) => {
    const row = event.target.closest(".finalwork-mo-row");
    if (!row) return;
    if (
      event.target.classList.contains("finalwork-mo-code")
      || event.target.classList.contains("finalwork-mo-qty")
    ) {
      updateFinalWorkMoRowMeta(row);
    }
  });

  $("activity-material-add")?.addEventListener("click", () => {
    const box = $("activity-material-rows");
    if (!box) return;
    box.appendChild(newActivityMaterialRow());
  });

  $("activity-material-rows")?.addEventListener("click", (event) => {
    const btn = event.target.closest(".activity-mat-remove");
    if (!btn) return;
    const box = $("activity-material-rows");
    const row = event.target.closest(".activity-mat-row");
    if (!box || !row) return;
    row.remove();
    if (!box.querySelector(".activity-mat-row")) {
      box.appendChild(newActivityMaterialRow());
    }
  });

  $("activity-material-rows")?.addEventListener("change", (event) => {
    const row = event.target.closest(".activity-mat-row");
    if (!row) return;
    if (event.target.classList.contains("activity-mat-code")) {
      updateActivityMaterialRowUo(row);
    }
  });

  $("activity-material-rows")?.addEventListener("input", (event) => {
    const row = event.target.closest(".activity-mat-row");
    if (!row) return;
    if (event.target.classList.contains("activity-mat-code")) {
      updateActivityMaterialRowUo(row);
    }
  });

  $("activity-labor-add")?.addEventListener("click", () => {
    const box = $("activity-labor-rows");
    if (!box) return;
    box.appendChild(newActivityLaborRow());
  });

  $("activity-labor-rows")?.addEventListener("click", (event) => {
    const btn = event.target.closest(".activity-labor-remove");
    if (!btn) return;
    const box = $("activity-labor-rows");
    const row = event.target.closest(".activity-labor-row");
    if (!box || !row) return;
    row.remove();
    if (!box.querySelector(".activity-labor-row")) {
      box.appendChild(newActivityLaborRow());
    }
  });

  $("activity-labor-rows")?.addEventListener("input", (event) => {
    const row = event.target.closest(".activity-labor-row");
    if (!row) return;
    if (
      event.target.classList.contains("activity-labor-code")
      || event.target.classList.contains("activity-labor-qty")
    ) {
      updateActivityLaborRowTotals(row);
    }
  });

  $("reception-item-add")?.addEventListener("click", () => {
    const box = $("reception-item-rows");
    if (!box) return;
    box.appendChild(newReceptionItemRow());
  });

  $("reception-item-suggest")?.addEventListener("click", async () => {
    try {
      await suggestReceptionMaterials();
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("reception-item-rows")?.addEventListener("click", (event) => {
    const btn = event.target.closest(".reception-item-remove");
    if (!btn) return;
    const box = $("reception-item-rows");
    const row = event.target.closest(".reception-item-row");
    if (!box || !row) return;
    row.remove();
    if (!box.querySelector(".reception-item-row")) {
      box.appendChild(newReceptionItemRow());
    }
  });

  $("reception-item-rows")?.addEventListener("change", (event) => {
    const row = event.target.closest(".reception-item-row");
    if (!row) return;
    if (event.target.classList.contains("reception-item-code")) {
      updateReceptionItemRowUo(row);
    }
  });

  $("reception-item-rows")?.addEventListener("input", (event) => {
    const row = event.target.closest(".reception-item-row");
    if (!row) return;
    if (event.target.classList.contains("reception-item-code")) {
      updateReceptionItemRowUo(row);
    }
  });

  $("project-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    try {
      applyProjectWorkTariffSuggestion({ force: false });
      const payload = formDataToObject(form);
      normalizeProjectGeoPayload(form, payload);
      payload.assigned_genoxx = Number(payload.assigned_genoxx || 0) ? 1 : 0;
      payload.production_report_clp = Number(payload.production_report_clp || 0);
      payload.pb_estimated_qty = Number(payload.pb_estimated_qty || 0);
      payload.pb_tariff_clp = Number(payload.pb_tariff_clp || 0);
      payload.pb_dn_tariff_clp = Number(payload.pb_dn_tariff_clp || 0);
      payload.pb_dc_tariff_clp = Number(payload.pb_dc_tariff_clp || 0);
      payload.pb_ff_tariff_clp = Number(payload.pb_ff_tariff_clp || 0);
      payload.pb_dl_tariff_clp = Number(payload.pb_dl_tariff_clp || 0);
      const pbBySpec = computeProjectPbQtyBySpec();
      payload.pb_dn_qty = Number(pbBySpec["D-N"] || 0);
      payload.pb_dc_qty = Number(pbBySpec["D-C"] || 0);
      payload.pb_ff_qty = Number(pbBySpec["F-F"] || 0);
      payload.pb_dl_qty = Number(pbBySpec["D-L"] || 0);
      payload.planned_stages = collectProjectPlannedActivities();
      if (!payload.region || !payload.commune) {
        throw new Error("Debes seleccionar region y comuna");
      }
      const editingId = editingProjectId;
      const isEditing = editingId !== null;
      const path = isEditing ? `/api/projects/${editingId}` : "/api/projects";
      const method = isEditing ? "PATCH" : "POST";
      const saved = await api(path, { method, body: payload });
      resetProjectForm();
      setStatus(
        isEditing
          ? `Proyecto actualizado: ${saved.project_code || saved.project_name || `#${editingId}`}`
          : `Proyecto creado: ${saved.project_code}`
      );
      await refreshAll();
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("project-clear")?.addEventListener("click", () => {
    const wasEditing = editingProjectId !== null;
    resetProjectForm();
    setStatus(wasEditing ? "Edición de proyecto cancelada" : "Formulario de proyecto limpiado");
  });

  $("project-open-finalwork")?.addEventListener("click", async () => {
    try {
      setTab("final-work");
      const projectId = Number(editingProjectId || 0);
      const finalWorkProject = $("finalwork-project");
      if (finalWorkProject && projectId > 0) {
        finalWorkProject.value = String(projectId);
        await loadFinalWorkAddresses(projectId, { loadRows: true });
        await loadFinalWorkReport();
      }
      setStatus("Vista Obra Final abierta");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("activity-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    try {
      const payload = formDataToObject(form);
      payload.executed_qty = Number(payload.executed_qty || 0);
      payload.materials = collectActivityMaterials();
      payload.labor_items = collectActivityLaborItems();
      payload.hours_worked = Number(payload.hours_worked || 0);
      const isEditing = editingActivityId !== null;
      const path = isEditing ? `/api/activities/${editingActivityId}` : "/api/activities";
      const method = isEditing ? "PATCH" : "POST";
      const saved = await api(path, { method, body: payload });
      const keepProject = payload.project_id;
      const keepStage = payload.stage;
      const keepCrew = payload.crew_id || "";
      if (isEditing) {
        resetActivityForm();
        setStatus(`Actividad actualizada #${saved.id}`);
      } else {
        resetActivityForm({ keepProject, keepStage, keepCrew });
        setStatus("Actividad diaria registrada");
      }
      await Promise.all([loadActivities(), loadReport(), loadStageProgressReport()]);
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("activity-cancel")?.addEventListener("click", () => {
    const wasEditing = editingActivityId !== null;
    resetActivityForm();
    setStatus(wasEditing ? "Edición de actividad cancelada" : "Formulario de actividad limpiado");
  });

  $("stage-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    try {
      const payload = formDataToObject(form);
      payload.sort_order = Number(payload.sort_order || 100);
      const isEditing = editingStageId !== null;
      const path = isEditing ? `/api/stages/${editingStageId}` : "/api/stages";
      const method = isEditing ? "PATCH" : "POST";
      const saved = await api(path, { method, body: payload });
      resetStageForm();
      await loadStages();
      if (canViewScope("materials")) {
        await loadStageDefaults();
      }
      setStatus(isEditing ? `Etapa actualizada: ${saved.stage_name || payload.stage_name}` : "Etapa agregada");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("stage-cancel")?.addEventListener("click", () => {
    const wasEditing = editingStageId !== null;
    resetStageForm();
    setStatus(wasEditing ? "Edición de etapa cancelada" : "Formulario de etapa limpiado");
  });

  $("stage-default-material-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    try {
      const payload = formDataToObject(form);
      payload.material_code = normalizeMaterialCode(payload.material_code);
      payload.default_qty = Number(payload.default_qty || 0);
      const isEditing = editingStageMaterialDefaultId !== null;
      const path = isEditing
        ? `/api/stage-defaults/materials/${editingStageMaterialDefaultId}`
        : "/api/stage-defaults/materials";
      const method = isEditing ? "PATCH" : "POST";
      const saved = await api(path, { method, body: payload });
      resetStageDefaultMaterialForm({ keepStage: payload.stage_name });
      await loadStageDefaults();
      setStatus(
        isEditing
          ? `Material predefinido actualizado #${saved.id}`
          : "Material predefinido agregado"
      );
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("stage-default-material-cancel")?.addEventListener("click", () => {
    const wasEditing = editingStageMaterialDefaultId !== null;
    resetStageDefaultMaterialForm();
    setStatus(wasEditing ? "Edición de material predefinido cancelada" : "Formulario de material predefinido limpiado");
  });

  $("stage-default-labor-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    try {
      const payload = formDataToObject(form);
      payload.mo_code = normalizeMoCode(payload.mo_code);
      payload.default_qty = Number(payload.default_qty || 0);
      const isEditing = editingStageLaborDefaultId !== null;
      const path = isEditing
        ? `/api/stage-defaults/labor/${editingStageLaborDefaultId}`
        : "/api/stage-defaults/labor";
      const method = isEditing ? "PATCH" : "POST";
      const saved = await api(path, { method, body: payload });
      resetStageDefaultLaborForm({ keepStage: payload.stage_name });
      await loadStageDefaults();
      setStatus(
        isEditing
          ? `MO predefinida actualizada #${saved.id}`
          : "MO predefinida agregada"
      );
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("stage-default-labor-cancel")?.addEventListener("click", () => {
    const wasEditing = editingStageLaborDefaultId !== null;
    resetStageDefaultLaborForm();
    setStatus(wasEditing ? "Edición de MO predefinida cancelada" : "Formulario de MO predefinida limpiado");
  });

  $("crew-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    try {
      const payload = formDataToObject(form);
      normalizeCrewPayload(form, payload);
      if (!payload.specialty) {
        throw new Error("Debes seleccionar especialidad");
      }
      await api("/api/crews", { method: "POST", body: payload });
      form.reset();
      setupCrewSpecialtyControls();
      await loadCrews();
      setStatus("Cuadrilla agregada");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("reception-form")?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    try {
      const payload = formDataToObject(form);
      payload.items = collectReceptionItems();
      if (!payload.reference || !String(payload.reference).trim()) {
        throw new Error("Debes indicar el documento de recepción");
      }
      if (!payload.items.length) {
        throw new Error("Debes agregar al menos un material");
      }
      const keepProject = payload.project_id;
      const isEditing = editingReceptionDoc !== null;
      let saved = null;
      if (isEditing) {
        payload.old_project_id = editingReceptionDoc.project_id;
        payload.old_reception_date = editingReceptionDoc.reception_date;
        payload.old_reference = editingReceptionDoc.reference;
        saved = await api("/api/materials/receptions/document", { method: "PATCH", body: payload });
      } else {
        saved = await api("/api/materials/receptions", { method: "POST", body: payload });
      }
      resetReceptionForm({ keepProject });
      setStatus(
        isEditing
          ? `Recepción actualizada: ${saved.reference || payload.reference}`
          : `Recepcion registrada: ${saved.items_count || payload.items.length} material(es)`
      );
      await Promise.all([loadReceptions(), loadStock(), loadReport(), loadStageProgressReport(), loadProjects()]);
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("reception-cancel")?.addEventListener("click", () => {
    const wasEditing = editingReceptionDoc !== null;
    const keepProject = $("reception-project")?.value || "";
    resetReceptionForm({ keepProject });
    setStatus(wasEditing ? "Edición de recepción cancelada" : "Formulario de recepción limpiado");
  });

  $("refresh-all")?.addEventListener("click", async () => {
    try {
      await refreshAll();
      setStatus("Datos actualizados");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("activities-refresh")?.addEventListener("click", async () => {
    try {
      await loadActivities();
      setStatus("Bitacora actualizada");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("project-planned-log-refresh")?.addEventListener("click", async () => {
    try {
      await loadActivities();
      setStatus("Registro de avance real actualizado");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("activity-open-stage")?.addEventListener("click", async () => {
    setTab("stage-progress");
    try {
      await Promise.all([loadStageProgressReport(), loadActivities()]);
      setStatus("Vista de avance y bitacora actualizada");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("materials-master-refresh")?.addEventListener("click", async () => {
    try {
      await loadMaterials();
      setStatus("Maestro de materiales actualizado");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("work-tariffs-refresh")?.addEventListener("click", async () => {
    try {
      await loadWorkTariffs();
      setStatus("Tarifas por trabajo actualizadas");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("mo-master-refresh")?.addEventListener("click", async () => {
    try {
      await loadMoMaster();
      setStatus("Catalogo MO actualizado");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  const applyMoMasterFilters = () => {
    renderMoMaster(state.moMaster);
  };
  $("mo-master-filter-code")?.addEventListener("input", applyMoMasterFilters);
  $("mo-master-filter-text")?.addEventListener("input", applyMoMasterFilters);
  $("mo-master-filter-esp")?.addEventListener("change", applyMoMasterFilters);
  $("mo-master-filter-espec")?.addEventListener("change", applyMoMasterFilters);
  $("mo-master-filter-clear")?.addEventListener("click", () => {
    const code = $("mo-master-filter-code");
    const text = $("mo-master-filter-text");
    const esp = $("mo-master-filter-esp");
    const espec = $("mo-master-filter-espec");
    if (code) code.value = "";
    if (text) text.value = "";
    if (esp) esp.value = "";
    if (espec) espec.value = "";
    renderMoMaster(state.moMaster);
    setStatus("Filtros de maestro MO limpiados");
  });

  $("receptions-refresh")?.addEventListener("click", async () => {
    try {
      await loadReceptions();
      setStatus("Recepciones actualizadas");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("stock-refresh")?.addEventListener("click", async () => {
    try {
      await loadStock();
      setStatus("Stock actualizado");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("reports-load")?.addEventListener("click", async () => {
    try {
      await loadReport();
      setStatus("Reporte actualizado");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("stage-reports-load")?.addEventListener("click", async () => {
    try {
      await loadStageProgressReport();
      setStatus("Avance por etapas actualizado");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("stage-reports-export")?.addEventListener("click", () => {
    try {
      const query = buildStageReportQueryParams();
      const url = query.toString()
        ? withApiBase(`/reports/stage-progress.xlsx?${query.toString()}`)
        : withApiBase("/reports/stage-progress.xlsx");
      const a = document.createElement("a");
      a.href = url;
      a.rel = "noopener";
      document.body.appendChild(a);
      a.click();
      a.remove();
      setStatus("Descargando Excel de avance por proyecto/etapa...");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-load")?.addEventListener("click", async () => {
    try {
      await loadFinalWorkRowsForSelection();
      await loadFinalWorkReport();
      setStatus("Formulario Obra Final actualizado");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-export")?.addEventListener("click", () => {
    try {
      const query = buildFinalWorkQueryParams();
      if (!query.get("project_id")) {
        throw new Error("Debes seleccionar un proyecto para exportar Obra Final");
      }
      const url = withApiBase(`/reports/final-work.xlsx?${query.toString()}`);
      const a = document.createElement("a");
      a.href = url;
      a.rel = "noopener";
      document.body.appendChild(a);
      a.click();
      a.remove();
      setStatus("Descargando listado de Obra Final...");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-export-image")?.addEventListener("click", async () => {
    try {
      setStatus("Generando imagen de Obra Final...");
      await exportFinalWorkImage();
      setStatus("Descargando imagen de Obra Final...");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-new-address")?.addEventListener("click", () => {
    try {
      const projectId = Number($("finalwork-project")?.value || 0);
      if (projectId <= 0) {
        throw new Error("Selecciona un proyecto");
      }
      startNewFinalWorkAddressDraft();
      setStatus("Nuevo registro listo: completa actividad/ubicación y guarda.");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-add-address")?.addEventListener("click", async () => {
    try {
      const projectId = Number($("finalwork-project")?.value || 0);
      if (projectId <= 0) {
        throw new Error("Selecciona un proyecto");
      }
      const activity = String($("finalwork-activity")?.value || "").trim();
      if (!activity) {
        throw new Error("Selecciona la actividad (etapa 1 a 9)");
      }
      const location = String($("finalwork-location")?.value || "").trim();
      if (!location) {
        throw new Error("Ingresa una ubicación/recinto");
      }
      const isEditingAddress = Number(editingFinalWorkAddressId || 0) > 0;
      const selectedAddressId = isEditingAddress
        ? Number(editingFinalWorkAddressId || 0)
        : 0;
      const saved = await api(`/api/projects/${projectId}/addresses`, {
        method: "POST",
        body: {
          address_id: selectedAddressId > 0 ? selectedAddressId : undefined,
          activity_name: activity,
          stage_name: activity,
          location_name: location,
        },
      });
      editingFinalWorkAddressId = 0;
      await loadFinalWorkAddresses(projectId, {
        selectedAddressId: String(saved?.id || selectedAddressId || ""),
      });
      await loadFinalWorkRowsForSelection();
      await loadFinalWorkReport();
      setStatus(
        isEditingAddress
          ? "Actividad/ubicación actualizada"
          : "Actividad/ubicación guardada"
      );
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-edit-address")?.addEventListener("click", () => {
    try {
      const isEditing = Number(editingFinalWorkAddressId || 0) > 0;
      if (isEditing) {
        editingFinalWorkAddressId = 0;
        syncFinalWorkAddressEditorFromSelected({ preserveLocationWhenEmpty: true });
        setStatus("Edición de actividad/ubicación cancelada");
        return;
      }
      const addressId = Number($("finalwork-address")?.value || 0);
      if (addressId <= 0) {
        throw new Error("Selecciona un registro guardado para editar");
      }
      editingFinalWorkAddressId = addressId;
      syncFinalWorkAddressEditorFromSelected({ preserveLocationWhenEmpty: true });
      setStatus("Editando actividad/ubicación seleccionada");
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-delete-address")?.addEventListener("click", async () => {
    try {
      const projectId = Number($("finalwork-project")?.value || 0);
      const addressId = Number($("finalwork-address")?.value || 0);
      if (projectId <= 0 || addressId <= 0) {
        throw new Error("Selecciona un registro guardado");
      }
      const ok = window.confirm("Se eliminará la actividad/ubicación y todas sus líneas MO. ¿Continuar?");
      if (!ok) return;
      const response = await deleteFinalWorkAddress(projectId, addressId);
      editingFinalWorkAddressId = 0;
      const removedRows = Number(response?.deleted?.removed_final_work_rows || 0);
      await loadFinalWorkAddresses(projectId, { loadRows: true });
      await loadFinalWorkReport();
      setStatus(`Actividad/ubicación eliminada (${fmtNum(removedRows, 0)} líneas MO eliminadas)`);
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-save")?.addEventListener("click", async () => {
    try {
      await saveFinalWorkDraft({
        statusMessage: "Formulario de obra final guardado",
        refreshReport: true,
        clearFormAfterSave: false,
      });
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("report-project")?.addEventListener("change", () => {
    loadReport().catch((error) => setStatus(error.message, true));
  });

  $("report-from")?.addEventListener("change", () => {
    loadReport().catch((error) => setStatus(error.message, true));
  });

  $("report-to")?.addEventListener("change", () => {
    loadReport().catch((error) => setStatus(error.message, true));
  });

  $("stage-report-project")?.addEventListener("change", () => {
    loadStageProgressReport().catch((error) => setStatus(error.message, true));
  });

  $("stage-report-supervisor")?.addEventListener("change", () => {
    loadStageProgressReport().catch((error) => setStatus(error.message, true));
  });

  $("stage-report-from")?.addEventListener("change", () => {
    loadStageProgressReport().catch((error) => setStatus(error.message, true));
  });

  $("stage-report-to")?.addEventListener("change", () => {
    loadStageProgressReport().catch((error) => setStatus(error.message, true));
  });

  $("finalwork-project")?.addEventListener("change", async () => {
    try {
      editingFinalWorkAddressId = 0;
      const projectId = Number($("finalwork-project")?.value || 0);
      await loadFinalWorkAddresses(projectId, { loadRows: true });
      await loadFinalWorkReport();
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-address")?.addEventListener("change", async () => {
    try {
      editingFinalWorkAddressId = 0;
      syncFinalWorkAddressEditorFromSelected();
      await loadFinalWorkRowsForSelection();
      await loadFinalWorkReport();
    } catch (error) {
      setStatus(error.message, true);
    }
  });

  $("finalwork-activity")?.addEventListener("change", () => {
    refreshFinalWorkUiState();
  });

  $("finalwork-location")?.addEventListener("input", () => {
    refreshFinalWorkUiState();
  });

  $("finalwork-location")?.addEventListener("change", () => {
    refreshFinalWorkUiState();
  });

  $("finalwork-tbody")?.addEventListener("click", async (event) => {
    const editBtn = event.target.closest(".finalwork-line-edit-btn");
    const deleteBtn = event.target.closest(".finalwork-line-delete-btn");
    const lineId = Number((editBtn || deleteBtn)?.dataset.id || 0);
    const rowAddressId = Number((editBtn || deleteBtn)?.dataset.addressId || 0);
    if (lineId <= 0) return;

    if (editBtn) {
      try {
        const currentCode = String(editBtn.dataset.moCode || "").trim();
        const currentQty = Number(editBtn.dataset.qty || 0);
        const currentNotes = String(editBtn.dataset.notes || "").trim();

        const nextCodeRaw = window.prompt("Código MO", currentCode);
        if (nextCodeRaw === null) return;
        const nextCode = normalizeMoCode(nextCodeRaw);
        if (!nextCode) {
          throw new Error("Código MO inválido");
        }

        const nextQtyRaw = window.prompt("Cantidad", String(currentQty > 0 ? currentQty : ""));
        if (nextQtyRaw === null) return;
        const nextQty = Number(String(nextQtyRaw).replace(",", ".").trim());
        if (!Number.isFinite(nextQty) || nextQty <= 0) {
          throw new Error("La cantidad debe ser mayor a 0");
        }

        const nextNotes = window.prompt("Observación", currentNotes);
        if (nextNotes === null) return;

        await updateFinalWorkLine(lineId, {
          mo_code: nextCode,
          quantity: nextQty,
          notes: String(nextNotes || "").trim(),
        });
        const projectId = Number($("finalwork-project")?.value || 0);
        if (projectId > 0) {
          await loadFinalWorkAddresses(projectId, {
            selectedAddressId: rowAddressId > 0 ? String(rowAddressId) : "",
            loadRows: true,
          });
        } else {
          await loadFinalWorkRowsForSelection();
        }
        await loadFinalWorkReport();
        setStatus("Línea MO actualizada");
      } catch (error) {
        setStatus(error.message, true);
      }
      return;
    }

    if (deleteBtn) {
      try {
        const ok = window.confirm("¿Eliminar esta línea MO?");
        if (!ok) return;
        await deleteFinalWorkLine(lineId);
        const projectId = Number($("finalwork-project")?.value || 0);
        if (projectId > 0) {
          await loadFinalWorkAddresses(projectId, {
            selectedAddressId: rowAddressId > 0 ? String(rowAddressId) : "",
            loadRows: true,
          });
        } else {
          await loadFinalWorkRowsForSelection();
        }
        await loadFinalWorkReport();
        setStatus("Línea MO eliminada");
      } catch (error) {
        setStatus(error.message, true);
      }
    }
  });

  $("finalwork-project-tbody")?.addEventListener("click", async (event) => {
    const editBtn = event.target.closest(".finalwork-activity-edit-btn");
    const deleteBtn = event.target.closest(".finalwork-activity-delete-btn");
    const trigger = editBtn || deleteBtn;
    if (!trigger) return;

    const projectId = Number(trigger.dataset.projectId || $("finalwork-project")?.value || 0);
    const addressId = Number(trigger.dataset.addressId || 0);
    if (projectId <= 0 || addressId <= 0) {
      setStatus("Registro de actividad/ubicación inválido", true);
      return;
    }

    if (editBtn) {
      try {
        editingFinalWorkAddressId = addressId;
        await loadFinalWorkAddresses(projectId, {
          selectedAddressId: String(addressId),
          loadRows: true,
        });
        syncFinalWorkAddressEditorFromSelected({ preserveLocationWhenEmpty: true });
        await loadFinalWorkReport();
        setStatus("Editando actividad/ubicación seleccionada");
      } catch (error) {
        setStatus(error.message, true);
      }
      return;
    }

    if (deleteBtn) {
      try {
        const ok = window.confirm("Se eliminará la actividad/ubicación y todas sus líneas MO. ¿Continuar?");
        if (!ok) return;
        const response = await deleteFinalWorkAddress(projectId, addressId);
        editingFinalWorkAddressId = 0;
        const removedRows = Number(response?.deleted?.removed_final_work_rows || 0);
        await loadFinalWorkAddresses(projectId, { loadRows: true });
        await loadFinalWorkReport();
        setStatus(`Actividad/ubicación eliminada (${fmtNum(removedRows, 0)} líneas MO eliminadas)`);
      } catch (error) {
        setStatus(error.message, true);
      }
    }
  });

  const debouncedSearch = debounce(async () => {
    const term = $("project-search")?.value?.trim() || "";
    try {
      await loadProjects(term);
    } catch (error) {
      setStatus(error.message, true);
    }
  }, 320);

  $("project-search")?.addEventListener("input", debouncedSearch);
}

function initDefaults() {
  editingProjectId = null;
  editingActivityId = null;
  editingStageId = null;
  editingStageMaterialDefaultId = null;
  editingStageLaborDefaultId = null;
  editingReceptionDoc = null;
  editingProgressRecordId = null;
  editingFinalWorkAddressId = 0;
  state.predictions = { scope: {}, stages: [], materials: [], finalWorkMo: [] };
  state.projectPbBySpecCache = {};
  const today = todayIso();
  [
    'input[name="planned_start"]',
    'input[name="planned_end"]',
    'input[name="activity_date"]',
    'input[name="reception_date"]',
  ].forEach((selector) => {
    const input = document.querySelector(selector);
    if (input && !input.value) {
      input.value = today;
    }
  });

  const clientInput = document.querySelector('input[name="client_name"]');
  if (clientInput) {
    clientInput.value = FIXED_CLIENT_NAME;
  }

  const pbQtyInput = document.querySelector('#project-form input[name="pb_estimated_qty"]');
  const pbTariffInput = document.querySelector('#project-form input[name="pb_tariff_clp"]');
  if (pbQtyInput && !pbQtyInput.value) pbQtyInput.value = "0";
  if (pbTariffInput && !pbTariffInput.value) pbTariffInput.value = "0";
  [
    'input[name="production_report_clp"]',
    'input[name="pb_dn_qty"]',
    'input[name="pb_dn_tariff_clp"]',
    'input[name="pb_dc_qty"]',
    'input[name="pb_dc_tariff_clp"]',
    'input[name="pb_ff_qty"]',
    'input[name="pb_ff_tariff_clp"]',
    'input[name="pb_dl_qty"]',
    'input[name="pb_dl_tariff_clp"]',
  ].forEach((selector) => {
    const input = document.querySelector(`#project-form ${selector}`);
    if (input && !input.value) input.value = "0";
  });

  const stageOrderInput = document.querySelector('#stage-form input[name="sort_order"]');
  if (stageOrderInput && !stageOrderInput.value) {
    stageOrderInput.value = String(suggestedStageSortOrder());
  }

  setWorkTypeOptions($("project-work-type"));
  setupProjectGeoControls();
  setupCrewSpecialtyControls();
  updateProjectFormMode();
  updateActivityFormMode();
  updateStageFormMode();
  updateReceptionFormMode();
  updateStageDefaultMaterialFormMode();
  updateStageDefaultLaborFormMode();
  updateProjectPbTotalPreview();
  resetProjectPlannedRows();
  resetFinalWorkRows();
  resetActivityMaterialRows();
  resetActivityLaborRows();
  resetReceptionForm();
  refreshFinalWorkUiState();
}

async function init() {
  try {
    await loadGeoCatalog();
    bindEvents();
    initDefaults();
    await loadAccessPolicy();
    setTab(firstAllowedView() || "projects");
    renderDbStatus(null);

    const health = await api("/api/health");
    if (health?.db) {
      state.dbStatus = health.db;
      renderDbStatus(health.db);
    }
    await refreshAll();
    setStatus("Sistema listo.");
  } catch (error) {
    renderDbStatus({
      provider: state.dbStatus?.provider || "sqlite",
      database: state.dbStatus?.database || "",
      ok: false,
      message: error.message,
    });
    setStatus(`No se pudo cargar la app: ${error.message}`, true);
  }
}

document.addEventListener("DOMContentLoaded", () => {
  init().catch((error) => setStatus(`Error fatal: ${error.message}`, true));
});
