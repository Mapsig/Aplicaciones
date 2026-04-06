const STORAGE_KEY = "control_gastos_proyectos_v4";

const state = {
  clients: [],
  projects: [],
  expenses: [],
  incomePlans: [],
  incomes: [],
  dashboardProjectId: "",
};

const dashboardProjectFilter = document.getElementById("dashboard-project-filter");
const calendarGrid = document.getElementById("calendar-grid");
const calendarMonthLabel = document.getElementById("calendar-month-label");
const calendarPrevBtn = document.getElementById("calendar-prev");
const calendarNextBtn = document.getElementById("calendar-next");
const calendarTodayBtn = document.getElementById("calendar-today");
const refreshCalendarBtn = document.getElementById("refresh-calendar-btn");
const calendarDayTitle = document.getElementById("calendar-day-title");
const calendarDayEvents = document.getElementById("calendar-day-events");
const calendarMonthSelect = document.getElementById("calendar-month-select");
const calendarYearSelect = document.getElementById("calendar-year-select");
const calendarMonthStrip = document.getElementById("calendar-month-strip");

let currentMonth = new Date();
currentMonth.setDate(1);
let selectedDateKey = "";
let eventsByDate = new Map();

const MONTH_LABELS = [
  "Enero",
  "Febrero",
  "Marzo",
  "Abril",
  "Mayo",
  "Junio",
  "Julio",
  "Agosto",
  "Septiembre",
  "Octubre",
  "Noviembre",
  "Diciembre",
];

const CLIENT_COLOR_PALETTE = [
  "#1f4f99",
  "#2b6cb0",
  "#3b82f6",
  "#0ea5e9",
  "#1b998b",
  "#f97316",
  "#f59e0b",
  "#fb923c",
  "#e76f51",
  "#8c5b2b",
];

const PRIORITY_CLIENT_COLORS = ["#1f4f99", "#2b6cb0", "#f97316", "#f59e0b"];

const clientColorCache = new Map();
let clientColorOverrides = new Map();

function hashString(value) {
  const text = String(value || "");
  let hash = 0;
  for (let i = 0; i < text.length; i += 1) {
    hash = (hash * 31 + text.charCodeAt(i)) >>> 0;
  }
  return hash;
}

function getClientColor(clientName) {
  const key = String(clientName || "").trim();
  if (!key) return "";
  if (clientColorOverrides.has(key)) return clientColorOverrides.get(key);
  if (clientColorCache.has(key)) return clientColorCache.get(key);
  const index = hashString(key) % CLIENT_COLOR_PALETTE.length;
  const color = CLIENT_COLOR_PALETTE[index];
  clientColorCache.set(key, color);
  return color;
}

function applyClientColorTag(chip, clientName) {
  if (!chip) return;
  const color = getClientColor(clientName);
  if (!color) return;
  chip.style.setProperty("--client-color", color);
  chip.classList.add("client-tag");
  const dot = document.createElement("span");
  dot.className = "client-dot";
  chip.prepend(dot);
}

function getClientChipDecoration(clientName) {
  const color = getClientColor(clientName);
  if (!color) return { className: "", style: "", dot: "" };
  return {
    className: " client-tag",
    style: ` style="--client-color:${color};"`,
    dot: '<span class="client-dot"></span>',
  };
}

function readLocalState() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return {};
    const parsed = JSON.parse(raw);
    return parsed && typeof parsed === "object" && !Array.isArray(parsed) ? parsed : {};
  } catch {
    return {};
  }
}

function loadState(payloadOverride) {
  const parsed =
    payloadOverride && typeof payloadOverride === "object" && !Array.isArray(payloadOverride)
      ? payloadOverride
      : readLocalState();
  state.clients = Array.isArray(parsed.clients) ? parsed.clients : [];
  state.projects = Array.isArray(parsed.projects) ? parsed.projects : [];
  state.expenses = Array.isArray(parsed.expenses) ? parsed.expenses : [];
  state.incomePlans = Array.isArray(parsed.incomePlans) ? parsed.incomePlans : [];
  state.incomes = Array.isArray(parsed.incomes) ? parsed.incomes : [];
  state.dashboardProjectId = parsed.dashboardProjectId || "";
}

function saveDashboardFilter() {
  const payload = readLocalState();
  payload.dashboardProjectId = state.dashboardProjectId;
  localStorage.setItem(STORAGE_KEY, JSON.stringify(payload));
}

