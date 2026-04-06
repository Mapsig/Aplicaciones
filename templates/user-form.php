<?php
$isEdit = ($mode === 'edit');
$isCurrentUser = isset($userId) && ((int) $userId === (int) $currentUserId);
$isAdminChecked = ((int) ($userForm['is_admin'] ?? 0) === 1);
$isSuperUserChecked = ((int) ($userForm['is_super_user'] ?? 0) === 1);
$scopeCatalogByModule = is_array($moduleScopeCatalog ?? null) ? $moduleScopeCatalog : [];
$scopePermissionsByModule = is_array($selectedScopePermissions ?? null) ? $selectedScopePermissions : [];
$avatarSeedValue = avatar_seed(
    (string) ($userForm['email'] ?? ''),
    (int) ($userId ?? 0),
    (string) ($userForm['avatar_seed'] ?? '')
);
$avatarInitials = avatar_initials(
    (string) ($userForm['name'] ?? ''),
    (string) ($userForm['email'] ?? '')
);
?>
<section class="page-header">
    <h1><?= $isEdit ? 'Editar usuario' : 'Nuevo usuario' ?></h1>
    <div class="inline-actions">
        <a href="<?= h(url_for('admin_module')) ?>" class="btn">Modulo admin</a>
        <a href="<?= h(url_for('users')) ?>" class="btn">Volver</a>
    </div>
</section>

