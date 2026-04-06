(() => {
  const API_POLICY = './api/policy.php';
  const API_INDEX = './api/index.php';
  const API_EXPORT = './api/export.php';

  const state = {
    policy: null,
    canCreateView: false,
    canCreateEdit: false,
    canHistoryView: false,
    history: [],
  };

  const els = {
    permissionWarning: document.getElementById('permission-warning'),
    flash: document.getElementById('flash'),
    createSection: document.getElementById('create-section'),
    historySection: document.getElementById('history-section'),
    detailSection: document.getElementById('detail-section'),
    detailTitleId: document.getElementById('detail-title-id'),
    detailSubtitle: document.getElementById('detail-subtitle'),
    detailBody: document.getElementById('detail-body'),
    requestForm: document.getElementById('request-form'),
    itemsBody: document.getElementById('items-body'),
    itemTemplate: document.getElementById('item-row-template'),
    historyBody: document.getElementById('history-body'),
    historyLimit: document.getElementById('history-limit'),
    btnAddRow: document.getElementById('btn-add-row'),
    btnSubmit: document.getElementById('btn-submit'),
    btnRefresh: document.getElementById('btn-refresh'),
    btnLoadHistory: document.getElementById('btn-load-history'),
  };

  function showBox(el, message, tone = 'warning') {
    if (!el) return;
    el.textContent = message;
    el.classList.remove('hidden', 'success', 'error', 'warning');
    el.classList.add(tone);
  }

  function hideBox(el) {
    if (!el) return;
    el.textContent = '';
    el.classList.remove('success', 'error', 'warning');
    el.classList.add('hidden');
  }

  function setFlash(message, tone = 'success') {
    showBox(els.flash, message, tone);
  }

  function normalizeUpper(value) {
    return String(value || '').toUpperCase().trim();
  }

  function scopeCan(scopeKey, ability = 'view') {
    const policy = state.policy;
    if (!policy || typeof policy !== 'object') return false;

    const abilityKey = ability === 'edit' ? 'can_edit' : 'can_view';
    const scopes = policy.scopes && typeof policy.scopes === 'object' ? policy.scopes : {};
    const scope = scopes[scopeKey] || scopes.module || null;
    if (!scope || typeof scope !== 'object') {
      return Boolean(policy.module_access);
    }

    return Boolean(scope[abilityKey]);
  }

  function applyPolicy(policy) {
    state.policy = policy;

    state.canCreateView = scopeCan('create', 'view') || scopeCan('create', 'edit');
    state.canCreateEdit = scopeCan('create', 'edit');
    state.canHistoryView = scopeCan('history', 'view') || scopeCan('history', 'edit');

    if (!policy.module_access || (!state.canCreateView && !state.canHistoryView)) {
      showBox(
        els.permissionWarning,
        'Tu usuario no tiene permisos para usar este modulo. Solicita acceso al administrador.',
        'warning'
      );
      els.createSection.classList.add('hidden');
      els.historySection.classList.add('hidden');
      els.detailSection.classList.add('hidden');
      return;
    }

    hideBox(els.permissionWarning);

    if (!state.canCreateView) {
      els.createSection.classList.add('hidden');
    }
    if (!state.canHistoryView) {
      els.historySection.classList.add('hidden');
      els.detailSection.classList.add('hidden');
    }

    if (state.canCreateView && !state.canCreateEdit) {
      setFlash('Tu perfil puede ver el formulario, pero no guardar nuevas solicitudes.', 'warning');
      els.btnSubmit.disabled = true;
    } else {
      els.btnSubmit.disabled = false;
    }
  }

  function addItemRow(values = {}) {
    if (!els.itemTemplate || !els.itemsBody) return;

    const row = els.itemTemplate.content.firstElementChild.cloneNode(true);
    const removeBtn = row.querySelector('[data-action="remove"]');
    if (removeBtn) {
      removeBtn.addEventListener('click', () => {
        row.remove();
        if (els.itemsBody.children.length === 0) {
          addItemRow();
        }
      });
    }

    row.querySelectorAll('input').forEach((input) => {
      const field = input.getAttribute('data-field');
      if (field && Object.prototype.hasOwnProperty.call(values, field)) {
        input.value = values[field] ?? '';
      }

      if (input.classList.contains('uppercase')) {
        input.addEventListener('blur', () => {
          input.value = normalizeUpper(input.value);
        });
      }
    });

    els.itemsBody.appendChild(row);
  }

  function resetForm() {
    if (!els.requestForm) return;

    els.requestForm.reset();
    els.requestForm.elements.client_name.value = 'ON*NET FIBRA';
    els.requestForm.elements.contractor_name.value = 'ZENER';
    els.requestForm.elements.default_color.value = 'AZUL';
    els.requestForm.elements.default_observation.value = 'C/PERFORACION';
    els.itemsBody.innerHTML = '';
    addItemRow();
  }

  function collectFormPayload() {
    if (!els.requestForm) return null;

    const form = els.requestForm;
    const payload = {
      order_number: normalizeUpper(form.elements.order_number.value),
      request_period: normalizeUpper(form.elements.request_period.value),
      client_name: normalizeUpper(form.elements.client_name.value),
      contractor_name: normalizeUpper(form.elements.contractor_name.value),
      manufacturer_name: normalizeUpper(form.elements.manufacturer_name.value),
      default_color: normalizeUpper(form.elements.default_color.value || 'AZUL'),
      default_observation: normalizeUpper(form.elements.default_observation.value),
      source_sheet: normalizeUpper(form.elements.source_sheet.value),
      items: [],
    };

    const rows = Array.from(els.itemsBody.querySelectorAll('tr'));
    rows.forEach((row) => {
      const read = (field) => {
        const input = row.querySelector(`input[data-field="${field}"]`);
        return input ? input.value : '';
      };

      const item = {
        line_1: normalizeUpper(read('line_1')),
        line_2: normalizeUpper(read('line_2')),
        line_3: normalizeUpper(read('line_3')),
        quantity: Number.parseInt(read('quantity'), 10) || 0,
        color: normalizeUpper(read('color')),
        observation: normalizeUpper(read('observation')),
      };

      if (
        item.line_1 !== '' ||
        item.line_2 !== '' ||
        item.line_3 !== '' ||
        item.quantity > 0 ||
        item.color !== '' ||
        item.observation !== ''
      ) {
        payload.items.push(item);
      }
    });

    return payload;
  }

  function validatePayload(payload) {
    const errors = [];
    if (!payload.order_number) errors.push('Debes ingresar Nº Orden de Ejecución.');
    if (!payload.request_period) errors.push('Debes ingresar Fecha/Período.');
    if (!payload.client_name) errors.push('Debes ingresar Cliente.');
    if (!payload.contractor_name) errors.push('Debes ingresar Contratista.');
    if (!Array.isArray(payload.items) || payload.items.length === 0) {
      errors.push('Debes agregar al menos una línea.');
      return errors;
    }

    payload.items.forEach((item, idx) => {
      const row = idx + 1;
      if (!item.line_1) errors.push(`Fila ${row}: LINEA 1 es obligatoria.`);
      if (!item.line_2) errors.push(`Fila ${row}: LINEA 2 es obligatoria.`);
      if (!Number.isInteger(item.quantity) || item.quantity <= 0) {
        errors.push(`Fila ${row}: cantidad debe ser mayor a 0.`);
      }
    });

    return errors;
  }

  async function apiFetch(url, options = {}) {
    const response = await fetch(url, {
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/json',
        ...(options.headers || {}),
      },
      ...options,
    });

    const payload = await response.json().catch(() => ({ ok: false, error: 'Respuesta invalida del servidor.' }));
    if (!response.ok || !payload.ok) {
      const msg = payload.error || `Error HTTP ${response.status}`;
      const details = Array.isArray(payload.errors) ? payload.errors.join(' ') : '';
      const fullMessage = details ? `${msg} ${details}` : msg;
      throw new Error(fullMessage);
    }

    return payload;
  }

  function formatDate(value) {
    const safe = String(value || '').trim();
    if (!safe) return '-';

    const d = new Date(safe.replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return safe;
    return d.toLocaleString('es-CL', {
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  function renderHistory() {
    if (!els.historyBody) return;

    els.historyBody.innerHTML = '';
    if (!Array.isArray(state.history) || state.history.length === 0) {
      const tr = document.createElement('tr');
      tr.innerHTML = '<td colspan="9">Sin solicitudes registradas.</td>';
      els.historyBody.appendChild(tr);
      return;
    }

    state.history.forEach((row) => {
      const tr = document.createElement('tr');
      const createdBy = row.created_by_name || row.created_by_email || '-';
      tr.innerHTML = `
        <td>${row.id}</td>
        <td><span class="badge">${row.order_number || '-'}</span></td>
        <td>${row.request_period || '-'}</td>
        <td>${row.client_name || '-'}</td>
        <td>${row.line_count || 0}</td>
        <td>${row.label_total || 0}</td>
        <td>${createdBy}</td>
        <td>${formatDate(row.created_at)}</td>
        <td class="cell-actions">
          <button type="button" class="btn secondary" data-action="view" data-id="${row.id}">Ver</button>
          <button type="button" class="btn primary" data-action="excel" data-id="${row.id}">Excel</button>
        </td>
      `;
      const viewBtn = tr.querySelector('button[data-action="view"][data-id]');
      if (viewBtn) {
        viewBtn.addEventListener('click', () => {
          const id = Number.parseInt(viewBtn.getAttribute('data-id') || '0', 10);
          if (id > 0) {
            void loadDetail(id);
          }
        });
      }
      const exportBtn = tr.querySelector('button[data-action="excel"][data-id]');
      if (exportBtn) {
        exportBtn.addEventListener('click', () => {
          const id = Number.parseInt(exportBtn.getAttribute('data-id') || '0', 10);
          if (id > 0) {
            window.open(`${API_EXPORT}?request_id=${encodeURIComponent(String(id))}`, '_blank', 'noopener');
          }
        });
      }
      els.historyBody.appendChild(tr);
    });
  }

  async function loadHistory() {
    if (!state.canHistoryView) return;

    try {
      const limit = Number.parseInt(els.historyLimit.value, 10) || 80;
      const data = await apiFetch(`${API_INDEX}?limit=${encodeURIComponent(String(limit))}`, { method: 'GET' });
      state.history = Array.isArray(data.requests) ? data.requests : [];
      renderHistory();
    } catch (error) {
      setFlash(error.message || 'No se pudo cargar historial.', 'error');
    }
  }

  async function loadDetail(requestId) {
    try {
      const data = await apiFetch(`${API_INDEX}?request_id=${encodeURIComponent(String(requestId))}`, { method: 'GET' });
      const request = data.request || {};
      const items = Array.isArray(data.items) ? data.items : [];

      els.detailTitleId.textContent = `#${request.id || requestId}`;
      els.detailSubtitle.textContent = [
        request.order_number || '-',
        request.request_period || '-',
        `Cliente: ${request.client_name || '-'}`,
      ].join(' | ');

      els.detailBody.innerHTML = '';
      if (items.length === 0) {
        const tr = document.createElement('tr');
        tr.innerHTML = '<td colspan="7">Esta solicitud no tiene líneas cargadas.</td>';
        els.detailBody.appendChild(tr);
      } else {
        items.forEach((item, idx) => {
          const tr = document.createElement('tr');
          tr.innerHTML = `
            <td>${idx + 1}</td>
            <td>${item.line_1 || ''}</td>
            <td>${item.line_2 || ''}</td>
            <td>${item.line_3 || ''}</td>
            <td>${item.quantity || 0}</td>
            <td>${item.color || ''}</td>
            <td>${item.observation || ''}</td>
          `;
          els.detailBody.appendChild(tr);
        });
      }

      els.detailSection.classList.remove('hidden');
      els.detailSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (error) {
      setFlash(error.message || 'No se pudo cargar detalle.', 'error');
    }
  }

  async function submitRequest(event) {
    event.preventDefault();
    hideBox(els.flash);

    if (!state.canCreateEdit) {
      setFlash('Tu perfil no tiene permiso para guardar solicitudes.', 'warning');
      return;
    }

    const payload = collectFormPayload();
    const errors = validatePayload(payload);
    if (errors.length > 0) {
      setFlash(errors.join(' '), 'error');
      return;
    }

    els.btnSubmit.disabled = true;
    try {
      const data = await apiFetch(API_INDEX, {
        method: 'POST',
        body: JSON.stringify(payload),
      });

      setFlash(
        `${data.message || 'Solicitud guardada.'} ID #${data.request_id} | Líneas: ${data.line_count || 0}`,
        'success'
      );
      resetForm();
      if (state.canHistoryView) {
        await loadHistory();
      }
    } catch (error) {
      setFlash(error.message || 'No se pudo guardar la solicitud.', 'error');
    } finally {
      els.btnSubmit.disabled = !state.canCreateEdit;
    }
  }

  function bindUi() {
    els.btnAddRow?.addEventListener('click', () => addItemRow());
    els.btnRefresh?.addEventListener('click', async () => {
      hideBox(els.flash);
      await bootstrap();
    });
    els.btnLoadHistory?.addEventListener('click', () => {
      void loadHistory();
    });

    els.requestForm?.addEventListener('submit', (event) => {
      void submitRequest(event);
    });

    els.requestForm?.querySelectorAll('input.uppercase').forEach((input) => {
      input.addEventListener('blur', () => {
        input.value = normalizeUpper(input.value);
      });
    });
  }

  async function bootstrap() {
    hideBox(els.permissionWarning);
    hideBox(els.flash);

    els.createSection.classList.remove('hidden');
    els.historySection.classList.remove('hidden');
    els.detailSection.classList.add('hidden');

    try {
      const policy = await apiFetch(API_POLICY, { method: 'GET' });
      applyPolicy(policy);

      if (state.canCreateView && els.itemsBody.children.length === 0) {
        addItemRow();
      }

      if (state.canHistoryView) {
        await loadHistory();
      }
    } catch (error) {
      showBox(
        els.permissionWarning,
        error.message || 'No se pudo validar permisos para este modulo.',
        'error'
      );
      els.createSection.classList.add('hidden');
      els.historySection.classList.add('hidden');
      els.detailSection.classList.add('hidden');
    }
  }

  bindUi();
  void bootstrap();
})();