function numberValue(raw) {
  const value = String(raw ?? "").trim();
  if (!value) return 0;
  const normalized = value.replace(/\s+/g, "").replace(/\./g, "").replace(",", ".");
  const parsed = Number(normalized);
  return Number.isFinite(parsed) ? parsed : 0;
}

function formatCurrency(value) {
  return new Intl.NumberFormat("es-CL", {
    style: "currency",
    currency: "CLP",
    maximumFractionDigits: 0,
  }).format(numberValue(value));
}

function formatDateKey(date) {
  const year = date.getFullYear();
  const month = String(date.getMonth() + 1).padStart(2, "0");
  const day = String(date.getDate()).padStart(2, "0");
  return `${year}-${month}-${day}`;
}

function formatMonthLabel(date) {
  return date.toLocaleDateString("es-CL", { month: "long", year: "numeric" });
}

function addDaysToIso(dateValue, daysToAdd) {
  if (!isIsoDate(dateValue)) return "";
  const date = new Date(`${dateValue}T00:00:00`);
  if (Number.isNaN(date.getTime())) return "";
  date.setDate(date.getDate() + Number(daysToAdd || 0));
  return formatDateKey(date);
}

function isIsoDate(value) {
  return /^\d{4}-\d{2}-\d{2}$/.test(String(value || "").trim());
}

function getProjectById(projectId) {
  return state.projects.find((project) => project.id === projectId);
}

function getClientById(clientId) {
  return state.clients.find((client) => client.id === clientId);
}

function getProjectClientName(projectId) {
  const project = getProjectById(projectId);
  if (!project) return "Sin cliente";
  if (project.clientId) return getClientById(project.clientId)?.businessName || project.clientName || "Sin cliente";
  return project.clientName || "Sin cliente";
}

function getClientLabel(client) {
  if (!client) return "Sin cliente";
  return client.businessName || client.name || client.commercialName || client.rut || "Sin cliente";
}

function rebuildClientColorOverrides() {
  const stats = new Map();
  const push = (name, budget) => {
    const key = String(name || "").trim() || "Sin cliente";
    if (!stats.has(key)) stats.set(key, { name: key, count: 0, budget: 0 });
    const entry = stats.get(key);
    entry.count += 1;
    entry.budget += numberValue(budget);
  };

  state.projects.forEach((project) => {
    const clientName = getProjectClientName(project.id);
    push(clientName, project.budget);
  });

  const top = [...stats.values()]
    .sort((a, b) => (b.budget === a.budget ? b.count - a.count : b.budget - a.budget))
    .slice(0, PRIORITY_CLIENT_COLORS.length);

  const overrides = new Map();
  top.forEach((entry, index) => {
    overrides.set(entry.name, PRIORITY_CLIENT_COLORS[index]);
  });
  clientColorOverrides = overrides;
  clientColorCache.clear();
}

function getDashboardProjectIds() {
  if (state.dashboardProjectId) return new Set([state.dashboardProjectId]);
  return new Set(state.projects.map((project) => project.id));
}

function getScopedIncomePlans(projectIds) {
  const inScope = state.incomePlans.filter((plan) => projectIds.has(plan.projectId));
  const autoPlans = inScope.filter((plan) => plan.autoGenerated);
  return autoPlans.length ? autoPlans : inScope;
}

function renderDashboardProjectFilter() {
  const previous = state.dashboardProjectId;
  dashboardProjectFilter.innerHTML = '<option value="">Todos los proyectos</option>';
  state.projects.forEach((project) => {
    const option = document.createElement("option");
    option.value = project.id;
    const center = project.costCenter || "CC";
    const account = project.accountCode ? ` · ${project.accountCode}` : "";
    option.textContent = `${project.name} (${center}${account})`;
    dashboardProjectFilter.appendChild(option);
  });
  if (previous && state.projects.some((project) => project.id === previous)) {
    dashboardProjectFilter.value = previous;
  } else {
    dashboardProjectFilter.value = "";
    state.dashboardProjectId = "";
  }
}

function getYearRange() {
  const years = [];
  const addYear = (dateValue) => {
    if (!isIsoDate(dateValue)) return;
    const year = Number(String(dateValue).slice(0, 4));
    if (Number.isFinite(year)) years.push(year);
  };

  state.projects.forEach((project) => {
    const termDate = isIsoDate(project.actualEndDate) ? project.actualEndDate : project.endDate;
    addYear(termDate);
    addYear(addDaysToIso(termDate, 15));
  });
  state.expenses.forEach((expense) => {
    addYear(expense.dueDate);
    addYear(expense.date);
  });
  state.incomePlans.forEach((plan) => addYear(plan.date));
  state.incomes.forEach((income) => {
    addYear(income.date);
    addYear(income.dueDate);
  });

  const currentYear = new Date().getFullYear();
  if (!years.length) {
    return { min: currentYear - 2, max: currentYear + 2 };
  }
  const min = Math.min(...years, currentYear) - 1;
  const max = Math.max(...years, currentYear) + 1;
  return { min, max };
}