<section class="card">
    <?php if ($errors !== []): ?>
        <?php foreach ($errors as $error): ?>
            <div class="flash error"><?= h((string) $error) ?></div>
        <?php endforeach; ?>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>">

        <div class="form-grid">
            <div>
                <label for="name">Nombre</label>
                <input id="name" name="name" required value="<?= h((string) ($userForm['name'] ?? '')) ?>">
            </div>

            <div>
                <label for="email">Correo</label>
                <input id="email" name="email" type="email" required value="<?= h((string) ($userForm['email'] ?? '')) ?>">
            </div>

            <div>
                <label for="password"><?= $isEdit ? 'Contrasena (opcional)' : 'Contrasena' ?></label>
                <input id="password" name="password" type="password" <?= $isEdit ? '' : 'required' ?> minlength="6">
            </div>

            <div class="full">
                <label>Icono unico del usuario</label>
                <div class="user-avatar-preview">
                    <span class="user-avatar" style="<?= h(avatar_style($avatarSeedValue)) ?>">
                        <?= h($avatarInitials) ?>
                    </span>
                    <div class="helper">Se genera automaticamente y es unico para cada usuario.</div>
                </div>
            </div>

            <div class="full">
                <label>
                    <input
                        type="checkbox"
                        name="is_admin"
                        <?= $isAdminChecked ? 'checked' : '' ?>
                        <?= $isCurrentUser ? 'disabled' : '' ?>
                    >
                    Es administrador (acceso total)
                </label>
                <?php if ($isCurrentUser): ?>
                    <p class="helper">No puedes quitarte tu propio rol admin desde esta pantalla.</p>
                    <input type="hidden" name="is_admin" value="1">
                <?php endif; ?>
            </div>

            <div class="full">
                <label>
                    <input
                        type="checkbox"
                        id="is-super-user"
                        name="is_super_user"
                        <?= $isSuperUserChecked ? 'checked' : '' ?>
                    >
                    Super usuario (acceso total a modulos y secciones)
                </label>
                <p class="helper">No habilita administracion de usuarios/modulos. Solo da acceso total operativo.</p>
            </div>

            <div class="full">
                <label>
                    <input
                        type="checkbox"
                        name="is_active"
                        <?= ((int) ($userForm['is_active'] ?? 0) === 1) ? 'checked' : '' ?>
                        <?= $isCurrentUser ? 'disabled' : '' ?>
                    >
                    Usuario activo
                </label>
                <?php if ($isCurrentUser): ?>
                    <p class="helper">No puedes desactivar tu propio usuario.</p>
                    <input type="hidden" name="is_active" value="1">
                <?php endif; ?>
            </div>

            <div class="full">
                <label>Permisos por modulo (solo usuarios no admin)</label>
                <div class="inline-actions permission-quick-actions">
                    <button type="button" class="btn" id="permissions-all-edit">Todo ver/editar</button>
                    <button type="button" class="btn" id="permissions-all-view">Solo visualizacion</button>
                    <button type="button" class="btn btn-danger" id="permissions-clear-all">Limpiar</button>
                </div>
                <div class="permission-grid">
                    <?php if ($modules === []): ?>
                        <p class="helper">No hay modulos activos para asignar.</p>
                    <?php else: ?>
                        <?php foreach ($modules as $module): ?>
                            <?php $moduleId = (int) ($module['id'] ?? 0); ?>
                            <?php $moduleScopes = $scopeCatalogByModule[$moduleId] ?? []; ?>
                            <?php $moduleSelected = in_array($moduleId, $selectedPermissionIds, true); ?>
                            <?php
                            $moduleSavedScopes = $scopePermissionsByModule[$moduleId] ?? [];
                            $hasSavedScopeConfig = is_array($moduleSavedScopes) && $moduleSavedScopes !== [];
                            ?>
                            <label class="permission-item">
                                <input
                                    type="checkbox"
                                    name="module_permissions[]"
                                    value="<?= h((string) $moduleId) ?>"
                                    class="module-access-checkbox"
                                    data-module-id="<?= h((string) $moduleId) ?>"
                                    <?= in_array($moduleId, $selectedPermissionIds, true) ? 'checked' : '' ?>
                                >
                                <?= h((string) ($module['name'] ?? 'Modulo')) ?>
                            </label>
                            <?php if ($moduleScopes !== []): ?>
                                <div class="scope-permissions <?= $moduleSelected ? '' : 'hidden' ?>" data-module-scope-wrap="<?= h((string) $moduleId) ?>">
                                    <table class="scope-permissions-table">
                                        <thead>
                                        <tr>
                                            <th>Seccion</th>
                                            <th>Ver</th>
                                            <th>Editar</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        <?php foreach ($moduleScopes as $scopeKey => $scopeInfo): ?>
                                            <?php
                                            $savedScope = $moduleSavedScopes[$scopeKey] ?? null;
                                            $canView = is_array($savedScope)
                                                ? ((int) ($savedScope['can_view'] ?? 0) === 1)
                                                : ($hasSavedScopeConfig ? false : $moduleSelected);
                                            $canEdit = is_array($savedScope)
                                                ? ((int) ($savedScope['can_edit'] ?? 0) === 1)
                                                : ($hasSavedScopeConfig ? false : $moduleSelected);
                                            ?>
                                            <tr>
                                                <td>
                                                    <strong><?= h((string) ($scopeInfo['label'] ?? $scopeKey)) ?></strong>
                                                    <div class="helper"><?= h((string) ($scopeInfo['description'] ?? '')) ?></div>
                                                </td>
                                                <td>
                                                    <input
                                                        type="checkbox"
                                                        name="scope_permissions[<?= h((string) $moduleId) ?>][<?= h((string) $scopeKey) ?>][view]"
                                                        value="1"
                                                        class="scope-view-checkbox"
                                                        data-module-id="<?= h((string) $moduleId) ?>"
                                                        data-scope-key="<?= h((string) $scopeKey) ?>"
                                                        <?= $canView ? 'checked' : '' ?>
                                                    >
                                                </td>
                                                <td>
                                                    <input
                                                        type="checkbox"
                                                        name="scope_permissions[<?= h((string) $moduleId) ?>][<?= h((string) $scopeKey) ?>][edit]"
                                                        value="1"
                                                        class="scope-edit-checkbox"
                                                        data-module-id="<?= h((string) $moduleId) ?>"
                                                        data-scope-key="<?= h((string) $scopeKey) ?>"
                                                        <?= $canEdit ? 'checked' : '' ?>
                                                    >
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Guardar cambios' : 'Crear usuario' ?></button>
    </form>
</section>

