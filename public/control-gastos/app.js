const STORAGE_KEY = "control_gastos_proyectos_v4";
const DEFAULT_CATEGORIES = ["RRHH", "Equipamientos", "Arriendos", "Alimentacion", "Otros"];
const DEFAULT_PROJECT_TYPES = ["Ingeniería", "Gestion", "Lineas", "Fibra", "OOCC"];
const DEFAULT_PROJECT_STATUS = "En ejecución";
const PROJECT_STATUS_OPTIONS = [
  "En ejecución",
  "Terminado",
  "Documentación",
  "Aprobación cliente",
  "En pausa",
  "Suspendido",
];
const DEFAULT_INCOME_PLAN_WORKFLOW = ["Previsto", "A facturar", "Facturado", "Cobrado"];
const DEFAULT_INCOME_PLAN_ALERT_DAYS = 7;
const DEFAULT_SUBCATEGORIES = {
  RRHH: ["Jefe de Proyecto", "Supervisor", "Tecnico", "Ayudante", "Administrativo", "Sueldos", "Horas Extra"],
  Equipamientos: ["Computadores", "Herramientas", "Instrumentos", "EPP"],
  Arriendos: ["Camioneta", "Bodega", "Maquinaria"],
  Alimentacion: ["Colacion", "Viaticos"],
  Otros: [],
};
const REGION_COMUNAS = window.REGION_COMUNAS && typeof window.REGION_COMUNAS === "object" ? window.REGION_COMUNAS : {};
const REGION_NAMES = Object.keys(REGION_COMUNAS).sort((a, b) =>
  a.localeCompare(b, "es", { sensitivity: "base" })
);
const HAS_REGION_DATA = REGION_NAMES.length > 0;
const EXPENSE_IMPUTATION_PROJECT = "PROJECT_ACCOUNT";
const EXPENSE_IMPUTATION_CLIENT = "CLIENT_COST_CENTER";
const QUICK_CATEGORY_ANIMATION_MS = 180;

const state = {
  clients: [],
  projects: [],
  expenses: [],
  incomes: [],
  incomePlans: [],
  expensePlans: [],
  settings: {
    incomePlanAlertDays: DEFAULT_INCOME_PLAN_ALERT_DAYS,
    incomePlanWorkflow: [...DEFAULT_INCOME_PLAN_WORKFLOW],
  },
  categories: [...DEFAULT_CATEGORIES],
  projectTypeCatalog: [...DEFAULT_PROJECT_TYPES],
  subcategoriesByCategory: {},
  operationalView: "gastos",
  selectedCategory: "RRHH",
  dashboardProjectId: "",
  filters: {
    projectId: "",
    imputationType: "",
    from: "",
    to: "",
    text: "",
  },
  incomeFilters: {
    projectId: "",
    status: "",
    from: "",
    to: "",
    text: "",
  },
  planningFilters: {
    projectId: "",
  },
  allExpensesFilters: {
    projectId: "",
    category: "",
    status: "",
    imputationType: "",
    from: "",
    to: "",
    text: "",
  },
  migrations: {
    historicalExpensesMarkedPaid: false,
  },
  projectEditingId: "",
  expenseEditingId: "",
  incomeEditingId: "",
  clientEditingId: "",
  clientRateEditingId: "",
  incomePlanEditingId: "",
  expensePlanEditingId: "",
};

const projectForm = document.getElementById("project-form");
const projectModalTitle = projectForm?.querySelector("h3");
const projectSubmitBtn = projectForm?.querySelector('button[type="submit"]');
const expenseForm = document.getElementById("expense-form");
const projectSelect = document.getElementById("expense-project");
const expenseCategorySelect = document.getElementById("expense-category");
const expenseDueDateInput = document.getElementById("expense-due-date");
const expenseImputationTypeSelect = document.getElementById("expense-imputation-type");
const expenseImputationTargetInput = document.getElementById("expense-imputation-target");
const expenseProjectField = document.getElementById("expense-project-field");
const expenseClientField = document.getElementById("expense-client-field");
const expenseClientSelect = document.getElementById("expense-client");
const expenseTypeSelect = document.getElementById("expense-type");
const expenseStatusSelect = document.getElementById("expense-status");
const expensePaymentDateInput = document.getElementById("expense-payment-date");
const expenseSubcategoryInput = document.getElementById("expense-subcategory");
const expenseDescriptionInput = document.getElementById("expense-description");
const expenseAmountInput = document.getElementById("expense-amount");
const expenseOwnerInput = document.getElementById("expense-owner");
const expenseIdInput = document.getElementById("expense-id");
const expenseModalTitle = expenseForm?.querySelector("h3");
const expenseSubmitBtn = expenseForm?.querySelector('button[type="submit"]');
const categoryTabs = document.getElementById("category-tabs");
const addCategoryBtn = document.getElementById("add-category-btn");
const quickCategoryInline = document.getElementById("quick-category-inline");
const quickCategoryNameInput = document.getElementById("quick-category-name");
const quickCategorySaveBtn = document.getElementById("quick-category-save-btn");
const quickCategoryCancelBtn = document.getElementById("quick-category-cancel-btn");
const projectTypeSelect = document.getElementById("project-types-select");
const addProjectTypeBtn = document.getElementById("add-project-type-btn");
const quickProjectTypeInline = document.getElementById("quick-project-type-inline");
const projectTypeNameInput = document.getElementById("project-type-name");
const projectTypeSaveBtn = document.getElementById("project-type-save-btn");
const projectTypeCancelBtn = document.getElementById("project-type-cancel-btn");
const clientCostCenterInput = document.getElementById("client-cost-center");
const costCenterInput = document.getElementById("cost-center");
const projectRegionSelect = document.getElementById("project-region");
const projectComunaSelect = document.getElementById("project-comuna");
const dashboardProjectFilter = document.getElementById("dashboard-project-filter");
const monthlyBarsChart = document.getElementById("monthly-bars-chart");
const responsibleBarsChart = document.getElementById("responsible-bars-chart");
const projectBarsChart = document.getElementById("project-bars-chart");
const dashboardPlansPanel = document.getElementById("dashboard-plans-panel");
const exportProjectsBtn = document.getElementById("export-projects-btn");
const exportExpensesBtn = document.getElementById("export-expenses-btn");
const clearExpensesBtn = document.getElementById("clear-expenses-btn");
const exportBackupBtn = document.getElementById("export-backup-btn");
const importBackupBtn = document.getElementById("import-backup-btn");
const importBackupInput = document.getElementById("import-backup-input");
const filterProject = document.getElementById("filter-project");
const filterImputation = document.getElementById("filter-imputation");
const filterDateFrom = document.getElementById("filter-date-from");
const filterDateTo = document.getElementById("filter-date-to");
const filterText = document.getElementById("filter-text");
const clearFiltersBtn = document.getElementById("clear-filters-btn");
const projectNameList = document.getElementById("project-name-list");
const projectActivityList = document.getElementById("project-activity-list");
const projectRateList = document.getElementById("project-rate-list");
const projectQuantityList = document.getElementById("project-quantity-list");
const projectUfList = document.getElementById("project-uf-list");
const clientNameList = document.getElementById("client-name-list");
const subcategoryList = document.getElementById("subcategory-list");
const descriptionList = document.getElementById("description-list");
const ownerList = document.getElementById("owner-list");
const projectModal = document.getElementById("project-modal");
const expenseModal = document.getElementById("expense-modal");
const openProjectModalBtn = document.getElementById("open-project-modal-btn");
const openExpenseModalBtn = document.getElementById("open-expense-modal-btn");
const closeProjectModalBtn = document.getElementById("close-project-modal-btn");
const closeExpenseModalBtn = document.getElementById("close-expense-modal-btn");
const openIncomeModalBtn = document.getElementById("open-income-modal-btn");
const incomeModal = document.getElementById("income-modal");
const incomeForm = document.getElementById("income-form");
const incomeProjectSelect = document.getElementById("income-project");
const incomeClientInput = document.getElementById("income-client");
const incomeIdInput = document.getElementById("income-id");
const incomeAmountInput = document.getElementById("income-amount");
const incomeModalTitle = incomeForm?.querySelector("h3");
const incomeSubmitBtn = incomeForm?.querySelector('button[type="submit"]');
const closeIncomeModalBtn = document.getElementById("close-income-modal-btn");
const projectClientSelect = document.getElementById("project-client");
const projectStatusSelect = document.getElementById("project-status");
const projectStartDateInput = document.getElementById("start-date");
const projectDurationInput = document.getElementById("project-duration");
const projectEndDateInput = document.getElementById("end-date");
const projectActualEndInput = document.getElementById("project-actual-end-date");
const projectRateItemsContainer = document.getElementById("project-activities");
const addProjectRateItemBtn = document.getElementById("add-project-activity-btn");
const projectBudgetInput = document.getElementById("budget");
const incomeFilterProject = document.getElementById("income-filter-project");
const incomeFilterStatus = document.getElementById("income-filter-status");
const incomeFilterDateFrom = document.getElementById("income-filter-date-from");
const incomeFilterDateTo = document.getElementById("income-filter-date-to");
const incomeFilterText = document.getElementById("income-filter-text");
const clearIncomeFiltersBtn = document.getElementById("clear-income-filters-btn");
const incomeKpis = document.getElementById("income-kpis");
const exportIncomesBtn = document.getElementById("export-incomes-btn");
const clientsTableBody = document.querySelector("#clients-table tbody");
const openClientModalBtn = document.getElementById("open-client-modal-btn");
const clientModal = document.getElementById("client-modal");
const clientForm = document.getElementById("client-form");
const clientIdInput = document.getElementById("client-id");
const clientModalTitle = clientForm?.querySelector("h3");
const clientSubmitBtn = clientForm?.querySelector('button[type="submit"]');
const closeClientModalBtn = document.getElementById("close-client-modal-btn");
const clientRateModal = document.getElementById("client-rate-modal");
const clientRateForm = document.getElementById("client-rate-form");
const clientRateItemsContainer = document.getElementById("client-rate-items");
const clientRateClientIdInput = document.getElementById("client-rate-client-id");
const clientRateClientNameInput = document.getElementById("client-rate-client-name");
const addClientRateBtn = document.getElementById("add-client-rate-btn");
const copyClientRateBtn = document.getElementById("copy-client-rate-btn");
const closeClientRateModalBtn = document.getElementById("close-client-rate-modal-btn");
const openPlanExpenseModalBtn = document.getElementById("open-plan-expense-modal-btn");
const openAllExpensesPageBtn = document.getElementById("open-all-expenses-page-btn");
const planExpenseModal = document.getElementById("plan-expense-modal");
const planExpenseForm = document.getElementById("plan-expense-form");
const planExpenseIdInput = document.getElementById("plan-expense-id");
const planExpenseModalTitle = planExpenseForm?.querySelector("h3");
const planExpenseSubmitBtn = planExpenseForm?.querySelector('button[type="submit"]');
const closePlanExpenseModalBtn = document.getElementById("close-plan-expense-modal-btn");
const planExpenseProjectSelect = document.getElementById("plan-expense-project");
const planExpenseCategorySelect = document.getElementById("plan-expense-category");
const planExpenseAmountInput = document.getElementById("plan-expense-amount");
const planningKpis = document.getElementById("planning-kpis");
const planFilterProject = document.getElementById("plan-filter-project");
const clearPlanFiltersBtn = document.getElementById("clear-plan-filters-btn");
const categoryForm = document.getElementById("category-form");
const subcategoryForm = document.getElementById("subcategory-form");
const subcategoryCategorySelect = document.getElementById("subcategory-category");
const subcategoryCatalogTableBody = document.querySelector("#subcategory-catalog-table tbody");
const allExpensesFilterProject = document.getElementById("all-expenses-filter-project");
const allExpensesFilterCategory = document.getElementById("all-expenses-filter-category");
const allExpensesFilterStatus = document.getElementById("all-expenses-filter-status");
const allExpensesFilterImputation = document.getElementById("all-expenses-filter-imputation");
const allExpensesFilterDateFrom = document.getElementById("all-expenses-filter-date-from");
const allExpensesFilterDateTo = document.getElementById("all-expenses-filter-date-to");
const allExpensesFilterText = document.getElementById("all-expenses-filter-text");
const clearAllExpensesFiltersBtn = document.getElementById("clear-all-expenses-filters-btn");
const allExpensesTotal = document.getElementById("all-expenses-total");
const allExpensesTableBody = document.querySelector("#all-expenses-table tbody");
const syncBrowserToDbBtn = document.getElementById("sync-browser-to-db-btn");
const verifyDbSyncBtn = document.getElementById("verify-db-sync-btn");
const verificationCards = document.getElementById("verification-cards");
const operationalViewSwitch = document.getElementById("operational-view-switch");
const operationalViewButtons = Array.from(document.querySelectorAll("[data-operational-view]"));
const operationalSections = Array.from(document.querySelectorAll("[data-operational-group]"));
const quickActionButtons = Array.from(document.querySelectorAll("[data-quick-action-group]"));

let expenseImputationManuallySet = false;
let lastVerification = null;

function formatCurrency(value) {
  return new Intl.NumberFormat("es-CL", {
    style: "currency",
    currency: "CLP",
    maximumFractionDigits: 0,
  }).format(Number(value) || 0);
}

function getCountsFromState(rawState) {
  const safeState = rawState || {};
  return {
    clients: Array.isArray(safeState.clients) ? safeState.clients.length : 0,
    projects: Array.isArray(safeState.projects) ? safeState.projects.length : 0,
    expenses: Array.isArray(safeState.expenses) ? safeState.expenses.length : 0,
    incomes: Array.isArray(safeState.incomes) ? safeState.incomes.length : 0,
    incomePlans: Array.isArray(safeState.incomePlans) ? safeState.incomePlans.length : 0,
    expensePlans: Array.isArray(safeState.expensePlans) ? safeState.expensePlans.length : 0,
  };
}

function formatComparisonRow(label, localCount, dbCount) {
  if (dbCount === null) {
    return `<p><strong>${label}:</strong> ${localCount}</p>`;
  }
  const tone = localCount === dbCount ? "✅" : "⚠️";
  return `<p><strong>${label}:</strong> ${localCount} / ${dbCount} ${tone}</p>`;
}

function updateSyncIndicator(modeOverride) {
  if (!verifyDbSyncBtn) return;
  const mode = modeOverride || window.controlGastosDb?.getMode?.() || "local";
  const isOnline = mode === "remote";
  verifyDbSyncBtn.classList.toggle("is-online", isOnline);
  verifyDbSyncBtn.classList.toggle("is-offline", !isOnline);
  const label = verifyDbSyncBtn.querySelector(".sync-text");
  if (label) label.textContent = isOnline ? "On" : "Off";
  verifyDbSyncBtn.title = isOnline ? "Conectado a la base" : "Sin conexión a la base";
}

function renderVerificationCards() {
  if (!verificationCards) return;
  const local = lastVerification?.local || getCountsFromState(state);
  const db = lastVerification?.db;
  const status = lastVerification?.status || "Sin verificación reciente";
  const dbCounts = lastVerification ? db || null : null;

  const rows = [
    formatComparisonRow("Clientes", local.clients, dbCounts ? dbCounts.clients : null),
    formatComparisonRow("Proyectos", local.projects, dbCounts ? dbCounts.projects : null),
    formatComparisonRow("Gastos", local.expenses, dbCounts ? dbCounts.expenses : null),
    formatComparisonRow("Ingresos", local.incomes, dbCounts ? dbCounts.incomes : null),
    formatComparisonRow("Planes Ingresos", local.incomePlans, dbCounts ? dbCounts.incomePlans : null),
    formatComparisonRow("Planes Gastos", local.expensePlans, dbCounts ? dbCounts.expensePlans : null),
  ].join("");

  verificationCards.innerHTML = `
    <article class="card">
      <h3>Estado de Sincronización</h3>
      ${rows}
      <span class="card-meta">${status}</span>
    </article>
  `;
  updateSyncIndicator();
}

function normalizeWorkflowList(list) {
  const raw = Array.isArray(list) ? list : [];
  const cleaned = raw.map((item) => String(item || "").trim()).filter(Boolean);
  const unique = [];
  cleaned.forEach((item) => {
    if (!unique.some((existing) => existing.toLowerCase() === item.toLowerCase())) {
      unique.push(item);
    }
  });
  return unique.length ? unique : [...DEFAULT_INCOME_PLAN_WORKFLOW];
}

function ensureSettings() {
  if (!state.settings || typeof state.settings !== "object") {
    state.settings = {};
  }
  state.settings.incomePlanWorkflow = normalizeWorkflowList(state.settings.incomePlanWorkflow);
  const days = Number(state.settings.incomePlanAlertDays);
  state.settings.incomePlanAlertDays =
    Number.isFinite(days) && days > 0 ? Math.round(days) : DEFAULT_INCOME_PLAN_ALERT_DAYS;
}

function getIncomePlanWorkflow() {
  return Array.isArray(state.settings?.incomePlanWorkflow) && state.settings.incomePlanWorkflow.length
    ? state.settings.incomePlanWorkflow
    : DEFAULT_INCOME_PLAN_WORKFLOW;
}

function getIncomePlanAlertDays() {
  const days = Number(state.settings?.incomePlanAlertDays);
  return Number.isFinite(days) && days > 0 ? Math.round(days) : DEFAULT_INCOME_PLAN_ALERT_DAYS;
}

function parseNumberInput(value) {
  const raw = String(value ?? "").trim();
  if (!raw) return 0;
  const hasCurrency = /\$|CLP/i.test(raw);
  let cleaned = raw.replace(/[^\d.,-]/g, "");
  if (!cleaned) return 0;
  const hasComma = cleaned.includes(",");
  const hasDot = cleaned.includes(".");
  if (hasComma && hasDot) {
    cleaned = cleaned.replace(/\./g, "").replace(",", ".");
  } else if (hasComma) {
    const parts = cleaned.split(",");
    if (parts.length > 2) {
      const last = parts.pop();
      cleaned = parts.join("") + "." + last;
    } else {
      cleaned = cleaned.replace(",", ".");
    }
  } else if (hasDot) {
    const parts = cleaned.split(".");
    if (hasCurrency) {
      cleaned = cleaned.replace(/\./g, "");
    } else if (parts.length > 2) {
      const last = parts.pop();
      cleaned = parts.join("") + "." + last;
    } else {
      cleaned = parts.join(".");
    }
  }
  const number = Number(cleaned);
  return Number.isFinite(number) ? number : 0;
}

function numberValue(value) {
  return parseNumberInput(value);
}

function formatClpValue(value) {
  const numeric = numberValue(value);
  if (!isFinite(numeric) || numeric <= 0) return "";
  return formatCurrency(Math.round(numeric));
}

function stripCurrencyFormatting(value) {
  const numeric = numberValue(value);
  if (!isFinite(numeric) || numeric <= 0) return "";
  return String(Math.round(numeric));
}

function bindClpInput(input) {
  if (!input) return;
  if (input.dataset.clpBound === "true") return;
  input.dataset.clpBound = "true";
  input.addEventListener("focus", () => {
    input.value = stripCurrencyFormatting(input.value);
  });
  input.addEventListener("input", () => {
    applyClpInputFormatting(input);
  });
  input.addEventListener("blur", () => {
    input.value = formatClpValue(input.value);
  });
}

function bindClpInputs(root = document) {
  if (!root?.querySelectorAll) return;
  root.querySelectorAll('[data-currency="CLP"]').forEach((input) => bindClpInput(input));
}

function countDigitsBefore(value, caretIndex) {
  if (!value) return 0;
  return String(value)
    .slice(0, Math.max(0, caretIndex))
    .replace(/\D/g, "").length;
}

function findCaretFromDigits(value, digitCount) {
  if (!value || digitCount <= 0) return 0;
  let count = 0;
  for (let i = 0; i < value.length; i += 1) {
    if (/\d/.test(value[i])) count += 1;
    if (count >= digitCount) return i + 1;
  }
  return value.length;
}

function applyClpInputFormatting(input) {
  if (!input) return;
  const currentValue = String(input.value || "");
  const caret = Number.isFinite(input.selectionStart) ? input.selectionStart : currentValue.length;
  const digitsBefore = countDigitsBefore(currentValue, caret);
  const formatted = formatClpValue(currentValue);
  input.value = formatted;
  const nextCaret = findCaretFromDigits(formatted, digitsBefore);
  if (input === document.activeElement && input.setSelectionRange) {
    input.setSelectionRange(nextCaret, nextCaret);
  }
}

function normalizeLocationKey(value) {
  return String(value || "")
    .trim()
    .toLowerCase()
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "");
}

const REGION_NAME_MAP = new Map(
  REGION_NAMES.map((name) => [normalizeLocationKey(name), name])
);

function resolveRegionName(value) {
  if (!value) return "";
  return REGION_NAME_MAP.get(normalizeLocationKey(value)) || "";
}

function resolveComunaName(regionName, comunaValue) {
  if (!regionName || !comunaValue) return "";
  const comunas = REGION_COMUNAS[regionName] || [];
  const normalized = normalizeLocationKey(comunaValue);
  return comunas.find((comuna) => normalizeLocationKey(comuna) === normalized) || "";
}

function renderProjectRegionSelect(selectedRegion) {
  if (!projectRegionSelect) return;
  if (!HAS_REGION_DATA) {
    projectRegionSelect.innerHTML = '<option value="">Sin datos de regiones</option>';
    projectRegionSelect.value = "";
    projectRegionSelect.disabled = true;
    return;
  }
  const previous = resolveRegionName(selectedRegion || projectRegionSelect.value);
  projectRegionSelect.innerHTML = '<option value="">Selecciona región</option>';
  REGION_NAMES.forEach((region) => {
    const option = document.createElement("option");
    option.value = region;
    option.textContent = region;
    projectRegionSelect.appendChild(option);
  });
  projectRegionSelect.value = previous || "";
  projectRegionSelect.disabled = false;
}

function renderProjectComunaSelect(regionName, selectedComuna) {
  if (!projectComunaSelect) return;
  if (!HAS_REGION_DATA) {
    projectComunaSelect.innerHTML = '<option value="">Sin datos de comunas</option>';
    projectComunaSelect.value = "";
    projectComunaSelect.disabled = true;
    return;
  }
  const resolvedRegion = resolveRegionName(regionName || projectRegionSelect?.value);
  const comunas = resolvedRegion ? REGION_COMUNAS[resolvedRegion] || [] : [];
  const previous = resolveComunaName(resolvedRegion, selectedComuna || projectComunaSelect.value);
  projectComunaSelect.innerHTML = '<option value="">Selecciona comuna</option>';
  comunas.forEach((comuna) => {
    const option = document.createElement("option");
    option.value = comuna;
    option.textContent = comuna;
    projectComunaSelect.appendChild(option);
  });
  projectComunaSelect.value = previous || "";
  projectComunaSelect.disabled = !resolvedRegion;
}

function renderEmptyTableState(tbody, colSpan, message) {
  if (!tbody) return;
  tbody.innerHTML = `<tr><td colspan="${colSpan}" class="table-empty">${message}</td></tr>`;
}

function normalizeISODate(value) {
  const raw = String(value || "").trim();
  if (!raw) return "";
  if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) return raw;
  let match = raw.match(/^(\d{4})[./-](\d{1,2})[./-](\d{1,2})/);
  if (match) {
    const [, year, month, day] = match;
    const mm = Number(month);
    const dd = Number(day);
    if (!Number.isFinite(mm) || !Number.isFinite(dd) || mm < 1 || mm > 12 || dd < 1 || dd > 31) return "";
    return `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
  }
  match = raw.match(/^(\d{1,2})[./-](\d{1,2})[./-](\d{4})/);
  if (match) {
    let [, partA, partB, year] = match;
    let day = Number(partA);
    let month = Number(partB);
    if (!Number.isFinite(day) || !Number.isFinite(month)) return "";
    if (day <= 12 && month > 12) {
      const tmp = day;
      day = month;
      month = tmp;
    }
    if (month < 1 || month > 12 || day < 1 || day > 31) return "";
    return `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
  }
  return "";
}

function parseISODateAsUTC(value) {
  const text = normalizeISODate(value);
  if (!/^\d{4}-\d{2}-\d{2}$/.test(text)) return null;
  const [year, month, day] = text.split("-").map(Number);
  const date = new Date(Date.UTC(year, month - 1, day));
  if (date.getUTCFullYear() !== year || date.getUTCMonth() + 1 !== month || date.getUTCDate() !== day) return null;
  return date;
}

function getMonthKeyFromDate(value) {
  const text = normalizeISODate(value);
  return text ? text.slice(0, 7) : "";
}

function getExpenseDateValue(expense) {
  if (!expense || typeof expense !== "object") return "";
  return (
    expense.date ||
    expense.fecha ||
    expense.Fecha ||
    expense.dueDate ||
    expense.vencimiento ||
    expense.Vencimiento ||
    ""
  );
}

function calculateEndDateFromDuration(startDate, durationDays) {
  const duration = Math.round(numberValue(durationDays));
  if (duration <= 0) return "";
  const start = parseISODateAsUTC(startDate);
  if (!start) return "";
  const end = new Date(start.getTime() + (duration - 1) * 24 * 60 * 60 * 1000);
  return end.toISOString().slice(0, 10);
}

function addDaysToISODate(isoDate, days) {
  const base = parseISODateAsUTC(isoDate);
  if (!base) return "";
  const delta = Number.isFinite(days) ? Number(days) : 0;
  const next = new Date(base.getTime() + delta * 24 * 60 * 60 * 1000);
  return next.toISOString().slice(0, 10);
}

