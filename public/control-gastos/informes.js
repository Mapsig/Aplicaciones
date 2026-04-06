const STORAGE_KEY = "control_gastos_proyectos_v4";
const DEFAULT_INCOME_PLAN_WORKFLOW = ["Previsto", "A facturar", "Facturado", "Cobrado"];
const DEFAULT_INCOME_PLAN_ALERT_DAYS = 7;

const state = {
  clients: [],
  projects: [],
  expenses: [],
  incomes: [],
  incomePlans: [],
  expensePlans: [],
  dashboardProjectId: "",
  settings: {
    incomePlanAlertDays: DEFAULT_INCOME_PLAN_ALERT_DAYS,
    incomePlanWorkflow: [...DEFAULT_INCOME_PLAN_WORKFLOW],
  },
};

const dashboardProjectFilter = document.getElementById("dashboard-project-filter");
const dashboardClientIncomeFilter = document.getElementById("dashboard-client-income-filter");
const dashboardProjectCount = document.getElementById("dashboard-project-count");
const summaryCards = document.getElementById("summary-cards");
const verificationCards = document.getElementById("verification-cards");
const qualitySummaryCards = document.getElementById("quality-summary-cards");
const qualityDetails = document.getElementById("quality-details");
const refreshDashboardBtn = document.getElementById("refresh-dashboard-btn");
const syncBrowserToDbBtn = document.getElementById("sync-browser-to-db-btn");
const verifyDbSyncBtn = document.getElementById("verify-db-sync-btn");
const runQualityAuditBtn = document.getElementById("run-quality-audit-btn");
const categoryChart = document.getElementById("category-chart");
const expenseImputationChart = document.getElementById("expense-imputation-chart");
const responsibleBarsChart = document.getElementById("responsible-bars-chart");
const projectBarsChart = document.getElementById("project-bars-chart");
const projectHealth = document.getElementById("project-health");
const monthlyBarsChart = document.getElementById("monthly-bars-chart");
const monthlyIncomePlanChart = document.getElementById("monthly-income-plan-chart");
const dashboardPlansPanel = document.getElementById("dashboard-plans-panel");
const clientExpenseChart = document.getElementById("client-expense-chart");
const clientMarginChart = document.getElementById("client-margin-chart");
const clientProjectCountChart = document.getElementById("client-project-count-chart");
const clientIncomeFilterLabel = document.getElementById("client-income-filter-label");
const incomeExpenseLineChart = document.getElementById("income-expense-line-chart");
const expenseDonutChart = document.getElementById("expense-donut-chart");
const expenseCategoryTopChart = document.getElementById("expense-category-top-chart");
const monthlyVarianceChart = document.getElementById("monthly-variance-chart");
const clientIncomeUnifiedChart = document.getElementById("client-income-unified-chart");
const alertsList = document.getElementById("alerts-list");
let lastVerification = null;
let lastQualityAudit = null;
const COST_CENTER_CODE_PATTERN = /^CC-\d{3}$/;
const PROJECT_ACCOUNT_PATTERN = /^CC-\d{3}-\d{3}$/;
const DASHBOARD_CLIENT_FILTER_KEY = "control_gastos_dashboard_client_filter";
let dashboardClientFilterValue = "";

