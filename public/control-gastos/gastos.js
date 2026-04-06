const STORAGE_KEY = "control_gastos_proyectos_v4";
const DEFAULT_CATEGORIES = ["RRHH", "Equipamientos", "Arriendos", "Alimentacion", "Otros"];
const EXPENSE_IMPUTATION_PROJECT = "PROJECT_ACCOUNT";
const EXPENSE_IMPUTATION_CLIENT = "CLIENT_COST_CENTER";

const state = {
  storagePayload: null,
  clients: [],
  projects: [],
  expenses: [],
  categories: [...DEFAULT_CATEGORIES],
  subcategoriesByCategory: {},
  filters: {
    projectId: "",
    category: "",
    status: "",
    imputationType: "",
    from: "",
    to: "",
    text: "",
  },
};

const projectFilter = document.getElementById("page-filter-project");
const categoryFilter = document.getElementById("page-filter-category");
const statusFilter = document.getElementById("page-filter-status");
const imputationFilter = document.getElementById("page-filter-imputation");
const fromFilter = document.getElementById("page-filter-date-from");
const toFilter = document.getElementById("page-filter-date-to");
const textFilter = document.getElementById("page-filter-text");
const clearFiltersBtn = document.getElementById("page-clear-filters-btn");
const refreshBtn = document.getElementById("refresh-expenses-page-btn");
const summaryCards = document.getElementById("page-summary-cards");
const totalText = document.getElementById("page-total");
const tableBody = document.querySelector("#all-expenses-page-table tbody");

const editModal = document.getElementById("page-expense-edit-modal");
const editForm = document.getElementById("page-expense-edit-form");
const closeEditModalBtn = document.getElementById("page-close-edit-modal-btn");
const editExpenseId = document.getElementById("page-edit-expense-id");
const editDate = document.getElementById("page-edit-date");
const editDueDate = document.getElementById("page-edit-due-date");
const editProject = document.getElementById("page-edit-project");
const editProjectField = document.getElementById("page-edit-project-field");
const editClient = document.getElementById("page-edit-client");
const editClientField = document.getElementById("page-edit-client-field");
const editImputationType = document.getElementById("page-edit-imputation-type");
const editImputationTarget = document.getElementById("page-edit-imputation-target");
const editType = document.getElementById("page-edit-type");
const editCategory = document.getElementById("page-edit-category");
const editSubcategory = document.getElementById("page-edit-subcategory");
const editDescription = document.getElementById("page-edit-description");
const editOwner = document.getElementById("page-edit-owner");
const editStatus = document.getElementById("page-edit-status");
const editPaymentDate = document.getElementById("page-edit-payment-date");
const editAmount = document.getElementById("page-edit-amount");
const editSubcategoryList = document.getElementById("page-edit-subcategory-list");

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