function calculateDurationDays(startDate, endDate) {
  const start = parseISODateAsUTC(startDate);
  const end = parseISODateAsUTC(endDate);
  if (!start || !end) return 0;
  const diff = end.getTime() - start.getTime();
  if (diff < 0) return 0;
  return Math.floor(diff / (24 * 60 * 60 * 1000)) + 1;
}

function calculateDaysDifference(baseDate, comparedDate) {
  const base = parseISODateAsUTC(baseDate);
  const compared = parseISODateAsUTC(comparedDate);
  if (!base || !compared) return null;
  return Math.floor((compared.getTime() - base.getTime()) / (24 * 60 * 60 * 1000));
}

function getProjectComplianceDays(project) {
  return calculateDaysDifference(project?.endDate, project?.actualEndDate);
}

function getProjectComplianceLabel(project) {
  const days = getProjectComplianceDays(project);
  if (days === null) return "En curso";
  if (days === 0) return "En plazo";
  if (days < 0) return `Adelantado ${Math.abs(days)} d`;
  return `Atraso ${days} d`;
}

function getProjectComplianceClass(project) {
  const days = getProjectComplianceDays(project);
  if (days === null || days === 0) return "";
  return days > 0 ? "negative" : "positive";
}

function getProjectMonthKeys(startDate, endDate) {
  const start = parseISODateAsUTC(startDate);
  const end = parseISODateAsUTC(endDate);
  if (!start || !end || end < start) return [];

  const keys = [];
  let year = start.getUTCFullYear();
  let month = start.getUTCMonth() + 1;
  const endYear = end.getUTCFullYear();
  const endMonth = end.getUTCMonth() + 1;

  while (year < endYear || (year === endYear && month <= endMonth)) {
    keys.push(`${year}-${String(month).padStart(2, "0")}`);
    month += 1;
    if (month > 12) {
      month = 1;
      year += 1;
    }
  }
  return keys;
}

function formatPlanMonthLabel(monthKey) {
  if (!/^\d{4}-\d{2}$/.test(monthKey)) return monthKey;
  const [year, month] = monthKey.split("-").map(Number);
  return new Date(Date.UTC(year, month - 1, 1)).toLocaleDateString("es-CL", { month: "long", year: "numeric" });
}

function regenerateProjectAutoIncomePlans(projectId) {
  const previousAutoPlans = state.incomePlans.filter((plan) => plan.projectId === projectId && plan.autoGenerated);
  const previousByDate = new Map(previousAutoPlans.map((plan) => [plan.date, plan]));
  const previousStatusByDate = new Map(
    previousAutoPlans.map((plan) => [plan.date, normalizeIncomePlanStatus(plan.workflowStatus || plan.status)])
  );
  const fallbackStatus = previousAutoPlans.reduce((best, plan) => {
    const status = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
    return getIncomePlanStatusIndex(status) > getIncomePlanStatusIndex(best) ? status : best;
  }, getIncomePlanWorkflow()[0]);
  state.incomePlans = state.incomePlans.filter((plan) => !(plan.projectId === projectId && plan.autoGenerated));

  const project = getProjectById(projectId);
  if (!project) return;
  const total = numberValue(project.budget);
  if (total <= 0) return;
  const termDate = parseISODateAsUTC(project.actualEndDate) ? project.actualEndDate : project.endDate;
  const billingDate = addDaysToISODate(termDate, 10);
  if (!billingDate) return;
  const monthKey = billingDate.slice(0, 7);
  const previous = previousByDate.get(billingDate);
  state.incomePlans.push({
    id: previous?.id || crypto.randomUUID(),
    projectId: project.id,
    date: billingDate,
    milestone: `Ingreso previsto ${formatPlanMonthLabel(monthKey)}`,
    concept: "Ingreso previsto por facturación",
    amount: Math.max(0, Math.round(total * 100) / 100),
    workflowStatus: previousStatusByDate.get(billingDate) || fallbackStatus || getIncomePlanWorkflow()[0],
    autoGenerated: true,
  });
}

function normalizeProjectRateCurrency(value) {
  return value === "UF" ? "UF" : "CLP";
}

function normalizeProjectRateItem(raw = {}) {
  const rateCurrency = normalizeProjectRateCurrency(raw.rateCurrency || raw.currency);
  const rateValue = numberValue(raw.rateValue);
  const quantity = numberValue(raw.quantity);
  const ufValue = rateCurrency === "UF" ? numberValue(raw.ufValue) : 0;
  const activityName = String(raw.activityName || raw.name || "").trim() || "Actividad";
  const projectType = normalizeProjectTypeName(raw.projectType || raw.type);
  return {
    activityName,
    rateCurrency,
    rateValue,
    quantity,
    ufValue,
    projectType,
  };
}

function isValidRateItem(item = {}) {
  if (item.rateCurrency !== "UF" && item.rateCurrency !== "CLP") return false;
  if (numberValue(item.rateValue) <= 0) return false;
  if (numberValue(item.quantity) <= 0) return false;
  if (item.rateCurrency === "UF" && numberValue(item.ufValue) <= 0) return false;
  if (!normalizeProjectTypeName(item.projectType)) return false;
  return true;
}

function normalizeClientRateCatalog(raw = []) {
  if (!Array.isArray(raw)) return [];
  const catalog = new Map();
  raw.forEach((item) => {
    const normalized = normalizeProjectRateItem(item);
    if (!isValidRateItem(normalized)) return;
    const key = normalizeActivityKey(normalized.activityName);
    if (!key) return;
    catalog.set(key, normalized);
  });
  return [...catalog.values()];
}

function calculateProjectBudget(rateCurrency, rateValue, quantity, ufValue) {
  const normalizedCurrency = normalizeProjectRateCurrency(rateCurrency);
  const rate = numberValue(rateValue);
  const qty = numberValue(quantity);
  if (rate <= 0 || qty <= 0) return 0;
  if (normalizedCurrency === "UF") {
    const uf = numberValue(ufValue);
    if (uf <= 0) return 0;
    return rate * qty * uf;
  }
  return rate * qty;
}

function formatProjectRateValue(rateCurrency, rateValue) {
  const normalizedCurrency = normalizeProjectRateCurrency(rateCurrency);
  const rate = numberValue(rateValue);
  if (normalizedCurrency === "UF") {
    return new Intl.NumberFormat("es-CL", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 4,
    }).format(rate);
  }
  return formatCurrency(rate);
}

function calculateProjectRateItemsBudget(rateItems) {
  return Array.isArray(rateItems)
    ? rateItems.reduce(
        (total, item) => total + calculateProjectBudget(item.rateCurrency, item.rateValue, item.quantity, item.ufValue),
        0
      )
    : 0;
}

function getProjectRateItems(project) {
  const existing = Array.isArray(project?.rateItems) ? project.rateItems : [];
  const fallbackType = normalizeProjectTypeList(project?.projectTypes)[0] || "";
  const normalized = existing
    .map((item) => {
      const normalizedItem = normalizeProjectRateItem(item);
      if (!normalizedItem.projectType) normalizedItem.projectType = fallbackType;
      return normalizedItem;
    })
    .filter((item) => {
      if (item.rateValue <= 0 || item.quantity <= 0) return false;
      if (item.rateCurrency === "UF" && item.ufValue <= 0) return false;
      return true;
    });

  if (normalized.length) return normalized;

  const legacy = normalizeProjectRateItem({
    activityName: "Tarifa Base",
    rateCurrency: normalizeProjectRateCurrency(project?.rateCurrency),
    rateValue: numberValue(project?.rateValue),
    quantity: numberValue(project?.quantity) || 1,
    ufValue: numberValue(project?.ufValue),
  });

  if (legacy.rateValue > 0 && legacy.quantity > 0) return [legacy];
  if (legacy.rateCurrency === "UF" && legacy.rateValue > 0 && legacy.quantity > 0 && legacy.ufValue <= 0) {
    return [normalizeProjectRateItem({ ...legacy, ufValue: 1 })];
  }

  const budget = numberValue(project?.budget);
  if (budget > 0) {
    return [normalizeProjectRateItem({ activityName: "Tarifa Base", rateCurrency: "CLP", rateValue: budget, quantity: 1 })];
  }

  return [];
}

function getProjectRateItemsForStorage(project) {
  const normalized = getProjectRateItems(project);
  const fallbackType = normalizeProjectTypeList(project?.projectTypes)[0] || "";
  return normalized.map((item) => ({
    activityName: String(item.activityName || "").trim() || "Actividad",
    rateCurrency: normalizeProjectRateCurrency(item.rateCurrency),
    rateValue: numberValue(item.rateValue),
    quantity: numberValue(item.quantity),
    ufValue: normalizeProjectRateCurrency(item.rateCurrency) === "UF" ? numberValue(item.ufValue) : 0,
    projectType: normalizeProjectTypeName(item.projectType || fallbackType) || "",
  }));
}

function getProjectRateItemsForDisplay(project) {
  const normalized = getProjectRateItems(project);
  if (!normalized.length) {
    return [{ activityName: "Sin tarifa definida", rateCurrency: "CLP", rateValue: 0, quantity: 0, ufValue: 0, projectType: "" }];
  }
  return normalized;
}

function getSelectedProjectTypesFromForm() {
  if (!projectTypeSelect) return [];
  return uniqueSorted([...projectTypeSelect.selectedOptions].map((option) => normalizeProjectTypeName(option.value)));
}

function setSelectedProjectTypes(selected = []) {
  if (!projectTypeSelect) return;
  const target = new Set(normalizeProjectTypeList(selected));
  const options = Array.from(projectTypeSelect.options);
  options.forEach((option) => {
    option.selected = target.has(normalizeProjectTypeName(option.value));
  });
}

function renderProjectTypeSelect() {
  if (!projectTypeSelect) return;
  const selected = new Set(getSelectedProjectTypesFromForm());
  projectTypeSelect.innerHTML = "";
  const catalog = state.projectTypeCatalog.length ? [...state.projectTypeCatalog] : [...DEFAULT_PROJECT_TYPES];
  const normalizedCatalog = uniqueSorted(catalog.map(normalizeProjectTypeName).filter(Boolean));
  const hasSelection = selected.size > 0;
  normalizedCatalog.forEach((type, index) => {
    const option = document.createElement("option");
    option.value = type;
    option.textContent = type;
    option.selected = hasSelection ? selected.has(type) : index === 0;
    projectTypeSelect.appendChild(option);
  });
  if (!hasSelection && projectTypeSelect.options.length > 0) {
    projectTypeSelect.options[0].selected = true;
  }
}

function getProjectTypeOptionsForRateRows(projectTypes = []) {
  const selected = normalizeProjectTypeList(projectTypes);
  const all = normalizeProjectTypeList([...state.projectTypeCatalog, ...selected]);
  if (all.length) return all;
  return normalizeProjectTypeList(state.projectTypeCatalog);
}

function renderProjectTypeOptionsInRateRow(row, projectTypes = []) {
  if (!row) return;
  const select = row.querySelector(".project-rate-type");
  if (!select) return;
  const available = getProjectTypeOptionsForRateRows(projectTypes);
  const selected = normalizeProjectTypeName(select.value || available[0] || "");
  select.innerHTML = "";
  available.forEach((type) => {
    const option = document.createElement("option");
    option.value = type;
    option.textContent = type;
    option.selected = type.toLowerCase() === selected.toLowerCase();
    select.appendChild(option);
  });
}

function renderProjectTypeInline() {
  if (!quickProjectTypeInline || !projectTypeNameInput) return;
  quickProjectTypeInline.classList.add("is-visible");
  quickProjectTypeInline.hidden = false;
  projectTypeNameInput.value = "";
  projectTypeNameInput.focus();
}

function hideProjectTypeInline() {
  if (!quickProjectTypeInline || !projectTypeNameInput) return;
  quickProjectTypeInline.classList.remove("is-visible");
  quickProjectTypeInline.hidden = true;
  projectTypeNameInput.value = "";
}

function addProjectTypeFromQuickInput() {
  if (!projectTypeNameInput) return;
  const typeName = normalizeProjectTypeName(projectTypeNameInput.value);
  if (!typeName) {
    alert("Ingresa un nombre de tipo de proyecto.");
    return;
  }

  const created = addProjectType(typeName);
  if (!created) {
    alert("El tipo de proyecto ya existe o es invalido.");
    return;
  }
  renderProjectTypeSelect();
  const availableTypes = getProjectTypeOptionsForRateRows(normalizeProjectTypeList(getSelectedProjectTypesFromForm()));
  if (!getSelectedProjectTypesFromForm().length) {
    setSelectedProjectTypes([created]);
  } else if (availableTypes.includes(created)) {
    const selected = getSelectedProjectTypesFromForm();
    setSelectedProjectTypes([...selected, created]);
  }
  updateProjectRateItemRows();
  syncProjectBudgetPreview();
  save();
  hideProjectTypeInline();
}

function syncProjectRateItemTypeSelectors() {
  if (!projectRateItemsContainer) return;
  const selectedTypes = getSelectedProjectTypesFromForm();
  [...projectRateItemsContainer.querySelectorAll(".project-rate-item-row")].forEach((row) => {
    const rowType = normalizeProjectTypeName(row.querySelector(".project-rate-type")?.value);
    renderProjectTypeOptionsInRateRow(row, selectedTypes);
    const select = row.querySelector(".project-rate-type");
    if (select && rowType) {
      [...select.options].forEach((option) => {
        if (option.value.toLowerCase() === rowType.toLowerCase()) option.selected = true;
      });
    } else if (select && !select.value && select.options.length) {
      select.value = select.options[0].value;
    }
  });
}

function getProjectRateItemsFromForm() {
  if (!projectRateItemsContainer) return [];
  const selectedTypes = getSelectedProjectTypesFromForm();
  const defaultType = selectedTypes[0] || getProjectTypeOptionsForRateRows([])[0] || "";
  const rows = [...projectRateItemsContainer.querySelectorAll(".project-rate-item-row")];
  const items = rows
    .map((row) => {
      const currencyInput = row.querySelector(".project-rate-currency");
      const rateInput = row.querySelector(".project-rate-value");
      const quantityInput = row.querySelector(".project-rate-quantity");
      const ufInput = row.querySelector(".project-rate-uf");
      const nameInput = row.querySelector(".project-rate-name");
      const typeInput = row.querySelector(".project-rate-type");
      const rateCurrency = normalizeProjectRateCurrency(currencyInput?.value);
      const typed = normalizeProjectTypeName(typeInput?.value);
      return normalizeProjectRateItem({
        activityName: String(nameInput?.value || "").trim() || "Actividad",
        rateCurrency,
        rateValue: rateInput?.value,
        quantity: quantityInput?.value,
        ufValue: rateCurrency === "UF" ? ufInput?.value : 0,
        projectType: typed || defaultType,
      });
    })
    .filter((item) => isValidRateItem(item));

  return items;
}

function getProjectRateItemsSummary(project, maxItems = 3) {
  const items = getProjectRateItemsForDisplay(project);
  if (!items.length) {
    return "Sin tarifa definida";
  }
  const lines = items.slice(0, maxItems).map((item) => formatProjectRateItemLine(item));
  const extra = items.length - lines.length;
  if (extra > 0) {
    lines.push(`+${extra} tarifa${extra === 1 ? "" : "s"} adicional${extra === 1 ? "e" : "es"}`);
  }
  return lines.join(" | ");
}

function getProjectRateItemsCompactRate(project) {
  const items = getProjectRateItemsForDisplay(project);
  if (!items.length) return "Sin tarifa";
  if (items.length === 1) {
    const item = normalizeProjectRateItem(items[0]);
    const ufText = item.rateCurrency === "UF" && item.ufValue > 0 ? ` · UF ${formatProjectRateValue("UF", item.ufValue)} c/u` : "";
    return `${formatProjectRateValue(item.rateCurrency, item.rateValue)} ${item.rateCurrency}${ufText}`;
  }
  return `${items.length} tarifas`;
}

function getProjectRateItemsCompactQuantity(project) {
  return getProjectRateItemsForDisplay(project).reduce((sum, item) => sum + numberValue(item.quantity), 0);
}

function formatProjectRateItemLine(item) {
  const safeItem = normalizeProjectRateItem(item);
  const total = calculateProjectBudget(safeItem.rateCurrency, safeItem.rateValue, safeItem.quantity, safeItem.ufValue);
  const typeText = safeItem.projectType ? ` (${safeItem.projectType})` : "";
  const ufText = safeItem.rateCurrency === "UF" ? ` · UF ${formatProjectRateValue("UF", safeItem.ufValue)} cada unidad` : "";
  return `${safeItem.activityName}: ${formatProjectRateValue(safeItem.rateCurrency, safeItem.rateValue)} x ${safeItem.quantity}${ufText} = ${formatCurrency(total)}${typeText}`;
}

function syncProjectRateItemRow(row) {
  if (!row) return;
  const currencyInput = row.querySelector(".project-rate-currency");
  const ufInput = row.querySelector(".project-rate-uf");
  const rateInput = row.querySelector(".project-rate-value");
  if (!currencyInput || !ufInput) return;
  const isUf = normalizeProjectRateCurrency(currencyInput.value) === "UF";
  ufInput.disabled = !isUf;
  ufInput.required = isUf;
  if (!isUf) ufInput.value = "";
  if (rateInput) {
    if (isUf) {
      rateInput.value = String(numberValue(rateInput.value) || "");
    } else {
      rateInput.value = formatClpValue(rateInput.value);
    }
  }
}

function updateProjectRateItemRows() {
  if (!projectRateItemsContainer) return;
  const rows = [...projectRateItemsContainer.querySelectorAll(".project-rate-item-row")];
  if (!rows.length) {
    renderProjectRateItems([normalizeProjectRateItem({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 })]);
    return;
  }

  const selectedTypes = getSelectedProjectTypesFromForm();
  rows.forEach((row) => {
    syncProjectRateItemRow(row);
    renderProjectTypeOptionsInRateRow(row, selectedTypes);
  });
  const removeButtons = [...projectRateItemsContainer.querySelectorAll(".project-rate-item-remove")];
  if (removeButtons.length <= 1) {
    removeButtons.forEach((button) => (button.style.visibility = "hidden"));
  } else {
    removeButtons.forEach((button) => (button.style.visibility = "visible"));
  }
}

function renderProjectRateItemRow(item = {}) {
  const safeItem = normalizeProjectRateItem(item);
  const selectedTypes = getSelectedProjectTypesFromForm();
  const typeOptions = getProjectTypeOptionsForRateRows(selectedTypes);
  const normalizedType = normalizeProjectTypeName(safeItem.projectType);
  const normalizedSelectedType = normalizedType || typeOptions[0] || "";
  const rateValueDisplay =
    safeItem.rateCurrency === "CLP" ? formatClpValue(safeItem.rateValue) : String(safeItem.rateValue || "");
  const row = document.createElement("div");
  row.className = "project-rate-item-row";
  row.innerHTML = `
    <div class="rate-field" data-label="Actividad">
      <input
        class="project-rate-name"
        type="text"
        placeholder="Actividad o servicio"
        value="${safeItem.activityName.replaceAll('"', "&quot;")}"
        list="project-activity-list"
        required
      />
    </div>
    <div class="rate-field" data-label="Moneda">
      <select class="project-rate-currency">
        <option value="CLP" ${safeItem.rateCurrency === "CLP" ? "selected" : ""}>CLP</option>
        <option value="UF" ${safeItem.rateCurrency === "UF" ? "selected" : ""}>UF</option>
      </select>
    </div>
    <div class="rate-field" data-label="Tipo">
      <select class="project-rate-type">
        ${typeOptions
          .map(
            (option) => `
              <option value="${option.replaceAll('"', "&quot;")}" ${
              normalizeProjectTypeName(option).toLowerCase() === normalizedSelectedType.toLowerCase() ? "selected" : ""
            }>
                ${option}
              </option>
            `
          )
          .join("")}
      </select>
    </div>
    <div class="rate-field" data-label="Tarifa">
      <input
        class="project-rate-value"
        type="text"
        inputmode="decimal"
        list="project-rate-list"
        placeholder="Tarifa"
        value="${rateValueDisplay.replaceAll('"', "&quot;")}"
        required
      />
    </div>
    <div class="rate-field" data-label="Cantidad">
      <input
        class="project-rate-quantity"
        type="number"
        min="0"
        step="0.01"
        list="project-quantity-list"
        placeholder="Cantidad"
        value="${safeItem.quantity}"
        required
      />
    </div>
    <div class="rate-field" data-label="UF">
      <input
        class="project-rate-uf"
        type="number"
        min="0"
        step="0.0001"
        list="project-uf-list"
        placeholder="Valor UF"
        value="${safeItem.ufValue}"
        ${safeItem.rateCurrency === "UF" ? "required" : ""}
      />
    </div>
    <div class="rate-field action-field" data-label="Acción">
      <button type="button" class="action-inline secondary project-rate-item-remove">Quitar</button>
    </div>
  `;
  syncProjectRateItemRow(row);
  const rowTypeSelect = row.querySelector(".project-rate-type");
  if (rowTypeSelect && !rowTypeSelect.value && rowTypeSelect.options.length) {
    rowTypeSelect.value = rowTypeSelect.options[0].value;
  }
  return row;
}

function renderProjectRateItems(items = []) {
  if (!projectRateItemsContainer) return;
  const rows = items.length ? items : [normalizeProjectRateItem({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 0 })];
  projectRateItemsContainer.innerHTML = "";
  rows.forEach((item) => {
    projectRateItemsContainer.appendChild(renderProjectRateItemRow(item));
  });
  updateProjectRateItemRows();
}

function getClientRateTypeOptions() {
  const catalog = normalizeProjectTypeList(state.projectTypeCatalog);
  if (catalog.length) return catalog;
  return normalizeProjectTypeList(DEFAULT_PROJECT_TYPES);
}

function renderClientRateItemRow(item = {}) {
  const safeItem = normalizeProjectRateItem(item);
  const typeOptions = getClientRateTypeOptions();
  const normalizedType = normalizeProjectTypeName(safeItem.projectType);
  const selectedType = normalizedType || typeOptions[0] || "";
  const rateValueDisplay =
    safeItem.rateCurrency === "CLP" ? formatClpValue(safeItem.rateValue) : String(safeItem.rateValue || "");
  const row = document.createElement("div");
  row.className = "project-rate-item-row";
  row.innerHTML = `
    <div class="rate-field" data-label="Actividad">
      <input
        class="project-rate-name"
        type="text"
        placeholder="Actividad o servicio"
        value="${safeItem.activityName.replaceAll('"', "&quot;")}"
        list="project-activity-list"
        required
      />
    </div>
    <div class="rate-field" data-label="Moneda">
      <select class="project-rate-currency">
        <option value="CLP" ${safeItem.rateCurrency === "CLP" ? "selected" : ""}>CLP</option>
        <option value="UF" ${safeItem.rateCurrency === "UF" ? "selected" : ""}>UF</option>
      </select>
    </div>
    <div class="rate-field" data-label="Tipo">
      <select class="project-rate-type">
        ${typeOptions
          .map(
            (option) => `
              <option value="${option.replaceAll('"', "&quot;")}" ${
              normalizeProjectTypeName(option).toLowerCase() === selectedType.toLowerCase() ? "selected" : ""
            }>
                ${option}
              </option>
            `
          )
          .join("")}
      </select>
    </div>
    <div class="rate-field" data-label="Tarifa">
      <input
        class="project-rate-value"
        type="text"
        inputmode="decimal"
        list="project-rate-list"
        placeholder="Tarifa"
        value="${rateValueDisplay.replaceAll('"', "&quot;")}"
        required
      />
    </div>
    <div class="rate-field" data-label="Cantidad">
      <input
        class="project-rate-quantity"
        type="number"
        min="0"
        step="0.01"
        list="project-quantity-list"
        placeholder="Cantidad"
        value="${safeItem.quantity}"
        required
      />
    </div>
    <div class="rate-field" data-label="UF">
      <input
        class="project-rate-uf"
        type="number"
        min="0"
        step="0.0001"
        list="project-uf-list"
        placeholder="Valor UF"
        value="${safeItem.ufValue}"
        ${safeItem.rateCurrency === "UF" ? "required" : ""}
      />
    </div>
    <div class="rate-field action-field" data-label="Acción">
      <button type="button" class="action-inline secondary client-rate-item-remove">Quitar</button>
    </div>
  `;
  syncProjectRateItemRow(row);
  const rowTypeSelect = row.querySelector(".project-rate-type");
  if (rowTypeSelect && !rowTypeSelect.value && rowTypeSelect.options.length) {
    rowTypeSelect.value = rowTypeSelect.options[0].value;
  }
  return row;
}

function updateClientRateItemRows() {
  if (!clientRateItemsContainer) return;
  const rows = [...clientRateItemsContainer.querySelectorAll(".project-rate-item-row")];
  if (!rows.length) {
    renderClientRateItems([normalizeProjectRateItem({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 })]);
    return;
  }
  const typeOptions = getClientRateTypeOptions();
  rows.forEach((row) => {
    syncProjectRateItemRow(row);
    const select = row.querySelector(".project-rate-type");
    if (!select) return;
    const current = normalizeProjectTypeName(select.value);
    select.innerHTML = "";
    typeOptions.forEach((type) => {
      const option = document.createElement("option");
      option.value = type;
      option.textContent = type;
      option.selected = normalizeProjectTypeName(type).toLowerCase() === current.toLowerCase();
      select.appendChild(option);
    });
    if (!select.value && select.options.length) select.value = select.options[0].value;
  });

  const removeButtons = [...clientRateItemsContainer.querySelectorAll(".client-rate-item-remove")];
  if (removeButtons.length <= 1) {
    removeButtons.forEach((button) => (button.style.visibility = "hidden"));
  } else {
    removeButtons.forEach((button) => (button.style.visibility = "visible"));
  }
}