function renderMonthYearSelectors() {
  if (calendarMonthSelect && !calendarMonthSelect.options.length) {
    MONTH_LABELS.forEach((label, index) => {
      const option = document.createElement("option");
      option.value = String(index);
      option.textContent = label;
      calendarMonthSelect.appendChild(option);
    });
  }

  if (calendarYearSelect) {
    const { min, max } = getYearRange();
    const currentOptions = Array.from(calendarYearSelect.options).map((option) => Number(option.value));
    if (!currentOptions.length || currentOptions[0] !== min || currentOptions[currentOptions.length - 1] !== max) {
      calendarYearSelect.innerHTML = "";
      for (let year = min; year <= max; year += 1) {
        const option = document.createElement("option");
        option.value = String(year);
        option.textContent = String(year);
        calendarYearSelect.appendChild(option);
      }
    }
  }

  if (calendarMonthSelect) calendarMonthSelect.value = String(currentMonth.getMonth());
  if (calendarYearSelect) calendarYearSelect.value = String(currentMonth.getFullYear());
}

function renderMonthStrip() {
  if (!calendarMonthStrip) return;
  const year = currentMonth.getFullYear();
  calendarMonthStrip.innerHTML = MONTH_LABELS.map((label, index) => {
    const active = index === currentMonth.getMonth();
    return `
      <button class="month-chip${active ? " active" : ""}" type="button" data-month="${index}" aria-pressed="${active}">
        ${label.slice(0, 3)}
      </button>
    `;
  }).join("");
  calendarMonthStrip.dataset.year = String(year);
}

function addEvent(date, event) {
  if (!eventsByDate.has(date)) eventsByDate.set(date, []);
  eventsByDate.get(date).push(event);
}

function buildEvents() {
  eventsByDate = new Map();
  const projectIds = getDashboardProjectIds();
  const todayKey = formatDateKey(new Date());

  state.projects
    .filter((project) => projectIds.has(project.id))
    .forEach((project) => {
      const clientName = getProjectClientName(project.id);
      const termDate = isIsoDate(project.actualEndDate) ? project.actualEndDate : project.endDate;
      if (!isIsoDate(termDate)) return;
      const plannedBilling = addDaysToIso(termDate, 10);
      const endDate = isIsoDate(project.endDate) ? project.endDate : "";
      const actualEnd = isIsoDate(project.actualEndDate) ? project.actualEndDate : "";
      const termDetail = actualEnd && endDate
        ? `Previsto ${endDate} · Real ${actualEnd}`
        : actualEnd
        ? `Real ${actualEnd}`
        : endDate
        ? `Previsto ${endDate}`
        : "";
      addEvent(termDate, {
        type: "project",
        title: `Termino: ${project.name}`,
        detail: `Cliente ${clientName}${termDetail ? ` · ${termDetail}` : ""}`,
        clientName,
      });
      if (plannedBilling) {
        const isOverdue = plannedBilling < todayKey;
        addEvent(plannedBilling, {
          type: "income-plan",
          title: `Facturación prevista: ${project.name}`,
          detail: `${clientName}`,
          amount: project.budget,
          overdue: isOverdue,
          clientName,
        });
      }
    });

  state.incomes
    .filter((income) => projectIds.has(income.projectId))
    .forEach((income) => {
      const issueDate = isIsoDate(income.date) ? income.date : "";
      const dueDate = isIsoDate(income.dueDate) ? income.dueDate : "";
      const date = issueDate || dueDate;
      if (!isIsoDate(date)) return;
      const projectName = getProjectById(income.projectId)?.name || "Proyecto";
      const clientName = getProjectClientName(income.projectId);
      const isOverdue = income.status !== "Pagado" && dueDate && dueDate < todayKey;
      addEvent(date, {
        type: "income-real",
        title: `Facturación real: ${income.concept || income.documentNumber || projectName}`,
        detail: `${projectName} · ${clientName} · ${income.status || "Pendiente"}`,
        amount: income.amount,
        overdue: false,
        clientName,
      });

      if (dueDate && dueDate !== date && income.status !== "Pagado") {
        addEvent(dueDate, {
          type: "income-due",
          title: `Vencimiento factura: ${income.concept || income.documentNumber || projectName}`,
          detail: `${projectName} · ${clientName} · ${income.status || "Pendiente"}`,
          amount: income.amount,
          overdue: isOverdue,
          clientName,
        });
      } else if (dueDate && dueDate === date && isOverdue && income.status !== "Pagado") {
        const items = eventsByDate.get(date) || [];
        items.forEach((item) => {
          if (item.type === "income-real") item.overdue = true;
        });
      }
    });

  state.expenses
    .filter((expense) => projectIds.has(expense.projectId))
    .forEach((expense) => {
      const date = isIsoDate(expense.dueDate) ? expense.dueDate : expense.date;
      if (!isIsoDate(date)) return;
      const projectName = getProjectById(expense.projectId)?.name || "Proyecto";
      const clientName = getProjectClientName(expense.projectId);
      const isOverdue = expense.status !== "Pagado" && date < todayKey;
      addEvent(date, {
        type: "expense",
        title: `Vence gasto: ${expense.description || expense.type || "Gasto"}`,
        detail: `${projectName} · ${expense.owner || "Sin responsable"}`,
        amount: expense.amount,
        overdue: isOverdue,
        clientName,
      });
    });

  eventsByDate.forEach((items) => {
    items.sort((a, b) => (a.overdue === b.overdue ? 0 : a.overdue ? -1 : 1));
  });
}