function formatCurrency(value) {
  return new Intl.NumberFormat("es-CL", {
    style: "currency",
    currency: "CLP",
    maximumFractionDigits: 0,
  }).format(numberValue(value));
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

function getTodayISO() {
  return new Date().toISOString().slice(0, 10);
}

function uniqueSorted(items) {
  return [...new Set(items.filter(Boolean).map((item) => String(item).trim()).filter(Boolean))].sort((a, b) =>
    a.localeCompare(b, "es", { sensitivity: "base" })
  );
}

function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/\"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

function openModal(modal) {
  if (!modal || typeof modal.showModal !== "function") return;
  modal.showModal();
}

function closeModal(modal) {
  if (!modal || !modal.open) return;
  modal.close();
}

function getProjectName(projectId) {
  return state.projects.find((project) => project.id === projectId)?.name || "N/A";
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

function getClientById(clientId) {
  return state.clients.find((client) => client.id === clientId);
}

function getClientName(clientId) {
  return getClientById(clientId)?.businessName || "Sin cliente";
}

function getClientCostCenter(clientId) {
  return normalizeCostCenterCode(getClientById(clientId)?.costCenter);
}

function getExpenseProjectLabel(expense) {
  if (!expense) return "N/A";
  const project = getProjectById(expense.projectId);
  if (project?.name) return project.name;
  const clientName = expense.clientId ? getClientName(expense.clientId) : "";
  return clientName ? `Cliente: ${clientName}` : "N/A";
}

function normalizeCostCenterCode(value) {
  const match = String(value || "")
    .trim()
    .toUpperCase()
    .match(/^CC-(\d{1,})$/);
  if (!match) return "N/A";
  const index = Number(match[1]);
  if (!Number.isFinite(index) || index <= 0) return "N/A";
  return `CC-${String(index).padStart(3, "0")}`;
}

function normalizeProjectAccountCode(value, clientCostCenter) {
  const center = normalizeCostCenterCode(clientCostCenter);
  if (center === "N/A") return "N/A";
  const match = String(value || "")
    .trim()
    .toUpperCase()
    .match(/^(CC-\d{3})-(\d{1,})$/);
  if (!match) return "N/A";
  if (normalizeCostCenterCode(match[1]) !== center) return "N/A";
  const index = Number(match[2]);
  if (!Number.isFinite(index) || index <= 0) return "N/A";
  return `${center}-${String(index).padStart(3, "0")}`;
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

function getExpenseImputationInfo(expense) {
  const project = getProjectById(expense?.projectId);
  const projectClientId = project?.clientId || "";
  const clientId = expense?.clientId || projectClientId || "";
  const centerCode = getClientCostCenter(clientId) || normalizeCostCenterCode(project?.costCenter);
  const accountCode = normalizeProjectAccountCode(project?.accountCode, centerCode);
  const type = normalizeExpenseImputationType(expense?.imputationType);
  if (type === EXPENSE_IMPUTATION_CLIENT) {
    return {
      type,
      label: "Centro cliente",
      displayCode: centerCode,
      searchText: `centro cliente ${centerCode} ${clientId ? getClientName(clientId) : ""}`.toLowerCase(),
      clientId,
    };
  }
  return {
    type,
    label: "Cuenta proyecto",
    displayCode: accountCode,
    searchText: `cuenta proyecto ${centerCode} ${accountCode} ${clientId ? getClientName(clientId) : ""}`.toLowerCase(),
    clientId,
  };
}

function ensureExpenseFields() {
  state.expenses.forEach((expense) => {
    expense.imputationType = normalizeExpenseImputationType(expense.imputationType);
    if (!expense.clientId && expense.projectId) {
      const project = getProjectById(expense.projectId);
      if (project?.clientId) expense.clientId = project.clientId;
    }
  });
}

function getExpenseById(expenseId) {
  return state.expenses.find((expense) => expense.id === expenseId);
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
    state.storagePayload = parsed;
    state.clients = Array.isArray(parsed.clients) ? parsed.clients : [];
    state.projects = Array.isArray(parsed.projects) ? parsed.projects : [];
    state.expenses = Array.isArray(parsed.expenses) ? parsed.expenses : [];
    ensureExpenseFields();

    const parsedCategories = Array.isArray(parsed.categories) ? parsed.categories : [];
    const usedCategories = state.expenses.map((expense) => String(expense.category || "").trim()).filter(Boolean);
    state.categories = uniqueSorted([...DEFAULT_CATEGORIES, ...parsedCategories, ...usedCategories]);

    state.subcategoriesByCategory =
      parsed.subcategoriesByCategory && typeof parsed.subcategoriesByCategory === "object"
        ? parsed.subcategoriesByCategory
        : {};
    return;
  }

  state.storagePayload = {};
  state.clients = [];
  state.projects = [];
  state.expenses = [];
  state.categories = [...DEFAULT_CATEGORIES];
  state.subcategoriesByCategory = {};
}

function persistState() {
  const payload = state.storagePayload && typeof state.storagePayload === "object" ? { ...state.storagePayload } : {};
  payload.expenses = state.expenses;
  payload.subcategoriesByCategory = state.subcategoriesByCategory;
  if (window.controlGastosDb?.saveState) {
    window.controlGastosDb.saveState(payload);
  } else {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
  }
  state.storagePayload = payload;
}

function renderFilters() {
  const previousProject = state.filters.projectId;
  const previousCategory = state.filters.category;

  projectFilter.innerHTML = '<option value="">Todos los proyectos</option>';
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = `${project.name} (${project.costCenter || "CC"})`;
    projectFilter.appendChild(option);
  });

  categoryFilter.innerHTML = '<option value="">Todas las categorias</option>';
  state.categories.forEach((category) => {
    const option = document.createElement("option");
    option.value = category;
    option.textContent = category;
    categoryFilter.appendChild(option);
  });

  projectFilter.value = state.projects.some((project) => project.id === previousProject) ? previousProject : "";
  categoryFilter.value = state.categories.includes(previousCategory) ? previousCategory : "";
  statusFilter.value = state.filters.status;
  imputationFilter.value =
    [EXPENSE_IMPUTATION_PROJECT, EXPENSE_IMPUTATION_CLIENT].includes(state.filters.imputationType)
      ? state.filters.imputationType
      : "";
  fromFilter.value = state.filters.from;
  toFilter.value = state.filters.to;
  textFilter.value = state.filters.text;
}