function renderClientRateItems(items = []) {
  if (!clientRateItemsContainer) return;
  const rows = items.length ? items : [normalizeProjectRateItem({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 })];
  clientRateItemsContainer.innerHTML = "";
  rows.forEach((item) => {
    clientRateItemsContainer.appendChild(renderClientRateItemRow(item));
  });
  updateClientRateItemRows();
}

function getClientRateItemsFromForm() {
  if (!clientRateItemsContainer) return [];
  const defaultType = getClientRateTypeOptions()[0] || "";
  const rows = [...clientRateItemsContainer.querySelectorAll(".project-rate-item-row")];
  return rows
    .map((row) => {
      const currencyInput = row.querySelector(".project-rate-currency");
      const rateInput = row.querySelector(".project-rate-value");
      const quantityInput = row.querySelector(".project-rate-quantity");
      const ufInput = row.querySelector(".project-rate-uf");
      const nameInput = row.querySelector(".project-rate-name");
      const typeInput = row.querySelector(".project-rate-type");
      const rateCurrency = normalizeProjectRateCurrency(currencyInput?.value);
      const typed = normalizeProjectTypeName(typeInput?.value);
      return normalizeProjectRateItem({
        activityName: String(nameInput?.value || "").trim() || "Actividad",
        rateCurrency,
        rateValue: rateInput?.value,
        quantity: quantityInput?.value,
        ufValue: rateCurrency === "UF" ? ufInput?.value : 0,
        projectType: typed || defaultType,
      });
    })
    .filter((item) => isValidRateItem(item));
}

function syncProjectBudgetPreview() {
  if (!projectBudgetInput) return;
  const rateItems = [];
  [...(projectRateItemsContainer?.querySelectorAll(".project-rate-item-row") || [])].forEach((row) => {
    const currency = normalizeProjectRateCurrency(row.querySelector(".project-rate-currency")?.value);
    rateItems.push(
      normalizeProjectRateItem({
        activityName: row.querySelector(".project-rate-name")?.value,
        rateCurrency: currency,
        rateValue: row.querySelector(".project-rate-value")?.value,
        quantity: row.querySelector(".project-rate-quantity")?.value,
        ufValue: currency === "UF" ? row.querySelector(".project-rate-uf")?.value : 0,
        projectType: row.querySelector(".project-rate-type")?.value,
      })
    );
  });
  const budget = calculateProjectRateItemsBudget(rateItems);
  projectBudgetInput.value = budget > 0 ? formatCurrency(Math.round(budget * 100) / 100) : "";
}

function syncProjectSchedulePreview() {
  if (!projectStartDateInput || !projectDurationInput || !projectEndDateInput) return;
  projectEndDateInput.value = calculateEndDateFromDuration(projectStartDateInput.value, projectDurationInput.value);
}

function resetProjectFormForCreate() {
  state.projectEditingId = "";
  if (projectModalTitle) projectModalTitle.textContent = "Nuevo Proyecto";
  if (projectSubmitBtn) projectSubmitBtn.textContent = "Guardar Proyecto";
  projectForm.reset();
  projectClientSelect.value = "";
  if (projectStatusSelect) projectStatusSelect.value = DEFAULT_PROJECT_STATUS;
  projectStartDateInput.valueAsDate = new Date();
  projectDurationInput.value = "1";
  renderProjectTypeSelect();
  renderProjectRegionSelect();
  renderProjectComunaSelect("");
  renderProjectActivityList("");
  if (projectTypeSelect && projectTypeSelect.options.length) {
    projectTypeSelect.options[0].selected = true;
  }
  if (projectActualEndInput) projectActualEndInput.value = "";
  hideProjectTypeInline();
  renderProjectRateItems([normalizeProjectRateItem({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 })]);
  syncProjectSchedulePreview();
  syncProjectBudgetPreview();
  renderAutoCostCenterPreview();
}

function resetExpenseFormForCreate() {
  state.expenseEditingId = "";
  if (expenseIdInput) expenseIdInput.value = "";
  if (expenseModalTitle) expenseModalTitle.textContent = "Nuevo Gasto";
  if (expenseSubmitBtn) expenseSubmitBtn.textContent = "Guardar Gasto";
  resetExpenseFormDefaults();
  if (expenseForm) expenseForm.reset();
  document.getElementById("expense-date").valueAsDate = new Date();
  expenseDueDateInput.valueAsDate = new Date();
  if (expenseClientSelect) expenseClientSelect.value = "";
}

function openExpenseModalForCreate() {
  if (!state.projects.length && !state.clients.length) {
    alert("Primero debes crear un cliente o un proyecto.");
    return;
  }
  resetExpenseFormForCreate();
  openModal(expenseModal);
}

function openExpenseModalForEdit(expenseId) {
  const expense = state.expenses.find((item) => item.id === expenseId);
  if (!expense) return;
  const project = getProjectById(expense.projectId);
  if (!project) return;

  state.expenseEditingId = expense.id;
  if (expenseIdInput) expenseIdInput.value = expense.id;
  if (expenseModalTitle) expenseModalTitle.textContent = "Editar Gasto";
  if (expenseSubmitBtn) expenseSubmitBtn.textContent = "Guardar Cambios";

  expenseForm.reset();
  document.getElementById("expense-date").value = expense.date || "";
  expenseDueDateInput.value = expense.dueDate || expense.date || "";
  projectSelect.value = expense.projectId || "";
  expenseImputationTypeSelect.value = normalizeExpenseImputationType(expense.imputationType);
  if (expenseClientSelect) {
    const fallbackClientId = project?.clientId || "";
    expenseClientSelect.value = expense.clientId || fallbackClientId || "";
  }
  maybeApplyExpenseImputationSuggestion();
  syncExpenseImputationTarget();
  expenseTypeSelect.value = expense.type || "Otro";
  expenseCategorySelect.value = expense.category || state.categories[0] || "";
  renderExpenseSubcategorySuggestions();
  expenseSubcategoryInput.value = expense.subcategory || "";
  expenseDescriptionInput.value = expense.description || "";
  expenseAmountInput.value = formatClpValue(expense.amount ?? "");
  expenseOwnerInput.value = expense.owner || "";
  expenseStatusSelect.value = expense.status === "Pagado" ? "Pagado" : "Pendiente";
  syncExpensePaymentField();
  expensePaymentDateInput.value = expense.paymentDate || "";
  if (expenseStatusSelect.value === "Pagado" && !expensePaymentDateInput.value) {
    expensePaymentDateInput.valueAsDate = new Date();
  }
  openModal(expenseModal);
}

function resetIncomeFormForCreate() {
  state.incomeEditingId = "";
  if (incomeIdInput) incomeIdInput.value = "";
  if (incomeModalTitle) incomeModalTitle.textContent = "Nuevo Ingreso Cliente";
  if (incomeSubmitBtn) incomeSubmitBtn.textContent = "Guardar Ingreso";
  if (incomeForm) incomeForm.reset();
  if (!state.projects.length) return;
  if (!incomeProjectSelect.value) incomeProjectSelect.value = state.projects[0].id;
  const project = getProjectById(incomeProjectSelect.value);
  incomeClientInput.value = project ? getProjectClientName(project) : "";
}

function openIncomeModalForCreate() {
  if (!state.projects.length) {
    alert("Primero debes crear un proyecto.");
    return;
  }
  resetIncomeFormForCreate();
  document.getElementById("income-date").valueAsDate = new Date();
  document.getElementById("income-due-date").valueAsDate = new Date();
  openModal(incomeModal);
}

function openIncomeModalForEdit(incomeId) {
  const income = state.incomes.find((item) => item.id === incomeId);
  if (!income) return;
  const project = getProjectById(income.projectId);
  if (!project) return;

  state.incomeEditingId = income.id;
  if (incomeIdInput) incomeIdInput.value = income.id;
  if (incomeModalTitle) incomeModalTitle.textContent = "Editar Ingreso";
  if (incomeSubmitBtn) incomeSubmitBtn.textContent = "Guardar Cambios";

  incomeProjectSelect.value = income.projectId || "";
  document.getElementById("income-date").value = income.date || "";
  incomeClientInput.value = getProjectClientName(project);
  document.getElementById("income-document").value = income.documentNumber || "";
  document.getElementById("income-concept").value = income.concept || "";
  document.getElementById("income-amount").value = formatClpValue(income.amount ?? "");
  document.getElementById("income-due-date").value = income.dueDate || "";
  document.getElementById("income-status").value = income.status || "Pendiente";
  document.getElementById("income-payment-date").value = income.paymentDate || "";
  document.getElementById("income-payment-method").value = income.paymentMethod || "";
  document.getElementById("income-contact").value = income.contactPerson || "";
  openModal(incomeModal);
}

function resetClientFormForCreate() {
  state.clientEditingId = "";
  if (clientIdInput) clientIdInput.value = "";
  if (clientModalTitle) clientModalTitle.textContent = "Nuevo Cliente Comercial";
  if (clientSubmitBtn) clientSubmitBtn.textContent = "Guardar Cliente";
  if (clientForm) clientForm.reset();
}

function openClientModalForCreate() {
  resetClientFormForCreate();
  openModal(clientModal);
}

function openClientModalForEdit(clientId) {
  const client = getClientById(clientId);
  if (!client) return;
  state.clientEditingId = client.id;
  if (clientIdInput) clientIdInput.value = client.id;
  if (clientModalTitle) clientModalTitle.textContent = "Editar Cliente";
  if (clientSubmitBtn) clientSubmitBtn.textContent = "Guardar Cambios";

  document.getElementById("client-business-name").value = client.businessName || "";
  document.getElementById("client-rut").value = client.rut || "";
  document.getElementById("client-business-line").value = client.businessLine || "";
  document.getElementById("client-address").value = client.address || "";
  document.getElementById("client-city").value = client.city || "";
  document.getElementById("client-email").value = client.email || "";
  document.getElementById("client-phone").value = client.phone || "";
  document.getElementById("client-contact-name").value = client.contactName || "";
  document.getElementById("client-payment-terms").value = client.paymentTerms || "";
  openModal(clientModal);
}

function resetClientRateForm() {
  state.clientRateEditingId = "";
  if (clientRateClientIdInput) clientRateClientIdInput.value = "";
  if (clientRateClientNameInput) clientRateClientNameInput.value = "";
  renderClientRateItems([]);
}

function openClientRateModal(clientId) {
  const client = getClientById(clientId);
  if (!client) return;
  state.clientRateEditingId = client.id;
  if (clientRateClientIdInput) clientRateClientIdInput.value = client.id;
  if (clientRateClientNameInput) clientRateClientNameInput.value = client.businessName || "";
  renderProjectActivityList(client.id);
  renderClientRateItems(normalizeClientRateCatalog(client.rateCatalog));
  openModal(clientRateModal);
}

function resetPlanExpenseFormForCreate() {
  state.expensePlanEditingId = "";
  if (planExpenseIdInput) planExpenseIdInput.value = "";
  if (planExpenseModalTitle) planExpenseModalTitle.textContent = "Planificar Gasto";
  if (planExpenseSubmitBtn) planExpenseSubmitBtn.textContent = "Guardar Plan";
  planExpenseForm.reset();
  if (!state.projects.length) return;
  if (!planExpenseProjectSelect.value && state.projects.length) {
    planExpenseProjectSelect.value = state.projects[0].id;
  }
  document.getElementById("plan-expense-date").valueAsDate = new Date();
}

function openPlanExpenseModalForCreate() {
  if (!state.projects.length) {
    alert("Primero debes crear un proyecto.");
    return;
  }
  resetPlanExpenseFormForCreate();
  openModal(planExpenseModal);
}

function openPlanExpenseModalForEdit(planId) {
  const plan = state.expensePlans.find((item) => item.id === planId);
  if (!plan) return;

  state.expensePlanEditingId = plan.id;
  if (planExpenseIdInput) planExpenseIdInput.value = plan.id;
  if (planExpenseModalTitle) planExpenseModalTitle.textContent = "Editar Plan de Gasto";
  if (planExpenseSubmitBtn) planExpenseSubmitBtn.textContent = "Guardar Cambios";
  planExpenseProjectSelect.value = plan.projectId || "";
  document.getElementById("plan-expense-date").value = plan.date || "";
  planExpenseCategorySelect.value = findCategoryByName(plan.category) || planExpenseCategorySelect.value;
  document.getElementById("plan-expense-concept").value = plan.concept || "";
  document.getElementById("plan-expense-owner").value = plan.owner || "";
  document.getElementById("plan-expense-amount").value = formatClpValue(plan.amount ?? "");
  openModal(planExpenseModal);
}

function openProjectModalForCreate() {
  if (!state.clients.length) {
    alert("Primero debes crear un cliente comercial.");
    openClientModalForCreate();
    return;
  }
  resetProjectFormForCreate();
  hideProjectTypeInline();
  renderProjectTypeSelect();
  openModal(projectModal);
}

function openProjectModalForEdit(projectId) {
  const project = getProjectById(projectId);
  if (!project) return;

  state.projectEditingId = project.id;
  if (projectModalTitle) projectModalTitle.textContent = "Editar Proyecto";
  if (projectSubmitBtn) projectSubmitBtn.textContent = "Guardar Cambios";

  document.getElementById("project-name").value = project.name || "";
  projectClientSelect.value = project.clientId || "";
  if (projectStatusSelect) projectStatusSelect.value = normalizeProjectStatus(project.status);
  projectStartDateInput.value = project.startDate || "";
  projectDurationInput.value = String(Math.max(1, Math.round(numberValue(project.durationDays) || 1)));
  syncProjectSchedulePreview();
  if (projectActualEndInput) projectActualEndInput.value = project.actualEndDate || "";
  renderProjectRegionSelect(project.region);
  renderProjectComunaSelect(project.region, project.comuna);
  renderProjectActivityList(project.clientId);
  renderProjectTypeSelect();
  setSelectedProjectTypes(project.projectTypes || []);
  renderProjectRateItems(getProjectRateItems(project));
  syncProjectRateItemTypeSelectors();
  syncProjectBudgetPreview();
  renderAutoCostCenterPreview();
  hideProjectTypeInline();
  openModal(projectModal);
}

function normalizeOperationalView(value) {
  const allowed = ["proyectos", "gastos", "ingresos", "todo"];
  return allowed.includes(value) ? value : "gastos";
}

function matchesOperationalGroup(rawGroups, selectedView) {
  const groups = String(rawGroups || "")
    .split(",")
    .map((item) => item.trim().toLowerCase())
    .filter(Boolean);
  if (!groups.length) return true;
  if (selectedView === "todo") return true;
  return groups.includes("todo") || groups.includes(selectedView);
}

function applyOperationalView() {
  const selectedView = normalizeOperationalView(state.operationalView);
  state.operationalView = selectedView;

  operationalViewButtons.forEach((button) => {
    const isActive = button.dataset.operationalView === selectedView;
    button.classList.toggle("active", isActive);
  });

  operationalSections.forEach((section) => {
    const show = matchesOperationalGroup(section.dataset.operationalGroup, selectedView);
    section.classList.toggle("operational-hidden", !show);
  });

  quickActionButtons.forEach((button) => {
    const show = matchesOperationalGroup(button.dataset.quickActionGroup, selectedView);
    button.classList.toggle("operational-hidden", !show);
  });
}

function sanitizeFilename(value) {
  return value.replace(/[^a-zA-Z0-9-_]/g, "_");
}

function uniqueSorted(items) {
  return [...new Set(items.filter(Boolean).map((item) => String(item).trim()).filter(Boolean))].sort((a, b) =>
    a.localeCompare(b, "es", { sensitivity: "base" })
  );
}

function normalizeProjectTypeName(value) {
  return String(value || "").trim();
}

function findProjectTypeByName(value) {
  const normalized = normalizeProjectTypeName(value).toLowerCase();
  return state.projectTypeCatalog.find((type) => normalizeProjectTypeName(type).toLowerCase() === normalized);
}

function addProjectType(typeName) {
  const normalized = normalizeProjectTypeName(typeName);
  if (!normalized) return "";
  const existing = findProjectTypeByName(normalized);
  if (existing) return existing;
  state.projectTypeCatalog.push(normalized);
  state.projectTypeCatalog = uniqueSorted(state.projectTypeCatalog);
  return normalized;
}

function normalizeProjectTypeList(raw = []) {
  return uniqueSorted(Array.isArray(raw) ? raw.map(normalizeProjectTypeName).filter(Boolean) : []);
}

function normalizeProjectStatus(value) {
  const normalized = String(value || "").trim();
  const found = PROJECT_STATUS_OPTIONS.find((status) => status.toLowerCase() === normalized.toLowerCase());
  return found || DEFAULT_PROJECT_STATUS;
}

function normalizeIncomePlanStatus(value) {
  const normalized = String(value || "").trim();
  const workflow = getIncomePlanWorkflow();
  const found = workflow.find((status) => status.toLowerCase() === normalized.toLowerCase());
  return found || workflow[0];
}

function getIncomePlanStatusIndex(status) {
  const normalized = normalizeIncomePlanStatus(status);
  return getIncomePlanWorkflow().findIndex((item) => item.toLowerCase() === normalized.toLowerCase());
}

function getIncomePlanNextStatus(status) {
  const index = getIncomePlanStatusIndex(status);
  const workflow = getIncomePlanWorkflow();
  if (index < 0 || index >= workflow.length - 1) return null;
  return workflow[index + 1];
}

function getIncomePlanPrevStatus(status) {
  const index = getIncomePlanStatusIndex(status);
  if (index <= 0) return null;
  return getIncomePlanWorkflow()[index - 1];
}

function getIncomePlanStatusClass(status) {
  const workflow = getIncomePlanWorkflow();
  const index = getIncomePlanStatusIndex(status);
  if (index === workflow.length - 1) return "status-positive";
  if (index === workflow.length - 2 && workflow.length > 1) return "status-info";
  if (index >= 1) return "status-warning";
  return "status-neutral";
}

function isIncomePlanPending(plan) {
  const workflow = getIncomePlanWorkflow();
  if (workflow.length <= 1) return true;
  const normalized = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
  const index = workflow.findIndex((status) => status.toLowerCase() === normalized.toLowerCase());
  const doneThreshold = workflow.length >= 3 ? workflow.length - 2 : workflow.length - 1;
  return index < doneThreshold;
}

function renderDatalistOptions(element, values) {
  element.innerHTML = "";
  values.forEach((value) => {
    const option = document.createElement("option");
    option.value = value;
    element.appendChild(option);
  });
}

function normalizeActivityKey(value) {
  return normalizeLocationKey(value);
}

function getClientRateCatalog(clientId) {
  const catalog = new Map();
  if (!clientId) return catalog;
  const client = getClientById(clientId);
  const clientCatalog = normalizeClientRateCatalog(client?.rateCatalog || []);
  clientCatalog.forEach((item) => {
    const name = String(item.activityName || "").trim();
    if (!name) return;
    const key = normalizeActivityKey(name);
    if (!key) return;
    catalog.set(key, normalizeProjectRateItem({ ...item, activityName: name }));
  });

  const projects = state.projects.filter((project) => project.clientId === clientId);
  projects.forEach((project) => {
    const items = getProjectRateItems(project);
    items.forEach((item) => {
      const name = String(item.activityName || "").trim();
      if (!name) return;
      const key = normalizeActivityKey(name);
      if (!key) return;
      if (!catalog.has(key)) {
        catalog.set(key, normalizeProjectRateItem({ ...item, activityName: name }));
      }
    });
  });
  return catalog;
}

function getProjectRateCatalogForClient(clientId) {
  const catalog = new Map();
  if (!clientId) return catalog;
  const projects = state.projects.filter((project) => project.clientId === clientId);
  projects.forEach((project) => {
    const items = getProjectRateItems(project);
    items.forEach((item) => {
      const name = String(item.activityName || "").trim();
      if (!name) return;
      const key = normalizeActivityKey(name);
      if (!key) return;
      catalog.set(key, normalizeProjectRateItem({ ...item, activityName: name }));
    });
  });
  return catalog;
}

function mergeRateCatalogs(existingItems = [], projectItems = []) {
  const map = new Map();
  normalizeClientRateCatalog(existingItems).forEach((item) => {
    const key = normalizeActivityKey(item.activityName);
    if (!key) return;
    map.set(key, item);
  });
  normalizeClientRateCatalog(projectItems).forEach((item) => {
    const key = normalizeActivityKey(item.activityName);
    if (!key) return;
    if (!map.has(key)) map.set(key, item);
  });
  return [...map.values()];
}

function renderProjectActivityList(clientId) {
  if (!projectActivityList) return;
  const catalog = getClientRateCatalog(clientId);
  const names = [...catalog.values()]
    .map((item) => String(item.activityName || "").trim())
    .filter(Boolean)
    .sort((a, b) => a.localeCompare(b, "es", { sensitivity: "base" }));
  projectActivityList.innerHTML = "";
  names.forEach((name) => {
    const option = document.createElement("option");
    option.value = name;
    projectActivityList.appendChild(option);
  });
}

function applyClientRateToRow(row, clientId) {
  if (!row || !clientId) return;
  const nameInput = row.querySelector(".project-rate-name");
  const activityName = String(nameInput?.value || "").trim();
  if (!activityName) return;
  const catalog = getClientRateCatalog(clientId);
  const key = normalizeActivityKey(activityName);
  const match = catalog.get(key);
  if (!match) return;

  const currencyInput = row.querySelector(".project-rate-currency");
  const rateInput = row.querySelector(".project-rate-value");
  const quantityInput = row.querySelector(".project-rate-quantity");
  const ufInput = row.querySelector(".project-rate-uf");
  const typeSelect = row.querySelector(".project-rate-type");

  if (currencyInput) currencyInput.value = normalizeProjectRateCurrency(match.rateCurrency);
  if (rateInput) {
    rateInput.value =
      normalizeProjectRateCurrency(match.rateCurrency) === "CLP"
        ? formatClpValue(match.rateValue)
        : String(match.rateValue || "");
  }
  if (quantityInput) quantityInput.value = String(numberValue(match.quantity) || "");
  if (ufInput) ufInput.value = normalizeProjectRateCurrency(match.rateCurrency) === "UF" ? String(match.ufValue || "") : "";
  if (typeSelect && match.projectType) {
    const normalized = normalizeProjectTypeName(match.projectType);
    const option = [...typeSelect.options].find(
      (item) => normalizeProjectTypeName(item.value).toLowerCase() === normalized.toLowerCase()
    );
    if (option) typeSelect.value = option.value;
  }
  syncProjectRateItemRow(row);
  syncProjectBudgetPreview();
}

function applyClientRatesToAllRows(clientId) {
  if (!projectRateItemsContainer) return;
  const rows = [...projectRateItemsContainer.querySelectorAll(".project-rate-item-row")];
  rows.forEach((row) => applyClientRateToRow(row, clientId));
}

function cloneDefaultSubcategories() {
  return Object.fromEntries(
    Object.entries(DEFAULT_SUBCATEGORIES).map(([category, subcategories]) => [
      category,
      Array.isArray(subcategories) ? [...subcategories] : [],
    ])
  );
}

function normalizeRut(value) {
  return String(value || "")
    .trim()
    .toUpperCase()
    .replace(/\s+/g, "");
}

function createClientRecord(data) {
  return {
    id: data.id || crypto.randomUUID(),
    businessName: String(data.businessName || "").trim(),
    costCenter: normalizeCostCenterCode(data.costCenter),
    rut: normalizeRut(data.rut),
    businessLine: String(data.businessLine || "").trim(),
    address: String(data.address || "").trim(),
    city: String(data.city || "").trim(),
    email: String(data.email || "").trim(),
    phone: String(data.phone || "").trim(),
    contactName: String(data.contactName || "").trim(),
    paymentTerms: String(data.paymentTerms || "").trim(),
    rateCatalog: normalizeClientRateCatalog(data.rateCatalog),
  };
}

function openModal(modal) {
  if (!modal) return;
  if (typeof modal.showModal === "function") {
    modal.showModal();
  }
}

function closeModal(modal) {
  if (!modal || !modal.open) return;
  modal.close();
}

function hasBusinessDataPayload(payload) {
  if (!payload || typeof payload !== "object" || Array.isArray(payload)) return false;
  const keys = ["clients", "projects", "expenses", "incomes", "incomePlans", "expensePlans"];
  return keys.some((key) => Array.isArray(payload[key]) && payload[key].length > 0);
}

async function fetchCanonicalStateSnapshot() {
  const apiBase = String(window.CONTROL_GASTOS_API_URL || "").trim().replace(/\/+$/, "");
  const scopeKey = String(window.CONTROL_GASTOS_SCOPE_KEY || "").trim() || "operaciones";
  if (!apiBase) return null;

  try {
    const response = await fetch(`${apiBase}/state?_cgts=${Date.now()}`, {
      cache: "no-store",
      headers: {
        Accept: "application/json",
        "X-App-Scope": scopeKey,
      },
    });
    if (!response.ok) return null;
    const data = await response.json();
    const payload = data && typeof data === "object" ? data.state : null;
    if (payload && typeof payload === "object" && !Array.isArray(payload)) {
      return payload;
    }
  } catch {
    return null;
  }

  return null;
}

function save() {
  const payload = JSON.parse(JSON.stringify(state));
  if (window.controlGastosDb?.saveState) {
    window.controlGastosDb.saveState(payload);
    return;
  }
  localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
}

