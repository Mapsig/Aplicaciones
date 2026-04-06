const STORAGE_KEY = "control_gastos_proyectos_v4";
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

const state = {
  projects: [],
  incomePlans: [],
  clients: [],
  settings: {
    incomePlanAlertDays: DEFAULT_INCOME_PLAN_ALERT_DAYS,
    incomePlanWorkflow: [...DEFAULT_INCOME_PLAN_WORKFLOW],
  },
};

const projectBoard = document.getElementById("project-board");
const incomeBoard = document.getElementById("income-board");
const refreshBtn = document.getElementById("refresh-tracking-btn");
const alertDaysInput = document.getElementById("tracking-alert-days");
const workflowInput = document.getElementById("tracking-income-workflow");
const saveSettingsBtn = document.getElementById("save-tracking-settings-btn");
const resetSettingsBtn = document.getElementById("reset-tracking-settings-btn");
const filterClientSelect = document.getElementById("tracking-filter-client");
const filterProjectSelect = document.getElementById("tracking-filter-project");
const filterIncomeStatusSelect = document.getElementById("tracking-filter-income-status");
const filterTextInput = document.getElementById("tracking-filter-text");
const clearFiltersBtn = document.getElementById("clear-tracking-filters-btn");

const filters = {
  clientKey: "",
  projectId: "",
  incomeStatus: "",
  text: "",
};

