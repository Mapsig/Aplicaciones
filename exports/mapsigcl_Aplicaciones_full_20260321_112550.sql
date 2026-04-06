-- Full MySQL dump generated at 2026-03-21T11:25:50-03:00
-- Database: `mapsigcl_Aplicaciones`

SET FOREIGN_KEY_CHECKS=0;
SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
SET NAMES utf8mb4;

-- ----------------------------
-- Table structure for `control_gastos_state`
-- ----------------------------
DROP TABLE IF EXISTS `control_gastos_state`;
CREATE TABLE `control_gastos_state` (
  `id` tinyint unsigned NOT NULL,
  `payload` json NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------
-- Records of `control_gastos_state`
-- ----------------------------
INSERT INTO `control_gastos_state` (`id`, `payload`, `updated_at`) VALUES ('1', '{\"clients\": [], \"filters\": {\"to\": \"\", \"from\": \"\", \"text\": \"\", \"projectId\": \"\", \"imputationType\": \"\"}, \"incomes\": [], \"expenses\": [], \"projects\": [], \"settings\": {\"incomePlanWorkflow\": [\"Previsto\", \"A facturar\", \"Facturado\", \"Cobrado\"], \"incomePlanAlertDays\": 7}, \"categories\": [\"RRHH\", \"Equipamientos\", \"Arriendos\", \"Alimentacion\", \"Otros\"], \"migrations\": {\"manualIncomePlansRemoved\": true, \"historicalExpensesMarkedPaid\": true, \"autoIncomePlanBillingDatePlus10\": true}, \"incomePlans\": [], \"expensePlans\": [], \"incomeFilters\": {\"to\": \"\", \"from\": \"\", \"text\": \"\", \"status\": \"\", \"projectId\": \"\"}, \"clientEditingId\": \"\", \"incomeEditingId\": \"\", \"operationalView\": \"gastos\", \"planningFilters\": {\"projectId\": \"\"}, \"expenseEditingId\": \"\", \"projectEditingId\": \"\", \"selectedCategory\": \"RRHH\", \"allExpensesFilters\": {\"to\": \"\", \"from\": \"\", \"text\": \"\", \"status\": \"\", \"category\": \"\", \"projectId\": \"\", \"imputationType\": \"\"}, \"dashboardProjectId\": \"\", \"projectTypeCatalog\": [\"Fibra\", \"Gestion\", \"Ingeniería\", \"Lineas\", \"OOCC\"], \"clientRateEditingId\": \"\", \"incomePlanEditingId\": \"\", \"expensePlanEditingId\": \"\", \"subcategoriesByCategory\": {\"RRHH\": [\"Administrativo\", \"Ayudante\", \"Horas Extra\", \"Jefe de Proyecto\", \"Sueldos\", \"Supervisor\", \"Tecnico\"], \"Otros\": [], \"Arriendos\": [\"Bodega\", \"Camioneta\", \"Maquinaria\"], \"Alimentacion\": [\"Colacion\", \"Viaticos\"], \"Equipamientos\": [\"Computadores\", \"EPP\", \"Herramientas\", \"Instrumentos\"]}}', '2026-03-21 11:24:41');

-- ----------------------------
-- Table structure for `modules`
-- ----------------------------
DROP TABLE IF EXISTS `modules`;
CREATE TABLE `modules` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(140) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `type` enum('internal','external') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'internal',
  `external_url` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `icon` varchar(40) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `position` int NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------
-- Records of `modules`
-- ----------------------------
INSERT INTO `modules` (`id`, `name`, `slug`, `description`, `type`, `external_url`, `icon`, `position`, `is_active`, `created_at`, `updated_at`) VALUES ('1', 'Ventas', 'ventas', 'Modulo para gestionar ventas unificadas', 'internal', NULL, 'cart', '1', '1', '2026-03-21 10:40:01', '2026-03-21 10:40:01');
INSERT INTO `modules` (`id`, `name`, `slug`, `description`, `type`, `external_url`, `icon`, `position`, `is_active`, `created_at`, `updated_at`) VALUES ('2', 'Inventario', 'inventario', 'Modulo para stock y productos', 'internal', NULL, 'box', '2', '1', '2026-03-21 10:40:01', '2026-03-21 10:40:01');
INSERT INTO `modules` (`id`, `name`, `slug`, `description`, `type`, `external_url`, `icon`, `position`, `is_active`, `created_at`, `updated_at`) VALUES ('3', 'App Externa', 'app-externa', 'Conector a una app previa en otro dominio', 'external', 'https://example.com', 'link', '3', '0', '2026-03-21 10:40:01', '2026-03-21 10:40:01');
INSERT INTO `modules` (`id`, `name`, `slug`, `description`, `type`, `external_url`, `icon`, `position`, `is_active`, `created_at`, `updated_at`) VALUES ('4', 'Control Gastos', 'control-gastos', 'Modulo importado desde sistema Control Gastos con estado migrado', 'external', 'https://mapsig.cl/aplicaciones/control-gastos/index.html', 'chart', '4', '1', '2026-03-21 11:21:10', '2026-03-21 11:21:10');

-- ----------------------------
-- Table structure for `user_module_permissions`
-- ----------------------------
DROP TABLE IF EXISTS `user_module_permissions`;
CREATE TABLE `user_module_permissions` (
  `user_id` int unsigned NOT NULL,
  `module_id` int unsigned NOT NULL,
  `can_access` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`,`module_id`),
  KEY `fk_ump_module` (`module_id`),
  CONSTRAINT `fk_ump_module` FOREIGN KEY (`module_id`) REFERENCES `modules` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ump_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------
-- Records of `user_module_permissions`
-- ----------------------------

-- ----------------------------
-- Table structure for `users`
-- ----------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_admin` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------
-- Records of `users`
-- ----------------------------
INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `is_admin`, `is_active`, `created_at`) VALUES ('1', 'Admin', 'admin@mapsig.cl', '$2y$10$CirrZYoN5fcMwOcoGk8sZOLsklkcVi4/s6W3XwuoJ7y2GV1NRkqTG', '1', '1', '2026-03-21 10:40:01');

SET FOREIGN_KEY_CHECKS=1;