async function syncFromBrowserToDb() {
  if (!window.controlGastosDb?.syncStateFromBrowser) {
    alert("Sincronización no disponible en esta sesión.");
    return;
  }

  if (syncBrowserToDbBtn) {
    syncBrowserToDbBtn.disabled = true;
    syncBrowserToDbBtn.textContent = "Sincronizando...";
  }

  try {
    const payload = await window.controlGastosDb.syncStateFromBrowser();
    if (!payload || typeof payload !== "object") {
      throw new Error("Respuesta de sincronización inválida.");
    }
    load(payload);
    renderAll();
    alert("Datos del navegador cargados correctamente a la base.");
    await verifyDatabaseSync();
  } catch {
    alert("No se pudo conectar a PostgreSQL. Manteniendo cambios en navegador.");
  } finally {
    if (syncBrowserToDbBtn) {
      syncBrowserToDbBtn.disabled = false;
      syncBrowserToDbBtn.textContent = "Cargar del navegador";
    }
  }
}

async function verifyDatabaseSync() {
  const previousLabel = verifyDbSyncBtn ? verifyDbSyncBtn.textContent : "Verificar sincronización";
  if (verifyDbSyncBtn) {
    verifyDbSyncBtn.disabled = true;
    verifyDbSyncBtn.textContent = "Verificando...";
  }

  try {
    const localCounts = getCountsFromState(state);
    if (!window.controlGastosDb?.syncState) {
      lastVerification = {
        local: localCounts,
        db: null,
        status: "Sin API disponible en esta sesión.",
      };
      renderVerificationCards();
      return;
    }

    const remoteState = await window.controlGastosDb.syncState();
    const dbCounts = getCountsFromState(remoteState);
    lastVerification = {
      local: localCounts,
      db: dbCounts,
      status: `Base: ${window.controlGastosDb.getMode?.() === "remote" ? "conectada" : "offline/local"} · Última verificación: ${new Date().toLocaleString("es-CL")}`,
    };
    load(remoteState);
    renderAll();
  } catch {
    const localCounts = getCountsFromState(state);
    lastVerification = {
      local: localCounts,
      db: null,
      status: "No se pudo verificar la base en este momento.",
    };
    renderVerificationCards();
  } finally {
    if (verifyDbSyncBtn) {
      verifyDbSyncBtn.disabled = false;
      verifyDbSyncBtn.textContent = previousLabel || "Verificar sincronización";
    }
  }
}

function normalizeCategoryName(value) {
  return String(value || "").trim();
}

function findCategoryByName(value) {
  const normalized = normalizeCategoryName(value).toLowerCase();
  return state.categories.find((category) => category.toLowerCase() === normalized);
}

function addCategory(categoryName) {
  const normalized = normalizeCategoryName(categoryName);
  if (!normalized) return false;
  if (findCategoryByName(normalized)) return false;
  state.categories.push(normalized);
  return true;
}

function ensureCategoryInSubcategoryMap(categoryName) {
  const category = findCategoryByName(categoryName) || normalizeCategoryName(categoryName);
  if (!category) return "";
  if (!state.subcategoriesByCategory || typeof state.subcategoriesByCategory !== "object") {
    state.subcategoriesByCategory = {};
  }
  if (!Array.isArray(state.subcategoriesByCategory[category])) {
    state.subcategoriesByCategory[category] = [];
  }
  return category;
}

function addSubcategoryToCategory(categoryName, subcategoryName) {
  const category = ensureCategoryInSubcategoryMap(categoryName);
  const subcategory = String(subcategoryName || "").trim();
  if (!category || !subcategory) return false;
  const list = state.subcategoriesByCategory[category];
  if (list.some((item) => item.toLowerCase() === subcategory.toLowerCase())) return false;
  list.push(subcategory);
  state.subcategoriesByCategory[category] = uniqueSorted(list);
  return true;
}

function getCategorySubcategories(categoryName) {
  const category = findCategoryByName(categoryName) || normalizeCategoryName(categoryName);
  if (!category) return [];
  if (!state.subcategoriesByCategory || typeof state.subcategoriesByCategory !== "object") return [];
  const configured = Array.isArray(state.subcategoriesByCategory[category]) ? state.subcategoriesByCategory[category] : [];
  const usedInExpenses = state.expenses
    .filter((expense) => expense.category === category)
    .map((expense) => String(expense.subcategory || "").trim())
    .filter(Boolean);
  return uniqueSorted([...configured, ...usedInExpenses]);
}

function ensureCategories() {
  const base = Array.isArray(state.categories) ? state.categories : [];
  const withDefaults = [...DEFAULT_CATEGORIES, ...base, ...state.expenses.map((expense) => expense.category)];
  const deduped = [];
  withDefaults.forEach((category) => {
    const normalized = normalizeCategoryName(category);
    if (!normalized) return;
    if (!deduped.some((item) => item.toLowerCase() === normalized.toLowerCase())) {
      deduped.push(normalized);
    }
  });
  state.categories = deduped;
  if (!findCategoryByName(state.selectedCategory)) {
    state.selectedCategory = state.categories[0] || "RRHH";
  } else {
    state.selectedCategory = findCategoryByName(state.selectedCategory);
  }
}

function ensureSubcategories() {
  const source =
    state.subcategoriesByCategory && typeof state.subcategoriesByCategory === "object" ? state.subcategoriesByCategory : {};
  const merged = {};

  state.categories.forEach((category) => {
    merged[category] = [];
  });

  const addToMerged = (categoryName, subcategoryName) => {
    const category = findCategoryByName(categoryName) || normalizeCategoryName(categoryName);
    const subcategory = String(subcategoryName || "").trim();
    if (!category || !subcategory) return;
    if (!Array.isArray(merged[category])) merged[category] = [];
    if (!merged[category].some((item) => item.toLowerCase() === subcategory.toLowerCase())) {
      merged[category].push(subcategory);
    }
  };

  Object.entries(DEFAULT_SUBCATEGORIES).forEach(([category, subcategories]) => {
    const resolvedCategory = findCategoryByName(category) || (addCategory(category) ? category : findCategoryByName(category));
    if (!resolvedCategory) return;
    if (!Array.isArray(merged[resolvedCategory])) merged[resolvedCategory] = [];
    (Array.isArray(subcategories) ? subcategories : []).forEach((subcategory) => addToMerged(resolvedCategory, subcategory));
  });

  Object.entries(source).forEach(([category, subcategories]) => {
    const resolvedCategory = findCategoryByName(category) || (addCategory(category) ? category : findCategoryByName(category));
    if (!resolvedCategory) return;
    if (!Array.isArray(merged[resolvedCategory])) merged[resolvedCategory] = [];
    (Array.isArray(subcategories) ? subcategories : []).forEach((subcategory) => addToMerged(resolvedCategory, subcategory));
  });

  state.expenses.forEach((expense) => {
    addToMerged(expense.category, expense.subcategory);
  });

  Object.keys(merged).forEach((category) => {
    merged[category] = uniqueSorted(merged[category]);
  });

  state.subcategoriesByCategory = merged;
}

function getClientById(clientId) {
  return state.clients.find((client) => client.id === clientId);
}

function getClientName(clientId) {
  return getClientById(clientId)?.businessName || "Sin cliente";
}

function findClientByRutOrName(rut, businessName) {
  const normalizedRut = normalizeRut(rut);
  const normalizedName = String(businessName || "")
    .trim()
    .toLowerCase();
  return state.clients.find((client) => {
    const sameRut = normalizedRut && normalizeRut(client.rut) && normalizeRut(client.rut) === normalizedRut;
    const sameName = normalizedName && client.businessName.toLowerCase() === normalizedName;
    return sameRut || sameName;
  });
}

function findClientByCostCenter(costCenter) {
  const normalized = normalizeCostCenterCode(costCenter);
  if (!normalized) return null;
  return state.clients.find((client) => normalizeCostCenterCode(client.costCenter) === normalized) || null;
}

function ensureClients() {
  const normalizedClients = Array.isArray(state.clients) ? state.clients.map((client) => createClientRecord(client)) : [];

  const projectClients = state.projects
    .map((project) => String(project.clientName || "").trim())
    .filter(Boolean)
    .map((name) => ({ businessName: name }));

  const incomeClients = state.incomes
    .map((income) => String(income.clientName || "").trim())
    .filter(Boolean)
    .map((name) => ({ businessName: name }));

  const merged = [...normalizedClients];
  state.clients = merged;
  [...projectClients, ...incomeClients].forEach((candidate) => {
    if (!findClientByRutOrName(candidate.rut, candidate.businessName)) {
      merged.push(createClientRecord(candidate));
      state.clients = merged;
    }
  });

  state.clients = merged.filter((client) => client.businessName);
}

function ensureProjectFields() {
  state.projects.forEach((project) => {
    if (!project.startDate) project.startDate = "";
    project.status = normalizeProjectStatus(project.status);
    project.projectTypes = normalizeProjectTypeList(project.projectTypes || []);
    const resolvedRegion = resolveRegionName(project.region);
    project.region = resolvedRegion;
    project.comuna = resolveComunaName(resolvedRegion, project.comuna);
    const explicitDuration = Math.round(numberValue(project.durationDays));
    const derivedDuration = calculateDurationDays(project.startDate, project.endDate);
    const durationDays = explicitDuration > 0 ? explicitDuration : derivedDuration;
    project.durationDays = durationDays > 0 ? durationDays : 0;
    project.endDate =
      project.startDate && project.durationDays > 0
        ? calculateEndDateFromDuration(project.startDate, project.durationDays)
        : "";
    project.actualEndDate = parseISODateAsUTC(project.actualEndDate) ? project.actualEndDate : "";
    if (project.actualEndDate && project.startDate && project.actualEndDate < project.startDate) {
      project.actualEndDate = "";
    }
    if (project.clientId) project.clientName = getClientName(project.clientId);

    const parsedRateItems = getProjectRateItems(project);
    if (parsedRateItems.length) {
      project.rateItems = getProjectRateItemsForStorage(project);
      const parsedRateTypes = normalizeProjectTypeList(parsedRateItems.map((item) => item.projectType));
      project.projectTypes = normalizeProjectTypeList([...project.projectTypes, ...parsedRateTypes]);
      if (!project.projectTypes.length && parsedRateItems[0]?.projectType) {
        project.projectTypes = [parsedRateItems[0].projectType];
      }
      if (!project.projectTypes.length && state.projectTypeCatalog[0]) {
        project.projectTypes = [state.projectTypeCatalog[0]];
      }
      const primary = parsedRateItems[0];
      project.rateCurrency = normalizeProjectRateCurrency(primary.rateCurrency);
      project.rateValue = numberValue(primary.rateValue);
      project.quantity = numberValue(primary.quantity);
      project.ufValue = normalizeProjectRateCurrency(primary.rateCurrency) === "UF" ? numberValue(primary.ufValue) : 0;
      const calculatedBudget = calculateProjectRateItemsBudget(parsedRateItems);
      project.budget = calculatedBudget > 0 ? calculatedBudget : numberValue(project.budget);
    } else {
      project.rateItems = [];
      if (!project.projectTypes.length && state.projectTypeCatalog[0]) {
        project.projectTypes = [state.projectTypeCatalog[0]];
      }
      project.rateCurrency = normalizeProjectRateCurrency(project.rateCurrency);
      project.rateValue = numberValue(project.rateValue);
      project.quantity = numberValue(project.quantity) || 1;
      project.ufValue = project.rateCurrency === "UF" ? numberValue(project.ufValue) : 0;
      project.budget = numberValue(project.budget);
    }
  });
}

function ensureProjectTypeCatalog() {
  const base = Array.isArray(state.projectTypeCatalog) ? state.projectTypeCatalog : [];
  const fromProjects = state.projects.flatMap((project) => normalizeProjectTypeList(project.projectTypes || []));
  state.projectTypeCatalog = normalizeProjectTypeList([...DEFAULT_PROJECT_TYPES, ...base, ...fromProjects]);
}

function ensureProjectClientLinks() {
  state.projects.forEach((project) => {
    if (!project.clientId || !getClientById(project.clientId)) {
      const found = findClientByRutOrName("", project.clientName || "");
      if (found) project.clientId = found.id;
      if (!project.clientId && state.clients.length) project.clientId = state.clients[0].id;
    }
    if (project.clientId) project.clientName = getClientName(project.clientId);
  });
}

function ensureIncomeFields() {
  state.incomes.forEach((income) => {
    const project = getProjectById(income.projectId);
    if (!income.clientId) income.clientId = project?.clientId || "";
    if (!income.clientName) income.clientName = getClientName(income.clientId);
    if (!income.clientId) {
      const found = findClientByRutOrName("", income.clientName || "");
      if (found) income.clientId = found.id;
    }
    if (income.clientId) income.clientName = getClientName(income.clientId);
    if (!income.status) income.status = "Pendiente";
    if (!income.documentNumber) income.documentNumber = "";
    if (!income.concept) income.concept = "";
    if (!income.paymentDate) income.paymentDate = "";
    if (!income.paymentMethod) income.paymentMethod = "";
    if (!income.contactPerson) income.contactPerson = "";
    if (!income.dueDate) income.dueDate = income.date || "";
  });
}

function ensureIncomePlanFields() {
  state.incomePlans.forEach((plan) => {
    if (!plan.date) plan.date = "";
    if (!plan.milestone) plan.milestone = "";
    if (!plan.concept) plan.concept = "";
    plan.workflowStatus = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
  });
}

function ensureExpenseFields() {
  state.expenses.forEach((expense) => {
    if (!expense.type) expense.type = "Otro";
    if (!expense.dueDate) expense.dueDate = expense.date || "";
    if (!["Pendiente", "Pagado"].includes(expense.status || "")) expense.status = "Pendiente";
    expense.imputationType = normalizeExpenseImputationType(expense.imputationType);
    const resolvedClientId = resolveExpenseClientId(expense);
    if (resolvedClientId) expense.clientId = resolvedClientId;
    if (!expense.paymentDate) expense.paymentDate = "";
    if (expense.status === "Pagado" && !expense.paymentDate) {
      expense.paymentDate = expense.dueDate || expense.date || "";
    }
  });
}

function runStateMigrations() {
  if (!state.migrations || typeof state.migrations !== "object") {
    state.migrations = {};
  }
  let changed = false;

  if (!state.migrations.historicalExpensesMarkedPaid) {
    const today = getTodayISO();
    state.expenses.forEach((expense) => {
      const referenceDate = expense.dueDate || expense.date || "";
      if (!referenceDate || referenceDate > today) return;
      expense.status = "Pagado";
      if (!expense.paymentDate) expense.paymentDate = referenceDate;
    });
    state.migrations.historicalExpensesMarkedPaid = true;
    changed = true;
  }

  if (!state.migrations.manualIncomePlansRemoved) {
    state.projects.forEach((project) => {
      regenerateProjectAutoIncomePlans(project.id);
    });
    state.incomePlans = state.incomePlans.filter((plan) => plan.autoGenerated);
    state.migrations.manualIncomePlansRemoved = true;
    changed = true;
  }

  if (!state.migrations.autoIncomePlanBillingDatePlus10) {
    state.projects.forEach((project) => {
      regenerateProjectAutoIncomePlans(project.id);
    });
    state.incomePlans = state.incomePlans.filter((plan) => plan.autoGenerated);
    state.migrations.autoIncomePlanBillingDatePlus10 = true;
    changed = true;
  }

  return changed;
}

function load(payloadOverride) {
  let parsed = null;
  if (payloadOverride && typeof payloadOverride === "object" && !Array.isArray(payloadOverride)) {
    parsed = payloadOverride;
  } else {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (raw) {
      try {
        parsed = JSON.parse(raw);
      } catch {
        parsed = null;
      }
    }
  }

  if (parsed && typeof parsed === "object" && !Array.isArray(parsed)) {
    state.clients = parsed.clients || [];
    state.projects = parsed.projects || [];
    state.expenses = parsed.expenses || [];
    state.incomes = parsed.incomes || [];
    state.incomePlans = parsed.incomePlans || [];
    state.expensePlans = parsed.expensePlans || [];
    state.categories = parsed.categories || [...DEFAULT_CATEGORIES];
    state.projectTypeCatalog = normalizeProjectTypeList(parsed.projectTypeCatalog || DEFAULT_PROJECT_TYPES);
    state.settings = parsed.settings || {};
    state.subcategoriesByCategory = parsed.subcategoriesByCategory || {};
    state.operationalView = normalizeOperationalView(parsed.operationalView);
    state.selectedCategory = parsed.selectedCategory || "RRHH";
    state.dashboardProjectId = parsed.dashboardProjectId || "";
    state.filters = {
      projectId: parsed.filters?.projectId || "",
      imputationType: parsed.filters?.imputationType || "",
      from: parsed.filters?.from || "",
      to: parsed.filters?.to || "",
      text: parsed.filters?.text || "",
    };
    state.incomeFilters = {
      projectId: parsed.incomeFilters?.projectId || "",
      status: parsed.incomeFilters?.status || "",
      from: parsed.incomeFilters?.from || "",
      to: parsed.incomeFilters?.to || "",
      text: parsed.incomeFilters?.text || "",
    };
    state.planningFilters = {
      projectId: parsed.planningFilters?.projectId || "",
    };
    state.allExpensesFilters = {
      projectId: parsed.allExpensesFilters?.projectId || "",
      category: parsed.allExpensesFilters?.category || "",
      status: parsed.allExpensesFilters?.status || "",
      imputationType: parsed.allExpensesFilters?.imputationType || "",
      from: parsed.allExpensesFilters?.from || "",
      to: parsed.allExpensesFilters?.to || "",
      text: parsed.allExpensesFilters?.text || "",
    };
    state.migrations = parsed.migrations || { historicalExpensesMarkedPaid: false };
    state.projectEditingId = "";
    state.expenseEditingId = "";
    state.incomeEditingId = "";
    state.clientEditingId = "";
    state.clientRateEditingId = "";
    state.incomePlanEditingId = "";
    state.expensePlanEditingId = "";
    ensureClients();
    ensureProjectClientLinks();
    ensureClientsHaveCostCenters();
    ensureProjectsCostStructure();
    ensureProjectFields();
    ensureProjectTypeCatalog();
    ensureExpenseFields();
    ensureIncomeFields();
    ensureSettings();
    ensureIncomePlanFields();
    ensureCategories();
    ensureSubcategories();
    const migrated = runStateMigrations();
    if (migrated) save();
  } else {
    state.clients = [];
    state.projects = [];
    state.expenses = [];
    state.incomes = [];
    state.incomePlans = [];
    state.expensePlans = [];
    state.categories = [...DEFAULT_CATEGORIES];
    state.projectTypeCatalog = [...DEFAULT_PROJECT_TYPES];
    state.subcategoriesByCategory = cloneDefaultSubcategories();
    state.operationalView = "gastos";
    state.selectedCategory = state.categories[0] || "RRHH";
    state.dashboardProjectId = "";
    state.settings = {
      incomePlanAlertDays: DEFAULT_INCOME_PLAN_ALERT_DAYS,
      incomePlanWorkflow: [...DEFAULT_INCOME_PLAN_WORKFLOW],
    };
    state.filters = { projectId: "", imputationType: "", from: "", to: "", text: "" };
    state.incomeFilters = { projectId: "", status: "", from: "", to: "", text: "" };
    state.planningFilters = { projectId: "" };
    state.allExpensesFilters = { projectId: "", category: "", status: "", imputationType: "", from: "", to: "", text: "" };
    state.migrations = { historicalExpensesMarkedPaid: true };
    state.projectEditingId = "";
    state.expenseEditingId = "";
    state.incomeEditingId = "";
    state.clientEditingId = "";
    state.clientRateEditingId = "";
    state.incomePlanEditingId = "";
    state.expensePlanEditingId = "";
  }
}

function formatCostCenterCode(index) {
  const value = Math.max(1, Number(index) || 1);
  return `CC-${String(value).padStart(3, "0")}`;
}

function normalizeCostCenterCode(value) {
  const match = String(value || "")
    .trim()
    .toUpperCase()
    .match(/^CC-(\d{1,})$/);
  if (!match) return "";
  return formatCostCenterCode(Number(match[1]));
}

function extractCostCenterNumber(costCenter) {
  const normalized = normalizeCostCenterCode(costCenter);
  if (!normalized) return 0;
  return Number(normalized.split("-")[1]) || 0;
}

function getNextClientCostCenter() {
  const maxNumber = state.clients.reduce((max, client) => {
    const current = extractCostCenterNumber(client.costCenter);
    return current > max ? current : max;
  }, 0);
  return formatCostCenterCode(maxNumber + 1);
}

function normalizeProjectAccountCode(value, clientCostCenter) {
  const normalizedCenter = normalizeCostCenterCode(clientCostCenter);
  const match = String(value || "")
    .trim()
    .toUpperCase()
    .match(/^(CC-\d{3})-(\d{1,})$/);
  if (!match || !normalizedCenter) return "";
  const accountCenter = normalizeCostCenterCode(match[1]);
  if (accountCenter !== normalizedCenter) return "";
  const index = Number(match[2]);
  if (!Number.isFinite(index) || index <= 0) return "";
  return `${normalizedCenter}-${String(index).padStart(3, "0")}`;
}

function extractProjectAccountNumber(accountCode, clientCostCenter) {
  const normalizedCenter = normalizeCostCenterCode(clientCostCenter);
  if (!normalizedCenter) return 0;
  const normalizedAccount = normalizeProjectAccountCode(accountCode, normalizedCenter);
  if (!normalizedAccount.startsWith(`${normalizedCenter}-`)) return 0;
  const [, , projectIndex] = normalizedAccount.split("-");
  return Number(projectIndex) || 0;
}

function formatProjectAccountCode(clientCostCenter, index) {
  const normalizedCenter = normalizeCostCenterCode(clientCostCenter);
  if (!normalizedCenter) return "";
  const value = Math.max(1, Number(index) || 1);
  return `${normalizedCenter}-${String(value).padStart(3, "0")}`;
}

function ensureClientsHaveCostCenters() {
  const used = new Set();
  state.clients.forEach((client) => {
    client.costCenter = normalizeCostCenterCode(client.costCenter);
    if (!client.costCenter) return;
    if (used.has(client.costCenter)) {
      client.costCenter = "";
      return;
    }
    used.add(client.costCenter);
  });

  state.clients.forEach((client) => {
    if (client.costCenter) return;

    const projectCenter = state.projects
      .filter((project) => project.clientId === client.id)
      .map((project) => normalizeCostCenterCode(project.costCenter))
      .find((code) => code && !used.has(code));

    if (projectCenter) {
      client.costCenter = projectCenter;
      used.add(projectCenter);
      return;
    }

    let next = getNextClientCostCenter();
    while (used.has(next)) {
      next = formatCostCenterCode(extractCostCenterNumber(next) + 1);
    }
    client.costCenter = next;
    used.add(next);
  });
}

function getNextProjectAccountCode(clientId, excludeProjectId = "") {
  const client = getClientById(clientId);
  const clientCostCenter = normalizeCostCenterCode(client?.costCenter);
  if (!clientCostCenter) return "";

  const maxIndex = state.projects.reduce((max, project) => {
    if (project.clientId !== clientId) return max;
    if (excludeProjectId && project.id === excludeProjectId) return max;
    const current = extractProjectAccountNumber(project.accountCode, clientCostCenter);
    return current > max ? current : max;
  }, 0);

  return formatProjectAccountCode(clientCostCenter, maxIndex + 1);
}

function ensureProjectsCostStructure() {
  state.projects.forEach((project) => {
    const client = getClientById(project.clientId);
    const clientCostCenter = normalizeCostCenterCode(client?.costCenter);
    project.costCenter = clientCostCenter;
  });

  state.clients.forEach((client) => {
    const clientCostCenter = normalizeCostCenterCode(client.costCenter);
    if (!clientCostCenter) return;

    const linkedProjects = state.projects
      .filter((project) => project.clientId === client.id)
      .sort((a, b) => {
        const aDate = String(a.startDate || "");
        const bDate = String(b.startDate || "");
        if (aDate !== bDate) return aDate.localeCompare(bDate);
        return String(a.name || "").localeCompare(String(b.name || ""), "es", { sensitivity: "base" });
      });

    const usedAccountIndexes = new Set();
    linkedProjects.forEach((project) => {
      const accountIndex = extractProjectAccountNumber(project.accountCode, clientCostCenter);
      if (accountIndex > 0 && !usedAccountIndexes.has(accountIndex)) {
        project.accountCode = formatProjectAccountCode(clientCostCenter, accountIndex);
        usedAccountIndexes.add(accountIndex);
      } else {
        project.accountCode = "";
      }
      project.costCenter = clientCostCenter;
    });

    linkedProjects.forEach((project) => {
      if (project.accountCode) return;
      let nextIndex = 1;
      while (usedAccountIndexes.has(nextIndex)) nextIndex += 1;
      project.accountCode = formatProjectAccountCode(clientCostCenter, nextIndex);
      usedAccountIndexes.add(nextIndex);
    });
  });
}

function getProjectById(projectId) {
  return state.projects.find((project) => project.id === projectId);
}

function getClientLatestProject(clientId) {
  if (!clientId) return null;
  const projects = state.projects.filter((project) => project.clientId === clientId);
  if (!projects.length) return null;
  return projects.reduce((latest, project) => {
    const latestDate = parseISODateAsUTC(latest?.startDate) || parseISODateAsUTC(latest?.endDate) || null;
    const currentDate = parseISODateAsUTC(project.startDate) || parseISODateAsUTC(project.endDate) || null;
    if (!latestDate && currentDate) return project;
    if (!currentDate) return latest;
    return currentDate.getTime() >= latestDate.getTime() ? project : latest;
  }, projects[0]);
}

