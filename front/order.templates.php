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

/*
 * Templates of the orders: the list of the core (front/setup.templates.php), in the menu of the
 * plugin. The page of the core looks for the menu of PluginOrderOrder, which the plugin does not
 * declare (its entries belong to PluginOrderMenu), and so shows a header without the plugin.
 */

Session::checkCentralAccess();

if (!PluginOrderOrder::canView() && !PluginOrderOrder::canCreate()) {
    throw new AccessDeniedHttpException();
}

Html::header(__('Manage templates...'), '', 'management', 'PluginOrderMenu', 'order');

CommonDBTM::listTemplates(PluginOrderOrder::class, PluginOrderOrder::getFormURL(), !empty($_GET['add']));

Html::footer();
