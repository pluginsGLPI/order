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
use Glpi\Exception\Http\AccessDeniedHttpException;

/** @var array $CFG_GLPI */
global $CFG_GLPI;

/*
 * Choice of the template of a new order, as the core page front/setup.templates.php (add=1),
 * with the update and the deletion of the templates as well.
 */

Session::checkCentralAccess();

if (!PluginOrderOrder::canCreate()) {
    throw new AccessDeniedHttpException();
}

$order = new PluginOrderOrder();

if (isset($_POST['purge'])) {
    $id = (int) ($_POST['id'] ?? 0);
    $order->check($id, PURGE);
    // A template only: an order is deleted from its own form
    if (!$order->fields['is_template']) {
        throw new AccessDeniedHttpException();
    }

    $order->delete(['id' => $id], true);
    Html::back();
}

$target    = PluginOrderOrder::getFormURL();
$templates = PluginOrderOrder::getTemplateChoices();

// No template: straight to a blank order, as the core page
if ($templates === []) {
    Html::redirect($target . '?id=-1&withtemplate=2');
}

Html::header(__('Manage templates...'), $_SERVER['PHP_SELF'], 'management', 'PluginOrderMenu', 'order');

TemplateRenderer::getInstance()->display('@order/order_templates.html.twig', [
    'templates'   => $templates,
    'url_blank'   => $target . '?id=-1&withtemplate=2',
    'url_new'     => $target . '?id=-1&withtemplate=1',
    'url_self'    => $CFG_GLPI['root_doc'] . '/plugins/order/front/order.templates.php',
    'show_entity' => Session::isMultiEntitiesMode(),
]);

Html::footer();
