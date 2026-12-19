<?php

/**
 * -------------------------------------------------------------------------
 * Order plugin for GLPI
 * -------------------------------------------------------------------------
 *
 * LICENSE
 *
 * This file is part of Order.
 *
 * Order is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * Order is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Order. If not, see <http://www.gnu.org/licenses/>.
 * -------------------------------------------------------------------------
 * @copyright Copyright (C) 2009-2023 by Order plugin team.
 * @license   GPLv3 https://www.gnu.org/licenses/gpl-3.0.html
 * @link      https://github.com/pluginsGLPI/order
 * -------------------------------------------------------------------------
 */

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;

/*
 * Data of the wizards (public/js/order_wizard.js), as JSON: what the chosen supplier, budget,
 * type of item or order brings to the next steps. The creation checks everything again.
 */

Session::checkCentralAccess();

$action = (string) ($_POST['action'] ?? '');
$type   = match ($action) {
    'supplier', 'budget', 'order_number' => 'order',
    'reference_specs', 'reference_name', 'reference_list' => 'reference',
    'bill_orders', 'bill_lines'         => 'bill',
    default                             => throw new BadRequestHttpException(),
};

if (!PluginOrderWizard::canUse($type)) {
    throw new AccessDeniedHttpException();
}

$entities_id = (int) ($_POST['entities_id'] ?? $_SESSION['glpiactive_entity']);
if (!Session::haveAccessToEntity($entities_id)) {
    $entities_id = (int) $_SESSION['glpiactive_entity'];
}

$data = match ($action) {
    'supplier'        => PluginOrderWizard::getSupplierData((int) ($_POST['suppliers_id'] ?? 0), $entities_id),
    'budget'          => PluginOrderWizard::getBudgetData((int) ($_POST['budgets_id'] ?? 0)),
    'order_number'    => PluginOrderWizard::getOrderNumberDuplicate(trim((string) ($_POST['num_order'] ?? '')), $entities_id),
    'reference_specs' => PluginOrderWizard::getReferenceSpecifications((string) ($_POST['itemtype'] ?? ''), $entities_id),
    'reference_name'  => PluginOrderWizard::getReferenceDuplicate(trim((string) ($_POST['name'] ?? '')), $entities_id),
    'reference_list'  => PluginOrderWizard::getReferenceList((string) ($_POST['itemtype'] ?? '')),
    'bill_orders'     => PluginOrderWizard::getBillableOrders((int) ($_POST['suppliers_id'] ?? 0)),
    'bill_lines'      => PluginOrderWizard::getBillableLines((int) ($_POST['orders_id'] ?? 0)),
};

header('Content-Type: application/json; charset=UTF-8');
Html::header_nocache();
echo json_encode($data, JSON_THROW_ON_ERROR);