function getProjectName(projectId) {
  return getProjectById(projectId)?.name || "N/A";
}

function getProjectClientName(project) {
  if (!project) return "Sin cliente";
  if (project.clientId) {
    const linked = getClientById(project.clientId);
    return linked?.businessName || project.clientName || "Sin cliente";
  }
  return project.clientName || "Sin cliente";
}

function getClientCostCenter(clientId) {
  return normalizeCostCenterCode(getClientById(clientId)?.costCenter);
}

function getExpenseProjectLabel(expense) {
  if (!expense) return "N/A";
  const project = getProjectById(expense.projectId);
  if (project?.name) return project.name;
  const clientId = resolveExpenseClientId(expense);
  const clientName = clientId ? getClientName(clientId) : "";
  return clientName ? `Cliente: ${clientName}` : "N/A";
}

function getProjectCenterCode(project) {
  return normalizeCostCenterCode(project?.costCenter) || "N/A";
}

function getProjectAccountCode(project) {
  if (!project) return "N/A";
  const clientCostCenter = getProjectCenterCode(project);
  const normalized = normalizeProjectAccountCode(project.accountCode, clientCostCenter);
  return normalized || "N/A";
}

function normalizeExpenseImputationType(value) {
  const normalized = String(value || "")
    .trim()
    .toUpperCase();
  if (
    [
      EXPENSE_IMPUTATION_CLIENT,
      "CLIENTE_CC",
      "CLIENTE",
      "CENTRO_CLIENTE",
      "CENTRO DE COSTO CLIENTE",
      "CC_CLIENTE",
    ].includes(normalized)
  ) {
    return EXPENSE_IMPUTATION_CLIENT;
  }
  return EXPENSE_IMPUTATION_PROJECT;
}

function resolveExpenseClientId(expense) {
  if (!expense) return "";
  if (expense.clientId) return expense.clientId;
  if (expense.clientName) {
    const byName = findClientByRutOrName("", expense.clientName);
    if (byName) return byName.id;
  }
  const project = getProjectById(expense.projectId);
  const projectCenter = normalizeCostCenterCode(project?.costCenter);
  const projectClientId = project?.clientId || "";
  const projectClientName = projectClientId ? getClientName(projectClientId) : "";
  const imputation = normalizeExpenseImputationType(expense.imputationType);
  if (imputation === EXPENSE_IMPUTATION_CLIENT && projectCenter) {
    const byCenter = findClientByCostCenter(projectCenter);
    if (byCenter) return byCenter.id;
  }
  if (projectClientId && projectClientName !== "Sin cliente") return projectClientId;
  if (projectCenter) {
    const byCenter = findClientByCostCenter(projectCenter);
    if (byCenter) return byCenter.id;
  }
  return projectClientId || "";
}

function shouldSuggestClientImputation(category, subcategory, description) {
  const normalizedCategory = String(findCategoryByName(category) || category || "")
    .trim()
    .toLowerCase();
  if (normalizedCategory === "equipamientos") return true;
  const text = `${subcategory || ""} ${description || ""}`.toLowerCase();
  return text.includes("anticipo");
}

function getExpenseImputationInfo(expense) {
  const project = getProjectById(expense?.projectId);
  const type = normalizeExpenseImputationType(expense?.imputationType);
  const clientId = resolveExpenseClientId(expense);
  const clientCenter = getClientCostCenter(clientId) || getProjectCenterCode(project);
  const projectAccount = getProjectAccountCode(project);
  if (type === EXPENSE_IMPUTATION_CLIENT) {
    return {
      type,
      tone: "imputation-client",
      label: "Centro cliente",
      centerCode: clientCenter,
      accountCode: "",
      displayCode: clientCenter,
      text: `Centro cliente · ${clientCenter}`,
      clientId,
    };
  }
  return {
    type,
    tone: "imputation-project",
    label: "Cuenta proyecto",
    centerCode: clientCenter,
    accountCode: projectAccount,
    displayCode: projectAccount,
    text: `Cuenta proyecto · ${projectAccount}`,
    clientId,
  };
}

function renderExpenseImputationPill(expense) {
  const info = getExpenseImputationInfo(expense);
  return `<span class="imputation-pill ${info.tone}">${info.text}</span>`;
}

function getExpenseImputationSearchText(expense) {
  const info = getExpenseImputationInfo(expense);
  const clientName = info.clientId ? getClientName(info.clientId) : "";
  return `${info.label} ${info.centerCode} ${info.accountCode} ${clientName}`.toLowerCase();
}

function formatProjectLabel(project) {
  if (!project) return "N/A";
  return `${project.name} (${getProjectCenterCode(project)} · ${getProjectAccountCode(project)})`;
}

function getProjectSummary(projectId) {
  return state.expenses
    .filter((expense) => expense.projectId === projectId)
    .reduce((sum, expense) => sum + numberValue(expense.amount), 0);
}

function getDashboardContext() {
  if (!state.dashboardProjectId) {
    return { projects: state.projects, expenses: state.expenses };
  }
  const project = getProjectById(state.dashboardProjectId);
  if (!project) {
    state.dashboardProjectId = "";
    return { projects: state.projects, expenses: state.expenses };
  }
  return {
    projects: [project],
    expenses: state.expenses.filter((expense) => expense.projectId === project.id),
  };
}

function getDashboardProjectIds() {
  if (state.dashboardProjectId) return new Set([state.dashboardProjectId]);
  return new Set(state.projects.map((project) => project.id));
}

function getTotals() {
  const context = getDashboardContext();
  const totalBudget = context.projects.reduce((sum, project) => sum + numberValue(project.budget), 0);
  const totalSpent = context.expenses.reduce((sum, expense) => sum + numberValue(expense.amount), 0);
  const totalBalance = totalBudget - totalSpent;
  return { totalBudget, totalSpent, totalBalance };
}

function categoryClass(category) {
  const normalized = String(category || "").toLowerCase();
  if (normalized === "rrhh") return "fill-rrhh";
  if (normalized === "equipamientos") return "fill-equipamientos";
  if (normalized === "arriendos") return "fill-arriendos";
  if (normalized === "alimentacion") return "fill-alimentacion";
  return "fill-otros";
}

function getRiskClass(utilization) {
  if (utilization >= 100) return "risk-high";
  if (utilization >= 80) return "risk-medium";
  return "risk-low";
}

function renderProjectSelect() {
  const previousExpense = projectSelect.value;
  const previousExpenseClient = expenseClientSelect?.value || "";
  const previousIncome = incomeProjectSelect.value;
  const previousProjectClient = projectClientSelect.value;
  const previousPlanExpense = planExpenseProjectSelect.value;
  projectSelect.innerHTML = "";
  incomeProjectSelect.innerHTML = "";
  projectClientSelect.innerHTML = "";
  planExpenseProjectSelect.innerHTML = "";

  const clientPlaceholder = document.createElement("option");
  clientPlaceholder.value = "";
  clientPlaceholder.textContent = state.clients.length ? "Selecciona cliente" : "Primero crea un cliente";
  projectClientSelect.appendChild(clientPlaceholder);

  state.clients.forEach((client) => {
    const option = document.createElement("option");
    option.value = client.id;
    const clientCenter = normalizeCostCenterCode(client.costCenter) || "CC-N/A";
    option.textContent = `${client.businessName} (${clientCenter} · ${client.rut || "RUT s/i"})`;
    projectClientSelect.appendChild(option);
  });

  if (expenseClientSelect) {
    expenseClientSelect.innerHTML = "";
    const clientPlaceholder = document.createElement("option");
    clientPlaceholder.value = "";
    clientPlaceholder.textContent = state.clients.length ? "Selecciona cliente" : "Sin clientes disponibles";
    expenseClientSelect.appendChild(clientPlaceholder);
    const clientsFromProjects = new Map();
    state.projects.forEach((project) => {
      if (!project.clientId) return;
      const client = getClientById(project.clientId);
      if (client) clientsFromProjects.set(client.id, client);
    });
    const clientList = clientsFromProjects.size ? [...clientsFromProjects.values()] : state.clients;
    clientList.forEach((client) => {
      const option = document.createElement("option");
      option.value = client.id;
      const clientCenter = normalizeCostCenterCode(client.costCenter) || "CC-N/A";
      option.textContent = `${client.businessName} (${clientCenter})`;
      expenseClientSelect.appendChild(option);
    });
    if (previousExpenseClient && clientList.some((client) => client.id === previousExpenseClient)) {
      expenseClientSelect.value = previousExpenseClient;
    }
  }

  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = formatProjectLabel(project);
    projectSelect.appendChild(option);

    const incomeOption = document.createElement("option");
    incomeOption.value = project.id;
    incomeOption.textContent = formatProjectLabel(project);
    incomeProjectSelect.appendChild(incomeOption);

    const planExpenseOption = document.createElement("option");
    planExpenseOption.value = project.id;
    planExpenseOption.textContent = formatProjectLabel(project);
    planExpenseProjectSelect.appendChild(planExpenseOption);
  });
  if (previousExpense && state.projects.some((project) => project.id === previousExpense)) {
    projectSelect.value = previousExpense;
  }
  if (previousIncome && state.projects.some((project) => project.id === previousIncome)) {
    incomeProjectSelect.value = previousIncome;
  } else if (state.projects.length && !incomeProjectSelect.value) {
    incomeProjectSelect.value = state.projects[0].id;
  }
  if (previousPlanExpense && state.projects.some((project) => project.id === previousPlanExpense)) {
    planExpenseProjectSelect.value = previousPlanExpense;
  }
  if (previousProjectClient && state.clients.some((client) => client.id === previousProjectClient)) {
    projectClientSelect.value = previousProjectClient;
  }

  planExpenseCategorySelect.innerHTML = "";
  state.categories.forEach((category) => {
    const option = document.createElement("option");
    option.value = category;
    option.textContent = category;
    planExpenseCategorySelect.appendChild(option);
  });

  const selectedIncomeProject = getProjectById(incomeProjectSelect.value);
  incomeClientInput.value = selectedIncomeProject ? getProjectClientName(selectedIncomeProject) : "";
  syncExpenseImputationTarget();
}

function renderExpenseCategoriesSelect() {
  const previous = expenseCategorySelect.value;
  expenseCategorySelect.innerHTML = "";
  state.categories.forEach((category) => {
    const option = document.createElement("option");
    option.value = category;
    option.textContent = category;
    expenseCategorySelect.appendChild(option);
  });
  if (previous && findCategoryByName(previous)) {
    expenseCategorySelect.value = findCategoryByName(previous);
  }
  renderExpenseSubcategorySuggestions();
}

function renderExpenseSubcategorySuggestions() {
  const selectedCategory = findCategoryByName(expenseCategorySelect.value) || state.categories[0] || "";
  const values = getCategorySubcategories(selectedCategory);
  renderDatalistOptions(subcategoryList, values);
}

function renderSubcategoryCategorySelect() {
  if (!subcategoryCategorySelect) return;
  const previous = subcategoryCategorySelect.value;
  subcategoryCategorySelect.innerHTML = "";
  state.categories.forEach((category) => {
    const option = document.createElement("option");
    option.value = category;
    option.textContent = category;
    subcategoryCategorySelect.appendChild(option);
  });
  if (previous && findCategoryByName(previous)) {
    subcategoryCategorySelect.value = findCategoryByName(previous);
  }
}

function renderSubcategoryCatalogTable() {
  if (!subcategoryCatalogTableBody) return;
  if (!state.categories.length) {
    renderEmptyTableState(subcategoryCatalogTableBody, 2, "Sin categorías configuradas. Agrega una categoría para comenzar.");
    return;
  }
  subcategoryCatalogTableBody.innerHTML = state.categories
    .map((category) => {
      const subcategories = getCategorySubcategories(category);
      return `
        <tr>
          <td>${category}</td>
          <td>${subcategories.length ? subcategories.join(", ") : "-"}</td>
        </tr>
      `;
    })
    .join("");
}

function renderSmartLists() {
  const clientRateItems = state.clients.flatMap((client) => normalizeClientRateCatalog(client.rateCatalog));
  const projectRateItems = state.projects.flatMap((project) => getProjectRateItemsForDisplay(project));
  const allRateItems = [...clientRateItems, ...projectRateItems];
  renderDatalistOptions(projectNameList, uniqueSorted(state.projects.map((project) => project.name)));
  renderDatalistOptions(
    projectRateList,
    uniqueSorted(
      allRateItems.map((item) => (numberValue(item.rateValue) > 0 ? String(Math.round(numberValue(item.rateValue) * 100) / 100) : ""))
    )
  );
  renderDatalistOptions(
    projectQuantityList,
    uniqueSorted(
      allRateItems.map((item) => (numberValue(item.quantity) > 0 ? String(Math.round(numberValue(item.quantity) * 100) / 100) : ""))
    )
  );
  renderDatalistOptions(
    projectUfList,
    uniqueSorted(
      allRateItems
        .filter((item) => normalizeProjectRateCurrency(item.rateCurrency) === "UF")
        .map((item) => (numberValue(item.ufValue) > 0 ? String(Math.round(numberValue(item.ufValue) * 10000) / 10000) : ""))
    )
  );
  const projectClientNames = uniqueSorted(state.projects.map((project) => getProjectClientName(project)).filter((name) => name && name !== "Sin cliente"));
  const fallbackClientNames = uniqueSorted(state.clients.map((client) => client.businessName).filter(Boolean));
  renderDatalistOptions(clientNameList, projectClientNames.length ? projectClientNames : fallbackClientNames);
  renderExpenseSubcategorySuggestions();
  renderDatalistOptions(
    descriptionList,
    uniqueSorted([...state.expenses.map((expense) => expense.description), ...state.incomes.map((income) => income.concept)])
  );
  renderDatalistOptions(
    ownerList,
    uniqueSorted([...state.expenses.map((expense) => expense.owner), ...state.incomes.map((income) => income.contactPerson)])
  );
}

function renderCategoryTabs() {
  categoryTabs.innerHTML = state.categories
    .map((category) => {
      const activeClass = category === state.selectedCategory ? "active" : "";
      return `<button class="tab ${activeClass}" type="button" data-category="${category}">${category}</button>`;
    })
    .join("");
}

function renderAutoCostCenterPreview() {
  const selectedClient = getClientById(projectClientSelect.value);
  const clientCenter = normalizeCostCenterCode(selectedClient?.costCenter);
  if (clientCostCenterInput) clientCostCenterInput.value = clientCenter || "";
  if (!costCenterInput) return;
  if (!selectedClient) {
    costCenterInput.value = "";
    return;
  }

  const editingProject = state.projectEditingId ? getProjectById(state.projectEditingId) : null;
  if (editingProject && editingProject.clientId === selectedClient.id) {
    const existing = normalizeProjectAccountCode(editingProject.accountCode, clientCenter);
    if (existing) {
      costCenterInput.value = existing;
      return;
    }
  }

  costCenterInput.value = getNextProjectAccountCode(selectedClient.id, state.projectEditingId || "");
}

function renderDashboardProjectFilter() {
  if (!dashboardProjectFilter) {
    state.dashboardProjectId = "";
    return;
  }
  const previous = state.dashboardProjectId;
  dashboardProjectFilter.innerHTML = '<option value="">Todos los proyectos</option>';
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = formatProjectLabel(project);
    dashboardProjectFilter.appendChild(option);
  });
  if (previous && state.projects.some((project) => project.id === previous)) {
    dashboardProjectFilter.value = previous;
  } else {
    dashboardProjectFilter.value = "";
    state.dashboardProjectId = "";
  }
}

function renderFilterProjects() {
  const previous = state.filters.projectId;
  filterProject.innerHTML = '<option value="">Todos los proyectos</option>';
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = formatProjectLabel(project);
    filterProject.appendChild(option);
  });
  if (previous && state.projects.some((project) => project.id === previous)) {
    filterProject.value = previous;
  } else {
    filterProject.value = "";
  }
  filterImputation.value =
    [EXPENSE_IMPUTATION_PROJECT, EXPENSE_IMPUTATION_CLIENT].includes(state.filters.imputationType) ? state.filters.imputationType : "";
  filterDateFrom.value = state.filters.from;
  filterDateTo.value = state.filters.to;
  filterText.value = state.filters.text;
}

function renderAllExpensesFilterProjects() {
  if (!allExpensesFilterProject || !allExpensesFilterCategory || !allExpensesFilterImputation) return;

  const previousProject = state.allExpensesFilters.projectId;
  const previousCategory = state.allExpensesFilters.category;

  allExpensesFilterProject.innerHTML = '<option value="">Todos los proyectos</option>';
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = formatProjectLabel(project);
    allExpensesFilterProject.appendChild(option);
  });
  if (previousProject && state.projects.some((project) => project.id === previousProject)) {
    allExpensesFilterProject.value = previousProject;
  } else {
    allExpensesFilterProject.value = "";
  }

  allExpensesFilterCategory.innerHTML = '<option value="">Todas las categorias</option>';
  state.categories.forEach((category) => {
    const option = document.createElement("option");
    option.value = category;
    option.textContent = category;
    allExpensesFilterCategory.appendChild(option);
  });
  if (previousCategory && findCategoryByName(previousCategory)) {
    allExpensesFilterCategory.value = findCategoryByName(previousCategory);
  } else {
    allExpensesFilterCategory.value = "";
  }

  allExpensesFilterStatus.value = state.allExpensesFilters.status;
  allExpensesFilterImputation.value =
    [EXPENSE_IMPUTATION_PROJECT, EXPENSE_IMPUTATION_CLIENT].includes(state.allExpensesFilters.imputationType)
      ? state.allExpensesFilters.imputationType
      : "";
  allExpensesFilterDateFrom.value = state.allExpensesFilters.from;
  allExpensesFilterDateTo.value = state.allExpensesFilters.to;
  allExpensesFilterText.value = state.allExpensesFilters.text;
}

function renderIncomeFilterProjects() {
  const previous = state.incomeFilters.projectId;
  incomeFilterProject.innerHTML = '<option value="">Todos los proyectos</option>';
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = formatProjectLabel(project);
    incomeFilterProject.appendChild(option);
  });
  if (previous && state.projects.some((project) => project.id === previous)) {
    incomeFilterProject.value = previous;
  } else {
    incomeFilterProject.value = "";
  }
  incomeFilterStatus.value = state.incomeFilters.status;
  incomeFilterDateFrom.value = state.incomeFilters.from;
  incomeFilterDateTo.value = state.incomeFilters.to;
  incomeFilterText.value = state.incomeFilters.text;
}

function renderPlanningFilterProjects() {
  const previous = state.planningFilters.projectId;
  planFilterProject.innerHTML = '<option value="">Todos los proyectos</option>';
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = formatProjectLabel(project);
    planFilterProject.appendChild(option);
  });
  if (previous && state.projects.some((project) => project.id === previous)) {
    planFilterProject.value = previous;
  } else {
    planFilterProject.value = "";
  }
}

function renderSummary() {
  const context = getDashboardContext();
  const { totalBudget, totalSpent, totalBalance } = getTotals();
  const title = context.projects.length === 1 ? `Vista ${context.projects[0].name}` : "Vista global";
  const cards = [
    { label: `${title} · Presupuesto`, value: formatCurrency(totalBudget) },
    { label: `${title} · Gasto`, value: formatCurrency(totalSpent) },
    { label: `${title} · Saldo`, value: formatCurrency(totalBalance) },
  ];
  const container = document.getElementById("summary-cards");
  if (!container) return;
  container.innerHTML = cards
    .map(
      (card) => `
      <article class="card">
        <h3>${card.label}</h3>
        <p>${card.value}</p>
      </article>`
    )
    .join("");
}

function formatMonthLabel(monthKey) {
  const [year, month] = monthKey.split("-").map(Number);
  const date = new Date(year, month - 1, 1);
  return date.toLocaleDateString("es-CL", { month: "short", year: "2-digit" });
}

function renderMonthlyExpenseBars() {
  if (!monthlyBarsChart) return;
  const context = getDashboardContext();
  const byMonth = new Map();
  context.expenses.forEach((expense) => {
    const key = getMonthKeyFromDate(getExpenseDateValue(expense));
    if (!key) return;
    byMonth.set(key, (byMonth.get(key) || 0) + numberValue(expense.amount));
  });
  const months = [...byMonth.keys()].sort().slice(-12);
  if (!months.length) {
    monthlyBarsChart.innerHTML = '<p class="timeline-meta">No hay gastos mensuales para mostrar en este contexto.</p>';
    return;
  }
  const data = months.map((month) => ({ month, amount: byMonth.get(month) || 0 }));
  const maxAmount = Math.max(...data.map((item) => item.amount), 1);
  monthlyBarsChart.innerHTML = `
    <div class="bars-wrap">
      ${data
        .map((item) => {
          const height = Math.max(4, (item.amount / maxAmount) * 150);
          return `
            <div class="month-bar-item">
              <div class="month-value">${formatCurrency(item.amount)}</div>
              <div class="month-bar" style="height:${height.toFixed(1)}px"></div>
              <div class="month-label">${formatMonthLabel(item.month)}</div>
            </div>
          `;
        })
        .join("")}
    </div>
  `;
}

function formatSignedCurrency(value) {
  if (value === 0) return formatCurrency(0);
  const sign = value > 0 ? "+" : "-";
  return `${sign}${formatCurrency(Math.abs(value))}`;
}

function renderDashboardPlansPanel() {
  if (!dashboardPlansPanel) return;

  const projectIds = getDashboardProjectIds();
  if (!projectIds.size) {
    dashboardPlansPanel.innerHTML = '<p class="timeline-meta">No hay proyectos para calcular planes.</p>';
    return;
  }

  const plannedIncome = state.incomePlans
    .filter((plan) => projectIds.has(plan.projectId))
    .reduce((sum, plan) => sum + numberValue(plan.amount), 0);
  const actualIncome = state.incomes
    .filter((income) => projectIds.has(income.projectId))
    .reduce((sum, income) => sum + numberValue(income.amount), 0);
  const plannedExpense = state.expensePlans
    .filter((plan) => projectIds.has(plan.projectId))
    .reduce((sum, plan) => sum + numberValue(plan.amount), 0);
  const actualExpense = state.expenses
    .filter((expense) => projectIds.has(expense.projectId))
    .reduce((sum, expense) => sum + numberValue(expense.amount), 0);

  const rows = [
    { label: "Ingresos", planned: plannedIncome, actual: actualIncome, higherIsGood: true },
    { label: "Gastos", planned: plannedExpense, actual: actualExpense, higherIsGood: false },
    { label: "Margen", planned: plannedIncome - plannedExpense, actual: actualIncome - actualExpense, higherIsGood: true },
  ];

  const scopeLabel = state.dashboardProjectId
    ? `Proyecto: ${getProjectName(state.dashboardProjectId)}`
    : "Vista global de todos los proyectos";

  dashboardPlansPanel.innerHTML = `
    <p class="timeline-meta">${scopeLabel}</p>
    <div class="table-wrapper">
      <table class="plan-comparison-table">
        <thead>
          <tr>
            <th>Indicador</th>
            <th>Planificado</th>
            <th>Real</th>
            <th>Desviacion</th>
          </tr>
        </thead>
        <tbody>
          ${rows
            .map((row) => {
              const delta = row.actual - row.planned;
              const isPositive = row.higherIsGood ? delta >= 0 : delta <= 0;
              return `
                <tr>
                  <td>${row.label}</td>
                  <td>${formatCurrency(row.planned)}</td>
                  <td>${formatCurrency(row.actual)}</td>
                  <td class="${isPositive ? "positive" : "negative"}">${formatSignedCurrency(delta)}</td>
                </tr>
              `;
            })
            .join("")}
        </tbody>
      </table>
    </div>
  `;
}

function renderMetricBars(container, data, fillClass, emptyMessage) {
  if (!container) return;
  if (!data.length) {
    container.innerHTML = `<p class="timeline-meta">${emptyMessage}</p>`;
    return;
  }
  const maxAmount = Math.max(...data.map((item) => item.amount), 1);
  container.innerHTML = data
    .map((item) => {
      const width = Math.max(4, (item.amount / maxAmount) * 100);
      return `
        <div class="metric-bar-item">
          <div class="metric-head">
            <span class="metric-name">${item.name}</span>
            <span class="metric-amount">${formatCurrency(item.amount)}</span>
          </div>
          <div class="bar-track">
            <div class="bar-fill ${fillClass}" style="width:${width.toFixed(1)}%"></div>
          </div>
        </div>
      `;
    })
    .join("");
}

function renderResponsibleBars() {
  const context = getDashboardContext();
  const byOwner = new Map();
  context.expenses.forEach((expense) => {
    const owner = String(expense.owner || "Sin responsable").trim() || "Sin responsable";
    byOwner.set(owner, (byOwner.get(owner) || 0) + numberValue(expense.amount));
  });
  const data = [...byOwner.entries()]
    .map(([name, amount]) => ({ name, amount }))
    .sort((a, b) => b.amount - a.amount)
    .slice(0, 8);

  renderMetricBars(
    responsibleBarsChart,
    data,
    "metric-fill-primary",
    "No hay gastos por responsable en este contexto."
  );
}

