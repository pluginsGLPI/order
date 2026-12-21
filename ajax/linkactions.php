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

use Glpi\Application\View\TemplateRenderer;
use Glpi\Exception\Http\BadRequestHttpException;

use function Safe\preg_match;

/** @var array $CFG_GLPI */
global $CFG_GLPI;

header("Content-Type: text/html; charset=UTF-8");
Html::header_nocache();
Session::checkLoginUser();
Session::checkRight(PluginOrderOrder::$rightname, READ);

$action = $_POST['action'] ?? '';

if ($action === 'check_unicity') {
    if (
        !in_array($_POST['itemtype'] ?? '', $CFG_GLPI['asset_types'], true)
        || !in_array($_POST['field'] ?? '', ['name', 'serial'], true)
    ) {
        throw new BadRequestHttpException();
    }

    $itemtype = getItemForItemtype($_POST['itemtype']);
    echo count($itemtype->find([$_POST['field'] => $_POST['field_value'] ?? ''])) > 0 ? 'false' : 'true';
    return;
}

$dropdowns = [
    'update_entity'           => [Entity::class, 'entities_id'],
    'show_location_by_entity' => [Location::class, 'locations_id'],
    'show_group_by_entity'    => [Group::class, 'groups_id'],
    'show_state_by_entity'    => [State::class, 'states_id'],
];

if (!isset($dropdowns[$action])) {
    throw new BadRequestHttpException();
}

// Line of the generation form: an item index, or "mass" for the line applying to all items
$id = (string) ($_POST['id'] ?? '');
if (preg_match('/^(\d+|mass)$/', $id) !== 1) {
    throw new BadRequestHttpException();
}

[$itemtype, $field] = $dropdowns[$action];
$name    = $id === 'mass' ? "mass[$field]" : "id[$id][$field]";
$value   = is_numeric($_POST['value'] ?? null) ? (int) $_POST['value'] : 0;
$options = [];

if ($action !== 'update_entity') {
    $options['entity'] = (int) ($_POST['entities'] ?? 0);
}

if ($action === 'show_group_by_entity') {
    $options['condition'] = ['is_itemgroup' => 1];
    if (!empty($_POST['multiple']) && $_POST['multiple'] !== 'false') {
        $options['multiple'] = true;
        $value = array_map(intval(...), (array) ($_POST['value'] ?? []));
    }
}

if ($action === 'show_state_by_entity') {
    $options['condition'] = PluginOrderLink::getCondition($_POST['itemtype'] ?? '');
}

TemplateRenderer::getInstance()->display('@order/link_dropdown.html.twig', [
    'itemtype' => $itemtype,
    'name'     => $name,
    'value'    => $value,
    'options'  => $options,
]);