function filterExpense(expense) {
  const status = getExpenseDisplayStatus(expense);
  if (state.filters.projectId && expense.projectId !== state.filters.projectId) return false;
  if (state.filters.category && expense.category !== state.filters.category) return false;
  if (state.filters.status && status !== state.filters.status) return false;
  if (state.filters.imputationType && normalizeExpenseImputationType(expense.imputationType) !== state.filters.imputationType) return false;
  if (state.filters.from && expense.date < state.filters.from) return false;
  if (state.filters.to && expense.date > state.filters.to) return false;
  if (state.filters.text) {
    const haystack = `${expense.description || ""} ${expense.owner || ""} ${expense.subcategory || ""} ${
      expense.type || ""
    } ${status} ${getExpenseProjectLabel(expense)} ${expense.category || ""} ${getExpenseImputationInfo(expense).searchText}`.toLowerCase();
    if (!haystack.includes(state.filters.text.toLowerCase())) return false;
  }
  return true;
}

function renderSummary(filteredExpenses) {
  const totalAmount = filteredExpenses.reduce((sum, expense) => sum + numberValue(expense.amount), 0);
  const paidAmount = filteredExpenses
    .filter((expense) => getExpenseDisplayStatus(expense) === "Pagado")
    .reduce((sum, expense) => sum + numberValue(expense.amount), 0);
  const pendingOrOverdueAmount = totalAmount - paidAmount;

  summaryCards.innerHTML = `
    <article class="card">
      <h3>Registros Filtrados</h3>
      <p>${filteredExpenses.length}</p>
    </article>
    <article class="card">
      <h3>Total Gastos</h3>
      <p>${formatCurrency(totalAmount)}</p>
    </article>
    <article class="card">
      <h3>Pendiente + Vencido</h3>
      <p>${formatCurrency(pendingOrOverdueAmount)}</p>
    </article>
  `;
}

function getCompactDetail(expense) {
  const imputation = getExpenseImputationInfo(expense);
  const parts = [
    `${expense.category || "-"}${expense.subcategory ? `/${expense.subcategory}` : ""}`,
    expense.type || "Otro",
    expense.description || "Sin descripcion",
    `Resp: ${expense.owner || "-"}`,
    `Imputa: ${imputation.label} (${imputation.displayCode})`,
    `Vence: ${expense.dueDate || "-"}`,
    `Pago: ${expense.paymentDate || "-"}`,
  ];
  return parts.join(" · ");
}

function renderTable(filteredExpenses) {
  totalText.textContent = `Registros: ${filteredExpenses.length} · Total: ${formatCurrency(
    filteredExpenses.reduce((sum, expense) => sum + numberValue(expense.amount), 0)
  )}`;

  if (!filteredExpenses.length) {
    tableBody.innerHTML = '<tr><td colspan="6" class="table-empty">No hay gastos para los filtros seleccionados.</td></tr>';
    return;
  }

  tableBody.innerHTML = filteredExpenses
    .map((expense) => {
      const status = getExpenseDisplayStatus(expense);
      const detail = getCompactDetail(expense);
      return `
        <tr>
          <td>${escapeHtml(expense.date || "-")}</td>
          <td>${escapeHtml(getExpenseProjectLabel(expense))}</td>
          <td class="compact-detail" title="${escapeHtml(detail)}">${escapeHtml(detail)}</td>
          <td><span class="status-pill ${getExpenseStatusClass(status)}">${escapeHtml(status)}</span></td>
          <td>${formatCurrency(expense.amount)}</td>
          <td>
            <button class="action-inline edit" type="button" data-action="edit-expense" data-id="${escapeHtml(expense.id)}">Editar</button>
          </td>
        </tr>
      `;
    })
    .join("");
}

function getSubcategoriesForCategory(category) {
  const configured = Array.isArray(state.subcategoriesByCategory?.[category]) ? state.subcategoriesByCategory[category] : [];
  const used = state.expenses
    .filter((expense) => expense.category === category)
    .map((expense) => String(expense.subcategory || "").trim())
    .filter(Boolean);
  return uniqueSorted([...configured, ...used]);
}

function renderDatalistOptions(element, values) {
  element.innerHTML = "";
  values.forEach((value) => {
    const option = document.createElement("option");
    option.value = value;
    element.appendChild(option);
  });
}