<script>
(() => {
  const adminCheckbox = document.querySelector('input[name="is_admin"]');
  const superCheckbox = document.querySelector("#is-super-user");
  const moduleCheckboxes = Array.from(document.querySelectorAll(".module-access-checkbox"));
  const allEditBtn = document.querySelector("#permissions-all-edit");
  const allViewBtn = document.querySelector("#permissions-all-view");
  const clearAllBtn = document.querySelector("#permissions-clear-all");

  function setAllPermissionInputs(mode) {
    moduleCheckboxes.forEach((checkbox) => {
      checkbox.checked = mode !== "clear";
      const moduleId = checkbox.dataset.moduleId || "";
      syncModuleScopeVisibility(moduleId, checkbox.checked);

      const wrap = document.querySelector(`[data-module-scope-wrap="${moduleId}"]`);
      if (!wrap) return;
      wrap.querySelectorAll(".scope-view-checkbox").forEach((viewInput) => {
        viewInput.checked = mode === "edit" || mode === "view";
      });
      wrap.querySelectorAll(".scope-edit-checkbox").forEach((editInput) => {
        editInput.checked = mode === "edit";
      });
    });
  }

  function lockGranularPermissions(locked) {
    moduleCheckboxes.forEach((checkbox) => {
      checkbox.disabled = locked;
    });

    if (allEditBtn) allEditBtn.disabled = locked;
    if (allViewBtn) allViewBtn.disabled = locked;
    if (clearAllBtn) clearAllBtn.disabled = locked;

    document.querySelectorAll(".scope-view-checkbox, .scope-edit-checkbox").forEach((input) => {
      input.disabled = locked;
    });

    if (locked) {
      setAllPermissionInputs("edit");
    }
  }

  function syncModuleScopeVisibility(moduleId, enabled) {
    const wrap = document.querySelector(`[data-module-scope-wrap="${moduleId}"]`);
    if (!wrap) return;
    wrap.classList.toggle("hidden", !enabled);

    wrap.querySelectorAll("input[type='checkbox']").forEach((input) => {
      input.disabled = !enabled;
      if (!enabled) {
        input.checked = false;
      }
    });
  }

  moduleCheckboxes.forEach((checkbox) => {
    const moduleId = checkbox.dataset.moduleId || "";
    syncModuleScopeVisibility(moduleId, checkbox.checked);

    checkbox.addEventListener("change", () => {
      syncModuleScopeVisibility(moduleId, checkbox.checked);
      if (checkbox.checked) {
        const moduleWrap = document.querySelector(`[data-module-scope-wrap="${moduleId}"]`);
        if (!moduleWrap) return;
        moduleWrap.querySelectorAll(".scope-view-checkbox, .scope-edit-checkbox").forEach((scopeCheck) => {
          scopeCheck.checked = true;
        });
      }
    });
  });

  allEditBtn?.addEventListener("click", () => setAllPermissionInputs("edit"));
  allViewBtn?.addEventListener("click", () => setAllPermissionInputs("view"));
  clearAllBtn?.addEventListener("click", () => setAllPermissionInputs("clear"));

  const refreshRoleLocks = () => {
    const adminEnabled = Boolean(adminCheckbox?.checked);
    const superEnabled = Boolean(superCheckbox?.checked);
    lockGranularPermissions(adminEnabled || superEnabled);
  };

  adminCheckbox?.addEventListener("change", refreshRoleLocks);
  superCheckbox?.addEventListener("change", refreshRoleLocks);
  refreshRoleLocks();

  document.querySelectorAll(".scope-edit-checkbox").forEach((editCheckbox) => {
    editCheckbox.addEventListener("change", () => {
      if (!editCheckbox.checked) return;
      const moduleId = editCheckbox.dataset.moduleId || "";
      const scopeKey = editCheckbox.dataset.scopeKey || "";
      const viewCheckbox = document.querySelector(
        `.scope-view-checkbox[data-module-id="${moduleId}"][data-scope-key="${scopeKey}"]`
      );
      if (viewCheckbox) viewCheckbox.checked = true;
    });
  });

  document.querySelectorAll(".scope-view-checkbox").forEach((viewCheckbox) => {
    viewCheckbox.addEventListener("change", () => {
      if (viewCheckbox.checked) return;
      const moduleId = viewCheckbox.dataset.moduleId || "";
      const scopeKey = viewCheckbox.dataset.scopeKey || "";
      const editCheckbox = document.querySelector(
        `.scope-edit-checkbox[data-module-id="${moduleId}"][data-scope-key="${scopeKey}"]`
      );
      if (editCheckbox) editCheckbox.checked = false;
    });
  });
})();
</script>