if (dashboardClientIncomeFilter) {
  try {
    dashboardClientFilterValue = localStorage.getItem(DASHBOARD_CLIENT_FILTER_KEY) || "";
  } catch {
    dashboardClientFilterValue = "";
  }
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

function normalizeProjectCostCenter(value) {
  return String(value || "").trim().toUpperCase().replace(/\s+/g, "");
}

function isValidCostCenterCode(value) {
  return COST_CENTER_CODE_PATTERN.test(normalizeProjectCostCenter(value));
}

function normalizeProjectAccountCode(value) {
  return String(value || "").trim().toUpperCase().replace(/\s+/g, "");
}

function isValidProjectAccountCode(value) {
  return PROJECT_ACCOUNT_PATTERN.test(normalizeProjectAccountCode(value));
}

function isIsoDate(value) {
  return /^\d{4}-\d{2}-\d{2}$/.test(String(value || "").trim());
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

function formatAuditTone(level) {
  if (level === "high") return "card-negative";
  if (level === "medium") return "card-warning";
  return "card-positive";
}

function formatAlertTone(level) {
  if (level === "high") return "high";
  if (level === "medium") return "medium";
  return "low";
}

function normalizeIncomePlanStatus(value) {
  const normalized = String(value || "").trim();
  const workflow = getIncomePlanWorkflow();
  const found = workflow.find((status) => status.toLowerCase() === normalized.toLowerCase());
  return found || workflow[0];
}

function isIncomePlanPending(plan) {
  const workflow = getIncomePlanWorkflow();
  if (workflow.length <= 1) return true;
  const normalized = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
  const index = workflow.findIndex((status) => status.toLowerCase() === normalized.toLowerCase());
  const doneThreshold = workflow.length >= 3 ? workflow.length - 2 : workflow.length - 1;
  return index < doneThreshold;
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

function normalizeAlertDays(value) {
  const days = Number(value);
  return Number.isFinite(days) && days > 0 ? Math.round(days) : DEFAULT_INCOME_PLAN_ALERT_DAYS;
}

function ensureSettings(rawSettings) {
  const base = rawSettings && typeof rawSettings === "object" ? { ...rawSettings } : {};
  return {
    incomePlanWorkflow: normalizeWorkflowList(base.incomePlanWorkflow),
    incomePlanAlertDays: normalizeAlertDays(base.incomePlanAlertDays),
  };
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

function formatComparisonRow(label, localCount, dbCount) {
  if (dbCount === null) {
    return `<p><strong>${label}:</strong> ${localCount}</p>`;
  }
  const tone = localCount === dbCount ? "✅" : "⚠️";
  return `<p><strong>${label}:</strong> ${localCount} / ${dbCount} ${tone}</p>`;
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
}

function buildDataQualityReport(dashboardProjectIds = null) {
  const scopeProjectIds = new Set(dashboardProjectIds || getDashboardProjectIds());
  const includeAllProjects = !scopeProjectIds.size || scopeProjectIds.size === state.projects.length;
  const contextualProjects = includeAllProjects
    ? state.projects
    : state.projects.filter((project) => scopeProjectIds.has(project.id));
  const contextualProjectIds = new Set(contextualProjects.map((project) => project.id));
  const contextualClientsIds = new Set(contextualProjects.map((project) => project.clientId).filter(Boolean));

  const isInScopeProject = (projectId) => !projectId || contextualProjectIds.has(projectId);

  const clientById = new Map(state.clients.map((client) => [client.id, client]));
  const projectById = new Map(state.projects.map((project) => [project.id, project]));

  const projectsWithoutClient = contextualProjects
    .filter((project) => !project.clientId || !clientById.has(project.clientId))
    .map((project) => ({
      id: project.id,
      name: project.name || "Sin nombre",
      detail: `Sin cliente vinculado (${project.id || "sin id"})`,
    }));

  const clientsWithoutCostCenter = [...contextualClientsIds]
    .map((clientId) => clientById.get(clientId))
    .filter(Boolean)
    .filter((client) => !isValidCostCenterCode(client.costCenter))
    .map((client) => ({
      id: client.id,
      name: client.businessName || "Sin nombre",
      detail: `Centro de costo inválido: ${client.costCenter || "sin centro"}`,
    }));

  const duplicateClientCostCenters = [...[...contextualClientsIds]
    .map((clientId) => clientById.get(clientId))
    .filter(Boolean)
    .reduce((acc, client) => {
    const key = normalizeProjectCostCenter(client.costCenter);
    if (!isValidCostCenterCode(key)) return acc;
    if (!acc.has(key)) acc.set(key, []);
    acc.get(key).push(client);
    return acc;
  }, new Map()).entries()]
    .filter(([, items]) => items.length > 1)
    .map(([, items]) => ({
      id: items.map((item) => item.id).join(","),
      name: `${items[0].costCenter}`,
      detail: items.map((item) => `${item.businessName || "Sin nombre"} (${item.id || "sin id"})`).join(", "),
    }));

  const projectsWithoutCostCenter = contextualProjects
    .filter((project) => !isValidCostCenterCode(project.costCenter))
    .map((project) => ({
      id: project.id,
      name: project.name || "Sin nombre",
      detail: `Centro del proyecto inválido: ${project.costCenter || "sin centro"}`,
    }));

  const projectsWithoutAccount = contextualProjects
    .filter((project) => !normalizeProjectAccountCode(project.accountCode))
    .map((project) => ({
      id: project.id,
      name: project.name || "Sin nombre",
      detail: `Cuenta de proyecto no definida (${project.costCenter || "sin centro"})`,
    }));

  const projectAccountFormatIssues = [];
  const projectAccountPrefixIssues = [];
  const projectAccountToProject = new Map();
  contextualProjects.forEach((project) => {
    const account = normalizeProjectAccountCode(project.accountCode);
    if (!account) return;
    if (!isValidProjectAccountCode(account)) {
      projectAccountFormatIssues.push({
        id: project.id,
        name: project.name || "Sin nombre",
        detail: `Formato inválido: ${project.accountCode}`,
      });
      return;
    }

    const client = clientById.get(project.clientId);
    const expectedCenter = isValidCostCenterCode(project.costCenter)
      ? normalizeProjectCostCenter(project.costCenter)
      : isValidCostCenterCode(client?.costCenter)
        ? normalizeProjectCostCenter(client.costCenter)
        : "";
    if (expectedCenter && !account.startsWith(`${expectedCenter}-`)) {
      projectAccountPrefixIssues.push({
        id: project.id,
        name: project.name || "Sin nombre",
        detail: `Cuenta ${account} fuera de centro ${expectedCenter}`,
      });
    }

    if (!projectAccountToProject.has(account)) {
      projectAccountToProject.set(account, []);
    }
    projectAccountToProject.get(account).push(project);
  });

  const duplicatedProjectAccounts = [...projectAccountToProject.entries()]
    .filter(([, projects]) => projects.length > 1)
    .map(([, projects]) => ({
      id: projects.map((project) => project.id).join(","),
      name: projects[0].accountCode || "",
      detail: projects.map((project) => `${project.name || "Sin nombre"} (${project.id || "sin id"})`).join(", "),
    }));

  const expensesInScope = state.expenses.filter((expense) => isInScopeProject(expense.projectId));
  const expensesWithoutProject = expensesInScope
    .filter((expense) => !expense.projectId || !projectById.has(expense.projectId))
    .map((expense) => ({
      id: expense.id,
      name: expense.description || "Sin descripción",
      detail: `Proyecto faltante · ${expense.date || "sin fecha"}`,
    }));

  const expensesWithoutAmount = expensesInScope
    .filter((expense) => !isFinite(numberValue(expense.amount)) || numberValue(expense.amount) <= 0)
    .map((expense) => ({
      id: expense.id,
      name: expense.description || "Sin descripción",
      detail: `Monto: ${formatOptionalCurrency(expense.amount)}`,
    }));

  const expensesWithoutDate = expensesInScope
    .filter((expense) => !isIsoDate(expense.date))
    .map((expense) => ({
      id: expense.id,
      name: expense.description || "Sin descripción",
      detail: `Fecha inválida: ${expense.date || "sin fecha"}`,
    }));

  const expensesWithoutCategory = expensesInScope
    .filter((expense) => !String(expense.category || "").trim())
    .map((expense) => ({
      id: expense.id,
      name: expense.description || "Sin descripción",
      detail: `Proyecto ${getProjectName(expense.projectId)} · Sin categoría`,
    }));

  const incomesInScope = state.incomes.filter((income) => isInScopeProject(income.projectId));
  const incomesWithoutProject = incomesInScope
    .filter((income) => !income.projectId || !projectById.has(income.projectId))
    .map((income) => ({
      id: income.id,
      name: income.concept || "Sin concepto",
      detail: `Cliente ${income.clientName || "sin cliente"}`,
    }));

  const incomesWithoutAmount = incomesInScope
    .filter((income) => !isFinite(numberValue(income.amount)) || numberValue(income.amount) <= 0)
    .map((income) => ({
      id: income.id,
      name: income.concept || "Sin concepto",
      detail: `Monto: ${formatOptionalCurrency(income.amount)}`,
    }));

  const incomesWithoutDate = incomesInScope
    .filter((income) => !isIsoDate(income.date))
    .map((income) => ({
      id: income.id,
      name: income.concept || "Sin concepto",
      detail: `Fecha inválida: ${income.date || "sin fecha"}`,
    }));

  const incomePlansInScope = state.incomePlans.filter((plan) => isInScopeProject(plan.projectId));
  const incomePlansWithoutProject = incomePlansInScope
    .filter((plan) => !plan.projectId || !projectById.has(plan.projectId))
    .map((plan) => ({
      id: plan.id,
      name: plan.concept || "Sin concepto",
      detail: "Plan ingreso sin proyecto",
    }));

  const expensePlansInScope = state.expensePlans.filter((plan) => isInScopeProject(plan.projectId));
  const expensePlansWithoutProject = expensePlansInScope
    .filter((plan) => !plan.projectId || !projectById.has(plan.projectId))
    .map((plan) => ({
      id: plan.id,
      name: plan.concept || "Sin concepto",
      detail: `Plan gasto sin proyecto`,
    }));

  const issues = [];
  const addIssue = (level, title, items, recommendation, tone = level) => {
    if (!items.length) return;
    issues.push({
      level,
      title,
      count: items.length,
      recommendation,
      items,
      tone: formatAuditTone(tone),
      alertTone: formatAlertTone(tone),
    });
  };

  addIssue("high", "Proyectos sin cliente", projectsWithoutClient, "Asigna un cliente existente a cada proyecto.");
  addIssue("high", "Clientes sin centro de costo", clientsWithoutCostCenter, "Completa el centro de costo en el cliente.");
  addIssue("medium", "Centros de costo duplicados", duplicateClientCostCenters, "Mantén un centro de costo único por cliente.");
  addIssue("high", "Proyectos sin centro del proyecto", projectsWithoutCostCenter, "Define el centro de costo del proyecto.");
  addIssue("high", "Proyectos sin cuenta", projectsWithoutAccount, "Completa la cuenta correlativa del proyecto.");
  addIssue("medium", "Cuentas de proyecto con formato inválido", projectAccountFormatIssues, "Usa el formato CC-001-001.");
  addIssue("medium", "Cuentas de proyecto fuera de centro", projectAccountPrefixIssues, "Alinea la cuenta con el centro de costo del proyecto.");
  addIssue("high", "Cuentas de proyecto duplicadas", duplicatedProjectAccounts, "Cada cuenta debe ser única.");
  addIssue("high", "Gastos sin proyecto", expensesWithoutProject, "Vincula cada gasto a un proyecto válido.");
  addIssue("medium", "Gastos con monto inválido", expensesWithoutAmount, "Registra montos positivos en pesos o UF según configuración.");
  addIssue("low", "Gastos sin fecha válida", expensesWithoutDate, "Completa fecha de gasto con formato YYYY-MM-DD.");
  addIssue("low", "Gastos sin categoría", expensesWithoutCategory, "Selecciona o crea una categoría antes de guardar.");
  addIssue("high", "Ingresos sin proyecto", incomesWithoutProject, "Vincula cada ingreso a un proyecto.");
  addIssue("medium", "Ingresos con monto inválido", incomesWithoutAmount, "Completa montos de ingreso positivos.");
  addIssue("low", "Ingresos sin fecha válida", incomesWithoutDate, "Completa fecha del ingreso con formato YYYY-MM-DD.");
  addIssue("medium", "Planes de ingresos sin proyecto", incomePlansWithoutProject, "Vincula cada plan de ingreso a un proyecto.");
  addIssue("medium", "Planes de gastos sin proyecto", expensePlansWithoutProject, "Vincula cada plan de gasto a un proyecto.");

  return {
    generatedAt: new Date().toLocaleString("es-CL"),
    scopeLabel: includeAllProjects ? "Todos los proyectos" : contextualProjects.map((project) => project.name).join(", "),
    scopeProjectCount: contextualProjects.length,
    issues,
    summary: {
      total: issues.reduce((sum, issue) => sum + issue.count, 0),
      critical: issues.filter((issue) => issue.level === "high").reduce((sum, issue) => sum + issue.count, 0),
      warning: issues.filter((issue) => issue.level === "medium").reduce((sum, issue) => sum + issue.count, 0),
      info: issues.filter((issue) => issue.level === "low").reduce((sum, issue) => sum + issue.count, 0),
    },
  };
}

function renderQualityCards() {
  if (!qualitySummaryCards || !qualityDetails) return;
  const report = lastQualityAudit || buildDataQualityReport();
  lastQualityAudit = report;

  if (!report.issues.length) {
    qualitySummaryCards.innerHTML = `
      <article class="card card-positive">
        <h3>Integridad</h3>
        <p>Sin incidencias críticas</p>
        <span class="card-meta">No se detectaron inconsistencias al momento de la revisión.</span>
      </article>
    `;
    qualityDetails.innerHTML = `<div class="alert-item low">Contexto: ${report.scopeLabel} · Revisión: ${report.generatedAt} · Sin incidencias</div>`;
    return;
  }

  qualitySummaryCards.innerHTML = report.issues
    .map(
      (issue) => `
        <article class="card ${issue.tone}">
          <h3>${issue.title}</h3>
          <p>${issue.count}</p>
          <span class="card-meta">${issue.recommendation}</span>
        </article>
      `
    )
    .join("");

  const listHtml = report.issues
    .map((issue) => {
      const topItems = issue.items.slice(0, 6);
      const extra = issue.items.length - topItems.length;
      const sampleRows = topItems
        .map((item) => `<li>${item.name} — ${item.detail}</li>`)
        .join("");
      return `
      <article class="alert-item ${issue.alertTone}">
        <strong>${issue.title} (${issue.count})</strong>
        <div>${issue.recommendation}</div>
        <ul>${sampleRows}</ul>
        ${extra > 0 ? `<div>+ ${extra} más...</div>` : ""}
      </article>
      `;
    })
    .join("");

  qualityDetails.innerHTML = `
    <article class="alert-item low">Contexto: ${report.scopeLabel} · Revisión: ${report.generatedAt} · Incidencias: ${report.summary.total} (Críticas ${report.summary.critical}, Alertas ${report.summary.warning}, Avisos ${report.summary.info})</article>
    ${listHtml}
  `;
}

function numberValue(value) {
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
  const num = Number(cleaned);
  return Number.isFinite(num) ? num : 0;
}

function normalizeExpenseImputationType(value) {
  const normalized = String(value || "")
    .trim()
    .toUpperCase();
  if (
    [
      "CLIENT_COST_CENTER",
      "CLIENTE_CC",
      "CLIENTE",
      "CENTRO_CLIENTE",
      "CENTRO DE COSTO CLIENTE",
      "CC_CLIENTE",
    ].includes(normalized)
  ) {
    return "CLIENT_COST_CENTER";
  }
  return "PROJECT_ACCOUNT";
}

function getExpenseImputationTotals(expenses) {
  const totals = {
    clientAmount: 0,
    projectAmount: 0,
    clientCount: 0,
    projectCount: 0,
  };
  expenses.forEach((expense) => {
    if (normalizeExpenseImputationType(expense.imputationType) === "CLIENT_COST_CENTER") {
      totals.clientAmount += numberValue(expense.amount);
      totals.clientCount += 1;
      return;
    }
    totals.projectAmount += numberValue(expense.amount);
    totals.projectCount += 1;
  });
  return totals;
}

function formatCurrency(value) {
  return new Intl.NumberFormat("es-CL", {
    style: "currency",
    currency: "CLP",
    maximumFractionDigits: 0,
  }).format(numberValue(value));
}

function formatOptionalCurrency(value) {
  const numeric = numberValue(value);
  if (!isFinite(numeric) || numeric <= 0) return "sin monto";
  return formatCurrency(numeric);
}

function getTodayISO() {
  return new Date().toISOString().slice(0, 10);
}

function getProjectById(projectId) {
  return state.projects.find((project) => project.id === projectId);
}

function getClientById(clientId) {
  return state.clients.find((client) => client.id === clientId);
}

function findClientByCostCenter(costCenter) {
  const normalized = normalizeProjectCostCenter(costCenter);
  if (!normalized) return null;
  return state.clients.find((client) => normalizeProjectCostCenter(client.costCenter) === normalized) || null;
}

function findClientByName(name) {
  const normalized = String(name || "").trim().toLowerCase();
  if (!normalized) return null;
  return (
    state.clients.find((client) => {
      const label = String(getClientLabel(client) || "").trim().toLowerCase();
      return label && label === normalized;
    }) || null
  );
}

function getProjectClientName(projectId) {
  const project = getProjectById(projectId);
  if (!project) return "Sin cliente";
  if (project.clientId) return getClientById(project.clientId)?.businessName || project.clientName || "Sin cliente";
  return project.clientName || "Sin cliente";
}

function getExpenseClientId(expense) {
  if (!expense) return "";
  if (expense.clientId) return expense.clientId;
  const byName = expense.clientName ? findClientByName(expense.clientName) : null;
  if (byName) return byName.id;
  const project = getProjectById(expense.projectId);
  const projectClientId = project?.clientId || "";
  const projectClientName = projectClientId ? getClientLabel(getClientById(projectClientId)) : "";
  const projectCenter = normalizeProjectCostCenter(project?.costCenter);
  const isClientImputation = normalizeExpenseImputationType(expense.imputationType) === "CLIENT_COST_CENTER";
  if (isClientImputation && projectCenter) {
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

function getExpenseClientName(expense) {
  const clientId = getExpenseClientId(expense);
  if (clientId) return getClientLabel(getClientById(clientId));
  const fallback = String(expense?.clientName || "").trim();
  if (fallback) return fallback;
  return getProjectClientName(expense?.projectId);
}

function getProjectName(projectId) {
  return getProjectById(projectId)?.name || "N/A";
}

function getClientLabel(client) {
  if (!client) return "Sin cliente";
  return client.businessName || client.name || client.commercialName || client.rut || "Sin cliente";
}

function truncateLabel(value, maxLength = 22) {
  const text = String(value || "").trim();
  if (!text) return "";
  if (text.length <= maxLength) return text;
  return `${text.slice(0, Math.max(0, maxLength - 1))}…`;
}

function getDashboardClientOptions() {
  const clientIds = new Set();
  state.projects.forEach((project) => {
    if (project.clientId) clientIds.add(project.clientId);
  });
  state.expenses.forEach((expense) => {
    const clientId = getExpenseClientId(expense);
    if (clientId) clientIds.add(clientId);
  });
  return state.clients
    .filter((client) => !clientIds.size || clientIds.has(client.id))
    .map((client) => ({ id: client.id, name: getClientLabel(client) }))
    .sort((a, b) => a.name.localeCompare(b.name, "es", { sensitivity: "base" }));
}

function renderDashboardClientIncomeFilter() {
  if (!dashboardClientIncomeFilter) return;
  const clients = getDashboardClientOptions();
  dashboardClientIncomeFilter.innerHTML = '<option value="">Todos los clientes</option>';
  clients.forEach((client) => {
    const option = document.createElement("option");
    option.value = client.id;
    option.textContent = client.name;
    dashboardClientIncomeFilter.appendChild(option);
  });
  if (dashboardClientFilterValue && !clients.some((client) => client.id === dashboardClientFilterValue)) {
    dashboardClientFilterValue = "";
    try {
      localStorage.removeItem(DASHBOARD_CLIENT_FILTER_KEY);
    } catch {
      // ignore storage errors
    }
  }
  dashboardClientIncomeFilter.value = dashboardClientFilterValue || "";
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

function getRiskClass(utilization) {
  if (utilization >= 100) return "risk-high";
  if (utilization >= 80) return "risk-medium";
  return "risk-low";
}

function categoryClass(category) {
  const normalized = String(category || "").toLowerCase();
  if (normalized === "rrhh") return "fill-rrhh";
  if (normalized === "equipamientos") return "fill-equipamientos";
  if (normalized === "arriendos") return "fill-arriendos";
  if (normalized === "alimentacion") return "fill-alimentacion";
  return "fill-otros";
}

function getCategoryColor(category) {
  const normalized = String(category || "").toLowerCase();
  if (normalized === "rrhh") return "#1d6ec9";
  if (normalized === "equipamientos") return "#f58220";
  if (normalized === "arriendos") return "#0b4f9f";
  if (normalized === "alimentacion") return "#2f80d1";
  return "#f4a259";
}

function loadState(payloadOverride) {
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
    state.clients = Array.isArray(parsed.clients) ? parsed.clients : [];
    state.projects = Array.isArray(parsed.projects) ? parsed.projects : [];
    state.expenses = Array.isArray(parsed.expenses) ? parsed.expenses : [];
    state.incomes = Array.isArray(parsed.incomes) ? parsed.incomes : [];
    state.incomePlans = Array.isArray(parsed.incomePlans) ? parsed.incomePlans : [];
    state.expensePlans = Array.isArray(parsed.expensePlans) ? parsed.expensePlans : [];
    state.dashboardProjectId = parsed.dashboardProjectId || "";
    state.settings = ensureSettings(parsed.settings);
    lastQualityAudit = null;
    return;
  }

  state.clients = [];
  state.projects = [];
  state.expenses = [];
  state.incomes = [];
  state.incomePlans = [];
  state.expensePlans = [];
  state.dashboardProjectId = "";
  state.settings = ensureSettings({});
  lastQualityAudit = null;
}

function getDashboardProjectsByClient() {
  if (!dashboardClientFilterValue) return state.projects;
  return state.projects.filter((project) => project.clientId === dashboardClientFilterValue);
}

function getDashboardProjectScope() {
  const scopedProjects = getDashboardProjectsByClient();
  if (!state.dashboardProjectId) return scopedProjects;
  const selected = scopedProjects.find((project) => project.id === state.dashboardProjectId);
  if (selected) return [selected];
  state.dashboardProjectId = "";
  return scopedProjects;
}

function getDashboardExpenses() {
  const projects = getDashboardProjectScope();
  const projectIds = new Set(projects.map((project) => project.id));
  const hasProjectFilter = Boolean(state.dashboardProjectId);
  const hasClientFilter = Boolean(dashboardClientFilterValue);
  if (!hasProjectFilter && !hasClientFilter) return state.expenses;
  return state.expenses.filter((expense) => {
    if (hasProjectFilter && projectIds.has(expense.projectId)) return true;
    if (hasClientFilter) {
      const clientId = getExpenseClientId(expense);
      return clientId && clientId === dashboardClientFilterValue;
    }
    return false;
  });
}

function getDashboardContext() {
  const projects = getDashboardProjectScope();
  return {
    projects,
    expenses: getDashboardExpenses(),
  };
}

function getDashboardProjectIds() {
  return new Set(getDashboardProjectScope().map((project) => project.id));
}

function getScopedIncomePlans(projectIds) {
  const inScope = state.incomePlans.filter((plan) => projectIds.has(plan.projectId));
  const autoPlans = inScope.filter((plan) => plan.autoGenerated);
  return autoPlans.length ? autoPlans : inScope;
}

function getProjectSpent(projectId) {
  return state.expenses
    .filter((expense) => expense.projectId === projectId)
    .reduce((sum, expense) => sum + numberValue(expense.amount), 0);
}

function renderDashboardProjectFilter() {
  const previous = state.dashboardProjectId;
  dashboardProjectFilter.innerHTML = '<option value="">Todos los proyectos</option>';
  const scopedProjects = getDashboardProjectsByClient();
  scopedProjects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    const center = project.costCenter || "CC";
    const account = project.accountCode ? ` · ${project.accountCode}` : "";
    option.textContent = `${project.name} (${center}${account})`;
    dashboardProjectFilter.appendChild(option);
  });
  if (dashboardProjectCount) {
    const countLabel = scopedProjects.length === 1 ? "1 proyecto" : `${scopedProjects.length} proyectos`;
    const clientLabel = dashboardClientFilterValue ? getClientLabel(getClientById(dashboardClientFilterValue)) : "Todos";
    dashboardProjectCount.textContent = `Cliente: ${truncateLabel(clientLabel)} · ${countLabel}`;
    dashboardProjectCount.title = `Cliente: ${clientLabel} · ${countLabel}`;
  }
  if (previous && getDashboardProjectsByClient().some((project) => project.id === previous)) {
    dashboardProjectFilter.value = previous;
  } else {
    dashboardProjectFilter.value = "";
    state.dashboardProjectId = "";
  }
}

function renderSummary() {
  const context = getDashboardContext();
  const projectIds = getDashboardProjectIds();
  const budget = context.projects.reduce((sum, project) => sum + numberValue(project.budget), 0);
  const spent = context.expenses.reduce((sum, expense) => sum + numberValue(expense.amount), 0);
  const totalIncome = state.incomes
    .filter((income) => projectIds.has(income.projectId))
    .reduce((sum, income) => sum + numberValue(income.amount), 0);
  const balance = budget - spent;
  const margin = totalIncome - spent;
  const execution = budget > 0 ? (spent / budget) * 100 : 0;
  const cards = [
    { label: "Presupuesto Base", value: formatCurrency(budget), meta: "Capacidad aprobada", tone: "card-neutral" },
    {
      label: "Gasto Ejecutado",
      value: formatCurrency(spent),
      meta: `${execution.toFixed(1)}% del presupuesto`,
      tone: execution >= 100 ? "card-negative" : execution >= 80 ? "card-warning" : "card-neutral",
    },
    { label: "Ingresos Reales", value: formatCurrency(totalIncome), meta: "Facturacion registrada", tone: "card-positive" },
    {
      label: "Margen Real",
      value: formatSignedCurrency(margin),
      meta: `Saldo presupuestario: ${formatCurrency(balance)}`,
      tone: margin >= 0 ? "card-positive" : "card-negative",
    },
  ];
  summaryCards.innerHTML = cards
    .map(
      (card) => `
        <article class="card ${card.tone || "card-neutral"}">
          <h3>${card.label}</h3>
          <p>${card.value}</p>
          <span class="card-meta">${card.meta || ""}</span>
        </article>
      `
    )
    .join("");
}

function getCategoryRectTone(category) {
  const normalized = String(category || "").toLowerCase();
  if (normalized === "rrhh") return "rect-tone-rrhh";
  if (normalized === "equipamientos") return "rect-tone-equipamientos";
  if (normalized === "arriendos") return "rect-tone-arriendos";
  if (normalized === "alimentacion") return "rect-tone-alimentacion";
  return "rect-tone-otros";
}

function renderRectTiles(container, data, emptyMessage, options = {}) {
  if (!container) return;
  const normalizedData = Array.isArray(data) ? data : [];
  if (!normalizedData.length) {
    container.innerHTML = `<p class="timeline-meta">${emptyMessage}</p>`;
    return;
  }

  const valueResolver = typeof options.valueResolver === "function" ? options.valueResolver : (item) => item.amount;
  const valueFormatter =
    typeof options.valueFormatter === "function" ? options.valueFormatter : (item, value) => formatCurrency(value);
  const subtitleResolver = typeof options.subtitleResolver === "function" ? options.subtitleResolver : () => "";
  const toneResolver = typeof options.toneResolver === "function" ? options.toneResolver : () => "rect-tone-primary";
  const showShare = options.showShare !== false;
  const minWeight = Number.isFinite(options.minWeight) ? Number(options.minWeight) : 20;

  const resolvedValues = normalizedData.map((item) => Math.max(0, numberValue(valueResolver(item))));
  const totalValue = resolvedValues.reduce((sum, value) => sum + value, 0);
  const maxValue = Math.max(...resolvedValues, 1);

  container.innerHTML = `
    <div class="rect-chart ${options.compact ? "compact" : ""}">
      ${normalizedData
        .map((item, index) => {
          const value = resolvedValues[index];
          const weight = Math.max(minWeight, (value / maxValue) * 100);
          const share = totalValue > 0 ? (value / totalValue) * 100 : 0;
          const subtitle = subtitleResolver(item, value);
          return `
            <article class="rect-tile ${toneResolver(item, value)}" style="--tile-weight:${weight.toFixed(2)}%">
              <div class="rect-topline">
                <span class="rect-rank">#${index + 1}</span>
                ${showShare ? `<span class="rect-share">${share.toFixed(1)}%</span>` : ""}
              </div>
              <h4 class="rect-title">${item.name}</h4>
              <p class="rect-value">${valueFormatter(item, value)}</p>
              ${subtitle ? `<p class="rect-sub">${subtitle}</p>` : ""}
            </article>
          `;
        })
        .join("")}
    </div>
  `;
}

function renderMetricBars(container, data, fillClass, emptyMessage) {
  if (!container) return;
  if (!Array.isArray(data) || !data.length) {
    container.innerHTML = `<p class="timeline-meta">${emptyMessage}</p>`;
    return;
  }
  const resolveFillClass = typeof fillClass === "function" ? fillClass : () => fillClass;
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
            <div class="bar-fill ${resolveFillClass(item)}" style="width:${width.toFixed(1)}%"></div>
          </div>
        </div>
      `;
    })
    .join("");
}

function renderCategoryChart() {
  const context = getDashboardContext();
  const byCategory = new Map();
  context.expenses.forEach((expense) => {
    const category = String(expense.category || "Otros").trim() || "Otros";
    byCategory.set(category, (byCategory.get(category) || 0) + numberValue(expense.amount));
  });
  const data = [...byCategory.entries()]
    .map(([name, amount]) => ({ name, amount }))
    .sort((a, b) => b.amount - a.amount);
  renderMetricBars(categoryChart, data, (item) => categoryClass(item.name), "No hay gastos para mostrar.");
}

function renderExpenseImputationChart() {
  const context = getDashboardContext();
  const totals = getExpenseImputationTotals(context.expenses);
  const data = [
    {
      name: "Gastos al Proyecto",
      amount: totals.projectAmount,
      count: totals.projectCount,
      tone: "rect-tone-primary",
    },
    {
      name: "Gastos al Cliente",
      amount: totals.clientAmount,
      count: totals.clientCount,
      tone: "rect-tone-accent",
    },
  ].filter((item) => item.amount > 0);

  renderRectTiles(expenseImputationChart, data, "No hay gastos para mostrar imputacion.", {
    compact: true,
    toneResolver: (item) => item.tone,
    subtitleResolver: (item) => `${item.count} registro${item.count === 1 ? "" : "s"}`,
    minWeight: 0,
  });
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
    .slice(0, 10);
  renderRectTiles(responsibleBarsChart, data, "No hay gastos por responsable.", {
    toneResolver: () => "rect-tone-primary",
  });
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
  renderRectTiles(projectBarsChart, data, "No hay gastos por proyecto.", {
    toneResolver: () => "rect-tone-accent",
  });
}

function renderProjectHealth() {
  const context = getDashboardContext();
  const data = context.projects.map((project) => {
    const budget = numberValue(project.budget);
    const spent = getProjectSpent(project.id);
    const utilization = budget > 0 ? (spent / budget) * 100 : 0;
    return {
      name: project.name,
      amount: spent,
      utilization,
      budget,
      spent,
    };
  });
  renderRectTiles(projectHealth, data, "No hay proyectos cargados.", {
    toneResolver: (item) => (item.utilization >= 100 ? "rect-tone-danger" : item.utilization >= 80 ? "rect-tone-warning" : "rect-tone-safe"),
    valueFormatter: (item) => `${item.utilization.toFixed(1)}%`,
    subtitleResolver: (item) => `Gastado ${formatCurrency(item.spent)} de ${formatCurrency(item.budget)}`,
    showShare: false,
  });
}

function formatMonthLabel(monthKey) {
  const [year, month] = monthKey.split("-").map(Number);
  const date = new Date(year, month - 1, 1);
  return date.toLocaleDateString("es-CL", { month: "short", year: "2-digit" });
}

function getMonthKey(dateValue) {
  const normalized = normalizeISODate(dateValue);
  if (!normalized) return "";
  return normalized.slice(0, 7);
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

function getMonthlyIncomeExpenseSeries() {
  const projectIds = getDashboardProjectIds();
  const incomeByMonth = new Map();
  const expenseByMonth = new Map();

  state.incomes
    .filter((income) => projectIds.has(income.projectId))
    .forEach((income) => {
      const key = getMonthKey(income.date || income.dueDate);
      if (!key) return;
      incomeByMonth.set(key, (incomeByMonth.get(key) || 0) + numberValue(income.amount));
    });

  getDashboardExpenses().forEach((expense) => {
    const key = getMonthKey(getExpenseDateValue(expense));
    if (!key) return;
    expenseByMonth.set(key, (expenseByMonth.get(key) || 0) + numberValue(expense.amount));
  });

  const monthKeys = [...new Set([...incomeByMonth.keys(), ...expenseByMonth.keys()])].sort().slice(-24);
  return monthKeys.map((month) => ({
    month,
    income: incomeByMonth.get(month) || 0,
    expense: expenseByMonth.get(month) || 0,
  }));
}

function getMonthRangeKeys(startKey, endKey) {
  if (!/^\d{4}-\d{2}$/.test(startKey) || !/^\d{4}-\d{2}$/.test(endKey)) return [];
  let [year, month] = startKey.split("-").map(Number);
  const [endYear, endMonth] = endKey.split("-").map(Number);
  const keys = [];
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

function shiftMonthKey(monthKey, delta) {
  if (!/^\d{4}-\d{2}$/.test(monthKey)) return monthKey;
  const [year, month] = monthKey.split("-").map(Number);
  const date = new Date(Date.UTC(year, month - 1 + delta, 1));
  return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, "0")}`;
}

function renderMonthlyExpenseBars() {
  if (!monthlyBarsChart) return;
  const series = getMonthlyIncomeExpenseSeries();
  if (!series.length) {
    const expenseCount = getDashboardExpenses().length;
    monthlyBarsChart.innerHTML =
      expenseCount > 0
        ? '<p class="timeline-meta">No se encontraron fechas válidas en los gastos para construir el gráfico mensual.</p>'
        : '<p class="timeline-meta">No hay gastos mensuales para mostrar en este contexto.</p>';
    return;
  }
  const data = series.map((item) => ({ month: item.month, amount: item.expense }));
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

function renderIncomeExpenseLineChart() {
  if (!incomeExpenseLineChart) return;
  const series = getMonthlyIncomeExpenseSeries();
  if (!series.length) {
    incomeExpenseLineChart.innerHTML = '<p class="timeline-meta">No hay datos para el gráfico de ingresos/egresos.</p>';
    return;
  }

  const width = 520;
  const height = 220;
  const padding = 34;
  const maxValue = Math.max(
    ...series.flatMap((item) => [item.income, item.expense]),
    1
  );

  const scaleX = (index) => {
    if (series.length === 1) return padding + (width - 2 * padding) / 2;
    return padding + (index * (width - 2 * padding)) / (series.length - 1);
  };
  const scaleY = (value) => height - padding - (value / maxValue) * (height - 2 * padding);

  const buildPath = (key) =>
    series
      .map((item, index) => {
        const x = scaleX(index);
        const y = scaleY(item[key]);
        return `${index === 0 ? "M" : "L"}${x.toFixed(1)},${y.toFixed(1)}`;
      })
      .join(" ");

  const incomePath = buildPath("income");
  const expensePath = buildPath("expense");
  const monthLabels = series.map((item) => formatMonthLabel(item.month));
  const showEvery = series.length > 12 ? 2 : 1;

  incomeExpenseLineChart.innerHTML = `
    <div class="line-chart">
      <svg viewBox="0 0 ${width} ${height}" aria-hidden="true">
        ${[0, 1, 2, 3].map((i) => {
          const y = padding + (i * (height - 2 * padding)) / 3;
          return `<line class="line-grid" x1="${padding}" x2="${width - padding}" y1="${y}" y2="${y}" />`;
        }).join("")}
        <path class="line-path income" d="${incomePath}"></path>
        <path class="line-path expense" d="${expensePath}"></path>
        ${series
          .map((item, index) => {
            const x = scaleX(index);
            return `
              <circle class="line-dot income" cx="${x}" cy="${scaleY(item.income)}" r="3.2"></circle>
              <circle class="line-dot expense" cx="${x}" cy="${scaleY(item.expense)}" r="3.2"></circle>
            `;
          })
          .join("")}
      </svg>
      <div class="line-legend">
        <span><i class="legend-dot income"></i> Ingresos</span>
        <span><i class="legend-dot expense"></i> Gastos</span>
      </div>
      <div class="line-axis">
        ${monthLabels.map((label, index) => `<span>${index % showEvery === 0 ? label : ""}</span>`).join("")}
      </div>
    </div>
  `;
}

function renderExpenseDonutChart() {
  if (!expenseDonutChart) return;
  const context = getDashboardContext();
  const byCategory = new Map();
  context.expenses.forEach((expense) => {
    const category = String(expense.category || "Otros").trim() || "Otros";
    byCategory.set(category, (byCategory.get(category) || 0) + numberValue(expense.amount));
  });
  const data = [...byCategory.entries()]
    .map(([name, amount]) => ({ name, amount }))
    .filter((item) => item.amount > 0)
    .sort((a, b) => b.amount - a.amount);

  const total = data.reduce((sum, item) => sum + item.amount, 0);
  if (!total) {
    expenseDonutChart.innerHTML = '<p class="timeline-meta">No hay gastos para el gráfico de composición.</p>';
    return;
  }

  const size = 200;
  const center = size / 2;
  const radius = 70;
  const circumference = 2 * Math.PI * radius;
  let offset = 0;
  const segments = data
    .map((item) => {
      const length = (item.amount / total) * circumference;
      const dash = `${length} ${circumference}`;
      const segment = `
        <circle
          class="donut-seg"
          cx="${center}"
          cy="${center}"
          r="${radius}"
          stroke="${getCategoryColor(item.name)}"
          stroke-dasharray="${dash}"
          stroke-dashoffset="${-offset}"
        ></circle>
      `;
      offset += length;
      return segment;
    })
    .join("");

  expenseDonutChart.innerHTML = `
    <div class="donut-wrap">
      <svg class="donut-chart" viewBox="0 0 ${size} ${size}" aria-hidden="true">
        <circle class="donut-ring" cx="${center}" cy="${center}" r="${radius}"></circle>
        ${segments}
        <circle class="donut-hole" cx="${center}" cy="${center}" r="${radius - 24}"></circle>
        <text x="${center}" y="${center - 2}" class="donut-total" text-anchor="middle">${formatCurrency(total)}</text>
        <text x="${center}" y="${center + 18}" class="donut-sub" text-anchor="middle">Total gastos</text>
      </svg>
      <div class="donut-legend">
        ${data
          .map(
            (item) => `
            <div class="donut-legend-item">
              <span class="donut-legend-label">
                <i class="donut-dot" style="background:${getCategoryColor(item.name)}"></i>${item.name}
              </span>
              <span class="donut-legend-value">${formatCurrency(item.amount)}</span>
            </div>
          `
          )
          .join("")}
      </div>
    </div>
  `;
}

function renderTopExpenseCategories() {
  if (!expenseCategoryTopChart) return;
  const context = getDashboardContext();
  const byCategory = new Map();
  context.expenses.forEach((expense) => {
    const category = String(expense.category || "Otros").trim() || "Otros";
    byCategory.set(category, (byCategory.get(category) || 0) + numberValue(expense.amount));
  });
  const data = [...byCategory.entries()]
    .map(([name, amount]) => ({ name, amount }))
    .sort((a, b) => b.amount - a.amount);
  const total = data.reduce((sum, item) => sum + item.amount, 0) || 1;
  renderMetricBars(
    expenseCategoryTopChart,
    data.map((item) => ({
      ...item,
      name: `${item.name} · ${((item.amount / total) * 100).toFixed(1)}%`,
    })),
    (item) => categoryClass(item.name),
    "No hay gastos por categoría para mostrar."
  );
}

function renderMonthlyVarianceChart() {
  if (!monthlyVarianceChart) return;
  const series = getMonthlyIncomeExpenseSeries();
  if (!series.length) {
    monthlyVarianceChart.innerHTML = '<p class="timeline-meta">No hay datos para variación mensual.</p>';
    return;
  }

  const data = series.map((item) => ({
    month: item.month,
    net: item.income - item.expense,
  }));
  const showEvery = series.length > 12 ? 2 : 1;
  const maxAbs = Math.max(...data.map((item) => Math.abs(item.net)), 1);

  monthlyVarianceChart.innerHTML = `
    <div class="variance-chart">
      ${data
        .map((item) => {
          const pct = Math.max(4, (Math.abs(item.net) / maxAbs) * 100);
          const valueLabel = formatSignedCurrency(item.net);
          const isPositive = item.net >= 0;
          return `
            <div class="variance-bar ${isPositive ? "positive" : "negative"}" title="${valueLabel}">
              <div class="variance-top">
                ${isPositive ? `<span class="variance-value positive">${valueLabel}</span>` : ""}
                ${isPositive ? `<div class="variance-fill positive" style="height:${pct.toFixed(1)}%"></div>` : ""}
              </div>
              <div class="variance-bottom">
                ${!isPositive ? `<div class="variance-fill negative" style="height:${pct.toFixed(1)}%"></div>` : ""}
                ${!isPositive ? `<span class="variance-value negative">${valueLabel}</span>` : ""}
              </div>
              <span class="variance-label">${index % showEvery === 0 ? formatMonthLabel(item.month) : ""}</span>
            </div>
          `;
        })
        .join("")}
    </div>
  `;
}

function renderMonthlyIncomePlanChart() {
  if (!monthlyIncomePlanChart) return;
  const projectIds = getDashboardProjectIds();
  const plans = getScopedIncomePlans(projectIds);
  const byMonth = new Map();

  plans.forEach((plan) => {
    const key = String(plan.date || "").slice(0, 7);
    if (!/^\d{4}-\d{2}$/.test(key)) return;
    byMonth.set(key, (byMonth.get(key) || 0) + numberValue(plan.amount));
  });

  const todayKey = getTodayISO().slice(0, 7);
  const endKey = shiftMonthKey(todayKey, 23);
  const range = getMonthRangeKeys(todayKey, endKey);
  const data = range.map((month) => ({ name: formatMonthLabel(month), amount: byMonth.get(month) || 0 }));

  renderRectTiles(monthlyIncomePlanChart, data, "No hay plan mensual de ingresos para mostrar.", {
    toneResolver: () => "rect-tone-safe",
    compact: true,
    showShare: false,
  });
}

function formatSignedCurrency(value) {
  if (value === 0) return formatCurrency(0);
  const sign = value > 0 ? "+" : "-";
  return `${sign}${formatCurrency(Math.abs(value))}`;
}

function renderCashflowOverview() {
  if (!cashflowOverview) return;
  const projectIds = getDashboardProjectIds();
  if (!projectIds.size) {
    cashflowOverview.innerHTML = '<p class="timeline-meta">No hay proyectos para calcular flujo.</p>';
    return;
  }

  const today = getTodayISO();
  const futureIncome = getScopedIncomePlans(projectIds)
    .filter((plan) => !plan.date || plan.date >= today)
    .reduce((sum, plan) => sum + numberValue(plan.amount), 0);
  const realIncome = state.incomes
    .filter((income) => projectIds.has(income.projectId))
    .reduce((sum, income) => sum + numberValue(income.amount), 0);
  const realExpense = state.expenses
    .filter((expense) => projectIds.has(expense.projectId))
    .reduce((sum, expense) => sum + numberValue(expense.amount), 0);
  const projectedNet = realIncome + futureIncome - realExpense;
  const coverage = realExpense > 0 ? ((realIncome + futureIncome) / realExpense) * 100 : 0;
  const coverageClass =
    realExpense <= 0 ? "flow-semaforo-neutral" : coverage >= 100 ? "flow-semaforo-green" : coverage >= 90 ? "flow-semaforo-amber" : "flow-semaforo-red";
  const coverageLabel =
    realExpense <= 0
      ? "Sin gasto real"
      : coverage >= 100
        ? "Verde · Cubre gastos"
        : coverage >= 90
          ? "Ambar · Cerca del equilibrio"
          : "Rojo · Bajo equilibrio";

  cashflowOverview.innerHTML = `
    <div class="flow-overview-grid">
      <article class="flow-card flow-future">
        <h4>Ingresos Futuros</h4>
        <p>${formatCurrency(futureIncome)}</p>
        <span>Planificado desde hoy (${today})</span>
      </article>
      <article class="flow-card flow-real-income">
        <h4>Ingresos Reales</h4>
        <p>${formatCurrency(realIncome)}</p>
        <span>Facturacion registrada</span>
      </article>
      <article class="flow-card flow-expense">
        <h4>Gastos Reales</h4>
        <p>${formatCurrency(realExpense)}</p>
        <span>Gasto ejecutado acumulado</span>
      </article>
      <article class="flow-card ${projectedNet >= 0 ? "flow-positive" : "flow-negative"}">
        <h4>Flujo Proyectado</h4>
        <p>${formatSignedCurrency(projectedNet)}</p>
        <div class="flow-semaforo ${coverageClass}">
          <span class="flow-semaforo-dot"></span>
          <strong>${coverageLabel}</strong>
        </div>
        <span>Cobertura ingresos/gastos: ${coverage.toFixed(1)}%</span>
      </article>
    </div>
  `;
}

function renderDashboardPlansPanel() {
  const projectIds = getDashboardProjectIds();
  if (!projectIds.size) {
    dashboardPlansPanel.innerHTML = '<p class="timeline-meta">No hay proyectos para calcular planes.</p>';
    return;
  }

  const plannedIncome = getScopedIncomePlans(projectIds).reduce((sum, plan) => sum + numberValue(plan.amount), 0);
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

  renderRectTiles(
    dashboardPlansPanel,
    rows.map((row) => {
      const delta = row.actual - row.planned;
      return {
        name: row.label,
        amount: Math.max(Math.abs(row.actual), Math.abs(row.planned), 1),
        actual: row.actual,
        planned: row.planned,
        delta,
        higherIsGood: row.higherIsGood,
      };
    }),
    "No hay proyectos para calcular planes.",
    {
      compact: true,
      valueFormatter: (item) => `Real ${formatCurrency(item.actual)}`,
      subtitleResolver: (item) => `Plan ${formatCurrency(item.planned)} · Desv ${formatSignedCurrency(item.delta)}`,
      toneResolver: (item) => {
        const good = item.higherIsGood ? item.delta >= 0 : item.delta <= 0;
        return good ? "rect-tone-safe" : "rect-tone-danger";
      },
      showShare: false,
    }
  );
}

function getClientFinanceData() {
  const projectIds = getDashboardProjectIds();
  const byClient = new Map();

  const ensureClientMetric = (name) => {
    const normalizedName = String(name || "").trim() || "Sin cliente";
    if (!byClient.has(normalizedName)) {
      byClient.set(normalizedName, { name: normalizedName, income: 0, expense: 0 });
    }
    return byClient.get(normalizedName);
  };

  state.incomes
    .filter((income) => projectIds.has(income.projectId))
    .forEach((income) => {
      const clientName =
        (income.clientId && getClientById(income.clientId)?.businessName) ||
        income.clientName ||
        getProjectClientName(income.projectId);
      ensureClientMetric(clientName).income += numberValue(income.amount);
    });

  getDashboardExpenses().forEach((expense) => {
    const clientName = getExpenseClientName(expense);
    ensureClientMetric(clientName).expense += numberValue(expense.amount);
  });

  return [...byClient.values()].filter((item) => item.income > 0 || item.expense > 0);
}

function renderClientExpenseChart() {
  const data = getClientFinanceData()
    .map((item) => ({ name: item.name, amount: item.expense }))
    .filter((item) => item.amount > 0)
    .sort((a, b) => b.amount - a.amount)
    .slice(0, 10);

  renderMetricBars(clientExpenseChart, data, "metric-fill-accent", "No hay gastos por cliente para mostrar.");
}

function renderClientIncomeUnifiedChart() {
  if (!clientIncomeUnifiedChart) return;
  const context = getDashboardContext();
  const projectIds = new Set(context.projects.map((project) => project.id));
  const byClient = new Map();

  const ensure = (name) => {
    const key = String(name || "Sin cliente").trim() || "Sin cliente";
    if (!byClient.has(key)) {
      byClient.set(key, { name: key, budget: 0, plan: 0, real: 0, expense: 0, count: 0 });
    }
    return byClient.get(key);
  };

  context.projects.forEach((project) => {
    const clientName = getProjectClientName(project.id);
    const item = ensure(clientName);
    item.budget += numberValue(project.budget);
    item.count += 1;
  });

  getScopedIncomePlans(projectIds).forEach((plan) => {
    if (!projectIds.has(plan.projectId)) return;
    const clientName = getProjectClientName(plan.projectId);
    ensure(clientName).plan += numberValue(plan.amount);
  });

  state.incomes
    .filter((income) => projectIds.has(income.projectId))
    .forEach((income) => {
      const clientName =
        (income.clientId && getClientById(income.clientId)?.businessName) ||
        income.clientName ||
        getProjectClientName(income.projectId);
      ensure(clientName).real += numberValue(income.amount);
    });

  getDashboardExpenses().forEach((expense) => {
    const clientName = getExpenseClientName(expense);
    ensure(clientName).expense += numberValue(expense.amount);
  });

  const data = [...byClient.values()]
    .filter((item) => item.budget > 0 || item.plan > 0 || item.real > 0 || item.expense > 0)
    .sort((a, b) => Math.max(b.budget, b.plan, b.real, b.expense) - Math.max(a.budget, a.plan, a.real, a.expense));

  if (!data.length) {
    clientIncomeUnifiedChart.innerHTML = "<p class=\"timeline-meta\">No hay ingresos para mostrar.</p>";
    return;
  }

  const maxAmount = Math.max(...data.flatMap((item) => [item.budget, item.plan, item.real, item.expense]), 1);
  const maxHeight = 300;
  const minHeight = 22;
  const getHeight = (value) => {
    const numeric = numberValue(value);
    if (!numeric || !isFinite(numeric)) return 0;
    const ratio = Math.sqrt(numeric / maxAmount);
    return minHeight + ratio * (maxHeight - minHeight);
  };
  clientIncomeUnifiedChart.innerHTML = `
    <div class="column-legend column-legend--right">
      <span><i class="legend-dot income"></i> Presupuesto</span>
      <span><i class="legend-dot plan"></i> Plan</span>
      <span><i class="legend-dot real"></i> Real</span>
      <span><i class="legend-dot gasto"></i> Gastos</span>
    </div>
    <div class="column-chart">
      ${data
        .map((item) => {
          const budgetHeight = getHeight(item.budget);
          const planHeight = getHeight(item.plan);
          const realHeight = getHeight(item.real);
          const expenseHeight = getHeight(item.expense);
          const label =
            item.count > 0
              ? `${item.name} · ${item.count} proyecto${item.count === 1 ? "" : "s"}`
              : `${item.name} · sin proyectos`;
          return `
            <div class="column-group">
              <div class="column-bars">
                <div class="column-item">
                  <span class="column-value">${formatCurrency(item.budget)}</span>
                  <div class="column-bar metric-fill-primary" style="height:${budgetHeight.toFixed(1)}px"></div>
                  <span class="column-key">Presup</span>
                </div>
                <div class="column-item">
                  <span class="column-value">${formatCurrency(item.plan)}</span>
                  <div class="column-bar metric-fill-plan" style="height:${planHeight.toFixed(1)}px"></div>
                  <span class="column-key">Plan</span>
                </div>
                <div class="column-item">
                  <span class="column-value">${formatCurrency(item.real)}</span>
                  <div class="column-bar metric-fill-accent" style="height:${realHeight.toFixed(1)}px"></div>
                  <span class="column-key">Real</span>
                </div>
                <div class="column-item">
                  <span class="column-value">${formatCurrency(item.expense)}</span>
                  <div class="column-bar metric-fill-expense" style="height:${expenseHeight.toFixed(1)}px"></div>
                  <span class="column-key">Gasto</span>
                </div>
              </div>
              <div class="column-label">${label}</div>
            </div>
          `;
        })
        .join("")}
    </div>
  `;
}

function renderClientIncomeProjectsChart() {
  if (!clientIncomeProjectsChart) return;
  const context = getDashboardContext();
  const byClient = new Map();
  context.projects.forEach((project) => {
    const clientName = getProjectClientName(project.id);
    byClient.set(clientName, (byClient.get(clientName) || 0) + numberValue(project.budget));
  });
  const data = [...byClient.entries()]
    .map(([name, amount]) => ({ name, amount, count: 0 }))
    .filter((item) => item.amount > 0)
    .sort((a, b) => b.amount - a.amount);
  if (data.length) {
    const counts = new Map();
    context.projects.forEach((project) => {
      const clientName = getProjectClientName(project.id);
      counts.set(clientName, (counts.get(clientName) || 0) + 1);
    });
    data.forEach((item) => {
      item.count = counts.get(item.name) || 0;
      item.name = `${item.name} · ${item.count} proyecto${item.count === 1 ? "" : "s"}`;
    });
  }
  renderMetricBars(clientIncomeProjectsChart, data, "metric-fill-primary", "No hay ingresos desde proyectos para mostrar.");
}

function renderClientMarginChart() {
  const data = getClientFinanceData()
    .map((item) => {
      const margin = item.income - item.expense;
      return {
        name: item.name,
        amount: Math.abs(margin),
        margin,
        income: item.income,
        expense: item.expense,
      };
    })
    .filter((item) => item.income > 0 || item.expense > 0)
    .sort((a, b) => b.amount - a.amount)
    .slice(0, 12);

  renderRectTiles(clientMarginChart, data, "No hay margen por cliente para mostrar.", {
    compact: true,
    valueFormatter: (item) => formatSignedCurrency(item.margin),
    subtitleResolver: (item) => `Ing ${formatCurrency(item.income)} · Gas ${formatCurrency(item.expense)}`,
    toneResolver: (item) => (item.margin >= 0 ? "rect-tone-safe" : "rect-tone-danger"),
    showShare: false,
  });
}

function renderClientProjectCountChart() {
  const context = getDashboardContext();
  const byClient = new Map();
  context.projects.forEach((project) => {
    const clientName = getProjectClientName(project.id);
    byClient.set(clientName, (byClient.get(clientName) || 0) + 1);
  });
  const data = [...byClient.entries()]
    .map(([name, amount]) => ({ name, amount }))
    .sort((a, b) => b.amount - a.amount);

  renderRectTiles(clientProjectCountChart, data, "No hay proyectos por cliente para mostrar.", {
    compact: true,
    valueFormatter: (item) => `${item.amount} proyecto${item.amount === 1 ? "" : "s"}`,
    toneResolver: () => "rect-tone-primary",
    showShare: false,
  });
}

function renderAlerts() {
  const context = getDashboardContext();
  if (!context.projects.length) {
    alertsList.innerHTML = '<div class="alert-item low">Sin proyectos cargados.</div>';
    return;
  }

  const budgetAlerts = context.projects.map((project) => {
    const budget = numberValue(project.budget);
    const spent = getProjectSpent(project.id);
    const utilization = budget > 0 ? (spent / budget) * 100 : 0;
    if (utilization >= 100) {
      return {
        level: "high",
        text: `${project.name} excedido (${utilization.toFixed(1)}%).`,
      };
    }
    if (utilization >= 80) {
      return {
        level: "medium",
        text: `${project.name} en riesgo (${utilization.toFixed(1)}%).`,
      };
    }
    return {
      level: "low",
      text: `${project.name} controlado (${utilization.toFixed(1)}%).`,
    };
  });

  const upcomingDate = new Date();
  upcomingDate.setDate(upcomingDate.getDate() + getIncomePlanAlertDays());
  const upcomingISO = upcomingDate.toISOString().slice(0, 10);
  const todayISO = new Date().toISOString().slice(0, 10);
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
          text: `Gasto vencido en ${getProjectName(expense.projectId)}: ${expense.description} · ${formatCurrency(expense.amount)}.`,
        };
      }
      return {
        level: "medium",
        text: `Gasto por vencer en ${getProjectName(expense.projectId)}: ${expense.description} · ${formatCurrency(expense.amount)}.`,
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
          text: `Ingreso previsto vencido (${status}) en ${getProjectName(plan.projectId)}: ${
            plan.concept || plan.milestone || "Sin concepto"
          } · ${formatCurrency(plan.amount)}.`,
        };
      }
      return {
        level: "medium",
        text: `Ingreso por facturar (${status}) en ${getProjectName(plan.projectId)}: ${
          plan.concept || plan.milestone || "Sin concepto"
        } · ${formatCurrency(plan.amount)}.`,
      };
    });

  const alerts = [...incomePlanAlerts, ...dueAlerts, ...budgetAlerts];
  alertsList.innerHTML = alerts.map((alert) => `<div class="alert-item ${alert.level}">${alert.text}</div>`).join("");
}