function renderDayDetails(dateKey) {
  selectedDateKey = dateKey;
  if (!calendarDayEvents || !calendarDayTitle) return;
  const date = dateKey ? new Date(`${dateKey}T00:00:00`) : null;
  calendarDayTitle.textContent = date ? date.toLocaleDateString("es-CL", { weekday: "long", day: "numeric", month: "long" }) : "Detalle del día";
  const events = eventsByDate.get(dateKey) || [];
  if (!events.length) {
    calendarDayEvents.innerHTML = '<p class="timeline-meta">Sin eventos registrados para este día.</p>';
    return;
  }
  calendarDayEvents.innerHTML = events
    .map((event) => {
      const amount = Number.isFinite(numberValue(event.amount)) && numberValue(event.amount) > 0 ? formatCurrency(event.amount) : "";
      const clientDecoration = getClientChipDecoration(event.clientName);
      const label =
        event.type === "project"
          ? "Termino"
          : event.type === "income-plan"
          ? "Facturación prevista"
          : event.type === "income-due"
          ? "Vencimiento factura"
          : event.type === "income-real"
          ? "Facturación real"
          : "Gasto";
      return `
        <article class="calendar-event-card ${event.overdue ? "event-overdue" : ""}">
          <span class="event-chip event-${event.type} has-tooltip${clientDecoration.className}"${clientDecoration.style} data-tooltip="${event.title}${amount ? ` · ${amount}` : ""}">${clientDecoration.dot}${label}</span>
          <div>
            <strong>${event.title}</strong>
            <p>${event.detail || ""}</p>
            ${amount ? `<span class="calendar-event-amount">${amount}</span>` : ""}
          </div>
        </article>
      `;
    })
    .join("");
}