function renderEditFormOptions() {
  const previousProject = editProject.value;
  const previousClient = editClient?.value || "";
  const previousCategory = editCategory.value;

  editProject.innerHTML = "";
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    option.textContent = `${project.name} (${project.costCenter || "CC"})`;
    editProject.appendChild(option);
  });

  if (editClient) {
    editClient.innerHTML = "";
    const placeholder = document.createElement("option");
    placeholder.value = "";
    placeholder.textContent = state.clients.length ? "Selecciona cliente" : "Sin clientes disponibles";
    editClient.appendChild(placeholder);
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
      const center = normalizeCostCenterCode(client.costCenter) || "CC-N/A";
      option.textContent = `${client.businessName} (${center})`;
      editClient.appendChild(option);
    });
    if (previousClient && clientList.some((client) => client.id === previousClient)) {
      editClient.value = previousClient;
    }
  }

  editCategory.innerHTML = "";
  state.categories.forEach((category) => {
    const option = document.createElement("option");
    option.value = category;
    option.textContent = category;
    editCategory.appendChild(option);
  });

  if (previousProject && state.projects.some((project) => project.id === previousProject)) {
    editProject.value = previousProject;
  }
  if (previousCategory && state.categories.includes(previousCategory)) {
    editCategory.value = previousCategory;
  }

  renderEditSubcategorySuggestions();
}

function renderEditSubcategorySuggestions() {
  const category = editCategory.value || state.categories[0] || "";
  const values = getSubcategoriesForCategory(category);
  renderDatalistOptions(editSubcategoryList, values);
}

function syncEditImputationTarget() {
  const type = normalizeExpenseImputationType(editImputationType.value);
  const showClient = type === EXPENSE_IMPUTATION_CLIENT;
  if (editProjectField) {
    editProjectField.hidden = showClient;
    editProjectField.setAttribute("aria-hidden", showClient ? "true" : "false");
  }
  if (editClientField) {
    editClientField.hidden = !showClient;
    editClientField.setAttribute("aria-hidden", showClient ? "false" : "true");
  }
  if (editProject) editProject.required = !showClient;
  if (editClient) editClient.required = showClient;
  const projectId = editProject.value;
  if (showClient && editClient && !editClient.value) {
    const project = getProjectById(projectId);
    if (project?.clientId) editClient.value = project.clientId;
  }
  const info = getExpenseImputationInfo({
    projectId,
    clientId: editClient?.value || "",
    imputationType: editImputationType.value,
  });
  editImputationTarget.value = `${info.label}: ${info.displayCode}`;
}

function syncEditPaymentField() {
  const isPaid = editStatus.value === "Pagado";
  if (isPaid) {
    editPaymentDate.disabled = false;
    if (!editPaymentDate.value) editPaymentDate.value = getTodayISO();
  } else {
    editPaymentDate.value = "";
    editPaymentDate.disabled = true;
  }
}

function openEditExpenseModal(expenseId) {
  const expense = getExpenseById(expenseId);
  if (!expense) return;

  renderEditFormOptions();

  editExpenseId.value = expense.id;
  editDate.value = expense.date || "";
  editDueDate.value = expense.dueDate || expense.date || "";
  editProject.value = expense.projectId || "";
  editImputationType.value = normalizeExpenseImputationType(expense.imputationType);
  if (editClient) {
    const project = getProjectById(expense.projectId);
    editClient.value = expense.clientId || project?.clientId || "";
  }
  syncEditImputationTarget();
  editType.value = expense.type || "Otro";
  if (!state.categories.includes(expense.category)) {
    state.categories = uniqueSorted([...state.categories, expense.category]);
    renderEditFormOptions();
  }
  editCategory.value = expense.category || state.categories[0] || "";
  renderEditSubcategorySuggestions();
  editSubcategory.value = expense.subcategory || "";
  editDescription.value = expense.description || "";
  editOwner.value = expense.owner || "";
  syncEditImputationTarget();
  editStatus.value = ["Pendiente", "Pagado"].includes(expense.status || "") ? expense.status : "Pendiente";
  editPaymentDate.value = expense.paymentDate || "";
  editAmount.value = formatClpValue(expense.amount);

  syncEditPaymentField();
  openModal(editModal);
}