function runQualityAudit() {
  const dashboardProjectIds = getDashboardProjectIds();
  lastQualityAudit = buildDataQualityReport(dashboardProjectIds);
  renderQualityCards();
}

function renderAll() {
  renderDashboardClientIncomeFilter();
  renderDashboardProjectFilter();
  renderSummary();
  renderVerificationCards();
  runQualityAudit();
  renderClientExpenseChart();
  renderClientIncomeUnifiedChart();
  renderIncomeExpenseLineChart();
  renderTopExpenseCategories();
  renderMonthlyVarianceChart();
  renderClientIncomeProjectsChart();
  renderAlerts();
}

async function reloadData() {
  let payload = null;
  if (window.controlGastosDb?.syncState) {
    try {
      payload = await window.controlGastosDb.syncState();
    } catch (error) {
      const message = String(error?.message || "").toLowerCase();
      if (message.includes("visualizacion")) {
        payload = {};
        try {
          localStorage.removeItem(STORAGE_KEY);
        } catch {
          // ignore
        }
      }
    }
  }
  loadState(payload);
  renderAll();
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
    loadState(payload);
    renderAll();
    alert("Datos del navegador cargados correctamente a la base.");
    await verifyDatabaseSync();
  } catch (error) {
    const message = String(error?.message || "");
    if (message.toLowerCase().includes("edicion")) {
      alert("Tu usuario no tiene permiso de edicion para sincronizar esta seccion.");
    } else {
      alert("No se pudo conectar a PostgreSQL. Manteniendo cambios en navegador.");
    }
  } finally {
    if (syncBrowserToDbBtn) {
      syncBrowserToDbBtn.disabled = false;
      syncBrowserToDbBtn.textContent = "Cargar del navegador a Base";
    }
  }
}

