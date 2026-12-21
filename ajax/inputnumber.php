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

use function Safe\preg_match;

header("Content-Type: text/html; charset=UTF-8");
Html::header_nocache();
Session::checkLoginUser();

if (isset($_POST['name'])) {
    $force_integer = !empty($_POST['force_integer']);

    $step = 1;
    if (!$force_integer) {
        $step = isset($_POST['step']) ? (float) $_POST['step'] : PLUGIN_ORDER_NUMBER_STEP;
    }

    $min = 0;
    if (isset($_POST['min'])) {
        $min = $force_integer ? (int) $_POST['min'] : (float) $_POST['min'];
    }

    $max = null;
    if (isset($_POST['max']) && is_numeric($_POST['max'])) {
        $max = $force_integer ? (int) $_POST['max'] : (float) $_POST['max'];
    }

    $class = 'form-control';
    if (is_string($_POST['class'] ?? null) && preg_match('/^[a-zA-Z0-9_\- ]+$/', $_POST['class']) === 1) {
        $class = $_POST['class'];
    }

    // Plain names (quantity) and line names (detail_price_taxfree[12])
    $name = is_string($_POST['name']) && preg_match('/^[a-zA-Z0-9_\-]+(\[[a-zA-Z0-9_\-]*\])*$/', $_POST['name']) === 1
        ? $_POST['name']
        : 'default_name';

    TemplateRenderer::getInstance()->display('@order/input_number.html.twig', [
        'class' => $class,
        'step'  => $step,
        'min'   => $min,
        'max'   => $max,
        'name'  => $name,
        'value' => is_scalar($_POST['data'] ?? null) ? (string) $_POST['data'] : '',
    ]);
}