function renderCalendar() {
  if (!calendarGrid || !calendarMonthLabel) return;
  buildEvents();
  calendarMonthLabel.textContent = formatMonthLabel(currentMonth);
  renderMonthYearSelectors();
  renderMonthStrip();

  const year = currentMonth.getFullYear();
  const month = currentMonth.getMonth();
  const firstOfMonth = new Date(year, month, 1);
  const startOffset = (firstOfMonth.getDay() + 6) % 7; // Monday first
  const daysInMonth = new Date(year, month + 1, 0).getDate();
  const totalCells = Math.ceil((startOffset + daysInMonth) / 7) * 7;
  const todayKey = formatDateKey(new Date());

  calendarGrid.innerHTML = "";
  const weekdays = ["Lun", "Mar", "Mié", "Jue", "Vie", "Sáb", "Dom"];
  weekdays.forEach((day) => {
    const label = document.createElement("div");
    label.className = "calendar-weekday";
    label.textContent = day;
    calendarGrid.appendChild(label);
  });

  for (let i = 0; i < totalCells; i += 1) {
    const cell = document.createElement("div");
    cell.className = "calendar-cell";
    const dayNumber = i - startOffset + 1;
    if (dayNumber < 1 || dayNumber > daysInMonth) {
      cell.classList.add("calendar-cell-muted");
      calendarGrid.appendChild(cell);
      continue;
    }
    const date = new Date(year, month, dayNumber);
    const dateKey = formatDateKey(date);
    const events = eventsByDate.get(dateKey) || [];

    if (dateKey === todayKey) cell.classList.add("calendar-cell-today");
    if (dateKey === selectedDateKey) cell.classList.add("calendar-cell-selected");

    const header = document.createElement("div");
    header.className = "calendar-date";
    header.textContent = dayNumber;
    cell.appendChild(header);

    if (events.length) {
      const list = document.createElement("div");
      list.className = "calendar-events";
      events.slice(0, 3).forEach((event) => {
        const chip = document.createElement("span");
        chip.className = `event-chip event-${event.type}${event.overdue ? " event-overdue" : ""}`;
        chip.textContent =
          event.type === "project"
            ? "Termino"
            : event.type === "income-plan"
            ? "Prevista"
            : event.type === "income-due"
            ? "Vence"
            : event.type === "income-real"
            ? "Real"
            : "Gasto";
        applyClientColorTag(chip, event.clientName);
        const tooltipText = `${event.title}${Number.isFinite(numberValue(event.amount)) && numberValue(event.amount) > 0 ? ` · ${formatCurrency(event.amount)}` : ""}`;
        chip.classList.add("has-tooltip");
        chip.dataset.tooltip = tooltipText;
        list.appendChild(chip);
      });
      if (events.length > 3) {
        const more = document.createElement("span");
        more.className = "calendar-more";
        more.textContent = `+${events.length - 3}`;
        list.appendChild(more);
      }
      cell.appendChild(list);
    }

    cell.addEventListener("click", () => {
      selectedDateKey = dateKey;
      renderCalendar();
      renderDayDetails(dateKey);
    });

    calendarGrid.appendChild(cell);
  }

  if (!selectedDateKey || !eventsByDate.has(selectedDateKey)) {
    selectedDateKey = todayKey;
  }
  renderDayDetails(selectedDateKey);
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
  rebuildClientColorOverrides();
  renderDashboardProjectFilter();
  renderCalendar();
}

dashboardProjectFilter.addEventListener("change", () => {
  state.dashboardProjectId = dashboardProjectFilter.value;
  saveDashboardFilter();
  renderCalendar();
});

if (calendarPrevBtn) {
  calendarPrevBtn.addEventListener("click", () => {
    currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() - 1, 1);
    renderCalendar();
  });
}
if (calendarNextBtn) {
  calendarNextBtn.addEventListener("click", () => {
    currentMonth = new Date(currentMonth.getFullYear(), currentMonth.getMonth() + 1, 1);
    renderCalendar();
  });
}
if (calendarTodayBtn) {
  calendarTodayBtn.addEventListener("click", () => {
    currentMonth = new Date();
    currentMonth.setDate(1);
    renderCalendar();
  });
}
if (calendarMonthSelect) {
  calendarMonthSelect.addEventListener("change", () => {
    const monthIndex = Number(calendarMonthSelect.value);
    const yearValue = Number(calendarYearSelect?.value || currentMonth.getFullYear());
    if (!Number.isFinite(monthIndex) || monthIndex < 0 || monthIndex > 11) return;
    currentMonth = new Date(yearValue, monthIndex, 1);
    renderCalendar();
  });
}
if (calendarYearSelect) {
  calendarYearSelect.addEventListener("change", () => {
    const yearValue = Number(calendarYearSelect.value);
    const monthIndex = Number(calendarMonthSelect?.value || currentMonth.getMonth());
    if (!Number.isFinite(yearValue)) return;
    currentMonth = new Date(yearValue, monthIndex, 1);
    renderCalendar();
  });
}
if (calendarMonthStrip) {
  calendarMonthStrip.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-month]");
    if (!button) return;
    const monthIndex = Number(button.dataset.month);
    if (!Number.isFinite(monthIndex)) return;
    currentMonth = new Date(currentMonth.getFullYear(), monthIndex, 1);
    renderCalendar();
  });
}
if (refreshCalendarBtn) {
  refreshCalendarBtn.addEventListener("click", reloadData);
}

window.addEventListener("storage", (event) => {
  if (event.key === STORAGE_KEY) reloadData();
});

loadState();
renderDashboardProjectFilter();
renderCalendar();
reloadData();