function renderProjectBars() {
  const context = getDashboardContext();
  const byProject = new Map(context.projects.map((project) => [project.name, 0]));
  context.expenses.forEach((expense) => {
    const projectName = getProjectName(expense.projectId);
    byProject.set(projectName, (byProject.get(projectName) || 0) + numberValue(expense.amount));
  });
  const data = [...byProject.entries()]
    .map(([name, amount]) => ({ name, amount }))
    .sort((a, b) => b.amount - a.amount)
    .slice(0, 10);

  renderMetricBars(projectBarsChart, data, "metric-fill-accent", "No hay gastos por proyecto en este contexto.");
}

function renderCategoryChart() {
  const context = getDashboardContext();
  const totals = state.categories.map((category) => {
    const amount = context.expenses
      .filter((expense) => expense.category === category)
      .reduce((sum, expense) => sum + numberValue(expense.amount), 0);
    return { category, amount };
  });
  const totalSpent = totals.reduce((sum, item) => sum + item.amount, 0) || 1;
  const container = document.getElementById("category-chart");
  if (!container) return;
  container.innerHTML = totals
    .map((item) => {
      const pct = (item.amount / totalSpent) * 100;
      return `
        <div class="chart-item">
          <div class="chart-head">
            <strong>${item.category}</strong>
            <span>${formatCurrency(item.amount)} (${pct.toFixed(1)}%)</span>
          </div>
          <div class="bar-track">
            <div class="bar-fill ${categoryClass(item.category)}" style="width:${pct.toFixed(1)}%"></div>
          </div>
        </div>
      `;
    })
    .join("");
}

function renderProjectHealth() {
  const context = getDashboardContext();
  const container = document.getElementById("project-health");
  if (!container) return;
  if (!context.projects.length) {
    container.innerHTML = "<p>No hay proyectos registrados.</p>";
    return;
  }
  container.innerHTML = context.projects
    .map((project) => {
      const budget = numberValue(project.budget);
      const spent = getProjectSummary(project.id);
      const utilization = budget > 0 ? (spent / budget) * 100 : 0;
      const visualUtilization = Math.min(Math.max(utilization, 0), 100);
      const riskClass = getRiskClass(utilization);
      const riskText = utilization >= 100 ? "Sobre presupuesto" : utilization >= 80 ? "En riesgo" : "Controlado";
      const fillClass = utilization >= 100 ? "fill-arriendos" : utilization >= 80 ? "fill-equipamientos" : "fill-alimentacion";
      return `
        <div class="health-item">
          <div class="health-head">
            <strong>${project.name}</strong>
            <span class="${riskClass}">${utilization.toFixed(1)}%</span>
          </div>
          <div class="bar-track">
            <div class="bar-fill ${fillClass}" style="width:${visualUtilization.toFixed(1)}%"></div>
          </div>
          <p class="health-meta ${riskClass}">
            ${riskText} · Gastado ${formatCurrency(spent)} de ${formatCurrency(budget)} · Centro ${getProjectCenterCode(
              project
            )} · Cuenta ${getProjectAccountCode(project)}
          </p>
        </div>
      `;
    })
    .join("");
}

function renderAlerts() {
  const context = getDashboardContext();
  const container = document.getElementById("alerts-list");
  if (!container) return;
  if (!context.projects.length) {
    container.innerHTML = '<div class="alert-item low">Sin proyectos cargados.</div>';
    return;
  }
  const budgetAlerts = context.projects.map((project) => {
    const budget = numberValue(project.budget);
    const spent = getProjectSummary(project.id);
    const utilization = budget > 0 ? (spent / budget) * 100 : 0;
    if (utilization >= 100) {
      return {
        level: "high",
        text: `${project.name} excedido (${utilization.toFixed(1)}%). Saldo: ${formatCurrency(budget - spent)}.`,
      };
    }
    if (utilization >= 80) {
      return {
        level: "medium",
        text: `${project.name} en riesgo (${utilization.toFixed(1)}% del presupuesto usado).`,
      };
    }
    return {
      level: "low",
      text: `${project.name} controlado (${utilization.toFixed(1)}% usado).`,
    };
  });

  const upcomingDate = new Date();
  upcomingDate.setDate(upcomingDate.getDate() + getIncomePlanAlertDays());
  const upcomingISO = upcomingDate.toISOString().slice(0, 10);
  const todayISO = getTodayISO();
  const dashboardProjects = getDashboardProjectIds();

  const dueAlerts = context.expenses
    .filter((expense) => expense.dueDate && getExpenseDisplayStatus(expense) !== "Pagado")
    .filter((expense) => {
      const status = getExpenseDisplayStatus(expense);
      return status === "Vencido" || expense.dueDate <= upcomingISO;
    })
    .sort((a, b) => (a.dueDate > b.dueDate ? 1 : -1))
    .slice(0, 6)
    .map((expense) => {
      const status = getExpenseDisplayStatus(expense);
      if (status === "Vencido") {
        return {
          level: "high",
          text: `Gasto vencido (${expense.type || "Otro"}) en ${getProjectName(expense.projectId)}: ${
            expense.description
          } · vencio ${expense.dueDate} · ${formatCurrency(expense.amount)}.`,
        };
      }
      return {
        level: "medium",
        text: `Gasto por vencer (${expense.type || "Otro"}) en ${getProjectName(expense.projectId)}: ${
          expense.description
        } · vence ${expense.dueDate} · ${formatCurrency(expense.amount)}.`,
      };
    });

  const incomePlanAlerts = state.incomePlans
    .filter((plan) => plan.date && dashboardProjects.has(plan.projectId))
    .filter((plan) => isIncomePlanPending(plan))
    .filter((plan) => plan.date < todayISO || plan.date <= upcomingISO)
    .sort((a, b) => (a.date > b.date ? 1 : -1))
    .slice(0, 6)
    .map((plan) => {
      const status = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
      if (plan.date < todayISO) {
        return {
          level: "high",
          text: `Ingreso previsto vencido (${status}) en ${getProjectName(plan.projectId)}: ${plan.concept || plan.milestone || "Sin concepto"} · vencio ${plan.date} · ${formatCurrency(plan.amount)}.`,
        };
      }
      return {
        level: "medium",
        text: `Ingreso por facturar (${status}) en ${getProjectName(plan.projectId)}: ${plan.concept || plan.milestone || "Sin concepto"} · vence ${plan.date} · ${formatCurrency(plan.amount)}.`,
      };
    });

  const alerts = [...incomePlanAlerts, ...dueAlerts, ...budgetAlerts];
  container.innerHTML = alerts.map((alert) => `<div class="alert-item ${alert.level}">${alert.text}</div>`).join("");
}

function renderProjectsTable() {
  const tbody = document.querySelector("#projects-table tbody");
  if (!state.projects.length) {
    renderEmptyTableState(tbody, 5, "Aún no hay proyectos. Crea un cliente y luego un proyecto para comenzar.");
    return;
  }
  tbody.innerHTML = state.projects
    .map((project) => {
      const ratesSummary = getProjectRateItemsSummary(project);
      const compactQuantity = getProjectRateItemsCompactQuantity(project);
      return `
        <tr>
          <td>
            <strong>${project.name}</strong><br />
            <span class="timeline-meta">${getProjectClientName(project)} · ${normalizeProjectStatus(project.status)}</span>
          </td>
          <td><span class="timeline-meta">${ratesSummary}</span></td>
          <td>${compactQuantity}</td>
          <td>${formatCurrency(project.budget)}</td>
          <td>
            <button class="action-inline edit" type="button" data-action="edit-project" data-id="${project.id}">Editar</button>
            <button class="action-inline delete" type="button" data-action="delete-project" data-id="${project.id}">Eliminar</button>
          </td>
        </tr>
      `;
    })
    .join("");
}

function renderClientsTable() {
  if (!state.clients.length) {
    renderEmptyTableState(clientsTableBody, 11, "Sin clientes cargados. Agrega clientes para vincular proyectos e ingresos.");
    return;
  }
  clientsTableBody.innerHTML = state.clients
    .map(
      (client) => `
      <tr>
        <td>${client.businessName || "-"}</td>
        <td>${normalizeCostCenterCode(client.costCenter) || "-"}</td>
        <td>${client.rut || "-"}</td>
        <td>${client.businessLine || "-"}</td>
        <td>${client.address || "-"}</td>
        <td>${client.city || "-"}</td>
        <td>${client.email || "-"}</td>
        <td>${client.phone || "-"}</td>
        <td>${client.contactName || "-"}</td>
        <td>${client.paymentTerms || "-"}</td>
        <td>
          <button class="action-inline edit" type="button" data-action="edit-client" data-id="${client.id}">Editar</button>
          <button class="action-inline secondary" type="button" data-action="edit-client-rates" data-id="${client.id}">Tarifas</button>
          <button class="action-inline delete" type="button" data-action="delete-client" data-id="${client.id}">Eliminar</button>
        </td>
      </tr>
      `
    )
    .join("");
}

function getFilteredPlans() {
  const projectId = state.planningFilters.projectId;
  const baseIncomePlans = projectId ? state.incomePlans.filter((item) => item.projectId === projectId) : state.incomePlans;
  const autoIncomePlans = baseIncomePlans.filter((item) => item.autoGenerated);
  const incomePlans = autoIncomePlans.length ? autoIncomePlans : baseIncomePlans;
  const expensePlans = projectId ? state.expensePlans.filter((item) => item.projectId === projectId) : state.expensePlans;
  return { incomePlans, expensePlans };
}

function renderPlanningKpis(incomePlans, expensePlans) {
  const plannedIncome = incomePlans.reduce((sum, item) => sum + numberValue(item.amount), 0);
  const plannedExpense = expensePlans.reduce((sum, item) => sum + numberValue(item.amount), 0);
  const margin = plannedIncome - plannedExpense;
  const actualIncome = state.incomes
    .filter((income) => !state.planningFilters.projectId || income.projectId === state.planningFilters.projectId)
    .reduce((sum, item) => sum + numberValue(item.amount), 0);
  const actualExpense = state.expenses
    .filter((expense) => !state.planningFilters.projectId || expense.projectId === state.planningFilters.projectId)
    .reduce((sum, item) => sum + numberValue(item.amount), 0);
  const actualMargin = actualIncome - actualExpense;

  planningKpis.innerHTML = `
    <article class="income-card">
      <h4>Ingreso Planificado</h4>
      <p>${formatCurrency(plannedIncome)}</p>
    </article>
    <article class="income-card">
      <h4>Gasto Planificado</h4>
      <p>${formatCurrency(plannedExpense)}</p>
    </article>
    <article class="income-card">
      <h4>Margen Planificado</h4>
      <p>${formatCurrency(margin)}</p>
    </article>
    <article class="income-card">
      <h4>Margen Real Actual</h4>
      <p>${formatCurrency(actualMargin)}</p>
    </article>
  `;
}

function renderIncomePlansTable(incomePlans) {
  if (!incomePlans.length) {
    const tbody = document.querySelector("#income-plans-table tbody");
    renderEmptyTableState(tbody, 7, "No hay planes de ingreso para este filtro.");
    return;
  }
  const tbody = document.querySelector("#income-plans-table tbody");
  tbody.innerHTML = incomePlans
    .slice()
    .sort((a, b) => (a.date > b.date ? 1 : -1))
    .map(
      (plan) => {
        const status = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
        const statusClass = getIncomePlanStatusClass(status);
        const nextStatus = getIncomePlanNextStatus(status);
        const prevStatus = getIncomePlanPrevStatus(status);
        return `
      <tr>
        <td>${getProjectName(plan.projectId)}</td>
        <td>${plan.date || "-"}</td>
        <td>${plan.milestone || "-"}${plan.autoGenerated ? " (Auto)" : ""}</td>
        <td>${plan.concept || "-"}</td>
        <td><span class="status-pill ${statusClass}">${status}</span></td>
        <td>${formatCurrency(plan.amount)}</td>
        <td>
          ${prevStatus ? `<button class="action-inline secondary" type="button" data-action="revert-income-plan" data-id="${plan.id}">Retroceder</button>` : ""}
          ${nextStatus ? `<button class="action-inline edit" type="button" data-action="advance-income-plan" data-id="${plan.id}">Avanzar</button>` : ""}
          ${!plan.autoGenerated ? `<button class="action-inline edit" type="button" data-action="edit-income-plan" data-id="${plan.id}">Editar</button>` : ""}
          ${!plan.autoGenerated ? `<button class="action-inline delete" type="button" data-action="delete-income-plan" data-id="${plan.id}">Eliminar</button>` : ""}
        </td>
      </tr>
      `;
      }
    )
    .join("");
}

function renderExpensePlansTable(expensePlans) {
  if (!expensePlans.length) {
    const tbody = document.querySelector("#expense-plans-table tbody");
    renderEmptyTableState(tbody, 7, "No hay planes de gasto para este filtro.");
    return;
  }
  const tbody = document.querySelector("#expense-plans-table tbody");
  tbody.innerHTML = expensePlans
    .slice()
    .sort((a, b) => (a.date > b.date ? 1 : -1))
    .map(
      (plan) => `
      <tr>
        <td>${getProjectName(plan.projectId)}</td>
        <td>${plan.date || "-"}</td>
        <td>${plan.category || "-"}</td>
        <td>${plan.concept || "-"}</td>
        <td>${plan.owner || "-"}</td>
        <td>${formatCurrency(plan.amount)}</td>
        <td>
          <button class="action-inline edit" type="button" data-action="edit-expense-plan" data-id="${plan.id}">Editar</button>
          <button class="action-inline delete" type="button" data-action="delete-expense-plan" data-id="${plan.id}">Eliminar</button>
        </td>
      </tr>
      `
    )
    .join("");
}

function renderPlanningSection() {
  const { incomePlans, expensePlans } = getFilteredPlans();
  renderPlanningKpis(incomePlans, expensePlans);
  renderIncomePlansTable(incomePlans);
  renderExpensePlansTable(expensePlans);
}

function getExpenseDisplayStatus(expense) {
  const baseStatus = expense.status || "Pendiente";
  if (baseStatus !== "Pagado" && expense.dueDate && expense.dueDate < getTodayISO()) {
    return "Vencido";
  }
  return baseStatus;
}

function getExpenseStatusClass(status) {
  if (status === "Pagado") return "status-pagado";
  if (status === "Vencido") return "status-vencido";
  return "status-pendiente";
}

function filterExpense(expense) {
  if (expense.category !== state.selectedCategory) return false;
  if (state.filters.projectId && expense.projectId !== state.filters.projectId) return false;
  if (state.filters.imputationType && normalizeExpenseImputationType(expense.imputationType) !== state.filters.imputationType) return false;
  if (state.filters.from && expense.date < state.filters.from) return false;
  if (state.filters.to && expense.date > state.filters.to) return false;
  if (state.filters.text) {
    const status = getExpenseDisplayStatus(expense);
    const haystack = `${expense.description} ${expense.owner || ""} ${expense.subcategory || ""} ${
      expense.type || ""
    } ${status} ${getExpenseProjectLabel(expense)} ${expense.category} ${getExpenseImputationSearchText(expense)}`.toLowerCase();
    if (!haystack.includes(state.filters.text.toLowerCase())) return false;
  }
  return true;
}

function renderExpensesTable() {
  const filtered = state.expenses.filter(filterExpense).sort((a, b) => (a.date < b.date ? 1 : -1));
  const total = filtered.reduce((sum, expense) => sum + numberValue(expense.amount), 0);
  document.getElementById("category-total").textContent = `Total ${state.selectedCategory} (filtrado): ${formatCurrency(total)}`;
  const tbody = document.querySelector("#expenses-table tbody");
  if (!filtered.length) {
    renderEmptyTableState(tbody, 13, "No hay gastos que coincidan con el filtro seleccionado.");
    return;
  }
  tbody.innerHTML = filtered
    .map(
      (expense) => `
        <tr>
          <td>${expense.date}</td>
          <td>${expense.dueDate || "-"}</td>
          <td>${expense.type || "Otro"}</td>
          <td>${getExpenseProjectLabel(expense)}</td>
          <td>${expense.category}</td>
          <td>${expense.subcategory || "-"}</td>
          <td>${expense.description}</td>
          <td>${expense.owner || "-"}</td>
          <td>${renderExpenseImputationPill(expense)}</td>
          <td><span class="status-pill ${getExpenseStatusClass(getExpenseDisplayStatus(expense))}">${getExpenseDisplayStatus(expense)}</span></td>
          <td>${expense.paymentDate || "-"}</td>
          <td>${formatCurrency(expense.amount)}</td>
          <td>
            <button class="action-inline edit" type="button" data-action="edit-expense" data-id="${expense.id}">Editar</button>
            <button class="action-inline delete" type="button" data-action="delete-expense" data-id="${expense.id}">Eliminar</button>
          </td>
        </tr>
      `
    )
    .join("");
}

function filterAllExpense(expense) {
  const status = getExpenseDisplayStatus(expense);
  if (state.allExpensesFilters.projectId && expense.projectId !== state.allExpensesFilters.projectId) return false;
  if (state.allExpensesFilters.category && expense.category !== state.allExpensesFilters.category) return false;
  if (state.allExpensesFilters.status && status !== state.allExpensesFilters.status) return false;
  if (
    state.allExpensesFilters.imputationType &&
    normalizeExpenseImputationType(expense.imputationType) !== state.allExpensesFilters.imputationType
  ) {
    return false;
  }
  if (state.allExpensesFilters.from && expense.date < state.allExpensesFilters.from) return false;
  if (state.allExpensesFilters.to && expense.date > state.allExpensesFilters.to) return false;
  if (state.allExpensesFilters.text) {
    const haystack = `${expense.description} ${expense.owner || ""} ${expense.subcategory || ""} ${
      expense.type || ""
    } ${status} ${getExpenseProjectLabel(expense)} ${expense.category} ${getExpenseImputationSearchText(expense)}`.toLowerCase();
    if (!haystack.includes(state.allExpensesFilters.text.toLowerCase())) return false;
  }
  return true;
}

function renderAllExpensesSection() {
  if (!allExpensesTableBody || !allExpensesTotal) return;
  const filtered = state.expenses.filter(filterAllExpense).sort((a, b) => (a.date < b.date ? 1 : -1));
  const total = filtered.reduce((sum, expense) => sum + numberValue(expense.amount), 0);
  allExpensesTotal.textContent = `Registros: ${filtered.length} · Total: ${formatCurrency(total)}`;
  if (!filtered.length) {
    renderEmptyTableState(allExpensesTableBody, 13, "No hay gastos que coincidan con los filtros de la vista actual.");
    return;
  }
  allExpensesTableBody.innerHTML = filtered
    .map((expense) => {
      const status = getExpenseDisplayStatus(expense);
      return `
        <tr>
          <td>${expense.date}</td>
          <td>${expense.dueDate || "-"}</td>
          <td>${expense.type || "Otro"}</td>
          <td>${getExpenseProjectLabel(expense)}</td>
          <td>${expense.category}</td>
          <td>${expense.subcategory || "-"}</td>
          <td>${expense.description}</td>
          <td>${expense.owner || "-"}</td>
          <td>${renderExpenseImputationPill(expense)}</td>
          <td><span class="status-pill ${getExpenseStatusClass(status)}">${status}</span></td>
          <td>${expense.paymentDate || "-"}</td>
          <td>${formatCurrency(expense.amount)}</td>
          <td>
            <button class="action-inline edit" type="button" data-action="edit-expense" data-id="${expense.id}">Editar</button>
            <button class="action-inline delete" type="button" data-action="delete-expense" data-id="${expense.id}">Eliminar</button>
          </td>
        </tr>
      `;
    })
    .join("");
}

function getTodayISO() {
  return new Date().toISOString().slice(0, 10);
}

function getIncomeDisplayStatus(income) {
  const baseStatus = income.status || "Pendiente";
  if (baseStatus !== "Pagado" && income.dueDate && income.dueDate < getTodayISO()) {
    return "Vencido";
  }
  return baseStatus;
}

function getIncomeStatusClass(status) {
  if (status === "Pagado") return "status-pagado";
  if (status === "Parcial") return "status-parcial";
  if (status === "Vencido") return "status-vencido";
  return "status-pendiente";
}

function filterIncome(income) {
  if (state.incomeFilters.projectId && income.projectId !== state.incomeFilters.projectId) return false;
  if (state.incomeFilters.from && income.date < state.incomeFilters.from) return false;
  if (state.incomeFilters.to && income.date > state.incomeFilters.to) return false;
  const status = getIncomeDisplayStatus(income);
  if (state.incomeFilters.status && status !== state.incomeFilters.status) return false;
  if (state.incomeFilters.text) {
    const haystack = `${getClientName(income.clientId) || income.clientName} ${income.documentNumber} ${income.concept} ${income.contactPerson || ""}`.toLowerCase();
    if (!haystack.includes(state.incomeFilters.text.toLowerCase())) return false;
  }
  return true;
}

function getFilteredIncomes() {
  return state.incomes.filter(filterIncome).sort((a, b) => (a.date < b.date ? 1 : -1));
}

function renderIncomeKpis(filteredIncomes) {
  const total = filteredIncomes.reduce((sum, income) => sum + numberValue(income.amount), 0);
  const paid = filteredIncomes
    .filter((income) => getIncomeDisplayStatus(income) === "Pagado")
    .reduce((sum, income) => sum + numberValue(income.amount), 0);
  const pending = total - paid;
  const recovery = total > 0 ? (paid / total) * 100 : 0;

  incomeKpis.innerHTML = `
    <article class="income-card">
      <h4>Total Facturado</h4>
      <p>${formatCurrency(total)}</p>
    </article>
    <article class="income-card">
      <h4>Total Cobrado</h4>
      <p>${formatCurrency(paid)}</p>
    </article>
    <article class="income-card">
      <h4>Total Pendiente</h4>
      <p>${formatCurrency(pending)}</p>
    </article>
    <article class="income-card">
      <h4>Cobranza</h4>
      <p>${recovery.toFixed(1)}%</p>
    </article>
  `;
}

function renderIncomesTable(filteredIncomes) {
  const tbody = document.querySelector("#incomes-table tbody");
  if (!filteredIncomes.length) {
    renderEmptyTableState(tbody, 11, "No hay ingresos con los filtros actuales.");
    return;
  }
  tbody.innerHTML = filteredIncomes
    .map((income) => {
      const status = getIncomeDisplayStatus(income);
      const statusClass = getIncomeStatusClass(status);
      return `
        <tr>
          <td>${income.date}</td>
          <td>${getClientName(income.clientId) || income.clientName || "-"}</td>
          <td>${getProjectName(income.projectId)}</td>
          <td>${income.documentNumber || "-"}</td>
          <td>${income.concept || "-"}</td>
          <td>${income.dueDate || "-"}</td>
          <td><span class="status-pill ${statusClass}">${status}</span></td>
          <td>${income.paymentDate || "-"}</td>
          <td>${income.paymentMethod || "-"}</td>
          <td>${income.contactPerson || "-"}</td>
          <td>${formatCurrency(income.amount)}</td>
          <td>
            <button class="action-inline edit" type="button" data-action="edit-income" data-id="${income.id}">Editar</button>
            <button class="action-inline delete" type="button" data-action="delete-income" data-id="${income.id}">Eliminar</button>
          </td>
        </tr>
      `;
    })
    .join("");
}

function renderIncomesSection() {
  const filtered = getFilteredIncomes();
  renderIncomeKpis(filtered);
  renderIncomesTable(filtered);
}

function renderAll() {
  ensureClients();
  ensureProjectClientLinks();
  ensureClientsHaveCostCenters();
  ensureProjectsCostStructure();
  ensureProjectFields();
  ensureExpenseFields();
  ensureIncomeFields();
  ensureCategories();
  ensureSubcategories();
  renderSmartLists();
  renderProjectSelect();
  renderAutoCostCenterPreview();
  renderExpenseCategoriesSelect();
  renderCategoryTabs();
  renderDashboardProjectFilter();
  renderFilterProjects();
  renderAllExpensesFilterProjects();
  renderIncomeFilterProjects();
  renderPlanningFilterProjects();
  renderSubcategoryCategorySelect();
  renderSubcategoryCatalogTable();
  renderSummary();
  renderCategoryChart();
  renderResponsibleBars();
  renderProjectHealth();
  renderProjectBars();
  renderMonthlyExpenseBars();
  renderDashboardPlansPanel();
  renderAlerts();
  renderProjectsTable();
  renderClientsTable();
  renderExpensesTable();
  renderAllExpensesSection();
  renderIncomesSection();
  renderPlanningSection();
  renderVerificationCards();
  applyOperationalView();
}

function csvEscape(value) {
  const text = String(value ?? "");
  if (text.includes('"') || text.includes(",") || text.includes("\n")) return `"${text.replace(/"/g, '""')}"`;
  return text;
}

function downloadFile(content, filename, type) {
  const blob = new Blob([content], { type });
  const url = URL.createObjectURL(blob);
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}