function saveEditedExpense() {
  const expense = getExpenseById(editExpenseId.value);
  if (!expense) return;

  const date = editDate.value;
  const dueDate = editDueDate.value;
  const projectId = editProject.value;
  const imputationType = normalizeExpenseImputationType(editImputationType.value);
  const requiresProject = imputationType === EXPENSE_IMPUTATION_PROJECT;
  const resolvedProject = projectId ? getProjectById(projectId) : null;
  const fallbackClientId = resolvedProject?.clientId || "";
  const clientId = imputationType === EXPENSE_IMPUTATION_CLIENT ? editClient?.value || fallbackClientId : fallbackClientId;
  const type = editType.value;
  const category = editCategory.value;
  const subcategory = editSubcategory.value.trim();
  const description = editDescription.value.trim();
  const owner = editOwner.value.trim();
  const status = editStatus.value;
  const amount = numberValue(editAmount.value);
  const paymentDate = status === "Pagado" ? editPaymentDate.value || getTodayISO() : "";

  if (!date || !dueDate || dueDate < date || !category || !description || amount <= 0) {
    alert("Completa los campos obligatorios. El vencimiento debe ser mayor o igual a la fecha.");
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

  expense.date = date;
  expense.dueDate = dueDate;
  expense.projectId = projectId || "";
  expense.clientId = clientId;
  expense.imputationType = imputationType;
  expense.type = ["Factura", "Sueldo", "Otro"].includes(type) ? type : "Otro";
  expense.category = category;
  expense.subcategory = subcategory;
  expense.description = description;
  expense.owner = owner;
  expense.status = status === "Pagado" ? "Pagado" : "Pendiente";
  expense.paymentDate = paymentDate;
  expense.amount = amount;

  if (!state.categories.includes(category)) {
    state.categories = uniqueSorted([...state.categories, category]);
  }
  if (!Array.isArray(state.subcategoriesByCategory[category])) {
    state.subcategoriesByCategory[category] = [];
  }
  if (subcategory && !state.subcategoriesByCategory[category].some((item) => item.toLowerCase() === subcategory.toLowerCase())) {
    state.subcategoriesByCategory[category].push(subcategory);
    state.subcategoriesByCategory[category] = uniqueSorted(state.subcategoriesByCategory[category]);
  }

  persistState();
  renderAll();
  closeModal(editModal);
}

function handleTableActionClick(event) {
  const button = event.target.closest("button[data-action]");
  if (!button) return;
  const action = button.dataset.action;
  const expenseId = button.dataset.id;
  if (action === "edit-expense") {
    openEditExpenseModal(expenseId);
  }
}

function renderAll() {
  renderFilters();
  const filtered = state.expenses.filter(filterExpense).sort((a, b) => (a.date < b.date ? 1 : -1));
  renderSummary(filtered);
  renderTable(filtered);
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

bindClpInputs();

projectFilter.addEventListener("change", () => {
  state.filters.projectId = projectFilter.value;
  renderAll();
});

categoryFilter.addEventListener("change", () => {
  state.filters.category = categoryFilter.value;
  renderAll();
});

statusFilter.addEventListener("change", () => {
  state.filters.status = statusFilter.value;
  renderAll();
});

imputationFilter.addEventListener("change", () => {
  state.filters.imputationType = imputationFilter.value;
  renderAll();
});

fromFilter.addEventListener("change", () => {
  state.filters.from = fromFilter.value;
  renderAll();
});

toFilter.addEventListener("change", () => {
  state.filters.to = toFilter.value;
  renderAll();
});

textFilter.addEventListener("input", () => {
  state.filters.text = textFilter.value.trim();
  renderAll();
});

clearFiltersBtn.addEventListener("click", () => {
  state.filters = { projectId: "", category: "", status: "", imputationType: "", from: "", to: "", text: "" };
  renderAll();
});

refreshBtn.addEventListener("click", reloadData);

tableBody.addEventListener("click", handleTableActionClick);

editCategory.addEventListener("change", renderEditSubcategorySuggestions);
editProject.addEventListener("change", syncEditImputationTarget);
editImputationType.addEventListener("change", syncEditImputationTarget);
if (editClient) {
  editClient.addEventListener("change", () => {
    const clientId = editClient.value;
    if (clientId) {
      const latestProject = getClientLatestProject(clientId);
      if (latestProject) editProject.value = latestProject.id;
    }
    syncEditImputationTarget();
  });
}
editStatus.addEventListener("change", syncEditPaymentField);
closeEditModalBtn.addEventListener("click", () => closeModal(editModal));
editForm.addEventListener("submit", (event) => {
  event.preventDefault();
  saveEditedExpense();
});

window.addEventListener("storage", (event) => {
  if (event.key === STORAGE_KEY) reloadData();
});

reloadData();