async function verifyDatabaseSync() {
  const previousLabel = verifyDbSyncBtn ? verifyDbSyncBtn.textContent : "Verificar Carga en Base";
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
        status: "Sin API disponible en esta sesion.",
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
    loadState(remoteState);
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
      verifyDbSyncBtn.textContent = previousLabel || "Verificar Carga en Base";
    }
  }
}

dashboardProjectFilter.addEventListener("change", () => {
  state.dashboardProjectId = dashboardProjectFilter.value;
  if (state.dashboardProjectId) {
    const project = getProjectById(state.dashboardProjectId);
    if (project?.clientId) {
      dashboardClientFilterValue = project.clientId;
      try {
        localStorage.setItem(DASHBOARD_CLIENT_FILTER_KEY, dashboardClientFilterValue);
      } catch {
        // ignore storage errors
      }
    }
  }
  renderAll();
});

if (dashboardClientIncomeFilter) {
  dashboardClientIncomeFilter.addEventListener("change", () => {
    dashboardClientFilterValue = dashboardClientIncomeFilter.value;
    if (state.dashboardProjectId) {
      const project = getProjectById(state.dashboardProjectId);
      if (project && dashboardClientFilterValue && project.clientId !== dashboardClientFilterValue) {
        state.dashboardProjectId = "";
      }
    }
    try {
      if (dashboardClientFilterValue) {
        localStorage.setItem(DASHBOARD_CLIENT_FILTER_KEY, dashboardClientFilterValue);
      } else {
        localStorage.removeItem(DASHBOARD_CLIENT_FILTER_KEY);
      }
    } catch {
      // ignore storage errors
    }
    renderAll();
  });
}

refreshDashboardBtn.addEventListener("click", reloadData);
if (syncBrowserToDbBtn) {
  syncBrowserToDbBtn.addEventListener("click", syncFromBrowserToDb);
}
if (verifyDbSyncBtn) {
  verifyDbSyncBtn.addEventListener("click", verifyDatabaseSync);
}
if (runQualityAuditBtn) {
  runQualityAuditBtn.addEventListener("click", () => {
    runQualityAudit();
  });
}

window.addEventListener("storage", (event) => {
  if (event.key === STORAGE_KEY) reloadData();
});

reloadData();