function exportProjectsCSV() {
  const rows = [
      [
        "Proyecto",
        "Cliente",
        "Region",
        "Comuna",
        "Inicio",
      "DuracionDias",
      "Termino",
      "FinalReal",
      "EstadoProyecto",
      "CumplimientoDias",
      "CumplimientoEstado",
        "CentroCostosCliente",
        "CuentaProyecto",
        "TarifasJSON",
        "Tarifa",
        "MonedaTarifa",
        "Cantidad",
        "ValorUF",
        "Presupuesto",
        "Gastado",
        "Saldo",
      ],
      ...state.projects.map((project) => {
        const spent = getProjectSummary(project.id);
      const rateItems = getProjectRateItemsForStorage(project);
      const primary = rateItems[0] || {};
      const budget = numberValue(project.budget);
      const balance = budget - spent;
      const tarifsJson = JSON.stringify(rateItems);
      return [
        project.name,
        getProjectClientName(project),
        project.region || "",
        project.comuna || "",
        project.startDate || "",
        Math.max(0, Math.round(numberValue(project.durationDays))),
        project.endDate || "",
        project.actualEndDate || "",
        normalizeProjectStatus(project.status),
        getProjectComplianceDays(project) ?? "",
        getProjectComplianceLabel(project),
        getProjectCenterCode(project),
        getProjectAccountCode(project),
        tarifsJson,
        numberValue(primary.rateValue),
        normalizeProjectRateCurrency(primary.rateCurrency),
        numberValue(primary.quantity),
        normalizeProjectRateCurrency(primary.rateCurrency) === "UF" ? numberValue(primary.ufValue) : "",
        budget,
        spent,
        balance,
      ];
    }),
  ];
  const csv = `\uFEFF${rows.map((row) => row.map(csvEscape).join(",")).join("\n")}`;
  const date = new Date().toISOString().slice(0, 10);
  downloadFile(csv, `proyectos_${sanitizeFilename(date)}.csv`, "text/csv;charset=utf-8;");
}

function exportExpensesCSV() {
  const rows = [
    [
      "Fecha",
      "Vencimiento",
      "Tipo",
      "Proyecto",
      "CentroCostos",
      "CuentaProyecto",
      "Imputacion",
      "CentroCostoImputado",
      "CuentaImputada",
      "Categoria",
      "Subcategoria",
      "Descripcion",
      "Responsable",
      "Estado",
      "FechaPago",
      "Monto",
    ],
    ...state.expenses
      .slice()
      .sort((a, b) => (a.date > b.date ? 1 : -1))
      .map((expense) => {
        const project = getProjectById(expense.projectId);
        const imputation = getExpenseImputationInfo(expense);
        return [
          expense.date,
          expense.dueDate || "",
          expense.type || "Otro",
          project?.name || "N/A",
          getProjectCenterCode(project),
          getProjectAccountCode(project),
          imputation.label,
          imputation.centerCode,
          imputation.accountCode || "",
          expense.category,
          expense.subcategory || "",
          expense.description,
          expense.owner || "",
          getExpenseDisplayStatus(expense),
          expense.paymentDate || "",
          numberValue(expense.amount),
        ];
      }),
  ];
  const csv = `\uFEFF${rows.map((row) => row.map(csvEscape).join(",")).join("\n")}`;
  const date = new Date().toISOString().slice(0, 10);
  downloadFile(csv, `gastos_${sanitizeFilename(date)}.csv`, "text/csv;charset=utf-8;");
}

function exportIncomesCSV() {
  const rows = [
    [
      "FechaEmision",
      "Cliente",
      "Proyecto",
      "CentroCostos",
      "CuentaProyecto",
      "Documento",
      "Concepto",
      "Vencimiento",
      "Estado",
      "FechaPago",
      "MetodoPago",
      "ResponsableCliente",
      "Monto",
    ],
    ...state.incomes
      .slice()
      .sort((a, b) => (a.date > b.date ? 1 : -1))
      .map((income) => {
        const project = getProjectById(income.projectId);
        return [
          income.date,
          getClientName(income.clientId) || income.clientName || "",
          project?.name || "N/A",
          getProjectCenterCode(project),
          getProjectAccountCode(project),
          income.documentNumber || "",
          income.concept || "",
          income.dueDate || "",
          getIncomeDisplayStatus(income),
          income.paymentDate || "",
          income.paymentMethod || "",
          income.contactPerson || "",
          numberValue(income.amount),
        ];
      }),
  ];
  const csv = `\uFEFF${rows.map((row) => row.map(csvEscape).join(",")).join("\n")}`;
  const date = new Date().toISOString().slice(0, 10);
  downloadFile(csv, `ingresos_${sanitizeFilename(date)}.csv`, "text/csv;charset=utf-8;");
}

function exportBackupJSON() {
  const payload = {
    exportedAt: new Date().toISOString(),
    clients: state.clients,
    projects: state.projects,
    expenses: state.expenses,
    incomes: state.incomes,
    incomePlans: state.incomePlans,
    expensePlans: state.expensePlans,
    categories: state.categories,
    projectTypeCatalog: state.projectTypeCatalog,
    subcategoriesByCategory: state.subcategoriesByCategory,
    operationalView: state.operationalView,
    selectedCategory: state.selectedCategory,
    dashboardProjectId: state.dashboardProjectId,
    filters: state.filters,
    incomeFilters: state.incomeFilters,
    planningFilters: state.planningFilters,
    allExpensesFilters: state.allExpensesFilters,
    settings: state.settings,
    migrations: state.migrations,
  };
  const filename = `respaldo_control_gastos_${sanitizeFilename(new Date().toISOString().slice(0, 10))}.json`;
  downloadFile(JSON.stringify(payload, null, 2), filename, "application/json;charset=utf-8;");
}

function importBackupJSON(file) {
  const reader = new FileReader();
  reader.onload = () => {
    try {
      const data = JSON.parse(String(reader.result || "{}"));
      if (!Array.isArray(data.projects) || !Array.isArray(data.expenses)) {
        alert("Respaldo invalido: faltan proyectos o gastos.");
        return;
      }
      state.clients = Array.isArray(data.clients) ? data.clients : [];
      state.projects = data.projects;
      state.expenses = data.expenses;
      state.incomes = Array.isArray(data.incomes) ? data.incomes : [];
      state.incomePlans = Array.isArray(data.incomePlans) ? data.incomePlans : [];
      state.expensePlans = Array.isArray(data.expensePlans) ? data.expensePlans : [];
      state.categories = Array.isArray(data.categories) ? data.categories : [...DEFAULT_CATEGORIES];
      state.projectTypeCatalog = normalizeProjectTypeList(data.projectTypeCatalog || DEFAULT_PROJECT_TYPES);
      state.subcategoriesByCategory =
        data.subcategoriesByCategory && typeof data.subcategoriesByCategory === "object" ? data.subcategoriesByCategory : {};
      state.operationalView = normalizeOperationalView(data.operationalView);
      state.selectedCategory = data.selectedCategory || state.categories[0] || "RRHH";
      state.dashboardProjectId = data.dashboardProjectId || "";
      state.filters = { projectId: "", imputationType: "", from: "", to: "", text: "" };
      state.incomeFilters = {
        projectId: data.incomeFilters?.projectId || "",
        status: data.incomeFilters?.status || "",
        from: data.incomeFilters?.from || "",
        to: data.incomeFilters?.to || "",
        text: data.incomeFilters?.text || "",
      };
      state.planningFilters = {
        projectId: data.planningFilters?.projectId || "",
      };
      state.allExpensesFilters = {
        projectId: data.allExpensesFilters?.projectId || "",
        category: data.allExpensesFilters?.category || "",
        status: data.allExpensesFilters?.status || "",
        imputationType: data.allExpensesFilters?.imputationType || "",
        from: data.allExpensesFilters?.from || "",
        to: data.allExpensesFilters?.to || "",
        text: data.allExpensesFilters?.text || "",
      };
      state.settings = data.settings || {};
      state.migrations = data.migrations || { historicalExpensesMarkedPaid: false };
      ensureClients();
      ensureProjectClientLinks();
      ensureClientsHaveCostCenters();
      ensureProjectsCostStructure();
      ensureProjectFields();
      ensureProjectTypeCatalog();
      ensureExpenseFields();
      ensureIncomeFields();
      ensureSettings();
      ensureIncomePlanFields();
      ensureCategories();
      ensureSubcategories();
      runStateMigrations();
      save();
      renderAll();
      alert("Respaldo importado correctamente.");
    } catch (error) {
      alert("No se pudo importar el respaldo JSON.");
    }
  };
  reader.readAsText(file);
}

function handleProjectActionClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const action = button.dataset.action;
  const id = button.dataset.id;
  if (action === "edit-project") {
    openProjectModalForEdit(id);
    return;
  }
  if (action === "delete-project") {
    if (!confirm("Eliminar proyecto y todos sus gastos asociados?")) return;
    state.projects = state.projects.filter((project) => project.id !== id);
    state.expenses = state.expenses.filter((expense) => expense.projectId !== id);
    state.incomes = state.incomes.filter((income) => income.projectId !== id);
    state.incomePlans = state.incomePlans.filter((plan) => plan.projectId !== id);
    state.expensePlans = state.expensePlans.filter((plan) => plan.projectId !== id);
    if (state.filters.projectId === id) state.filters.projectId = "";
    if (state.allExpensesFilters.projectId === id) state.allExpensesFilters.projectId = "";
    if (state.incomeFilters.projectId === id) state.incomeFilters.projectId = "";
    if (state.planningFilters.projectId === id) state.planningFilters.projectId = "";
    if (state.dashboardProjectId === id) state.dashboardProjectId = "";
    save();
    renderAll();
  }
}

function handleExpenseActionClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const action = button.dataset.action;
  const id = button.dataset.id;
  if (action === "edit-expense") {
    openExpenseModalForEdit(id);
    return;
  }
  const expense = state.expenses.find((item) => item.id === id);
  if (!expense) return;
  if (action === "delete-expense") {
    if (!confirm("Eliminar este gasto?")) return;
    state.expenses = state.expenses.filter((item) => item.id !== id);
    save();
    renderAll();
  }
}

function handleIncomeActionClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const action = button.dataset.action;
  const id = button.dataset.id;
  if (action === "edit-income") {
    openIncomeModalForEdit(id);
    return;
  }
  const income = state.incomes.find((item) => item.id === id);
  if (!income) return;

  if (action === "delete-income") {
    if (!confirm("Eliminar este ingreso?")) return;
    state.incomes = state.incomes.filter((item) => item.id !== id);
    save();
    renderAll();
  }
}

function handleClientActionClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const action = button.dataset.action;
  const id = button.dataset.id;
  if (action === "edit-client") {
    openClientModalForEdit(id);
    return;
  }
  if (action === "edit-client-rates") {
    openClientRateModal(id);
    return;
  }
  const client = getClientById(id);
  if (!client) return;

  if (action === "delete-client") {
    const linkedProjects = state.projects.filter((project) => project.clientId === client.id);
    if (linkedProjects.length) {
      alert("No puedes eliminar este cliente porque tiene proyectos vinculados.");
      return;
    }
    if (!confirm("Eliminar este cliente comercial?")) return;
    state.clients = state.clients.filter((item) => item.id !== client.id);
    state.incomes = state.incomes.filter((income) => income.clientId !== client.id);
    save();
    renderAll();
  }
}

function handleIncomePlanActionClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const action = button.dataset.action;
  const id = button.dataset.id;
  const plan = state.incomePlans.find((item) => item.id === id);
  if (!plan) return;

  if (action === "advance-income-plan") {
    const nextStatus = getIncomePlanNextStatus(plan.workflowStatus);
    if (nextStatus) {
      plan.workflowStatus = nextStatus;
      save();
      renderAll();
    }
    return;
  }

  if (action === "revert-income-plan") {
    const prevStatus = getIncomePlanPrevStatus(plan.workflowStatus);
    if (prevStatus) {
      plan.workflowStatus = prevStatus;
      save();
      renderAll();
    }
    return;
  }
}

function handleExpensePlanActionClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const action = button.dataset.action;
  const id = button.dataset.id;
  if (action === "edit-expense-plan") {
    openPlanExpenseModalForEdit(id);
    return;
  }
  const plan = state.expensePlans.find((item) => item.id === id);
  if (!plan) return;

  if (action === "delete-expense-plan") {
    if (!confirm("Eliminar este plan de gasto?")) return;
    state.expensePlans = state.expensePlans.filter((item) => item.id !== id);
    save();
    renderAll();
  }
}

function openNewCategoryPrompt() {
  openQuickCategoryInline();
}

function clearAllExpenses() {
  if (!state.expenses.length) {
    alert("No hay gastos cargados para eliminar.");
    return;
  }
  if (!confirm("Se eliminaran todos los gastos cargados. Deseas continuar?")) return;
  state.expenses = [];
  state.filters = { projectId: "", imputationType: "", from: "", to: "", text: "" };
  state.allExpensesFilters = { projectId: "", category: "", status: "", imputationType: "", from: "", to: "", text: "" };
  save();
  renderAll();
}

function toggleExpenseProjectField() {
  if (!expenseImputationTypeSelect) return;
  const type = normalizeExpenseImputationType(expenseImputationTypeSelect.value);
  const showClient = type === EXPENSE_IMPUTATION_CLIENT;
  if (expenseProjectField) {
    expenseProjectField.hidden = showClient;
    expenseProjectField.setAttribute("aria-hidden", showClient ? "true" : "false");
  }
  if (expenseClientField) {
    expenseClientField.hidden = !showClient;
    expenseClientField.setAttribute("aria-hidden", showClient ? "false" : "true");
  }
  if (projectSelect) projectSelect.required = !showClient;
  if (expenseClientSelect) expenseClientSelect.required = showClient;
  if (showClient && expenseClientSelect && !expenseClientSelect.value) {
    const project = getProjectById(projectSelect.value);
    if (project?.clientId) expenseClientSelect.value = project.clientId;
  }
}

function syncExpenseImputationTarget() {
  if (!expenseImputationTypeSelect || !expenseImputationTargetInput) return;
  toggleExpenseProjectField();
  const project = getProjectById(projectSelect.value);
  const selectedClientId = expenseClientSelect?.value || "";
  if (!project) {
    const info = getExpenseImputationInfo({
      clientId: selectedClientId,
      imputationType: expenseImputationTypeSelect.value,
    });
    expenseImputationTargetInput.value = info.displayCode ? `${info.label}: ${info.displayCode}` : "";
    return;
  }
  const info = getExpenseImputationInfo({
    projectId: project.id,
    clientId: selectedClientId,
    imputationType: expenseImputationTypeSelect.value,
  });
  expenseImputationTargetInput.value = `${info.label}: ${info.displayCode}`;
}

function maybeApplyExpenseImputationSuggestion() {
  if (!expenseImputationTypeSelect || expenseImputationManuallySet) return;
  const suggestedType = shouldSuggestClientImputation(
    expenseCategorySelect.value,
    expenseSubcategoryInput?.value,
    expenseDescriptionInput?.value
  )
    ? EXPENSE_IMPUTATION_CLIENT
    : EXPENSE_IMPUTATION_PROJECT;
  expenseImputationTypeSelect.value = suggestedType;
  syncExpenseImputationTarget();
}

function resetExpenseFormDefaults() {
  expenseForm.reset();
  document.getElementById("expense-date").valueAsDate = new Date();
  expenseDueDateInput.valueAsDate = new Date();
  expenseStatusSelect.value = "Pendiente";
  expenseTypeSelect.value = "Factura";
  expenseImputationManuallySet = false;
  if (expenseImputationTypeSelect) {
    expenseImputationTypeSelect.value = state.projects.length ? EXPENSE_IMPUTATION_PROJECT : EXPENSE_IMPUTATION_CLIENT;
  }
  renderExpenseSubcategorySuggestions();
  maybeApplyExpenseImputationSuggestion();
  syncExpensePaymentField();
  syncExpenseImputationTarget();
}

function syncExpensePaymentField() {
  const isPaid = expenseStatusSelect.value === "Pagado";
  if (isPaid) {
    expensePaymentDateInput.disabled = false;
    if (!expensePaymentDateInput.value) expensePaymentDateInput.valueAsDate = new Date();
  } else {
    expensePaymentDateInput.value = "";
    expensePaymentDateInput.disabled = true;
  }
}

function openQuickCategoryInline() {
  if (!quickCategoryInline) return;
  if (quickCategoryNameInput) quickCategoryNameInput.value = "";
  quickCategoryInline.hidden = false;
  requestAnimationFrame(() => {
    quickCategoryInline.classList.add("is-visible");
  });
  quickCategoryNameInput?.focus();
}

function resetQuickCategoryInline() {
  if (!quickCategoryInline) return;
  quickCategoryInline.classList.remove("is-visible");
  window.setTimeout(() => {
    if (!quickCategoryInline.classList.contains("is-visible")) {
      quickCategoryInline.hidden = true;
    }
  }, QUICK_CATEGORY_ANIMATION_MS);
  if (quickCategoryNameInput) quickCategoryNameInput.value = "";
}

function addCategoryFromQuickInput() {
  const name = quickCategoryNameInput ? quickCategoryNameInput.value.trim() : "";
  if (!name) {
    alert("Ingrese un nombre de categoría.");
    return;
  }

  if (!addCategory(name)) {
    alert("La categoria ya existe o es invalida.");
    return;
  }
  const createdCategory = findCategoryByName(name);
  ensureCategoryInSubcategoryMap(createdCategory);
  renderExpenseCategoriesSelect();
  if (createdCategory) expenseCategorySelect.value = createdCategory;
  renderExpenseSubcategorySuggestions();
  save();
  renderSubcategoryCatalogTable();
  resetQuickCategoryInline();
  expenseSubcategoryInput?.focus();
}

projectForm.addEventListener("submit", (event) => {
  event.preventDefault();
  const name = document.getElementById("project-name").value.trim();
  const clientId = projectClientSelect.value;
  const client = getClientById(clientId);
  const region = resolveRegionName(projectRegionSelect?.value);
  const comuna = resolveComunaName(region, projectComunaSelect?.value);
  const startDate = projectStartDateInput.value;
  const durationDays = Math.round(numberValue(projectDurationInput.value));
  const endDate = calculateEndDateFromDuration(startDate, durationDays);
  const actualEndDate = String(projectActualEndInput?.value || "").trim();
  const status = normalizeProjectStatus(projectStatusSelect?.value);
  const selectedProjectTypes = getSelectedProjectTypesFromForm();
  const costCenter = normalizeCostCenterCode(client?.costCenter);
  const editingProject = state.projectEditingId ? getProjectById(state.projectEditingId) : null;
  const projectTypeSet = new Set(selectedProjectTypes.map((type) => normalizeProjectTypeName(type).toLowerCase()));
  const accountCode = client
    ? editingProject && editingProject.clientId === client.id
      ? normalizeProjectAccountCode(editingProject.accountCode, costCenter) ||
        getNextProjectAccountCode(client.id, editingProject.id)
      : getNextProjectAccountCode(client.id, editingProject?.id || "")
    : "";
  const rateItems = getProjectRateItemsFromForm();
  const budget = calculateProjectRateItemsBudget(rateItems);
  const invalidRateItemType =
    rateItems.length && rateItems.some((item) => !projectTypeSet.has(normalizeProjectTypeName(item.projectType).toLowerCase()));

  if (
    !name ||
    !client ||
    (projectRegionSelect && HAS_REGION_DATA && !region) ||
    (projectComunaSelect && HAS_REGION_DATA && !comuna) ||
    !startDate ||
    !selectedProjectTypes.length ||
    !endDate ||
    durationDays <= 0 ||
    budget <= 0 ||
    !rateItems.length ||
    !costCenter ||
    !accountCode
  ) {
    alert("Completa los datos del proyecto. La duracion debe ser mayor a 0.");
    return;
  }

  const invalidUfRate = rateItems.some((item) => item.rateCurrency === "UF" && numberValue(item.ufValue) <= 0);
  if (invalidUfRate) {
    alert("Todas las tarifas en UF deben tener valor UF mayor a 0.");
    return;
  }

  if (invalidRateItemType) {
    alert("Cada tarifa debe estar vinculada a un tipo del proyecto.");
    return;
  }

  if (actualEndDate && !parseISODateAsUTC(actualEndDate)) {
    alert("La fecha final real no tiene formato valido.");
    return;
  }
  if (actualEndDate && actualEndDate < startDate) {
    alert("La fecha final real debe ser mayor o igual a la fecha inicio.");
    return;
  }
  const normalizedRateItems = rateItems.map((item) => normalizeProjectRateItem(item));
  const primary = normalizedRateItems[0] || {};

  if (editingProject) {
    const clientChanged = editingProject.clientId !== client.id;
    editingProject.name = name;
    editingProject.clientId = client.id;
    editingProject.clientName = client.businessName;
    editingProject.region = region;
    editingProject.comuna = comuna;
    editingProject.startDate = startDate;
    editingProject.durationDays = durationDays;
    editingProject.endDate = endDate;
    editingProject.actualEndDate = actualEndDate;
    editingProject.status = status;
    editingProject.projectTypes = selectedProjectTypes;
    editingProject.costCenter = costCenter;
    editingProject.accountCode = clientChanged ? getNextProjectAccountCode(client.id, editingProject.id) : accountCode;
    editingProject.rateItems = normalizedRateItems;
    editingProject.rateCurrency = normalizeProjectRateCurrency(primary.rateCurrency);
    editingProject.rateValue = numberValue(primary.rateValue);
    editingProject.quantity = numberValue(primary.quantity);
    editingProject.ufValue = editingProject.rateCurrency === "UF" ? numberValue(primary.ufValue) : 0;
    editingProject.budget = budget;
    regenerateProjectAutoIncomePlans(editingProject.id);
  } else {
    state.projects.push({
      id: crypto.randomUUID(),
      name,
      clientId: client.id,
      clientName: client.businessName,
      region,
      comuna,
      startDate,
      durationDays,
      endDate,
      actualEndDate,
      status,
      projectTypes: selectedProjectTypes,
      costCenter,
      accountCode,
      rateItems: normalizedRateItems,
      rateCurrency: normalizeProjectRateCurrency(primary.rateCurrency),
      rateValue: numberValue(primary.rateValue),
      quantity: numberValue(primary.quantity),
      ufValue: normalizeProjectRateCurrency(primary.rateCurrency) === "UF" ? numberValue(primary.ufValue) : 0,
      budget,
    });
    const createdProject = state.projects[state.projects.length - 1];
    if (createdProject) regenerateProjectAutoIncomePlans(createdProject.id);
  }

  state.projectEditingId = "";
  if (projectModalTitle) projectModalTitle.textContent = "Nuevo Proyecto";
  if (projectSubmitBtn) projectSubmitBtn.textContent = "Guardar Proyecto";
  projectForm.reset();
  projectClientSelect.value = "";
  if (projectStatusSelect) projectStatusSelect.value = DEFAULT_PROJECT_STATUS;
  projectStartDateInput.valueAsDate = new Date();
  projectDurationInput.value = "1";
  if (projectActualEndInput) projectActualEndInput.value = "";
  renderProjectRateItems([normalizeProjectRateItem({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 })]);
  syncProjectSchedulePreview();
  syncProjectBudgetPreview();
  renderProjectTypeSelect();
  if (projectTypeSelect && projectTypeSelect.options.length) {
    projectTypeSelect.options[0].selected = true;
  }
  renderAutoCostCenterPreview();
  save();
  renderAll();
  closeModal(projectModal);
});

expenseForm.addEventListener("submit", (event) => {
  event.preventDefault();
  const date = document.getElementById("expense-date").value;
  const dueDate = expenseDueDateInput.value;
  const projectId = projectSelect.value;
  const editingExpense = state.expenseEditingId ? state.expenses.find((item) => item.id === state.expenseEditingId) : null;
  const imputationType = normalizeExpenseImputationType(expenseImputationTypeSelect?.value);
  const requiresProject = imputationType === EXPENSE_IMPUTATION_PROJECT;
  const resolvedProject = projectId ? getProjectById(projectId) : null;
  const fallbackClientId = resolvedProject?.clientId || "";
  const clientId = imputationType === EXPENSE_IMPUTATION_CLIENT ? expenseClientSelect?.value || fallbackClientId : fallbackClientId;
  const type = expenseTypeSelect.value;
  const category = findCategoryByName(expenseCategorySelect.value) || expenseCategorySelect.value;
  ensureCategoryInSubcategoryMap(category);
  const subcategory = expenseSubcategoryInput.value.trim();
  const description = expenseDescriptionInput.value.trim();
  const amount = numberValue(expenseAmountInput.value);
  const owner = expenseOwnerInput.value.trim();
  const status = expenseStatusSelect.value;
  const paymentDate = status === "Pagado" ? expensePaymentDateInput.value || getTodayISO() : "";
  if (!date || !dueDate || dueDate < date || !type || !category || !description || amount <= 0) {
    alert("Completa los campos obligatorios del gasto. El vencimiento debe ser mayor o igual a la fecha.");
    return;
  }
  if (requiresProject && !projectId) {
    alert("Selecciona un proyecto para imputar el gasto.");
    return;
  }
  if (!requiresProject && !clientId) {
    alert("Selecciona un cliente para imputar el gasto.");
    return;
  }
  if (editingExpense) {
    editingExpense.date = date;
    editingExpense.dueDate = dueDate;
    editingExpense.type = type;
    editingExpense.projectId = projectId || "";
    editingExpense.clientId = clientId;
    editingExpense.imputationType = imputationType;
    editingExpense.category = category;
    editingExpense.subcategory = subcategory;
    editingExpense.description = description;
    editingExpense.amount = amount;
    editingExpense.owner = owner;
    editingExpense.status = ["Pendiente", "Pagado"].includes(status) ? status : "Pendiente";
    editingExpense.paymentDate = paymentDate;
  } else {
    state.expenses.push({
      id: crypto.randomUUID(),
      date,
      dueDate,
      type,
      projectId: projectId || "",
      clientId,
      category,
      subcategory,
      description,
      amount,
      owner,
      status: ["Pendiente", "Pagado"].includes(status) ? status : "Pendiente",
      paymentDate,
      imputationType,
    });
  }
  addSubcategoryToCategory(category, subcategory);
  resetExpenseFormForCreate();
  save();
  renderAll();
  closeModal(expenseModal);
});

