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

class PluginOrderDocumentCategory extends CommonDBTM
{
    public static function getTypeName($nb = 0)
    {
        return __s("Document category", "order");
    }


    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        $config = PluginOrderConfig::getConfig();

        if ($item::class == "DocumentCategory" && $config->canRenameDocuments()) {
            return self::createTabEntry(__("Orders", "order"), 0, null, PluginOrderOrder::getIcon());
        }

        return '';
    }


    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        $config = PluginOrderConfig::getConfig();

        if ($item::class == "DocumentCategory" && $config->canRenameDocuments()) {
            self::showForDocumentCategory($item);
        }

        return true;
    }


    public static function purgeItem($item)
    {
        $temp = new self();
        $temp->deleteByCriteria([
            'documentcategories_id' => $item->getField("id"),
        ]);
    }


    public static function showForDocumentCategory($item)
    {
        $documentCategory = new self();
        if (!$documentCategory->getFromDBByCrit(['documentcategories_id' => $item->fields['id']])) {
            $documentCategory->getEmpty();
        }

        TemplateRenderer::getInstance()->display('@order/documentcategory_prefix.html.twig', [
            'form_url'              => Toolbox::getItemTypeFormURL(self::class),
            'documentcategories_id' => (int) $item->getID(),
            'prefix'                => (string) ($documentCategory->fields['documentcategories_prefix'] ?? ''),
            'canedit'               => Session::haveRight(Config::$rightname, UPDATE),
        ]);
    }


    //------------------------------------------------------------
    //--------------------Install / uninstall --------------------
    //------------------------------------------------------------

    public static function install(Migration $migration)
    {
        /** @var DBmysql $DB */
        global $DB;

        $default_charset = DBConnection::getDefaultCharset();
        $default_collation = DBConnection::getDefaultCollation();
        $default_key_sign = DBConnection::getDefaultPrimaryKeySignOption();

        $table = self::getTable();
        //Installation
        if (
            !$DB->tableExists($table)
            && !$DB->tableExists("glpi_plugin_order_documentcategories")
        ) {
            $migration->displayMessage('Installing ' . $table);

            $query = "CREATE TABLE IF NOT EXISTS `glpi_plugin_order_documentcategories` (
                     `id` int {$default_key_sign} NOT NULL auto_increment,
                     `documentcategories_id` int {$default_key_sign} NOT NULL default '0',
                     `documentcategories_prefix` varchar(255) default NULL,
                     PRIMARY KEY  (`id`),
                     KEY `documentcategories_id` (`documentcategories_id`),
                     UNIQUE KEY `unicity` (`documentcategories_id`, `documentcategories_prefix`)
                  ) ENGINE=InnoDB DEFAULT CHARSET={$default_charset} COLLATE={$default_collation} ROW_FORMAT=DYNAMIC;";
            $DB->doQuery($query);
        }
    }


    public static function uninstall()
    {
        /** @var DBmysql $DB */
        global $DB;
        //Current table name
        $DB->doQuery("DROP TABLE IF EXISTS  `" . self::getTable() . "`");
    }
}