function parseNumber(value) {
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

function formatCurrency(value) {
  return new Intl.NumberFormat("es-CL", {
    style: "currency",
    currency: "CLP",
    maximumFractionDigits: 0,
  }).format(parseNumber(value));
}

function normalizeWorkflowList(list) {
  const raw = Array.isArray(list)
    ? list
    : String(list || "")
        .split(",")
        .map((item) => item.trim())
        .filter(Boolean);
  const unique = [];
  raw.forEach((item) => {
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

function normalizeProjectStatus(value) {
  const normalized = String(value || "").trim();
  const found = PROJECT_STATUS_OPTIONS.find((status) => status.toLowerCase() === normalized.toLowerCase());
  return found || PROJECT_STATUS_OPTIONS[0];
}

function normalizeIncomePlanStatus(value) {
  const normalized = String(value || "").trim();
  const workflow = getIncomePlanWorkflow();
  const found = workflow.find((status) => status.toLowerCase() === normalized.toLowerCase());
  return found || workflow[0];
}

function getStatusIndex(list, value) {
  const normalized = String(value || "").trim().toLowerCase();
  return list.findIndex((item) => item.toLowerCase() === normalized);
}

function getProjectClientName(project) {
  if (!project) return "Sin cliente";
  if (project.clientName) return project.clientName;
  const client = state.clients.find((item) => item.id === project.clientId);
  return client?.businessName || "Sin cliente";
}

function getProjectClientKey(project) {
  if (!project) return "";
  return project.clientId || project.clientName || "";
}

function getClientLabelByKey(key) {
  if (!key) return "Sin cliente";
  const client = state.clients.find((item) => item.id === key || item.businessName === key);
  return client?.businessName || key;
}

function readPayload() {
  if (window.controlGastosDb?.readLocalState) {
    return window.controlGastosDb.readLocalState() || {};
  }
  try {
    return JSON.parse(localStorage.getItem(STORAGE_KEY) || "{}");
  } catch {
    return {};
  }
}

function savePayload(payload) {
  if (window.controlGastosDb?.saveState) {
    window.controlGastosDb.saveState(payload);
    return;
  }
  localStorage.setItem(STORAGE_KEY, JSON.stringify(payload || {}));
}

function loadState(payloadOverride) {
  const payload =
    payloadOverride && typeof payloadOverride === "object" && !Array.isArray(payloadOverride)
      ? payloadOverride
      : readPayload();
  const rawProjects = Array.isArray(payload.projects) ? payload.projects : [];
  const rawIncomePlans = Array.isArray(payload.incomePlans) ? payload.incomePlans : [];
  const rawClients = Array.isArray(payload.clients) ? payload.clients : [];

  let dirty = false;
  const normalizedSettings = ensureSettings(payload.settings);
  state.settings = normalizedSettings;
  if (JSON.stringify(normalizedSettings) !== JSON.stringify(payload.settings || {})) dirty = true;
  state.clients = rawClients;
  state.projects = rawProjects.map((project) => {
    const status = normalizeProjectStatus(project.status);
    if (status !== project.status) dirty = true;
    return { ...project, status };
  });
  state.incomePlans = rawIncomePlans.map((plan) => {
    const workflowStatus = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
    if (workflowStatus !== plan.workflowStatus) dirty = true;
    return { ...plan, workflowStatus };
  });

  if (dirty) {
    payload.projects = state.projects;
    payload.incomePlans = state.incomePlans;
    payload.settings = state.settings;
    savePayload(payload);
  }
}

async function reload() {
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
  renderBoards();
}

function renderBoard(container, columns, getItemsForColumn, renderCard) {
  if (!container) return;
  container.innerHTML = columns
    .map((column) => {
      const items = getItemsForColumn(column);
      return `
        <div class="kanban-column">
          <div class="kanban-head">
            <span>${column}</span>
            <span class="kanban-count">${items.length}</span>
          </div>
          <div class="kanban-cards">
            ${items.map(renderCard).join("") || `<div class="kanban-empty">Sin registros</div>`}
          </div>
        </div>
      `;
    })
    .join("");
}

function renderFilterOptions() {
  if (filterClientSelect) {
    const previous = filters.clientKey || filterClientSelect.value;
    const clientKeys = new Map();
    state.clients.forEach((client) => {
      if (client.id) clientKeys.set(client.id, client.businessName || client.id);
    });
    state.projects.forEach((project) => {
      const key = getProjectClientKey(project);
      if (key) clientKeys.set(key, getClientLabelByKey(key));
    });
    filterClientSelect.innerHTML = '<option value="">Todos los clientes</option>';
    [...clientKeys.entries()]
      .sort((a, b) => a[1].localeCompare(b[1], "es", { sensitivity: "base" }))
      .forEach(([key, label]) => {
        const option = document.createElement("option");
        option.value = key;
        option.textContent = label;
        filterClientSelect.appendChild(option);
      });
    if (previous && clientKeys.has(previous)) {
      filterClientSelect.value = previous;
      filters.clientKey = previous;
    } else {
      filterClientSelect.value = "";
      filters.clientKey = "";
    }
  }

  if (filterProjectSelect) {
    const previous = filters.projectId || filterProjectSelect.value;
    filterProjectSelect.innerHTML = '<option value="">Todos los proyectos</option>';
    state.projects
      .slice()
      .sort((a, b) => String(a.name || "").localeCompare(String(b.name || ""), "es", { sensitivity: "base" }))
      .forEach((project) => {
        const option = document.createElement("option");
        option.value = project.id;
        option.textContent = project.name || "Proyecto";
        filterProjectSelect.appendChild(option);
      });
    if (previous && state.projects.some((project) => project.id === previous)) {
      filterProjectSelect.value = previous;
      filters.projectId = previous;
    } else {
      filterProjectSelect.value = "";
      filters.projectId = "";
    }
  }

  if (filterIncomeStatusSelect) {
    const previous = filters.incomeStatus || filterIncomeStatusSelect.value;
    const workflow = getIncomePlanWorkflow();
    filterIncomeStatusSelect.innerHTML = '<option value="">Todos los estados</option>';
    workflow.forEach((status) => {
      const option = document.createElement("option");
      option.value = status;
      option.textContent = status;
      filterIncomeStatusSelect.appendChild(option);
    });
    if (previous && workflow.some((status) => status.toLowerCase() === previous.toLowerCase())) {
      filterIncomeStatusSelect.value = previous;
      filters.incomeStatus = previous;
    } else {
      filterIncomeStatusSelect.value = "";
      filters.incomeStatus = "";
    }
  }
}

function matchesText(haystack, text) {
  if (!text) return true;
  return haystack.toLowerCase().includes(text.toLowerCase());
}

function projectMatchesFilters(project) {
  if (!project) return false;
  if (filters.projectId && project.id !== filters.projectId) return false;
  if (filters.clientKey && getProjectClientKey(project) !== filters.clientKey) return false;
  if (filters.text) {
    const haystack = `${project.name || ""} ${getProjectClientName(project)} ${
      Array.isArray(project.projectTypes) ? project.projectTypes.join(" ") : project.projectTypes || ""
    }`;
    if (!matchesText(haystack, filters.text)) return false;
  }
  return true;
}

function incomePlanMatchesFilters(plan) {
  if (!plan) return false;
  if (filters.projectId && plan.projectId !== filters.projectId) return false;
  const project = state.projects.find((item) => item.id === plan.projectId);
  if (filters.clientKey && getProjectClientKey(project) !== filters.clientKey) return false;
  if (filters.incomeStatus) {
    const status = normalizeIncomePlanStatus(plan.workflowStatus || plan.status);
    if (status.toLowerCase() !== filters.incomeStatus.toLowerCase()) return false;
  }
  if (filters.text) {
    const haystack = `${plan.milestone || ""} ${plan.concept || ""} ${plan.date || ""} ${
      project?.name || ""
    } ${getProjectClientName(project)}`;
    if (!matchesText(haystack, filters.text)) return false;
  }
  return true;
}

function renderBoards() {
  renderFilterOptions();
  const filteredProjects = state.projects.filter(projectMatchesFilters);
  const filteredIncomePlans = state.incomePlans.filter(incomePlanMatchesFilters);
  renderBoard(
    projectBoard,
    PROJECT_STATUS_OPTIONS,
    (status) =>
      filteredProjects
        .filter((project) => normalizeProjectStatus(project.status) === status)
        .sort((a, b) => (a.endDate > b.endDate ? 1 : -1)),
    (project) => {
      const rawTypes = project.projectTypes;
      const types = Array.isArray(rawTypes)
        ? rawTypes.filter(Boolean).join(", ")
        : String(rawTypes || "").trim() || "-";
      const durationValue = Number(project.durationDays);
      const duration = Number.isFinite(durationValue) && durationValue > 0 ? `${durationValue} días` : "-";
      const statusIndex = getStatusIndex(PROJECT_STATUS_OPTIONS, project.status);
      const prev = statusIndex > 0;
      const next = statusIndex < PROJECT_STATUS_OPTIONS.length - 1;
      return `
        <article class="kanban-card" data-kind="project" data-id="${project.id}">
          <h4>${project.name || "Sin nombre"}</h4>
          <p class="kanban-meta"><strong>Cliente:</strong> ${getProjectClientName(project)}</p>
          <p class="kanban-meta"><strong>Tipo:</strong> ${types}</p>
          <p class="kanban-meta"><strong>Inicio:</strong> ${project.startDate || "-"}</p>
          <p class="kanban-meta"><strong>Término:</strong> ${project.endDate || "-"}</p>
          <p class="kanban-meta"><strong>Duración:</strong> ${duration}</p>
          <p class="kanban-meta"><strong>Centro costo:</strong> ${project.costCenter || "-"}</p>
          <p class="kanban-meta"><strong>Cuenta:</strong> ${project.accountCode || "-"}</p>
          <p class="kanban-meta"><strong>Final real:</strong> ${project.actualEndDate || "-"}</p>
          <p class="kanban-meta"><strong>Presupuesto:</strong> ${formatCurrency(project.budget)}</p>
          <div class="kanban-actions">
            ${prev ? `<button type="button" class="action-inline secondary" data-action="project-prev" data-id="${project.id}">←</button>` : ""}
            ${next ? `<button type="button" class="action-inline edit" data-action="project-next" data-id="${project.id}">→</button>` : ""}
          </div>
        </article>
      `;
    }
  );

  const workflow = getIncomePlanWorkflow();
  renderBoard(
    incomeBoard,
    workflow,
    (status) =>
      filteredIncomePlans
        .filter((plan) => normalizeIncomePlanStatus(plan.workflowStatus) === status)
        .sort((a, b) => (a.date > b.date ? 1 : -1)),
    (plan) => {
      const statusIndex = getStatusIndex(workflow, plan.workflowStatus);
      const prev = statusIndex > 0;
      const next = statusIndex < workflow.length - 1;
      const project = state.projects.find((item) => item.id === plan.projectId);
      const autoLabel = plan.autoGenerated ? "Auto" : "Manual";
      return `
        <article class="kanban-card" data-kind="income" data-id="${plan.id}">
          <h4>${plan.milestone || plan.concept || "Ingreso previsto"}</h4>
          <p class="kanban-meta"><strong>Fecha:</strong> ${plan.date || "-"}</p>
          <p class="kanban-meta"><strong>Proyecto:</strong> ${project?.name || "Proyecto sin nombre"}</p>
          <p class="kanban-meta"><strong>Cliente:</strong> ${getProjectClientName(project)}</p>
          <p class="kanban-meta"><strong>Cuenta:</strong> ${project?.accountCode || "-"}</p>
          <p class="kanban-meta"><strong>Concepto:</strong> ${plan.concept || "-"}</p>
          <p class="kanban-meta"><strong>Monto:</strong> ${formatCurrency(plan.amount)}</p>
          <div class="kanban-tags">
            <span class="kanban-tag">${autoLabel}</span>
          </div>
          <div class="kanban-actions">
            ${prev ? `<button type="button" class="action-inline secondary" data-action="income-prev" data-id="${plan.id}">←</button>` : ""}
            ${next ? `<button type="button" class="action-inline edit" data-action="income-next" data-id="${plan.id}">→</button>` : ""}
          </div>
        </article>
      `;
    }
  );
}

function updateProjectStatus(projectId, direction) {
  const project = state.projects.find((item) => item.id === projectId);
  if (!project) return;
  const index = getStatusIndex(PROJECT_STATUS_OPTIONS, project.status);
  const nextIndex = direction === "next" ? index + 1 : index - 1;
  if (nextIndex < 0 || nextIndex >= PROJECT_STATUS_OPTIONS.length) return;
  project.status = PROJECT_STATUS_OPTIONS[nextIndex];
  persistChanges();
}

function updateIncomePlanStatus(planId, direction) {
  const plan = state.incomePlans.find((item) => item.id === planId);
  if (!plan) return;
  const workflow = getIncomePlanWorkflow();
  const index = getStatusIndex(workflow, plan.workflowStatus);
  const nextIndex = direction === "next" ? index + 1 : index - 1;
  if (nextIndex < 0 || nextIndex >= workflow.length) return;
  plan.workflowStatus = workflow[nextIndex];
  persistChanges();
}

function persistChanges() {
  const payload = readPayload();
  payload.projects = state.projects;
  payload.incomePlans = state.incomePlans;
  payload.settings = state.settings;
  savePayload(payload);
  renderBoards();
}

projectBoard.addEventListener("click", (event) => {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const id = button.dataset.id;
  if (button.dataset.action === "project-prev") {
    updateProjectStatus(id, "prev");
  }
  if (button.dataset.action === "project-next") {
    updateProjectStatus(id, "next");
  }
});

incomeBoard.addEventListener("click", (event) => {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const id = button.dataset.id;
  if (button.dataset.action === "income-prev") {
    updateIncomePlanStatus(id, "prev");
  }
  if (button.dataset.action === "income-next") {
    updateIncomePlanStatus(id, "next");
  }
});

refreshBtn?.addEventListener("click", () => reload().then(applySettingsToUI));
filterClientSelect?.addEventListener("change", () => {
  filters.clientKey = filterClientSelect.value;
  renderBoards();
});
filterProjectSelect?.addEventListener("change", () => {
  filters.projectId = filterProjectSelect.value;
  renderBoards();
});
filterIncomeStatusSelect?.addEventListener("change", () => {
  filters.incomeStatus = filterIncomeStatusSelect.value;
  renderBoards();
});
filterTextInput?.addEventListener("input", () => {
  filters.text = filterTextInput.value.trim();
  renderBoards();
});
clearFiltersBtn?.addEventListener("click", () => {
  filters.clientKey = "";
  filters.projectId = "";
  filters.incomeStatus = "";
  filters.text = "";
  if (filterClientSelect) filterClientSelect.value = "";
  if (filterProjectSelect) filterProjectSelect.value = "";
  if (filterIncomeStatusSelect) filterIncomeStatusSelect.value = "";
  if (filterTextInput) filterTextInput.value = "";
  renderBoards();
});
saveSettingsBtn?.addEventListener("click", () => {
  const nextSettings = ensureSettings({
    incomePlanAlertDays: alertDaysInput?.value,
    incomePlanWorkflow: workflowInput?.value,
  });
  state.settings = nextSettings;
  state.incomePlans = state.incomePlans.map((plan) => ({
    ...plan,
    workflowStatus: normalizeIncomePlanStatus(plan.workflowStatus || plan.status),
  }));
  persistChanges();
  applySettingsToUI();
  renderBoards();
});

resetSettingsBtn?.addEventListener("click", () => {
  state.settings = ensureSettings({
    incomePlanAlertDays: DEFAULT_INCOME_PLAN_ALERT_DAYS,
    incomePlanWorkflow: DEFAULT_INCOME_PLAN_WORKFLOW,
  });
  state.incomePlans = state.incomePlans.map((plan) => ({
    ...plan,
    workflowStatus: normalizeIncomePlanStatus(plan.workflowStatus || plan.status),
  }));
  persistChanges();
  applySettingsToUI();
  renderBoards();
});

function applySettingsToUI() {
  if (alertDaysInput) alertDaysInput.value = String(state.settings.incomePlanAlertDays || DEFAULT_INCOME_PLAN_ALERT_DAYS);
  if (workflowInput) workflowInput.value = getIncomePlanWorkflow().join(", ");
}

  reload().then(() => {
    applySettingsToUI();
    if (filterTextInput) filterTextInput.value = filters.text || "";
  });