incomeProjectSelect.addEventListener("change", () => {
  const project = getProjectById(incomeProjectSelect.value);
  if (project) incomeClientInput.value = getProjectClientName(project);
});

incomeForm.addEventListener("submit", (event) => {
  event.preventDefault();
  const date = document.getElementById("income-date").value;
  const projectId = incomeProjectSelect.value;
  const project = getProjectById(projectId);
  const clientId = project?.clientId || "";
  const clientName = getClientName(clientId);
  const documentNumber = document.getElementById("income-document").value.trim();
  const concept = document.getElementById("income-concept").value.trim();
  const amount = numberValue(document.getElementById("income-amount").value);
  const dueDate = document.getElementById("income-due-date").value;
  const status = document.getElementById("income-status").value;
  const paymentDate = document.getElementById("income-payment-date").value;
  const paymentMethod = document.getElementById("income-payment-method").value.trim();
  const contactPerson = document.getElementById("income-contact").value.trim();
  const editingIncome = state.incomeEditingId ? state.incomes.find((item) => item.id === state.incomeEditingId) : null;

  if (!date || !projectId || !clientId || !clientName || !documentNumber || !concept || amount <= 0 || !dueDate) {
    alert("Completa todos los campos obligatorios del ingreso.");
    return;
  }

  if (editingIncome) {
    editingIncome.date = date;
    editingIncome.projectId = projectId;
    editingIncome.clientId = clientId;
    editingIncome.clientName = clientName;
    editingIncome.documentNumber = documentNumber;
    editingIncome.concept = concept;
    editingIncome.amount = amount;
    editingIncome.dueDate = dueDate;
    editingIncome.status = ["Pendiente", "Parcial", "Pagado"].includes(status) ? status : "Pendiente";
    editingIncome.paymentDate = paymentDate;
    editingIncome.paymentMethod = paymentMethod;
    editingIncome.contactPerson = contactPerson;
  } else {
    state.incomes.push({
      id: crypto.randomUUID(),
      date,
      projectId,
      clientId,
      clientName,
      documentNumber,
      concept,
      amount,
      dueDate,
      status: ["Pendiente", "Parcial", "Pagado"].includes(status) ? status : "Pendiente",
      paymentDate,
      paymentMethod,
      contactPerson,
    });
  }
  resetIncomeFormForCreate();
  save();
  renderAll();
  closeModal(incomeModal);
});

clientForm.addEventListener("submit", (event) => {
  event.preventDefault();
  const businessName = document.getElementById("client-business-name").value.trim();
  const rut = normalizeRut(document.getElementById("client-rut").value);
  const businessLine = document.getElementById("client-business-line").value.trim();
  const address = document.getElementById("client-address").value.trim();
  const city = document.getElementById("client-city").value.trim();
  const email = document.getElementById("client-email").value.trim();
  const phone = document.getElementById("client-phone").value.trim();
  const contactName = document.getElementById("client-contact-name").value.trim();
  const paymentTerms = document.getElementById("client-payment-terms").value.trim();
  const editingClient = state.clientEditingId ? getClientById(state.clientEditingId) : null;

  if (!businessName || !rut || !address) {
    alert("Completa nombre cliente, RUT y direccion.");
    return;
  }

  const existingClient = findClientByRutOrName(rut, businessName);
  if (existingClient && (!editingClient || existingClient.id !== editingClient.id)) {
    alert("Ya existe un cliente con ese RUT o nombre.");
    return;
  }

  if (editingClient) {
    editingClient.businessName = businessName;
    editingClient.rut = rut;
    editingClient.businessLine = businessLine;
    editingClient.address = address;
    editingClient.city = city;
    editingClient.email = email;
    editingClient.phone = phone;
    editingClient.contactName = contactName;
    editingClient.paymentTerms = paymentTerms;
    state.projects.forEach((project) => {
      if (project.clientId === editingClient.id) project.clientName = editingClient.businessName;
    });
    state.incomes.forEach((income) => {
      if (income.clientId === editingClient.id) income.clientName = editingClient.businessName;
    });
  } else {
    state.clients.push(
      createClientRecord({
        businessName,
        costCenter: getNextClientCostCenter(),
        rut,
        businessLine,
        address,
        city,
        email,
        phone,
        contactName,
        paymentTerms,
      })
    );
  }
  resetClientFormForCreate();
  save();
  renderAll();
  closeModal(clientModal);
});

if (clientRateForm) {
  clientRateForm.addEventListener("submit", (event) => {
    event.preventDefault();
    const clientId = clientRateClientIdInput?.value || state.clientRateEditingId;
    const client = getClientById(clientId);
    if (!client) {
      alert("Selecciona un cliente válido para registrar tarifas.");
      return;
    }

    const items = getClientRateItemsFromForm();
    const hasRows = clientRateItemsContainer?.querySelectorAll(".project-rate-item-row")?.length > 0;
    if (!items.length && hasRows) {
      alert("Completa al menos una tarifa válida o elimina las filas vacías.");
      return;
    }
    client.rateCatalog = normalizeClientRateCatalog(items);
    save();
    renderSmartLists();
    renderProjectActivityList(projectClientSelect?.value);
    renderClientsTable();
    closeModal(clientRateModal);
  });
}

planExpenseForm.addEventListener("submit", (event) => {
  event.preventDefault();
  const projectId = planExpenseProjectSelect.value;
  const date = document.getElementById("plan-expense-date").value;
  const category = planExpenseCategorySelect.value;
  const concept = document.getElementById("plan-expense-concept").value.trim();
  const owner = document.getElementById("plan-expense-owner").value.trim();
  const amount = numberValue(document.getElementById("plan-expense-amount").value);
  const editingPlanExpense = state.expensePlanEditingId
    ? state.expensePlans.find((item) => item.id === state.expensePlanEditingId)
    : null;
  if (!projectId || !date || !category || !concept || amount <= 0) {
    alert("Completa los campos obligatorios del plan de gasto.");
    return;
  }
  if (editingPlanExpense) {
    editingPlanExpense.projectId = projectId;
    editingPlanExpense.date = date;
    editingPlanExpense.category = category;
    editingPlanExpense.concept = concept;
    editingPlanExpense.owner = owner;
    editingPlanExpense.amount = amount;
  } else {
    state.expensePlans.push({
      id: crypto.randomUUID(),
      projectId,
      date,
      category,
      concept,
      owner,
      amount,
    });
  }
  resetPlanExpenseFormForCreate();
  save();
  renderAll();
  closeModal(planExpenseModal);
});

categoryForm.addEventListener("submit", (event) => {
  event.preventDefault();
  const input = document.getElementById("category-name");
  const name = String(input.value || "").trim();
  if (!name) return;
  if (!addCategory(name)) {
    alert("La categoria ya existe o es invalida.");
    return;
  }
  const createdCategory = findCategoryByName(name);
  ensureCategoryInSubcategoryMap(createdCategory);
  input.value = "";
  save();
  renderAll();
});

subcategoryForm.addEventListener("submit", (event) => {
  event.preventDefault();
  const category = subcategoryCategorySelect.value;
  const input = document.getElementById("subcategory-name");
  const subcategory = String(input.value || "").trim();
  if (!category || !subcategory) return;
  if (!addSubcategoryToCategory(category, subcategory)) {
    alert("La subcategoria ya existe o es invalida.");
    return;
  }
  input.value = "";
  save();
  renderAll();
});

categoryTabs.addEventListener("click", (event) => {
  const button = event.target.closest("button[data-category]");
  if (!button) return;
  state.selectedCategory = button.dataset.category;
  save();
  renderCategoryTabs();
  renderExpensesTable();
});

if (operationalViewSwitch) {
  operationalViewSwitch.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-operational-view]");
    if (!button) return;
    const nextView = normalizeOperationalView(button.dataset.operationalView);
    if (state.operationalView === nextView) return;
    state.operationalView = nextView;
    save();
    applyOperationalView();
  });
}

addCategoryBtn.addEventListener("click", openNewCategoryPrompt);
if (quickCategorySaveBtn) {
  quickCategorySaveBtn.addEventListener("click", addCategoryFromQuickInput);
}
if (quickCategoryCancelBtn) {
  quickCategoryCancelBtn.addEventListener("click", resetQuickCategoryInline);
}
if (quickCategoryNameInput) {
  quickCategoryNameInput.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      addCategoryFromQuickInput();
    }
    if (event.key === "Escape") {
      event.preventDefault();
      resetQuickCategoryInline();
    }
  });
}
bindClpInputs();
if (addProjectTypeBtn) {
  addProjectTypeBtn.addEventListener("click", renderProjectTypeInline);
}
if (projectTypeSaveBtn) {
  projectTypeSaveBtn.addEventListener("click", addProjectTypeFromQuickInput);
}
if (projectTypeCancelBtn) {
  projectTypeCancelBtn.addEventListener("click", hideProjectTypeInline);
}
if (projectTypeNameInput) {
  projectTypeNameInput.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
      addProjectTypeFromQuickInput();
    }
    if (event.key === "Escape") {
      event.preventDefault();
      hideProjectTypeInline();
    }
  });
}
if (projectTypeSelect) {
  projectTypeSelect.addEventListener("change", () => {
    syncProjectRateItemTypeSelectors();
    syncProjectBudgetPreview();
  });
}
expenseCategorySelect.addEventListener("change", () => {
  renderExpenseSubcategorySuggestions();
  maybeApplyExpenseImputationSuggestion();
  syncExpenseImputationTarget();
});
projectSelect.addEventListener("change", () => {
  maybeApplyExpenseImputationSuggestion();
  if (expenseClientSelect && normalizeExpenseImputationType(expenseImputationTypeSelect?.value) === EXPENSE_IMPUTATION_CLIENT) {
    const project = getProjectById(projectSelect.value);
    if (project?.clientId) expenseClientSelect.value = project.clientId;
  }
  syncExpenseImputationTarget();
});
expenseSubcategoryInput.addEventListener("input", maybeApplyExpenseImputationSuggestion);
expenseDescriptionInput.addEventListener("input", maybeApplyExpenseImputationSuggestion);
if (expenseImputationTypeSelect) {
  expenseImputationTypeSelect.addEventListener("change", () => {
    expenseImputationManuallySet = true;
    syncExpenseImputationTarget();
  });
}
if (expenseClientSelect) {
  expenseClientSelect.addEventListener("change", () => {
    const clientId = expenseClientSelect.value;
    if (clientId) {
      const latestProject = getClientLatestProject(clientId);
      if (latestProject) projectSelect.value = latestProject.id;
    }
    syncExpenseImputationTarget();
  });
}
expenseStatusSelect.addEventListener("change", syncExpensePaymentField);
if (projectRateItemsContainer) {
  projectRateItemsContainer.addEventListener("change", (event) => {
    if (event.target.classList.contains("project-rate-currency")) {
      syncProjectRateItemRow(event.target.closest(".project-rate-item-row"));
    }
    if (event.target.classList.contains("project-rate-name")) {
      applyClientRateToRow(event.target.closest(".project-rate-item-row"), projectClientSelect.value);
    }
    syncProjectBudgetPreview();
  });
  projectRateItemsContainer.addEventListener("input", (event) => {
    if (event.target.classList.contains("project-rate-value") || event.target.classList.contains("project-rate-quantity") || event.target.classList.contains("project-rate-uf")) {
      if (event.target.classList.contains("project-rate-value")) {
        const row = event.target.closest(".project-rate-item-row");
        const currency = normalizeProjectRateCurrency(row?.querySelector(".project-rate-currency")?.value);
        if (currency === "CLP") {
          applyClpInputFormatting(event.target);
        }
      }
      syncProjectBudgetPreview();
    }
  });
  projectRateItemsContainer.addEventListener("focusin", (event) => {
    if (!event.target.classList.contains("project-rate-value")) return;
    const row = event.target.closest(".project-rate-item-row");
    const currency = normalizeProjectRateCurrency(row?.querySelector(".project-rate-currency")?.value);
    if (currency === "CLP") {
      event.target.value = stripCurrencyFormatting(event.target.value);
    }
  });
  projectRateItemsContainer.addEventListener("focusout", (event) => {
    if (!event.target.classList.contains("project-rate-value")) return;
    const row = event.target.closest(".project-rate-item-row");
    const currency = normalizeProjectRateCurrency(row?.querySelector(".project-rate-currency")?.value);
    if (currency === "CLP") {
      event.target.value = formatClpValue(event.target.value);
    }
  });
  projectRateItemsContainer.addEventListener("click", (event) => {
    const removeBtn = event.target.closest(".project-rate-item-remove");
    if (!removeBtn || !projectRateItemsContainer.contains(removeBtn)) return;
    const row = removeBtn.closest(".project-rate-item-row");
    row?.remove();
    updateProjectRateItemRows();
    syncProjectBudgetPreview();
  });
}
if (addProjectRateItemBtn) {
  addProjectRateItemBtn.addEventListener("click", () => {
    if (!projectRateItemsContainer) return;
    projectRateItemsContainer.appendChild(renderProjectRateItemRow({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 }));
    updateProjectRateItemRows();
    syncProjectBudgetPreview();
  });
}
if (clientRateItemsContainer) {
  clientRateItemsContainer.addEventListener("change", (event) => {
    if (event.target.classList.contains("project-rate-currency")) {
      syncProjectRateItemRow(event.target.closest(".project-rate-item-row"));
    }
  });
  clientRateItemsContainer.addEventListener("input", (event) => {
    if (
      event.target.classList.contains("project-rate-value") ||
      event.target.classList.contains("project-rate-quantity") ||
      event.target.classList.contains("project-rate-uf")
    ) {
      if (event.target.classList.contains("project-rate-value")) {
        const row = event.target.closest(".project-rate-item-row");
        const currency = normalizeProjectRateCurrency(row?.querySelector(".project-rate-currency")?.value);
        if (currency === "CLP") {
          applyClpInputFormatting(event.target);
        }
      }
    }
  });
  clientRateItemsContainer.addEventListener("focusin", (event) => {
    if (!event.target.classList.contains("project-rate-value")) return;
    const row = event.target.closest(".project-rate-item-row");
    const currency = normalizeProjectRateCurrency(row?.querySelector(".project-rate-currency")?.value);
    if (currency === "CLP") {
      event.target.value = stripCurrencyFormatting(event.target.value);
    }
  });
  clientRateItemsContainer.addEventListener("focusout", (event) => {
    if (!event.target.classList.contains("project-rate-value")) return;
    const row = event.target.closest(".project-rate-item-row");
    const currency = normalizeProjectRateCurrency(row?.querySelector(".project-rate-currency")?.value);
    if (currency === "CLP") {
      event.target.value = formatClpValue(event.target.value);
    }
  });
  clientRateItemsContainer.addEventListener("click", (event) => {
    const removeBtn = event.target.closest(".client-rate-item-remove");
    if (!removeBtn || !clientRateItemsContainer.contains(removeBtn)) return;
    const row = removeBtn.closest(".project-rate-item-row");
    row?.remove();
    updateClientRateItemRows();
  });
}
if (addClientRateBtn) {
  addClientRateBtn.addEventListener("click", () => {
    if (!clientRateItemsContainer) return;
    clientRateItemsContainer.appendChild(renderClientRateItemRow({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 }));
    updateClientRateItemRows();
  });
}
if (copyClientRateBtn) {
  copyClientRateBtn.addEventListener("click", () => {
    const clientId = clientRateClientIdInput?.value || state.clientRateEditingId;
    const client = getClientById(clientId);
    if (!client) {
      alert("Selecciona un cliente válido para copiar tarifas.");
      return;
    }
    const projectCatalog = [...getProjectRateCatalogForClient(client.id).values()];
    if (!projectCatalog.length) {
      alert("No hay tarifas en proyectos para este cliente.");
      return;
    }
    if (!confirm("Reemplazar el catálogo actual por el de proyectos. ¿Continuar?")) {
      return;
    }
    renderClientRateItems(projectCatalog);
    alert("Tarifas copiadas desde proyectos. Se reemplazó el catálogo actual, revisa y guarda los cambios.");
  });
}
projectClientSelect.addEventListener("change", () => {
  renderAutoCostCenterPreview();
  renderProjectActivityList(projectClientSelect.value);
  applyClientRatesToAllRows(projectClientSelect.value);
});
if (projectRegionSelect) {
  projectRegionSelect.addEventListener("change", () => {
    renderProjectComunaSelect(projectRegionSelect.value, "");
  });
}
projectStartDateInput.addEventListener("change", syncProjectSchedulePreview);
projectDurationInput.addEventListener("input", syncProjectSchedulePreview);

if (dashboardProjectFilter) {
  dashboardProjectFilter.addEventListener("change", () => {
    state.dashboardProjectId = dashboardProjectFilter.value;
    save();
    renderSummary();
    renderCategoryChart();
    renderResponsibleBars();
    renderProjectHealth();
    renderProjectBars();
    renderMonthlyExpenseBars();
    renderDashboardPlansPanel();
    renderAlerts();
  });
}

filterProject.addEventListener("change", () => {
  state.filters.projectId = filterProject.value;
  save();
  renderExpensesTable();
});
filterImputation.addEventListener("change", () => {
  state.filters.imputationType = filterImputation.value;
  save();
  renderExpensesTable();
});
filterDateFrom.addEventListener("change", () => {
  state.filters.from = filterDateFrom.value;
  save();
  renderExpensesTable();
});
filterDateTo.addEventListener("change", () => {
  state.filters.to = filterDateTo.value;
  save();
  renderExpensesTable();
});
filterText.addEventListener("input", () => {
  state.filters.text = filterText.value.trim();
  save();
  renderExpensesTable();
});
clearFiltersBtn.addEventListener("click", () => {
  state.filters = { projectId: "", imputationType: "", from: "", to: "", text: "" };
  save();
  renderAll();
});

allExpensesFilterProject.addEventListener("change", () => {
  state.allExpensesFilters.projectId = allExpensesFilterProject.value;
  save();
  renderAllExpensesSection();
});
allExpensesFilterCategory.addEventListener("change", () => {
  state.allExpensesFilters.category = allExpensesFilterCategory.value;
  save();
  renderAllExpensesSection();
});
allExpensesFilterStatus.addEventListener("change", () => {
  state.allExpensesFilters.status = allExpensesFilterStatus.value;
  save();
  renderAllExpensesSection();
});
allExpensesFilterImputation.addEventListener("change", () => {
  state.allExpensesFilters.imputationType = allExpensesFilterImputation.value;
  save();
  renderAllExpensesSection();
});
allExpensesFilterDateFrom.addEventListener("change", () => {
  state.allExpensesFilters.from = allExpensesFilterDateFrom.value;
  save();
  renderAllExpensesSection();
});
allExpensesFilterDateTo.addEventListener("change", () => {
  state.allExpensesFilters.to = allExpensesFilterDateTo.value;
  save();
  renderAllExpensesSection();
});
allExpensesFilterText.addEventListener("input", () => {
  state.allExpensesFilters.text = allExpensesFilterText.value.trim();
  save();
  renderAllExpensesSection();
});
clearAllExpensesFiltersBtn.addEventListener("click", () => {
  state.allExpensesFilters = { projectId: "", category: "", status: "", imputationType: "", from: "", to: "", text: "" };
  save();
  renderAll();
});

incomeFilterProject.addEventListener("change", () => {
  state.incomeFilters.projectId = incomeFilterProject.value;
  save();
  renderIncomesSection();
});
incomeFilterStatus.addEventListener("change", () => {
  state.incomeFilters.status = incomeFilterStatus.value;
  save();
  renderIncomesSection();
});
incomeFilterDateFrom.addEventListener("change", () => {
  state.incomeFilters.from = incomeFilterDateFrom.value;
  save();
  renderIncomesSection();
});
incomeFilterDateTo.addEventListener("change", () => {
  state.incomeFilters.to = incomeFilterDateTo.value;
  save();
  renderIncomesSection();
});
incomeFilterText.addEventListener("input", () => {
  state.incomeFilters.text = incomeFilterText.value.trim();
  save();
  renderIncomesSection();
});
clearIncomeFiltersBtn.addEventListener("click", () => {
  state.incomeFilters = { projectId: "", status: "", from: "", to: "", text: "" };
  save();
  renderAll();
});

planFilterProject.addEventListener("change", () => {
  state.planningFilters.projectId = planFilterProject.value;
  save();
  renderPlanningSection();
});
clearPlanFiltersBtn.addEventListener("click", () => {
  state.planningFilters.projectId = "";
  save();
  renderAll();
});

openProjectModalBtn.addEventListener("click", openProjectModalForCreate);

openExpenseModalBtn.addEventListener("click", openExpenseModalForCreate);
openIncomeModalBtn.addEventListener("click", openIncomeModalForCreate);

openClientModalBtn.addEventListener("click", openClientModalForCreate);
openAllExpensesPageBtn.addEventListener("click", () => {
  window.location.href = "gastos.html";
});
if (syncBrowserToDbBtn) {
  syncBrowserToDbBtn.addEventListener("click", syncFromBrowserToDb);
}
if (verifyDbSyncBtn) {
  verifyDbSyncBtn.addEventListener("click", verifyDatabaseSync);
}
openPlanExpenseModalBtn.addEventListener("click", openPlanExpenseModalForCreate);

closeProjectModalBtn.addEventListener("click", () => {
  closeModal(projectModal);
  resetProjectFormForCreate();
});
closeExpenseModalBtn.addEventListener("click", () => {
  closeModal(expenseModal);
  resetExpenseFormForCreate();
});
expenseModal.addEventListener("close", resetQuickCategoryInline);
closeIncomeModalBtn.addEventListener("click", () => {
  closeModal(incomeModal);
  resetIncomeFormForCreate();
});
closeClientModalBtn.addEventListener("click", () => {
  closeModal(clientModal);
  resetClientFormForCreate();
});
if (closeClientRateModalBtn) {
  closeClientRateModalBtn.addEventListener("click", () => {
    closeModal(clientRateModal);
    resetClientRateForm();
  });
}
closePlanExpenseModalBtn.addEventListener("click", () => {
  closeModal(planExpenseModal);
  resetPlanExpenseFormForCreate();
});

projectModal.addEventListener("close", resetProjectFormForCreate);
expenseModal.addEventListener("close", resetExpenseFormForCreate);
incomeModal.addEventListener("close", resetIncomeFormForCreate);
clientModal.addEventListener("close", resetClientFormForCreate);
clientRateModal?.addEventListener("close", resetClientRateForm);
planExpenseModal.addEventListener("close", resetPlanExpenseFormForCreate);

document.querySelector("#projects-table tbody").addEventListener("click", handleProjectActionClick);
document.querySelector("#expenses-table tbody").addEventListener("click", handleExpenseActionClick);
allExpensesTableBody.addEventListener("click", handleExpenseActionClick);
document.querySelector("#incomes-table tbody").addEventListener("click", handleIncomeActionClick);
clientsTableBody.addEventListener("click", handleClientActionClick);
document.querySelector("#income-plans-table tbody").addEventListener("click", handleIncomePlanActionClick);
document.querySelector("#expense-plans-table tbody").addEventListener("click", handleExpensePlanActionClick);

exportProjectsBtn.addEventListener("click", exportProjectsCSV);
exportExpensesBtn.addEventListener("click", exportExpensesCSV);
exportIncomesBtn.addEventListener("click", exportIncomesCSV);
clearExpensesBtn.addEventListener("click", clearAllExpenses);
exportBackupBtn.addEventListener("click", exportBackupJSON);
importBackupBtn.addEventListener("click", () => importBackupInput.click());
importBackupInput.addEventListener("change", () => {
  const file = importBackupInput.files?.[0];
  if (file) importBackupJSON(file);
  importBackupInput.value = "";
});

async function initializeApp() {
  let initialPayload = null;
  if (window.controlGastosDb?.ready) {
    try {
      initialPayload = await window.controlGastosDb.ready;
    } catch {
      // fallback local already handled by db-client
    }
  }

  if (window.controlGastosDb?.canViewCurrentScope && !window.controlGastosDb.canViewCurrentScope()) {
    document.body.innerHTML = '<main style="padding:1.5rem;font-family:system-ui,sans-serif;"><h1>Acceso restringido</h1><p>Tu usuario no tiene permiso de visualizacion para esta seccion.</p></main>';
    return;
  }

  // Hard fallback for stale browser cache / wrong local snapshot: fetch canonical API state.
  if (!hasBusinessDataPayload(initialPayload)) {
    const canonicalPayload = await fetchCanonicalStateSnapshot();
    if (hasBusinessDataPayload(canonicalPayload)) {
      initialPayload = canonicalPayload;
      if (window.controlGastosDb?.saveState) {
        window.controlGastosDb.saveState(canonicalPayload);
      } else {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(canonicalPayload));
      }
    }
  }

  load(initialPayload);
  ensureClients();
  ensureProjectClientLinks();
  ensureClientsHaveCostCenters();
  ensureProjectsCostStructure();
  ensureProjectFields();
  ensureExpenseFields();
  ensureIncomeFields();
  ensureCategories();
  ensureSubcategories();
  resetExpenseFormDefaults();
  document.getElementById("income-date").valueAsDate = new Date();
  projectStartDateInput.valueAsDate = new Date();
  projectDurationInput.value = "1";
  if (projectActualEndInput) projectActualEndInput.value = "";
  renderProjectRateItems([normalizeProjectRateItem({ activityName: "Actividad", rateCurrency: "CLP", rateValue: 0, quantity: 1 })]);
  syncProjectSchedulePreview();
  syncProjectBudgetPreview();
  renderAll();
}

initializeApp();
